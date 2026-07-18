<?php
/**
 * Server-side render for buddycommunity/login.
 *
 * Thin wrapper — reuses the existing [bc_login] shortcode
 * (AuthModule::render_login_shortcode()) verbatim. That shortcode already
 * returns '' for logged-in visitors, so nothing extra is needed here.
 *
 * @package BuddyCommunity\Modules\Blocks
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$login = do_shortcode( '[bc_login]' );
if ( '' === trim( $login ) ) {
	return;
}

$wrapper_attributes = get_block_wrapper_attributes( [ 'class' => 'bc-block bc-block-login' ] );
?>
<div <?php echo $wrapper_attributes; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>>
	<?php echo $login; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
</div>
