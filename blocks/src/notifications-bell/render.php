<?php
/**
 * Server-side render for buddycommunity/notifications-bell.
 *
 * Thin wrapper — reuses the existing [bc_notification_bell] shortcode
 * (NotificationsModule::render_bell_shortcode()) verbatim. That shortcode
 * already returns '' for logged-out visitors, so no extra check is needed
 * here — a logged-out visitor simply sees nothing, same as the shortcode.
 *
 * @package BuddyCommunity\Modules\Blocks
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$bell = do_shortcode( '[bc_notification_bell]' );
if ( '' === trim( $bell ) ) {
	return;
}

$wrapper_attributes = get_block_wrapper_attributes( [ 'class' => 'bc-block bc-block-notifications-bell' ] );
?>
<div <?php echo $wrapper_attributes; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>>
	<?php echo $bell; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
</div>
