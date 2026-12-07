<?php
/**
 * Migration 0021 — Create push notification tables: bc_push_subscriptions,
 * bc_push_campaigns, bc_push_notification_log.
 *
 * Powers the Pro Push Notifications module (browser Web Push now; the schema
 * already anticipates Android/iOS device rows and additional delivery
 * channels so no ALTER is needed when those ship later — see
 * Pro add-on documentation, push notifications plan).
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

		// ---- bc_push_subscriptions ----
		// One row per browser/device push endpoint. device_type already covers
		// 'android'/'ios' so future mobile channels reuse this same table.
		$subs = $wpdb->prefix . 'bc_push_subscriptions';
		$sql_subs = "CREATE TABLE IF NOT EXISTS {$subs} (
			id             BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
			user_id        BIGINT UNSIGNED NOT NULL,
			endpoint       VARCHAR(500)    NOT NULL,
			endpoint_hash  CHAR(64)        NOT NULL,
			p256dh         VARCHAR(255)    NOT NULL DEFAULT '',
			auth           VARCHAR(255)    NOT NULL DEFAULT '',
			device_type    ENUM('browser','android','ios') NOT NULL DEFAULT 'browser',
			user_agent     VARCHAR(255)    NOT NULL DEFAULT '',
			is_active      TINYINT(1)      NOT NULL DEFAULT 1,
			created_at     DATETIME        NOT NULL DEFAULT CURRENT_TIMESTAMP,
			last_seen_at   DATETIME        NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
			PRIMARY KEY (id),
			UNIQUE KEY user_endpoint (user_id, endpoint_hash),
			KEY user_id   (user_id),
			KEY is_active (is_active)
		) {$charset};";

		// ---- bc_push_campaigns ----
		// Every send — an event-triggered type definition or an admin
		// custom/scheduled broadcast. audience_json holds targeting params.
		$campaigns = $wpdb->prefix . 'bc_push_campaigns';
		$sql_campaigns = "CREATE TABLE IF NOT EXISTS {$campaigns} (
			id                BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
			source            ENUM('event','admin') NOT NULL DEFAULT 'admin',
			event_type        VARCHAR(100)    NULL DEFAULT NULL,
			title             VARCHAR(255)    NOT NULL DEFAULT '',
			body              TEXT            NOT NULL,
			icon              VARCHAR(1000)   NOT NULL DEFAULT '',
			url               VARCHAR(1000)   NOT NULL DEFAULT '',
			audience_type     ENUM('all','roles','plans','users','segment') NOT NULL DEFAULT 'all',
			audience_json     LONGTEXT        NOT NULL DEFAULT '',
			status            ENUM('draft','scheduled','queued','sending','sent','cancelled','failed') NOT NULL DEFAULT 'draft',
			scheduled_at      DATETIME        NULL DEFAULT NULL,
			created_by        BIGINT UNSIGNED NULL DEFAULT NULL,
			recipients_count  INT UNSIGNED    NOT NULL DEFAULT 0,
			delivered_count   INT UNSIGNED    NOT NULL DEFAULT 0,
			failed_count      INT UNSIGNED    NOT NULL DEFAULT 0,
			clicked_count     INT UNSIGNED    NOT NULL DEFAULT 0,
			created_at        DATETIME        NOT NULL DEFAULT CURRENT_TIMESTAMP,
			sent_at           DATETIME        NULL DEFAULT NULL,
			PRIMARY KEY (id),
			KEY status       (status),
			KEY event_type   (event_type),
			KEY scheduled_at (scheduled_at)
		) {$charset};";

		// ---- bc_push_notification_log ----
		// One row per recipient per attempt — the shared delivery ledger every
		// channel writes to (web push today; android/ios/sms/webhook later).
		$log = $wpdb->prefix . 'bc_push_notification_log';
		$sql_log = "CREATE TABLE IF NOT EXISTS {$log} (
			id               BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
			campaign_id      BIGINT UNSIGNED NULL DEFAULT NULL,
			user_id          BIGINT UNSIGNED NOT NULL,
			subscription_id  BIGINT UNSIGNED NULL DEFAULT NULL,
			channel          VARCHAR(30)     NOT NULL DEFAULT 'web_push',
			payload          LONGTEXT        NOT NULL,
			status           ENUM('queued','sent','failed','retrying') NOT NULL DEFAULT 'queued',
			attempts         TINYINT UNSIGNED NOT NULL DEFAULT 0,
			next_retry_at    DATETIME        NULL DEFAULT NULL,
			error_message    VARCHAR(255)    NULL DEFAULT NULL,
			created_at       DATETIME        NOT NULL DEFAULT CURRENT_TIMESTAMP,
			sent_at          DATETIME        NULL DEFAULT NULL,
			PRIMARY KEY (id),
			KEY campaign_id           (campaign_id),
			KEY user_id               (user_id),
			KEY status_next_retry     (status, next_retry_at)
		) {$charset};";

		require_once ABSPATH . 'wp-admin/includes/upgrade.php';
		dbDelta( $sql_subs );
		dbDelta( $sql_campaigns );
		dbDelta( $sql_log );
	}

	public function down(): void {
		global $wpdb;
		// phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$wpdb->query( "DROP TABLE IF EXISTS {$wpdb->prefix}bc_push_notification_log" );
		$wpdb->query( "DROP TABLE IF EXISTS {$wpdb->prefix}bc_push_campaigns" );
		$wpdb->query( "DROP TABLE IF EXISTS {$wpdb->prefix}bc_push_subscriptions" );
		// phpcs:enable
	}
};
