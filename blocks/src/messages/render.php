<?php
/**
 * Server-side render for buddycommunity/messages.
 *
 * Thin wrapper — reuses the existing [bc_messages] shortcode
 * (MessagingModule::render_shortcode()) verbatim, including its own
 * logged-out prompt.
 *
 * @package BuddyCommunity\Modules\Blocks
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$wrapper_attributes = get_block_wrapper_attributes( [ 'class' => 'bc-block bc-block-messages' ] );
?>
<div <?php echo $wrapper_attributes; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>>
	<?php echo do_shortcode( '[bc_messages]' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
</div>
