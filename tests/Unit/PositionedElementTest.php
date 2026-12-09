<?php
/**
 * Unit test: no ancestor breaks a sticky or fixed descendant.
 *
 * Guards the regression where `overflow: hidden` on .bc-dashboard--boxed turned
 * the dashboard wrapper into a scroll container, so the sticky topbar and both
 * sticky sidebar columns resolved their offsets against a box that never
 * scrolls and stopped sticking. Boxed is the default layout, so every dashboard
 * page was affected, and nothing errored — the CSS was valid and the markup was
 * correct.
 *
 * Half of this file tests the AUDIT rather than the plugin. That is deliberate:
 * a static check that quietly stops detecting anything is worse than no check,
 * because it reads as a passing guarantee. `test_detects_the_regression_it_was
 * _written_for` fails if the audit ever loses the ability to see the original
 * bug.
 *
 * @package BandhanCommunity\Tests\Unit
 */

declare( strict_types=1 );

namespace BandhanCommunity\Tests\Unit;

use BandhanCommunity\Tests\Support\PositionedElementAudit;
use PHPUnit\Framework\TestCase;

class PositionedElementTest extends TestCase {

	/**
	 * Plugin root. Resolved from this file rather than BNDC_PLUGIN_DIR so the
	 * audit can also run under a bootstrap that has no WordPress test suite —
	 * it only reads CSS and templates.
	 */
	private function pluginDir(): string {
		return dirname( __DIR__, 2 ) . '/';
	}

	// ------------------------------------------------------- the actual guard

	public function test_no_ancestor_breaks_a_positioned_element(): void {
		$result = PositionedElementAudit::fromPlugin( $this->pluginDir() )->run();

		$this->assertSame(
			[],
			$result['blockers'],
			"An ancestor breaks a positioned descendant:\n"
				. PositionedElementAudit::describe( $result['blockers'] )
				. "\n\nSticky resolves against the nearest scroll container, so any"
				. " ancestor with overflow other than visible/clip (or contain:"
				. " paint) stops it sticking to the viewport. Fixed elements are"
				. " broken by an ancestor with transform, filter, backdrop-filter,"
				. ' perspective, will-change of those, contain, or container-type.'
		);
	}

	public function test_the_audit_actually_inspected_the_dashboard(): void {
		// Cheap canary: if template parsing silently breaks, the audit finds no
		// elements and every other assertion here passes vacuously.
		$result = PositionedElementAudit::fromPlugin( $this->pluginDir() )->run();

		$this->assertGreaterThan(
			20,
			$result['checked'],
			'The audit found almost no positioned elements, which means template'
				. ' parsing is broken rather than the CSS being clean.'
		);
	}

	// ---------------------------------------------------- the audit works (1)

	public function test_detects_the_regression_it_was_written_for(): void {
		// A miniature of the real thing: a sticky bar inside a wrapper whose
		// modifier class is injected by PHP, with overflow on that modifier.
		$template = <<<'PHP'
		<?php
		$modifier = get_option( 'bndc_dashboard_full_width' ) ? '' : ' bc-shell--boxed';
		?>
		<div class="bc-shell<?php echo $modifier; ?>">
			<header class="bc-bar">Sticky</header>
		</div>
		PHP;

		$css = '.bc-bar { position: sticky; top: 0; }'
			. '.bc-shell--boxed { border-radius: 12px; overflow: hidden; }';

		$result = ( new PositionedElementAudit(
			[ 'public/assets/css/x.css' => $css ],
			[ 'public/views/x.php' => $template ]
		) )->run();

		$this->assertCount(
			1,
			$result['blockers'],
			'The audit no longer detects the bug it exists to catch. Fix the audit'
				. ' before trusting any passing run of this file.'
		);
		$this->assertSame( 'bc-bar', $result['blockers'][0]['class'] );
		$this->assertSame( 'bc-shell--boxed', $result['blockers'][0]['ancestor'] );
		$this->assertTrue(
			$result['blockers'][0]['dynamic'],
			'The offending class is injected by PHP, which the audit must model —'
				. ' a plain markup parse cannot see it.'
		);
	}

	// ---------------------------------------------------- the audit works (2)

	/**
	 * @dataProvider stickyBreakers
	 */
	public function test_sticky_breakers( string $decl, bool $expected ): void {
		$this->assertSame( $expected, PositionedElementAudit::breaksSticky( $decl ), $decl );
	}

