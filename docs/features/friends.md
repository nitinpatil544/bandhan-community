# Friends (Free)

Friend requests and connections between members. Toggleable module.

## How to use

- **Members:** send a friend request from a member's profile or the members directory; accept/reject incoming requests; view friends on profiles.

## Admin settings

- Enable/disable in **Settings → Modules** ("Friends").

## Developer reference

- REST: `GET /friends/requests`, `GET /friends/status/{id}`, `GET /users/{id}/friends`, `POST/DELETE /users/{id}/friends/{fid}`.
- Actions: `bndc_friend_request_sent`, `bndc_friend_request_accepted`, `bndc_friend_request_rejected`, `bndc_friendship_removed`.
- Table: `bndc_friendships`.
- Module: `includes/Modules/Friends/FriendsModule.php`.
