# Bandhan Community — Hook Reference

All action and filter hooks provided by the Bandhan Community plugin.
Developers can use these to extend or modify plugin behaviour without editing core files.

---

## Action Hooks

### Profile

| Hook | Parameters | Description | Since |
|------|-----------|-------------|-------|
| `bndc_before_profile_update` | `$user_id (int)`, `$data (array)` | Fires before a profile is updated. | 1.0.0 |
| `bndc_after_profile_update` | `$user_id (int)`, `$data (array)` | Fires after a profile is updated. | 1.0.0 |
| `bndc_profile_avatar_updated` | `$user_id (int)`, `$attachment_id (int)` | Fires when a user uploads a new avatar. | 1.0.0 |

### Feed / Activity

| Hook | Parameters | Description | Since |
|------|-----------|-------------|-------|
| `bndc_before_activity_posted` | `$activity_data (array)`, `$user_id (int)` | Fires before a new post is saved. | 1.0.0 |
| `bndc_after_activity_posted` | `$activity_id (int)`, `$activity_data (array)` | Fires after a new post is saved. | 1.0.0 |
| `bndc_activity_deleted` | `$activity_id (int)`, `$user_id (int)` | Fires when a post is deleted. | 1.0.0 |
| `bndc_activity_liked` | `$activity_id (int)`, `$user_id (int)`, `$reaction_type (string)` | Fires when a user reacts to a post. | 1.0.0 |
| `bndc_activity_unliked` | `$activity_id (int)`, `$user_id (int)` | Fires when a user removes a reaction. | 1.0.0 |
| `bndc_comment_added` | `$comment_id (int)`, `$activity_id (int)`, `$user_id (int)` | Fires when a comment is posted. | 1.0.0 |
| `bndc_comment_deleted` | `$comment_id (int)`, `$activity_id (int)` | Fires when a comment is deleted. | 1.0.0 |

### Groups

| Hook | Parameters | Description | Since |
|------|-----------|-------------|-------|
| `bndc_group_created` | `$group_id (int)`, `$creator_id (int)`, `$group_data (array)` | Fires after a group is created. | 1.0.0 |
| `bndc_group_updated` | `$group_id (int)`, `$group_data (array)` | Fires after a group is updated. | 1.0.0 |
| `bndc_group_deleted` | `$group_id (int)` | Fires when a group is deleted. | 1.0.0 |
| `bndc_member_joined_group` | `$user_id (int)`, `$group_id (int)`, `$role (string)` | Fires when a user joins a group. | 1.0.0 |
| `bndc_member_left_group` | `$user_id (int)`, `$group_id (int)` | Fires when a user leaves a group. | 1.0.0 |
| `bndc_member_role_changed` | `$user_id (int)`, `$group_id (int)`, `$old_role (string)`, `$new_role (string)` | Fires when a member's role changes. | 1.0.0 |

### Friends / Connections

| Hook | Parameters | Description | Since |
|------|-----------|-------------|-------|
| `bndc_friend_request_sent` | `$sender_id (int)`, `$receiver_id (int)` | Fires when a friend request is sent. | 1.0.0 |
| `bndc_friend_request_accepted` | `$user_id (int)`, `$friend_id (int)` | Fires when a friend request is accepted. | 1.0.0 |
| `bndc_friend_request_rejected` | `$user_id (int)`, `$requester_id (int)` | Fires when a friend request is rejected. | 1.0.0 |
| `bndc_friendship_removed` | `$user_id (int)`, `$friend_id (int)` | Fires when two users unfriend. | 1.0.0 |
| `bndc_user_blocked` | `$blocker_id (int)`, `$blocked_id (int)` | Fires when a user is blocked. | 1.0.0 |

### Messaging

| Hook | Parameters | Description | Since |
|------|-----------|-------------|-------|
| `bndc_message_sent` | `$message_id (int)`, `$sender_id (int)`, `$conversation_id (int)` | Fires after a message is sent. | 1.0.0 |
| `bndc_message_read` | `$message_id (int)`, `$reader_id (int)` | Fires when a message is marked read. | 1.0.0 |
| `bndc_conversation_created` | `$conversation_id (int)`, `$participants (array)` | Fires when a conversation is started. | 1.0.0 |

### Notifications

| Hook | Parameters | Description | Since |
|------|-----------|-------------|-------|
| `bndc_notification_sent` | `$notification_id (int)`, `$recipient_id (int)`, `$type (string)` | Fires after a notification is queued. | 1.0.0 |
| `bndc_notification_read` | `$notification_id (int)`, `$user_id (int)` | Fires when a notification is marked read. | 1.0.0 |
| `bndc_all_notifications_read` | `$user_id (int)` | Fires when all notifications are cleared. | 1.0.0 |

