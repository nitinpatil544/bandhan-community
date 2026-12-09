<?php
/**
 * Unit test: bc_render_rich_text() — composer formatting markers → HTML.
 *
 * The renderer is a pure function (no WordPress dependencies), so these tests
 * run without the WP test suite, same as the other Unit tests.
 *
 * @package BandhanCommunity\Tests\Unit
 */

declare( strict_types=1 );

namespace BandhanCommunity\Tests\Unit;

use PHPUnit\Framework\TestCase;
use Brain\Monkey\Functions;
use Mockery\Adapter\Phpunit\MockeryPHPUnitIntegration;

class RichTextTest extends TestCase {

	use MockeryPHPUnitIntegration;

	protected function setUp(): void {
		parent::setUp();
		\Brain\Monkey\setUp();

		if ( ! function_exists( 'bc_render_rich_text' ) ) {
			require_once BC_PLUGIN_DIR . 'includes/helpers.php';
		}
	}

	protected function tearDown(): void {
		\Brain\Monkey\tearDown();
		parent::tearDown();
	}

	// ── Backward compatibility ────────────────────────────────────────────

	public function test_plain_text_passes_through_unchanged(): void {
		$text = "Hello world!\nSecond line with an emoji 🙂 and a URL https://example.com/a_b";
		$this->assertSame( $text, bc_render_rich_text( $text ) );
	}

	public function test_empty_string_passes_through(): void {
		$this->assertSame( '', bc_render_rich_text( '' ) );
	}

	public function test_underscores_never_trigger_formatting(): void {
		$text = 'Ping @user_name about the file my_file_name.txt';
		$this->assertSame( $text, bc_render_rich_text( $text ) );
	}

	// ── The four styles ───────────────────────────────────────────────────

	public function test_bold(): void {
		$this->assertSame(
			'Say <strong>hello</strong> there',
			bc_render_rich_text( 'Say **hello** there' )
		);
	}

	public function test_italic(): void {
		$this->assertSame(
			'Say <em>hello</em> there',
			bc_render_rich_text( 'Say *hello* there' )
		);
	}

	public function test_inline_code(): void {
		$this->assertSame(
			'Run <code class="bc-rt-code">npm install</code> first',
			bc_render_rich_text( 'Run `npm install` first' )
		);
	}

	public function test_strikethrough(): void {
		$this->assertSame(
			'That is <del>wrong</del> fixed',
			bc_render_rich_text( 'That is ~~wrong~~ fixed' )
		);
	}

	public function test_bold_italic_combo(): void {
		$this->assertSame(
			'<strong><em>very loud</em></strong>',
			bc_render_rich_text( '***very loud***' )
		);
	}

	public function test_multiple_styles_in_one_post(): void {
		$this->assertSame(
			'<strong>Update:</strong> the <em>new</em> build uses <code class="bc-rt-code">wp_safe_remote_get</code>',
			bc_render_rich_text( '**Update:** the *new* build uses `wp_safe_remote_get`' )
		);
	}

	// ── Guard rails ───────────────────────────────────────────────────────

	public function test_unbalanced_markers_stay_literal(): void {
		$this->assertSame( 'a ** b', bc_render_rich_text( 'a ** b' ) );
		$this->assertSame( 'lonely *star', bc_render_rich_text( 'lonely *star' ) );
		$this->assertSame( '5 * 3 = 15 and 2 * 2 = 4', bc_render_rich_text( '5 * 3 = 15 and 2 * 2 = 4' ) );
	}

	public function test_markers_do_not_span_newlines(): void {
		$text = "**line one\nline two**";
		$this->assertSame( $text, bc_render_rich_text( $text ) );
	}

	public function test_markers_inside_code_span_stay_literal(): void {
		$this->assertSame(
			'<code class="bc-rt-code">**not bold**</code>',
			bc_render_rich_text( '`**not bold**`' )
		);
	}

	public function test_no_html_injection_via_markers(): void {
		// Content arrives tag-stripped, but stray brackets must stay inert:
		// the renderer itself must never turn user text into unexpected markup.
		$out = bc_render_rich_text( '**<script>alert(1)</script>**' );
		$this->assertSame( '<strong><script>alert(1)</script></strong>', $out );
		// Only the four generated tags are added — nothing else is transformed.
		$this->assertStringNotContainsString( '<code', $out );
	}

	public function test_multibyte_content(): void {
		$this->assertSame(
			'<strong>नमस्ते</strong> दुनिया',
			bc_render_rich_text( '**नमस्ते** दुनिया' )
		);
	}

	public function test_pre_escaped_quote_card_text_still_formats(): void {
		// Quote cards run esc_html() BEFORE the renderer.
		$this->assertSame(
			'<strong>bold &amp; safe</strong>',
			bc_render_rich_text( '**bold &amp; safe**' )
		);
	}

	// ── Fenced code blocks (```) ──────────────────────────────────────────

