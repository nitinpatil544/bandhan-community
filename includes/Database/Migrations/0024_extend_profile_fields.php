<?php
/**
 * Migration 0024 — Extend bndc_profile_fields / bndc_profile_field_values for the
 * full Profile Fields system (docs/profile-fields-plan.md).
 *
 * Additive-only ALTERs: no existing column is renamed, retyped or dropped, so
 * anything already reading these tables keeps working. `privacy` is
 * backfilled from the legacy `is_public` flag, which stays in place (legacy
 * readers) but the engine treats `privacy` as the source of truth.
 *
 * @package BandhanCommunity\Database\Migrations
 */

declare( strict_types=1 );

use BandhanCommunity\Database\MigrationContract;

defined( 'ABSPATH' ) || exit;

return new class() implements MigrationContract {

	public function up(): void {
		global $wpdb;

		$fields = $wpdb->prefix . 'bndc_profile_fields';
		$values = $wpdb->prefix . 'bndc_profile_field_values';

		// Column list per table so each ALTER runs only when needed —
		// dbDelta can't add columns to tables created with CREATE TABLE IF
		// NOT EXISTS reliably, so plain guarded ALTERs are used instead.
		$field_columns = [
			'description'    => "ALTER TABLE {$fields} ADD COLUMN description TEXT NULL AFTER type",
			'settings'       => "ALTER TABLE {$fields} ADD COLUMN settings LONGTEXT NULL AFTER options",
			'placements'     => "ALTER TABLE {$fields} ADD COLUMN placements LONGTEXT NULL AFTER settings",
			'privacy'        => "ALTER TABLE {$fields} ADD COLUMN privacy VARCHAR(20) NOT NULL DEFAULT 'public' AFTER placements",
			'member_privacy' => "ALTER TABLE {$fields} ADD COLUMN member_privacy TINYINT(1) NOT NULL DEFAULT 0 AFTER privacy",
			'is_enabled'     => "ALTER TABLE {$fields} ADD COLUMN is_enabled TINYINT(1) NOT NULL DEFAULT 1 AFTER member_privacy",
			'is_system'      => "ALTER TABLE {$fields} ADD COLUMN is_system TINYINT(1) NOT NULL DEFAULT 0 AFTER is_enabled",
			'updated_at'     => "ALTER TABLE {$fields} ADD COLUMN updated_at DATETIME NULL AFTER created_at",
		];
		foreach ( $field_columns as $column => $sql ) {
			if ( ! $this->column_exists( $fields, $column ) ) {
				// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
				$wpdb->query( $sql );
			}
		}

		if ( ! $this->column_exists( $values, 'privacy' ) ) {
			// Per-value member privacy override (NULL = inherit field default).
			// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
			$wpdb->query( "ALTER TABLE {$values} ADD COLUMN privacy VARCHAR(20) NULL AFTER value" );
		}

		// Index for unique-value validation and batched directory loads.
		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$has_index = (bool) $wpdb->get_var( $wpdb->prepare(
			'SELECT COUNT(1) FROM information_schema.statistics
			 WHERE table_schema = DATABASE() AND table_name = %s AND index_name = %s',
			$values,
			'field_id'
		) );
		if ( ! $has_index ) {
			// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
			$wpdb->query( "ALTER TABLE {$values} ADD KEY field_id (field_id)" );
		}

		// Backfill privacy from the legacy is_public flag (pre-existing rows
		// only — new rows always carry an explicit privacy value).
		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$wpdb->query( "UPDATE {$fields} SET privacy = 'members' WHERE is_public = 0 AND privacy = 'public'" );
	}

	public function down(): void {
		global $wpdb;

		$fields = $wpdb->prefix . 'bndc_profile_fields';
		$values = $wpdb->prefix . 'bndc_profile_field_values';

		foreach ( [ 'description', 'settings', 'placements', 'privacy', 'member_privacy', 'is_enabled', 'is_system', 'updated_at' ] as $column ) {
			if ( $this->column_exists( $fields, $column ) ) {
				// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
				$wpdb->query( "ALTER TABLE {$fields} DROP COLUMN {$column}" );
			}
		}
		if ( $this->column_exists( $values, 'privacy' ) ) {
			// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
			$wpdb->query( "ALTER TABLE {$values} DROP COLUMN privacy" );
		}
	}

	private function column_exists( string $table, string $column ): bool {
		global $wpdb;

		return (bool) $wpdb->get_var( $wpdb->prepare(
			'SELECT COUNT(1) FROM information_schema.columns
			 WHERE table_schema = DATABASE() AND table_name = %s AND column_name = %s',
			$table,
			$column
		) );
	}
};
