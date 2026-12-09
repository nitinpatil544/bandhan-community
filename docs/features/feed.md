# Activity Feed (Free)

The main news feed: text posts, media, comments, likes, colored-background "quote" posts, hashtags, and a single-post permalink view. The composer is a shared partial (`views/partials/composer.php`, `bcComposerKit`) reused by profile, group, and feed contexts.

## How to use

- **Members:** write a post in the composer, attach photos/videos, pick a colored/gradient background for short text posts, use `#hashtags`. Click a post's timestamp to open its single-post view (`?bndc_post=ID`), which can be shared as a permalink.
- **Privacy:** default post privacy is controlled by admins; per-post options follow the composer.

## Admin settings (Settings → Feed)

- `bndc_feed_posts_per_page` — posts per page.
- `bndc_max_post_length` — max characters per post.
- `bndc_default_privacy` — default post privacy.

## Developer reference

- REST (`bandhan-community/v1`): `GET /feed`, `GET/POST /feed/{id}`, `POST /feed/{id}/share`, `GET/POST /feed/{id}/comments`, `/comments/{id}`, `/reactions`…
- Filters: `bndc_feed_items`, `bndc_feed_query_args`, `bndc_feed_response`, `bndc_activity_content`, `bndc_activity_create_data`, `bndc_activity_editable`, `bndc_activity_formatted`, `bndc_format_single_activity`, `bndc_post_backgrounds`, `bndc_post_background_max_chars`.
- Actions: `bndc_before_activity_posted`, `bndc_after_activity_posted`, `bndc_activity_updated`, `bndc_activity_deleted`, `bndc_activity_liked`, `bndc_activity_unliked`, `bndc_comment_added`.
- Tables: `bndc_activities`, `bndc_activity_meta`, `bndc_comments`, `bndc_reactions`.
- Shortcode: `[bndc_feed]`.
