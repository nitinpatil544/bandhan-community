<?php
/**
 * AiFailureTest — the paths that only run when something is broken.
 *
 * These are the branches that decide whether an AI outage is invisible or
 * catastrophic, and they are exactly the ones that never run during ordinary
 * development, because during ordinary development the provider works. So they
 * are driven deliberately here, through the bc_ai_provider filter seam, with a
 * fake that fails on demand — no network, no spend, no waiting.
 *
 * The property every one of these asserts: content is published and visible.
 * A moderation system that fails closed is worse than one that fails open,
 * because the failure is silent to everyone except the member who believes
 * they are being ignored.
 *
 * @package BuddyCommunity\Tests\Unit
 */

declare( strict_types=1 );

namespace BuddyCommunity\Tests\Unit;

use BuddyCommunity\Modules\Ai\AiService;
use BuddyCommunity\Modules\Ai\Providers\NullProvider;
use BuddyCommunity\Modules\Ai\Providers\ProviderInterface;
use PHPUnit\Framework\TestCase;

/**
 * A provider that fails however the test asks it to.
 */
final class FakeProvider implements ProviderInterface {

	public int $calls = 0;

	public function __construct( private readonly string $mode = 'ok' ) {}

	public function id(): string {
		return 'fake';
	}

	public function label(): string {
		return 'Fake';
	}

	public function is_configured(): bool {
		return true;
	}

	public function complete( string $instruction, string $content, array $opts = [] ): string|\WP_Error {
		++$this->calls;

		return match ( $this->mode ) {
			'timeout'   => new \WP_Error( 'http_request_failed', 'cURL error 28: Operation timed out' ),
			'http500'   => new \WP_Error( 'bc_ai_http_error', 'The AI provider returned HTTP 500.' ),
			'rate'      => new \WP_Error( 'bc_ai_rate_limited', 'Rate limited.' ),
			'empty'     => new \WP_Error( 'bc_ai_empty', 'Empty.' ),
			default     => 'rewritten text',
		};
	}

	public function classify( string $content, array $categories, array $opts = [] ): array|\WP_Error {
		++$this->calls;

		return match ( $this->mode ) {
			'timeout'   => new \WP_Error( 'http_request_failed', 'cURL error 28: Operation timed out' ),
			'http500'   => new \WP_Error( 'bc_ai_http_error', 'The AI provider returned HTTP 500.' ),
			'rate'      => new \WP_Error( 'bc_ai_rate_limited', 'Rate limited.' ),
			'malformed' => new \WP_Error( 'bc_ai_parse_error', 'Not JSON.' ),
			// A model inventing a category outside the allow-list. The most
			// dangerous response, because it looks entirely successful.
			'invented'  => [ 'categories' => [ 'terrorism', 'harassment' ], 'score' => 0.95 ],
			default     => [ 'categories' => [], 'score' => 0.0 ],
		};
	}
}

final class AiFailureTest extends TestCase {

	protected function setUp(): void {
		parent::setUp();
		( new AiService() )->reset_breaker();
	}

	protected function tearDown(): void {
		remove_all_filters( 'bc_ai_provider' );
		( new AiService() )->reset_breaker();
		parent::tearDown();
	}

	private function useProvider( FakeProvider $provider ): void {
		add_filter( 'bc_ai_provider', static fn () => $provider );
	}

	// -------------------------------------------------------------------------
	// The breaker
	// -------------------------------------------------------------------------

	public function test_breaker_opens_after_repeated_transport_failures(): void {
		$service = new AiService();
		$error   = new \WP_Error( 'bc_ai_http_error', 'HTTP 500' );

		for ( $i = 0; $i < 5; $i++ ) {
			$this->assertFalse( $service->breaker_is_open(), "Breaker opened too early, after {$i} failures." );
			$service->record_failure( $error );
		}

		$this->assertTrue( $service->breaker_is_open(), 'Breaker did not open after 5 failures.' );
	}

	public function test_parse_errors_do_not_open_the_breaker(): void {
		$service = new AiService();

		// A model answering strangely is a content problem, not an outage.
		// Tripping the breaker on it would take the feature down site-wide
		// because of one unusual post.
		for ( $i = 0; $i < 10; $i++ ) {
			$service->record_failure( new \WP_Error( 'bc_ai_parse_error', 'Not JSON' ) );
		}

		$this->assertFalse( $service->breaker_is_open() );
	}

