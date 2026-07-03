# Private Messages (Free)

Direct messaging between members with conversations, unread counts, and a header dropdown showing conversation previews. Toggleable module.

## How to use

- **Members:** open Messages from the header or sidebar, start a conversation from a member profile, see unread badges in the header.

## Admin settings

- Enable/disable in **Settings → Modules** ("Messages").

## Developer reference

- REST: `GET/POST /messages`, `GET/POST /messages/{conversation_id}`, `POST /messages/{conversation_id}/read`, `GET /messages/unread-count`.
- Filters: `bc_user_can_message`, `bc_header_poll_interval`.
- Actions: `bc_message_sent`, `bc_message_read`, `bc_conversation_created`, `bc_conversation_deleted`.
- Tables: `bc_conversations`, `bc_conversation_participants`, `bc_messages`.
- Shortcode: `[bc_messages]`.
