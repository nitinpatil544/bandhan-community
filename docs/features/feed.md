# Activity Feed (Free)

The main news feed: text posts, media, comments, likes, colored-background "quote" posts, hashtags, and a single-post permalink view. The composer is a shared partial (`views/partials/composer.php`, `bcComposerKit`) reused by profile, group, and feed contexts.

## How to use

- **Members:** write a post in the composer, attach photos/videos, pick a colored/gradient background for short text posts, use `#hashtags`. Click a post's timestamp to open its single-post view (`?bc_post=ID`), which can be shared as a permalink.
- **Privacy:** default post privacy is controlled by admins; per-post options follow the composer.

## Admin settings (Settings → Feed)

- `bc_feed_posts_per_page` — posts per page.
- `bc_max_post_length` — max characters per post.
- `bc_default_privacy` — default post privacy.

## Developer reference

- REST (`bandhan-community/v1`): `GET /feed`, `GET/POST /feed/{id}`, `POST /feed/{id}/share`, `GET/POST /feed/{id}/comments`, `/comments/{id}`, `/reactions`…
- Filters: `bc_feed_items`, `bc_feed_query_args`, `bc_feed_response`, `bc_activity_content`, `bc_activity_create_data`, `bc_activity_editable`, `bc_activity_formatted`, `bc_format_single_activity`, `bc_post_backgrounds`, `bc_post_background_max_chars`.
- Actions: `bc_before_activity_posted`, `bc_after_activity_posted`, `bc_activity_updated`, `bc_activity_deleted`, `bc_activity_liked`, `bc_activity_unliked`, `bc_comment_added`.
- Tables: `bc_activities`, `bc_activity_meta`, `bc_comments`, `bc_reactions`.
- Shortcode: `[bc_feed]`.
