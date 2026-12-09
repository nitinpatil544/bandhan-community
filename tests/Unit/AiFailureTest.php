<?php
/**
 * AiFailureTest — the branches that only run when something is broken.
 *
 * These decide whether an AI outage is invisible or catastrophic, and they are
 * exactly the ones that never execute during ordinary development, because
 * during ordinary development the provider works.
 *
 * Two structural notes, both learned the hard way:
 *
 * The classes under test live in bandhan-community-pro, and this suite's composer
 * autoloader maps BandhanCommunity\ to the *free* plugin's includes/ only — so
 * they are not autoloadable here. The first version of this file imported them
 * anyway and would have fatalled with class-not-found the moment anyone ran it.
 * It now locates the Pro plugin beside the free one and skips the whole suite
 * cleanly when it is absent, rather than failing in a way that looks like a
 * broken test rather than a missing plugin.
 *
 * WordPress functions are stubbed with Brain\Monkey, matching
 * WorkspacePermissionsTest, so no database and no WP bootstrap are needed.
 * Options and transients are backed by plain arrays, which also makes the
 * breaker's state transitions directly observable.
 *
 * @package BandhanCommunity\Tests\Unit
 */

declare( strict_types=1 );

namespace BandhanCommunity\Tests\Unit;

use Brain\Monkey;
use Mockery\Adapter\Phpunit\MockeryPHPUnitIntegration;
use PHPUnit\Framework\TestCase;

class AiFailureTest extends TestCase {

	use MockeryPHPUnitIntegration;

	/** @var array<string,mixed> */
	private array $options = [];

	/** @var array<string,mixed> */
	private array $transients = [];

	public static function setUpBeforeClass(): void {
		parent::setUpBeforeClass();

		// The Pro plugin sits next to the free one in wp-content/plugins.
		$pro = dirname( __DIR__, 3 ) . '/bandhan-community-pro/includes/Modules/Ai';

		if ( ! is_dir( $pro ) ) {
			self::markTestSkipped( 'Bandhan Community Pro is not installed beside the free plugin; AI classes unavailable.' );
		}

		foreach ( [
			'/Providers/ProviderInterface.php',
			'/Providers/AbstractProvider.php',
			'/Providers/NullProvider.php',
			'/AiService.php',
			'/VerdictRepository.php',
		] as $file ) {
			if ( is_readable( $pro . $file ) ) {
				require_once $pro . $file;
			}
		}
	}

	protected function setUp(): void {
		parent::setUp();
		Monkey\setUp();

		$this->options    = [];
		$this->transients = [];

		Monkey\Functions\when( '__' )->returnArg( 1 );
		Monkey\Functions\when( 'sanitize_key' )->alias(
			static fn( $v ) => strtolower( preg_replace( '/[^a-z0-9_\-]/i', '', (string) $v ) )
		);
		Monkey\Functions\when( 'apply_filters' )->alias(
			static fn( $hook, $value = null ) => $value
		);
		Monkey\Functions\when( 'do_action' )->justReturn( null );

		Monkey\Functions\when( 'get_option' )->alias(
			fn( $name, $default = false ) => $this->options[ $name ] ?? $default
		);
		Monkey\Functions\when( 'update_option' )->alias(
			function ( $name, $value ) {
				$this->options[ $name ] = $value;
				return true;
			}
		);
		Monkey\Functions\when( 'add_option' )->alias(
			function ( $name, $value ) {
				$this->options[ $name ] = $value;
				return true;
			}
		);
		Monkey\Functions\when( 'get_transient' )->alias(
			fn( $key ) => $this->transients[ $key ] ?? false
		);
		Monkey\Functions\when( 'set_transient' )->alias(
			function ( $key, $value ) {
				$this->transients[ $key ] = $value;
				return true;
			}
		);
		Monkey\Functions\when( 'delete_transient' )->alias(
			function ( $key ) {
				unset( $this->transients[ $key ] );
				return true;
			}
		);

		// The helpers the service reads live in the free plugin and are loaded
		// by composer's files autoload, but stub the two that gate everything
		// so a test controls them directly.
		Monkey\Functions\when( 'bndc_ai_enabled' )->alias(
			fn () => (bool) ( $this->options['bndc_ai_enabled'] ?? false )
		);
		Monkey\Functions\when( 'bndc_ai_api_key' )->alias(
			fn () => (string) ( $this->options['bndc_ai_api_key'] ?? '' )
		);
	}

	protected function tearDown(): void {
		Monkey\tearDown();
		parent::tearDown();
	}

	private function service(): object {
		return new \BandhanCommunity\Modules\Ai\AiService();
	}

	// -------------------------------------------------------------------------
	// Circuit breaker
	// -------------------------------------------------------------------------

	public function test_breaker_opens_only_after_five_transport_failures(): void {
		$service = $this->service();
		$error   = new \WP_Error( 'bndc_ai_http_error', 'HTTP 500' );

		for ( $i = 0; $i < 4; $i++ ) {
			$service->record_failure( $error );
			$this->assertFalse( $service->breaker_is_open(), "Breaker opened early, after " . ( $i + 1 ) . ' failures.' );
		}

		$service->record_failure( $error );
		$this->assertTrue( $service->breaker_is_open(), 'Breaker did not open on the fifth failure.' );
	}

