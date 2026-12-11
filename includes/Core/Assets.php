<?php
/**
 * Assets — enqueues plugin CSS and JavaScript for public and admin pages.
 *
 * @package BandhanCommunity\Core
 */

declare( strict_types=1 );

namespace BandhanCommunity\Core;

defined( 'ABSPATH' ) || exit;

/**
 * Class Assets
 */
class Assets {

	public function __construct(
		private readonly string $plugin_url,
		private readonly string $version
	) {}

	/**
	 * Cache-busting version for a plugin asset: its file modification time when
	 * available (so any edit busts the browser cache), else the plugin version.
	 *
	 * @param string $relative_path Path relative to the plugin root, e.g. 'public/assets/css/bandhan-community.css'.
	 * @return string|int
	 */
	private function asset_version( string $relative_path ) {
		if ( defined( 'BNDC_PLUGIN_DIR' ) ) {
			$file = BNDC_PLUGIN_DIR . ltrim( $relative_path, '/' );
			if ( is_readable( $file ) ) {
				return (string) filemtime( $file );
			}
		}
		return $this->version;
	}

	/**
	 * Enqueue scripts and styles on the public front-end.
	 */
	public function enqueue_public(): void {
		if ( ! $this->is_plugin_page() ) {
			return;
		}

		// Inline SVG sprite (output once in wp_footer so all bndc_icon() calls resolve).
		add_action( 'wp_footer', 'bndc_output_icon_sprite', 1 );

		// Main stylesheet.
		wp_enqueue_style(
			'bandhan-community',
			$this->plugin_url . 'public/assets/css/bandhan-community.css',
			[],
			$this->asset_version( 'public/assets/css/bandhan-community.css' )
		);

		// Admin-configurable brand colour (overrides the --bc-primary tokens).
		$brand_css = $this->brand_inline_css();
		if ( '' !== $brand_css ) {
			wp_add_inline_style( 'bandhan-community', $brand_css );
		}

		/**
		 * Filter whether to enqueue the bundled Inter font (served locally, no third-party request).
		 *
		 * The Pro Typography module sets this to false when the admin has chosen
		 * a different font source, so only one font request is ever made per page.
		 *
		 * @since 1.5.0
		 * @param bool $enqueue Whether to enqueue the Inter stylesheet. Default true.
		 */
		if ( (bool) apply_filters( 'bndc_font_enqueue', true ) ) {
			wp_enqueue_style(
				'bandhan-community-inter',
				$this->plugin_url . 'public/assets/css/inter.css',
				[],
				$this->asset_version( 'public/assets/css/inter.css' )
			);
		}

		// Standalone dashboard shell styles (only when [bndc_dashboard] is present).
		if ( $this->is_dashboard_page() ) {
			wp_enqueue_style(
				'bandhan-community-dashboard',
				$this->plugin_url . 'public/assets/css/dashboard.css',
				[ 'bandhan-community' ],
				$this->asset_version( 'public/assets/css/dashboard.css' )
			);

			// Header dropdowns (messages + notifications) with live badge polling.
			// Only meaningful for logged-in users.
			if ( is_user_logged_in() ) {
				wp_enqueue_script(
					'bandhan-community-header',
					$this->plugin_url . 'public/assets/js/bc-header.js',
					[],
					$this->asset_version( 'public/assets/js/bc-header.js' ),
					[ 'in_footer' => true ]
				);

				wp_localize_script(
					'bandhan-community-header',
					'bndcHeader',
					$this->get_header_data()
				);
			}
		}

		// Theme toggle (light/dark). Standalone, no build step. Enqueued in the
		// footer; the initial theme is applied before paint via the inline head
		// script registered below (print_theme_init) to avoid a flash.
		//
		// Gated by Settings → Appearance → "Theme switcher" — when off, the
		// button is never built (desktop icon or mobile menu row), but
		// print_theme_init() below still applies the configured default mode.
		if ( (bool) get_option( 'bndc_show_theme_toggle', true ) ) {
			wp_enqueue_script(
				'bandhan-community-theme',
				$this->plugin_url . 'public/assets/js/theme-toggle.js',
				[],
				$this->asset_version( 'public/assets/js/theme-toggle.js' ),
				[ 'in_footer' => true ]
			);

			// Default colour mode (light | dark | device) for the toggle script.
			wp_localize_script(
				'bandhan-community-theme',
				'bndcTheme',
				[ 'mode' => $this->theme_mode() ]
			);
		}

		// Main public bundle. Vite (with @vitejs/plugin-legacy) emits this as an
		// ES module — it uses `import.meta` / `export` syntax — so it MUST be
		// served with type="module". Loading it as a classic <script> throws a
		// SyntaxError in the browser and prevents Alpine.js (and therefore the
		// feed composer, members directory, and groups list) from running at all.
		// The type="module" attribute is added in filter_script_tag().
		wp_enqueue_script(
			'bandhan-community',
			$this->plugin_url . 'public/assets/js/bandhan-community.js',
			[],
			$this->asset_version( 'public/assets/js/bandhan-community.js' ),
			[ 'in_footer' => true ]
		);

		// Pass data to JS. This prints a classic inline script *before* the
		// module tag, so window.bndcData is available inside the module bundle.
		wp_localize_script(
			'bandhan-community',
			'bndcData',
			$this->get_js_data()
		);

		// REST URL builder — see the method for why string concatenation is not
		// safe here. Printed before the module tag so every inline Alpine
		// component can rely on it.
		wp_add_inline_script( 'bandhan-community', $this->rest_url_helper_js(), 'before' );

		// Legacy fallback (nomodule) for browsers without ES-module support.
		// polyfills-legacy.js bundles the SystemJS loader; the SystemJS-format
		// legacy app is then bootstrapped via System.import() in filter_script_tag().
		wp_enqueue_script(
			'bandhan-community-polyfills',
			$this->plugin_url . 'public/assets/js/polyfills-legacy.js',
			[],
			$this->asset_version( 'public/assets/js/polyfills-legacy.js' ),
			[ 'in_footer' => true ]
		);

		// Add the module / nomodule attributes to the correct script tags.
		add_filter( 'script_loader_tag', [ $this, 'filter_script_tag' ], 10, 2 );
	}

