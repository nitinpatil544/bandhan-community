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
			$this->run_migration( $file );
			--$left;

			if ( $budget > 0 && $left > 0 && ( microtime( true ) - $started ) >= $budget ) {
				return false;
			}
		}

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
	 * @param string $file Absolute path to the migration file.
	 */
	private function run_migration( string $file ): void {
		global $wpdb;

		// phpcs:ignore WordPressVIPMinimum.Files.IncludingFile.UsingVariable
		$migration = require $file;

		if ( ! $migration instanceof MigrationContract ) {
			return;
		}

		$migration->up();

		$table = $wpdb->prefix . 'bndc_migrations';
		$name  = basename( $file, '.php' );

		$wpdb->insert(
			$table,
			[ 'migration' => $name ],
			[ '%s' ]
		);
	}
}
