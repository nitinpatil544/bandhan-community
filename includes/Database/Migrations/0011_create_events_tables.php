<?php
/**
 * Migration 0011 — Create event tables: bc_events and bc_event_rsvps.
 *
 * Powers the Pro Events module (single, non-recurring events with RSVP).
 * Datetimes (start_at / end_at) are stored in UTC, matching the scheduled-posts
 * convention, and formatted in the viewer's timezone on the client.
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

		// ---- bc_events ----
		$events = $wpdb->prefix . 'bc_events';
		$sql_events = "CREATE TABLE IF NOT EXISTS {$events} (
			id              BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
			organizer_id    BIGINT UNSIGNED NOT NULL,
			group_id        BIGINT UNSIGNED NULL DEFAULT NULL,
			activity_id     BIGINT UNSIGNED NULL DEFAULT NULL,
			title           VARCHAR(255)    NOT NULL,
			description     LONGTEXT        NOT NULL DEFAULT '',
			location_type   ENUM('in_person','online') NOT NULL DEFAULT 'in_person',
			location        VARCHAR(500)    NOT NULL DEFAULT '',
			cover_url        VARCHAR(1000)  NOT NULL DEFAULT '',
			start_at        DATETIME        NOT NULL,
			end_at          DATETIME        NULL DEFAULT NULL,
			privacy         ENUM('public','friends','private') NOT NULL DEFAULT 'public',
			status          ENUM('published','cancelled','draft') NOT NULL DEFAULT 'published',
			going_count     INT UNSIGNED    NOT NULL DEFAULT 0,
			interested_count INT UNSIGNED   NOT NULL DEFAULT 0,
			created_at      DATETIME        NOT NULL DEFAULT CURRENT_TIMESTAMP,
			updated_at      DATETIME        NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
			deleted_at      DATETIME        NULL DEFAULT NULL,
			PRIMARY KEY  (id),
			KEY organizer_id (organizer_id),
			KEY group_id     (group_id),
			KEY status       (status),
			KEY start_at     (start_at)
		) {$charset};";

		// ---- bc_event_rsvps ----
		$rsvps = $wpdb->prefix . 'bc_event_rsvps';
		$sql_rsvps = "CREATE TABLE IF NOT EXISTS {$rsvps} (
			id          BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
			event_id    BIGINT UNSIGNED NOT NULL,
			user_id     BIGINT UNSIGNED NOT NULL,
			status      ENUM('going','interested','declined') NOT NULL DEFAULT 'going',
			created_at  DATETIME        NOT NULL DEFAULT CURRENT_TIMESTAMP,
			updated_at  DATETIME        NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
			PRIMARY KEY (id),
			UNIQUE KEY event_user (event_id, user_id),
			KEY event_id (event_id),
			KEY user_id  (user_id)
		) {$charset};";

		require_once ABSPATH . 'wp-admin/includes/upgrade.php';
		dbDelta( $sql_events );
		dbDelta( $sql_rsvps );
	}

	public function down(): void {
		global $wpdb;
		// phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$wpdb->query( "DROP TABLE IF EXISTS {$wpdb->prefix}bc_event_rsvps" );
		$wpdb->query( "DROP TABLE IF EXISTS {$wpdb->prefix}bc_events" );
		// phpcs:enable
	}
};
