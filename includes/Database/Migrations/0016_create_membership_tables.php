<?php
/**
 * Migration 0016 — Create Membership tables: bc_membership_plans,
 * bc_membership_members, bc_membership_log.
 *
 * Powers the Pro Membership module (site-wide plans/tiers). See
 * the Pro add-on documentation (membership plan) for the full design, including why gating for
 * groups/forum/feed content lives in a separate generic table
 * (bc_membership_restrictions, migration 0017) rather than as columns here.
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

		// ---- bc_membership_plans ----
		$plans     = $wpdb->prefix . 'bc_membership_plans';
		$sql_plans = "CREATE TABLE IF NOT EXISTS {$plans} (
			id                BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
			name              VARCHAR(150)    NOT NULL,
			slug              VARCHAR(150)    NOT NULL,
			description       TEXT            NOT NULL,
			price             DECIMAL(10,2)   NOT NULL DEFAULT 0.00,
			billing_interval  ENUM('one_time','monthly','yearly') NOT NULL DEFAULT 'one_time',
			trial_days        INT UNSIGNED    NOT NULL DEFAULT 0,
			level             INT UNSIGNED    NOT NULL DEFAULT 0,
			capabilities      LONGTEXT        NULL DEFAULT NULL,
			is_default        TINYINT(1)      NOT NULL DEFAULT 0,
			status            ENUM('active','archived') NOT NULL DEFAULT 'active',
			color             VARCHAR(20)     NOT NULL DEFAULT '#6366f1',
			icon              VARCHAR(20)     NOT NULL DEFAULT '',
			woo_product_id    BIGINT UNSIGNED NULL DEFAULT NULL,
			sort_order        INT UNSIGNED    NOT NULL DEFAULT 0,
			created_at        DATETIME        NOT NULL DEFAULT CURRENT_TIMESTAMP,
			updated_at        DATETIME        NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
			PRIMARY KEY  (id),
			UNIQUE KEY slug (slug),
			KEY status (status),
			KEY level  (level)
		) {$charset};";

		// ---- bc_membership_members ----
		$members     = $wpdb->prefix . 'bc_membership_members';
		$sql_members = "CREATE TABLE IF NOT EXISTS {$members} (
			id                    BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
			user_id               BIGINT UNSIGNED NOT NULL,
			plan_id               BIGINT UNSIGNED NOT NULL,
			status                ENUM('active','trialing','expired','cancelled') NOT NULL DEFAULT 'active',
			started_at            DATETIME        NOT NULL DEFAULT CURRENT_TIMESTAMP,
			expires_at            DATETIME        NULL DEFAULT NULL,
			renews_at             DATETIME        NULL DEFAULT NULL,
			source                ENUM('manual','woocommerce','default') NOT NULL DEFAULT 'manual',
			woo_order_id          BIGINT UNSIGNED NULL DEFAULT NULL,
			woo_subscription_id   BIGINT UNSIGNED NULL DEFAULT NULL,
			granted_by            BIGINT UNSIGNED NULL DEFAULT NULL,
			created_at            DATETIME        NOT NULL DEFAULT CURRENT_TIMESTAMP,
			updated_at            DATETIME        NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
			PRIMARY KEY  (id),
			UNIQUE KEY user_id (user_id),
			KEY plan_id    (plan_id),
			KEY status     (status),
			KEY expires_at (expires_at)
		) {$charset};";

		// ---- bc_membership_log ----
		$log     = $wpdb->prefix . 'bc_membership_log';
		$sql_log = "CREATE TABLE IF NOT EXISTS {$log} (
			id          BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
			user_id     BIGINT UNSIGNED NOT NULL,
			plan_id     BIGINT UNSIGNED NULL DEFAULT NULL,
			group_id    BIGINT UNSIGNED NULL DEFAULT NULL,
			event_type  ENUM('assigned','upgraded','downgraded','expired','cancelled','renewed') NOT NULL,
			actor_id    BIGINT UNSIGNED NOT NULL DEFAULT 0,
			note        VARCHAR(255)    NOT NULL DEFAULT '',
			created_at  DATETIME        NOT NULL DEFAULT CURRENT_TIMESTAMP,
			PRIMARY KEY  (id),
			KEY user_id    (user_id),
			KEY plan_id    (plan_id),
			KEY event_type (event_type)
		) {$charset};";

		require_once ABSPATH . 'wp-admin/includes/upgrade.php';
		dbDelta( $sql_plans );
		dbDelta( $sql_members );
		dbDelta( $sql_log );
	}

	public function down(): void {
		global $wpdb;
		// phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$wpdb->query( "DROP TABLE IF EXISTS {$wpdb->prefix}bc_membership_log" );
		$wpdb->query( "DROP TABLE IF EXISTS {$wpdb->prefix}bc_membership_members" );
		$wpdb->query( "DROP TABLE IF EXISTS {$wpdb->prefix}bc_membership_plans" );
		// phpcs:enable
	}
};
