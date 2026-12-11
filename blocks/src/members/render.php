<?php
/**
 * Server-side render for bandhan-community/members.
 *
 * Thin wrapper — reuses the existing [bndc_members] shortcode
 * (ProfileModule::render_members_shortcode()) verbatim.
 *
 * @package BandhanCommunity\Modules\Blocks
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$bndc_wrapper_attributes = get_block_wrapper_attributes( [ 'class' => 'bc-block bc-block-members' ] );
?>
<div <?php echo $bndc_wrapper_attributes; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>>
	<?php echo do_shortcode( '[bndc_members]' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
</div>
