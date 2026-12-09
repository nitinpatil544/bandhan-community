<?php
/**
 * Migration 0014 — Create bndc_bookmarks for the Pro "save post" feature.
 *
 * Each row records that a user has bookmarked (saved) an activity. The pair
 * (user_id, activity_id) is unique so a post can be saved at most once per
 * user. Lookups happen by user_id (the "Saved" feed) and by activity_id
 * (the per-post saved/unsaved state), so both are indexed.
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
		$table   = $wpdb->prefix . 'bndc_bookmarks';

		$sql = "CREATE TABLE {$table} (
			id          BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
			user_id     BIGINT UNSIGNED NOT NULL,
			activity_id BIGINT UNSIGNED NOT NULL,
			created_at  DATETIME        NOT NULL DEFAULT CURRENT_TIMESTAMP,
			PRIMARY KEY  (id),
			UNIQUE KEY user_activity (user_id, activity_id),
			KEY user_id (user_id),
			KEY activity_id (activity_id)
		) {$charset};";

		require_once ABSPATH . 'wp-admin/includes/upgrade.php';
		dbDelta( $sql );
	}

	public function down(): void {
		global $wpdb;
		$table = $wpdb->prefix . 'bndc_bookmarks';

		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$wpdb->query( "DROP TABLE IF EXISTS {$table}" );
	}
};
