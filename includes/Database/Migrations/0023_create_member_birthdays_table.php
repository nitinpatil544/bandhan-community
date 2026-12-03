<?php
/**
 * Migration 0023 — Create bc_member_birthdays for the free "Birthdays" widget.
 *
 * One row per user (PRIMARY KEY user_id — a birthday is either set or it
 * isn't, no history needed). The composite (birth_month, birth_day) index
 * makes "who has a birthday today" a single sargable lookup; the "upcoming"
 * list is computed in PHP from a short-lived cached candidate set (see
 * BirthdayRepository), so no extra range index is needed for that path.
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
		$table   = $wpdb->prefix . 'bc_member_birthdays';

		$sql = "CREATE TABLE IF NOT EXISTS {$table} (
			user_id     BIGINT UNSIGNED NOT NULL,
			birth_month TINYINT UNSIGNED NOT NULL,
			birth_day   TINYINT UNSIGNED NOT NULL,
			birth_year  SMALLINT UNSIGNED NULL,
			show_year   TINYINT(1) NOT NULL DEFAULT 0,
			privacy     VARCHAR(10) NOT NULL DEFAULT 'friends',
			updated_at  DATETIME NOT NULL,
			PRIMARY KEY (user_id),
			KEY month_day (birth_month, birth_day)
		) {$charset};";

		require_once ABSPATH . 'wp-admin/includes/upgrade.php';
		dbDelta( $sql );
	}

	public function down(): void {
		global $wpdb;
		$table = $wpdb->prefix . 'bc_member_birthdays';

		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$wpdb->query( "DROP TABLE IF EXISTS {$table}" );
	}
};
