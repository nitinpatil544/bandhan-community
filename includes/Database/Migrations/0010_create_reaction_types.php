<?php
/**
 * Migration 0010 — Create bndc_reaction_types for custom, admin-managed reactions.
 *
 * The reaction *instances* live in the existing bndc_reactions table (with a
 * reaction_type slug). This table stores the *definitions* an administrator
 * creates and customises in the Pro "Reactions" admin screen.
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
		$table   = $wpdb->prefix . 'bndc_reaction_types';

		$sql = "CREATE TABLE {$table} (
			id         BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
			slug       VARCHAR(50)     NOT NULL,
			label      VARCHAR(100)    NOT NULL,
			emoji      VARCHAR(16)     NOT NULL DEFAULT '',
			color      VARCHAR(20)     NOT NULL DEFAULT '#5B6AF0',
			sort_order INT             NOT NULL DEFAULT 0,
			is_active  TINYINT(1)      NOT NULL DEFAULT 1,
			created_at DATETIME        NOT NULL DEFAULT CURRENT_TIMESTAMP,
			PRIMARY KEY  (id),
			UNIQUE KEY slug (slug),
			KEY is_active (is_active),
			KEY sort_order (sort_order)
		) {$charset};";

		require_once ABSPATH . 'wp-admin/includes/upgrade.php';
		dbDelta( $sql );

		$db_charset = strtolower( (string) ( $wpdb->charset ?? '' ) );
		$this->seed( $wpdb, $table, 'utf8mb4' === $db_charset || ( '' === $db_charset && false !== stripos( $charset, 'utf8mb4' ) ) );
	}

	private function seed( $wpdb, string $table, bool $supports_utf8mb4 = true ): void {
		$exists = (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$table}" );
		if ( $exists > 0 ) {
			return;
		}

		$defaults = [
			[ 'like',  'Like',  '👍', '#5B6AF0' ],
			[ 'love',  'Love',  '❤️', '#F06B6B' ],
			[ 'haha',  'Haha',  '😂', '#F5B82E' ],
			[ 'wow',   'Wow',   '😮', '#34C98A' ],
			[ 'sad',   'Sad',   '😢', '#6B8AFD' ],
			[ 'angry', 'Angry', '😡', '#F0743B' ],
		];

		$order = 0;
		foreach ( $defaults as $r ) {
			$wpdb->insert(
				$table,
				[
					'slug'       => $r[0],
					'label'      => $r[1],
					'emoji'      => $supports_utf8mb4 ? $r[2] : '',
					'color'      => $r[3],
					'sort_order' => $order++,
					'is_active'  => 1,
				],
				[ '%s', '%s', '%s', '%s', '%d', '%d' ]
			);
		}
	}

	public function down(): void {
		global $wpdb;
		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$wpdb->query( "DROP TABLE IF EXISTS {$wpdb->prefix}bndc_reaction_types" );
	}
};
