<?php
/**
 * Server-side render for buddycommunity/forum.
 *
 * Thin wrapper — reuses the existing [bc_forum forum_id="…"] shortcode
 * (ForumModule::render_shortcode()) verbatim. "forumId" 0 means "all
 * forums", matching the shortcode's own default when forum_id is omitted.
 *
 * @package BuddyCommunity\Modules\Blocks
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$forum_id  = isset( $attributes['forumId'] ) ? (int) $attributes['forumId'] : 0;
$shortcode = $forum_id > 0 ? '[bc_forum forum_id="' . $forum_id . '"]' : '[bc_forum]';

$wrapper_attributes = get_block_wrapper_attributes( [ 'class' => 'bc-block bc-block-forum' ] );
?>
<div <?php echo $wrapper_attributes; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>>
	<?php echo do_shortcode( $shortcode ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
</div>
