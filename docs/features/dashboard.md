# Community Dashboard (Free)

The dashboard is the standalone community app shell. The whole front-end app lives on **one WordPress page** containing the `[bc_dashboard]` shortcode; internal navigation uses the `?section=` query parameter (feed, members, groups, messages, notifications, etc.).

## How to use

- **Members:** visit the community page. The left sidebar switches sections; the header shows search, notifications, and messages dropdowns. Light/dark theme follows the admin "Theme mode" setting.
- **Admins:** create the page automatically from **Bandhan Community → Settings → Pages** ("Create pages"). Page assignments are stored per shortcode (`bc_page_*` options).

## Admin settings

- **Settings → Pages** — auto-create and assign community pages (single source of truth: `bc_community_pages()` in `includes/helpers.php`).
- **Settings → Appearance** — brand color (`bc_brand_color`), theme mode (`bc_theme_mode`), dashboard banner (`bc_dashboard_banner_enabled`, `bc_dashboard_banner_text`).

## Developer reference

- URL helper: `Dashboard::url( $section )` (`includes/Core/Dashboard.php`).
- Filters: `bc_dashboard_sections`, `bc_dashboard_standalone`, `bc_is_dashboard_page`, `bc_dashboard_trending_count`, `bc_load_assets`, `bc_template_path`.
- Action: `bc_dashboard_dequeue_styles`.
- Assets are cache-busted with `filemtime()`.
