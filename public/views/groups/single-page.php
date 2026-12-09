<?php
/**
 * Full-page wrapper for the single group view.
 *
 * Loaded via template_include for /groups/{slug}/ URLs.
 * Wraps the group template content inside the active theme's
 * header/footer so that wp_head(), wp_footer(), and all asset
 * enqueue hooks fire correctly.
 *
 * @package Bandhan Community
 */

if ( ! defined( 'ABSPATH' ) ) exit;

get_header();
?>
<div class="bc-page-wrap">
	<div class="bc-page-inner">
		<?php bndc_get_template( 'groups/single.php' ); ?>
	</div>
</div>
<?php
get_footer();
