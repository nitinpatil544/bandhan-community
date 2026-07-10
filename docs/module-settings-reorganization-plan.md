# Module Settings Reorganization — Implementation Plan

Status: IMPLEMENTED (2026-07-10) — this document is the design record.
Date: 2026-07-10
Scope: buddycommunity (free) + buddycommunity-pro

## 1. Goals

Give every Free and Pro feature module its own dedicated, discoverable settings
panel, managed from one hub (Settings → Modules), while keeping every existing
option name, form handler, URL, and runtime behaviour working exactly as before.

Non-goals: no database changes, no REST route changes to existing endpoints,
no renaming of any stored option.

## 2. Current-state audit

### 2.1 Where settings live today

| Location | Contents | Problem |
|---|---|---|
| Modules tab | 21 enable/disable cards | No way to configure a module — only on/off |
| Feed tab | Core feed options + `bc_tags_in_comments` (Pro Tags) + `bc_link_preview_images` (Pro Link Preview) | Pro module options hidden in a core tab |
| Users & Groups tab | Core user options + Groups module options (`bc_free_group_limit`, `bc_group_max_members`, `bc_allow_private_groups`, `bc_show_group_types`) | Groups is a toggleable module; its options belong with it |
| Appearance tab | Appearance + `bc_giphy_api_key` (GIF) + `bc_location_enabled` / Nominatim UA (Location) | Unrelated to appearance |
| Forum tab (Pro sidebar tab) | 5 `bc_forum_*` options | Pattern doesn't scale — one sidebar tab per module → 20+ tabs |
| Pin Posts tab (Pro sidebar tab) | `bc_pin_max_pinned`, `bc_pin_who_can_pin` | Same |

### 2.2 Modules with no settings at all

Free: Messages, Friends, Media, Birthdays.
Pro: Polls, Reactions, Stories, Events, Feelings, Scheduled posts, Bookmarks,
Reshare, GIF (key is misplaced), Push Notifications, Profile Views.

### 2.3 Verified runtime wiring points for new settings

- Stories lifetime: `StoriesModule.php:134` hardcodes `time() + DAY_IN_SECONDS`.
- Scheduling horizon: `bc_schedule_max_ahead` filter already exists (`SchedulingModule.php:404`).
- Media size caps: `MediaModule::MAX_SIZES` constant (`MediaModule.php:163`).
- Messaging permission: conversation-create REST permission callback.
- Birthdays range: `BirthdayWidget` upcoming-days query.
- Polls option count: create-poll validation in `PollsModule`.
- Events creation: events REST create permission callback.

## 3. Target architecture

### 3.1 Registry (single source of truth)

New filterable catalogue in `includes/helpers.php`:

```php
bc_module_settings_panels(): array
// id => [ 'dashicon' => string, 'intro' => string ]
```

A module has a settings panel iff its id is in this registry. Convention (all
derived from the module id, no per-module wiring):

- Option group:  `bc_settings_module_{id}`
- Settings page: `bc-settings-module-{id}`
- Section:       `bc_section_module_{id}`

Free module panels are registered directly in the helper; Pro modules append
via the `bc_module_settings_panels` filter from their own module class
(same pattern as `bc_toggleable_modules`).

### 3.2 URL scheme + generic panel renderer

- Grid (unchanged URL): `admin.php?page=bc-settings&tab=modules`
- Panel: `admin.php?page=bc-settings&tab=modules&module={id}`

`admin/views/settings.php` renders the panel generically for any registered id:
back link → Modules, icon + name + PRO pill + enabled/disabled status pill,
intro text, `do_settings_fields( 'bc-settings-module-{id}', … )` inside the
standard `.bc-settings-section` card, one form posting to `options.php` with
`settings_fields( 'bc_settings_module_{id}' )`. Locked Pro panels (Pro module,
no license) render fields disabled with an upgrade notice instead of the form.

### 3.3 Modules tab UI improvements

- Filter chips above the grid: All / Free / Pro / Enabled / Disabled, with
  counts. Pure client-side (JS show/hide), coexists with the topbar search.
- Cards grouped visually: "Free features" then "Pro features" sub-headings.
- Each card whose id is in the registry gets a gear button ("Configure")
  linking to its panel. The gear is an `<a>` outside the toggle `<label>`
  hit-area so toggling is unaffected.
- The enable/disable form, nonce (`bc_save_modules`), option
  (`bc_disabled_modules`) and handler are untouched.

## 4. Relocations (option names NEVER change)

| Option(s) | From | To panel | Method |
|---|---|---|---|
| `bc_giphy_api_key` | Appearance group | `gif` | re-register under module group; remove old field |
| `bc_location_enabled`, `bc_location_nominatim_ua` | Appearance group | `location` | same |
| `bc_tags_in_comments` | Feed group | `tags` | same |
| `bc_link_preview_images` | Feed group | `link_preview` | same |
| `bc_forum_*` (5) | Forum sidebar tab | `forum` | move fields; old `?tab=forum` redirects to the panel |
| `bc_pin_max_pinned`, `bc_pin_who_can_pin` | Pin Posts sidebar tab | `pin_posts` | same; old `?tab=pin-posts` redirects |
| `bc_free_group_limit`, `bc_group_max_members`, `bc_allow_private_groups`, `bc_show_group_types` | Users & Groups tab | `groups` | move fields; tab keeps its Users section (renamed "Members") |

