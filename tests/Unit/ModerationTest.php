<?php
/**
 * Unit test: Modules\Moderation\ModerationModule — profanity filter.
 *
 * Tests the content filter in isolation using Brain\Monkey stubs.
 *
 * @package BandhanCommunity\Tests\Unit
 */

declare( strict_types=1 );

namespace BandhanCommunity\Tests\Unit;

use BandhanCommunity\Modules\Moderation\ModerationModule;
use BandhanCommunity\Core\Plugin;
use PHPUnit\Framework\TestCase;
use Brain\Monkey\Functions;
use Mockery\Adapter\Phpunit\MockeryPHPUnitIntegration;

class ModerationTest extends TestCase {

	use MockeryPHPUnitIntegration;

	private ModerationModule $module;

	protected function setUp(): void {
		parent::setUp();
		\Brain\Monkey\setUp();

		$plugin       = \Mockery::mock( Plugin::class );
		$this->module = new ModerationModule( $plugin );
	}

	protected function tearDown(): void {
		\Brain\Monkey\tearDown();
		parent::tearDown();
	}

	// -------------------------------------------------------------------------
	// filter_profanity()
	// -------------------------------------------------------------------------

	public function test_filter_returns_content_unchanged_when_filter_disabled(): void {
		Functions\expect( 'get_option' )
			->with( 'bndc_profanity_filter_enabled', true )
			->andReturn( false );

		$result = $this->module->filter_profanity( 'This has a badword', 1, 1 );

		$this->assertSame( 'This has a badword', $result );
	}

	public function test_filter_returns_content_unchanged_when_list_is_empty(): void {
		Functions\expect( 'get_option' )
			->with( 'bndc_profanity_filter_enabled', true )
			->andReturn( true );
		Functions\expect( 'get_option' )
			->with( 'bndc_profanity_list', [] )
			->andReturn( [] );

		$result = $this->module->filter_profanity( 'Clean content here', 1, 1 );

		$this->assertSame( 'Clean content here', $result );
	}

	public function test_filter_replaces_matching_word_with_asterisks(): void {
		Functions\expect( 'get_option' )
			->with( 'bndc_profanity_filter_enabled', true )
			->andReturn( true );
		Functions\expect( 'get_option' )
			->with( 'bndc_profanity_list', [] )
			->andReturn( [ 'spam' ] );

		$result = $this->module->filter_profanity( 'This is spam content', 1, 1 );

		$this->assertSame( 'This is **** content', $result );
	}

	public function test_filter_is_case_insensitive(): void {
		Functions\expect( 'get_option' )
			->with( 'bndc_profanity_filter_enabled', true )
			->andReturn( true );
		Functions\expect( 'get_option' )
			->with( 'bndc_profanity_list', [] )
			->andReturn( [ 'spam' ] );

		$result = $this->module->filter_profanity( 'SPAM and Spam and spam', 1, 1 );

		$this->assertSame( '**** and **** and ****', $result );
	}

	public function test_filter_replaces_multiple_words(): void {
		Functions\expect( 'get_option' )
			->with( 'bndc_profanity_filter_enabled', true )
			->andReturn( true );
		Functions\expect( 'get_option' )
			->with( 'bndc_profanity_list', [] )
			->andReturn( [ 'foo', 'bar' ] );

		$result = $this->module->filter_profanity( 'foo and bar are replaced', 1, 1 );

		$this->assertSame( '*** and *** are replaced', $result );
	}

	public function test_filter_does_not_replace_word_as_substring(): void {
		Functions\expect( 'get_option' )
			->with( 'bndc_profanity_filter_enabled', true )
			->andReturn( true );
		Functions\expect( 'get_option' )
			->with( 'bndc_profanity_list', [] )
			->andReturn( [ 'ass' ] );

		// "class" and "mass" should NOT be replaced — only whole-word match.
		$result = $this->module->filter_profanity( 'class and mass are fine', 1, 1 );

		$this->assertSame( 'class and mass are fine', $result );
	}

	public function test_filter_preserves_surrounding_content(): void {
		Functions\expect( 'get_option' )
			->with( 'bndc_profanity_filter_enabled', true )
			->andReturn( true );
		Functions\expect( 'get_option' )
			->with( 'bndc_profanity_list', [] )
			->andReturn( [ 'bad' ] );

		$result = $this->module->filter_profanity(
			'This is good, that was bad, this is fine.',
			42,
			7
		);

		$this->assertSame( 'This is good, that was ***, this is fine.', $result );
	}

	public function test_filter_handles_empty_content(): void {
		Functions\expect( 'get_option' )
			->with( 'bndc_profanity_filter_enabled', true )
			->andReturn( true );
		Functions\expect( 'get_option' )
			->with( 'bndc_profanity_list', [] )
			->andReturn( [ 'word' ] );

		$result = $this->module->filter_profanity( '', 1, 1 );

		$this->assertSame( '', $result );
	}

	public function test_filter_handles_word_with_whitespace_in_list(): void {
		Functions\expect( 'get_option' )
			->with( 'bndc_profanity_filter_enabled', true )
			->andReturn( true );
		Functions\expect( 'get_option' )
			->with( 'bndc_profanity_list', [] )
			->andReturn( [ '  spam  ' ] ); // Whitespace around word.

		$result = $this->module->filter_profanity( 'No spam allowed', 1, 1 );

		$this->assertSame( 'No **** allowed', $result );
	}

	public function test_filter_skips_empty_strings_in_list(): void {
		Functions\expect( 'get_option' )
			->with( 'bndc_profanity_filter_enabled', true )
			->andReturn( true );
		Functions\expect( 'get_option' )
			->with( 'bndc_profanity_list', [] )
			->andReturn( [ '', '   ', 'ok' ] ); // Empty entries ignored.

		$result = $this->module->filter_profanity( 'is ok fine', 1, 1 );

		$this->assertSame( 'is ** fine', $result );
	}
}
