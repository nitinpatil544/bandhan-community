<?php
/**
 * Blocks Module — registers BuddyCommunity as native Gutenberg blocks, so any
 * feature that already exists as a shortcode can also be inserted from the
 * block inserter, and — automatically, since WordPress 5.8 — placed in any
 * block-based widget area (Appearance → Widgets) or template part with no
 * extra code.
 *
 * Design: every block is a thin wrapper around the module's existing
 * shortcode render method (do_shortcode()), not a reimplementation. This
 * means a block gets the exact same markup, privacy/login handling, REST
 * calls, and Alpine.js wiring as using the shortcode directly — the only
 * new code is the editor-side placeholder (block editor requires React;
 * the rest of this plugin intentionally uses Alpine.js, so we don't pull
 * React into the runtime, only into the one-time editor UI).
 *
 * No JS build step: each block's editor script is a plain script using
 * WordPress's built-in wp.blocks / wp.element / wp.blockEditor / wp.i18n /
 * wp.components globals (same packages @wordpress/scripts would bundle, but
 * already shipped by WordPress core on the editor screen — no npm toolchain
 * needed to ship or maintain this).
 *
 * Because a block leaves `<!-- wp:buddycommunity/... -->` markup in
 * post_content instead of literal shortcode text, Assets::is_plugin_page()
 * needed a matching fix (has_block()-style detection) — see Assets.php —
 * otherwise a page built entirely from blocks would render unstyled with no
 * JS at all.
 *
 * @package BuddyCommunity\Modules\Blocks
 */

declare( strict_types=1 );

namespace BuddyCommunity\Modules\Blocks;

use BuddyCommunity\Core\Loader;
use BuddyCommunity\Core\Module;
use BuddyCommunity\Core\Plugin;

class BlocksModule implements Module {

	/**
	 * Registered blocks: slug => [ title, icon, description, shortcode ].
	 * Adding a new wrapper block only ever needs a new blocks/src/<slug>/
	 * folder (block.json + index.js + render.php) plus a line here.
	 *
	 * @var array<string, array{title:string, icon:string, description:string}>
	 */
	private const BLOCKS = [
		'feed'   => [
			'title'       => 'Community Feed',
			'icon'        => 'admin-comments',
			'description' => 'Displays the BuddyCommunity activity feed. Visitors must be logged in to see it.',
		],
		'groups' => [
			'title'       => 'Community Groups',
			'icon'        => 'groups',
			'description' => 'Displays the BuddyCommunity groups directory.',
		],
	];

	public function __construct( private readonly Plugin $plugin ) {}

	public function get_id(): string {
		return 'blocks';
	}

	public function register( Loader $loader ): void {
		$loader->add_action( 'init', $this, 'register_blocks' );
		$loader->add_filter( 'block_categories_all', $this, 'add_block_category', 10, 2 );
	}

	public function register_rest_routes(): void {
		// Intentionally empty — blocks render via existing shortcodes/REST
		// routes already registered by their owning modules (FeedModule,
		// GroupsModule, …); nothing new is needed here.
	}

	/**
	 * Register the block category shown in the inserter.
	 *
	 * @param array<int, array<string, mixed>> $categories
	 * @return array<int, array<string, mixed>>
	 */
	public function add_block_category( array $categories, $post ): array {
		foreach ( $categories as $category ) {
			if ( 'buddycommunity' === ( $category['slug'] ?? '' ) ) {
				return $categories; // Already added (e.g. by Pro).
			}
		}

		return array_merge(
			[
				[
					'slug'  => 'buddycommunity',
					'title' => __( 'BuddyCommunity', 'buddycommunity' ),
					'icon'  => 'groups',
				],
			],
			$categories
		);
	}

	/**
	 * Register the editor script + block type for every entry in self::BLOCKS.
	 */
	public function register_blocks(): void {
		if ( ! function_exists( 'register_block_type' ) ) {
			return; // WordPress too old for block support (shouldn't happen — BC_MIN_WP is 6.3).
		}

		foreach ( self::BLOCKS as $slug => $meta ) {
			$dir = BC_PLUGIN_DIR . 'blocks/src/' . $slug;
			if ( ! is_readable( $dir . '/block.json' ) ) {
				continue; // Defensive — never fatal if a block folder is missing.
			}

			$handle = 'buddycommunity-block-' . $slug . '-editor';

			wp_register_script(
				$handle,
				BC_PLUGIN_URL . 'blocks/src/' . $slug . '/index.js',
				[ 'wp-blocks', 'wp-element', 'wp-block-editor', 'wp-components', 'wp-i18n' ],
				$this->asset_version( $dir . '/index.js' ),
				true
			);

			wp_set_script_translations( $handle, 'buddycommunity', BC_PLUGIN_DIR . 'languages' );

			register_block_type( $dir );
		}
	}

	/**
	 * File-modification-time cache-busting version, same convention as Assets.php.
	 */
	private function asset_version( string $file ): string {
		return is_readable( $file ) ? (string) filemtime( $file ) : BC_VERSION;
	}
}
