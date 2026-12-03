<?php
/**
 * Migration 0022 — Create bc_profile_views for the Pro "Profile Views" feature.
 *
 * One row per (viewed_user_id, viewer_id, view_date). Repeated visits from the
 * same viewer on the same calendar day increment view_count and bump
 * last_viewed_at instead of inserting a new row — the table stays bounded and
 * every stat (total views, unique visitors, daily trend) is a single indexed
 * range query. See ProfileViewRepository::record_view() in the Pro plugin.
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
		$table   = $wpdb->prefix . 'bc_profile_views';

		$sql = "CREATE TABLE IF NOT EXISTS {$table} (
			id              BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
			viewed_user_id  BIGINT UNSIGNED NOT NULL,
			viewer_id       BIGINT UNSIGNED NOT NULL,
			view_date       DATE            NOT NULL,
			view_count      INT UNSIGNED    NOT NULL DEFAULT 1,
			first_viewed_at DATETIME        NOT NULL,
			last_viewed_at  DATETIME        NOT NULL,
			is_anonymous    TINYINT(1)      NOT NULL DEFAULT 0,
			PRIMARY KEY (id),
			UNIQUE KEY viewer_day (viewed_user_id, viewer_id, view_date),
			KEY viewed_user_date (viewed_user_id, view_date),
			KEY viewer_id (viewer_id)
		) {$charset};";

		require_once ABSPATH . 'wp-admin/includes/upgrade.php';
		dbDelta( $sql );
	}

	public function down(): void {
		global $wpdb;
		$table = $wpdb->prefix . 'bc_profile_views';

		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$wpdb->query( "DROP TABLE IF EXISTS {$table}" );
	}
};