	/**
	 * JavaScript helper for building REST URLs.
	 *
	 * rest_url() returns a different shape depending on the site's permalink
	 * settings:
	 *
	 *   pretty  https://example.com/wp-json/bandhan-community/v1
	 *   plain   https://example.com/index.php?rest_route=/bandhan-community/v1
	 *
	 * Client code used to build requests as `${restUrl}/groups?per_page=20`.
	 * On pretty permalinks that is correct. On plain permalinks it produces
	 *
	 *   index.php?rest_route=/bandhan-community/v1/groups?per_page=20
	 *
	 * and since a query string is split on "&" and not on "?", the whole tail
	 * becomes part of the rest_route value. WordPress then looks for a route
	 * literally named "groups?per_page=20", finds nothing, and returns 404 —
	 * so every list in the plugin silently failed to load on any site whose
	 * permalinks were left on the default Plain setting.
	 *
	 * bndcRest() joins the path and picks the right separator for the query.
	 */
	private function rest_url_helper_js(): string {
		return <<<'JS'
window.bndcRest = function ( base, path, query ) {
	var url = String( base || '' ).replace( /\/+$/, '' );

	if ( path ) {
		url += '/' + String( path ).replace( /^\/+/, '' );
	}

	var qs = '';
	if ( query instanceof URLSearchParams ) {
		qs = query.toString();
	} else if ( query && typeof query === 'object' ) {
		qs = new URLSearchParams( query ).toString();
	} else if ( query ) {
		qs = String( query ).replace( /^[?&]+/, '' );
	}

	if ( ! qs ) {
		return url;
	}

	// The separator is the whole point: a plain-permalink base already
	// carries "?rest_route=", so a second "?" would be swallowed into that
	// parameter's value instead of starting the query string.
	return url + ( url.indexOf( '?' ) === -1 ? '?' : '&' ) + qs;
};
JS;
	}

