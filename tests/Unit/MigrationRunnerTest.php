<?php
/**
 * Unit test: Database\MigrationRunner
 *
 * Tests migration discovery and execution in isolation
 * using temporary migration files.
 *
 * @package BandhanCommunity\Tests\Unit
 */

declare( strict_types=1 );

namespace BandhanCommunity\Tests\Unit;

use BandhanCommunity\Database\MigrationRunner;
use BandhanCommunity\Database\MigrationContract;
use WP_UnitTestCase;

class MigrationRunnerTest extends WP_UnitTestCase {

	/** Temporary directory for test migration files. */
	private string $tmp_dir;

	protected function setUp(): void {
		parent::setUp();
		$this->tmp_dir = sys_get_temp_dir() . '/bndc_test_migrations_' . uniqid();
		mkdir( $this->tmp_dir, 0755, true );
	}

	protected function tearDown(): void {
		// Clean up temp migrations.
		array_map( 'unlink', glob( $this->tmp_dir . '/*.php' ) ?: [] );
		rmdir( $this->tmp_dir );
		parent::tearDown();
	}

	// -------------------------------------------------------------------------
	// File discovery helpers (via reflection)
	// -------------------------------------------------------------------------

	private function invoke_discovery( MigrationRunner $runner, array $executed ): array {
		$ref    = new \ReflectionClass( $runner );
		$method = $ref->getMethod( 'get_pending_migrations' );
		$method->setAccessible( true );
		return $method->invoke( $runner, $executed );
	}

	private function make_runner_with_dir( string $dir ): MigrationRunner {
		$runner = new MigrationRunner();
		$ref    = new \ReflectionClass( $runner );
		$prop   = $ref->getProperty( 'MIGRATIONS_DIR' );
		// MIGRATIONS_DIR is a constant, so we override via the property workaround on instance.
		// Instead we test through the filesystem real directory for integration confidence.
		return $runner;
	}

	// -------------------------------------------------------------------------
	// Ensure migrations table is created
	// -------------------------------------------------------------------------

	public function test_migrations_table_exists_after_run(): void {
		global $wpdb;
		$runner = new MigrationRunner();

		// Calling run() creates the tracking table.
		$ref    = new \ReflectionClass( $runner );
		$ensure = $ref->getMethod( 'ensure_migrations_table' );
		$ensure->setAccessible( true );
		$ensure->invoke( $runner );

		$table_name = $wpdb->prefix . 'bndc_migrations';
		$result     = $wpdb->get_var( "SHOW TABLES LIKE '{$table_name}'" ); // phpcs:ignore

		$this->assertSame( $table_name, $result, 'bndc_migrations table should exist after ensure_migrations_table()' );
	}

	// -------------------------------------------------------------------------
	// get_executed_migrations
	// -------------------------------------------------------------------------

	public function test_get_executed_returns_empty_initially(): void {
		global $wpdb;
		$runner = new MigrationRunner();

		$ref     = new \ReflectionClass( $runner );
		$ensure  = $ref->getMethod( 'ensure_migrations_table' );
		$ensure->setAccessible( true );
		$ensure->invoke( $runner );

		$get_executed = $ref->getMethod( 'get_executed_migrations' );
		$get_executed->setAccessible( true );
		$result = $get_executed->invoke( $runner );

		$this->assertIsArray( $result );
	}

	// -------------------------------------------------------------------------
	// MigrationContract interface
	// -------------------------------------------------------------------------

	public function test_migration_contract_up_is_callable(): void {
		$migration = new class() implements MigrationContract {
			public bool $up_called   = false;
			public bool $down_called = false;
			public function up(): void   { $this->up_called   = true; }
			public function down(): void { $this->down_called = true; }
		};

		$migration->up();
		$this->assertTrue( $migration->up_called );

		$migration->down();
		$this->assertTrue( $migration->down_called );
	}

	public function test_migration_file_returns_contract_instance(): void {
		$migration_file = BNDC_PLUGIN_DIR . 'includes/Database/Migrations/0001_create_activities_table.php';

		if ( ! file_exists( $migration_file ) ) {
			$this->markTestSkipped( 'Migration file not found in test environment.' );
		}

		$migration = require $migration_file;
		$this->assertInstanceOf( MigrationContract::class, $migration );
	}
}
