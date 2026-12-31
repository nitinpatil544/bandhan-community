<?php
/**
 * Migration 0018 — Seed the default "Free" membership plan and backfill
 * every existing WordPress user onto it.
 *
 * Data migration (no schema change). Guarantees MembershipGate never has to
 * special-case "user has no plan row" — every user, old and new, always has
 * exactly one row in bndc_membership_members. Idempotent: safe to re-run.
 *
 * @package BandhanCommunity\Database\Migrations
 */

declare( strict_types=1 );

use BandhanCommunity\Database\MigrationContract;

defined( 'ABSPATH' ) || exit;

return new class() implements MigrationContract {

	public function up(): void {
		global $wpdb;

		$plans   = $wpdb->prefix . 'bndc_membership_plans';
		$members = $wpdb->prefix . 'bndc_membership_members';

		$db_charset       = strtolower( (string) ( $wpdb->charset ?? '' ) );
		$supports_utf8mb4 = 'utf8mb4' === $db_charset
			|| ( '' === $db_charset && false !== stripos( $wpdb->get_charset_collate(), 'utf8mb4' ) );

		// 1) Ensure exactly one default ("Free") plan exists.
		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$default_id = $wpdb->get_var( "SELECT id FROM {$plans} WHERE is_default = 1 LIMIT 1" );

		if ( ! $default_id ) {
			$wpdb->insert(
				$plans,
				[
					'name'             => __( 'Free', 'bandhan-community' ),
					'slug'             => 'free',
					'description'      => __( 'Default plan — automatically assigned to every member.', 'bandhan-community' ),
					'price'            => 0.00,
					'billing_interval' => 'one_time',
					'trial_days'       => 0,
					'level'            => 0,
					'capabilities'     => wp_json_encode( [] ),
					'is_default'       => 1,
					'status'           => 'active',
					'color'            => '#6B7094',
					'icon'             => $supports_utf8mb4 ? '🆓' : '',
					'sort_order'       => 0,
				],
				[ '%s', '%s', '%s', '%f', '%s', '%d', '%d', '%s', '%d', '%s', '%s', '%s', '%d' ]
			);
			$default_id = (int) $wpdb->insert_id;
		}

		if ( ! $default_id ) {
			return; // Should not happen, but never backfill against a missing plan id.
		}

		// 2) Backfill: every WordPress user without a bndc_membership_members row
		// gets one, on the default plan, sourced as 'default'. Single
		// INSERT ... SELECT so it scales to large user tables without loading
		// them into PHP memory, and is naturally idempotent on re-run.
		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQL.NotPrepared
		$wpdb->query( $wpdb->prepare(
			"INSERT INTO {$members} (user_id, plan_id, status, started_at, source)
			 SELECT u.ID, %d, 'active', UTC_TIMESTAMP(), 'default'
			 FROM {$wpdb->users} u
			 WHERE NOT EXISTS ( SELECT 1 FROM {$members} m WHERE m.user_id = u.ID )",
			$default_id
		) );
	}

	public function down(): void {
		global $wpdb;
		// Only remove default-sourced membership rows and the Free plan itself —
		// never touch rows created by manual assignment or purchase.
		// phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$wpdb->query( "DELETE FROM {$wpdb->prefix}bndc_membership_members WHERE source = 'default'" );
		$wpdb->query( "DELETE FROM {$wpdb->prefix}bndc_membership_plans WHERE slug = 'free' AND is_default = 1" );
		// phpcs:enable
	}
};