### Settings page (public/views/settings/settings.php)

Additive render points inside the member Settings page, for modules that need their own self-contained panel (own markup, own REST calls) without touching the free settings form's own `form`/`save()` data flow. No-op when the owning module is inactive.

| Hook | Parameters | Description | Since |
|------|-----------|-------------|-------|
| `bndc_settings_notifications_extra` | — | Fires inside the Notifications card, after the built-in toggles. | 1.11.0 |
| `bndc_settings_privacy_extra` | — | Fires inside the Privacy card, after the built-in toggles. | 1.7.9 |

### Moderation

| Hook | Parameters | Description | Since |
|------|-----------|-------------|-------|
| `bndc_content_reported` | `$report_id (int)`, `$reporter_id (int)`, `$content_type (string)`, `$content_id (int)` | Fires when content is reported. | 1.0.0 |
| `bndc_report_resolved` | `$report_id (int)`, `$moderator_id (int)`, `$action (string)` | Fires when a report is resolved. | 1.0.0 |
| `bndc_user_suspended` | `$user_id (int)`, `$moderator_id (int)`, `$reason (string)`, `$duration (int)` | Fires when a user is suspended. | 1.0.0 |

### Pro: Gamification

| Hook | Parameters | Description | Since |
|------|-----------|-------------|-------|
| `bndc_points_awarded` | `$user_id (int)`, `$points (int)`, `$reason (string)` | Fires when points are awarded. | Pro 1.0.0 |
| `bndc_badge_awarded` | `$user_id (int)`, `$badge_id (int)` | Fires when a badge is awarded. | Pro 1.0.0 |
| `bndc_level_up` | `$user_id (int)`, `$old_level (int)`, `$new_level (int)` | Fires when a user levels up. | Pro 1.0.0 |

### Pro: Push Notifications

See the Pro add-on documentation for the full architecture. `NotificationEvent`/`ChannelInterface` types referenced below live in `BandhanCommunity\Modules\PushNotifications` (Pro plugin).

| Hook | Parameters | Description | Since |
|------|-----------|-------------|-------|
| `bndc_push_before_send` | `$event (NotificationEvent)` | Fires before an event is dispatched to any channel. | Pro 1.0.0 |
| `bndc_push_after_send` | `$event (NotificationEvent)`, `$queued_count (int)` | Fires after an event's delivery rows have been queued (and, if immediate, attempted). | Pro 1.0.0 |
| `bndc_push_subscribed` | `$user_id (int)`, `$subscription_id (int)` | Fires when a member subscribes a browser/device. | Pro 1.0.0 |
| `bndc_push_unsubscribed` | `$user_id (int)` | Fires when a member unsubscribes. | Pro 1.0.0 |
| `bndc_push_campaign_sent` | `$campaign_id (int)` | Fires when an admin campaign finishes fanning out and sending. | Pro 1.0.0 |

### Pro: Profile Views

Lives in `BandhanCommunity\Modules\ProfileViews` (Pro plugin). Table `bndc_profile_views` created in migration 0022 of the base plugin.

| Hook | Parameters | Description | Since |
|------|-----------|-------------|-------|
| `bndc_profile_viewed` | `$viewed_user_id (int)`, `$viewer_id (int)`, `$is_anonymous (bool)` | Fires when a member views another member's profile (recorded once per calendar day per viewer, not on every page load). | Pro 1.0.0 |
| `bndc_profile_views_privacy_saved` | `$user_id (int)`, `$input (array)` | Fires after a member updates their Profile Views privacy settings. | Pro 1.0.0 |

### Free: Birthdays

Lives in `BandhanCommunity\Modules\Birthdays` (base plugin). Table `bndc_member_birthdays` created in migration 0023. Birthday fields (`birthday_month`, `birthday_day`, `birthday_year`, `birthday_show_year`, `birthday_privacy`) ride along on the existing `PUT /users/{id}/profile` request from the Edit Profile form and are persisted via `bndc_after_profile_update` — there is no separate REST route for this module.

| Hook | Parameters | Description | Since |
|------|-----------|-------------|-------|
| `bndc_birthday_saved` | `$user_id (int)` | Fires after a member saves (or clears) their birthday. | 1.8.0 |

---

## Filter Hooks

### Feed

