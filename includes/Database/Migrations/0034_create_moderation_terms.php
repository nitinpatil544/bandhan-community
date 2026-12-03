<?php
/**
 * Migration 0034 — bc_moderation_terms and bc_moderation_log.
 *
 * The restricted-word list moves out of the bc_profanity_list option and into a
 * table. An option was fine while the list was a flat array of strings that
 * only masked display text; it cannot express a severity per term, an
 * allow-list, or who added what and when — and it has no room for the log the
 * requirements ask for.
 *
 * Existing bc_profanity_list terms are migrated in at 'warn', not 'block'.
 * Those words previously only masked text after it was published. Silently
 * promoting them to a hard block would start rejecting members' posts on
 * established communities the day they update, which is not a change an
 * upgrade should make on someone's behalf.
 *
 * The option is left in place rather than deleted, so the migration is
 * reversible and a site that rolls back still has its list.
 *
 * @package BuddyCommunity\Database\Migrations
 */

declare( strict_types=1 );

use BuddyCommunity\Database\MigrationContract;

defined( 'ABSPATH' ) || exit;

return new class() implements MigrationContract {

	/**
	 * @return string[] Unprefixed table names, for the uninstall guard test.
	 */
	public function tables(): array {
		return [ 'bc_moderation_terms', 'bc_moderation_log' ];
	}

	public function up(): void {
		global $wpdb;

		$charset = $wpdb->get_charset_collate();
		$terms   = $wpdb->prefix . 'bc_moderation_terms';
		$log     = $wpdb->prefix . 'bc_moderation_log';

		require_once ABSPATH . 'wp-admin/includes/upgrade.php';

		// term is VARCHAR(190) so it fits in a unique key under utf8mb4, where
		// the index limit is 191 characters. Phrases are supported; anything
		// longer than 190 characters is not a word list entry.
		//
		// is_allow is part of the unique key rather than a separate table: the
		// same string can legitimately appear as both a restricted term and an
		// allow-list entry on different sites, and one table keeps the matcher
		// to a single read.
		$sql = "CREATE TABLE IF NOT EXISTS {$terms} (
			id         BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
			term       VARCHAR(190)    NOT NULL,
			severity   VARCHAR(10)     NOT NULL DEFAULT 'block',
			match_type VARCHAR(10)     NOT NULL DEFAULT 'word',
			is_allow   TINYINT(1)      NOT NULL DEFAULT 0,
			created_by BIGINT UNSIGNED NOT NULL DEFAULT 0,
			created_at DATETIME        NOT NULL,
			PRIMARY KEY (id),
			UNIQUE KEY  term_kind (term, is_allow),
			KEY         kind (is_allow),
			KEY         severity (severity)
		) {$charset};";

		dbDelta( $sql );

		// object_id is 0 for blocked content, which by definition was never
		// stored and has no id. That is the common case, so the column is
		// nullable-by-default rather than the log being reserved for content
		// that survived.
		$sql = "CREATE TABLE IF NOT EXISTS {$log} (
			id          BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
			user_id     BIGINT UNSIGNED NOT NULL DEFAULT 0,
			object_type VARCHAR(30)     NOT NULL DEFAULT '',
			object_id   BIGINT UNSIGNED NOT NULL DEFAULT 0,
			context     VARCHAR(190)    NOT NULL DEFAULT '',
			action      VARCHAR(10)     NOT NULL DEFAULT '',
			term_id     BIGINT UNSIGNED NOT NULL DEFAULT 0,
			severity    VARCHAR(10)     NOT NULL DEFAULT '',
			excerpt     TEXT            NULL,
			created_at  DATETIME        NOT NULL,
			PRIMARY KEY (id),
			KEY         action_time (action, created_at),
			KEY         user_time (user_id, created_at),
			KEY         object (object_type, object_id)
		) {$charset};";

		dbDelta( $sql );

		$this->seed_defaults( $terms );
		$this->migrate_legacy_list( $terms );
	}

	/**
	 * Seed the allow-list only.
	 *
	 * No profanity ships by default. What counts as unacceptable differs
	 * enormously between a support forum and a gaming clan, and a plugin that
	 * arrives with opinions about which words a community may use would be
	 * wrong for most of them. Administrators add their own.
	 *
	 * The allow-list is the opposite case: these are ordinary English words that
	 * happen to contain shorter strings, and every site wants them exempt. They
	 * are the difference between a filter people trust and one that rejects
	 * "class" and "analysis".
	 */
	private function seed_defaults( string $table ): void {
		global $wpdb;

		$allow = [
			'class', 'classic', 'classify', 'assess', 'assessment', 'assassin',
			'assist', 'assistant', 'associate', 'assume', 'assumption', 'asset',
			'bass', 'brass', 'compass', 'embassy', 'glass', 'grass', 'mass',
			'pass', 'password', 'passage', 'harass', 'harassment', 'canvass',
			'analysis', 'analyse', 'analyze', 'analyst', 'analytics',
			'cockpit', 'cocktail', 'peacock', 'shuttlecock', 'cockroach',
			'therapist', 'therapy', 'grape', 'grapes', 'scrape', 'shiitake',
			'mishit', 'title', 'constitution', 'substitute', 'dickens',
			'scunthorpe', 'penistone', 'lightwater', 'clitheroe', 'sussex',
			'essex', 'middlesex', 'hancock', 'babcock', 'wilcox', 'documents',
		];

		$now = gmdate( 'Y-m-d H:i:s' );

		foreach ( $allow as $word ) {
			$wpdb->query(
				$wpdb->prepare(
					"INSERT IGNORE INTO {$table} (term, severity, match_type, is_allow, created_by, created_at)
					 VALUES (%s, '', 'word', 1, 0, %s)",
					$word,
					$now
				)
			);
		}
	}

	/**
	 * Adopt whatever the site already had in bc_profanity_list.
	 */
	private function migrate_legacy_list( string $table ): void {
		global $wpdb;

		$legacy = get_option( 'bc_profanity_list', [] );

		if ( ! is_array( $legacy ) || ! $legacy ) {
			return;
		}

		$now = gmdate( 'Y-m-d H:i:s' );

		foreach ( $legacy as $word ) {
			$word = trim( mb_strtolower( (string) $word, 'UTF-8' ) );

			if ( '' === $word || mb_strlen( $word, 'UTF-8' ) > 190 ) {
				continue;
			}

			$wpdb->query(
				$wpdb->prepare(
					"INSERT IGNORE INTO {$table} (term, severity, match_type, is_allow, created_by, created_at)
					 VALUES (%s, 'warn', 'word', 0, 0, %s)",
					$word,
					$now
				)
			);
		}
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
