<?php
/**
 * Migration 0020 — Extend bndc_woo_community_products for Membership billing
 * (Phase 4): widen the `type` ENUM with 'membership_plan' and
 * 'group_membership_tier', and add plan_id/tier_id columns so a WooCommerce
 * product can link to a specific site-wide plan or group tier, the same way
 * it already links to a group (group_access) or a points bundle.
 *
 * Direct ALTER statements are used instead of dbDelta() — dbDelta does not
 * reliably diff ENUM value lists, and this migration only needs to run once
 * per column/value (checked for idempotency below), so the usual dbDelta
 * convenience isn't needed here.
 *
 * @package BandhanCommunity\Database\Migrations
 */

declare( strict_types=1 );

use BandhanCommunity\Database\MigrationContract;

defined( 'ABSPATH' ) || exit;

return new class() implements MigrationContract {

	public function up(): void {
		global $wpdb;
		$table = $wpdb->prefix . 'bndc_woo_community_products';

		// Table only exists on sites where the Pro WooCommerce bridge has run
		// its own migration (0004_create_pro_tables.php); nothing to extend
		// if it isn't there (e.g. WooCommerce never installed).
		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$exists = $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $table ) );
		if ( ! $exists ) {
			return;
		}

		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$wpdb->query(
			"ALTER TABLE {$table} MODIFY type ENUM('group_access','badge','points_bundle','pro_upgrade','membership_plan','group_membership_tier') NOT NULL DEFAULT 'group_access'"
		);

		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$existing_columns = $wpdb->get_col( "SHOW COLUMNS FROM {$table}" );

		if ( ! in_array( 'plan_id', $existing_columns, true ) ) {
			// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			$wpdb->query( "ALTER TABLE {$table} ADD COLUMN plan_id BIGINT UNSIGNED NULL DEFAULT NULL AFTER points_value" );
		}
		if ( ! in_array( 'tier_id', $existing_columns, true ) ) {
			// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			$wpdb->query( "ALTER TABLE {$table} ADD COLUMN tier_id BIGINT UNSIGNED NULL DEFAULT NULL AFTER plan_id" );
		}
	}

	public function down(): void {
		global $wpdb;
		$table = $wpdb->prefix . 'bndc_woo_community_products';
		// phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$exists = $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $table ) );
		if ( ! $exists ) {
			return;
		}
		// "DROP COLUMN IF EXISTS" is MariaDB-only, so check the columns first.
		$existing_columns = $wpdb->get_col( "SHOW COLUMNS FROM {$table}" );
		foreach ( [ 'tier_id', 'plan_id' ] as $column ) {
			if ( in_array( $column, $existing_columns, true ) ) {
				$wpdb->query( "ALTER TABLE {$table} DROP COLUMN {$column}" );
			}
		}
		$wpdb->query( "ALTER TABLE {$table} MODIFY type ENUM('group_access','badge','points_bundle','pro_upgrade') NOT NULL DEFAULT 'group_access'" );
		// phpcs:enable
	}
};
