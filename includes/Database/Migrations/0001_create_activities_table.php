<?php
/**
 * Migration 0001 — Create bndc_activities and bndc_activity_meta tables.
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

		// ---- bndc_activities ----
		$activities = $wpdb->prefix . 'bndc_activities';
		$sql_activities = "CREATE TABLE {$activities} (
			id            BIGINT UNSIGNED  NOT NULL AUTO_INCREMENT,
			user_id       BIGINT UNSIGNED  NOT NULL,
			type          VARCHAR(100)     NOT NULL DEFAULT 'status',
			content       LONGTEXT         NOT NULL DEFAULT '',
			content_html  LONGTEXT         NOT NULL DEFAULT '',
			privacy       ENUM('public','friends','private') NOT NULL DEFAULT 'public',
			status        ENUM('published','draft','scheduled','deleted') NOT NULL DEFAULT 'published',
			parent_id     BIGINT UNSIGNED  NULL     DEFAULT NULL,
			group_id      BIGINT UNSIGNED  NULL     DEFAULT NULL,
			is_pinned     TINYINT(1)       NOT NULL DEFAULT 0,
			reaction_count INT UNSIGNED    NOT NULL DEFAULT 0,
			comment_count  INT UNSIGNED    NOT NULL DEFAULT 0,
			share_count    INT UNSIGNED    NOT NULL DEFAULT 0,
			publish_at    DATETIME         NULL     DEFAULT NULL,
			created_at    DATETIME         NOT NULL DEFAULT CURRENT_TIMESTAMP,
			updated_at    DATETIME         NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
			deleted_at    DATETIME         NULL     DEFAULT NULL,
			PRIMARY KEY   (id),
			KEY user_id   (user_id),
			KEY type      (type),
			KEY status    (status),
			KEY group_id  (group_id),
			KEY created_at(created_at),
			KEY publish_at(publish_at)
		) {$charset};";

		// ---- bndc_activity_meta ----
		$activity_meta = $wpdb->prefix . 'bndc_activity_meta';
		$sql_meta = "CREATE TABLE {$activity_meta} (
			meta_id      BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
			activity_id  BIGINT UNSIGNED NOT NULL,
			meta_key     VARCHAR(255)    NOT NULL,
			meta_value   LONGTEXT        NULL,
			PRIMARY KEY  (meta_id),
			KEY activity_id  (activity_id),
			KEY meta_key     (meta_key(191))
		) {$charset};";

		require_once ABSPATH . 'wp-admin/includes/upgrade.php';
		dbDelta( $sql_activities );
		dbDelta( $sql_meta );
	}

	public function down(): void {
		global $wpdb;
		// phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$wpdb->query( "DROP TABLE IF EXISTS {$wpdb->prefix}bndc_activity_meta" );
		$wpdb->query( "DROP TABLE IF EXISTS {$wpdb->prefix}bndc_activities" );
		// phpcs:enable
	}
};
