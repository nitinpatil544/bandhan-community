# Community Dashboard (Free)

The dashboard is the standalone community app shell. The whole front-end app lives on **one WordPress page** containing the `[bndc_dashboard]` shortcode; internal navigation uses the `?section=` query parameter (feed, members, groups, messages, notifications, etc.).

## How to use

- **Members:** visit the community page. The left sidebar switches sections; the header shows search, notifications, and messages dropdowns. Light/dark theme follows the admin "Theme mode" setting.
- **Admins:** create the page automatically from **Bandhan Community → Settings → Pages** ("Create pages"). Page assignments are stored per shortcode (`bndc_page_*` options).

## Admin settings

- **Settings → Pages** — auto-create and assign community pages (single source of truth: `bndc_community_pages()` in `includes/helpers.php`).
- **Settings → Appearance** — brand color (`bndc_brand_color`), theme mode (`bndc_theme_mode`), dashboard banner (`bndc_dashboard_banner_enabled`, `bndc_dashboard_banner_text`).

## Developer reference

- URL helper: `Dashboard::url( $section )` (`includes/Core/Dashboard.php`).
- Filters: `bndc_dashboard_sections`, `bndc_dashboard_standalone`, `bndc_is_dashboard_page`, `bndc_dashboard_trending_count`, `bndc_load_assets`, `bndc_template_path`.
- Action: `bndc_dashboard_dequeue_styles`.
- Assets are cache-busted with `filemtime()`.
