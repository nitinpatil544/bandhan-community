# Database Schema & Repository API

Migrations run through `includes/Database/MigrationRunner.php` (tracked in `{prefix}bndc_migrations`); data access goes through repositories extending `includes/Database/Repository.php`.

## Tables (free plugin)

```
bndc_activities, bndc_activity_meta, bndc_comments, bndc_reactions
bndc_profile_fields, bndc_profile_field_values
bndc_friendships, bndc_follows
bndc_groups, bndc_group_members
bndc_forums, bndc_topics, bndc_replies
bndc_media
bndc_conversations, bndc_conversation_participants, bndc_messages
bndc_notifications
bndc_hashtags, bndc_hashtag_activity
bndc_reports
bndc_migrations
```

## Tables (Pro plugin)

```
bndc_events, bndc_event_rsvps
bndc_stories, bndc_story_views
bndc_polls, bndc_poll_options, bndc_poll_votes
bndc_bookmarks
bndc_activity_tags
bndc_topic_subscriptions, bndc_topic_tags
bndc_points, bndc_point_totals, bndc_badges, bndc_badge_awards
bndc_member_types, bndc_user_member_types, bndc_group_types
bndc_membership_plans, bndc_membership_members, bndc_membership_restrictions, bndc_membership_log
bndc_group_membership_tiers, bndc_group_membership_subscriptions
bndc_push_subscriptions, bndc_push_campaigns, bndc_push_notification_log
bndc_reaction_types
bndc_woo_community_products
```

All names take the WordPress prefix (`$wpdb->prefix`). Notable columns added by Pro migrations: `bndc_activities.is_pinned` (Pin Posts).

## Adding a migration

Add a numbered migration class in `includes/Database/Migrations/` implementing `MigrationContract`; the runner applies pending migrations on upgrade. Pro migrations follow the same pattern (e.g. 0011 = events).
