# Groups (Free)

Member-created groups with their own feeds, member lists, roles, invites, avatars/covers, and a Media tab. Toggleable module.

## How to use

- **Members:** create a group from the Groups section, invite members, post in the group feed. Group admins/mods manage members and roles.
- **Privacy:** public and (if allowed) private groups.

## Admin settings (Settings → Users & Groups)

- `bndc_allow_private_groups` — allow private groups.
- `bndc_group_max_members` — member cap per group.
- `bndc_group_limit_per_member` — group creation limit on the free plan (filter: `bndc_group_limit_per_member`).

## Developer reference

- REST: `GET/POST /groups`, `GET/POST/DELETE /groups/{id}`, `/groups/{id}/members`, `/groups/{id}/members/{user_id}`, `/groups/{id}/members/{user_id}/role`, `/groups/{id}/invites`, `/groups/{id}/invite-candidates`, `GET /users/{id}/groups`.
- Filters: `bndc_group_create_data`, `bndc_group_update_data`, `bndc_groups_query_args`, `bndc_format_group`, `bndc_user_can_join_group`.
- Actions: `bndc_group_created`, `bndc_group_updated`, `bndc_group_deleted`, `bndc_member_joined_group`, `bndc_member_left_group`, `bndc_member_removed_from_group`, `bndc_group_member_invited`, `bndc_group_member_role_changed`, `bndc_group_avatar_updated`, `bndc_group_cover_updated`.
- Tables: `bndc_groups`, `bndc_group_members`.
- Shortcode: `[bndc_groups]`.
