<?php
/**
 * Plugin Name:       Bandhan Community
 * Description:       A modern social community plugin for WordPress — profiles, feeds, groups, messaging and more.
 * Version:           1.0.0
 * Requires at least: 6.3
 * Requires PHP:      8.1
 * Author:            Nitin Patil
 * Author URI:        https://profiles.wordpress.org/nitinp544/
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       bandhan-community
 * Domain Path:       /languages
 *
 * @package Bandhan Community
 */

declare( strict_types=1 );

// Exit if accessed directly.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

// Plugin constants.
define( 'BNDC_VERSION',      '1.0.0' );
define( 'BNDC_PLUGIN_FILE',  __FILE__ );
define( 'BNDC_PLUGIN_DIR',   plugin_dir_path( __FILE__ ) );
define( 'BNDC_PLUGIN_URL',   plugin_dir_url( __FILE__ ) );
define( 'BNDC_PLUGIN_BASE',  plugin_basename( __FILE__ ) );
define( 'BNDC_DB_VERSION',   '1.23.0' );
define( 'BNDC_REST_NS',      'bandhan-community/v1' );
define( 'BNDC_MIN_WP',       '6.3' );
define( 'BNDC_MIN_PHP',      '8.1' );

/**
 * Check environment requirements before loading.
 */
function bndc_check_requirements(): bool {
	if ( version_compare( PHP_VERSION, BNDC_MIN_PHP, '<' ) ) {
		add_action( 'admin_notices', function () {
			printf(
				'<div class="notice notice-error"><p>%s</p></div>',
				esc_html( sprintf(
					/* translators: 1: required PHP version, 2: current PHP version */
					__( 'Bandhan Community requires PHP %1$s or higher. You are running PHP %2$s.', 'bandhan-community' ),
					BNDC_MIN_PHP,
					PHP_VERSION
				) )
			);
		} );
		return false;
	}

	if ( version_compare( get_bloginfo( 'version' ), BNDC_MIN_WP, '<' ) ) {
		add_action( 'admin_notices', function () {
			printf(
				'<div class="notice notice-error"><p>%s</p></div>',
				esc_html( sprintf(
					/* translators: 1: required WP version, 2: current WP version */
					__( 'Bandhan Community requires WordPress %1$s or higher. You are running %2$s.', 'bandhan-community' ),
					BNDC_MIN_WP,
					get_bloginfo( 'version' )
				) )
			);
		} );
		return false;
	}

	return true;
}

/**
 * Load the plugin via Composer autoloader, with a PSR-4 fallback for
 * environments where `composer install` has not been run.
 */
function bndc_load(): void {
	// helpers.php must always be loaded — functions like bndc_get_template() are
	// used by shortcodes and templates which run outside the autoloader.
	require_once BNDC_PLUGIN_DIR . 'includes/helpers.php';

	$autoloader = BNDC_PLUGIN_DIR . 'vendor/autoload.php';

	if ( file_exists( $autoloader ) ) {
		require_once $autoloader;
	} else {
		// No vendor directory — register a simple PSR-4 autoloader so the plugin
		// works after a manual zip install (without running `composer install`).
		// Production sites should always run `composer install` for full features.
		spl_autoload_register( static function ( string $class ): void {
			$prefix = 'BandhanCommunity\\';
			if ( strncmp( $class, $prefix, strlen( $prefix ) ) !== 0 ) {
				return;
			}
			$relative = substr( $class, strlen( $prefix ) );

			// Admin namespace maps to admin/ directory.
			$admin_prefix = 'Admin\\';
			if ( strncmp( $relative, $admin_prefix, strlen( $admin_prefix ) ) === 0 ) {
				$file = BNDC_PLUGIN_DIR . 'admin/' . str_replace( '\\', '/', substr( $relative, strlen( $admin_prefix ) ) ) . '.php';
			} else {
				$file = BNDC_PLUGIN_DIR . 'includes/' . str_replace( '\\', '/', $relative ) . '.php';
			}

			if ( file_exists( $file ) ) {
				require_once $file;
			}
		} );

		add_action( 'admin_notices', static function (): void {
			if ( ! current_user_can( 'manage_options' ) ) return;
			echo '<div class="notice notice-warning is-dismissible"><p>' .
				esc_html__( 'Bandhan Community: Composer dependencies are not installed. Run `composer install` in the plugin directory for optimal performance.', 'bandhan-community' ) .
				'</p></div>';
		} );
	}

	// Pro modules are now registered by the Bandhan Community Pro plugin's own
	// ProLoader (bandhan-community-pro/includes/ProLoader.php), which hooks onto
	// bndc_register_pro_modules at include time. Nothing to call here.

	// Boot the plugin.
	\BandhanCommunity\Core\Plugin::get_instance()->boot();
}

