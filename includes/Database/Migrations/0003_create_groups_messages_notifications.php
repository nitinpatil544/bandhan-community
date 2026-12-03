<?php
/**
 * Migration 0003 — Create groups, messages, notifications, and profile tables.
 *
 * @package BuddyCommunity\Database\Migrations
 */

declare( strict_types=1 );

use BuddyCommunity\Database\MigrationContract;

defined( 'ABSPATH' ) || exit;

return new class() implements MigrationContract {

	public function up(): void {
		global $wpdb;
		$charset = $wpdb->get_charset_collate();

		// ---- bc_groups ----
		$groups = $wpdb->prefix . 'bc_groups';
		$sql_groups = "CREATE TABLE IF NOT EXISTS {$groups} (
			id            BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
			creator_id    BIGINT UNSIGNED NOT NULL,
			name          VARCHAR(255)    NOT NULL,
			slug          VARCHAR(255)    NOT NULL,
			description   TEXT            NULL,
			visibility    ENUM('public','private','hidden') NOT NULL DEFAULT 'public',
			status        ENUM('active','inactive','deleted') NOT NULL DEFAULT 'active',
			avatar_url    VARCHAR(500)    NULL,
			cover_url     VARCHAR(500)    NULL,
			member_count  INT UNSIGNED    NOT NULL DEFAULT 1,
			post_count    INT UNSIGNED    NOT NULL DEFAULT 0,
			created_at    DATETIME        NOT NULL DEFAULT CURRENT_TIMESTAMP,
			updated_at    DATETIME        NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
			deleted_at    DATETIME        NULL DEFAULT NULL,
			PRIMARY KEY   (id),
			UNIQUE KEY slug (slug),
			KEY creator_id  (creator_id),
			KEY visibility  (visibility),
			KEY status      (status)
		) {$charset};";

		// ---- bc_group_members ----
		$group_members = $wpdb->prefix . 'bc_group_members';
		$sql_group_members = "CREATE TABLE IF NOT EXISTS {$group_members} (
			id         BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
			group_id   BIGINT UNSIGNED NOT NULL,
			user_id    BIGINT UNSIGNED NOT NULL,
			role       ENUM('admin','moderator','member') NOT NULL DEFAULT 'member',
			status     ENUM('active','banned','invited','pending') NOT NULL DEFAULT 'active',
			joined_at  DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
			PRIMARY KEY (id),
			UNIQUE KEY unique_member (group_id, user_id),
			KEY user_id  (user_id),
			KEY role     (role),
			KEY status   (status)
		) {$charset};";

		// ---- bc_conversations ----
		$conversations = $wpdb->prefix . 'bc_conversations';
		$sql_conversations = "CREATE TABLE IF NOT EXISTS {$conversations} (
			id           BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
			type         ENUM('direct','group') NOT NULL DEFAULT 'direct',
			title        VARCHAR(255)    NULL,
			last_message_id   BIGINT UNSIGNED NULL,
			last_activity_at  DATETIME   NOT NULL DEFAULT CURRENT_TIMESTAMP,
			created_at   DATETIME        NOT NULL DEFAULT CURRENT_TIMESTAMP,
			PRIMARY KEY  (id),
			KEY last_activity_at (last_activity_at)
		) {$charset};";

		// ---- bc_conversation_participants ----
		$participants = $wpdb->prefix . 'bc_conversation_participants';
		$sql_participants = "CREATE TABLE IF NOT EXISTS {$participants} (
			id              BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
			conversation_id BIGINT UNSIGNED NOT NULL,
			user_id         BIGINT UNSIGNED NOT NULL,
			last_read_at    DATETIME NULL DEFAULT NULL,
			is_muted        TINYINT(1) NOT NULL DEFAULT 0,
			joined_at       DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
			PRIMARY KEY     (id),
			UNIQUE KEY unique_participant (conversation_id, user_id),
			KEY user_id (user_id)
		) {$charset};";

		// ---- bc_messages ----
		$messages = $wpdb->prefix . 'bc_messages';
		$sql_messages = "CREATE TABLE IF NOT EXISTS {$messages} (
			id              BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
			conversation_id BIGINT UNSIGNED NOT NULL,
			sender_id       BIGINT UNSIGNED NOT NULL,
			content         TEXT            NOT NULL,
			type            VARCHAR(50)     NOT NULL DEFAULT 'text',
			status          ENUM('sent','delivered','read','deleted') NOT NULL DEFAULT 'sent',
			created_at      DATETIME        NOT NULL DEFAULT CURRENT_TIMESTAMP,
			deleted_at      DATETIME        NULL DEFAULT NULL,
			PRIMARY KEY     (id),
			KEY conversation_id (conversation_id),
			KEY sender_id       (sender_id),
			KEY created_at      (created_at)
		) {$charset};";

		// ---- bc_notifications ----
		$notifications = $wpdb->prefix . 'bc_notifications';
		$sql_notifications = "CREATE TABLE IF NOT EXISTS {$notifications} (
			id           BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
			user_id      BIGINT UNSIGNED NOT NULL,
			type         VARCHAR(100)    NOT NULL,
			actor_id     BIGINT UNSIGNED NULL,
			object_type  VARCHAR(50)     NULL,
			object_id    BIGINT UNSIGNED NULL,
			data         JSON            NULL,
			is_read      TINYINT(1)      NOT NULL DEFAULT 0,
			created_at   DATETIME        NOT NULL DEFAULT CURRENT_TIMESTAMP,
			read_at      DATETIME        NULL DEFAULT NULL,
			PRIMARY KEY  (id),
			KEY user_id   (user_id),
			KEY is_read   (is_read),
			KEY type      (type),
			KEY created_at(created_at)
		) {$charset};";

		// ---- bc_profile_fields ----
		$profile_fields = $wpdb->prefix . 'bc_profile_fields';
		$sql_profile_fields = "CREATE TABLE IF NOT EXISTS {$profile_fields} (
			id           BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
			field_group  VARCHAR(100)    NOT NULL DEFAULT 'general',
			name         VARCHAR(255)    NOT NULL,
			slug         VARCHAR(255)    NOT NULL,
			type         VARCHAR(50)     NOT NULL DEFAULT 'text',
			options      JSON            NULL,
			is_required  TINYINT(1)      NOT NULL DEFAULT 0,
			is_public    TINYINT(1)      NOT NULL DEFAULT 1,
			sort_order   INT             NOT NULL DEFAULT 0,
			created_at   DATETIME        NOT NULL DEFAULT CURRENT_TIMESTAMP,
			PRIMARY KEY  (id),
			UNIQUE KEY slug (slug),
			KEY field_group (field_group)
		) {$charset};";

		// ---- bc_profile_field_values ----
		$profile_values = $wpdb->prefix . 'bc_profile_field_values';
		$sql_profile_values = "CREATE TABLE IF NOT EXISTS {$profile_values} (
			id        BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
			user_id   BIGINT UNSIGNED NOT NULL,
			field_id  BIGINT UNSIGNED NOT NULL,
			value     LONGTEXT        NULL,
			PRIMARY KEY  (id),
			UNIQUE KEY unique_value (user_id, field_id),
			KEY field_id (field_id)
		) {$charset};";

		// ---- bc_reports ----
		$reports = $wpdb->prefix . 'bc_reports';
		$sql_reports = "CREATE TABLE IF NOT EXISTS {$reports} (
			id           BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
			reporter_id  BIGINT UNSIGNED NOT NULL,
			object_type  VARCHAR(50)     NOT NULL,
			object_id    BIGINT UNSIGNED NOT NULL,
			reason       VARCHAR(100)    NOT NULL,
			details      TEXT            NULL,
			status       ENUM('pending','resolved','dismissed') NOT NULL DEFAULT 'pending',
			resolved_by  BIGINT UNSIGNED NULL,
			resolved_at  DATETIME        NULL,
			created_at   DATETIME        NOT NULL DEFAULT CURRENT_TIMESTAMP,
			PRIMARY KEY  (id),
			KEY reporter_id  (reporter_id),
			KEY object       (object_type, object_id),
			KEY status       (status)
		) {$charset};";

		// ---- bc_hashtags ----
		$hashtags = $wpdb->prefix . 'bc_hashtags';
		$sql_hashtags = "CREATE TABLE IF NOT EXISTS {$hashtags} (
			id         BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
			name       VARCHAR(255)    NOT NULL,
			slug       VARCHAR(255)    NOT NULL,
			post_count INT UNSIGNED    NOT NULL DEFAULT 0,
			created_at DATETIME        NOT NULL DEFAULT CURRENT_TIMESTAMP,
			PRIMARY KEY (id),
			UNIQUE KEY slug (slug)
		) {$charset};";

		// ---- bc_hashtag_activity ----
		$hashtag_activity = $wpdb->prefix . 'bc_hashtag_activity';
		$sql_hashtag_activity = "CREATE TABLE IF NOT EXISTS {$hashtag_activity} (
			hashtag_id  BIGINT UNSIGNED NOT NULL,
			activity_id BIGINT UNSIGNED NOT NULL,
			PRIMARY KEY (hashtag_id, activity_id)
		) {$charset};";

		require_once ABSPATH . 'wp-admin/includes/upgrade.php';
		dbDelta( $sql_groups );
		dbDelta( $sql_group_members );
		dbDelta( $sql_conversations );
		dbDelta( $sql_participants );
		dbDelta( $sql_messages );
		dbDelta( $sql_notifications );
		dbDelta( $sql_profile_fields );
		dbDelta( $sql_profile_values );
		dbDelta( $sql_reports );
		dbDelta( $sql_hashtags );
		dbDelta( $sql_hashtag_activity );
	}

	public function down(): void {
		global $wpdb;
		$tables = [
			'bc_hashtag_activity',
			'bc_hashtags',
			'bc_reports',
			'bc_profile_field_values',
			'bc_profile_fields',
			'bc_notifications',
			'bc_messages',
			'bc_conversation_participants',
			'bc_conversations',
			'bc_group_members',
			'bc_groups',
		];
		foreach ( $tables as $table ) {
			// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			$wpdb->query( "DROP TABLE IF EXISTS {$wpdb->prefix}{$table}" );
		}
	}
};
