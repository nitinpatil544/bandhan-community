<?php
/**
 * Migration 0019 — Create group-level paid membership tables:
 * bc_group_membership_tiers, bc_group_membership_subscriptions.
 *
 * Powers the Pro GroupMembershipModule (Phase 3 of the Membership feature —
 * group owners/admins define paid tiers scoped to their own group). This is
 * orthogonal to the site-wide bc_membership_plans/bc_membership_members
 * tables from migration 0016: a group can require a site-wide plan level
 * (via bc_membership_restrictions), have its own paid tiers, both, or
 * neither. See the Pro add-on documentation (membership plan).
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

		// ---- bc_group_membership_tiers ----
		$tiers     = $wpdb->prefix . 'bc_group_membership_tiers';
		$sql_tiers = "CREATE TABLE IF NOT EXISTS {$tiers} (
			id                BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
			group_id          BIGINT UNSIGNED NOT NULL,
			name              VARCHAR(150)    NOT NULL,
			description       TEXT            NOT NULL,
			price             DECIMAL(10,2)   NOT NULL DEFAULT 0.00,
			billing_interval  ENUM('one_time','monthly','yearly') NOT NULL DEFAULT 'one_time',
			trial_days        INT UNSIGNED    NOT NULL DEFAULT 0,
			woo_product_id    BIGINT UNSIGNED NULL DEFAULT NULL,
			status            ENUM('active','archived') NOT NULL DEFAULT 'active',
			sort_order        INT UNSIGNED    NOT NULL DEFAULT 0,
			created_at        DATETIME        NOT NULL DEFAULT CURRENT_TIMESTAMP,
			updated_at        DATETIME        NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
			PRIMARY KEY  (id),
			KEY group_id (group_id),
			KEY status   (status)
		) {$charset};";

		// ---- bc_group_membership_subscriptions ----
		$subs     = $wpdb->prefix . 'bc_group_membership_subscriptions';
		$sql_subs = "CREATE TABLE IF NOT EXISTS {$subs} (
			id                    BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
			tier_id               BIGINT UNSIGNED NOT NULL,
			group_id              BIGINT UNSIGNED NOT NULL,
			user_id               BIGINT UNSIGNED NOT NULL,
			status                ENUM('active','expired','cancelled') NOT NULL DEFAULT 'active',
			started_at            DATETIME        NOT NULL DEFAULT CURRENT_TIMESTAMP,
			expires_at            DATETIME        NULL DEFAULT NULL,
			renews_at             DATETIME        NULL DEFAULT NULL,
			source                ENUM('manual','woocommerce') NOT NULL DEFAULT 'manual',
			woo_order_id          BIGINT UNSIGNED NULL DEFAULT NULL,
			woo_subscription_id   BIGINT UNSIGNED NULL DEFAULT NULL,
			granted_by            BIGINT UNSIGNED NULL DEFAULT NULL,
			created_at            DATETIME        NOT NULL DEFAULT CURRENT_TIMESTAMP,
			updated_at            DATETIME        NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
			PRIMARY KEY  (id),
			UNIQUE KEY group_user (group_id, user_id),
			KEY tier_id    (tier_id),
			KEY status     (status),
			KEY expires_at (expires_at)
		) {$charset};";

		require_once ABSPATH . 'wp-admin/includes/upgrade.php';
		dbDelta( $sql_tiers );
		dbDelta( $sql_subs );
	}

	public function down(): void {
		global $wpdb;
		// phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$wpdb->query( "DROP TABLE IF EXISTS {$wpdb->prefix}bc_group_membership_subscriptions" );
		$wpdb->query( "DROP TABLE IF EXISTS {$wpdb->prefix}bc_group_membership_tiers" );
		// phpcs:enable
	}
};