| Filter | Parameters | Return | Description | Since |
|--------|-----------|--------|-------------|-------|
| `bndc_activity_content` | `$content (string)`, `$activity_id (int)`, `$user_id (int)` | `string` | Filter rendered activity content. | 1.0.0 |
| `bndc_feed_query_args` | `$args (array)`, `$user_id (int)`, `$context (string)` | `array` | Modify feed query arguments. | 1.0.0 |
| `bndc_feed_items` | `$activities (array)`, `$user_id (int)` | `array` | Filter feed items before return. | 1.0.0 |
| `bndc_registered_activity_types` | `$types (array)` | `array` | Register custom activity types. | 1.0.0 |

### Profile

| Filter | Parameters | Return | Description | Since |
|--------|-----------|--------|-------------|-------|
| `bndc_profile_fields` | `$fields (array)`, `$user_id (int)` | `array` | Add or remove profile fields. | 1.0.0 |
| `bndc_profile_tabs` | `$tabs (array)`, `$user_id (int)` | `array` | Add or remove profile page tabs. Each entry is either a plain string label (core tabs) or `[ 'label' => …, 'template' => … ]` to render your own panel — `template` may be an absolute file path or a path relative to `public/views/` (theme-overridable via `bndc_get_template()`). See "Add a custom profile tab" below. | 1.0.0 (array form: 1.7.9) |
| `bndc_user_avatar_url` | `$url (string)`, `$user_id (int)`, `$size (int)` | `string` | Override the avatar URL. | 1.0.0 |
| `bndc_profile_bio_limit` | `$limit (int)`, `$user_id (int)` | `int` | Override bio character limit. | 1.0.0 |

### Groups

| Filter | Parameters | Return | Description | Since |
|--------|-----------|--------|-------------|-------|
| `bndc_group_role_capabilities` | `$caps (array)`, `$role (string)`, `$group_id (int)` | `array` | Modify capabilities per role. | 1.0.0 |
| `bndc_group_tabs` | `$tabs (array)`, `$group_id (int)` | `array` | Add or remove group tabs. | 1.0.0 |

### Notifications

| Filter | Parameters | Return | Description | Since |
|--------|-----------|--------|-------------|-------|
| `bndc_notification_message` | `$message (string)`, `$type (string)`, `$data (array)` | `string` | Customise notification text. | 1.0.0 |
| `bndc_notification_link` | `$url (string)`, `$notification (object)` | `string` | Customise the destination URL when a notification is clicked. | 1.7.0 |
| `bndc_email_subject` | `$subject (string)`, `$type (string)`, `$data (array)` | `string` | Customise email subject. | 1.0.0 |
| `bndc_email_body` | `$body (string)`, `$type (string)`, `$data (array)`, `$recipient_id (int)` | `string` | Customise email body. | 1.0.0 |

### Permissions

| Filter | Parameters | Return | Description | Since |
|--------|-----------|--------|-------------|-------|
| `bndc_user_can_post` | `$can_post (bool)`, `$user_id (int)`, `$context (string)` | `bool` | Control posting permission. | 1.0.0 |
| `bndc_user_can_message` | `$can_message (bool)`, `$sender_id (int)`, `$recipient_id (int)` | `bool` | Control messaging permission. | 1.0.0 |
| `bndc_user_can_join_group` | `$can_join (bool)`, `$user_id (int)`, `$group_id (int)` | `bool` | Control group join permission. | 1.0.0 |

### REST API

| Filter | Parameters | Return | Description | Since |
|--------|-----------|--------|-------------|-------|
| `bndc_rest_activity_response` | `$response (array)`, `$activity (object)`, `$request (WP_REST_Request)` | `array` | Modify a REST activity response. | 1.0.0 |
| `bndc_rest_profile_response` | `$data (array)`, `$user_id (int)`, `$request (WP_REST_Request)` | `array` | Modify a REST profile response. | 1.0.0 |

### Misc

| Filter | Parameters | Return | Description | Since |
|--------|-----------|--------|-------------|-------|
| `bndc_template_path` | `$file (string)`, `$template (string)`, `$args (array)` | `string` | Override any template file path. | 1.0.0 |
| `bndc_registered_modules` | `$modules (Module[])`, `$plugin (Plugin)` | `Module[]` | Add or remove modules at boot. | 1.0.0 |
| `bndc_is_pro_active` | `$is_pro (bool)` | `bool` | Return true to activate Pro features. | Pro 1.0.0 |

### Pro: Push Notifications

