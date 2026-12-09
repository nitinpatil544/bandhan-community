# Global Search (Free)

Search across Members, Groups, Forum, and Feed (Events with Pro), with privacy rules applied per content type.

## How to use

- **Members:** use the header search box; results are grouped by type.

## Admin settings (Settings → Search)

- `bndc_search_enable_members`, `bndc_search_enable_groups`, `bndc_search_enable_forum`, `bndc_search_enable_feed` — toggle each type.
- `bndc_search_results_per_type` — results per type.
- Events search is Pro (`bndc_search_events_pro`, filter `bndc_search_events_enabled`).

## Developer reference

- REST: `GET /search`, `GET /search/members`.
- Filter: `bndc_search_results`.
- Shortcode: `[bndc_search]`.
- Module: `includes/Modules/Search/SearchModule.php`.