	public function test_parse_errors_never_open_the_breaker(): void {
		$service = $this->service();

		// A model answering strangely is a content problem, not an outage.
		// Tripping the breaker on it would disable the feature site-wide
		// because of one unusual post.
		for ( $i = 0; $i < 10; $i++ ) {
			$service->record_failure( new \WP_Error( 'bndc_ai_parse_error', 'Not JSON' ) );
		}

		$this->assertFalse( $service->breaker_is_open() );
	}

	public function test_success_resets_the_failure_run(): void {
		$service = $this->service();
		$error   = new \WP_Error( 'bndc_ai_http_error', 'HTTP 500' );

		$service->record_failure( $error );
		$service->record_failure( $error );
		$service->record_failure( $error );
		$service->record_success();
		$service->record_failure( $error );
		$service->record_failure( $error );

		// Five failures in total, but the run was broken. Without the reset an
		// intermittently flaky provider would latch open despite mostly working.
		$this->assertFalse( $service->breaker_is_open() );
	}

	// -------------------------------------------------------------------------
	// Spend cap
	// -------------------------------------------------------------------------

	public function test_zero_cap_means_unlimited_not_blocked(): void {
		$this->options['bndc_ai_monthly_cap'] = 0;

		$this->assertFalse(
			$this->service()->cap_reached(),
			'A cap of 0 blocked everything. An admin clearing the field is asking for no limit, not a silent shutdown.'
		);
	}

	public function test_cap_is_enforced_once_reached(): void {
		$this->options['bndc_ai_monthly_cap']              = 3;
		$this->options[ 'bndc_ai_usage_' . gmdate( 'Y_m' ) ] = 3;

		$this->assertTrue( $this->service()->cap_reached() );
	}

	public function test_usage_counts_attempts_including_failures(): void {
		$this->options['bndc_ai_monthly_cap'] = 10;
		$service                            = $this->service();

		$service->record_usage();
		$service->record_usage();

		// Counting only successes would let a failing provider be retried
		// without limit, while each attempt still costs rate limit and money.
		$this->assertSame( 2, $service->usage_this_month() );
	}

	// -------------------------------------------------------------------------
	// Privacy
	// -------------------------------------------------------------------------

	public function test_private_messages_are_never_processed(): void {
		$service = $this->service();

		$this->assertFalse( $service->may_process( 'message', 'a private note' ) );
		$this->assertFalse( $service->may_process( 'conversation', 'a private note' ) );
	}

	public function test_ordinary_activity_is_processed(): void {
		$this->assertTrue( $this->service()->may_process( 'activity', 'a public post' ) );
	}

	public function test_empty_content_is_never_sent(): void {
		$this->assertFalse( $this->service()->may_process( 'activity', '   ' ) );
	}

	// -------------------------------------------------------------------------
	// Off by default
	// -------------------------------------------------------------------------

	public function test_provider_is_null_when_disabled(): void {
		$this->options['bndc_ai_enabled'] = false;
		$this->options['bndc_ai_api_key'] = 'sk-something';

		$this->assertInstanceOf(
			\BandhanCommunity\Modules\Ai\Providers\NullProvider::class,
			$this->service()->provider(),
			'A key was set but the master switch was off, and a live provider was returned anyway.'
		);
	}

	public function test_provider_is_null_without_a_key(): void {
		$this->options['bndc_ai_enabled'] = true;
		$this->options['bndc_ai_api_key'] = '';

		$this->assertInstanceOf(
			\BandhanCommunity\Modules\Ai\Providers\NullProvider::class,
			$this->service()->provider()
		);
	}

	public function test_null_provider_returns_wp_error_not_an_exception(): void {
		$null = new \BandhanCommunity\Modules\Ai\Providers\NullProvider( 'testing' );

		$this->assertFalse( $null->is_configured() );
		$this->assertInstanceOf( \WP_Error::class, $null->complete( 'do', 'x' ) );
		$this->assertInstanceOf( \WP_Error::class, $null->classify( 'x', [ 'spam' ] ) );
	}

	// -------------------------------------------------------------------------
	// Cache key normalisation
	// -------------------------------------------------------------------------

	public function test_hash_ignores_case_and_whitespace(): void {
		$repo = \BandhanCommunity\Modules\Ai\VerdictRepository::class;

		$this->assertSame(
			$repo::hash( 'Buy   cheap    WATCHES now' ),
			$repo::hash( 'buy cheap watches now' ),
			'Trivial mutations produced different hashes, so repeated spam would be paid for every time.'
		);
	}

	public function test_hash_distinguishes_different_content(): void {
		$repo = \BandhanCommunity\Modules\Ai\VerdictRepository::class;

		$this->assertNotSame( $repo::hash( 'hello there' ), $repo::hash( 'goodbye there' ) );
	}
}
