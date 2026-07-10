# Profile Fields System — Implementation Plan

Status: approved for implementation
Date: 2026-07-10
Scope: buddycommunity (free plugin)

## 1. Current-state audit

What already exists and MUST keep working unchanged:

- Tables `bc_profile_fields` (group, name, slug, type, options JSON, is_required,
  is_public, sort_order) and `bc_profile_field_values` (user_id+field_id unique,
  value) — created in migration 0003, listed in `bc_uninstall_table_list()`,
  but with no admin UI and only a naive read/write in `ProfileRepository`.
- Identity/system fields (display name, nickname, first/last, headline, bio,
  location, website, social links) live in `wp_users` / user meta and are
  edited on the profile Edit tab via `PUT /users/{id}/profile`
  (`ProfileModule::rest_update_profile`). That endpoint ALREADY accepts a
  `fields: {field_id: value}` map and persists it via
  `ProfileRepository::update_custom_fields()`.
- Registration is the Auth popup → `admin-ajax bc_register` →
  `AuthModule::ajax_register()` (validate, `wp_insert_user`).
- Admin CRUD page pattern: ReactionsModule (`admin_menu` submenu +
  `admin_post_*` form handlers + bc-admin CSS components).
- Members directory: `public/views/profile/members.php` cards fed by a REST
  members list.

## 2. Design decisions

### 2.1 System vs custom fields

Identity fields stay exactly where they are (user meta / wp_users) — zero
migration, zero regression risk. The Profile Fields engine manages CUSTOM
fields in the existing tables. The admin manager lists the system fields
read-only (label + "System" badge) so admins see the whole form in one place.

### 2.2 Schema (migration 0024 — additive ALTERs only)

`bc_profile_fields` gains:

| Column | Type | Purpose |
|---|---|---|
| `description` | TEXT NULL | Help text under the input |
| `settings` | JSON NULL | placeholder, default, validation {min_len,max_len,min,max,regex,unique}, required_scope (always/register), extensible |
| `placements` | JSON NULL | subset of ["register","edit","public","directory"] (admin-only = none of public/directory) |
| `privacy` | VARCHAR(20) 'public' | public / members / friends / private / admin |
| `member_privacy` | TINYINT(1) 0 | member may override privacy for this field |
| `is_enabled` | TINYINT(1) 1 | soft disable without deleting values |
| `is_system` | TINYINT(1) 0 | reserved for future system-field registry |
| `updated_at` | DATETIME NULL | |

`bc_profile_field_values` gains `privacy VARCHAR(20) NULL` (member override)
and `KEY field_id (field_id)` (unique-value checks, directory batch loads).

Existing columns keep their meaning (`is_public` maps to privacy fallback for
rows created pre-migration; the migration backfills `privacy` from it).

### 2.3 Architecture (includes/Modules/Profile/Fields/)

| Class | Responsibility |
|---|---|
| `FieldTypes` | Static registry of field types (text, textarea, number, email, url, phone, date, select, multiselect, radio, checkbox, toggle; `file` reserved). Each type: label, has_options flag, sanitizer, validator, display formatter. Extensible via `bc_profile_field_types` filter — a new type is ONE array entry. |
| `FieldRepository` | CRUD + reorder + import/export on `bc_profile_fields`. Definition list cached in the object cache (version-keyed, invalidated on write). |
| `FieldValueRepository` | Read all values for a user in one query; sanitize-per-type writes; unique-value lookup; per-value privacy. |
| `FieldValidator` | required (+scope), min/max length, numeric min/max, regex, unique, choice whitelist. Returns WP_Error keyed per field for inline messages. |
| `FieldPrivacy` | `can_view(field, value_privacy, owner_id, viewer_id)`. Levels: public → members → friends (delegates to FriendRepository when Friends module on; treated as members otherwise = future-ready) → private (owner) → admin. Filterable (`bc_profile_field_can_view`). |
| `FieldRenderer` | Input HTML for edit/registration contexts + safe display HTML for the About tab / directory (per-type escaping and formatting). |
| `FieldsAdmin` | Admin page `bc-profile-fields`: list grouped by field group, drag-and-drop ordering, add/edit form (progressive disclosure), enable/disable, delete (with value count warning), search filter, import/export JSON, live preview, feature settings (default privacy, member override). |
| `ProfileFieldsEngine` | Facade the module + integrations call: `fields_for(context)`, `values_for(user, viewer)`, `save(user, input, context)`. |

Everything hangs off the existing `ProfileModule` (registered from its
`register()`), so no new top-level module id is needed and the feature ships
with Profile — but all engine behaviour is additive and no existing method
signature changes.

### 2.4 Integration points (all additive)

1. Registration: new `bc_auth_register_fields` action inside the popup's
   register form renders fields placed in "register"; `ajax_register()`
   validates them via FieldValidator before `wp_insert_user` and saves values
   after, via a new `bc_user_registered` action if absent.
2. Profile edit tab: dynamic fields rendered after the built-in inputs
   (placement "edit"), bound to `form.fields[id]` in the existing Alpine form;
   saved through the existing `PUT /users/{id}/profile` — the handler now
   routes `data['fields']` through FieldValidator + typed sanitizers instead
   of the old blanket `sanitize_text_field` (same endpoint, stricter = safer;
   unknown ids ignored as before).
3. About tab: fields placed "public" rendered with privacy filtering.
4. Directory: fields placed "directory" added to the members REST payload
   (batched IN query) and shown on member cards.
5. Member privacy: eligible fields get a visibility select on the Edit tab.

### 2.5 Admin & module wiring

- Submenu "Profile Fields" under BuddyCommunity (pattern: Reactions manager).
- `bc_module_settings_panels` entry for `profile` … not applicable (profile is
  core); instead the admin page is linked from Settings → Users tab and menu.
- Feature options: `bc_pf_default_privacy`, `bc_pf_member_privacy_enabled`
  stored via the admin page's own form (feature-scoped settings, rule 7).

### 2.6 Performance

- One cached definitions load per request (`wp_cache` + version option so it
  survives object-cache-less installs via a single query on a tiny table).
- One query for a user's values; one batched IN query for directory pages.
- No JOIN changes to existing feed/member queries.

### 2.7 Hooks for third parties

`bc_profile_field_types` (filter), `bc_profile_fields` (filter, loaded defs),
`bc_profile_field_can_view` (filter), `bc_profile_field_saved` (action),
`bc_profile_fields_registered_values_saved` (action, registration),
`bc_auth_register_fields` (action, render), plus import/export JSON format
documented in docs/features/profile-fields.md.

## 3. Delivery order

1. Migration 0024 + FieldTypes + repositories + validator + privacy + renderer.
2. Engine facade + ProfileModule wiring (REST hardening of `fields`).
3. Admin manager page (CRUD, drag-drop, groups, search, import/export,
   preview, feature settings) + menu.
4. Registration + Edit tab + About tab + directory + member privacy.
5. Lint, regression checks (existing profile edit payloads, registration with
   zero custom fields must behave byte-identically), docs.

## 4. Backward compatibility checklist

- No column removed/renamed; all ALTERs additive with backfill.
- `PUT /users/{id}/profile` accepts the same payload; extra validation only
  applies to defined+enabled fields, unknown ids are ignored (as today).
- Registration with no custom fields = identical flow.
- `ProfileRepository` keeps its public methods (marked as legacy wrappers).
- Uninstall list already contains both tables — no change needed.
- Fields disabled/deleted never break rendering (values orphan-safe).
