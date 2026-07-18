<?php
/**
 * Server-side render for buddycommunity/birthdays.
 *
 * Thin wrapper — reuses the existing [bc_birthdays] shortcode
 * (BirthdaysModule::render_shortcode()) verbatim, the same shortcode the
 * pre-existing BirthdayWidget (classic widget) also delegates to. That
 * shortcode already returns '' when there is nothing to show for the
 * current viewer, so nothing extra is needed here.
 *
 * @package BuddyCommunity\Modules\Blocks
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$list = do_shortcode( '[bc_birthdays]' );
if ( '' === trim( $list ) ) {
	return;
}

$wrapper_attributes = get_block_wrapper_attributes( [ 'class' => 'bc-block bc-block-birthdays' ] );
?>
<div <?php echo $wrapper_attributes; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>>
	<?php echo $list; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
</div>
