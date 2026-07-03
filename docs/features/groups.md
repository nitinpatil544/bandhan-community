# Groups (Free)

Member-created groups with their own feeds, member lists, roles, invites, avatars/covers, and a Media tab. Toggleable module.

## How to use

- **Members:** create a group from the Groups section, invite members, post in the group feed. Group admins/mods manage members and roles.
- **Privacy:** public and (if allowed) private groups.

## Admin settings (Settings → Users & Groups)

- `bc_allow_private_groups` — allow private groups.
- `bc_group_max_members` — member cap per group.
- `bc_free_group_limit` — group creation limit on the free plan (filter: `bc_free_group_limit`).

## Developer reference

- REST: `GET/POST /groups`, `GET/POST/DELETE /groups/{id}`, `/groups/{id}/members`, `/groups/{id}/members/{user_id}`, `/groups/{id}/members/{user_id}/role`, `/groups/{id}/invites`, `/groups/{id}/invite-candidates`, `GET /users/{id}/groups`.
- Filters: `bc_group_create_data`, `bc_group_update_data`, `bc_groups_query_args`, `bc_format_group`, `bc_user_can_join_group`.
- Actions: `bc_group_created`, `bc_group_updated`, `bc_group_deleted`, `bc_member_joined_group`, `bc_member_left_group`, `bc_member_removed_from_group`, `bc_group_member_invited`, `bc_group_member_role_changed`, `bc_group_avatar_updated`, `bc_group_cover_updated`.
- Tables: `bc_groups`, `bc_group_members`.
- Shortcode: `[bc_groups]`.
