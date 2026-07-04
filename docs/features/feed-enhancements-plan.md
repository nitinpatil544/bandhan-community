# Feed Enhancements — Implementation Plan

Date: 2026-07-03
Status: **Implemented** (see "Implementation notes" at the bottom for deviations)

Scope agreed: 4 features. Filter tabs + admin feed settings ship in the **free plugin**;
comment mentions + link previews ship in the **Pro add-on**.

> Note: "@mentions in posts" from the original feature list already exists (Pro Tags
> module: autocomplete, linkified @username, notifications). The mentions feature below
> therefore covers **comments**, which is the actual gap.

---

## A. Feed filter tabs — Free

Tab row rendered above the feed list (below composer): **All · Following · Trending · Media**.

**Frontend** (`public/views/feed/feed.php`)
- New Alpine state `feedFilter` ('' | following | trending | media), persisted in the URL as
  `?filter=` (same pattern as `?hashtag=` / `?bookmarks=`), so views are shareable and reload-safe.
- Switching tabs resets cursor + `newPosts` buffer and calls `loadFeed()`.
- Tabs hidden in Saved view and single-post view.
- New-post polling only runs on the **All** tab (Following/Trending/Media have different
  ordering/membership semantics; polling them would repeat the Saved-view bug we just fixed).

**REST / Repository** (`FeedModule::rest_get_feed`, `FeedRepository::get_feed`)
- New `filter` arg:
  - `following` → `INNER JOIN bc_follows f ON f.following_id = a.user_id AND f.follower_id = %d`
    (logged-in only; tab hidden for guests).
  - `trending` → posts from the last 7 days ordered by `(reaction_count + comment_count + share_count) DESC, id DESC`.
    Cursor pagination doesn't fit popularity order → use **offset pagination** for this filter only
    (`cursor` reused as offset; capped at 200 rows).
  - `media` → `EXISTS (SELECT 1 FROM bc_media m WHERE m.activity_id = a.id AND m.type IN ('photo','video','gif'))`.
- All existing filters (privacy, hashtag, bookmarks, group visibility, pinned handling) unchanged.
  Pinned posts float only on the All tab.

**Backend settings** (Settings → Feed)
- `bc_feed_filter_tabs` (on/off, default on) + per-tab checkboxes
  `bc_feed_tabs_enabled` (array: following, trending, media).

