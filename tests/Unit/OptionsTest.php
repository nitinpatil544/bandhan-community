<?php
/**
 * Unit test: Core\Options
 *
 * Tests the typed option wrapper without touching the database —
 * we stub WordPress option functions using Brain\Monkey.
 *
 * @package BandhanCommunity\Tests\Unit
 */

declare( strict_types=1 );

namespace BandhanCommunity\Tests\Unit;

use BandhanCommunity\Core\Options;
use Brain\Monkey\Functions;
use Mockery\Adapter\Phpunit\MockeryPHPUnitIntegration;
use PHPUnit\Framework\TestCase;

class OptionsTest extends TestCase {

	use MockeryPHPUnitIntegration;

	private Options $options;

	protected function setUp(): void {
		parent::setUp();
		\Brain\Monkey\setUp();
		$this->options = new Options();
	}

	protected function tearDown(): void {
		\Brain\Monkey\tearDown();
		parent::tearDown();
	}

	// -------------------------------------------------------------------------
	// get / set / delete
	// -------------------------------------------------------------------------

	public function test_get_prepends_bndc_prefix(): void {
		Functions\expect( 'get_option' )
			->once()
			->with( 'bndc_my_key', false )
			->andReturn( 'my_value' );

		$result = $this->options->get( 'my_key' );

		$this->assertSame( 'my_value', $result );
	}

	public function test_get_returns_default_when_option_missing(): void {
		Functions\expect( 'get_option' )
			->once()
			->with( 'bndc_missing', 'default_val' )
			->andReturn( 'default_val' );

		$result = $this->options->get( 'missing', 'default_val' );

		$this->assertSame( 'default_val', $result );
	}

	public function test_set_calls_update_option_with_prefix(): void {
		Functions\expect( 'update_option' )
			->once()
			->with( 'bndc_foo', 'bar' )
			->andReturn( true );

		$result = $this->options->set( 'foo', 'bar' );

		$this->assertTrue( $result );
	}

	public function test_delete_calls_delete_option_with_prefix(): void {
		Functions\expect( 'delete_option' )
			->once()
			->with( 'bndc_remove_me' )
			->andReturn( true );

		$result = $this->options->delete( 'remove_me' );

		$this->assertTrue( $result );
	}

	// -------------------------------------------------------------------------
	// Typed getters
	// -------------------------------------------------------------------------

	public function test_get_int_casts_to_integer(): void {
		Functions\expect( 'get_option' )
			->once()
			->with( 'bndc_count', 0 )
			->andReturn( '42' ); // DB returns strings

		$result = $this->options->get_int( 'count', 0 );

		$this->assertSame( 42, $result );
		$this->assertIsInt( $result );
	}

	public function test_get_bool_casts_to_bool(): void {
		Functions\expect( 'get_option' )
			->once()
			->with( 'bndc_flag', false )
			->andReturn( '1' );

		$result = $this->options->get_bool( 'flag' );

		$this->assertTrue( $result );
		$this->assertIsBool( $result );
	}

	public function test_get_string_casts_to_string(): void {
		Functions\expect( 'get_option' )
			->once()
			->with( 'bndc_label', '' )
			->andReturn( 99 );

		$result = $this->options->get_string( 'label' );

		$this->assertSame( '99', $result );
		$this->assertIsString( $result );
	}

	public function test_get_array_returns_default_when_value_is_not_array(): void {
		Functions\expect( 'get_option' )
			->once()
			->with( 'bndc_items', [] )
			->andReturn( 'not_an_array' );

		$result = $this->options->get_array( 'items' );

		$this->assertSame( [], $result );
	}

	public function test_get_array_returns_array_value(): void {
		Functions\expect( 'get_option' )
			->once()
			->with( 'bndc_items', [] )
			->andReturn( [ 'a', 'b', 'c' ] );

		$result = $this->options->get_array( 'items' );

		$this->assertSame( [ 'a', 'b', 'c' ], $result );
	}

	// -------------------------------------------------------------------------
	// Named convenience methods
	// -------------------------------------------------------------------------

	public function test_feed_posts_per_page_defaults_to_20(): void {
		Functions\expect( 'get_option' )
			->once()
			->with( 'bndc_feed_posts_per_page', 20 )
			->andReturn( 20 );

		$this->assertSame( 20, $this->options->feed_posts_per_page() );
	}

	public function test_group_limit_per_member_defaults_to_3(): void {
		Functions\expect( 'get_option' )
			->once()
			->with( 'bndc_group_limit_per_member', 3 )
			->andReturn( 3 );

		$this->assertSame( 3, $this->options->group_limit_per_member() );
	}

	public function test_email_notifications_enabled_defaults_to_true(): void {
		Functions\expect( 'get_option' )
			->once()
			->with( 'bndc_email_notifications', true )
			->andReturn( true );

		$this->assertTrue( $this->options->email_notifications_enabled() );
	}

	public function test_profanity_filter_enabled_defaults_to_true(): void {
		Functions\expect( 'get_option' )
			->once()
			->with( 'bndc_profanity_filter_enabled', true )
			->andReturn( true );

		$this->assertTrue( $this->options->profanity_filter_enabled() );
	}
}