	/**
	 * @return array<string,array{0:string,1:bool}>
	 */
	public static function stickyBreakers(): array {
		return [
			'overflow hidden'    => [ 'overflow: hidden', true ],
			'overflow auto'      => [ 'overflow-y: auto', true ],
			'overflow scroll'    => [ 'overflow-x: scroll', true ],
			'important counts'   => [ 'overflow: hidden !important', true ],
			'visible is fine'    => [ 'overflow: visible', false ],
			// `clip` clips without creating a scroll container, so sticky lives.
			'clip is fine'       => [ 'overflow: clip', false ],
			'contain paint'      => [ 'contain: paint', true ],
			'contain layout ok'  => [ 'contain: layout', false ],
			'unrelated property' => [ 'color: red', false ],
		];
	}

	/**
	 * @dataProvider fixedBreakers
	 */
	public function test_fixed_breakers( string $decl, bool $expected ): void {
		$this->assertSame( $expected, PositionedElementAudit::breaksFixed( $decl ), $decl );
	}

	/**
	 * @return array<string,array{0:string,1:bool}>
	 */
	public static function fixedBreakers(): array {
		return [
			// `transform: none` must NOT count. A lookahead-based pattern gets
			// this wrong, because \s* gives the space back and the lookahead
			// then tests " none" instead of "none".
			'transform none'   => [ 'transform: none', false ],
			'transform set'    => [ 'transform: translateY(-1px)', true ],
			'filter none'      => [ 'filter: none', false ],
			'backdrop-filter'  => [ 'backdrop-filter: blur(4px)', true ],
			'will-change'      => [ 'will-change: transform', true ],
			'contain layout'   => [ 'contain: layout', true ],
			'container-type'   => [ 'container-type: inline-size', true ],
			'unrelated'        => [ 'color: red', false ],
		];
	}

	public function test_declarations_belong_to_the_selector_subject(): void {
		// `.a .b { overflow: hidden }` styles .b. Crediting .a as well makes
		// every ancestor look like it carries its descendants' declarations.
		$this->assertSame( [ 'b' ], PositionedElementAudit::subjectClasses( '.a .b' ) );
		$this->assertSame( [ 'y' ], PositionedElementAudit::subjectClasses( '.x > .y' ) );
		$this->assertEqualsCanonicalizing(
			[ 'y', 'z' ],
			PositionedElementAudit::subjectClasses( '.x > .y, .z' )
		);
	}

	public function test_php_class_literals_survive_an_apostrophe_in_a_comment(): void {
		// An apostrophe in prose desynchronises naive quote pairing for the rest
		// of the file, which was enough to hide the class that carried the bug.
		$source = <<<'PHP'
		<?php
		// Breaks the app out of the theme's content column.
		$class = ' bc-dashboard--boxed';
		PHP;

		$this->assertContains(
			'bc-dashboard--boxed',
			PositionedElementAudit::phpClassLiterals( $source )
		);
	}

	public function test_overflow_clip_is_not_reported(): void {
		$result = ( new PositionedElementAudit(
			[
				'a.css' => '.bc-bar { position: sticky; } .bc-shell { overflow: clip; }',
			],
			[
				'public/views/x.php' => '<div class="bc-shell"><i class="bc-bar"></i></div>',
			]
		) )->run();

		$this->assertSame( [], $result['blockers'], 'overflow: clip does not create a scroll container.' );
	}

	public function test_viewport_filling_overlay_is_not_reported(): void {
		// The ordinary overlay + modal pattern: backdrop-filter on the overlay
		// does make it the containing block for the fixed modal, but the overlay
		// already covers the viewport, so the geometry is unchanged.
		$css = '.bc-overlay { position: fixed; inset: 0; backdrop-filter: blur(4px); }'
			. '.bc-modal { position: fixed; }';

		$result = ( new PositionedElementAudit(
			[ 'a.css' => $css ],
			[ 'public/views/x.php' => '<div class="bc-overlay"><div class="bc-modal"></div></div>' ]
		) )->run();

		$this->assertSame( [], $result['blockers'] );
		$this->assertCount( 1, $result['benign'] );
	}

	public function test_media_scoped_scroll_container_is_not_a_blocker(): void {
		// A sticky child of a deliberately scrollable mobile drawer sticks within
		// the drawer, which is normally the intent — report it, do not fail on it.
		$css = '.bc-bar { position: sticky; } @media (max-width: 860px) { .bc-drawer { overflow-y: auto; } }';

		$result = ( new PositionedElementAudit(
			[ 'a.css' => $css ],
			[ 'public/views/x.php' => '<div class="bc-drawer"><i class="bc-bar"></i></div>' ]
		) )->run();

		$this->assertSame( [], $result['blockers'] );
		$this->assertCount( 1, $result['scoped'] );
	}
}
