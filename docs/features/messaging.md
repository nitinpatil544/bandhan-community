# Private Messages (Free)

Direct messaging between members with conversations, unread counts, and a header dropdown showing conversation previews. Toggleable module.

## How to use

- **Members:** open Messages from the header or sidebar, start a conversation from a member profile, see unread badges in the header.
- **Archive:** use the archive button on a conversation (or select several and use the bulk bar) to move it out of your inbox. Archiving is private to you; the other person is not told. Open the **Archived** tab to see archived conversations and move them back. A new message from the other person, or your own reply, restores the conversation to the inbox. Archived conversations do not count toward the unread badge.

## Admin settings

- Enable/disable in **Settings → Modules** ("Messages").

## Developer reference

- REST: `GET/POST /messages`, `GET/POST /messages/{conversation_id}`, `POST /messages/{conversation_id}/read`, `GET /messages/unread-count`.
- Archive REST: `GET /messages?status=inbox|archived` (default `inbox`; `meta.archived_count` and `meta.archive_enabled` are returned), `PUT /messages/{conversation_id}/archive`, `PUT /messages/{conversation_id}/unarchive` (both idempotent; each conversation item includes `is_archived`).
- Filters: `bndc_user_can_message`, `bndc_header_poll_interval`, `bndc_messages_archive_enabled` (return `false` to switch archiving off; the inbox then behaves exactly as before), `bndc_user_can_archive_conversation`, `bndc_messages_unarchive_on_new_message` (return `false` to keep a conversation archived when a new message arrives).
- Actions: `bndc_message_sent`, `bndc_message_read`, `bndc_conversation_created`, `bndc_conversation_deleted`, `bndc_conversation_archived`, `bndc_conversation_unarchived`.
- Tables: `bndc_conversations`, `bndc_conversation_participants` (per-member `archived_at`, added by migration 0036), `bndc_messages`.
- Shortcode: `[bndc_messages]`.
