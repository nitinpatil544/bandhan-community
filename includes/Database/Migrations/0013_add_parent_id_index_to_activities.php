<?php
/**
 * Migration 0013 — Index bndc_activities.parent_id for reshare lookups.
 *
 * A reshare is an activity with type='share' and parent_id pointing at the
 * original post. Counting a post's shares and checking whether a user already
 * reshared it both query by parent_id, so add an index. The column already
 * exists (created in migration 0001); this only adds the key when missing.
 *
 * @package BandhanCommunity\Database\Migrations
 */

declare( strict_types=1 );

use BandhanCommunity\Database\MigrationContract;

defined( 'ABSPATH' ) || exit;

return new class() implements MigrationContract {

	public function up(): void {
		global $wpdb;
		$table = $wpdb->prefix . 'bndc_activities';

		// Add the index only if it is not already present.
		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$has_index = $wpdb->get_results( "SHOW INDEX FROM {$table} WHERE Key_name = 'parent_id'" );

		if ( empty( $has_index ) ) {
			// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			$wpdb->query( "ALTER TABLE {$table} ADD KEY parent_id (parent_id)" );
		}
	}

	public function down(): void {
		global $wpdb;
		$table = $wpdb->prefix . 'bndc_activities';

		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$has_index = $wpdb->get_results( "SHOW INDEX FROM {$table} WHERE Key_name = 'parent_id'" );

		if ( ! empty( $has_index ) ) {
			// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			$wpdb->query( "ALTER TABLE {$table} DROP INDEX parent_id" );
		}
	}
};
