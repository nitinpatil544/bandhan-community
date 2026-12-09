# Admin Settings & Module Toggles (Free)

All plugin configuration lives under **Bandhan Community → Settings**, organized in feature tabs: **Modules, Pages, Feed, Users & Groups, Search, Moderation, Notifications, Appearance, Demo Data, Advanced**. Pro adds more tabs via the `bndc_admin_settings_tabs` filter.

## Module toggles (Settings → Modules)

Optional modules can be switched on/off at runtime; disabled ids are stored in `bndc_disabled_modules` (opt-out model — everything is on by default). Core modules (feed, profile, auth, notifications, search, moderation) always load. Free toggles: Groups, Forum, Messages, Friends, Media. Pro toggles: Polls, Reactions, Stories, Events, Feelings, Scheduled posts, Bookmarks, Reshare, GIF Picker, Location, Tag friends, Push Notifications.

Check state in code with `bndc_is_module_enabled( $id )`; extend the list with the `bndc_toggleable_modules` filter.

## Other tabs

- **Pages** — auto-create/assign community pages (`bndc_community_pages()`; options `bndc_page_feed`, `bndc_page_groups`, `bndc_page_members`, `bndc_page_messages`, …).
- **Appearance** — brand color, theme mode, dashboard banner.
- **Demo Data** — install/uninstall demo content (`bndc_demo_data_installed` / `bndc_demo_data_uninstalled`).
- **Advanced** — `bndc_remove_data_on_uninstall`, `bndc_hide_foreign_admin_notices`.

## Developer reference

- Filters: `bndc_admin_settings_tabs`; actions `bndc_admin_settings_tab_nav`, `bndc_admin_settings_tab_content` for Pro/custom tabs.
- Pro feature catalogue: `bndc_pro_features()` (filter `bndc_pro_features`).
- Admin entry: `admin/Admin.php`, views in `admin/views/`.
