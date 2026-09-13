# Community Migration Framework — analysis and implementation plan

**Status:** plan first, implementation after.
**Placement:** free plugin. Migration is an adoption feature — a paywall on the
door people come in through is the wrong place for one. The existing importer is
already free and this generalises it.
**Sources agreed:** BuddyPress, BuddyBoss Platform, PeepSo.
**Dropped:** "BuddyNext" — `buddynext.local` is the test site, and I can find no
plugin by that name. Adding a source later costs one class (§9), so nothing is
foreclosed.

---

## 1. What already exists, and why that matters

This is not greenfield. `includes/Import/` is 2,359 lines of working importer,
and it was built with more than one source in mind:

| Component | State | Reuse |
|---|---|---|
| `bc_import_map` | `source` column, `UNIQUE (source, object_type, source_id)` | **Multi-source from day one.** No schema change needed |
| `ImportRunner` | dry run, ID-cursor batching, resume, stop, rollback, state | Entirely source-agnostic. Keep as is |
| `AbstractImporter` | `total()` / `run_batch(after, size)` contract | Keep the contract, change what sits behind it |
| `SchemaProbe` | asks the database what columns exist; refuses steps whose source is malformed | Right idea, **hardcoded to BuddyPress table names** |
| `ImportMap::SOURCE` | the constant `'buddypress'` | The other hardcoding |
| REST + admin screen | `/import/{status,start,batch,stop,rollback}`, admin page | Extend, don't replace |

Two constants and one class hold all the BuddyPress-specific knowledge. That is
a remarkably small blast radius for what the brief asks.

The batching deserves preserving deliberately: it pages by **source id above a
high-water mark**, never `OFFSET`. Offset pagination re-reads every earlier row
each batch (O(n²) on a large import) and shifts underneath you if the source
gains rows mid-run. Any new source adapter must page the same way.

### What is *not* covered today

Steps that exist: profile fields, profile values, groups, group members,
friendships, activities, comments, messages.

Missing, and in scope here: **notifications**, **media**, **activity meta**,
**group meta**, **xprofile field groups**, BuddyBoss **documents**.

---

## 2. The users question — worth settling first

The brief asks to migrate "users". For all three sources, **there is nothing to
migrate**: BuddyPress, BuddyBoss and PeepSo all store users in `wp_users` /
`wp_usermeta`. They add *profile* data alongside, not a parallel user table.

So a migration on the same WordPress install has users already, with their ids
intact — which is precisely why the existing importers can write `user_id`
straight through without mapping it.

That leaves one real case the brief implies: **migrating from a different
WordPress install**. That is a materially different feature — it needs user
creation, email-collision policy, password/session handling, and attachment
transfer. It is called out in §11 as explicitly out of scope, because pretending
a same-site importer covers it would be the single most damaging thing this plan
could get wrong.

---

## 3. Architecture

### 3.1 The shape

```
SourceAdapter (per platform)          Shared, written once
──────────────────────────────        ────────────────────────────
detect()      → prefix, version
tables()      → logical → real
columns()     → required per table
readers()     → rows as canonical  →  Writers → BuddyCommunity tables
                                      ImportMap  → id ledger
                                      ImportRunner → batching, state, rollback
```

Today each importer both *reads BuddyPress* and *writes BuddyCommunity*. That is
why a second source would mean duplicating eight classes. The split is the whole
job:

- **Reader** (per source) — turns a source row into a canonical record.
- **Writer** (shared) — turns a canonical record into BuddyCommunity rows.

Where two sources agree, the reader is trivial; where they differ, the
difference is confined to one small class instead of spreading through the
writer.

### 3.2 The canonical record

The contract between the halves. Deliberately narrow — only fields
BuddyCommunity can actually store, because a canonical format that models
everything every platform has is a format nobody can implement.

```php
Activity{ source_id, user_id, content, type, group_source_id?, parent_source_id?,
          privacy, created_at, meta[] }
Group{ source_id, creator_id, name, slug, description, visibility, created_at }
Membership{ source_id, group_source_id, user_id, role, status, joined_at }
Friendship{ source_id, initiator_id, friend_id, status, created_at }
Message{ source_id, thread_source_id, sender_id, subject, body, sent_at, recipients[] }
ProfileField{ source_id, group, name, type, description, required, order, options[] }
ProfileValue{ source_id, field_source_id, user_id, value }
Notification{ source_id, user_id, type, actor_id, object_source_id, read, created_at }
Media{ source_id, user_id, attachment_id, context, context_source_id, created_at }
```

`*_source_id` rather than resolved ids: parents resolve through `ImportMap` at
write time, which is what already lets a comment find its activity and an
activity find its group.

### 3.3 The adapter contract

```php
interface SourceAdapter {
    public function id(): string;            // 'buddypress' | 'buddyboss' | 'peepso'
    public function label(): string;
    public function detect(): ?SourceInfo;   // prefix + version, or null
    public function supports(): array;       // step ids this source can provide
    public function table( string $logical ): ?string;
    public function required_columns( string $logical ): array;
    public function reader( string $step ): ?Reader;
}
```

