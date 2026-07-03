<?php
/**
 * Full-page wrapper for the single group view.
 *
 * Loaded via template_include for /groups/{slug}/ URLs.
 * Wraps the group template content inside the active theme's
 * header/footer so that wp_head(), wp_footer(), and all asset
 * enqueue hooks fire correctly.
 *
 * @package BuddyCommunity
 */

if ( ! defined( 'ABSPATH' ) ) exit;

get_header();
?>
<div class="bc-page-wrap">
	<div style="max-width:1200px;margin:0 auto;padding:var(--bc-space-5,20px) var(--bc-space-4,16px)">
		<?php bc_get_template( 'groups/single.php' ); ?>
	</div>
</div>
<?php
get_footer();
