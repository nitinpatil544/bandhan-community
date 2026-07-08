# Rich Text Formatting in the Post Composer — Implementation Plan

Date: 2026-07-08
Status: **Implemented** (2026-07-08) — all changes as planned; regex boundaries
tightened during implementation ([^\s*] instead of \S) so stray asterisks can
never become emphasis content. Renderer logic verified against all 17 unit-test
cases; run `composer test` for the PHPUnit suite (tests/Unit/RichTextTest.php).

Goal: bold, italic, inline code, and strikethrough in the "Create post" form,
without breaking existing posts, validation, APIs, or stored data.

---

## 1. Current architecture (how text input is handled today)

**Input.** Two composers share the same pattern: the feed modal
(`public/views/feed/feed.php`, Alpine `bcFeed`) and the reusable partial
(`public/views/partials/composer.php`, Alpine `bcComposerKit`, used by groups +
profiles). Both are a plain `<textarea x-model="newPostContent">` with
`maxlength` from `bc_max_post_length`, plus the @mention autocomplete
($refs.composerText), background swatches (quote posts), media/poll/GIF toolbar.

**Submission.** `POST /bc/v1/feed` → `FeedModule::rest_create_post()`:
`wp_strip_all_tags()` + `trim()` + length check → stored as **plain text** in
`bc_activities.content`. Edit (`rest_update_activity`) does the same. No HTML
is ever stored for posts — this input stripping is also the XSS defence.

**Rendering.** `format_activity()` → `rendered_content()`: raw plain content
runs through the `bc_activity_content` filter chain — profanity (prio 5),
hashtag linkify (7), event card (10), media gallery + membership (20), polls
(30) — then the client renders it with `x-html`. Newlines survive via CSS
`white-space: pre-wrap`. Quote/background posts bypass the chain and render
`nl2br( esc_html( content ) )` inside the card. Pro mentions linkify later via
`bc_activity_formatted`.

## 2. Recommended approach: lightweight markers (WhatsApp/Slack style)

Add a small formatting toolbar (B, I, code, strikethrough) above the textarea.
Buttons (and Ctrl/Cmd+B / Ctrl/Cmd+I) wrap the current selection in plain-text
markers, which stay visible in the textarea:

| Marker            | Renders as        |
|-------------------|-------------------|
| `**text**`        | <strong>bold</strong> |
| `*text*`          | <em>italic</em>   |
| `` `text` ``      | <code>code</code> |
| `~~text~~`        | <del>strike</del> |

A new pure helper `bc_render_rich_text( string ): string` converts marker pairs
to HTML at **render time**, registered on `bc_activity_content` at priority 6
(after profanity, before hashtag anchors are inserted). Quote/background cards
apply it after their existing `esc_html()` step, so they stay XSS-safe.

**Why markers, not a WYSIWYG (contenteditable) editor:**
- Storage stays plain text → zero schema/API change; old posts contain no
  markers and render byte-for-byte identically.
- `wp_strip_all_tags` input pipeline, `maxlength` counting, the char ring, the
  mention autocomplete, and quote-post swatches all keep working untouched.
- Edit flow round-trips naturally (`editContent` textarea shows raw markers).
- No new XSS surface: we never accept HTML from the client; the only tags in
  output are the four we generate server-side.
- Deliberate marker choice: asterisks only for bold/italic (no `_underscore_`
  syntax) so `@user_name` and URLs with underscores can never trigger italics.

## 3. Required changes & affected files

**Free plugin**
1. `includes/helpers.php` — `bc_render_rich_text()`: regex conversion of
   balanced marker pairs; unbalanced/lone markers left as literal text; no
   formatting across newlines; code spans win over other markers inside them.
2. `includes/Modules/Feed/FeedModule.php` — register the filter (prio 6),
   gated by the new setting; apply inside the two quote-card branches of
   `rendered_content()` (after `esc_html`).
3. `public/views/feed/feed.php` — toolbar row in the composer modal + the
   inline edit form; `wrapSelection(marker)` Alpine method (insert markers
   around selection, restore cursor, sync x-model).
4. `public/views/partials/composer.php` — same toolbar + method
   (group/profile parity per project rules).
5. `admin/Admin.php` — Settings → Feed: "Text formatting" toggle
   (`bc_rich_text_enabled`, default on) — gates toolbar and renderer together.
6. `public/assets/css/buddycommunity.css` — toolbar button styles (reuse
   existing icon-button patterns) + `code`/`del` styling inside
   `.bc-activity-item__content` and `.bc-post-quote__text`.

**Tests**
7. `tests/Unit/RichTextTest.php` (PHPUnit, existing suite): marker → HTML for
   all four styles; plain text passes through unchanged; unbalanced markers
   stay literal; nested bold+italic; markers spanning newlines are not
   converted; `<script>`-style input stays inert (chars already stripped or
   escaped); empty string; multibyte text.

**Explicitly out of scope (no changes):** comments, forum posts, messages,
stories, REST payload shape, DB schema, existing filters' priorities.

## 4. Risks & backward compatibility

- **Old posts:** contain no markers → renderer is a no-op; verified by test.
- **New posts on other surfaces** (search excerpts, notification previews) show
  raw markers (`**hi**`) — cosmetic only, same trade-off Slack/WhatsApp make.
- **Length validation** counts marker characters toward `bc_max_post_length` —
  acceptable and consistent with what the user sees in the counter.
- **Filter interplay:** running at prio 6 means hashtags/mentions can still be
  linkified inside a formatted span; a `#tag` inside a code span would still
  linkify (rare, cosmetic). Documented, not blocking.
- **Setting off:** toolbar hidden AND renderer disabled — posts written with
  markers while it was on will show literal markers, matching WhatsApp
  behavior; re-enabling restores formatting (nothing stored differently).
- **Rollback:** removing the filter restores exact pre-feature rendering.

## 5. Testing strategy

1. Unit tests for `bc_render_rich_text()` (list above) — `composer test`.
2. Manual regression: create plain post, quote/background post, media post,
   poll, GIF, scheduled post — all unchanged with setting on and off.
3. New-feature pass: each style via button + keyboard shortcut, in feed modal,
   group composer, profile composer, and the edit-post form; verify rendering
   in feed, single-post view, group feed, profile timeline, reshare embed.
4. Mixed content: mention + hashtag + bold in one post.
5. Old-post check: posts created before the change render identically
   (compare a saved feed payload before/after deploy on staging).
