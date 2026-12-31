<?php
/**
 * Migration 0006 — Seed points-milestone badges.
 *
 * Adds badges that unlock from a member's total points (including points an
 * admin awards manually), complementing the activity-based badges seeded in
 * migration 0004. Idempotent: each badge is inserted only if its slug is absent.
 *
 * @package BandhanCommunity\Database\Migrations
 */

declare( strict_types=1 );

use BandhanCommunity\Database\MigrationContract;

defined( 'ABSPATH' ) || exit;

return new class() implements MigrationContract {

	public function up(): void {
		global $wpdb;
		$table = $wpdb->prefix . 'bndc_badges';

		// name, slug, description, icon, color, condition_type, condition_value
		$badges = [
			[ 'Rising Star', 'rising-star', 'Earned 100 points',   '🌟', '#F59E0B', 'total_points', 100 ],
			[ 'Champion',    'champion',    'Earned 500 points',   '🏆', '#5B6AF0', 'total_points', 500 ],
			[ 'Legend',      'legend',      'Earned 1,000 points', '💎', '#7C3AED', 'total_points', 1000 ],
		];

		$db_charset       = strtolower( (string) ( $wpdb->charset ?? '' ) );
		$supports_utf8mb4 = 'utf8mb4' === $db_charset
			|| ( '' === $db_charset && false !== stripos( $wpdb->get_charset_collate(), 'utf8mb4' ) );

		foreach ( $badges as $b ) {
			$exists = (int) $wpdb->get_var(
				$wpdb->prepare( "SELECT COUNT(*) FROM {$table} WHERE slug = %s", $b[1] )
			);
			if ( $exists > 0 ) {
				continue;
			}

			$wpdb->insert(
				$table,
				[
					'name'            => $b[0],
					'slug'            => $b[1],
					'description'     => $b[2],
					'icon'            => $supports_utf8mb4 ? $b[3] : '',
					'color'           => $b[4],
					'condition_type'  => $b[5],
					'condition_value' => $b[6],
				],
				[ '%s', '%s', '%s', '%s', '%s', '%s', '%d' ]
			);
		}
	}

	public function down(): void {
		global $wpdb;
		$table = $wpdb->prefix . 'bndc_badges';
		$wpdb->query( "DELETE FROM {$table} WHERE slug IN ('rising-star','champion','legend')" );
	}
};
