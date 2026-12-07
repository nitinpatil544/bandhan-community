<?php
/**
 * Migration 0025 — Create bc_ads + bc_ad_stats for the Pro Advertising system.
 *
 * Schema lives in the free plugin like every other Pro-tier table (see
 * migration 0004): the feature itself stays gated behind the verified Pro
 * licence. The Pro add-on documentation (ads plan) documents the design.
 *
 * bc_ad_stats keeps one row per ad per day (upserted), so totals and future
 * trend charts are single indexed range queries and the table stays bounded.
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

		$ads = $wpdb->prefix . 'bc_ads';
		$sql_ads = "CREATE TABLE IF NOT EXISTS {$ads} (
			id              BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
			name            VARCHAR(200)    NOT NULL,
			status          ENUM('active','paused','archived') NOT NULL DEFAULT 'active',
			type            ENUM('image','html') NOT NULL DEFAULT 'image',
			content         JSON            NULL,
			target_url      VARCHAR(1000)   NULL,
			placements      JSON            NULL,
			start_at        DATETIME        NULL,
			end_at          DATETIME        NULL,
			weight          TINYINT UNSIGNED NOT NULL DEFAULT 1,
			max_impressions INT UNSIGNED    NOT NULL DEFAULT 0,
			max_clicks      INT UNSIGNED    NOT NULL DEFAULT 0,
			created_at      DATETIME        NOT NULL DEFAULT CURRENT_TIMESTAMP,
			updated_at      DATETIME        NULL,
			PRIMARY KEY (id),
			KEY status (status)
		) {$charset};";

		$stats = $wpdb->prefix . 'bc_ad_stats';
		$sql_stats = "CREATE TABLE IF NOT EXISTS {$stats} (
			id          BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
			ad_id       BIGINT UNSIGNED NOT NULL,
			stat_date   DATE            NOT NULL,
			impressions INT UNSIGNED    NOT NULL DEFAULT 0,
			clicks      INT UNSIGNED    NOT NULL DEFAULT 0,
			PRIMARY KEY (id),
			UNIQUE KEY ad_day (ad_id, stat_date),
			KEY stat_date (stat_date)
		) {$charset};";

		require_once ABSPATH . 'wp-admin/includes/upgrade.php';
		dbDelta( $sql_ads );
		dbDelta( $sql_stats );
	}

	public function down(): void {
		global $wpdb;
		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$wpdb->query( "DROP TABLE IF EXISTS {$wpdb->prefix}bc_ad_stats" );
		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$wpdb->query( "DROP TABLE IF EXISTS {$wpdb->prefix}bc_ads" );
	}
};
