<?php
/**
 * Migration 0009 — Add group_id to bndc_forums for group-scoped forums (Pro).
 *
 * A forum with a non-null group_id belongs to a specific community group and is
 * excluded from the site-wide forum directory. Uses a guarded ALTER so it is
 * safe on installs that already created bndc_forums in migration 0008.
 *
 * @package BandhanCommunity\Database\Migrations
 */

declare( strict_types=1 );

use BandhanCommunity\Database\MigrationContract;

defined( 'ABSPATH' ) || exit;

return new class() implements MigrationContract {

	public function up(): void {
		global $wpdb;
		$table = $wpdb->prefix . 'bndc_forums';

		// Add the column only if it does not already exist.
		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$has_column = $wpdb->get_results( "SHOW COLUMNS FROM {$table} LIKE 'group_id'" );

		if ( empty( $has_column ) ) {
			// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			$wpdb->query(
				"ALTER TABLE {$table}
				 ADD COLUMN group_id BIGINT UNSIGNED NULL DEFAULT NULL AFTER parent_id,
				 ADD KEY group_id (group_id)"
			);
		}
	}

	public function down(): void {
		global $wpdb;
		$table = $wpdb->prefix . 'bndc_forums';

		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$has_column = $wpdb->get_results( "SHOW COLUMNS FROM {$table} LIKE 'group_id'" );

		if ( ! empty( $has_column ) ) {
			// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			$wpdb->query( "ALTER TABLE {$table} DROP COLUMN group_id" );
		}
	}
};
