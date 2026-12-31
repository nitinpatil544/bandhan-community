<?php
/**
 * Runs when the plugin is deleted (not deactivated).
 *
 * @package Bandhan Community
 */

declare( strict_types=1 );

// Exit if accessed directly or not called by WordPress.
if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}

// Only remove data when the admin has explicitly opted in via
// Settings → Advanced → "Remove data on uninstall". Check this before touching
// any data — demo cleanup included — because removing demo data can also remove
// member-authored comments on demo posts and values stored in demo-created
// profile fields.
if ( ! get_option( 'bndc_remove_data_on_uninstall', false ) ) {
	return;
}

global $wpdb;

// -----------------------------------------------------------------------
// Clean up demo data first, while the plugin tables it references still
// exist. DemoDataManager::uninstall() removes demo accounts and content.
// -----------------------------------------------------------------------
// helpers.php defines bndc_uninstall_table_list() (the single source of truth
// for the table-drop list below) plus bndc_is_pro()/bndc_demo_data_categories();
// require it directly rather than relying on Composer's file-autoload, since
// the manual PSR-4 fallback below only autoloads classes, not this file.
require_once __DIR__ . '/includes/helpers.php';

$bndc_autoloader = __DIR__ . '/vendor/autoload.php';
if ( file_exists( $bndc_autoloader ) ) {
	require_once $bndc_autoloader;
} else {
	// Manual install without `composer install` — register a minimal PSR-4
	// autoloader, matching the fallback used in the main plugin file.
	spl_autoload_register( static function ( string $class ): void {
		$prefix = 'BandhanCommunity\\';
		if ( strncmp( $class, $prefix, strlen( $prefix ) ) !== 0 ) {
			return;
		}
		$file = __DIR__ . '/includes/' . str_replace( '\\', '/', substr( $class, strlen( $prefix ) ) ) . '.php';
		if ( file_exists( $file ) ) {
			require_once $file;
		}
	} );
}

if ( class_exists( \BandhanCommunity\Core\DemoData\DemoDataManager::class )
	&& get_option( \BandhanCommunity\Core\DemoData\DemoDataManager::OPTION_STATE )
) {
	( new \BandhanCommunity\Core\DemoData\DemoDataManager() )->uninstall();
}

// Tables to drop — single source of truth is bndc_uninstall_table_list() in
// includes/helpers.php, kept in sync with every migration in
// includes/Database/Migrations/. tools/verify-uninstall-tables.php can check
// this list against the live database at any time without deleting anything.
$bndc_tables = bndc_uninstall_table_list();

foreach ( $bndc_tables as $bndc_table ) {
	// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
	$wpdb->query( "DROP TABLE IF EXISTS {$wpdb->prefix}{$bndc_table}" );
}

// Remove all plugin options.
$wpdb->query( $wpdb->prepare( "DELETE FROM {$wpdb->options} WHERE option_name LIKE %s", $wpdb->esc_like( 'bndc_' ) . '%' ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery

// Remove the plugin's cached transients and widget settings as well.
foreach ( [ '_transient_bndc_', '_transient_timeout_bndc_', '_site_transient_bndc_', '_site_transient_timeout_bndc_', 'widget_bndc_' ] as $bndc_prefix ) {
	$wpdb->query( $wpdb->prepare( "DELETE FROM {$wpdb->options} WHERE option_name LIKE %s", $wpdb->esc_like( $bndc_prefix ) . '%' ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
}
unset( $bndc_prefix );

// Remove user meta added by the plugin.
$wpdb->query( $wpdb->prepare( "DELETE FROM {$wpdb->usermeta} WHERE meta_key LIKE %s", $wpdb->esc_like( 'bndc_' ) . '%' ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery

// Clear scheduled cron events.
$bndc_cron_hooks = [
	'bndc_send_notification_digest',
	'bndc_cleanup_expired_stories',
	'bndc_refresh_trending_hashtags',
	'bndc_cleanup_read_notifications',
	'bndc_publish_scheduled_activities',
	'bndc_event_reminders',
	'bndc_moderation_prune_log',
	'bndc_finish_setup',
];

foreach ( $bndc_cron_hooks as $bndc_hook ) {
	$bndc_timestamp = wp_next_scheduled( $bndc_hook );
	if ( $bndc_timestamp ) {
		wp_unschedule_event( $bndc_timestamp, $bndc_hook );
	}
}

// Clear any cached data.
wp_cache_flush();
