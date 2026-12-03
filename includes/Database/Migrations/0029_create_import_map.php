<?php
/**
 * Migration 0029 — bc_import_map, the ledger behind the BuddyPress importer.
 *
 * Every imported row records which source row produced it. That single fact is
 * what makes the importer safe:
 *
 *   - Idempotent. A second run skips anything already mapped, so an import
 *     interrupted by a timeout can simply be started again.
 *   - Resumable. Progress is derived from the map, not from a counter that a
 *     crash could leave stale.
 *   - Referential. BuddyPress IDs mean nothing in our tables, so activities
 *     that belong to a group, or comments that belong to an activity, resolve
 *     their parent through this table.
 *   - Reversible. Rollback deletes exactly the rows the import created and
 *     nothing a member wrote afterwards.
 *
 * The UNIQUE KEY on (source, object_type, source_id) enforces idempotency in
 * the database rather than trusting application code to check first, which
 * matters because batches can overlap if a request is retried.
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
		$table   = $wpdb->prefix . 'bc_import_map';

		$sql = "CREATE TABLE IF NOT EXISTS {$table} (
			id          BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
			source      VARCHAR(20)     NOT NULL DEFAULT 'buddypress',
			object_type VARCHAR(40)     NOT NULL,
			source_id   BIGINT UNSIGNED NOT NULL,
			target_id   BIGINT UNSIGNED NOT NULL,
			imported_at DATETIME        NOT NULL DEFAULT CURRENT_TIMESTAMP,
			PRIMARY KEY  (id),
			UNIQUE KEY   source_row (source, object_type, source_id),
			KEY          target_row (object_type, target_id)
		) {$charset};";

		require_once ABSPATH . 'wp-admin/includes/upgrade.php';
		dbDelta( $sql );
	}

	public function down(): void {
		global $wpdb;
		$table = $wpdb->prefix . 'bc_import_map';
		// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
		$wpdb->query( "DROP TABLE IF EXISTS {$table}" );
	}
};
