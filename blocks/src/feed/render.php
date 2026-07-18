<?php
/**
 * Server-side render for buddycommunity/feed.
 *
 * Thin wrapper — reuses the existing [bc_feed] shortcode (FeedModule::render_feed_shortcode())
 * verbatim, so login handling, privacy, REST wiring, and markup are identical
 * to placing the shortcode directly. No block-specific logic lives here.
 *
 * @package BuddyCommunity\Modules\Blocks
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$wrapper_attributes = get_block_wrapper_attributes( [ 'class' => 'bc-block bc-block-feed' ] );
?>
<div <?php echo $wrapper_attributes; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>>
	<?php echo do_shortcode( '[bc_feed]' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
</div>