**Parity**
- Member profile feed + group single feed get the same component with **All · Media**
  (Following/Trending are global concepts and don't apply inside one profile/group).

---

## B. Feed behavior settings — Free

Two new options in Settings → Feed, both consumed at runtime:

1. **New-post check interval** — `bc_feed_poll_interval` (seconds, default 20, `0 = disabled`).
   Replaces the hard-coded `setInterval(..., 20000)` in feed.php. When 0, the poll timer
   is never started.
2. **Feed pagination style** — `bc_feed_pagination` (`infinite` | `button`, default infinite).
   - `infinite`: current `x-intersect="loadMore()"` sentinel (unchanged).
   - `button`: sentinel replaced by a "Load more posts" button (existing `.bc-btn` styles).

**Parity** — the same option drives the profile activity list and group single feed
(they use the same load-more pattern).

---

## C. @mentions in comments — Pro (extends Tags module)

Reuses everything the Tags module already has: `MENTION_PATTERN`, `TagRepository::search_users()`,
the `/bc/v1/tags/users` search endpoint, and the dropdown UI from bc-tags.js.

**Server**
- Hook `bc_comment_added` → parse mentions in comment content, store rows in the existing
  `bc_activity_tags` pivot (new `object` column or a `comment_id` column — decided by a small
  migration `bc_activity_tags.comment_id BIGINT NULL`), send notification type
  `mentioned_in_comment` ("X mentioned you in a comment"), deep-linking to the single-post view.
- Linkify @username in formatted comment payloads (same linkifier the module uses for posts).
- Self-mentions and non-existent usernames ignored; max 10 mention notifications per comment
  (spam guard, same limit as posts).

**Frontend**
- Attach the existing mention-autocomplete dropdown to comment/reply inputs
  (feed, single-post view, lightbox comment panel — one shared Alpine helper).

**Backend settings**
- Toggle in the Tags feature settings: "Allow @mentions in comments" (default on).
- Notification type label registered so it appears in the notification filter tabs
  (falls under the existing Comments/Social grouping).

---

## D. Link previews — Pro (new LinkPreview module)

Facebook-style preview card when a post contains a URL and **no attached media**.

**Server** (`buddycommunity-pro/includes/Modules/LinkPreview/`)
- `bc_after_activity_posted`: detect first http(s) URL in content → `wp_safe_remote_get`
  (3 s timeout, 512 KB cap) → parse `og:title`, `og:description`, `og:image`, `og:site_name`
  (fallback: `<title>`) → store JSON in `bc_activity_meta` under `link_preview`.
  Fetch failures store nothing — the post is never blocked or delayed by a slow site.
- `bc_activity_updated`: re-parse (URL changed/removed → refresh/delete meta).
- `bc_activity_formatted`: attach `link_preview` object to the activity payload.
- Domain allow/deny: previews skipped for private/localhost IPs (SSRF guard via
  `wp_safe_remote_get` + explicit host check).

**Frontend**
- Card markup in the free feed template (same pattern as GIF/location/tags blocks):
  `<template x-if="activity.link_preview">` → image, site name, title, description;
  whole card is a link (opens in new tab). Renders automatically in feed, Saved,
  profile, group, and single-post views since they share the template/payload.

**Backend settings**
- Module appears in the Modules tab (enable/disable, Pro-gated like other Pro modules).
- Feature settings: "Show preview images" toggle; cache lifetime not needed
  (preview stored once per post, refreshed on edit).

---

## Order of work & checkpoints

1. **B** (small, isolated) → 2. **A** → 3. **D** → 4. **C**
Each feature is delivered complete per project rules: frontend + REST + settings together,
no regressions, Member/Group/Single parity, existing UI patterns reused.

**Regression checklist after each feature**
- Saved view, hashtag filter, pinned posts, scheduled posts still correct.
- Composer unchanged for users with the module disabled.
- Settings save/load, defaults sane on fresh installs.
- Guest view (logged-out) renders without errors.
- Pro plugin inactive → free plugin fully functional (templates guard on payload fields).

---

## Implementation notes (2026-07-03)

Deviations from the plan above, decided during implementation:

1. **Comment mentions — no migration.** Comment mentions are notify + linkify only;
   they are not stored in the `bc_activity_tags` pivot (no "with" row on comments),
   so the planned `comment_id` column/migration was unnecessary.
2. **Comment rendering.** `format_comment()` now emits a pre-escaped `content_html`
   field plus a `bc_comment_formatted` filter; all comment/reply templates render
   `content_html` via x-html (with x-text fallback). Content is `esc_html`-escaped
   server-side before the Pro linkifier adds anchor tags, so this is XSS-safe.
3. **Comment-box autocomplete — shipped as follow-up.** Implemented as a
   standalone delegated controller in bc-tags.js (`initCommentMentions`): one
   floating dropdown on <body>, document-level delegation on
   `.bc-comment-composer .bc-input` / `.bc-lb-comment-form .bc-input`, insertion
   via input.value + synthetic 'input' event (keeps Alpine x-model in sync), and a
   capture-phase keydown handler so Enter selects a member instead of submitting
   the comment. Gated by `bcTagsConfig.commentsEnabled` (module + setting +
   logged-in). The composer flow is untouched.
4. **Link previews — media check at render time.** Media uploads happen in a
   follow-up request after post creation, so "post has media" is decided in
   `add_preview_field()` (render time), not at fetch time.
5. **Trending pagination** reuses the existing `cursor` param as a row offset
   (capped at 200) because engagement ordering is incompatible with id cursors.
6. **Pinned posts** are skipped on all filtered views (`filter`, `hashtag`,
   `bookmarks`) via the existing PinModule response filter.
