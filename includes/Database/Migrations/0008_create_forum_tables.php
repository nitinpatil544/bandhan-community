<?php
/**
 * Migration 0008 — Create forum tables: forums, topics, replies, subscriptions, tags.
 *
 * Ships the full forum schema. The free ForumModule uses forums, topics and
 * replies; the Pro ForumProModule additionally uses the subscription, tag and
 * "best answer" / sticky / locked columns. Shipping the columns and tables in
 * one migration keeps the schema stable whether or not Pro is active.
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

		// ---- bc_forums (categories / boards; parent_id allows sub-forums) ----
		$forums = $wpdb->prefix . 'bc_forums';
		$sql_forums = "CREATE TABLE IF NOT EXISTS {$forums} (
			id           BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
			parent_id    BIGINT UNSIGNED NULL DEFAULT NULL,
			creator_id   BIGINT UNSIGNED NOT NULL,
			name         VARCHAR(255)    NOT NULL,
			slug         VARCHAR(255)    NOT NULL,
			description  TEXT            NULL,
			visibility   ENUM('public','private','hidden') NOT NULL DEFAULT 'public',
			status       ENUM('active','inactive','deleted') NOT NULL DEFAULT 'active',
			topic_count  INT UNSIGNED    NOT NULL DEFAULT 0,
			reply_count  INT UNSIGNED    NOT NULL DEFAULT 0,
			sort_order   INT             NOT NULL DEFAULT 0,
			created_at   DATETIME        NOT NULL DEFAULT CURRENT_TIMESTAMP,
			updated_at   DATETIME        NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
			deleted_at   DATETIME        NULL DEFAULT NULL,
			PRIMARY KEY  (id),
			UNIQUE KEY slug (slug),
			KEY parent_id  (parent_id),
			KEY creator_id (creator_id),
			KEY status     (status)
		) {$charset};";

		// ---- bc_topics ----
		// is_sticky / is_locked / is_solved / solved_reply_id are written by the
		// Pro module; they default to 0/NULL so the free module ignores them.
		$topics = $wpdb->prefix . 'bc_topics';
		$sql_topics = "CREATE TABLE IF NOT EXISTS {$topics} (
			id                 BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
			forum_id           BIGINT UNSIGNED NOT NULL,
			user_id            BIGINT UNSIGNED NOT NULL,
			title              VARCHAR(255)    NOT NULL,
			slug               VARCHAR(255)    NOT NULL,
			content            LONGTEXT        NOT NULL,
			content_html       LONGTEXT        NOT NULL,
			status             ENUM('open','closed','deleted') NOT NULL DEFAULT 'open',
			is_sticky          TINYINT(1)      NOT NULL DEFAULT 0,
			is_locked          TINYINT(1)      NOT NULL DEFAULT 0,
			is_solved          TINYINT(1)      NOT NULL DEFAULT 0,
			solved_reply_id    BIGINT UNSIGNED NULL DEFAULT NULL,
			reply_count        INT UNSIGNED    NOT NULL DEFAULT 0,
			view_count         INT UNSIGNED    NOT NULL DEFAULT 0,
			last_reply_id      BIGINT UNSIGNED NULL DEFAULT NULL,
			last_reply_user_id BIGINT UNSIGNED NULL DEFAULT NULL,
			last_activity_at   DATETIME        NOT NULL DEFAULT CURRENT_TIMESTAMP,
			created_at         DATETIME        NOT NULL DEFAULT CURRENT_TIMESTAMP,
			updated_at         DATETIME        NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
			deleted_at         DATETIME        NULL DEFAULT NULL,
			PRIMARY KEY        (id),
			UNIQUE KEY slug (slug),
			KEY forum_id     (forum_id),
			KEY user_id      (user_id),
			KEY status       (status),
			KEY is_sticky    (is_sticky),
			KEY last_activity_at (last_activity_at)
		) {$charset};";

		// ---- bc_replies (threaded via parent_id; is_best_answer set by Pro) ----
		$replies = $wpdb->prefix . 'bc_replies';
		$sql_replies = "CREATE TABLE IF NOT EXISTS {$replies} (
			id             BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
			topic_id       BIGINT UNSIGNED NOT NULL,
			user_id        BIGINT UNSIGNED NOT NULL,
			parent_id      BIGINT UNSIGNED NULL DEFAULT NULL,
			content        LONGTEXT        NOT NULL,
			content_html   LONGTEXT        NOT NULL,
			reaction_count INT UNSIGNED    NOT NULL DEFAULT 0,
			is_best_answer TINYINT(1)      NOT NULL DEFAULT 0,
			status         ENUM('approved','pending','spam','deleted') NOT NULL DEFAULT 'approved',
			created_at     DATETIME        NOT NULL DEFAULT CURRENT_TIMESTAMP,
			updated_at     DATETIME        NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
			deleted_at     DATETIME        NULL DEFAULT NULL,
			PRIMARY KEY    (id),
			KEY topic_id   (topic_id),
			KEY user_id    (user_id),
			KEY parent_id  (parent_id),
			KEY status     (status)
		) {$charset};";

		// ---- bc_topic_subscriptions (Pro: notify on new replies) ----
		$subs = $wpdb->prefix . 'bc_topic_subscriptions';
		$sql_subs = "CREATE TABLE IF NOT EXISTS {$subs} (
			id         BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
			topic_id   BIGINT UNSIGNED NOT NULL,
			user_id    BIGINT UNSIGNED NOT NULL,
			created_at DATETIME        NOT NULL DEFAULT CURRENT_TIMESTAMP,
			PRIMARY KEY (id),
			UNIQUE KEY unique_subscription (topic_id, user_id),
			KEY user_id (user_id)
		) {$charset};";

		// ---- bc_topic_tags (Pro: lightweight tagging) ----
		$tags = $wpdb->prefix . 'bc_topic_tags';
		$sql_tags = "CREATE TABLE IF NOT EXISTS {$tags} (
			id         BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
			topic_id   BIGINT UNSIGNED NOT NULL,
			tag        VARCHAR(80)     NOT NULL,
			slug       VARCHAR(80)     NOT NULL,
			created_at DATETIME        NOT NULL DEFAULT CURRENT_TIMESTAMP,
			PRIMARY KEY (id),
			UNIQUE KEY unique_topic_tag (topic_id, slug),
			KEY topic_id (topic_id),
			KEY slug     (slug)
		) {$charset};";

		require_once ABSPATH . 'wp-admin/includes/upgrade.php';
		dbDelta( $sql_forums );
		dbDelta( $sql_topics );
		dbDelta( $sql_replies );
		dbDelta( $sql_subs );
		dbDelta( $sql_tags );
	}

	public function down(): void {
		global $wpdb;
		$tables = [
			'bc_topic_tags',
			'bc_topic_subscriptions',
			'bc_replies',
			'bc_topics',
			'bc_forums',
		];
		foreach ( $tables as $table ) {
			// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			$wpdb->query( "DROP TABLE IF EXISTS {$wpdb->prefix}{$table}" );
		}
	}
};