`detect()` returning null must be the *only* way a source is ruled out, and it
works from table presence rather than an active plugin — people routinely
deactivate the old plugin before migrating, and an importer that then reports
"nothing to import" would be actively harmful.

**Detection order matters.** BuddyBoss is a BuddyPress fork and uses the same
`bp_*` table names, so a naive probe finds "BuddyPress" on a BuddyBoss site.
BuddyBoss is therefore probed *first*, distinguished by its own tables
(`bp_document`, `bp_media`) and its `bp-active-components` option. If both match
ambiguously the admin is asked rather than guessed at.

---

## 4. Source coverage, with honest confidence

| Source | Versions | Schema confidence | Notes |
|---|---|---|---|
| BuddyPress | 8.0 – 14.x | **High** — implemented and working | Port onto the adapter layer without regressing |
| BuddyBoss Platform | 2.x | **Medium** — a BP fork, core tables shared | Needs a real dump to confirm its additions |
| PeepSo | 6.x | **Low** — entirely separate `peepso_*` schema | **Needs a real dump.** I will not write this from memory |

This table is the most important thing in the plan. The Page Builder feature
failed three times because I built against assumptions I could not check;
writing a PeepSo importer from recollection would repeat that exactly. §10 is
how we avoid it.

### 4.1 Mapping — BuddyPress / BuddyBoss

| Canonical | Source | Notes |
|---|---|---|
| Group | `bp_groups` | `status` public/private/hidden → our `visibility` (identical vocabulary) |
| Membership | `bp_groups_members` | `is_admin`/`is_mod` → role; `is_confirmed`/`is_banned` → status |
| Friendship | `bp_friends` | `is_confirmed` → `accepted`/`pending` |
| Activity | `bp_activity` where `type = activity_update` | `hide_sitewide` → privacy |
| Comment | `bp_activity` where `type = activity_comment` | parent via `item_id`; threading depth flattened to our 2 levels |
| Message | `bp_messages_messages` + `_recipients` | thread → conversation + participants |
| ProfileField | `bp_xprofile_fields` | plus `bp_xprofile_groups` for field grouping (**new**) |
| ProfileValue | `bp_xprofile_data` | serialised multi-values unpacked |
| Notification | `bp_notifications` (**new**) | component/action → our types; unmapped types dropped, not invented |
| Media | `bp_media`, `bp_document` (**BuddyBoss only, new**) | attachment ids already in `wp_posts` |

### 4.2 Mapping — PeepSo

Provisional, pending the dump. Written here so the dump can be checked against
it rather than read cold:

| Canonical | Expected source | Risk |
|---|---|---|
| Activity | `peepso_activities` | Comments are a **separate table**, not a row type — different from BP |
| Friendship | `peepso_friends` | Status vocabulary differs |
| Message | `peepso_messages` + conversation table | Threading model needs confirming |
| ProfileField | `peepso_user_fields` + `_fields_data` | Field types differ most here |
| Group | PeepSo Groups is a **separate paid add-on** | May be absent entirely — must degrade, not fail |

Every one of those rows is a question for the dump, not a statement of fact.

---

## 5. Validation and integrity

**Before** (extends the existing dry run):

- Source detected, version in range, prefix resolved.
- Per step: tables present, required columns present — the existing probe, now
  per adapter. A step whose source is malformed is *skipped with a reason
  shown*, never run on a guess.
- Row counts per step, so the operator sees the size before committing.
- Orphan scan: content whose author no longer exists (already skipped at import
  time — now reported up front so the number is not a surprise).
- Destination scan: existing BuddyCommunity content that could collide.

**After:**

- Imported count per step vs. source count, with the difference *itemised* —
  skipped-orphan, skipped-duplicate, unmapped-type, error — because "9,812 of
  10,000" with no breakdown is not a report, it is an anxiety.
- Referential check: no activity pointing at a missing group, no comment at a
  missing activity, no membership at a missing group.
- Spot-check sample: N imported rows re-read and compared field by field
  against their source rows.

---

## 6. Conflicts, duplicates, id mapping

**Id mapping** is solved: `bc_import_map` with its unique key. Re-running is
idempotent because the database rejects a duplicate mapping — not because
application code remembered to check.

**Duplicates**, policy per entity, and the default is always to protect what is
already in BuddyCommunity:

| Case | Default |
|---|---|
| Group slug collides | Import gets a suffix; the existing group keeps its slug |
| Profile field name collides | Reuse the existing field, map values onto it |
| Friendship already exists | Skip |
| Membership already exists | Skip, keep existing role |
| Activity duplicate | Detected by `(source, source_id)` only — content hashing would collapse legitimately identical posts |

**Two sources at once.** The map is keyed by source, so importing BuddyPress and
then PeepSo is coherent. Cross-source duplicates (the same human's group in
both) are *not* auto-merged — that requires judgement the importer does not
have. It is reported, and left alone.

