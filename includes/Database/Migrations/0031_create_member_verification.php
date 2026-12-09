<?php
/**
 * Migration 0031 — bndc_member_verification, the record behind verified badges.
 *
 * One row per member rather than a boolean in user meta, because verification
 * is a trust decision and the interesting part is the audit trail: who granted
 * it, when, on what grounds, and whether it was later revoked. A meta flag
 * answers none of that, and cannot express a pending request at all.
 *
 * user_id is the PRIMARY KEY, so a member can only hold one verification
 * record and the "already requested / already verified" case is enforced by
 * the database rather than by application code remembering to check.
 *
 * The request columns (note, requested_at) are present even though the first
 * release is admin-grant only. They cost nothing empty and mean the member
 * request queue can be added later without a second migration touching a table
 * that by then holds live trust decisions.
 *
 * Timestamps are written by PHP with gmdate() (UTC), never by MySQL
 * CURRENT_TIMESTAMP. bndc_stories mixes the two — created_at defaults to the
 * server's local time while expires_at is written with gmdate() — which makes
 * any arithmetic across the pair wrong by the site's UTC offset. This table
 * does not repeat that.
 *
 * Lives in the free plugin's migration directory like every other Pro table:
 * there is one migration runner and one BNDC_DB_VERSION shared by both plugins.
 * The schema is created for every install; only the UI and REST routes are
 * licence-gated, so a lapsed licence hides badges without destroying the
 * record of who was verified.
 *
 * @package BandhanCommunity\Database\Migrations
 */

declare( strict_types=1 );

use BandhanCommunity\Database\MigrationContract;

defined( 'ABSPATH' ) || exit;

return new class() implements MigrationContract {

	public function up(): void {
		global $wpdb;

		$charset = $wpdb->get_charset_collate();
		$table   = $wpdb->prefix . 'bndc_member_verification';

		$sql = "CREATE TABLE {$table} (
			user_id      BIGINT UNSIGNED NOT NULL,
			status       VARCHAR(20)     NOT NULL DEFAULT 'pending',
			note         TEXT            NULL,
			reason       VARCHAR(255)    NULL,
			reviewed_by  BIGINT UNSIGNED NULL,
			reviewed_at  DATETIME        NULL,
			requested_at DATETIME        NOT NULL,
			PRIMARY KEY  (user_id),
			KEY          status (status),
			KEY          reviewed_at (reviewed_at)
		) {$charset};";

		require_once ABSPATH . 'wp-admin/includes/upgrade.php';
		dbDelta( $sql );

		$this->backfill_legacy_meta( $table );
	}

	/**
	 * Adopt anyone already flagged by the legacy bndc_verified user meta.
	 *
	 * That meta was read by the profile template but never written by any code
	 * path, so on most installs this finds nothing. It is here for sites where
	 * an administrator set it by hand (or by snippet) to work around the
	 * missing feature — their badges must survive the upgrade.
	 *
	 * The meta is deliberately left in place rather than deleted, so the
	 * migration stays reversible and nothing is destroyed on rollback.
	 */
	private function backfill_legacy_meta( string $table ): void {
		global $wpdb;

		$user_ids = $wpdb->get_col(
			"SELECT user_id FROM {$wpdb->usermeta}
			 WHERE meta_key = 'bndc_verified'
			   AND meta_value NOT IN ('', '0')"
		);

		if ( empty( $user_ids ) ) {
			return;
		}

		$now = gmdate( 'Y-m-d H:i:s' );

		foreach ( $user_ids as $user_id ) {
			$wpdb->query(
				$wpdb->prepare(
					"INSERT IGNORE INTO {$table}
					 (user_id, status, reason, reviewed_at, requested_at)
					 VALUES (%d, 'approved', %s, %s, %s)",
					(int) $user_id,
					'Imported from the legacy bndc_verified flag.',
					$now,
					$now
				)
			);
		}
	}

	public function down(): void {
		global $wpdb;
		$table = $wpdb->prefix . 'bndc_member_verification';
		// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
		$wpdb->query( "DROP TABLE IF EXISTS {$table}" );
	}
};