	/**
	 * Print a tiny inline script in <head> that sets the colour theme on the
	 * <html> element before the page paints, preventing a flash of the wrong
	 * theme. Reads the saved choice from localStorage, otherwise leaves it to
	 * the CSS prefers-color-scheme default.
	 */
	public function print_theme_init(): void {
		if ( ! $this->is_plugin_page() ) {
			return;
		}
		$mode = wp_json_encode( $this->theme_mode() );
		$js = "(function(){try{var t=localStorage.getItem('bc-theme');var d=" . $mode . ";if(t==='dark'||t==='light'){document.documentElement.setAttribute('data-theme',t);}else if(!t&&(d==='dark'||d==='light')){document.documentElement.setAttribute('data-theme',d);}}catch(e){}})();";
		wp_print_inline_script_tag( $js );
		?>
		<?php
	}

	/**
	 * The configured default colour mode (light | dark | device).
	 */
	private function theme_mode(): string {
		$mode = (string) get_option( 'bndc_theme_mode', 'device' );
		return in_array( $mode, [ 'light', 'dark', 'device' ], true ) ? $mode : 'device';
	}

	/**
	 * Build inline CSS that overrides the brand (--bc-primary*) tokens from the
	 * admin-configured brand colour, deriving light/dark shades automatically.
	 */
	private function brand_inline_css(): string {
		$hex = sanitize_hex_color( (string) get_option( 'bndc_brand_color', '#4F46E5' ) );
		if ( ! $hex ) {
			return '';
		}

		$dark   = $this->shift_color( $hex, -28 );
		$light  = $this->shift_color( $hex, 40 );
		$light2 = $this->shift_color( $hex, 70 );
		$rgb    = $this->hex_to_rgb( $hex );
		$faint_l = sprintf( 'rgba(%d,%d,%d,.12)', $rgb[0], $rgb[1], $rgb[2] );
		$faint_d = sprintf( 'rgba(%d,%d,%d,.20)', $rgb[0], $rgb[1], $rgb[2] );

		$light_tokens = sprintf(
			'--bc-primary:%1$s;--bc-primary-dark:%2$s;--bc-primary-light:%3$s;--bc-primary-faint:%4$s;--bc-accent:%1$s;',
			$hex,
			$dark,
			$light,
			$faint_l
		);
		$dark_tokens = sprintf(
			'--bc-primary:%1$s;--bc-primary-dark:%2$s;--bc-primary-light:%3$s;--bc-primary-faint:%4$s;--bc-accent:%1$s;',
			$light,
			$hex,
			$light2,
			$faint_d
		);

		return sprintf(
			':root,html[data-theme="light"]{%1$s}html[data-theme="dark"]{%2$s}@media(prefers-color-scheme:dark){:root:not([data-theme="light"]){%2$s}}',
			$light_tokens,
			$dark_tokens
		);
	}

	/**
	 * Convert a hex colour to an [r, g, b] array.
	 *
	 * @return array{0:int,1:int,2:int}
	 */
	private function hex_to_rgb( string $hex ): array {
		$hex = ltrim( $hex, '#' );
		if ( 3 === strlen( $hex ) ) {
			$hex = $hex[0] . $hex[0] . $hex[1] . $hex[1] . $hex[2] . $hex[2];
		}
		return [
			(int) hexdec( substr( $hex, 0, 2 ) ),
			(int) hexdec( substr( $hex, 2, 2 ) ),
			(int) hexdec( substr( $hex, 4, 2 ) ),
		];
	}

	/**
	 * Lighten (positive) or darken (negative) a hex colour by $amount (0-255).
	 */
	private function shift_color( string $hex, int $amount ): string {
		[ $r, $g, $b ] = $this->hex_to_rgb( $hex );
		$r = max( 0, min( 255, $r + $amount ) );
		$g = max( 0, min( 255, $g + $amount ) );
		$b = max( 0, min( 255, $b + $amount ) );
		return sprintf( '#%02x%02x%02x', $r, $g, $b );
	}