---

## 7. Custom and plugin-specific fields

The generic path: `ProfileField` carries a `type`, mapped to the nearest
BuddyCommunity field type, with the original recorded in the field's settings so
nothing is lost silently. An unmappable type falls back to text rather than
being dropped — text preserves the value, dropping does not.

The extension path: `bc_migration_map_field_type` and
`bc_migration_canonical_record` filters, so a site with a bespoke field type can
correct the mapping without patching the plugin.

Everything the mapper could not place goes into a **Skipped** section of the
report, with counts and examples. A migration that quietly discards data is
worse than one that refuses to start.

---

## 8. Safety

| Stage | Behaviour |
|---|---|
| **Backup** | Cannot be done reliably from PHP on arbitrary hosting, so the plugin will **not pretend to**. The UI requires an explicit "I have a database backup" acknowledgement, and links to how. Claiming to have taken a backup that turns out to be truncated is worse than asking |
| **Dry run** | Mandatory before the first real run. Counts, warnings, skipped steps with reasons |
| **Batching** | Existing ID-cursor batching. Resumable after a timeout |
| **Rollback** | Existing: deletes exactly the mapped rows, nothing a member wrote afterwards. Extend `ROLLBACK_TABLES` to the new steps — a new step without a rollback entry is a one-way door |
| **Errors** | Per-row failures logged and counted, the batch continues; the step aborts only on a repeated structural error. One malformed row must not stop a 50,000-row import |
| **Idempotency** | Database-enforced by the unique key |

A rollback guard test will assert that every step id in the runner has a
`ROLLBACK_TABLES` entry — the same shape as the existing uninstall-table guard
test, which exists because that list drifted once already.

---

## 9. Admin UI

One screen, extending the existing import page:

1. **Source** — detected sources as cards ("BuddyPress 12.4 detected, 8 of 8
   components available"), or a message explaining what was looked for and not
   found.
2. **Review** — the dry run: per-step counts, what will be skipped and why,
   warnings, the backup acknowledgement.
3. **Run** — per-step progress, live counts, pause/resume, elapsed and estimate.
4. **Report** — imported/skipped/failed per step, itemised reasons, downloadable
   log, and a rollback button that stays available afterwards.

Progress polls the existing `/import/batch` endpoint, which already returns
counts per batch. Logs go to a `bc_migration_log` table — the moderation log
already establishes the pattern, and a log that is only in the page is gone the
moment the tab closes.

---

## 10. How this gets verified — the part that decides whether it works

Three levels, because they prove different things and only one of them is real:

**Level 1 — fixtures (astro.local, no plugins needed).** A generator builds
source tables and representative rows from a declared schema, the migration runs
against them, and the result is asserted row by row. This proves the *framework*:
batching, resume, rollback, id mapping, conflict policy, reporting.

**It does not prove the schema is right.** A fixture built from my belief about
PeepSo tests my belief, not PeepSo. Being clear about that is the whole point.

**Level 2 — real schemas (your dumps).** `SHOW CREATE TABLE` or
`mysqldump --no-data` from real BuddyBoss and PeepSo sites. The fixture
generator is then rebuilt *from the real DDL*, which upgrades every Level 1 test
from "tests my assumption" to "tests the actual schema". This is the highest
value per minute of your time in the whole plan.

**Level 3 — real data.** A real dump with rows, or the plugin installed on a
Local site. Catches what structure alone cannot: serialisation quirks,
encodings, `0000-00-00` dates, orphan rows, scale.

Delivery is ordered so nothing is built blind: framework and BuddyPress first
(Level 1 + existing behaviour), BuddyBoss and PeepSo only once their dumps are
in hand.

---

## 11. Out of scope, deliberately

- **Cross-site migration.** §2. Needs user creation, email-collision policy and
  attachment transfer; a different feature.
- **Attachment file copying.** Same-site migration means files are already in
  the media library; only the references move.
- **Reactions/likes.** No stable equivalent across all three sources; would be
  guesswork.
- **Automatic cross-source merge.** §6.
- **Uninstalling the source plugin.** Not ours to do.

---

## 12. Delivery

| Phase | Contents | Verifiable how |
|---|---|---|
| 1 | Adapter contract, registry, canonical records, reader/writer split | Fixtures |
| 2 | BuddyPress ported onto it — **behaviour-identical**, regression-tested against the current importer | Fixtures + existing site |
| 3 | New steps: notifications, xprofile groups, activity/group meta | Fixtures |
| 4 | Validation, reporting, `bc_migration_log`, admin UI | Live on astro.local |
| 5 | BuddyBoss adapter | **Blocked on dump** |
| 6 | PeepSo adapter | **Blocked on dump** |
| 7 | Developer docs for writing an adapter | — |

Phases 1–4 are buildable and testable now. 5 and 6 are explicitly gated: I would
rather they sit blocked than ship guesses, which is the lesson from the last
feature and the reason this section exists.
