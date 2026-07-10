# Profile Fields system

Design record: `docs/profile-fields-plan.md`. This page documents how the
shipped system works and how to extend it.

## What admins get

BuddyCommunity → Profile Fields: create/edit/reorder (drag-and-drop),
enable/disable and delete custom fields; group them (Personal, Social,
Professional, Gaming, or any custom key); choose placements (registration
form, profile edit page, public profile About tab, member directory — or
none of those for admin-only storage); set default visibility (Everyone /
Members / Friends / Only me / Admins) and optionally let members override it
per field; validation (required — everywhere or registration-only, min/max
length, numeric range, regex pattern, unique value); placeholder, default
value and help text; live form preview; import/export of definitions as
portable JSON (slug-keyed, so exports move between sites).

Feature settings on the same screen: default visibility for new fields and
the global member-privacy-override switch (`bc_pf_default_privacy`,
`bc_pf_member_privacy_enabled`).

## Field types

text, textarea, number, email, url, phone, date, select, multiselect, radio,
checkbox, toggle. The registry is `FieldTypes::all()`; `file` is reserved for
a future release (registry/renderer/storage are already shaped for it).

## Where values flow

- Registration: fields placed on "register" render inside the auth popup via
  the `bc_auth_register_fields` action; `bc-auth.js` serialises them into the
  `bc_register` payload; `bc_register_pre_insert_error` validates BEFORE the
  account is created; values are stored on `bc_auth_user_registered`.
- Profile edit: fields placed on "edit" render into the Edit Profile tab and
  save through the existing `PUT /users/{id}/profile` call (`fields` map,
  plus `fields_privacy` for member overrides). Validation errors return the
  first message plus a per-field map in `data.fields`.
- About tab / directory: privacy-filtered display via `FieldRenderer::display()`.
  Directory values ride on the `/search/members` response (`profile_fields`),
  loaded with one batched query per page.
- Member privacy: `POST /profile-fields/privacy` (`field_id`, `privacy`;
  empty string clears the override).

## Storage

`bc_profile_fields` (definitions; JSON `settings`/`placements` columns added
by migration 0024) and `bc_profile_field_values` (one row per user+field;
multi-value types stored as a JSON array in the existing `value` column; a
`privacy` column holds member overrides). Definitions are cached (object
cache + version option); a user's values load with a single query.

## Extending

Add a field type (one filter entry — label, sanitizer, validator, renderer
template key):

```php
add_filter( 'bc_profile_field_types', function ( array $types ): array {
	$types['color'] = [
		'label'       => __( 'Colour', 'my-plugin' ),
		'has_options' => false,
		'multi'       => false,
		'input'       => 'text',
		'input_type'  => 'color',
		'sanitize'    => fn( $v ) => sanitize_hex_color( (string) $v ) ?: '',
		'validate'    => '__return_true',
	];
	return $types;
} );
```

Hooks: `bc_profile_field_types`, `bc_profile_fields` (loaded definitions),
`bc_profile_field_can_view` (per-view decision — e.g. implement a custom
relationship level), `bc_profile_field_saved`, `bc_profile_field_deleted`,
`bc_profile_fields_registered_values_saved`, `bc_auth_register_fields`
(render into the register form), `bc_register_pre_insert_error` (abort
registration), `bc_search_members_results` (directory rows).

## Backward compatibility

No column was renamed or removed; `is_public` is backfilled into `privacy`.
The profile REST payloads keep their shapes. With zero custom fields defined,
registration, profile editing and the directory behave exactly as before.
