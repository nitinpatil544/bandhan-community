# Database Schema & Repository API

Migrations run through `includes/Database/MigrationRunner.php` (tracked in `{prefix}bc_migrations`); data access goes through repositories extending `includes/Database/Repository.php`.

## Tables (free plugin)

```
bc_activities, bc_activity_meta, bc_comments, bc_reactions
bc_profile_fields, bc_profile_field_values
bc_friendships, bc_follows
bc_groups, bc_group_members
bc_forums, bc_topics, bc_replies
bc_media
bc_conversations, bc_conversation_participants, bc_messages
bc_notifications
bc_hashtags, bc_hashtag_activity
bc_reports
bc_migrations
```

## Tables (Pro plugin)

```
bc_events, bc_event_rsvps
bc_stories, bc_story_views
bc_polls, bc_poll_options, bc_poll_votes
bc_bookmarks
bc_activity_tags
bc_topic_subscriptions, bc_topic_tags
bc_points, bc_point_totals, bc_badges, bc_badge_awards
bc_member_types, bc_user_member_types, bc_group_types
bc_membership_plans, bc_membership_members, bc_membership_restrictions, bc_membership_log
bc_group_membership_tiers, bc_group_membership_subscriptions
bc_push_subscriptions, bc_push_campaigns, bc_push_notification_log
bc_reaction_types
bc_woo_community_products
```

All names take the WordPress prefix (`$wpdb->prefix`). Notable columns added by Pro migrations: `bc_activities.is_pinned` (Pin Posts).

## Adding a migration

Add a numbered migration class in `includes/Database/Migrations/` implementing `MigrationContract`; the runner applies pending migrations on upgrade. Pro migrations follow the same pattern (e.g. 0011 = events).
