<?php
/**
 * Unit test: Core\Plugin singleton and DI container.
 *
 * @package BandhanCommunity\Tests\Unit
 */

declare( strict_types=1 );

namespace BandhanCommunity\Tests\Unit;

use BandhanCommunity\Core\Plugin;
use BandhanCommunity\Core\Module;
use BandhanCommunity\Core\Loader;
use PHPUnit\Framework\TestCase;
use Brain\Monkey\Functions;
use Mockery\Adapter\Phpunit\MockeryPHPUnitIntegration;

class PluginTest extends TestCase {

	use MockeryPHPUnitIntegration;

	protected function setUp(): void {
		parent::setUp();
		\Brain\Monkey\setUp();
	}

	protected function tearDown(): void {
		\Brain\Monkey\tearDown();

		// Reset singleton between tests via reflection.
		$ref = new \ReflectionClass( Plugin::class );
		$prop = $ref->getProperty( 'instance' );
		$prop->setAccessible( true );
		$prop->setValue( null, null );

		parent::tearDown();
	}

	// -------------------------------------------------------------------------
	// Singleton
	// -------------------------------------------------------------------------

	public function test_get_instance_returns_same_object(): void {
		$a = Plugin::get_instance();
		$b = Plugin::get_instance();

		$this->assertSame( $a, $b );
	}

	public function test_clone_is_not_allowed(): void {
		$this->expectException( \Error::class );
		$plugin = Plugin::get_instance();
		$cloned = clone $plugin; // @phpstan-ignore-line
	}

	public function test_wakeup_throws_exception(): void {
		$this->expectException( \RuntimeException::class );
		$plugin = Plugin::get_instance();
		$plugin->__wakeup();
	}

	// -------------------------------------------------------------------------
	// DI container
	// -------------------------------------------------------------------------

	public function test_bind_and_make_resolves_service(): void {
		$plugin = Plugin::get_instance();
		$plugin->bind( 'my_service', fn() => new \stdClass() );

		$service = $plugin->make( 'my_service' );

		$this->assertInstanceOf( \stdClass::class, $service );
	}

	public function test_make_returns_same_instance_on_repeated_calls(): void {
		$plugin = Plugin::get_instance();
		$plugin->bind( 'singleton_svc', fn() => new \stdClass() );

		$first  = $plugin->make( 'singleton_svc' );
		$second = $plugin->make( 'singleton_svc' );

		$this->assertSame( $first, $second );
	}

	public function test_make_throws_when_service_not_bound(): void {
		$this->expectException( \RuntimeException::class );
		$this->expectExceptionMessageMatches( '/not bound/i' );

		Plugin::get_instance()->make( 'unregistered_service' );
	}

	public function test_has_returns_true_after_binding(): void {
		$plugin = Plugin::get_instance();
		$plugin->bind( 'exist_svc', fn() => new \stdClass() );

		$this->assertTrue( $plugin->has( 'exist_svc' ) );
	}

	public function test_has_returns_false_for_unbound_service(): void {
		$this->assertFalse( Plugin::get_instance()->has( 'ghost_service' ) );
	}

	// -------------------------------------------------------------------------
	// Module registry
	// -------------------------------------------------------------------------

	public function test_register_and_get_module(): void {
		$plugin = Plugin::get_instance();
		$module = $this->make_module( 'feed' );
		$plugin->register_module( $module );

		$result = $plugin->get_module( 'feed' );

		$this->assertSame( $module, $result );
	}

	public function test_get_module_returns_null_for_unknown_id(): void {
		$this->assertNull( Plugin::get_instance()->get_module( 'nonexistent' ) );
	}

	public function test_get_modules_returns_all_registered(): void {
		$plugin  = Plugin::get_instance();
		$module1 = $this->make_module( 'profile' );
		$module2 = $this->make_module( 'groups' );
		$plugin->register_module( $module1 );
		$plugin->register_module( $module2 );

		$modules = $plugin->get_modules();

		$this->assertArrayHasKey( 'profile', $modules );
		$this->assertArrayHasKey( 'groups',  $modules );
	}

	// -------------------------------------------------------------------------
	// Helpers
	// -------------------------------------------------------------------------

	private function make_module( string $id ): Module {
		return new class( $id ) implements Module {
			public function __construct( private string $id ) {}
			public function get_id(): string { return $this->id; }
			public function register( Loader $loader ): void {}
			public function register_rest_routes(): void {}
		};
	}
}