Because the stored option names are identical, existing values are preserved
with no migration. Old sidebar tab keys stay valid (redirect), so bookmarks
and any deep links keep working.

## 5. New settings matrix (each wired at a verified read point)

### Free modules

| Module | Setting | Option | Default | Wired where |
|---|---|---|---|---|
| Messages | Who can start a conversation | `bc_messages_who_can_message` (everyone/friends) | everyone | conversation-create REST permission |
| Media | Max image size (MB) | `bc_media_max_image_mb` | 5 (current constant) | `MediaModule` upload validation |
| Media | Max video size (MB) | `bc_media_max_video_mb` | current constant | same |
| Media | Max attachments per post | `bc_media_max_per_post` | current behaviour | upload/attach validation |
| Birthdays | Upcoming window (days) | `bc_birthdays_upcoming_days` | 7 | `BirthdayWidget` query |
| Birthdays | Post an automatic birthday wish | `bc_birthdays_show_in_widget` etc. | on | widget render |
| Groups | (relocated set, above) | — | — | already wired |
| Forum | Topics per page | `bc_forum_topics_per_page` | 20 | free `ForumModule` list query |

### Pro modules

| Module | Setting | Option | Default | Wired where |
|---|---|---|---|---|
| Stories | Story lifetime (hours) | `bc_story_lifetime_hours` | 24 | `StoriesModule` create (`expires_at`) |
| Stories | Allowed story types | `bc_story_types_*` (text/photo/video) | all on | create validation + composer buttons |
| Events | Who can create events | `bc_events_who_can_create` (members/admins) | members | events REST create permission |
| Polls | Max options per poll | `bc_polls_max_options` | 10 | poll create validation + composer |
| Scheduling | Max days ahead | `bc_schedule_max_days` | 365 | feeds existing `bc_schedule_max_ahead` filter |
| Scheduling | Max pending per member | `bc_schedule_max_pending` | 0 (unlimited) | schedule-create validation |
| GIF | Content rating | `bc_giphy_rating` (g/pg/pg-13/r) | g | Giphy API request args |
| Profile Views | Retention (days) | `bc_profile_views_retention_days` | 0 (keep all) | repository cleanup/query |
| Reshare | Notify original author | `bc_reshare_notify_author` | on | reshare notification dispatch in `FeedModule` |
| Reactions | panel links to the Reaction manager (existing admin) + intro | — | — | navigation only |
| Push Notifications | panel embeds/links existing push admin settings | — | — | navigation only |
| Feelings / Bookmarks / Tag friends / Link previews / Location / Pin Posts / Forum Pro | relocated / existing options only | — | — | already wired |

Any setting listed above is only shipped together with its runtime read —
never a dead option (project rule 6).

## 6. Backward compatibility & safety

1. No option renamed, no default changed for existing options.
2. `bc_disabled_modules` mechanics untouched; module toggle form identical.
3. Old tabs `forum` / `pin-posts` 302-redirect to their module panels via the
   existing tab-validation path — no 404, no dead links.
4. Moving a `register_setting` to a new group is safe: `options.php` validates
   the submitted group; values in `wp_options` are untouched.
5. Free plugin never fatals without Pro: registry entries for Pro modules are
   added by Pro classes via filter; free plugin only renders what's registered.
6. Locked Pro modules keep today's behaviour (toggle disabled, PRO pill);
   their panels show an upgrade prompt instead of editable fields.
7. Topbar search / save-button / dirty-tracking JS in settings.php operates on
   whatever forms are present — panels reuse the same markup so it keeps working.

## 7. Implementation order

1. Framework (free): registry helper, panel routing + generic renderer in
   `settings.php`, gear buttons, Free/Pro grouping + filter chips, redirects.
2. Free module panels + wiring (Groups relocation, Forum, Messages, Media,
   Birthdays).
3. Pro relocations (GIF, Location, Tags, Link Preview, Forum Pro, Pin Posts).
4. Pro new settings + wiring (Stories, Events, Polls, Scheduling, Profile
   Views, Reshare, Reactions/Push navigation panels).
5. Verification.

## 8. Verification checklist

- `php -l` on every changed file.
- grep: every new `get_option( 'bc_…' )` has a matching `register_setting`.
- Old URLs: `?tab=forum`, `?tab=pin-posts` redirect correctly.
- Modules toggle save posts unchanged payload (`bc_save_modules` nonce).
- Appearance / Feed / Users & Groups tabs still save their remaining fields.
- Free plugin loads with Pro deactivated (no missing-class/filter fatals).
- Each new option's default preserves today's behaviour when unset.
