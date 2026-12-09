# REST API Reference

Base URL: `/wp-json/bandhan-community/v1/` (namespace constant `BNDC_REST_NS`). Write endpoints require a `wp_rest` nonce (`X-WP-Nonce` header) or an Application Password.

## Free endpoints

### Feed & comments
```
GET/POST   /feed                          List feed / create post
GET/DELETE /feed/{id}                     Single activity
POST       /feed/{id}/share               Reshare (feature gated by Pro)
GET/POST   /feed/{id}/comments            Comments
POST/DELETE /comments/{id}                Edit/delete comment
GET/POST   /reactions, /reactions/{id}, /reactions/{id}/users
```

### Users, friends, follow
```
GET/PUT /users/{id}/profile
GET/POST /users/{id}/friends, /users/{id}/friends/{fid}
GET /friends/requests, /friends/status/{id}
POST/DELETE /users/{id}/follow ; GET /users/{id}/followers, /users/{id}/following, /follow/status/{id}
POST /users/{id}/block
GET /users/{id}/groups
GET/POST /me/settings
```

### Groups
```
GET/POST /groups ; GET/POST/DELETE /groups/{id}
/groups/{id}/members, /groups/{id}/members/{user_id}, /groups/{id}/members/{user_id}/role
/groups/{id}/invites, /groups/{id}/invite-candidates
```

### Forum
```
GET/POST /forums, /forums/{id}, /forums/{id}/topics
/topics/{id}, /topics/{id}/replies, /replies/{id}
```

### Media, messages, notifications, misc
```
GET/POST /media ; /media/{id}, /media/user/{user_id}, /media/group/{group_id}, /media/activity/{activity_id}
GET/POST /messages ; /messages/{conversation_id}, /messages/{conversation_id}/read, /messages/unread-count
GET /notifications ; /notifications/{id}/read, /notifications/read-all, /notifications/bulk,
    /notifications/unread-count, /notifications/filter-counts
GET /search, /search/members
GET /hashtags/trending
GET/POST /reports, /reports/{id}
```

## Pro endpoints (Bandhan Community Pro)

```
Events:      /events, /events/{id}, /events/{id}/rsvp, /events/{id}/attendees, /events/cover
Stories:     /stories, /stories/{id}, /stories/{id}/viewers
Polls:       /polls, /polls/{id}, /polls/{id}/vote
Feed extras: /feed/{id}/bookmark|feeling|gif|location|pin|reschedule, /feed/scheduled
Reactions:   /reactions/react, /reactions/types
Forum Pro:   /topics/{id}/subscription|best-answer|sticky|lock, /replies/{id}/reactions,
             /groups/{id}/forum, /groups/{id}/forum/toggle
Gamification:/gamification/badges|leaderboard|award, /gamification/users/{id}
GIF:         /gif/search, /gif/trending          (Giphy key required)
Location:    /location/search
Tags:        /tags/users
Types:       /member-types…, /group-types…, /users/{user_id}/member-types…
Membership:  /membership/plans…, /membership/my-plan|upgrade|cancel|restrictions…,
             /membership/admin/members…, /groups/{id}/membership-tiers…, /groups/{id}/membership/me|members
Push:        /push/subscribe|unsubscribe|preferences|vapid-public-key, /push/admin/…
WooCommerce: /woocommerce/products
```

Per-feature request/response details: see `docs/features/`.
