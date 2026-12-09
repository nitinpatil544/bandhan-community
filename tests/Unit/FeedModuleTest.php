<?php
/**
 * Unit test: Modules\Feed\FeedModule — permission callbacks and content validation.
 *
 * @package BandhanCommunity\Tests\Unit
 */

declare( strict_types=1 );

namespace BandhanCommunity\Tests\Unit;

use BandhanCommunity\Modules\Feed\FeedModule;
use BandhanCommunity\Core\Plugin;
use PHPUnit\Framework\TestCase;
use Brain\Monkey\Functions;
use Mockery\Adapter\Phpunit\MockeryPHPUnitIntegration;

class FeedModuleTest extends TestCase {

	use MockeryPHPUnitIntegration;

	private FeedModule $module;

	protected function setUp(): void {
		parent::setUp();
		\Brain\Monkey\setUp();

		$plugin       = \Mockery::mock( Plugin::class );
		$this->module = new FeedModule( $plugin );
	}

	protected function tearDown(): void {
		\Brain\Monkey\tearDown();
		parent::tearDown();
	}

	// -------------------------------------------------------------------------
	// rest_require_login
	// -------------------------------------------------------------------------

	public function test_require_login_returns_true_when_logged_in(): void {
		Functions\expect( 'is_user_logged_in' )->once()->andReturn( true );

		$result = $this->module->rest_require_login();

		$this->assertTrue( $result );
	}

	public function test_require_login_returns_wp_error_when_not_logged_in(): void {
		Functions\expect( 'is_user_logged_in' )->once()->andReturn( false );

		$result = $this->module->rest_require_login();

		$this->assertInstanceOf( \WP_Error::class, $result );
		$this->assertSame( 'bndc_not_logged_in', $result->get_error_code() );
	}

	public function test_require_login_error_has_401_status(): void {
		Functions\expect( 'is_user_logged_in' )->once()->andReturn( false );

		$result = $this->module->rest_require_login();

		$this->assertInstanceOf( \WP_Error::class, $result );
		$data = $result->get_error_data();
		$this->assertSame( 401, $data['status'] );
	}

	// -------------------------------------------------------------------------
	// Module identification
	// -------------------------------------------------------------------------

	public function test_get_id_returns_feed(): void {
		$this->assertSame( 'feed', $this->module->get_id() );
	}

	// -------------------------------------------------------------------------
	// Shortcode renders login prompt when not logged in
	// -------------------------------------------------------------------------

	public function test_feed_shortcode_shows_login_link_for_guests(): void {
		Functions\expect( 'is_user_logged_in' )->once()->andReturn( false );
		Functions\expect( 'wp_login_url' )->once()->andReturn( 'https://example.com/wp-login.php' );
		Functions\expect( 'get_permalink' )->once()->andReturn( 'https://example.com/community/' );

		$output = $this->module->render_feed_shortcode( [] );

		$this->assertStringContainsString( 'wp-login.php', $output );
		$this->assertStringContainsString( 'bc-login-prompt', $output );
	}

	// -------------------------------------------------------------------------
	// AJAX not-logged-in handler
	// -------------------------------------------------------------------------

	public function test_ajax_not_logged_in_returns_401(): void {
		Functions\expect( 'wp_send_json_error' )
			->once()
			->with( \Mockery::any(), 401 );

		$this->module->ajax_not_logged_in();
	}
}
