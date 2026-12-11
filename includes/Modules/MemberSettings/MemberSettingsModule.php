<?php
/**
 * Member Settings Module — self-service preferences for the logged-in user.
 *
 * Lets members manage their own notification and privacy preferences, stored
 * as user meta (keys prefixed `bndc_pref_`). Exposes the [bndc_settings] shortcode
 * and adds a "Settings" section to the standalone dashboard sidebar.
 *
 * Other modules can read a preference with bndc_get_user_pref() (see helpers) or
 * the static MemberSettingsModule::get( $user_id ).
 *
 * @package BandhanCommunity\Modules\MemberSettings
 */

declare( strict_types=1 );

namespace BandhanCommunity\Modules\MemberSettings;

defined( 'ABSPATH' ) || exit;

use BandhanCommunity\Core\Loader;
use BandhanCommunity\Core\Module;
use BandhanCommunity\Core\Plugin;

class MemberSettingsModule implements Module {

	private const META_PREFIX = 'bndc_pref_';

	/**
	 * Preference schema: key => [ type, default ]. `type` is 'bool' or an array
	 * of allowed string values (enum).
	 *
	 * @var array<string,array{0:string|array<int,string>,1:mixed}>
	 */
	private const SCHEMA = [
		'email_notifications' => [ 'bool', true ],
		'notify_friends'      => [ 'bool', true ],
		'notify_comments'     => [ 'bool', true ],
		'notify_reactions'    => [ 'bool', true ],
		'notify_groups'       => [ 'bool', true ],
		'notify_messages'     => [ 'bool', true ],
		'notification_sound'  => [ 'bool', true ],
		'default_privacy'     => [ [ 'public', 'friends', 'private' ], 'public' ],
		'profile_visibility'  => [ [ 'everyone', 'members', 'friends' ], 'everyone' ],
		'messages_from'       => [ [ 'everyone', 'friends' ], 'everyone' ],
		'show_online'         => [ 'bool', true ],
	];

	public function __construct( private readonly Plugin $plugin ) {}

	public function get_id(): string {
		return 'member_settings';
	}

	public function register( Loader $loader ): void {
		add_shortcode( 'bndc_settings', [ $this, 'render_shortcode' ] );
		$loader->add_filter( 'bndc_dashboard_sections', $this, 'register_dashboard_section' );

		// Dedicated "Settings" page (Settings → Pages), so it can get a clean
		// canonical URL like /settings/ instead of always falling back to
		// ?section=settings — same pattern as Members/Groups/Messages and
		// Pro's Membership page; see Dashboard::section_page_url().
		$loader->add_filter( 'bndc_community_pages', $this, 'register_community_page' );
	}

	/**
	 * Add the "Settings" item to the dashboard sidebar (appears last).
	 *
	 * @param array<string,array{label:string,icon:string,shortcode:string}> $sections
	 * @return array<string,array{label:string,icon:string,shortcode:string}>
	 */
	public function register_dashboard_section( array $sections ): array {
		$sections['settings'] = [
			'label'     => __( 'Settings', 'bandhan-community' ),
			'icon'      => 'settings',
			'shortcode' => 'bndc_settings',
		];
		return $sections;
	}

	/**
	 * Register a dedicated "Settings" page in Settings → Pages
	 * (`bndc_community_pages()`), so admins can create/assign one there and get
	 * a clean canonical URL for the Settings section instead of always
	 * falling back to ?section=settings. See `Dashboard::section_page_url()`.
	 *
	 * @param array<string,array{title:string,shortcode:string}> $pages
	 * @return array<string,array{title:string,shortcode:string}>
	 */
	public function register_community_page( array $pages ): array {
		$pages['bndc_page_settings'] = [
			'title'     => __( 'Settings', 'bandhan-community' ),
			'shortcode' => '[bndc_settings]',
		];
		return $pages;
	}

	// -------------------------------------------------------------------------
	// REST
	// -------------------------------------------------------------------------

	public function register_rest_routes(): void {
		register_rest_route( BNDC_REST_NS, '/me/settings', [
			[
				'methods'             => \WP_REST_Server::READABLE,
				'callback'            => [ $this, 'rest_get' ],
				'permission_callback' => [ $this, 'rest_require_login' ],
			],
			[
				'methods'             => \WP_REST_Server::CREATABLE,
				'callback'            => [ $this, 'rest_save' ],
				'permission_callback' => [ $this, 'rest_require_login' ],
			],
		] );
	}

	public function rest_get(): \WP_REST_Response {
		return rest_ensure_response( [ 'success' => true, 'data' => self::get( get_current_user_id() ) ] );
	}

	public function rest_save( \WP_REST_Request $request ): \WP_REST_Response {
		$user_id = get_current_user_id();
		$input   = (array) $request->get_json_params();

		foreach ( self::SCHEMA as $key => [ $type, $default ] ) {
			if ( ! array_key_exists( $key, $input ) ) {
				continue;
			}

			if ( 'bool' === $type ) {
				$value = ! empty( $input[ $key ] ) ? 1 : 0;
			} else {
				$candidate = sanitize_key( (string) $input[ $key ] );
				$value     = in_array( $candidate, $type, true ) ? $candidate : $default;
			}

			update_user_meta( $user_id, self::META_PREFIX . $key, $value );
		}

		/**
		 * Fires after a member updates their settings.
		 *
		 * @since 1.7.0
		 * @param int                 $user_id The user ID.
		 * @param array<string,mixed> $input   Raw submitted values.
		 */
		do_action( 'bndc_member_settings_saved', $user_id, $input );

		return rest_ensure_response( [ 'success' => true, 'data' => self::get( $user_id ) ] );
	}

	public function rest_require_login(): bool|\WP_Error {
		if ( ! is_user_logged_in() ) {
			return new \WP_Error( 'bndc_not_logged_in', __( 'You must be logged in.', 'bandhan-community' ), [ 'status' => 401 ] );
		}
		return true;
	}

	// -------------------------------------------------------------------------
	// Read helper
	// -------------------------------------------------------------------------

	/**
	 * Resolve all preferences for a user, applying defaults.
	 *
	 * @return array<string,mixed>
	 */
	public static function get( int $user_id ): array {
		$out = [];
		foreach ( self::SCHEMA as $key => [ $type, $default ] ) {
			$stored = get_user_meta( $user_id, self::META_PREFIX . $key, true );

			if ( '' === $stored || null === $stored ) {
				$out[ $key ] = $default;
				continue;
			}

			$out[ $key ] = 'bool' === $type ? (bool) (int) $stored : (string) $stored;
		}
		return $out;
	}

	// -------------------------------------------------------------------------
	// Shortcode
	// -------------------------------------------------------------------------

	/**
	 * @param array<string,mixed>|string $atts
	 */
	public function render_shortcode( $atts = [] ): string {
		ob_start();
		bndc_get_template( 'settings/settings.php' );
		return (string) ob_get_clean();
	}
}
