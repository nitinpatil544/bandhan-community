<?php
/**
 * Unit test: bndc_uninstall_table_list() covers every table the migrations create.
 *
 * This exists because the list drifted in practice. It was written by hand and
 * silently fell behind the migrations, so an uninstall with "remove data on
 * uninstall" enabled left 21 tables on the database — including every
 * Workspaces table, which holds user-authored documents and comments.
 *
 * The reason it went unnoticed is worth preserving: most migrations create
 * tables with inline `CREATE TABLE IF NOT EXISTS {$wpdb->prefix}bndc_foo`
 * statements, but 0030 lists its ten tables in a private tables() method and
 * builds the SQL in a loop. Any check that only greps for CREATE TABLE misses
 * it exactly as the original list did, so this test parses both shapes.
 *
 * @package BandhanCommunity\Tests\Unit
 */

declare( strict_types=1 );

namespace BandhanCommunity\Tests\Unit;

use WP_UnitTestCase;

class UninstallTableListTest extends WP_UnitTestCase {

	/**
	 * Every table created by a migration must be dropped on uninstall.
	 */
	public function test_uninstall_list_covers_all_migration_tables(): void {
		$created = $this->tables_created_by_migrations();
		$listed  = bndc_uninstall_table_list();

		$this->assertNotEmpty( $created, 'No migration tables were discovered — the parser is probably broken, not the schema.' );

		$missing = array_values( array_diff( $created, $listed ) );

		$this->assertSame(
			[],
			$missing,
			"These tables are created by a migration but never dropped on uninstall:\n  - "
				. implode( "\n  - ", $missing )
				. "\n\nAdd them to bndc_uninstall_table_list() in includes/helpers.php."
		);
	}

	/**
	 * Collect table names from every migration file.
	 *
	 * @return string[] Unprefixed table names.
	 */
	private function tables_created_by_migrations(): array {
		$dir = dirname( __DIR__, 2 ) . '/includes/Database/Migrations';

		$found = [];

		foreach ( (array) glob( $dir . '/*.php' ) as $file ) {
			$src = (string) file_get_contents( $file );

			// Shape 1: inline CREATE TABLE IF NOT EXISTS {$wpdb->prefix}bndc_foo
			if ( preg_match_all( '/CREATE TABLE IF NOT EXISTS \{?\$wpdb->prefix\}?(bndc_[a-z_]+)/', $src, $m ) ) {
				$found = array_merge( $found, $m[1] );
			}

			// Shape 2: $table = $wpdb->prefix . 'bndc_foo';
			if ( preg_match_all( "/\\\$wpdb->prefix\s*\.\s*'(bndc_[a-z_]+)'/", $src, $m ) ) {
				$found = array_merge( $found, $m[1] );
			}

			// Shape 3: a tables() method returning a list (migration 0030).
			if ( preg_match( '/function tables\(\)\s*:\s*array\s*\{\s*return \[(.*?)\];/s', $src, $block )
				&& preg_match_all( "/'(bndc_[a-z_]+)'/", $block[1], $m ) ) {
				$found = array_merge( $found, $m[1] );
			}
		}

		$found = array_unique( $found );
		sort( $found );

		return $found;
	}
}
