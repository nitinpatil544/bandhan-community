# Admin Settings & Module Toggles (Free)

All plugin configuration lives under **Bandhan Community → Settings**, organized in feature tabs: **Modules, Pages, Feed, Users & Groups, Search, Moderation, Notifications, Appearance, Demo Data, Advanced**. Pro adds more tabs via the `bc_admin_settings_tabs` filter.

## Module toggles (Settings → Modules)

Optional modules can be switched on/off at runtime; disabled ids are stored in `bc_disabled_modules` (opt-out model — everything is on by default). Core modules (feed, profile, auth, notifications, search, moderation) always load. Free toggles: Groups, Forum, Messages, Friends, Media. Pro toggles: Polls, Reactions, Stories, Events, Feelings, Scheduled posts, Bookmarks, Reshare, GIF Picker, Location, Tag friends, Push Notifications.

Check state in code with `bc_is_module_enabled( $id )`; extend the list with the `bc_toggleable_modules` filter.

## Other tabs

- **Pages** — auto-create/assign community pages (`bc_community_pages()`; options `bc_page_feed`, `bc_page_groups`, `bc_page_members`, `bc_page_messages`, …).
- **Appearance** — brand color, theme mode, dashboard banner.
- **Demo Data** — install/uninstall demo content (`bc_demo_data_installed` / `bc_demo_data_uninstalled`).
- **Advanced** — `bc_remove_data_on_uninstall`, `bc_hide_foreign_admin_notices`.

## Developer reference

- Filters: `bc_admin_settings_tabs`; actions `bc_admin_settings_tab_nav`, `bc_admin_settings_tab_content` for Pro/custom tabs.
- Pro feature catalogue: `bc_pro_features()` (filter `bc_pro_features`).
- Admin entry: `admin/Admin.php`, views in `admin/views/`.
