<?php
/**
 * Full-page wrapper for the member profile.
 *
 * Loaded via template_include for /members/{username}/ URLs.
 * Wraps the profile template content inside the active theme's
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
		<?php bndc_get_template( 'profile/profile.php' ); ?>
	</div>
</div>
<?php
get_footer();
