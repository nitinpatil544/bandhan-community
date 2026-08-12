# Live Notifications — Implementation Plan

**Status:** approved 9 Aug 2026 — all five phases. Licensing split as in §3a:
adaptive polling ships in the free plugin (it is partly a performance fix and
shared infrastructure), instant push-driven updates remain Pro by construction.
**Date:** 9 August 2026

## 0. Measured finding that revised the design

Step 15 of the validation plan was "time the version endpoint; if it is not
materially cheaper than `unread-count`, the premise is wrong". It was measured
before building on it, over 12 warm iterations each:

| Endpoint | median | min | max |
|---|---|---|---|
| `/notifications/version` | 141.8 ms | 138.0 | 167.8 |
| `/notifications/unread-count` | 139.9 ms | 138.9 | 148.9 |

**They are the same.** On this install the cost is almost entirely WordPress
bootstrap and REST authentication; the unread count is an indexed `COUNT` on a
small table, so replacing it with a single meta read saves nothing measurable.

Consequences, applied to the design:

- The version indirection is **not** what makes frequent polling affordable
  here. The honest win of tier 2 is the **cadence change alone**: fresher when
  focused, quieter when hidden.
- The counter is kept regardless, for two reasons that survive the benchmark.
  It is correct at scale — on a site with millions of notification rows the
  `COUNT` grows while the meta read does not — and it is what lets a client
  decide *not* to re-render, which matters once the notifications page updates
  in place.
- No claim of a per-request speedup is made anywhere in the UI or docs.

## 3a. Licensing split (decided)

| | Free | Pro |
|---|---|---|
| Bell refresh | ~10s focused, backs off when hidden | Instant, on push |
| Version endpoint | Yes — Messages can reuse it later | — |
| Gating mechanism | None needed | Already gated: no Pro ⇒ no service worker ⇒ no event |

No artificial licence check is added for the instant tier. It is unreachable
without the Pro push module, so gating falls out of the architecture.

---

## 1. What "live" means here

Today the notification bell polls `/notifications/unread-count` on a fixed
**60-second** interval (`NotificationsModule.php:645`). So a new like, comment or
message can sit invisible for up to a minute, and the notifications page itself
never refreshes at all after its first load.

The goal is: a new notification appears in the bell within a second or two,
without adding a WebSocket server, a paid realtime service, or anything a
WordPress.org install cannot run.

## 2. The key finding

**Most of the signal path already exists and terminates in an unhandled event.**

The Pro push module already:

1. receives a web push in the service worker (`ServiceWorkerController.php:82`),
2. broadcasts it to every open tab —
   `clientsList.forEach(client => client.postMessage({ type: 'bc-push-received' }))`
   (line 106),
3. and a listener in `permission-prompt.php:137` converts that into a DOM event:
   `document.dispatchEvent(new CustomEvent('bc:push-received', …))`.

A full-tree grep shows **nothing listens for `bc:push-received`**. The chain is
built, wired, and dispatches into the void. The comment beside it even says it
exists so a tab can "refresh the bell badge" — that refresh was never written.

So the fastest path to genuinely live notifications is not new infrastructure.
It is a listener on an event the plugin already fires, for users who have
granted push permission — plus a better fallback for everyone else.

## 3. Existing functionality being reused

| Capability | Where it lives | How it is reused |
|---|---|---|
| Push receipt → open tabs | `ServiceWorkerController` | Unchanged. Already broadcasts. |
| `bc:push-received` DOM event | `permission-prompt.php` | Unchanged. Becomes the live trigger. |
| Bell component + unread count | `NotificationsModule::render_bell_shortcode()` | Gains a listener and an adaptive interval. |
| `/notifications/unread-count` | `NotificationsModule` | Unchanged; still the source of truth. |
| `/notifications/filter-counts` | `NotificationsModule` | Reused to refresh the tab pills. |
| `bc_notification_sent` action | Fired on every notification create | Server-side hook for the version stamp. |
| Push dispatcher / queue / prefs | `NotificationDispatcher`, `PushQueueWorker` | Unchanged. |
| Messages polling (8s) | `messages.php:524` | Left alone in phase 1 (see §8). |

**Nothing in the notification write path changes.** No repository, no REST
response shape, no notification type, no email or digest behaviour.

## 4. Design: three tiers, degrading safely

**Tier 1 — Push-driven (instant, no polling).**
Listen for `bc:push-received` in the bell component and refresh the count and,
if the popover is open, the list. Costs one request per *actual* event rather
than one per minute per user. Available to anyone who granted push permission
and has Pro active.

**Tier 2 — Adaptive polling (everyone else).**
Replace the fixed 60s interval with:

- a **cheap version endpoint**, `GET /notifications/version`, returning a single
  integer — a per-user counter bumped on `bc_notification_sent`, read from user
  meta. No table scan, no notification query. The bell polls this, and only
  calls the existing `unread-count` when the number changed.
- **visibility awareness**: poll at ~10s while the tab is focused, back off to
  60s when hidden, and refresh immediately on `visibilitychange` to visible.
  A backgrounded tab currently polls exactly as hard as a focused one.

Net effect: roughly 6× fresher when someone is actually looking, while a
backgrounded tab costs *less* than today.

**Tier 3 — Manual.** Existing behaviour on page load, unchanged.

Deliberately **not** proposed: Server-Sent Events or long polling. Both hold a
PHP-FPM worker open per connected user. On typical shared hosting with a pool of
5–20 workers, a few dozen members with the site open would exhaust the pool and
take the whole site down. That risk is not worth the extra second of latency.

## 5. Changes required

**Free plugin**

1. `NotificationRepository` — `bump_version( int $user_id )` and
   `get_version( int $user_id )`, backed by a `bc_notif_version` user meta
   integer.
