<?php
/**
 * Migration 0028 — record when a story was last edited.
 *
 * Stories became editable after publication, so a viewer needs some way to
 * tell that what they are reading is not what was originally posted.
 *
 * The column is nullable with no default rather than mirroring created_at,
 * because NULL is what makes "never edited" distinguishable from "edited the
 * moment it was posted". Defaulting to created_at would make every existing
 * story look like it had been edited.
 *
 * bndc_stories is created by the Pro plugin (migration 0004), so this migration
 * is a no-op on sites running the free plugin alone.
 *
 * @package BandhanCommunity\Database\Migrations
 */

declare( strict_types=1 );

use BandhanCommunity\Database\MigrationContract;

defined( 'ABSPATH' ) || exit;

return new class() implements MigrationContract {

	public function up(): void {
		global $wpdb;

		$stories = $wpdb->prefix . 'bndc_stories';

		if ( ! $this->table_exists( $stories ) ) {
			return;
		}

		if ( ! $this->column_exists( $stories, 'updated_at' ) ) {
			// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
			$wpdb->query( "ALTER TABLE {$stories} ADD COLUMN updated_at DATETIME NULL DEFAULT NULL AFTER created_at" );
		}
	}

	public function down(): void {
		global $wpdb;

		$stories = $wpdb->prefix . 'bndc_stories';

		if ( $this->table_exists( $stories ) && $this->column_exists( $stories, 'updated_at' ) ) {
			// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
			$wpdb->query( "ALTER TABLE {$stories} DROP COLUMN updated_at" );
		}
	}

	private function table_exists( string $table ): bool {
		global $wpdb;
		return (string) $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $table ) ) === $table;
	}

	private function column_exists( string $table, string $column ): bool {
		global $wpdb;
		// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
		$found = $wpdb->get_results( $wpdb->prepare( "SHOW COLUMNS FROM {$table} LIKE %s", $column ) );
		return ! empty( $found );
	}
};