	/**
	 * Add module / nomodule attributes so the Vite bundles load correctly.
	 *
	 * - The modern bundle is an ES module → type="module".
	 * - The legacy bundle is SystemJS format → loaded via System.import() inside
	 *   a nomodule script, right after the (nomodule) polyfills.
	 *
	 * @param string $tag    The complete <script> tag for the enqueued script.
	 * @param string $handle The registered script handle.
	 */
	public function filter_script_tag( string $tag, string $handle ): string {
		// Both the public ('bandhan-community') and admin ('bandhan-community-admin')
		// bundles are Vite ES modules and MUST be served with type="module" —
		// otherwise the browser throws on `import.meta`/`export` and the whole
		// script (settings save, bulk actions, moderation actions) never runs.
		if ( in_array( $handle, [ 'bandhan-community', 'bandhan-community-admin', 'bndc-emoji-picker' ], true ) ) {
			// Drop any pre-existing type attribute, then mark as an ES module.
			$tag = preg_replace( '/\stype=([\'"])[^\'"]*\1/', '', $tag );
			return str_replace( '<script ', '<script type="module" ', $tag );
		}

		if ( 'bandhan-community-polyfills' === $handle ) {
			$tag    = str_replace( '<script ', '<script nomodule ', $tag );
			$legacy = $this->plugin_url . 'public/assets/js/bandhan-community-legacy.js';
			$tag   .= sprintf(
				'<script nomodule>System.import(%s)</script>' . "\n",
				wp_json_encode( esc_url_raw( $legacy ) )
			);
		}

		return $tag;
	}

	/**
	 * Enqueue scripts and styles in the WordPress admin.
	 *
	 * @param string $hook_suffix Current admin page hook suffix.
	 */
	public function enqueue_admin( string $hook_suffix ): void {
		if ( ! $this->is_plugin_admin_page( $hook_suffix ) ) {
			return;
		}

		// Inject the SVG sprite so bndc_icon() <use> references resolve in admin views.
		add_action( 'admin_footer', 'bndc_output_icon_sprite', 1 );

		wp_enqueue_style(
			'bandhan-community-admin',
			$this->plugin_url . 'admin/assets/css/admin.css',
			[],
			$this->asset_version( 'admin/assets/css/admin.css' )
		);

		wp_enqueue_script(
			'bandhan-community-admin',
			$this->plugin_url . 'admin/assets/js/admin.js',
			[ 'jquery', 'wp-api-fetch' ],
			$this->asset_version( 'admin/assets/js/admin.js' ),
			[ 'in_footer' => true ]
		);

		wp_localize_script(
			'bandhan-community-admin',
			'bndcAdminData',
			[
				// REST cookie auth requires the 'wp_rest' nonce in the X-WP-Nonce
				// header — the admin JS sends bndcAdminData.nonce there.
				'nonce'   => wp_create_nonce( 'wp_rest' ),
				'restUrl' => esc_url_raw( rest_url( BNDC_REST_NS ) ),
				'i18n'    => $this->get_admin_i18n(),
			]
		);

		// admin.js is a Vite ES module → it must be tagged type="module" or the
		// browser throws "Cannot use 'import.meta' outside a module". The filter
		// is also registered on the public side; add it here for admin screens.
		add_filter( 'script_loader_tag', [ $this, 'filter_script_tag' ], 10, 2 );
	}

	/**
	 * Data passed to the public JavaScript bundle.
	 *
	 * @return array<string, mixed>
	 */
	private function get_js_data(): array {
		return [
			'restUrl'   => esc_url_raw( rest_url( BNDC_REST_NS ) ),
			'nonce'     => wp_create_nonce( 'wp_rest' ),
			'userId'    => get_current_user_id(),
			'isLoggedIn'=> is_user_logged_in(),
			'version'   => BNDC_VERSION,
			// Live-notification cadence. Passed as data rather than compiled in,
			// so changing the setting takes effect without rebuilding the bundle.
			'notifLive'         => bndc_notif_live_enabled(),
			'notifLiveInterval' => bndc_notif_live_interval(),
			'i18n'      => $this->get_public_i18n(),
		];
	}

