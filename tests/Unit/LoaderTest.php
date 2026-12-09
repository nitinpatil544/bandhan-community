<?php
/**
 * Unit test: Core\Loader
 *
 * @package BandhanCommunity\Tests\Unit
 */

declare( strict_types=1 );

namespace BandhanCommunity\Tests\Unit;

use BandhanCommunity\Core\Loader;
use WP_UnitTestCase;

class LoaderTest extends WP_UnitTestCase {

	private Loader $loader;

	protected function setUp(): void {
		parent::setUp();
		$this->loader = new Loader();
	}

	public function test_add_action_queues_action(): void {
		$stub = new class { public function handle(): void {} };

		$this->loader->add_action( 'init', $stub, 'handle', 15, 2 );

		$actions = $this->loader->get_actions();
		$this->assertCount( 1, $actions );
		$this->assertSame( 'init',   $actions[0]['hook'] );
		$this->assertSame( $stub,    $actions[0]['component'] );
		$this->assertSame( 'handle', $actions[0]['callback'] );
		$this->assertSame( 15,       $actions[0]['priority'] );
		$this->assertSame( 2,        $actions[0]['args'] );
	}

	public function test_add_filter_queues_filter(): void {
		$stub = new class { public function filter( string $v ): string { return $v; } };

		$this->loader->add_filter( 'the_content', $stub, 'filter', 20, 1 );

		$filters = $this->loader->get_filters();
		$this->assertCount( 1, $filters );
		$this->assertSame( 'the_content', $filters[0]['hook'] );
	}

	public function test_run_registers_actions_with_wordpress(): void {
		$stub = new class {
			public bool $called = false;
			public function handle(): void { $this->called = true; }
		};

		$this->loader->add_action( 'bndc_test_action_loader', $stub, 'handle' );
		$this->loader->run();

		do_action( 'bndc_test_action_loader' );

		$this->assertTrue( $stub->called, 'The action callback should have been called.' );
	}

	public function test_run_registers_filters_with_wordpress(): void {
		$stub = new class {
			public function double( int $v ): int { return $v * 2; }
		};

		$this->loader->add_filter( 'bndc_test_filter_loader', $stub, 'double' );
		$this->loader->run();

		$result = apply_filters( 'bndc_test_filter_loader', 5 );

		$this->assertSame( 10, $result, 'Filter should have doubled the value.' );
	}

	public function test_multiple_hooks_queued(): void {
		$stub = new class {
			public function a(): void {}
			public function b(): void {}
		};

		$this->loader->add_action( 'init', $stub, 'a' );
		$this->loader->add_action( 'wp_head', $stub, 'b' );

		$this->assertCount( 2, $this->loader->get_actions() );
	}
}
