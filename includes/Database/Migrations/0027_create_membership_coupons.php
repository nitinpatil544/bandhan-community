<?php
/**
 * Migration 0027 — Membership coupon codes.
 *
 * Two tables powering the Pro Membership coupon feature (schema ships in the
 * free plugin, consistent with bc_membership_* in 0016, so the Pro module can
 * assume the tables exist):
 *
 *  - bc_membership_coupons     — the coupon definitions.
 *  - bc_coupon_redemptions     — one row per successful redemption, used to
 *                                enforce per-user limits and for audit/GDPR.
 *
 * discount_type:
 *   percent — value is a percentage (0–100) off the plan price.
 *   fixed   — value is a fixed amount off the plan price.
 *   free    — grants the plan at no charge regardless of value.
 * (percent 100 / fixed >= price are also treated as "free" at redeem time.)
 *
 * applies_to:
 *   all   — any active plan.
 *   plans — only the plan IDs listed in plan_ids (comma-separated).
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

		$coupons = $wpdb->prefix . 'bc_membership_coupons';
		$sql_coupons = "CREATE TABLE IF NOT EXISTS {$coupons} (
			id              BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
			code            VARCHAR(64)     NOT NULL,
			discount_type   ENUM('percent','fixed','free') NOT NULL DEFAULT 'percent',
			discount_value  DECIMAL(10,2)   NOT NULL DEFAULT 0.00,
			applies_to      ENUM('all','plans') NOT NULL DEFAULT 'all',
			plan_ids        VARCHAR(255)    NOT NULL DEFAULT '',
			usage_limit     INT UNSIGNED    NULL DEFAULT NULL,
			per_user_limit  INT UNSIGNED    NOT NULL DEFAULT 1,
			used_count      INT UNSIGNED    NOT NULL DEFAULT 0,
			starts_at       DATETIME        NULL DEFAULT NULL,
			expires_at      DATETIME        NULL DEFAULT NULL,
			status          ENUM('active','inactive') NOT NULL DEFAULT 'active',
			created_at      DATETIME        NOT NULL DEFAULT CURRENT_TIMESTAMP,
			updated_at      DATETIME        NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
			PRIMARY KEY  (id),
			UNIQUE KEY code (code),
			KEY status (status)
		) {$charset};";

		$redemptions = $wpdb->prefix . 'bc_coupon_redemptions';
		$sql_redemptions = "CREATE TABLE IF NOT EXISTS {$redemptions} (
			id               BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
			coupon_id        BIGINT UNSIGNED NOT NULL,
			user_id          BIGINT UNSIGNED NOT NULL,
			plan_id          BIGINT UNSIGNED NULL DEFAULT NULL,
			order_id         BIGINT UNSIGNED NULL DEFAULT NULL,
			discount_applied DECIMAL(10,2)   NOT NULL DEFAULT 0.00,
			created_at       DATETIME        NOT NULL DEFAULT CURRENT_TIMESTAMP,
			PRIMARY KEY  (id),
			KEY coupon_id (coupon_id),
			KEY user_id   (user_id)
		) {$charset};";

		require_once ABSPATH . 'wp-admin/includes/upgrade.php';
		dbDelta( $sql_coupons );
		dbDelta( $sql_redemptions );
	}

	public function down(): void {
		global $wpdb;
		// phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$wpdb->query( "DROP TABLE IF EXISTS {$wpdb->prefix}bc_coupon_redemptions" );
		$wpdb->query( "DROP TABLE IF EXISTS {$wpdb->prefix}bc_membership_coupons" );
		// phpcs:enable
	}
};