	/**
	 * Data passed to the header dropdowns script (messages + notifications).
	 *
	 * @return array<string, mixed>
	 */
	private function get_header_data(): array {
		$feed_base = (int) get_option( 'bndc_page_feed' )
			? (string) get_permalink( (int) get_option( 'bndc_page_feed' ) )
			: home_url( '/' );

		$messages_page      = (int) get_option( 'bndc_page_messages' );
		$notifications_page = (int) get_option( 'bndc_page_notifications' );

		$messages_url      = $messages_page ? (string) get_permalink( $messages_page ) : add_query_arg( 'section', 'messages', $feed_base );
		$notifications_url = $notifications_page ? (string) get_permalink( $notifications_page ) : add_query_arg( 'section', 'notifications', $feed_base );

		/**
		 * Filter how often (ms) the header badges poll for new activity.
		 *
		 * @since 1.2.0
		 * @param int $interval Default 30000 (30 seconds).
		 */
		// Default now follows the Live updates setting rather than a fixed 30s.
		// With live updates off it falls back to the previous 30s, so a site
		// that turns the feature off keeps exactly its old cadence. The filter
		// still wins, so any existing override is untouched.
		$default_interval = bndc_notif_live_enabled() ? bndc_notif_live_interval() * 1000 : 30000;
		$interval         = (int) apply_filters( 'bndc_header_poll_interval', $default_interval );

		return [
			'restUrl'          => esc_url_raw( rest_url( BNDC_REST_NS ) ),
			'nonce'            => wp_create_nonce( 'wp_rest' ),
			'pollInterval'     => $interval,
			// Flattened to a type list rather than category names: the client
			// receives a notification's type, and resolving the category in JS
			// would mean shipping a second copy of the map that could drift.
			'toastTypes'       => bndc_notif_toast_types(),
			'messagesUrl'      => esc_url_raw( $messages_url ),
			'notificationsUrl' => esc_url_raw( $notifications_url ),
			// Whether to play a sound when a new notification/message arrives.
			'soundEnabled'     => $this->notification_sound_enabled(),
			'i18n'             => [
				'now' => __( 'just now', 'bandhan-community' ),
			],
		];
	}

	/**
	 * Effective notification-sound setting for the current user:
	 * admin site-wide switch AND (when admins allow member control) the member's
	 * own preference. Defaults to on.
	 */
	private function notification_sound_enabled(): bool {
		if ( ! (bool) get_option( 'bndc_notification_sound', true ) ) {
			return false; // Site-wide off.
		}

		// If admins let members control it, honour the member's preference.
		if ( (bool) get_option( 'bndc_sound_member_control', true ) && is_user_logged_in() ) {
			$prefs = \BandhanCommunity\Modules\MemberSettings\MemberSettingsModule::get( get_current_user_id() );
			return ! empty( $prefs['notification_sound'] );
		}

		return true;
	}

	/**
	 * Internationalisation strings for the public JS bundle.
	 *
	 * @return array<string, string>
	 */
	private function get_public_i18n(): array {
		return [
			'loading'         => __( 'Loading…', 'bandhan-community' ),
			'error'           => __( 'Something went wrong. Please try again.', 'bandhan-community' ),
			'post_placeholder'=> __( "What's on your mind?", 'bandhan-community' ),
			'post_success'    => __( 'Post published!', 'bandhan-community' ),
			'confirm_delete'  => __( 'Are you sure you want to delete this?', 'bandhan-community' ),
			'report_sent'     => __( 'Report submitted. Thank you.', 'bandhan-community' ),
			'friend_sent'     => __( 'Friend request sent!', 'bandhan-community' ),
			'friend_accepted' => __( 'Friend request accepted!', 'bandhan-community' ),
		];
	}

	/**
	 * Internationalisation strings for the admin JS bundle.
	 *
	 * @return array<string, string>
	 */
	private function get_admin_i18n(): array {
		return [
			'saved'  => __( 'Settings saved.', 'bandhan-community' ),
			'error'  => __( 'An error occurred. Please try again.', 'bandhan-community' ),
			'confirm'=> __( 'Are you sure?', 'bandhan-community' ),
		];
	}

