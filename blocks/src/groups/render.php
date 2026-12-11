<?php
/**
 * Server-side render for bandhan-community/groups.
 *
 * Thin wrapper — reuses the existing [bndc_groups] shortcode (GroupsModule::render_shortcode())
 * verbatim, so markup and behaviour are identical to placing the shortcode
 * directly. No block-specific logic lives here.
 *
 * @package BandhanCommunity\Modules\Blocks
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$bndc_wrapper_attributes = get_block_wrapper_attributes( [ 'class' => 'bc-block bc-block-groups' ] );
?>
<div <?php echo $bndc_wrapper_attributes; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>>
	<?php echo do_shortcode( '[bndc_groups]' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
</div>