2. `NotificationsModule` — hook `bc_notification_sent` to bump the recipient's
   version; register `GET /notifications/version` (login required, returns
   `{ version: int }`).
3. Bell component — add `bc:push-received` listener, adaptive interval,
   `visibilitychange` handling, and a shared `refresh()` that both paths call.
4. Notifications page — same listener so an open list updates in place;
   prepend new rows rather than re-rendering the whole list, so scroll position
   and any open selection survive.

**Pro plugin** — none required. The push side already does its part.

**Settings** — one field under Settings → Modules → Notifications ⚙: *Live
updates* (on/off), plus the focused-tab interval. Off returns to exactly
today's 60s behaviour.

## 6. Backward compatibility

- The version endpoint is **additive**; no existing route changes shape.
- `unread-count` remains the source of truth. The version counter is a cheap
  *hint* about when to call it — if the counter is wrong or missing, the worst
  case is the current 60s behaviour.
- Bumping is best-effort: a failure to write the meta must never block creating
  the notification itself. Wrapped so an exception cannot propagate into
  `NotificationRepository::create()`.
- Sites without Pro, without push permission, or with the setting off keep
  working exactly as now.
- No migration. User meta needs no schema change — and deliberately not a new
  table, since this is a throwaway counter, not a record.

## 7. Safeguards against regression

1. **Feature flag first.** Ship behind the *Live updates* setting, default on,
   so a site hitting trouble reverts with one checkbox rather than a rollback.
2. **No change to the write path.** The notification create/list/read code is
   untouched; only the client's refresh *cadence* changes.
3. **Single refresh function.** Push and polling both call one `refresh()`, so
   the two paths cannot drift into different behaviour — the same reasoning that
   made the verified badge cheap to extend.
4. **Debounce.** A burst (someone liking ten posts) must collapse into one
   refresh, not ten. 500ms trailing debounce.
5. **Request-in-flight guard.** Never issue a second refresh while one is
   pending; the existing bell has no such guard and a fast interval would expose
   that.
6. **Interval cleanup.** Clear on `pagehide` and guard against stacking, the
   bug pattern already hit with the story lifetime clock.
7. **Preserve read state.** A refresh must not mark anything read, reorder, or
   clear the popover while the member is reading it. If the popover is open,
   update the badge only.

## 8. Risks, dependencies and edge cases

| Risk / edge case | Handling |
|---|---|
| **Push requires HTTPS** and a VAPID key. `astro.local` is plain HTTP, so Tier 1 cannot be tested here | Test Tier 1 on an HTTPS staging host; Tier 2 must be independently verifiable, and is what most users will actually get |
| Push permission denied or Pro inactive | Tier 2 covers them; no error surfaces |
| Many tabs open | Every tab polls. Mitigated by visibility backoff; a `BroadcastChannel` leader election is possible later but is over-engineering for now |
| Shared hosting under load | The version endpoint is one meta read; measure it before/after (§9) |
| Object caching (Redis/Memcached) | User meta is cached and invalidated by `update_user_meta`, so a bump is visible immediately. Worth an explicit test on a site with persistent object cache |
|页面 caching / CDN | Both endpoints are authenticated REST and must not be cached. Verify `Cache-Control: no-store` |
| Counter drift | Irrelevant by design — only *change* is meaningful, never the absolute value |
| Messages already polls every 8s | Out of scope for phase 1. Once the version endpoint exists, messages could adopt the same pattern and *reduce* total requests. Flagged, not attempted |
| Notification created for a logged-out user | Bump is by user id; no session assumption |
| Clock/timezone | None — an integer counter, no timestamps. Deliberately avoids the `created_at` / `expires_at` UTC mismatch found in the audit |

## 9. Testing and validation

**New functionality**

1. Two browser sessions. B likes A's post → A's bell increments within the
   focused-tab interval without a reload.
2. Same, with A's tab backgrounded → increments on refocus.
3. Popover open while a notification arrives → badge updates, list is not
   yanked out from under the reader.
4. Burst of ten events → exactly one refresh (debounce), verified in the
   network panel.
5. Setting off → exactly one poll per 60s, matching today.
6. Tier 1 on an HTTPS staging site: push granted, `bc:push-received` fires, bell
   updates with **no** intervening poll.

**Regression — existing functionality**

7. The audit's REST sweep re-run: all readable routes, expecting zero 5xx and
   valid JSON on every one (this is how the notifications fatal was caught).
8. Notifications page: filter tabs, search, bulk read, bulk delete, mark-all,
   pagination — all unchanged.
9. Bell: open, mark one read, mark all read, counts agree with the page.
10. Email and digest notifications unaffected (write path untouched).
11. Messages still polls and delivers as before.
12. Full page walk for PHP notices/warnings, and console clean.
13. `PushQueueWorker` / dispatcher unaffected — push still sends.

**Load sanity**

14. Compare requests-per-minute-per-user before and after, focused and hidden.
15. Time the version endpoint; it should be materially cheaper than
    `unread-count`. If it is not, the design's premise is wrong and Tier 2
    should stay at 60s.

## 10. Phasing

- **Phase 1** — version endpoint + repository methods + bump hook. Invisible.
- **Phase 2** — bell: shared refresh, debounce, in-flight guard, adaptive
  interval, visibility handling.
- **Phase 3** — `bc:push-received` listener (Tier 1).
- **Phase 4** — notifications page live-update.
- **Phase 5** — setting, docs, full regression pass.

Phases 1–2 already deliver most of the perceived improvement and carry the least
risk. Phase 3 is small but only verifiable over HTTPS.

## 11. Decisions needed

1. Scope: phases 1–2 only, 1–3, or all five?
2. Default focused-tab interval: 10s (proposed), or more conservative?
3. Should messages adopt the version endpoint in this piece of work, or later?
