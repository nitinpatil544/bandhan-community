<?php
/**
 * Unit test: helpers.php — global helper functions.
 *
 * @package BandhanCommunity\Tests\Unit
 */

declare( strict_types=1 );

namespace BandhanCommunity\Tests\Unit;

use PHPUnit\Framework\TestCase;
use Brain\Monkey\Functions;
use Mockery\Adapter\Phpunit\MockeryPHPUnitIntegration;

class HelpersTest extends TestCase {

	use MockeryPHPUnitIntegration;

	protected function setUp(): void {
		parent::setUp();
		\Brain\Monkey\setUp();

		// Load helpers if not already loaded.
		if ( ! function_exists( 'bndc_is_pro' ) ) {
			require_once BNDC_PLUGIN_DIR . 'includes/helpers.php';
		}
	}

	protected function tearDown(): void {
		\Brain\Monkey\tearDown();
		parent::tearDown();
	}

	// -------------------------------------------------------------------------
	// bndc_is_pro()
	// -------------------------------------------------------------------------

	public function test_bndc_is_pro_returns_false_by_default(): void {
		Functions\expect( 'apply_filters' )
			->once()
			->with( 'bndc_is_pro_active', false )
			->andReturn( false );

		$result = bndc_is_pro();
		$this->assertFalse( $result );
	}

	public function test_bndc_is_pro_returns_true_when_filter_says_so(): void {
		Functions\expect( 'apply_filters' )
			->once()
			->with( 'bndc_is_pro_active', false )
			->andReturn( true );

		$result = bndc_is_pro();
		$this->assertTrue( $result );
	}

	// -------------------------------------------------------------------------
	// bndc_current_user_id()
	// -------------------------------------------------------------------------

	public function test_bndc_current_user_id_returns_integer(): void {
		Functions\expect( 'get_current_user_id' )->once()->andReturn( '42' );

		$result = bndc_current_user_id();

		$this->assertSame( 42, $result );
		$this->assertIsInt( $result );
	}

	public function test_bndc_current_user_id_returns_zero_for_guest(): void {
		Functions\expect( 'get_current_user_id' )->once()->andReturn( 0 );

		$result = bndc_current_user_id();

		$this->assertSame( 0, $result );
	}

	// -------------------------------------------------------------------------
	// bndc_time_ago()
	// -------------------------------------------------------------------------

	public function test_bndc_time_ago_returns_just_now_for_recent_time(): void {
		$datetime = gmdate( 'Y-m-d H:i:s', time() - 30 );
		$result   = bndc_time_ago( $datetime );

		$this->assertStringContainsString( 'Just now', $result );
	}

	public function test_bndc_time_ago_returns_human_readable_for_old_time(): void {
		Functions\expect( 'human_time_diff' )
			->once()
			->andReturn( '2 hours' );

		$datetime = gmdate( 'Y-m-d H:i:s', time() - 7200 );
		$result   = bndc_time_ago( $datetime );

		$this->assertStringContainsString( '2 hours', $result );
		$this->assertStringContainsString( 'ago', $result );
	}

	public function test_bndc_time_ago_returns_empty_string_for_invalid_date(): void {
		$result = bndc_time_ago( 'not-a-date' );
		$this->assertSame( '', $result );
	}

	// -------------------------------------------------------------------------
	// bndc_get_template() — existence check
	// -------------------------------------------------------------------------

	public function test_bndc_get_template_returns_nothing_for_missing_file(): void {
		Functions\expect( 'locate_template' )->once()->andReturn( '' );
		Functions\expect( 'apply_filters' )
			->once()
			->with( 'bndc_template_path', \Mockery::any(), \Mockery::any(), \Mockery::any() )
			->andReturnFirstArg();

		ob_start();
		bndc_get_template( 'nonexistent/missing.php' );
		$output = ob_get_clean();

		$this->assertSame( '', $output );
	}

	// -------------------------------------------------------------------------
	// bndc_nonce_field() / bndc_verify_nonce()
	// -------------------------------------------------------------------------

	public function test_bndc_nonce_field_calls_wp_nonce_field(): void {
		Functions\expect( 'wp_nonce_field' )
			->once()
			->with( 'my_action', 'bndc_nonce', false );

		bndc_nonce_field( 'my_action' );
		// Assertion is that wp_nonce_field was called — expectation above handles this.
		$this->assertTrue( true );
	}
}
