<?php
/**
 * Template: Bandhan Community Dashboard — standalone document.
 *
 * Renders the dashboard as its own complete HTML page, fully independent of the
 * active theme (no theme header/footer, theme styles dequeued in
 * Dashboard::dequeue_theme_styles). Only the plugin's own assets load, so the
 * theme cannot override the dashboard's fonts, colours, or layout.
 *
 * Override by copying to: {your-theme}/bandhan-community/dashboard/standalone.php
 *
 * @package Bandhan Community
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

use BandhanCommunity\Core\Dashboard;

$bndc_sections = Dashboard::sections();
$bndc_base     = Dashboard::app_base_url();

// Determine the section and, for the dynamic rewrite URLs, the inner template
// that should fill the centre column.
$bndc_center_template = '';
if ( get_query_var( 'bndc_member' ) ) {
	$bndc_current         = 'members';
	$bndc_center_template = 'profile/profile.php';
} elseif ( get_query_var( 'bndc_group' ) ) {
	$bndc_current         = 'groups';
	$bndc_center_template = 'groups/single.php';
} else {
	$bndc_current = Dashboard::resolve_section();
}

$bndc_active = $bndc_sections[ $bndc_current ] ?? reset( $bndc_sections );
$bndc_title  = trim( ( $bndc_active['label'] ?? '' ) . ' · ' . get_bloginfo( 'name' ) );

nocache_headers();
?>
<!DOCTYPE html>
<html <?php language_attributes(); ?>>
<head>
	<meta charset="<?php bloginfo( 'charset' ); ?>">
	<meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
	<title><?php echo esc_html( $bndc_title ); ?></title>
	<link rel="profile" href="https://gmpg.org/xfn/11">
	<?php wp_head(); ?>
</head>
<?php
// Flag the admin bar so the sticky dashboard chrome can offset itself below it.
$bndc_body_classes = [ 'bc-standalone' ];
if ( is_admin_bar_showing() ) {
	$bndc_body_classes[] = 'bc-admin-bar';
}
?>
<body <?php body_class( $bndc_body_classes ); ?>>
<?php
// The 3-column dashboard shell (shared with the embedded shortcode).
bndc_get_template(
	'dashboard/dashboard.php',
	[
		'bndc_sections'        => $bndc_sections,
		'bndc_current'         => $bndc_current,
		'bndc_base'            => $bndc_base,
		'bndc_center_template' => $bndc_center_template,
	]
);

wp_footer();
?>
</body>
</html>