	/**
	 * Check if the current page needs Bandhan Community assets.
	 *
	 * Returns true when:
	 * - The page is wrapped in the standalone app shell (Dashboard::is_standalone_request()
	 *   — already dynamic: it recognises every shortcode registered via
	 *   bndc_dashboard_sections, core or Pro, e.g. Membership/Events).
	 * - Any of the registered community page IDs (bndc_community_pages()) is the current page.
	 * - The bndc_member/bndc_group rewrite vars are present (profile/group pages).
	 * - The current post content contains a Bandhan Community shortcode.
	 *
	 * The page-ID and shortcode checks below are a legacy fallback for pages
	 * that Dashboard::is_standalone_request() wouldn't already catch (e.g. a
	 * page whose content was hand-edited to remove the shortcode, or a
	 * login/register shortcode dropped on an arbitrary page) — kept dynamic
	 * (sourced from bndc_community_pages() / Dashboard::sections()) rather than
	 * a hardcoded list, specifically so a module's new page/shortcode (like
	 * Membership's) doesn't silently fail to load assets the way it used to.
	 */
	private function is_plugin_page(): bool {
		if ( Dashboard::is_standalone_request() ) {
			return true;
		}

		// Registered page IDs — same catalogue Settings → Pages uses.
		$page_ids = array_filter( array_map( 'intval', array_map( 'get_option', array_keys( bndc_community_pages() ) ) ) );

		if ( $page_ids && is_page( $page_ids ) ) {
			return true;
		}

		// Profile rewrite URL (/members/{username}/).
		if ( get_query_var( 'bndc_member' ) ) {
			return true;
		}

		// Single group rewrite URL (/groups/{slug}/).
		if ( get_query_var( 'bndc_group' ) ) {
			return true;
		}

		// Shortcode anywhere in the current post: the dashboard's own section
		// shortcodes (dynamic, includes Pro-registered ones) plus the handful
		// that aren't dashboard sections.
		global $post;
		if ( $post && is_a( $post, 'WP_Post' ) ) {
			$bndc_shortcodes = array_merge(
				[ 'bndc_dashboard', 'bndc_profile', 'bndc_notification_bell', 'bndc_login', 'bndc_register' ],
				wp_list_pluck( Dashboard::sections(), 'shortcode' )
			);
			foreach ( $bndc_shortcodes as $sc ) {
				if ( $sc && has_shortcode( $post->post_content, $sc ) ) {
					return true;
				}
			}

			// Any Bandhan Community Gutenberg block (bandhan-community/feed,
			// bandhan-community/groups, …) anywhere in the current post. A block
			// leaves `<!-- wp:bandhan-community/... -->` markup in post_content,
			// not the shortcode text has_shortcode() looks for above, so
			// without this check every block-only page would render with no
			// CSS/JS at all. Checked as a namespace prefix (rather than
			// looping has_block() per registered block name) so new blocks
			// added later don't need a matching update here.
			if ( str_contains( (string) $post->post_content, '<!-- wp:bandhan-community/' ) ) {
				return true;
			}
		}

		/**
		 * Allow third-party code to force-load Bandhan Community assets.
		 *
		 * @since 1.0.0
		 * @param bool $load Whether to load assets on the current page.
		 */
		return (bool) apply_filters( 'bndc_load_assets', false );
	}

	/**
	 * Whether the current page renders the standalone dashboard shell.
	 */
	private function is_dashboard_page(): bool {
		// Any standalone plugin page (dashboard, section pages, profile, group).
		if ( Dashboard::is_standalone_request() ) {
			return true;
		}
		global $post;
		if ( $post instanceof \WP_Post && has_shortcode( $post->post_content, 'bndc_dashboard' ) ) {
			return true;
		}
		return (bool) apply_filters( 'bndc_is_dashboard_page', false );
	}

	/**
	 * Check if the current admin page belongs to Bandhan Community.
	 *
	 * @param string $hook_suffix Current admin hook.
	 */
	private function is_plugin_admin_page( string $hook_suffix ): bool {
		// Pages under our top-level menu get a hook suffix containing the menu
		// slug: "toplevel_page_bandhan-community", "bandhan_community_page_bndc-import".
		//
		// Hidden pages do not. A page registered with add_submenu_page( '', … )
		// — the setup wizard — gets "admin_page_bndc-setup", which matches
		// neither the slug nor its parent, so it was loading with no styles at
		// all. Match the bc- page prefix too, mirroring Admin::is_bndc_screen().
		return str_contains( $hook_suffix, 'bandhan-community' )
			|| str_contains( $hook_suffix, '_page_bndc-' );
	}
}
