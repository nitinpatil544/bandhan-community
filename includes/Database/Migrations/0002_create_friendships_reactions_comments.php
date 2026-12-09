<?php
/**
 * Migration 0002 — Create bndc_friendships, bndc_reactions, bndc_comments tables.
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

		// ---- bndc_friendships ----
		$friendships = $wpdb->prefix . 'bndc_friendships';
		$sql_friendships = "CREATE TABLE {$friendships} (
			id          BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
			initiator_id BIGINT UNSIGNED NOT NULL,
			friend_id   BIGINT UNSIGNED NOT NULL,
			status      ENUM('pending','accepted','rejected','blocked','restricted') NOT NULL DEFAULT 'pending',
			created_at  DATETIME        NOT NULL DEFAULT CURRENT_TIMESTAMP,
			updated_at  DATETIME        NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
			PRIMARY KEY  (id),
			UNIQUE KEY unique_pair (initiator_id, friend_id),
			KEY friend_id   (friend_id),
			KEY status      (status)
		) {$charset};";

		// ---- bndc_reactions ----
		$reactions = $wpdb->prefix . 'bndc_reactions';
		$sql_reactions = "CREATE TABLE {$reactions} (
			id            BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
			user_id       BIGINT UNSIGNED NOT NULL,
			object_type   VARCHAR(50)     NOT NULL,
			object_id     BIGINT UNSIGNED NOT NULL,
			reaction_type VARCHAR(50)     NOT NULL DEFAULT 'like',
			created_at    DATETIME        NOT NULL DEFAULT CURRENT_TIMESTAMP,
			PRIMARY KEY   (id),
			UNIQUE KEY unique_reaction (user_id, object_type, object_id),
			KEY object     (object_type, object_id),
			KEY reaction_type (reaction_type)
		) {$charset};";

		// ---- bndc_comments ----
		$comments = $wpdb->prefix . 'bndc_comments';
		$sql_comments = "CREATE TABLE {$comments} (
			id            BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
			activity_id   BIGINT UNSIGNED NOT NULL,
			user_id       BIGINT UNSIGNED NOT NULL,
			parent_id     BIGINT UNSIGNED NULL DEFAULT NULL,
			depth         TINYINT         NOT NULL DEFAULT 0,
			content       TEXT            NOT NULL,
			content_html  TEXT            NOT NULL,
			reaction_count INT UNSIGNED   NOT NULL DEFAULT 0,
			status        ENUM('approved','pending','spam','deleted') NOT NULL DEFAULT 'approved',
			created_at    DATETIME        NOT NULL DEFAULT CURRENT_TIMESTAMP,
			updated_at    DATETIME        NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
			deleted_at    DATETIME        NULL DEFAULT NULL,
			PRIMARY KEY   (id),
			KEY activity_id (activity_id),
			KEY user_id     (user_id),
			KEY parent_id   (parent_id),
			KEY status      (status)
		) {$charset};";

		require_once ABSPATH . 'wp-admin/includes/upgrade.php';
		dbDelta( $sql_friendships );
		dbDelta( $sql_reactions );
		dbDelta( $sql_comments );
	}

	public function down(): void {
		global $wpdb;
		// phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$wpdb->query( "DROP TABLE IF EXISTS {$wpdb->prefix}bndc_comments" );
		$wpdb->query( "DROP TABLE IF EXISTS {$wpdb->prefix}bndc_reactions" );
		$wpdb->query( "DROP TABLE IF EXISTS {$wpdb->prefix}bndc_friendships" );
		// phpcs:enable
	}
};
