<?php
/**
 * Plugin deactivation handler.
 *
 * @package BandhanCommunity\Core
 */

declare( strict_types=1 );

namespace BandhanCommunity\Core;

defined( 'ABSPATH' ) || exit;

/**
 * Class Deactivator
 *
 * Note: Data is NOT removed on deactivation — only on uninstall (uninstall.php).
 * This prevents accidental data loss when a user temporarily deactivates.
 */
class Deactivator {

	/**
	 * Run on plugin deactivation.
	 */
	public static function deactivate(): void {
		self::clear_cron_events();
		self::flush_rewrite_rules();

		/**
		 * Fires after Bandhan Community has been deactivated.
		 *
		 * @since 1.0.0
		 */
		do_action( 'bndc_deactivated' );
	}

	/**
	 * Remove all scheduled cron events registered by this plugin.
	 */
	private static function clear_cron_events(): void {
		$hooks = [
			'bndc_send_notification_digest',
			'bndc_cleanup_expired_stories',
			'bndc_refresh_trending_hashtags',
			'bndc_cleanup_read_notifications',
			'bndc_publish_scheduled_activities',
			'bndc_event_reminders',
			'bndc_moderation_prune_log',
			'bndc_finish_setup',
		];

		foreach ( $hooks as $hook ) {
			wp_clear_scheduled_hook( $hook );
		}
	}

	/**
	 * Flush rewrite rules so plugin page slugs are removed cleanly.
	 */
	private static function flush_rewrite_rules(): void {
		flush_rewrite_rules();
	}
}
