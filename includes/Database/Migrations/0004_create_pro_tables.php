<?php
/**
 * Migration 0004 — Pro module tables: gamification, media, polls, stories.
 *
 * @package BandhanCommunity\Database\Migrations
 */

declare( strict_types=1 );

use BandhanCommunity\Database\MigrationContract;

defined( 'ABSPATH' ) || exit;

return new class() implements MigrationContract {

	public function up(): void {
		global $wpdb;
		$charset = $wpdb->get_charset_collate();

		// A 4-byte emoji default makes CREATE TABLE fail (Invalid default value)
		// when the table charset is utf8 (utf8mb3), latin1, etc. Only use an emoji
		// default when the database charset can store 4-byte UTF-8 characters.
		$db_charset       = strtolower( (string) ( $wpdb->charset ?? '' ) );
		$supports_utf8mb4 = 'utf8mb4' === $db_charset
			|| ( '' === $db_charset && false !== stripos( $charset, 'utf8mb4' ) );
		$icon_default     = $supports_utf8mb4 ? '🏅' : '';

		// ---- bndc_points (gamification ledger) ----
		$sql_points = "CREATE TABLE {$wpdb->prefix}bndc_points (
			id          BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
			user_id     BIGINT UNSIGNED NOT NULL,
			action      VARCHAR(100)    NOT NULL,
			points      SMALLINT        NOT NULL DEFAULT 0,
			object_type VARCHAR(50)     NULL,
			object_id   BIGINT UNSIGNED NULL,
			note        VARCHAR(255)    NULL,
			created_at  DATETIME        NOT NULL DEFAULT CURRENT_TIMESTAMP,
			PRIMARY KEY  (id),
			KEY user_id   (user_id),
			KEY action    (action),
			KEY created_at (created_at)
		) {$charset};";

		// ---- bndc_point_totals (denormalised running total) ----
		$sql_totals = "CREATE TABLE {$wpdb->prefix}bndc_point_totals (
			user_id     BIGINT UNSIGNED NOT NULL,
			total       INT UNSIGNED    NOT NULL DEFAULT 0,
			level       TINYINT         NOT NULL DEFAULT 1,
			updated_at  DATETIME        NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
			PRIMARY KEY  (user_id)
		) {$charset};";

		// ---- bndc_badges ----
		$sql_badges = "CREATE TABLE {$wpdb->prefix}bndc_badges (
			id          BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
			name        VARCHAR(255)    NOT NULL,
			slug        VARCHAR(191)    NOT NULL,
			description TEXT            NULL,
			icon        VARCHAR(10)     NOT NULL DEFAULT '{$icon_default}',
			color       VARCHAR(20)     NOT NULL DEFAULT '#5B6AF0',
			condition_type  VARCHAR(100) NOT NULL,
			condition_value INT          NOT NULL DEFAULT 0,
			is_active   TINYINT(1)      NOT NULL DEFAULT 1,
			created_at  DATETIME        NOT NULL DEFAULT CURRENT_TIMESTAMP,
			PRIMARY KEY  (id),
			UNIQUE KEY slug (slug)
		) {$charset};";

		// ---- bndc_badge_awards ----
		$sql_awards = "CREATE TABLE {$wpdb->prefix}bndc_badge_awards (
			id         BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
			user_id    BIGINT UNSIGNED NOT NULL,
			badge_id   BIGINT UNSIGNED NOT NULL,
			awarded_at DATETIME        NOT NULL DEFAULT CURRENT_TIMESTAMP,
			PRIMARY KEY  (id),
			UNIQUE KEY unique_award (user_id, badge_id),
			KEY badge_id (badge_id)
		) {$charset};";

		// ---- bndc_media (photo albums, video, attachments) ----
		$sql_media = "CREATE TABLE {$wpdb->prefix}bndc_media (
			id              BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
			user_id         BIGINT UNSIGNED NOT NULL,
			activity_id     BIGINT UNSIGNED NULL,
			attachment_id   BIGINT UNSIGNED NOT NULL,
			type            ENUM('photo','video','gif','audio','document') NOT NULL DEFAULT 'photo',
			url             VARCHAR(1000)   NOT NULL,
			thumbnail_url   VARCHAR(1000)   NULL,
			mime_type       VARCHAR(100)    NULL,
			file_size       BIGINT UNSIGNED NULL,
			width           SMALLINT        NULL,
			height          SMALLINT        NULL,
			duration        INT             NULL COMMENT 'Video/audio duration in seconds',
			alt_text        VARCHAR(255)    NULL,
			sort_order      TINYINT         NOT NULL DEFAULT 0,
			created_at      DATETIME        NOT NULL DEFAULT CURRENT_TIMESTAMP,
			PRIMARY KEY     (id),
			KEY user_id     (user_id),
			KEY activity_id (activity_id),
			KEY type        (type)
		) {$charset};";

		// ---- bndc_polls ----
		$sql_polls = "CREATE TABLE {$wpdb->prefix}bndc_polls (
			id          BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
			activity_id BIGINT UNSIGNED NOT NULL,
			question    VARCHAR(500)    NOT NULL,
			ends_at     DATETIME        NULL,
			is_multiple TINYINT(1)      NOT NULL DEFAULT 0,
			total_votes INT UNSIGNED    NOT NULL DEFAULT 0,
			created_at  DATETIME        NOT NULL DEFAULT CURRENT_TIMESTAMP,
			PRIMARY KEY  (id),
			KEY activity_id (activity_id)
		) {$charset};";

		// ---- bndc_poll_options ----
		$sql_poll_opts = "CREATE TABLE {$wpdb->prefix}bndc_poll_options (
			id       BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
			poll_id  BIGINT UNSIGNED NOT NULL,
			text     VARCHAR(255)    NOT NULL,
			votes    INT UNSIGNED    NOT NULL DEFAULT 0,
			sort_order TINYINT       NOT NULL DEFAULT 0,
			PRIMARY KEY  (id),
			KEY poll_id (poll_id)
		) {$charset};";

		// ---- bndc_poll_votes ----
		$sql_poll_votes = "CREATE TABLE {$wpdb->prefix}bndc_poll_votes (
			id        BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
			poll_id   BIGINT UNSIGNED NOT NULL,
			option_id BIGINT UNSIGNED NOT NULL,
			user_id   BIGINT UNSIGNED NOT NULL,
			voted_at  DATETIME        NOT NULL DEFAULT CURRENT_TIMESTAMP,
			PRIMARY KEY  (id),
			UNIQUE KEY unique_vote (poll_id, user_id, option_id),
			KEY poll_id  (poll_id),
			KEY user_id  (user_id)
		) {$charset};";

		// ---- bndc_stories (24-hour ephemeral posts) ----
		$sql_stories = "CREATE TABLE {$wpdb->prefix}bndc_stories (
			id           BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
			user_id      BIGINT UNSIGNED NOT NULL,
			media_id     BIGINT UNSIGNED NULL,
			type         ENUM('photo','video','text') NOT NULL DEFAULT 'text',
			content      TEXT            NULL,
			bg_color     VARCHAR(20)     NOT NULL DEFAULT '#5B6AF0',
			view_count   INT UNSIGNED    NOT NULL DEFAULT 0,
			privacy      ENUM('public','friends') NOT NULL DEFAULT 'friends',
			expires_at   DATETIME        NOT NULL,
			created_at   DATETIME        NOT NULL DEFAULT CURRENT_TIMESTAMP,
			PRIMARY KEY  (id),
			KEY user_id  (user_id),
			KEY expires_at (expires_at)
		) {$charset};";

		// ---- bndc_story_views ----
		$sql_story_views = "CREATE TABLE {$wpdb->prefix}bndc_story_views (
			story_id   BIGINT UNSIGNED NOT NULL,
			user_id    BIGINT UNSIGNED NOT NULL,
			viewed_at  DATETIME        NOT NULL DEFAULT CURRENT_TIMESTAMP,
			PRIMARY KEY  (story_id, user_id)
		) {$charset};";

		// ---- bndc_woo_community_products (WooCommerce bridge) ----
		$sql_woo = "CREATE TABLE {$wpdb->prefix}bndc_woo_community_products (
			id          BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
			product_id  BIGINT UNSIGNED NOT NULL,
			group_id    BIGINT UNSIGNED NULL,
			type        ENUM('group_access','badge','points_bundle','pro_upgrade') NOT NULL DEFAULT 'group_access',
			points_value INT NULL,
			created_at  DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
			PRIMARY KEY  (id),
			KEY product_id (product_id)
		) {$charset};";

		require_once ABSPATH . 'wp-admin/includes/upgrade.php';
		dbDelta( $sql_points );
		dbDelta( $sql_totals );
		dbDelta( $sql_badges );
		dbDelta( $sql_awards );
		dbDelta( $sql_media );
		dbDelta( $sql_polls );
		dbDelta( $sql_poll_opts );
		dbDelta( $sql_poll_votes );
		dbDelta( $sql_stories );
		dbDelta( $sql_story_views );
		dbDelta( $sql_woo );

		// Seed default badges.
		$this->seed_badges( $wpdb, $supports_utf8mb4 );
	}

	private function seed_badges( $wpdb, bool $supports_utf8mb4 = true ): void {
		$table   = $wpdb->prefix . 'bndc_badges';
		$exists  = $wpdb->get_var( "SELECT COUNT(*) FROM {$table}" );
		if ( (int) $exists > 0 ) return;

		$badges = [
			[ 'First Post',     'first-post',     'Published your first post',            '✍️',  '#34C98A', 'post_count',    1   ],
			[ 'Social Butterfly','social-butterfly','Made 10 friends',                    '🦋',  '#5B6AF0', 'friend_count',  10  ],
			[ 'Community Pillar','community-pillar','Posted 50 times',                    '🏛️', '#F59E0B', 'post_count',    50  ],
			[ 'Group Leader',   'group-leader',    'Created a group',                      '👑',  '#FFC857', 'group_created', 1   ],
			[ 'Popular',        'popular',         'Received 100 reactions',               '🔥',  '#F06B6B', 'reaction_count',100 ],
			[ 'Veteran',        'veteran',         'Member for over 1 year',               '🎖️', '#9B8AC4', 'days_member',   365 ],
			[ 'Conversationalist','conversationalist','Sent 100 messages',                '💬',  '#3B82F6', 'message_count', 100 ],
			[ 'Influencer',     'influencer',      'Got 500 reactions on a single post',   '⭐',  '#FFD700', 'top_post_reactions', 500 ],
		];

		foreach ( $badges as $b ) {
			$wpdb->insert( $table, [
				'name'            => $b[0],
				'slug'            => $b[1],
				'description'     => $b[2],
				'icon'            => $supports_utf8mb4 ? $b[3] : '',
				'color'           => $b[4],
				'condition_type'  => $b[5],
				'condition_value' => $b[6],
			], [ '%s', '%s', '%s', '%s', '%s', '%s', '%d' ] );
		}
	}

	public function down(): void {
		global $wpdb;
		$tables = [
			'bndc_woo_community_products',
			'bndc_story_views', 'bndc_stories',
			'bndc_poll_votes', 'bndc_poll_options', 'bndc_polls',
			'bndc_media',
			'bndc_badge_awards', 'bndc_badges',
			'bndc_point_totals', 'bndc_points',
		];
		foreach ( $tables as $t ) {
			// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			$wpdb->query( "DROP TABLE IF EXISTS {$wpdb->prefix}{$t}" );
		}
	}
};
