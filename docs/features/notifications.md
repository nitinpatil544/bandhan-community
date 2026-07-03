# Notifications (Free)

In-app notifications with a header bell, filter tabs (Comments / Reactions / Social / Events / Messages) with per-tab counts, optional email notifications, and an optional notification sound.

## How to use

- **Members:** the bell shows unread count; the notifications page filters by category; mark single/all as read. If the admin allows it, members can toggle the notification sound in their settings.

## Admin settings (Settings → Notifications)

- `bc_email_notifications` — send email notifications.
- `bc_notification_sound` — global chime on new notification/message (WebAudio beep in `bc-header.js`).
- `bc_sound_member_control` — let members override the sound per account.

## Developer reference

- REST: `GET /notifications`, `POST /notifications/{id}/read`, `POST /notifications/read-all`, `POST /notifications/bulk`, `GET /notifications/unread-count`, `GET /notifications/filter-counts`.
- Filters: `bc_notification_link`, `bc_notification_filter_categories`, `bc_email_subject`, `bc_email_body`.
- Actions: `bc_notification_sent`, `bc_notification_read`, `bc_all_notifications_read`, `bc_notifications_bulk`.
- Table: `bc_notifications`.
- Shortcodes: `[bc_notifications]`, `[bc_notification_bell]`.
