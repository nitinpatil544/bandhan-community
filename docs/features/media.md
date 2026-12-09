# Media (Free)

Photo and video attachments on posts, plus a **Media tab** on member profiles and groups showing all uploaded media in a grid with a lightbox. File attachments (PDF/Office) require Pro.

## How to use

- **Members:** attach photos/videos from the composer toolbar; browse all of a member's or group's media in their Media tab; click to open the lightbox.

## Admin settings

- Enable/disable in **Settings → Modules** ("Media").

## Developer reference

- REST: `GET/POST /media`, `GET/DELETE /media/{id}`, `GET /media/user/{user_id}`, `GET /media/group/{group_id}`, `GET /media/activity/{activity_id}`.
- Actions: `bndc_media_uploaded`, `bndc_media_deleted`.
- Table: `bndc_media`.
- Module: `includes/Modules/Media/MediaModule.php`.
