<?php
/**
 * Plugin Name:       BuddyCommunity
 * Plugin URI:        https://buddycommunity.io
 * Description:       A modern social community plugin for WordPress — profiles, feeds, groups, messaging and more. BuddyPress-compatible.
 * Version:           1.0.0
 * Requires at least: 6.3
 * Requires PHP:      8.1
 * Author:            BuddyCommunity Team
 * Author URI:        https://buddycommunity.io
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       buddycommunity
 * Domain Path:       /languages
 *
 * @package BuddyCommunity
 */

declare( strict_types=1 );

// Exit if accessed directly.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

// Plugin constants.
define( 'BC_VERSION',      '1.8.0' );
define( 'BC_PLUGIN_FILE',  __FILE__ );
define( 'BC_PLUGIN_DIR',   plugin_dir_path( __FILE__ ) );
define( 'BC_PLUGIN_URL',   plugin_dir_url( __FILE__ ) );
define( 'BC_PLUGIN_BASE',  plugin_basename( __FILE__ ) );
define( 'BC_DB_VERSION',   '1.13.1' );
define( 'BC_REST_NS',      'buddycommunity/v1' );
define( 'BC_MIN_WP',       '6.3' );
define( 'BC_MIN_PHP',      '8.1' );

/**
 * Check environment requirements before loading.
 */
function bc_check_requirements(): bool {
	if ( version_compare( PHP_VERSION, BC_MIN_PHP, '<' ) ) {
		add_action( 'admin_notices', function () {
			printf(
				'<div class="notice notice-error"><p>%s</p></div>',
				esc_html( sprintf(
					/* translators: 1: required PHP version, 2: current PHP version */
					__( 'BuddyCommunity requires PHP %1$s or higher. You are running PHP %2$s.', 'buddycommunity' ),
					BC_MIN_PHP,
					PHP_VERSION
				) )
			);
		} );
		return false;
	}

	if ( version_compare( get_bloginfo( 'version' ), BC_MIN_WP, '<' ) ) {
		add_action( 'admin_notices', function () {
			printf(
				'<div class="notice notice-error"><p>%s</p></div>',
				esc_html( sprintf(
					/* translators: 1: required WP version, 2: current WP version */
					__( 'BuddyCommunity requires WordPress %1$s or higher. You are running %2$s.', 'buddycommunity' ),
					BC_MIN_WP,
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
function bc_load(): void {
	// helpers.php must always be loaded — functions like bc_get_template() are
	// used by shortcodes and templates which run outside the autoloader.
	require_once BC_PLUGIN_DIR . 'includes/helpers.php';

	$autoloader = BC_PLUGIN_DIR . 'vendor/autoload.php';

	if ( file_exists( $autoloader ) ) {
		require_once $autoloader;
	} else {
		// No vendor directory — register a simple PSR-4 autoloader so the plugin
		// works after a manual zip install (without running `composer install`).
		// Production sites should always run `composer install` for full features.
		spl_autoload_register( static function ( string $class ): void {
			$prefix = 'BuddyCommunity\\';
			if ( strncmp( $class, $prefix, strlen( $prefix ) ) !== 0 ) {
				return;
			}
			$relative = substr( $class, strlen( $prefix ) );

			// Admin namespace maps to admin/ directory.
			$admin_prefix = 'Admin\\';
			if ( strncmp( $relative, $admin_prefix, strlen( $admin_prefix ) ) === 0 ) {
				$file = BC_PLUGIN_DIR . 'admin/' . str_replace( '\\', '/', substr( $relative, strlen( $admin_prefix ) ) ) . '.php';
			} else {
				$file = BC_PLUGIN_DIR . 'includes/' . str_replace( '\\', '/', $relative ) . '.php';
			}

			if ( file_exists( $file ) ) {
				require_once $file;
			}
		} );

		add_action( 'admin_notices', static function (): void {
			if ( ! current_user_can( 'manage_options' ) ) return;
			echo '<div class="notice notice-warning is-dismissible"><p>' .
				esc_html__( 'BuddyCommunity: Composer dependencies are not installed. Run `composer install` in the plugin directory for optimal performance.', 'buddycommunity' ) .
				'</p></div>';
		} );
	}

	// Pro modules are now registered by the BuddyCommunity Pro plugin's own
	// ProLoader (buddycommunity-pro/includes/ProLoader.php), which hooks onto
	// bc_register_pro_modules at include time. Nothing to call here.

	// Boot the plugin.
	\BuddyCommunity\Core\Plugin::get_instance()->boot();
}

/**
 * Activation hook.
 */
function bc_activate(): void {
	if ( ! bc_check_requirements() ) {
		deactivate_plugins( BC_PLUGIN_BASE );
		wp_die(
			esc_html__( 'BuddyCommunity cannot be activated. Please check the requirements.', 'buddycommunity' ),
			esc_html__( 'Plugin Activation Error', 'buddycommunity' ),
			[ 'back_link' => true ]
		);
	}

	// Load autoloader first — activation runs before plugins_loaded, so we must
	// bootstrap the class loader manually before touching any namespaced classes.
	require_once BC_PLUGIN_DIR . 'includes/helpers.php';
	$autoloader = BC_PLUGIN_DIR . 'vendor/autoload.php';
	if ( file_exists( $autoloader ) ) {
		require_once $autoloader;
	} else {
		// Fallback: manually require every file the activation chain needs.
		require_once BC_PLUGIN_DIR . 'includes/Database/MigrationContract.php';
		require_once BC_PLUGIN_DIR . 'includes/Database/Repository.php';
		require_once BC_PLUGIN_DIR . 'includes/Database/DatabaseManager.php';
		require_once BC_PLUGIN_DIR . 'includes/Database/MigrationRunner.php';
		require_once BC_PLUGIN_DIR . 'includes/Core/Options.php';
		spl_autoload_register( static function ( string $class ): void {
			$prefix = 'BuddyCommunity\\';
			if ( strncmp( $class, $prefix, strlen( $prefix ) ) !== 0 ) return;
			$file = BC_PLUGIN_DIR . 'includes/' . str_replace( '\\', '/', substr( $class, strlen( $prefix ) ) ) . '.php';
			if ( file_exists( $file ) ) require_once $file;
		} );
	}

	require_once BC_PLUGIN_DIR . 'includes/Core/Activator.php';
	\BuddyCommunity\Core\Activator::activate();
}

/**
 * Deactivation hook.
 */
function bc_deactivate(): void {
	$autoloader = BC_PLUGIN_DIR . 'vendor/autoload.php';
	if ( file_exists( $autoloader ) ) {
		require_once $autoloader;
	} else {
		spl_autoload_register( static function ( string $class ): void {
			$prefix = 'BuddyCommunity\\';
			if ( strncmp( $class, $prefix, strlen( $prefix ) ) !== 0 ) return;
			$file = BC_PLUGIN_DIR . 'includes/' . str_replace( '\\', '/', substr( $class, strlen( $prefix ) ) ) . '.php';
			if ( file_exists( $file ) ) require_once $file;
		} );
	}
	require_once BC_PLUGIN_DIR . 'includes/Core/Deactivator.php';
	\BuddyCommunity\Core\Deactivator::deactivate();
}

register_activation_hook( __FILE__,   'bc_activate' );
register_deactivation_hook( __FILE__, 'bc_deactivate' );

// Load the plugin after requirements check.
if ( bc_check_requirements() ) {
	add_action( 'plugins_loaded', 'bc_load' );
}
