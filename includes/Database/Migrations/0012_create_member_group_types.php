<?php
/**
 * Migration 0012 — Create member-type and group-type tables; add type_id to bndc_groups.
 *
 * Member types: admin-defined labels assigned to users (e.g. "Student", "Staff").
 * Group types:  admin-defined categories assigned to groups (e.g. "Interest", "Study").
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

		// ---- bndc_member_types ----
		$member_types = $wpdb->prefix . 'bndc_member_types';
		$sql_mt = "CREATE TABLE {$member_types} (
			id          BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
			name        VARCHAR(100)    NOT NULL,
			slug        VARCHAR(100)    NOT NULL,
			description TEXT            NULL,
			color       VARCHAR(20)     NOT NULL DEFAULT '#6366f1',
			icon        VARCHAR(100)    NOT NULL DEFAULT '',
			sort_order  INT             NOT NULL DEFAULT 0,
			created_at  DATETIME        NOT NULL DEFAULT CURRENT_TIMESTAMP,
			PRIMARY KEY  (id),
			UNIQUE KEY slug (slug(191)),
			KEY sort_order (sort_order)
		) {$charset};";

		// ---- bndc_user_member_types ---- (pivot: user ↔ member-type, many-to-many)
		$user_types = $wpdb->prefix . 'bndc_user_member_types';
		$sql_umt = "CREATE TABLE {$user_types} (
			user_id        BIGINT UNSIGNED NOT NULL,
			member_type_id BIGINT UNSIGNED NOT NULL,
			set_by         BIGINT UNSIGNED NULL,
			set_at         DATETIME        NOT NULL DEFAULT CURRENT_TIMESTAMP,
			PRIMARY KEY  (user_id, member_type_id),
			KEY member_type_id (member_type_id)
		) {$charset};";

		// ---- bndc_group_types ----
		$group_types = $wpdb->prefix . 'bndc_group_types';
		$sql_gt = "CREATE TABLE {$group_types} (
			id          BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
			name        VARCHAR(100)    NOT NULL,
			slug        VARCHAR(100)    NOT NULL,
			description TEXT            NULL,
			color       VARCHAR(20)     NOT NULL DEFAULT '#10b981',
			icon        VARCHAR(100)    NOT NULL DEFAULT '',
			sort_order  INT             NOT NULL DEFAULT 0,
			created_at  DATETIME        NOT NULL DEFAULT CURRENT_TIMESTAMP,
			PRIMARY KEY  (id),
			UNIQUE KEY slug (slug(191)),
			KEY sort_order (sort_order)
		) {$charset};";

		require_once ABSPATH . 'wp-admin/includes/upgrade.php';
		dbDelta( $sql_mt );
		dbDelta( $sql_umt );
		dbDelta( $sql_gt );

		// Add type_id column to bndc_groups if it does not exist yet.
		$groups_table = $wpdb->prefix . 'bndc_groups';
		$col = $wpdb->get_results( $wpdb->prepare(
			"SELECT COLUMN_NAME FROM INFORMATION_SCHEMA.COLUMNS
			 WHERE TABLE_SCHEMA = %s AND TABLE_NAME = %s AND COLUMN_NAME = 'type_id'",
			DB_NAME,
			$groups_table
		) );

		if ( empty( $col ) ) {
			// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			$wpdb->query( "ALTER TABLE {$groups_table} ADD COLUMN type_id BIGINT UNSIGNED NULL DEFAULT NULL AFTER visibility, ADD KEY type_id (type_id)" );
		}
	}

	public function down(): void {
		global $wpdb;

		// Remove type_id column from bndc_groups.
		$groups_table = $wpdb->prefix . 'bndc_groups';
		$col = $wpdb->get_results( $wpdb->prepare(
			"SELECT COLUMN_NAME FROM INFORMATION_SCHEMA.COLUMNS
			 WHERE TABLE_SCHEMA = %s AND TABLE_NAME = %s AND COLUMN_NAME = 'type_id'",
			DB_NAME,
			$groups_table
		) );
		if ( ! empty( $col ) ) {
			// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			$wpdb->query( "ALTER TABLE {$groups_table} DROP KEY type_id, DROP COLUMN type_id" );
		}

		$tables = [ 'bndc_user_member_types', 'bndc_member_types', 'bndc_group_types' ];
		foreach ( $tables as $t ) {
			// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			$wpdb->query( "DROP TABLE IF EXISTS {$wpdb->prefix}{$t}" );
		}
	}
};
