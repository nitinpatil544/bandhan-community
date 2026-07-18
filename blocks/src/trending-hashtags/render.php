<?php
/**
 * Server-side render for buddycommunity/trending-hashtags.
 *
 * Thin wrapper — reuses the existing [bc_trending_hashtags count="…"]
 * shortcode (HashtagsModule::render_trending_shortcode()) verbatim. The
 * "count" block attribute is the same value the shortcode's own `count`
 * attribute already accepts, just exposed as an editor control instead of
 * requiring the admin to type shortcode syntax.
 *
 * @package BuddyCommunity\Modules\Blocks
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$count = isset( $attributes['count'] ) ? (int) $attributes['count'] : 10;
$count = max( 1, min( 50, $count ) ); // Same sane bounds a hand-typed shortcode attribute would need.

$wrapper_attributes = get_block_wrapper_attributes( [ 'class' => 'bc-block bc-block-trending-hashtags' ] );
?>
<div <?php echo $wrapper_attributes; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>>
	<?php echo do_shortcode( '[bc_trending_hashtags count="' . $count . '"]' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
</div>