| Filter | Parameters | Return | Description | Since |
|--------|-----------|--------|-------------|-------|
| `bndc_push_channels` | `$channels (array<string,ChannelInterface>)` | `array` | Register/remove delivery channels (default: `web_push`). This is the extension point for future Android/iOS/SMS/Webhook channels. | Pro 1.0.0 |
| `bndc_push_notification_types` | `$types (array<string,string>)` | `array` | Register additional triggerable event types (id => admin label) so they appear on the Triggers admin tab. | Pro 1.0.0 |
| `bndc_push_audience_resolvers` | `$user_ids (int[])`, `$type (string)`, `$params (array)`, `$per_page (int)`, `$offset (int)` | `int[]` | Register a custom audience/segment resolver for admin targeting. | Pro 1.0.0 |
| `bndc_push_payload` | `$wire (array)`, `$payload (array)` | `array` | Modify the final Web Push wire payload (`{title,body,icon,badge,url,tag,data}`) right before it's encrypted and sent. | Pro 1.0.0 |
| `bndc_push_should_send` | `$should_send (bool)`, `$event (NotificationEvent)` | `bool` | Return false to block an event from being dispatched at all. | Pro 1.0.0 |
| `bndc_push_event_category` | `$category (string)`, `$type (string)` | `string` | Map an event type to its member-preference category. | Pro 1.0.0 |
| `bndc_push_user_wants_category` | `$wants (bool)`, `$user_id (int)`, `$category (string)` | `bool` | Override whether a specific user wants pushes of a given category. | Pro 1.0.0 |
| `bndc_push_categories_list` | `$categories (string[])` | `array` | Add/remove categories shown in the member preferences panel. | Pro 1.0.0 |
| `bndc_push_service_worker_script` | `$script (string)` | `string` | Override the service worker JS served at `/bc-push-sw.js`. | Pro 1.0.0 |
| `bndc_push_audience_count` | `$count (int)`, `$type (string)`, `$params (array)` | `int` | Provide a recipient count for a custom audience type. | Pro 1.0.0 |

### Pro: Profile Views

| Filter | Parameters | Return | Description | Since |
|--------|-----------|--------|-------------|-------|
| `bndc_profile_view_should_track` | `$should_track (bool)`, `$viewed_user_id (int)`, `$viewer_id (int)` | `bool` | Final say on whether a profile view gets recorded. Return false to block tracking for a given pair. | Pro 1.0.0 |
| `bndc_profile_views_stats` | `$stats (array)`, `$user_id (int)`, `$range (string)` | `array` | Modify computed stats (`total_views`, `unique_visitors`, `trend`) before they are cached/returned. | Pro 1.0.0 |
| `bndc_profile_views_retention_days` | `$days (int)` | `int` | How many days of profile-view history to keep before the daily cleanup cron prunes older rows. Default 365. | Pro 1.0.0 |

The module itself can be switched off from Settings → Modules (`bndc_is_module_enabled( 'profile_views' )`), which also removes its tab, tracking beacon, and REST routes entirely — the standard mechanism already shared by every other toggleable module (see `bndc_toggleable_modules()` in `includes/helpers.php`), not a separate filter.

### Free: Birthdays

| Filter | Parameters | Return | Description | Since |
|--------|-----------|--------|-------------|-------|
| `bndc_birthday_should_save` | `$should_save (bool)`, `$user_id (int)`, `$data (array)` | `bool` | Final say on whether a submitted birthday gets persisted. Return false to veto storage for a given user/request. | 1.8.0 |
| `bndc_birthday_upcoming_days` | `$days (int)` | `int` | How many days ahead the "Upcoming" section of the widget looks. Default 7. | 1.8.0 |
| `bndc_birthday_widget_limit` | `$limit (int)` | `int` | Max entries shown per section (Today / Upcoming) in the widget, classic widget, and shortcode. Default 6. | 1.8.0 |

Also switchable from Settings → Modules (`bndc_is_module_enabled( 'birthdays' )`), which removes the dashboard card, classic widget, shortcode, and the birthday fields on Edit Profile entirely.

---

## Example Usage

### Add a custom profile tab

```php
add_filter( 'bndc_profile_tabs', function( array $tabs, int $user_id ): array {
    $tabs['portfolio'] = [
        'label'    => __( 'Portfolio', 'my-plugin' ),
        'template' => 'my-plugin/profile-portfolio.php',
    ];
    return $tabs;
}, 10, 2 );
```

### Extend the feed query (e.g. filter by category)

```php
add_filter( 'bndc_feed_query_args', function( array $args, int $user_id, string $context ): array {
    if ( 'rest' === $context ) {
        $args['type'] = 'photo'; // Show photo posts only.
    }
    return $args;
}, 10, 3 );
```

### Award points on post creation (Pro hook consumer)

```php
add_action( 'bndc_after_activity_posted', function( int $activity_id, array $data ): void {
    do_action( 'bndc_points_awarded', $data['user_id'], 10, 'created_post' );
}, 10, 2 );
```
