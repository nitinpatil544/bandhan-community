<?php
/**
 * Template: Bandhan Community login wall — standalone document.
 *
 * Shown to logged-out visitors when the login wall is enabled. Renders the auth
 * card (auth-modal.php) centred on its own full HTML page, fully independent of
 * the active theme (theme styles are dequeued in Dashboard::dequeue_theme_styles).
 *
 * Override by copying to: {your-theme}/bandhan-community/auth/auth-wall.php
 *
 * @package Bandhan Community
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

use BandhanCommunity\Modules\Auth\AuthModule;

$bndc_title = trim( __( 'Log in', 'bandhan-community' ) . ' · ' . get_bloginfo( 'name' ) );

nocache_headers();
?>
<!DOCTYPE html>
<html <?php language_attributes(); ?>>
<head>
	<meta charset="<?php bloginfo( 'charset' ); ?>">
	<meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
	<title><?php echo esc_html( $bndc_title ); ?></title>
	<?php wp_head(); ?>
</head>
<body <?php body_class( 'bc-standalone bc-auth-wall-body' ); ?>>
<?php
$bndc_auth = new AuthModule( \BandhanCommunity\Core\Plugin::get_instance() );
// Honour ?bndc_auth=register so a "Register" link that hit the wall opens on
// the register tab instead of login.
$bndc_auth->render_modal( true, AuthModule::requested_auth_tab() );

wp_footer();
?>
</body>
</html>
