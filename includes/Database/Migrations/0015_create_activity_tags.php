<?php
/**
 * Migration 0015 — Create bc_activity_tags for the Pro "Tag Friends" feature.
 *
 * Each row records that a user was tagged in an activity. The pair
 * (activity_id, user_id) is unique — a user can be tagged only once per post.
 * Indexed by both activity_id (load all tags on a post) and user_id
 * (future "Posts you're tagged in" feed filter).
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
		$table   = $wpdb->prefix . 'bc_activity_tags';

		$sql = "CREATE TABLE IF NOT EXISTS {$table} (
			id          BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
			activity_id BIGINT UNSIGNED NOT NULL,
			user_id     BIGINT UNSIGNED NOT NULL,
			created_at  DATETIME        NOT NULL DEFAULT CURRENT_TIMESTAMP,
			PRIMARY KEY (id),
			UNIQUE KEY activity_user (activity_id, user_id),
			KEY activity_id (activity_id),
			KEY user_id (user_id)
		) {$charset};";

		require_once ABSPATH . 'wp-admin/includes/upgrade.php';
		dbDelta( $sql );
	}

	public function down(): void {
		global $wpdb;
		$table = $wpdb->prefix . 'bc_activity_tags';

		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$wpdb->query( "DROP TABLE IF EXISTS {$table}" );
	}
};
