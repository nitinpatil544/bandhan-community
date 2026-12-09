# Follow (Free)

One-way following between members (follower/following lists), separate from Friends.

## How to use

- **Members:** click **Follow** on a profile; followers/following counts appear on profiles.

## Admin settings

- `bndc_enable_follow` — enable/disable following (Settings → Users & Groups).

## Developer reference

- REST: `POST/DELETE /users/{id}/follow`, `GET /users/{id}/followers`, `GET /users/{id}/following`, `GET /follow/status/{id}`.
- Actions: `bndc_user_followed`, `bndc_user_unfollowed`.
- Table: `bndc_follows`.
- Module: `includes/Modules/Follow/FollowModule.php`.
