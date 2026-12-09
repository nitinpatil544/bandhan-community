# Notifications (Free)

In-app notifications with a header bell, filter tabs (Comments / Reactions / Social / Events / Messages) with per-tab counts, optional email notifications, and an optional notification sound.

## How to use

- **Members:** the bell shows unread count; the notifications page filters by category; mark single/all as read. If the admin allows it, members can toggle the notification sound in their settings.

## Admin settings (Settings → Notifications)

- `bndc_email_notifications` — send email notifications.
- `bndc_notification_sound` — global chime on new notification/message (WebAudio beep in `bc-header.js`).
- `bndc_sound_member_control` — let members override the sound per account.

## Developer reference

- REST: `GET /notifications`, `POST /notifications/{id}/read`, `POST /notifications/read-all`, `POST /notifications/bulk`, `GET /notifications/unread-count`, `GET /notifications/filter-counts`.
- Filters: `bndc_notification_link`, `bndc_notification_filter_categories`, `bndc_email_subject`, `bndc_email_body`.
- Actions: `bndc_notification_sent`, `bndc_notification_read`, `bndc_all_notifications_read`, `bndc_notifications_bulk`.
- Table: `bndc_notifications`.
- Shortcodes: `[bndc_notifications]`, `[bndc_notification_bell]`.
