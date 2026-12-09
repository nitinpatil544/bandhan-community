<?php
/**
 * Migration 0035 — bndc_app_tokens, credentials for the mobile app.
 *
 * One row per signed-in device. The row id doubles as the token's lookup id,
 * which is why the token format carries it: resolving a presented token becomes
 * one indexed primary-key read instead of hashing the candidate against every
 * row in the table.
 *
 * Only the SHA-256 hash of the secret is stored, never the secret. This matters
 * more here than for most secrets in this plugin: an app token is a standing
 * credential for a member's entire account, so a database leak that exposed raw
 * tokens would be an account takeover for every app user at once. With hashes,
 * a leak yields nothing usable.
 *
 * Timestamps are UTC via gmdate(), not MySQL CURRENT_TIMESTAMP. bndc_stories
 * mixes the two and the measured result was an impossible "23.94 hours
 * remaining of an 18.50-hour lifetime"; expiry arithmetic on this table has to
 * be right.
 *
 * Lives in the free plugin's migration directory like every other Pro table
 * (see 0030, 0031, 0032): one runner, one BNDC_DB_VERSION across both plugins.
 * The schema is created everywhere; only the module is licence-gated, so a
 * lapsed licence stops app logins without destroying the record of which
 * devices were signed in.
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
		$table   = $wpdb->prefix . 'bndc_app_tokens';

		require_once ABSPATH . 'wp-admin/includes/upgrade.php';

		// token_hash is CHAR(64) and UNIQUE: sha256 hex is always exactly 64
		// bytes, and the uniqueness makes an accidental duplicate impossible to
		// insert rather than merely unlikely.
		//
		// last_ip is VARCHAR(45) to hold a full IPv6 address; 15 would silently
		// truncate one, and a truncated address in a security list is worse than
		// no address because it looks authoritative.
		$sql = "CREATE TABLE {$table} (
			id           BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
			user_id      BIGINT UNSIGNED NOT NULL,
			token_hash   CHAR(64)        NOT NULL,
			name         VARCHAR(100)    NOT NULL DEFAULT '',
			platform     VARCHAR(20)     NOT NULL DEFAULT '',
			app_version  VARCHAR(20)     NOT NULL DEFAULT '',
			last_used_at DATETIME        NULL,
			last_ip      VARCHAR(45)     NOT NULL DEFAULT '',
			expires_at   DATETIME        NULL,
			created_at   DATETIME        NOT NULL,
			PRIMARY KEY  (id),
			UNIQUE KEY  token_hash (token_hash),
			KEY         user_id (user_id),
			KEY         expires_at (expires_at)
		) {$charset};";

		dbDelta( $sql );
	}

	public function down(): void {
		global $wpdb;

		$table = $wpdb->prefix . 'bndc_app_tokens';
		// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
		$wpdb->query( "DROP TABLE IF EXISTS {$table}" );
	}
};
