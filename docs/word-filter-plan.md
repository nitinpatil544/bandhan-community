# Profanity and restricted-word protection — plan

**Status:** plan, then implementation in the same pass (as requested).
**Placement:** free plugin. This is baseline safety every community needs, the
existing filter already lives there, and gating it behind Pro would mean an
unfunded community has no protection at all. Pro's AI moderation stacks on top.

---

## 1. What already exists, and why it is not enough

`ModerationModule::filter_profanity()` is the whole of it today:

```php
$loader->add_filter( 'bc_activity_content', $this, 'filter_profanity', 5, 3 );
```

Five problems, each of which the requirements ask us to solve:

1. **It runs at render time, not write time.** Hooked to `bc_activity_content`,
   which `FeedModule` applies once per activity on every page view. It cannot
   block anything — by the time it runs, the content is already stored. It only
   masks the display.
2. **It is one `preg_replace` per banned word per activity.** A 200-word list
   over a 20-item feed is 4,000 regex executions per page load, repeated on
   every view of content that has not changed.
3. **`/\bword\b/iu` catches the exact word and nothing else.** `f*ck`, `fuuuck`,
   `f u c k`, `fυck` (Greek upsilon) all pass straight through.
4. **No severity.** Every term is treated identically; there is no way to say
   "block this, but only flag that".
5. **No admin UI.** `bc_profanity_list` is an option with no editor anywhere in
   `admin/`. An administrator cannot actually manage the list.

Also relevant: `bc_reports` and the Moderation Queue screen already exist, so
flagged content has somewhere to go and moderators already have a review
workflow. This plan feeds that, rather than inventing a second queue.

---

## 2. Architecture — one choke point, not twenty

Both plugins register REST routes under the same `BC_REST_NS`. Every piece of
user-generated content in the platform — activities, comments, messages,
workspaces, documents, tasks, groups, forum topics and replies, profile fields —
is created or edited through those routes. The web UI uses them, and any mobile
client would use the same ones.

So enforcement hooks **`rest_request_before_callbacks`**, filtered to our
namespace and to write methods. One guard, applied before any handler runs.

```
REST write request
      │
      ▼
rest_request_before_callbacks  ──►  WordFilter::inspect( text fields )
      │                                      │
      │                              ┌───────┼────────┐
      │                              ▼       ▼        ▼
      │                            block    warn    flag
      │                              │       │        │
      ▼                              │       │        └─► store, log, report
   handler runs  ◄───── allowed ─────┘(no)   └─► allowed + advisory header
```

The alternative — calling a helper inside each of the ~40 write handlers — was
rejected. It is more code, it is easy to forget on a new endpoint, and "someone
adds a route and forgets the check" is exactly how a filter like this quietly
stops covering half the platform.

A `bc_moderate_text( $text, $context )` helper is also exposed for the few
non-REST paths (admin-post handlers, any shortcode form) and for third-party
code.

### Which fields are inspected

An allow-list of parameter names, not "every string". Blindly scanning every
parameter would run the matcher over slugs, hex colours, nonces, and search
queries — the last of which would stop a member searching for a term in order
to report it.

Inspected: `content`, `title`, `description`, `name`, `message`, `body`, `text`,
`excerpt`, `comment`, `bio`, `reason`, `subject`, `note`, `caption`.
Extendable through `bc_moderation_text_fields`.

---

## 3. Matching — bypass resistance without false positives

Two passes over each field, deliberately different.

**Pass 1 — literal, on the original text.** Whole-word match, case-insensitive,
Unicode-aware. Cheap, exact, and the source of truth for short terms.

**Pass 2 — normalised, for evasion.** The text is reduced before matching:

| Step | `Fùück  Y0U!!` becomes |
|---|---|
| Lowercase, strip accents | `fùück y0u!!` → `fuuck y0u!!` |
| Map look-alikes (`0→o`, `1→i/l`, `3→e`, `4→a`, `$→s`, `@→a`, `!→i`) | `fuuck you!!` → `fuuck you ii` |
| Collapse runs of the same letter to two | `fuuck` → `fuck` |
| Strip separators *between single letters* | `f u c k` → `fuck` |

Separator stripping is limited to single-letter runs on purpose. Removing all
spaces would fuse ordinary sentences into new words and invent matches that were
never typed — "mass ass**ess**ment" style collisions.

**False positives are handled by an explicit allow-list, checked first.**
`class`, `assess`, `assassin`, `Scunthorpe`, `Penistone`, `analysis`,
`cockpit`, `shuttlecock`, `bass`, `grape`, `therapist`, `mishit` and so on ship
as defaults, and administrators can add their own. If an allow-listed word
covers the span where a term matched, that match is discarded.

