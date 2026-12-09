<?php
/**
 * Plugin activation handler — creates database tables and sets defaults.
 *
 * @package BandhanCommunity\Core
 */

declare( strict_types=1 );

namespace BandhanCommunity\Core;

use BandhanCommunity\Database\MigrationRunner;

/**
 * Class Activator
 */
class Activator {

	/**
	 * Run on plugin activation.
	 *
	 * @param bool $network_wide Whether activated network-wide on Multisite.
	 */
	public static function activate( bool $network_wide = false ): void {
		if ( is_multisite() && $network_wide ) {
			self::activate_network();
			return;
		}

		self::activate_single();
	}

	/**
	 * Activate for a single site.
	 */
	private static function activate_single(): void {
		self::run_migrations();
		self::set_default_options();
		self::schedule_cron_events();
		self::create_plugin_pages();
		self::set_activation_flag();

		/**
		 * Fires after Bandhan Community has been activated on a single site.
		 *
		 * @since 1.0.0
		 */
		do_action( 'bc_activated' );
	}

	/**
	 * Activate for every site in a Multisite network.
	 */
	private static function activate_network(): void {
		$sites = get_sites( [ 'fields' => 'ids', 'number' => 0 ] );

		foreach ( $sites as $site_id ) {
			switch_to_blog( (int) $site_id );
			self::activate_single();
			restore_current_blog();
		}
	}

	/**
	 * Run all pending database migrations.
	 */
	private static function run_migrations(): void {
		require_once BC_PLUGIN_DIR . 'includes/Database/MigrationRunner.php';
		( new MigrationRunner() )->run();
	}

	/**
	 * Insert default plugin options (only if they don't already exist).
	 */
	private static function set_default_options(): void {
		$defaults = [
			// General.
			'bc_version'                  => BC_VERSION,
			'bc_db_version'               => BC_DB_VERSION,
			'bc_remove_data_on_uninstall' => false,

			// Feed.
			'bc_feed_posts_per_page'      => 20,
			'bc_allow_video_uploads'      => false, // Pro.
			'bc_max_post_length'          => 5000,
			'bc_allow_gif_uploads'        => true,

			// Profile.
			'bc_avatar_max_size_kb'       => 2048,
			'bc_default_privacy'          => 'public',

			// Groups.
			'bc_free_group_limit'         => 0,

			// Moderation.
			'bc_profanity_filter_enabled' => true,
			'bc_profanity_list'           => [],

			// Notifications.
			'bc_email_notifications'      => true,

			// Engagement.
			'bc_registration_redirect'    => '',
			'bc_enable_gamification'      => true,

			// Auth (login / register popup).
			'bc_auth_login_wall'          => true,
			'bc_auth_require_approval'    => true,
			'bc_auth_redirect'            => '',
		];

		foreach ( $defaults as $key => $value ) {
			add_option( $key, $value );
		}
	}

	/**
	 * Schedule recurring WP-Cron events.
	 */
	private static function schedule_cron_events(): void {
		if ( ! wp_next_scheduled( 'bc_send_notification_digest' ) ) {
			wp_schedule_event( time(), 'daily', 'bc_send_notification_digest' );
		}

		if ( ! wp_next_scheduled( 'bc_cleanup_expired_stories' ) ) {
			wp_schedule_event( time(), 'hourly', 'bc_cleanup_expired_stories' );
		}

		if ( ! wp_next_scheduled( 'bc_refresh_trending_hashtags' ) ) {
			wp_schedule_event( time(), 'twicedaily', 'bc_refresh_trending_hashtags' );
		}
	}

	/**
	 * Create required WordPress pages (feed, profile, groups, messages).
	 */
	private static function create_plugin_pages(): void {
		$pages = [
			'bc_page_feed'     => [
				'title'   => __( 'Community Feed', 'bandhan-community' ),
				'slug'    => 'community',
				'content' => '[bc_feed]',
			],
			'bc_page_members'  => [
				'title'   => __( 'Members', 'bandhan-community' ),
				'slug'    => 'members',
				'content' => '[bc_members]',
			],
			'bc_page_groups'   => [
				'title'   => __( 'Groups', 'bandhan-community' ),
				'slug'    => 'groups',
				'content' => '[bc_groups]',
			],
			'bc_page_messages' => [
				'title'   => __( 'Messages', 'bandhan-community' ),
				'slug'    => 'messages',
				'content' => '[bc_messages]',
			],
		];

		foreach ( $pages as $option_key => $page_data ) {
			// Skip if page was already created.
			if ( get_option( $option_key ) ) {
				continue;
			}

			$page_id = wp_insert_post( [
				'post_title'   => $page_data['title'],
				'post_name'    => $page_data['slug'],
				'post_content' => $page_data['content'],
				'post_status'  => 'publish',
				'post_type'    => 'page',
				'post_author'  => get_current_user_id(),
			] );

			if ( $page_id && ! is_wp_error( $page_id ) ) {
				update_option( $option_key, $page_id );
			}
		}
	}

	/**
	 * Set a transient flag so the plugin can show a welcome notice.
	 */
	private static function set_activation_flag(): void {
		set_transient( 'bc_show_welcome_notice', true, HOUR_IN_SECONDS );

		// The modules add their rewrite rules on `init`, which has not run
		// yet during activation, so flushing here would save rules without
		// /members/ and /groups/ (and Deactivator removed them). Ask the
		// next request to flush instead, once the rules are registered:
		// see Plugin::maybe_flush_rewrite_rules().
		update_option( 'bc_flush_rewrite_rules', 1 );

		// Consumed once by SetupWizard::maybe_redirect(). Short-lived on
		// purpose: if the admin never loads a page after activating, the
		// wizard should not ambush them an hour later.
		set_transient( \BandhanCommunity\Setup\SetupWizard::REDIRECT_TRANSIENT, true, 60 );
	}
}
