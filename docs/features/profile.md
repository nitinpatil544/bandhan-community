# Member Profiles (Free)

Public member profiles with avatar, cover, bio, activity, and an **Edit Profile** tab (name, nickname, social links).

## How to use

- **Members:** open your profile from the dashboard, use the **Edit Profile** tab to change display name, nickname, bio, and social links; upload avatar and cover images.

## Admin settings

- `bc_avatar_max_size_kb` — max avatar upload size.
- `bc_profile_bio_limit` — bio character limit (also filterable via `bc_profile_bio_limit`).

## Developer reference

- REST: `GET/POST /users/{id}/profile`.
- Filters: `bc_rest_profile_response`, `bc_user_avatar_url`, `bc_format_member`.
- Actions: `bc_before_profile_update`, `bc_after_profile_update`, `bc_profile_avatar_updated`, `bc_profile_cover_updated`.
- Tables: `bc_profile_fields`, `bc_profile_field_values`.
- Shortcodes: `[bc_profile]`, `[bc_members]`.