Matching is on **word boundaries only** — a term never matches inside a longer
word unless the administrator explicitly marks it as a substring term.

> **Honest limitation.** No word list survives a determined adversary. Someone
> who wants to get abuse past this will manage it; the goal is to stop casual
> abuse and obvious evasion, and to make the rest visible to moderators. The AI
> screening in Pro exists because reading intent is the part a list cannot do.

---

## 4. Severity

| Level | Behaviour |
|---|---|
| **block** | Request rejected. Content never stored. Member sees an inline message asking them to revise. |
| **warn** | Rejected once with a warning; if the member submits the identical text again, it is accepted and flagged. Lets someone reconsider without a hard wall. |
| **flag** | Stored and published normally, a report is filed, and moderators see it in the existing queue. |

Set per term. The site-wide default for new terms is configurable; ships as
`block`.

The existing `bc_profanity_list` is migrated in at **warn**, not block. Those
terms previously only masked text on display, and silently upgrading them to a
hard block would start rejecting posts on established communities the day they
update.

---

## 5. Schema

`bc_moderation_terms`

| Column | Notes |
|---|---|
| `id` | |
| `term` | The word or phrase, stored lowercased |
| `severity` | block / warn / flag |
| `is_allow` | 1 = allow-list entry, exempt from matching |
| `match_type` | word (default) / substring |
| `created_by`, `created_at` | UTC |

Unique on `(term, is_allow)`.

`bc_moderation_log`

| Column | Notes |
|---|---|
| `id` | |
| `user_id` | Who submitted |
| `object_type`, `object_id` | What, when known (0 for blocked content that was never stored) |
| `context` | The REST route or call site |
| `action` | blocked / warned / flagged |
| `term_id`, `severity` | Which rule fired |
| `excerpt` | Short redacted snippet — see §7 |
| `created_at` | UTC |

Both registered in `bc_uninstall_table_list()`; the existing guard test fails if
they are not.

---

## 6. Admin

**Settings → Moderation → Restricted words**

- Add, edit and remove terms, each with a severity.
- A separate allow-list tab for false positives.
- A **test box**: paste text, see what would happen and why. Without this an
  administrator has no way to check a rule short of posting as a member.
- Bulk import/export as newline-separated text, so an existing list can be
  pasted in.

**Moderation → Log** — what was blocked, warned and flagged, by whom, when, and
which rule fired. Filterable by action.

Flagged content continues to appear in the existing Moderation Queue, so
moderators have one place to work rather than two.

---

## 7. Not exposing the term

The requirement is explicit, and it matters for two reasons: repeating a slur
back to the person who typed it is unpleasant for everyone who then reads the
log, and echoing the matched term teaches an abuser exactly which spelling was
caught.

- The member-facing error names **no** term: "This contains language that isn't
  allowed here. Please revise it and try again."
- The REST error carries a code and a severity, never the word.
- The moderation log stores a redacted excerpt with the match replaced by `[…]`,
  and shows the *rule id* to moderators rather than reprinting the abuse.
- The term itself is visible only in the admin word-list editor, where it is
  the thing being edited.

---

## 8. UX

- Inline validation under the field, not a toast that disappears.
- Neutral wording. No "you have violated", no accusation — a member may have
  typed a word innocently, and the allow-list exists precisely because context
  matters.
- The composer keeps the member's text. Nothing is cleared, nothing is
  auto-replaced.
- On **warn**, the message says resubmitting will send it for review, so the
  choice is informed.

---

## 9. Performance

Enforcement is on the write path, which is rare, and the read path loses work.

- Terms are loaded once per request and cached in an object-cache entry that is
  busted when the list changes.
- Matching compiles **one** alternation regex for the whole list rather than one
  per term.
- The existing render-time masking is rebuilt on the same compiled regex, so a
  200-word list on a 20-item feed goes from 4,000 regex executions per page view
  to 20.

---

## 10. Testing

- Detection: exact, mixed case, phrase terms.
- Bypass: `f*ck`, `fuuuck`, `f u c k`, `fu.ck`, `f0ck`, `@ss`, accented forms.
- False positives: `class`, `assess`, `Scunthorpe`, `cockpit`, `analysis`,
  `therapist`, `bass`, `mishit` — none may match.
- Admin-configured terms, including phrases and substring terms.
- Severity resolution when a text matches several terms — the most severe wins.
- Allow-list precedence over a matching term.
- The error never contains the term.

---

## 11. Out of scope, deliberately

- Image, video and audio moderation.
- Language detection; the list is language-agnostic and the defaults are English.
- Replacing words with alternatives. The requirement rules it out and it is bad
  practice — it hides that anything happened.
- Rewriting the existing report/queue UI. This feeds it.