/**
 * Activation hook.
 *
 * @param bool $network_wide Whether the plugin is network-activated on Multisite.
 */
function bndc_activate( $network_wide = false ): void {
	if ( ! bndc_check_requirements() ) {
		deactivate_plugins( BNDC_PLUGIN_BASE );
		wp_die(
			esc_html__( 'Bandhan Community cannot be activated. Please check the requirements.', 'bandhan-community' ),
			esc_html__( 'Plugin Activation Error', 'bandhan-community' ),
			[ 'back_link' => true ]
		);
	}

	// Load autoloader first — activation runs before plugins_loaded, so we must
	// bootstrap the class loader manually before touching any namespaced classes.
	require_once BNDC_PLUGIN_DIR . 'includes/helpers.php';
	$autoloader = BNDC_PLUGIN_DIR . 'vendor/autoload.php';
	if ( file_exists( $autoloader ) ) {
		require_once $autoloader;
	} else {
		// Fallback: manually require every file the activation chain needs.
		require_once BNDC_PLUGIN_DIR . 'includes/Database/MigrationContract.php';
		require_once BNDC_PLUGIN_DIR . 'includes/Database/Repository.php';
		require_once BNDC_PLUGIN_DIR . 'includes/Database/DatabaseManager.php';
		require_once BNDC_PLUGIN_DIR . 'includes/Database/MigrationRunner.php';
		require_once BNDC_PLUGIN_DIR . 'includes/Core/Options.php';
		spl_autoload_register( static function ( string $class ): void {
			$prefix = 'BandhanCommunity\\';
			if ( strncmp( $class, $prefix, strlen( $prefix ) ) !== 0 ) return;
			$file = BNDC_PLUGIN_DIR . 'includes/' . str_replace( '\\', '/', substr( $class, strlen( $prefix ) ) ) . '.php';
			if ( file_exists( $file ) ) require_once $file;
		} );
	}

	require_once BNDC_PLUGIN_DIR . 'includes/Core/Activator.php';
	\BandhanCommunity\Core\Activator::activate( (bool) $network_wide );
}

/**
 * Deactivation hook.
 */
function bndc_deactivate(): void {
	$autoloader = BNDC_PLUGIN_DIR . 'vendor/autoload.php';
	if ( file_exists( $autoloader ) ) {
		require_once $autoloader;
	} else {
		spl_autoload_register( static function ( string $class ): void {
			$prefix = 'BandhanCommunity\\';
			if ( strncmp( $class, $prefix, strlen( $prefix ) ) !== 0 ) return;
			$file = BNDC_PLUGIN_DIR . 'includes/' . str_replace( '\\', '/', substr( $class, strlen( $prefix ) ) ) . '.php';
			if ( file_exists( $file ) ) require_once $file;
		} );
	}
	require_once BNDC_PLUGIN_DIR . 'includes/Core/Deactivator.php';
	\BandhanCommunity\Core\Deactivator::deactivate();
}

register_activation_hook( __FILE__,   'bndc_activate' );
register_deactivation_hook( __FILE__, 'bndc_deactivate' );

// Load the plugin after requirements check.
if ( bndc_check_requirements() ) {
	add_action( 'plugins_loaded', 'bndc_load' );
}
