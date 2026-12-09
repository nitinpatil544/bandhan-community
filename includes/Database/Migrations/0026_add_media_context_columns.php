<?php
/**
 * Migration 0026 — Add comment_id / reply_id / message_id context columns to
 * bndc_media, so a single upload can attach to a comment, a forum reply/topic,
 * or a direct message — not just an activity.
 *
 * Additive-only ALTERs: activity_id and every existing bndc_media query is left
 * untouched. Each new column is nullable and only one of activity_id /
 * comment_id / topic_id / reply_id / message_id is ever set per row.
 *
 * NOTE: topic_id and reply_id are separate columns on purpose — bndc_topics
 * and bndc_replies are different tables, each with its own AUTO_INCREMENT
 * sequence, so a shared column would let a topic and a reply with the same
 * numeric id collide (deleting one would wipe the other's media too).
 *
 * @package BandhanCommunity\Database\Migrations
 */

declare( strict_types=1 );

use BandhanCommunity\Database\MigrationContract;

defined( 'ABSPATH' ) || exit;

return new class() implements MigrationContract {

	public function up(): void {
		global $wpdb;

		$media = $wpdb->prefix . 'bndc_media';

		$columns = [
			'comment_id' => "ALTER TABLE {$media} ADD COLUMN comment_id BIGINT UNSIGNED NULL DEFAULT NULL AFTER activity_id",
			'topic_id'   => "ALTER TABLE {$media} ADD COLUMN topic_id BIGINT UNSIGNED NULL DEFAULT NULL AFTER comment_id",
			'reply_id'   => "ALTER TABLE {$media} ADD COLUMN reply_id BIGINT UNSIGNED NULL DEFAULT NULL AFTER topic_id",
			'message_id' => "ALTER TABLE {$media} ADD COLUMN message_id BIGINT UNSIGNED NULL DEFAULT NULL AFTER reply_id",
		];

		foreach ( $columns as $column => $sql ) {
			if ( ! $this->column_exists( $media, $column ) ) {
				// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
				$wpdb->query( $sql );
			}
		}

		foreach ( [ 'comment_id', 'topic_id', 'reply_id', 'message_id' ] as $column ) {
			if ( ! $this->index_exists( $media, $column ) ) {
				// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
				$wpdb->query( "ALTER TABLE {$media} ADD KEY {$column} ({$column})" );
			}
		}
	}

	public function down(): void {
		global $wpdb;

		$media = $wpdb->prefix . 'bndc_media';

		foreach ( [ 'comment_id', 'topic_id', 'reply_id', 'message_id' ] as $column ) {
			if ( $this->index_exists( $media, $column ) ) {
				// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
				$wpdb->query( "ALTER TABLE {$media} DROP KEY {$column}" );
			}
			if ( $this->column_exists( $media, $column ) ) {
				// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
				$wpdb->query( "ALTER TABLE {$media} DROP COLUMN {$column}" );
			}
		}
	}

	private function column_exists( string $table, string $column ): bool {
		global $wpdb;

		return (bool) $wpdb->get_var( $wpdb->prepare(
			'SELECT COUNT(1) FROM information_schema.columns
			 WHERE table_schema = DATABASE() AND table_name = %s AND column_name = %s',
			$table,
			$column
		) );
	}

	private function index_exists( string $table, string $index ): bool {
		global $wpdb;

		return (bool) $wpdb->get_var( $wpdb->prepare(
			'SELECT COUNT(1) FROM information_schema.statistics
			 WHERE table_schema = DATABASE() AND table_name = %s AND index_name = %s',
			$table,
			$index
		) );
	}
};
