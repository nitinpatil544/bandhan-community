<?php
/**
 * DatabaseManager — bootstraps migrations and provides table-name helpers.
 *
 * @package BandhanCommunity\Database
 */

declare( strict_types=1 );

namespace BandhanCommunity\Database;

defined( 'ABSPATH' ) || exit;

/**
 * Class DatabaseManager
 */
class DatabaseManager {

	/**
	 * Run any pending migrations on demand (called from Activator).
	 */
	public function migrate(): void {
		( new MigrationRunner() )->run();
	}

	/**
	 * Return the full prefixed table name for a Bandhan Community table.
	 *
	 * @param string $name Table name without WordPress prefix (e.g. 'bndc_activities').
	 */
	public static function table( string $name ): string {
		global $wpdb;
		return $wpdb->prefix . $name;
	}
}
