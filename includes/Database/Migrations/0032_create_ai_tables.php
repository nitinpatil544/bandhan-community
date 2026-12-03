<?php
/**
 * Migration 0032 — bc_ai_verdicts and bc_ai_queue, the storage behind AI support.
 *
 * Two tables rather than one because they have opposite lifecycles. A verdict is
 * a durable record of what the model concluded about a piece of content and is
 * read whenever a moderator looks at the queue; a job is scratch, exists only
 * until it is drained, and is pruned. Mixing them would mean either keeping dead
 * jobs forever or pruning live verdicts.
 *
 * bc_ai_verdicts.content_hash is UNIQUE with object_type, and that uniqueness is
 * the entire caching strategy: identical text is never sent to a paid API twice.
 * That matters most for spam, which is by definition the same text posted over
 * and over — exactly the case where an uncached design would spend the most.
 * The hash covers normalised content, so trivial whitespace edits still hit.
 *
 * Timestamps are written by PHP with gmdate() (UTC), never by MySQL
 * CURRENT_TIMESTAMP. bc_stories mixes the two — created_at defaults to the
 * server's local time while expires_at is written with gmdate() — and the
 * measured result on this install was an impossible "23.94 hours remaining of an
 * 18.50-hour lifetime", wrong by exactly the site's UTC offset. New schema does
 * not inherit that.
 *
 * Lives in the free plugin's migration directory like every other Pro table
 * (see 0030 and 0031): there is one migration runner and one BC_DB_VERSION
 * shared by both plugins. The schema is created for every install; only the UI,
 * REST routes and processing are licence-gated. A lapsed licence therefore stops
 * AI running without destroying the moderation history it produced.
 *
 * @package BuddyCommunity\Database\Migrations
 */

declare( strict_types=1 );

use BuddyCommunity\Database\MigrationContract;

defined( 'ABSPATH' ) || exit;

return new class() implements MigrationContract {

	/**
	 * Table names this migration owns.
	 *
	 * Declared as a method so bc_uninstall_table_list()'s guard test can find
	 * them — the test parses migrations for the tables they create, and 0030
	 * established this shape for migrations that create more than one.
	 *
	 * @return string[] Unprefixed table names.
	 */
	public function tables(): array {
		return [ 'bc_ai_verdicts', 'bc_ai_queue' ];
	}

	public function up(): void {
		global $wpdb;

		$charset = $wpdb->get_charset_collate();
		$verdicts = $wpdb->prefix . 'bc_ai_verdicts';
		$queue    = $wpdb->prefix . 'bc_ai_queue';

		require_once ABSPATH . 'wp-admin/includes/upgrade.php';

		// content_hash is CHAR(64) because sha256 hex is always exactly 64
		// bytes; VARCHAR would add a length byte per row and buy nothing.
		//
		// The UNIQUE key is (object_type, content_hash) rather than content_hash
		// alone: the same sentence posted as an activity and reported as a
		// comment are different subjects and may warrant different handling,
		// even though the text matches.
		$sql = "CREATE TABLE IF NOT EXISTS {$verdicts} (
			id           BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
			object_type  VARCHAR(20)     NOT NULL,
			object_id    BIGINT UNSIGNED NOT NULL DEFAULT 0,
			content_hash CHAR(64)        NOT NULL,
			verdict      VARCHAR(20)     NOT NULL DEFAULT 'clean',
			categories   TEXT            NULL,
			score        FLOAT           NOT NULL DEFAULT 0,
			provider     VARCHAR(40)     NOT NULL DEFAULT '',
			created_at   DATETIME        NOT NULL,
			PRIMARY KEY  (id),
			UNIQUE KEY   type_hash (object_type, content_hash),
			KEY          object (object_type, object_id),
			KEY          verdict_score (verdict, score)
		) {$charset};";

		dbDelta( $sql );

		// attempts is TINYINT: the drain gives up long before 127, and a wider
		// column would only make an infinite-retry bug less visible.
		$sql = "CREATE TABLE IF NOT EXISTS {$queue} (
			id           BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
			job_type     VARCHAR(30)     NOT NULL,
			object_type  VARCHAR(20)     NOT NULL DEFAULT '',
			object_id    BIGINT UNSIGNED NOT NULL DEFAULT 0,
			payload      LONGTEXT        NULL,
			attempts     TINYINT UNSIGNED NOT NULL DEFAULT 0,
			status       VARCHAR(20)     NOT NULL DEFAULT 'pending',
			last_error   VARCHAR(255)    NULL,
			created_at   DATETIME        NOT NULL,
			processed_at DATETIME        NULL,
			PRIMARY KEY  (id),
			KEY          drain (status, created_at),
			KEY          object (object_type, object_id)
		) {$charset};";

		dbDelta( $sql );
	}

	public function down(): void {
		global $wpdb;

		foreach ( $this->tables() as $name ) {
			$table = $wpdb->prefix . $name;
			// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
			$wpdb->query( "DROP TABLE IF EXISTS {$table}" );
		}
	}
};
