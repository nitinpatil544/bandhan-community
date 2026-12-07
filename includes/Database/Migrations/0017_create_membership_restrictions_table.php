<?php
/**
 * Migration 0017 — Create bc_membership_restrictions.
 *
 * Generic, polymorphic gating table: any content type (group, forum,
 * activity today; events/courses/media later) can be gated behind a
 * membership plan level and/or a specific set of plan ids by writing one row
 * here — no further schema changes needed as new gated surfaces are added.
 * See the Pro add-on documentation (membership plan) for the reasoning.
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

		$table = $wpdb->prefix . 'bc_membership_restrictions';
		$sql   = "CREATE TABLE IF NOT EXISTS {$table} (
			id                  BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
			object_type         VARCHAR(40)     NOT NULL,
			object_id           BIGINT UNSIGNED NOT NULL,
			required_level      INT UNSIGNED    NULL DEFAULT NULL,
			required_plan_ids   LONGTEXT        NULL DEFAULT NULL,
			created_at          DATETIME        NOT NULL DEFAULT CURRENT_TIMESTAMP,
			updated_at          DATETIME        NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
			PRIMARY KEY  (id),
			UNIQUE KEY object (object_type, object_id)
		) {$charset};";

		require_once ABSPATH . 'wp-admin/includes/upgrade.php';
		dbDelta( $sql );
	}

	public function down(): void {
		global $wpdb;
		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$wpdb->query( "DROP TABLE IF EXISTS {$wpdb->prefix}bc_membership_restrictions" );
	}
};
