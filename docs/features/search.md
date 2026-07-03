# Global Search (Free)

Search across Members, Groups, Forum, and Feed (Events with Pro), with privacy rules applied per content type.

## How to use

- **Members:** use the header search box; results are grouped by type.

## Admin settings (Settings → Search)

- `bc_search_enable_members`, `bc_search_enable_groups`, `bc_search_enable_forum`, `bc_search_enable_feed` — toggle each type.
- `bc_search_results_per_type` — results per type.
- Events search is Pro (`bc_search_events_pro`, filter `bc_search_events_enabled`).

## Developer reference

- REST: `GET /search`, `GET /search/members`.
- Filter: `bc_search_results`.
- Shortcode: `[bc_search]`.
- Module: `includes/Modules/Search/SearchModule.php`.
