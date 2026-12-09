<?php
/**
 * Migration 0036 — per-member archive state for conversations.
 *
 * Archiving is private to each member, so the state lives on the member's own
 * participants row, not on the conversation. A member archiving a conversation
 * changes nothing for the other participant, and no message is touched.
 *
 * The column is nullable with no default: NULL means "not archived", so every
 * existing row stays in its owner's inbox without any data update. It is a
 * timestamp rather than a flag so the moment of archiving is kept (useful for
 * future features such as auto-archive rules or retention).
 *
 * The composite key serves the two list queries (inbox: archived_at IS NULL,
 * archived: archived_at IS NOT NULL) and the archived-count query.
 *
 * Idempotent: safe to run twice, and a no-op if the table is missing.
 *
 * @package BandhanCommunity\Database\Migrations
 */

declare( strict_types=1 );

use BandhanCommunity\Database\MigrationContract;

defined( 'ABSPATH' ) || exit;

return new class() implements MigrationContract {

	public function up(): void {
		global $wpdb;

		$table = $wpdb->prefix . 'bndc_conversation_participants';

		if ( ! $this->table_exists( $table ) ) {
			return;
		}

		if ( ! $this->column_exists( $table, 'archived_at' ) ) {
			// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
			$wpdb->query( "ALTER TABLE {$table} ADD COLUMN archived_at DATETIME NULL DEFAULT NULL AFTER is_muted" );
		}

		if ( ! $this->index_exists( $table, 'user_archived' ) ) {
			// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
			$wpdb->query( "ALTER TABLE {$table} ADD KEY user_archived (user_id, archived_at)" );
		}
	}

	public function down(): void {
		global $wpdb;

		$table = $wpdb->prefix . 'bndc_conversation_participants';

		if ( ! $this->table_exists( $table ) ) {
			return;
		}

		if ( $this->index_exists( $table, 'user_archived' ) ) {
			// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
			$wpdb->query( "ALTER TABLE {$table} DROP INDEX user_archived" );
		}

		if ( $this->column_exists( $table, 'archived_at' ) ) {
			// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
			$wpdb->query( "ALTER TABLE {$table} DROP COLUMN archived_at" );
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

	private function index_exists( string $table, string $index ): bool {
		global $wpdb;
		// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
		$found = $wpdb->get_results( $wpdb->prepare( "SHOW INDEX FROM {$table} WHERE Key_name = %s", $index ) );
		return ! empty( $found );
	}
};
