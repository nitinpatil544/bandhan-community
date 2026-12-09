# Member Profiles (Free)

Public member profiles with avatar, cover, bio, activity, and an **Edit Profile** tab (name, nickname, social links).

## How to use

- **Members:** open your profile from the dashboard, use the **Edit Profile** tab to change display name, nickname, bio, and social links; upload avatar and cover images.

## Admin settings

- `bndc_avatar_max_size_kb` — max avatar upload size.
- `bndc_profile_bio_limit` — bio character limit (also filterable via `bndc_profile_bio_limit`).

## Developer reference

- REST: `GET/POST /users/{id}/profile`.
- Filters: `bndc_rest_profile_response`, `bndc_user_avatar_url`, `bndc_format_member`.
- Actions: `bndc_before_profile_update`, `bndc_after_profile_update`, `bndc_profile_avatar_updated`, `bndc_profile_cover_updated`.
- Tables: `bndc_profile_fields`, `bndc_profile_field_values`.
- Shortcodes: `[bndc_profile]`, `[bndc_members]`.
