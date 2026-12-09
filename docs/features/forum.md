# Forum (Free)

Discussion forums with topics and replies, integrated into the dashboard (no separate permalinks — forum routing goes through the dashboard page). Toggleable module. Pro adds subscriptions, tags, best answer, sticky/lock, reactions, and group forums — see `pro/forum-pro.md`.

## How to use

- **Members:** open the Forum section, browse forums, create topics, and reply.
- **Admins:** create/manage forums (capability filterable).

## Admin settings

- Enable/disable in **Settings → Modules** ("Forum"). Pro forum options live in a Pro-added settings tab.

## Developer reference

- REST: `GET/POST /forums`, `/forums/{id}`, `/forums/{id}/topics`, `/topics/{id}`, `/topics/{id}/replies`, `/replies/{id}`.
- Filters: `bndc_forum_can_view`, `bndc_forum_can_post`, `bndc_forum_manage_capability`, `bndc_forum_format_topic`, `bndc_forum_format_reply`.
- Actions: `bndc_forum_created/updated/deleted`, `bndc_forum_topic_created/updated/deleted`, `bndc_forum_reply_created/updated/deleted`.
- Tables: `bndc_forums`, `bndc_topics`, `bndc_replies`.
- Shortcode: `[bndc_forum]`.