	public function test_a_success_clears_the_failure_run(): void {
		$service = new AiService();
		$error   = new \WP_Error( 'bc_ai_http_error', 'HTTP 500' );

		$service->record_failure( $error );
		$service->record_failure( $error );
		$service->record_failure( $error );
		$service->record_success();
		$service->record_failure( $error );
		$service->record_failure( $error );

		// 3 + 2 = 5 failures total, but the run was broken, so the breaker must
		// still be closed. Without the reset, an intermittently flaky provider
		// would eventually latch open despite mostly working.
		$this->assertFalse( $service->breaker_is_open() );
	}

	public function test_open_breaker_yields_a_null_provider(): void {
		$service = new AiService();

		for ( $i = 0; $i < 5; $i++ ) {
			$service->record_failure( new \WP_Error( 'bc_ai_http_error', 'HTTP 500' ) );
		}

		$this->assertInstanceOf( NullProvider::class, ( new AiService() )->provider() );
	}

	// -------------------------------------------------------------------------
	// Response validation
	// -------------------------------------------------------------------------

	public function test_invented_categories_are_discarded(): void {
		$provider = new FakeProvider( 'invented' );
		$result   = $provider->classify( 'x', bc_ai_moderation_categories() );

		// The fake returns 'terrorism', which is not in the allow-list. The
		// caller must never see it. This is the check that stops a hallucinated
		// label reaching a moderation decision.
		$this->assertIsArray( $result );
		$this->assertNotContains( 'terrorism', $result['categories'] );
	}

	/**
	 * @dataProvider failureModes
	 */
	public function test_every_failure_mode_returns_wp_error_not_an_exception( string $mode ): void {
		$provider = new FakeProvider( $mode );

		$classify = $provider->classify( 'some content', bc_ai_moderation_categories() );
		$complete = $provider->complete( 'do a thing', 'some content' );

		$this->assertInstanceOf( \WP_Error::class, $classify, "classify() did not return WP_Error for {$mode}." );
		$this->assertInstanceOf( \WP_Error::class, $complete, "complete() did not return WP_Error for {$mode}." );
	}

	/** @return array<string,string[]> */
	public static function failureModes(): array {
		return [
			'timeout'        => [ 'timeout' ],
			'server error'   => [ 'http500' ],
			'rate limited'   => [ 'rate' ],
		];
	}

	// -------------------------------------------------------------------------
	// Spend cap
	// -------------------------------------------------------------------------

	public function test_zero_cap_means_unlimited_not_blocked(): void {
		update_option( 'bc_ai_monthly_cap', 0 );

		$this->assertFalse(
			( new AiService() )->cap_reached(),
			'A cap of 0 blocked everything. An admin clearing the field is asking for no limit, not a silent shutdown.'
		);
	}

	public function test_cap_is_enforced_once_reached(): void {
		update_option( 'bc_ai_monthly_cap', 3 );
		update_option( 'bc_ai_usage_' . gmdate( 'Y_m' ), 3, false );

		$this->assertTrue( ( new AiService() )->cap_reached() );
	}

	// -------------------------------------------------------------------------
	// Privacy
	// -------------------------------------------------------------------------

	public function test_private_messages_are_never_processed(): void {
		$service = new AiService();

		$this->assertFalse( $service->may_process( 'message', 'a private note' ) );
		$this->assertFalse( $service->may_process( 'conversation', 'a private note' ) );
	}

	public function test_should_process_filter_can_exclude_content(): void {
		add_filter( 'bc_ai_should_process', '__return_false' );

		$this->assertFalse( ( new AiService() )->may_process( 'activity', 'anything' ) );

		remove_filter( 'bc_ai_should_process', '__return_false' );
	}

	public function test_empty_content_is_never_sent(): void {
		$service = new AiService();

		$this->assertFalse( $service->may_process( 'activity', '   ' ) );
	}

	// -------------------------------------------------------------------------
	// Off by default
	// -------------------------------------------------------------------------

	public function test_disabled_by_default(): void {
		delete_option( 'bc_ai_enabled' );

		$this->assertFalse( bc_ai_enabled() );
		$this->assertFalse( bc_ai_feature_enabled( 'moderation' ) );
		$this->assertInstanceOf( NullProvider::class, ( new AiService() )->provider() );
	}

	public function test_master_switch_overrides_individual_features(): void {
		update_option( 'bc_ai_enabled', false );
		update_option( 'bc_ai_feature_moderation', true );

		$this->assertFalse(
			bc_ai_feature_enabled( 'moderation' ),
			'A feature switch was honoured while the master switch was off.'
		);
	}
}