	public function test_code_block_escapes_html_tags(): void {
		$input = "```\n<h2>Dark Mode Test</h2>\n```";
		$this->assertSame(
			'<pre class="bc-rt-pre"><code>&lt;h2&gt;Dark Mode Test&lt;/h2&gt;</code></pre>',
			bc_render_rich_text( $input )
		);
	}

	public function test_code_block_multiline_with_script_stays_inert(): void {
		$input = "```\n<script>alert(1)</script>\nline two\n```";
		$out   = bc_render_rich_text( $input );
		$this->assertStringNotContainsString( '<script>', $out );
		$this->assertStringContainsString( '&lt;script&gt;alert(1)&lt;/script&gt;', $out );
	}

	public function test_code_block_protects_markers_inside(): void {
		$input = "```\n**not bold** and `not code`\n```";
		$out   = bc_render_rich_text( $input );
		$this->assertStringContainsString( '**not bold**', $out );
		$this->assertStringNotContainsString( '<strong>', $out );
	}

	public function test_code_block_with_language_hint(): void {
		$this->assertSame(
			'<pre class="bc-rt-pre"><code>echo 1;</code></pre>',
			bc_render_rich_text( "```php\necho 1;\n```" )
		);
	}

	public function test_unclosed_fence_stays_literal(): void {
		$text = "```\nno closing fence here";
		$this->assertSame( $text, bc_render_rich_text( $text ) );
	}

	public function test_code_block_pre_escaped_mode_skips_double_escaping(): void {
		// Quote cards: content is already esc_html'd before the renderer runs.
		$input = "```\n&lt;h2&gt;Hi&lt;/h2&gt;\n```";
		$this->assertSame(
			'<pre class="bc-rt-pre"><code>&lt;h2&gt;Hi&lt;/h2&gt;</code></pre>',
			bc_render_rich_text( $input, false )
		);
	}

	// ── Lists ─────────────────────────────────────────────────────────────

	public function test_bulleted_list(): void {
		$this->assertSame(
			'<ul class="bc-rt-list"><li>one</li><li>two</li></ul>',
			bc_render_rich_text( "- one\n- two" )
		);
	}

	public function test_numbered_list(): void {
		$this->assertSame(
			'<ol class="bc-rt-list"><li>first</li><li>second</li></ol>',
			bc_render_rich_text( "1. first\n2. second" )
		);
	}

	public function test_list_between_text_lines(): void {
		$this->assertSame(
			"intro\n<ul class=\"bc-rt-list\"><li>a</li><li>b</li></ul>\noutro",
			bc_render_rich_text( "intro\n- a\n- b\noutro" )
		);
	}

	public function test_list_items_keep_inline_formatting(): void {
		$this->assertSame(
			'<ul class="bc-rt-list"><li><strong>bold</strong> item</li></ul>',
			bc_render_rich_text( '- **bold** item' )
		);
	}

	public function test_switching_list_type_creates_two_lists(): void {
		$this->assertSame(
			'<ul class="bc-rt-list"><li>a</li></ul>' . "\n" . '<ol class="bc-rt-list"><li>b</li></ol>',
			bc_render_rich_text( "- a\n1. b" )
		);
	}

	public function test_dash_without_space_is_not_a_list(): void {
		$this->assertSame( "-notalist\n5-3=2", bc_render_rich_text( "-notalist\n5-3=2" ) );
	}

	public function test_list_markers_inside_code_fence_stay_literal(): void {
		$out = bc_render_rich_text( "```\n- not a list\n```" );
		$this->assertStringContainsString( '- not a list', $out );
		$this->assertStringNotContainsString( '<ul', $out );
	}

	// ── bc_sanitize_post_content() ────────────────────────────────────────

	private function stub_sanitizer_deps( bool $rich_enabled = true ): void {
		Functions\when( 'wp_strip_all_tags' )->alias( 'strip_tags' );
		Functions\when( 'get_option' )->alias(
			static fn( string $key, $default = false ) => 'bc_rich_text_enabled' === $key ? $rich_enabled : $default
		);
	}

	public function test_sanitizer_strips_tags_outside_fences(): void {
		$this->stub_sanitizer_deps();
		$this->assertSame(
			'Hello world',
			bc_sanitize_post_content( 'Hello <b>world</b>' )
		);
	}

	public function test_sanitizer_preserves_tags_inside_fences(): void {
		$this->stub_sanitizer_deps();
		$raw = "Look: <b>outside</b>\n```\n<h2>inside</h2>\n```";
		$this->assertSame(
			"Look: outside\n```\n<h2>inside</h2>\n```",
			bc_sanitize_post_content( $raw )
		);
	}

	public function test_sanitizer_strips_everything_when_rich_text_disabled(): void {
		$this->stub_sanitizer_deps( false );
		$raw = "```\n<h2>inside</h2>\n```";
		$this->assertStringNotContainsString( '<h2>', bc_sanitize_post_content( $raw ) );
	}

	public function test_sanitizer_removes_placeholder_control_char(): void {
		$this->stub_sanitizer_deps();
		$this->assertSame( 'ab', bc_sanitize_post_content( "a\x1Ab" ) );
	}
}
