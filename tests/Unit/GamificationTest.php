<?php
/**
 * Unit test: Modules\Gamification\GamificationModule — level and point logic.
 *
 * Tests the pure calculation methods without database interaction.
 *
 * @package BandhanCommunity\Tests\Unit
 */

declare( strict_types=1 );

namespace BandhanCommunity\Tests\Unit;

use BandhanCommunity\Modules\Gamification\GamificationModule;
use BandhanCommunity\Core\Plugin;
use PHPUnit\Framework\TestCase;
use Brain\Monkey\Functions;
use Mockery\Adapter\Phpunit\MockeryPHPUnitIntegration;

class GamificationTest extends TestCase {

	use MockeryPHPUnitIntegration;

	private \ReflectionMethod $calc_level;

	protected function setUp(): void {
		parent::setUp();
		\Brain\Monkey\setUp();

		// Access the private calculate_level() method via reflection.
		$this->calc_level = new \ReflectionMethod(
			GamificationModule::class,
			'calculate_level'
		);
		$this->calc_level->setAccessible( true );
	}

	protected function tearDown(): void {
		\Brain\Monkey\tearDown();
		parent::tearDown();
	}

	private function make_module(): GamificationModule {
		$plugin = \Mockery::mock( Plugin::class );
		return new GamificationModule( $plugin );
	}

	// -------------------------------------------------------------------------
	// Level calculation
	// -------------------------------------------------------------------------

	/**
	 * @dataProvider level_threshold_provider
	 */
	public function test_calculate_level_returns_correct_level( int $points, int $expected_level ): void {
		$module = $this->make_module();
		$level  = $this->calc_level->invoke( $module, $points );

		$this->assertSame( $expected_level, $level,
			"Expected level {$expected_level} for {$points} points." );
	}

	public static function level_threshold_provider(): array {
		return [
			'zero points → level 1'        => [ 0,     1 ],
			'99 points → level 1'           => [ 99,    1 ],
			'100 points → level 2'          => [ 100,   2 ],
			'299 points → level 2'          => [ 299,   2 ],
			'300 points → level 3'          => [ 300,   3 ],
			'599 points → level 3'          => [ 599,   3 ],
			'600 points → level 4'          => [ 600,   4 ],
			'999 points → level 4'          => [ 999,   4 ],
			'1000 points → level 5'         => [ 1000,  5 ],
			'1499 points → level 5'         => [ 1499,  5 ],
			'1500 points → level 6'         => [ 1500,  6 ],
			'2499 points → level 6'         => [ 2499,  6 ],
			'2500 points → level 7'         => [ 2500,  7 ],
			'3999 points → level 7'         => [ 3999,  7 ],
			'4000 points → level 8'         => [ 4000,  8 ],
			'5999 points → level 8'         => [ 5999,  8 ],
			'6000 points → level 9'         => [ 6000,  9 ],
			'9999 points → level 9'         => [ 9999,  9 ],
			'10000 points → level 10'       => [ 10000, 10 ],
			'50000 points → level 10 (max)' => [ 50000, 10 ],
		];
	}

	// -------------------------------------------------------------------------
	// Default point values constant
	// -------------------------------------------------------------------------

	public function test_default_points_has_expected_actions(): void {
		$ref     = new \ReflectionClass( GamificationModule::class );
		$const   = $ref->getConstant( 'DEFAULT_POINTS' );

		$required_actions = [
			'post_created',
			'comment_added',
			'reaction_received',
			'friend_accepted',
			'group_created',
			'group_joined',
			'message_sent',
			'profile_completed',
			'daily_login',
		];

		foreach ( $required_actions as $action ) {
			$this->assertArrayHasKey( $action, $const,
				"DEFAULT_POINTS should contain the '{$action}' action." );
			$this->assertIsInt( $const[ $action ],
				"Points value for '{$action}' should be an integer." );
			$this->assertGreaterThan( 0, $const[ $action ],
				"Points value for '{$action}' should be positive." );
		}
	}

	public function test_post_created_awards_more_points_than_message_sent(): void {
		$ref   = new \ReflectionClass( GamificationModule::class );
		$const = $ref->getConstant( 'DEFAULT_POINTS' );

		$this->assertGreaterThan(
			$const['message_sent'],
			$const['post_created'],
			'Creating a post should award more points than sending a message.'
		);
	}

	public function test_profile_completed_is_highest_single_action(): void {
		$ref   = new \ReflectionClass( GamificationModule::class );
		$const = $ref->getConstant( 'DEFAULT_POINTS' );
		$max   = max( $const );

		$this->assertSame(
			$const['profile_completed'],
			$max,
			'Profile completion should award the most points of any single action.'
		);
	}

	// -------------------------------------------------------------------------
	// Badge condition checking
	// -------------------------------------------------------------------------

	public function test_is_condition_met_returns_true_when_value_meets_threshold(): void {
		$module = $this->make_module();
		$ref    = new \ReflectionMethod( GamificationModule::class, 'is_condition_met' );
		$ref->setAccessible( true );

		$badge = (object) [ 'condition_type' => 'post_count', 'condition_value' => '10' ];
		$stats = [ 'post_count' => 15 ];

		$this->assertTrue( $ref->invoke( $module, $badge, $stats ) );
	}

	public function test_is_condition_met_returns_false_when_below_threshold(): void {
		$module = $this->make_module();
		$ref    = new \ReflectionMethod( GamificationModule::class, 'is_condition_met' );
		$ref->setAccessible( true );

		$badge = (object) [ 'condition_type' => 'post_count', 'condition_value' => '50' ];
		$stats = [ 'post_count' => 3 ];

		$this->assertFalse( $ref->invoke( $module, $badge, $stats ) );
	}

	public function test_is_condition_met_returns_false_for_unknown_stat(): void {
		$module = $this->make_module();
		$ref    = new \ReflectionMethod( GamificationModule::class, 'is_condition_met' );
		$ref->setAccessible( true );

		$badge = (object) [ 'condition_type' => 'nonexistent_stat', 'condition_value' => '1' ];
		$stats = [ 'post_count' => 100 ];

		$this->assertFalse( $ref->invoke( $module, $badge, $stats ) );
	}
}
