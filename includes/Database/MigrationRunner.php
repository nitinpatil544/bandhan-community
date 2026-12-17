<?php
/**
 * MigrationRunner — discovers and runs versioned database migrations.
 *
 * Migrations live in includes/Database/Migrations/ and are named:
 *   0001_create_activities_table.php
 *   0002_create_friendships_table.php
 *   ...
 *
 * Each file must return an anonymous class implementing Migration.
 *
 * @package BandhanCommunity\Database
 */

declare( strict_types=1 );

namespace BandhanCommunity\Database;

/**
 * Class MigrationRunner
 */
class MigrationRunner {

	/**
	 * Option that holds the details of the last migration that did not finish.
	 */
	public const ERROR_OPTION = 'bndc_migration_error';

	private const MIGRATIONS_DIR = BNDC_PLUGIN_DIR . 'includes/Database/Migrations/';

	/**
	 * Run pending migrations.
	 *
	 * @param float $budget Optional time budget in seconds. When set, the runner
	 *                      stops between migrations once the budget is used and
	 *                      returns false so the caller can continue on a later
	 *                      request. 0 means no limit.
	 * @return bool True when no migration is left to run.
	 */
	public function run( float $budget = 0.0 ): bool {
		$started = microtime( true );

		// Ensure the contract class is loaded — migration files use it in a
		// `use` statement, and this method may run before the autoloader is
		// available (i.e. during plugin activation).
		if ( ! interface_exists( MigrationContract::class ) ) {
			require_once __DIR__ . '/MigrationContract.php';
		}

		$this->ensure_migrations_table();

		$executed = $this->get_executed_migrations();
		$pending  = $this->get_pending_migrations( $executed );

		$left = count( $pending );
		foreach ( $pending as $file ) {
			if ( ! $this->run_migration( $file ) ) {
				// Never record a migration that did not finish, and never run
				// later ones on top of it. The error is kept so the admin can
				// see it and the next attempt starts from this migration.
				return false;
			}
			--$left;

			if ( $budget > 0 && $left > 0 && ( microtime( true ) - $started ) >= $budget ) {
				return false;
			}
		}

		delete_option( self::ERROR_OPTION );

		return true;
	}

	/**
	 * Create the bndc_migrations tracking table if it does not exist.
	 */
	private function ensure_migrations_table(): void {
		global $wpdb;

		$table   = $wpdb->prefix . 'bndc_migrations';
		$charset = $wpdb->get_charset_collate();

		$sql = "CREATE TABLE {$table} (
			id          BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
			migration   VARCHAR(255)    NOT NULL,
			executed_at DATETIME        NOT NULL DEFAULT CURRENT_TIMESTAMP,
			PRIMARY KEY  (id),
			UNIQUE KEY migration (migration(191))
		) {$charset};";

		require_once ABSPATH . 'wp-admin/includes/upgrade.php';
		dbDelta( $sql );
	}

	/**
	 * Return names of already-executed migrations.
	 *
	 * @return string[]
	 */
	private function get_executed_migrations(): array {
		global $wpdb;

		$table = $wpdb->prefix . 'bndc_migrations';

		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$rows = $wpdb->get_col( "SELECT migration FROM {$table}" );

		return is_array( $rows ) ? $rows : [];
	}

	/**
	 * Discover migration files not yet executed, sorted by name.
	 *
	 * @param string[] $executed Already-executed migration names.
	 * @return string[] Absolute file paths, in order.
	 */
	private function get_pending_migrations( array $executed ): array {
		if ( ! is_dir( self::MIGRATIONS_DIR ) ) {
			return [];
		}

		$files = glob( self::MIGRATIONS_DIR . '*.php' );

		if ( ! $files ) {
			return [];
		}

		sort( $files );

		return array_filter(
			$files,
			static function ( string $file ) use ( $executed ): bool {
				return ! in_array( basename( $file, '.php' ), $executed, true );
			}
		);
	}

	/**
	 * Load and run a single migration file.
	 *
	 * A migration is recorded as done only when every table its CREATE TABLE
	 * statements name exists afterwards. dbDelta() does not report SQL errors,
	 * so without this check a rejected statement (for example a column
	 * definition the installed MySQL version does not accept) would leave the
	 * table missing while the migration was still marked as complete.
	 *
	 * @param string $file Absolute path to the migration file.
	 * @return bool True when the migration ran and was recorded.
	 */
	private function run_migration( string $file ): bool {
		global $wpdb;

		$name = basename( $file, '.php' );

		// phpcs:ignore WordPressVIPMinimum.Files.IncludingFile.UsingVariable
		$migration = require $file;

		if ( ! $migration instanceof MigrationContract ) {
			return true;
		}

		$migration->up();

		$missing = $this->missing_tables( $file );
		if ( $missing ) {
			update_option(
				self::ERROR_OPTION,
				[
					'migration' => $name,
					'tables'    => $missing,
					'error'     => (string) $wpdb->last_error,
					'time'      => time(),
				],
				false
			);
			return false;
		}

		$wpdb->insert(
			$wpdb->prefix . 'bndc_migrations',
			[ 'migration' => $name ],
			[ '%s' ]
		);

		return true;
	}

	/**
	 * Tables created by a migration file that do not exist in the database.
	 *
	 * Table names are read from the file's CREATE TABLE statements; a name that
	 * cannot be worked out is skipped rather than reported as missing.
	 *
	 * @param string $file Absolute path to the migration file.
	 * @return string[] Missing table names.
	 */
	private function missing_tables( string $file ): array {
		global $wpdb;

		$source = (string) file_get_contents( $file ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents

		if ( ! preg_match_all( '/CREATE\s+TABLE\s+(?:IF\s+NOT\s+EXISTS\s+)?(\{\$wpdb->prefix\}[a-z0-9_]+|\{?\$([A-Za-z_][A-Za-z0-9_]*)\}?)/i', $source, $found, PREG_SET_ORDER ) ) {
			return [];
		}

		$missing = [];
		foreach ( $found as $match ) {
			if ( isset( $match[2] ) && '' !== $match[2] ) {
				if ( ! preg_match( '/\$' . preg_quote( $match[2], '/' ) . '\s*=\s*\$wpdb->prefix\s*\.\s*\'([a-z0-9_]+)\'/i', $source, $var ) ) {
					continue;
				}
				$table = $wpdb->prefix . $var[1];
			} else {
				$table = $wpdb->prefix . substr( $match[1], strlen( '{$wpdb->prefix}' ) );
			}

			$exists = $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( $table ) ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
			if ( $exists !== $table ) {
				$missing[] = $table;
			}
		}

		return array_values( array_unique( $missing ) );
	}
}
