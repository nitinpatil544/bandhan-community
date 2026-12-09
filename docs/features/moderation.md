# Moderation (Free)

Content reporting, user blocking, an optional profanity filter, and a Reports admin screen.

## How to use

- **Members:** report a post/comment from its menu; block a user from their profile.
- **Admins:** review reports at **Bandhan Community → Reports** (resolve or dismiss).

## Admin settings (Settings → Moderation)

- `bndc_profanity_filter_enabled` — filter flagged words.

## Developer reference

- REST: `GET/POST /reports`, `POST /reports/{id}` (resolve/dismiss), `POST /users/{id}/block`.
- Actions: `bndc_content_reported`, `bndc_report_resolved`, `bndc_user_blocked`.
- Table: `bndc_reports`.
- Note: admin REST calls must use the `wp_rest` nonce.
- Module: `includes/Modules/Moderation/ModerationModule.php`.
