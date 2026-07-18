<?php
/**
 * Server-side render for buddycommunity/profile.
 *
 * Thin wrapper — reuses the existing [bc_profile user_id="…"] shortcode
 * (ProfileModule::render_profile_shortcode()) verbatim. When "userId" is
 * unset/0 the shortcode's own fallback applies: the current visitor's own
 * profile (see public/views/profile/profile.php).
 *
 * @package BuddyCommunity\Modules\Blocks
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$user_id  = isset( $attributes['userId'] ) ? (int) $attributes['userId'] : 0;
$shortcode = $user_id > 0 ? '[bc_profile user_id="' . $user_id . '"]' : '[bc_profile]';

$wrapper_attributes = get_block_wrapper_attributes( [ 'class' => 'bc-block bc-block-profile' ] );
?>
<div <?php echo $wrapper_attributes; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>>
	<?php echo do_shortcode( $shortcode ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
</div>
