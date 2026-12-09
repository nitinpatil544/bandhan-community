# Hashtags (Free)

`#tag` parsing and linkifying in posts, a feed hashtag filter, and a trending-hashtags sidebar widget.

## How to use

- **Members:** type `#anything` in a post — it becomes a link. Clicking a hashtag filters the feed (`?hashtag=`). Trending hashtags appear in the sidebar.

## Admin settings

- Always on (core feed feature); trending count filterable.

## Developer reference

- REST: `GET /hashtags/trending`.
- Tables: `bndc_hashtags`, `bndc_hashtag_activity`.
- Shortcode: `[bndc_trending_hashtags]`.
- Module: `includes/Modules/Hashtags/HashtagsModule.php`.
