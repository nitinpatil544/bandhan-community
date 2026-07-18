<?php
/**
 * Server-side render for buddycommunity/register.
 *
 * Thin wrapper — reuses the existing [bc_register] shortcode
 * (AuthModule::render_register_shortcode()) verbatim. That shortcode already
 * returns '' for logged-in visitors, so nothing extra is needed here.
 *
 * @package BuddyCommunity\Modules\Blocks
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$register = do_shortcode( '[bc_register]' );
if ( '' === trim( $register ) ) {
	return;
}

$wrapper_attributes = get_block_wrapper_attributes( [ 'class' => 'bc-block bc-block-register' ] );
?>
<div <?php echo $wrapper_attributes; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>>
	<?php echo $register; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
</div>
