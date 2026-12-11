<?php
/**
 * Auth module — styled login / register popup + optional login wall.
 *
 * Provides a self-contained, theme-independent authentication experience that
 * matches the Bandhan Community dashboard:
 *
 *  - A login / register popup (Alpine.js modal) injected on the community pages.
 *  - An optional "login wall": logged-out visitors are shown the auth screen
 *    instead of the community content (controlled by the `bndc_auth_login_wall`
 *    option / filter).
 *  - AJAX handlers for login (wp_signon) and self-registration (wp_create_user)
 *    that work over admin-ajax with nonce protection.
 *
 * @package BandhanCommunity\Modules\Auth
 */

declare( strict_types=1 );

namespace BandhanCommunity\Modules\Auth;

defined( 'ABSPATH' ) || exit;

use BandhanCommunity\Core\Dashboard;
use BandhanCommunity\Email\EmailTemplate;
use BandhanCommunity\Core\Loader;
use BandhanCommunity\Core\Module;
use BandhanCommunity\Core\Plugin;

/**
 * Class AuthModule
 */
final class AuthModule implements Module {

	/**
	 * Nonce action / AJAX namespace.
	 */
	private const NONCE = 'bndc_auth';

	/**
	 * User meta key that stores the approval status.
	 */
	public const STATUS_META = 'bndc_auth_status';

	/**
	 * Status values.
	 */
	public const STATUS_PENDING  = 'pending';
	public const STATUS_APPROVED = 'approved';
	public const STATUS_REJECTED = 'rejected';

	/**
	 * The plugin instance (kept for parity with other modules).
	 *
	 * @var Plugin
	 */
	private Plugin $plugin;

	/**
	 * Guards render_modal() against printing the popup markup more than once
	 * per request. Needed now that the modal can reach the page three
	 * different ways on the same request — the automatic wp_footer inject
	 * (render_modal_in_footer()), the [bndc_login]/[bndc_register] shortcodes,
	 * and the bandhan-community/login + bandhan-community/register blocks — any
	 * combination of which could otherwise fire on one page (e.g. a Login
	 * block dropped onto a community page that already auto-injects the
	 * modal in its footer), producing two elements with the same ID/Alpine
	 * scope and breaking both.
	 *
	 * @var array<string,bool>
	 */
	private array $modal_rendered = [ 'popup' => false, 'wall' => false ];

	/**
	 * Constructor.
	 *
	 * @param Plugin $plugin The plugin instance.
	 */
	public function __construct( Plugin $plugin ) {
		$this->plugin = $plugin;
	}

	/**
	 * Unique module identifier.
	 */
	public function get_id(): string {
		return 'auth';
	}

	/**
	 * Register all WordPress hooks for this module.
	 *
	 * @param Loader $loader The hook loader.
	 */
	public function register( Loader $loader ): void {
		// AJAX endpoints (logged-out visitors → the *_nopriv_* variants).
		$loader->add_action( 'wp_ajax_nopriv_bndc_login',    $this, 'ajax_login' );
		$loader->add_action( 'wp_ajax_bndc_login',           $this, 'ajax_login' );
		$loader->add_action( 'wp_ajax_nopriv_bndc_register', $this, 'ajax_register' );
		$loader->add_action( 'wp_ajax_bndc_register',        $this, 'ajax_register' );

		// Front-end assets for the popup (only on community pages, logged out).
		$loader->add_action( 'wp_enqueue_scripts', $this, 'enqueue', 20 );

		// Inject the modal markup into the footer of community pages.
		$loader->add_action( 'wp_footer', $this, 'render_modal_in_footer', 20 );

		// Login wall — swap the whole page for the auth screen when logged out.
		// Priority 100 runs *after* Dashboard's standalone template (99) so we
		// can override it for guests.
		$loader->add_filter( 'template_include', $this, 'maybe_login_wall', 100 );

		// Register shortcodes for embedding the forms on a normal page too.
		add_shortcode( 'bndc_login', [ $this, 'render_login_shortcode' ] );
		add_shortcode( 'bndc_register', [ $this, 'render_register_shortcode' ] );

		// Block login for users who are still awaiting approval (or rejected).
		// Runs for both the popup (wp_signon) and the default wp-login.php form.
		$loader->add_filter( 'wp_authenticate_user', $this, 'block_unapproved_login' );

		// Admin actions: approve / reject a pending member.
		$loader->add_action( 'admin_post_bndc_approve_user', $this, 'handle_approve_user' );
		$loader->add_action( 'admin_post_bndc_reject_user', $this, 'handle_reject_user' );

		// Globally exclude pending/rejected users from every WP_User_Query on
		// the frontend — covers get_users(), member lists, search, suggestions,
		// group invite candidates, @mention search, and any future query.
		// The admin panel is exempted so the Members approval screen still works.
		add_action( 'pre_get_users', [ $this, 'exclude_unapproved_from_user_queries' ] );

		// Optional: redirect WordPress + theme login/register links to the
		// community auth screen (Settings → Users & Groups → "Community login
		// pages"). The filters retarget every wp_login_url()/wp_registration_url()
		// call site (theme links, comment forms, meta widget, …); the
		// login_init redirect catches anyone hitting wp-login.php directly.
		$loader->add_filter( 'login_url', $this, 'filter_login_url', 10, 2 );
		$loader->add_filter( 'register_url', $this, 'filter_register_url', 10, 1 );
		$loader->add_action( 'login_init', $this, 'maybe_redirect_wp_login' );
	}

	/**
	 * No REST routes for this module (auth runs over admin-ajax).
	 */
	public function register_rest_routes(): void {}

	// -------------------------------------------------------------------------
	// Settings helpers
	// -------------------------------------------------------------------------

	/**
	 * Whether the login wall is enabled (guests are blocked from the community).
	 */
	public static function login_wall_enabled(): bool {
		$enabled = (bool) get_option( 'bndc_auth_login_wall', true );

		/**
		 * Filter whether the login wall blocks logged-out visitors.
		 *
		 * @since 1.2.0
		 * @param bool $enabled Default from the bndc_auth_login_wall option.
		 */
		return (bool) apply_filters( 'bndc_auth_login_wall', $enabled );
	}

	/**
	 * Whether self-registration is allowed (independent of users_can_register).
	 */
	public static function registration_enabled(): bool {
		// Reuse the plugin's existing "Allow registration" setting.
		$enabled = (bool) get_option( 'bndc_allow_registration', true );

		/**
		 * Filter whether the register form / endpoint is available.
		 *
		 * @since 1.2.0
		 * @param bool $enabled Default from the bndc_allow_registration option.
		 */
		return (bool) apply_filters( 'bndc_auth_allow_register', $enabled );
	}

	/**
	 * Whether new registrations must be approved by an admin before they can
	 * log in.
	 */
	public static function approval_required(): bool {
		$required = (bool) get_option( 'bndc_auth_require_approval', true );

		/**
		 * Filter whether admin approval is required for new registrations.
		 *
		 * @since 1.2.0
		 * @param bool $required Default from the bndc_auth_require_approval option.
		 */
		return (bool) apply_filters( 'bndc_auth_require_approval', $required );
	}

	/**
	 * The approval status for a user. Users with no stored status are treated
	 * as approved (e.g. the admin and anyone who existed before this feature).
	 *
	 * @param int $user_id User ID.
	 */
	public static function user_status( int $user_id ): string {
		$status = (string) get_user_meta( $user_id, self::STATUS_META, true );
		return '' === $status ? self::STATUS_APPROVED : $status;
	}

	/**
	 * Whether a user is awaiting approval.
	 *
	 * @param int $user_id User ID.
	 */
	public static function is_pending( int $user_id ): bool {
		return self::STATUS_PENDING === self::user_status( $user_id );
	}

	/**
	 * Whether a user's registration was rejected.
	 *
	 * @param int $user_id User ID.
	 */
	public static function is_rejected( int $user_id ): bool {
		return self::STATUS_REJECTED === self::user_status( $user_id );
	}

	/**
	 * Count the users currently awaiting approval.
	 */
	public static function pending_count(): int {
		$ids = get_users(
			[
				'meta_key'   => self::STATUS_META, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key
				'meta_value' => self::STATUS_PENDING, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_value
				'fields'     => 'ids',
				'number'     => -1,
			]
		);
		return count( $ids );
	}

	/**
	 * Mark a user approved and (optionally) email them.
	 *
	 * @param int $user_id User ID.
	 */
	public static function approve_user( int $user_id ): void {
		update_user_meta( $user_id, self::STATUS_META, self::STATUS_APPROVED );

		/**
		 * Fires after a pending user has been approved.
		 *
		 * @since 1.2.0
		 * @param int $user_id The approved user ID.
		 */
		do_action( 'bndc_auth_user_approved', $user_id );

		$user = get_userdata( $user_id );
		if ( ! $user instanceof \WP_User ) {
			return;
		}

		/**
		 * Whether to email the user when their account is approved.
		 *
		 * @since 1.2.0
		 * @param bool $send    Default true.
		 * @param int  $user_id The user ID.
		 */
		if ( ! apply_filters( 'bndc_auth_send_approval_email', true, $user_id ) ) {
			return;
		}

		$site    = get_bloginfo( 'name' );
		$subject = sprintf(
			/* translators: %s: site name */
			__( 'Your %s account has been approved', 'bandhan-community' ),
			$site
		);
		$login_url = self::redirect_url();

		$message = sprintf(
			/* translators: 1: display name, 2: site name, 3: login URL */
			__( "Hi %1\$s,\n\nGood news — your account on %2\$s has been approved. You can now log in and join the community:\n%3\$s\n\nSee you there!", 'bandhan-community' ),
			$user->display_name,
			$site,
			$login_url
		);

		// Branded HTML with the original message retained as the plain-text part,
		// so recipients whose client blocks HTML still get the same wording.
		$card = EmailTemplate::simple_card(
			__( 'Your account has been approved', 'bandhan-community' ),
			[
				sprintf(
					/* translators: %s: display name */
					__( 'Hi %s,', 'bandhan-community' ),
					$user->display_name
				),
				sprintf(
					/* translators: %s: site name */
					__( 'Good news — your account on %s has been approved. You can now log in and join the community.', 'bandhan-community' ),
					$site
				),
			],
			$login_url,
			__( 'Log in', 'bandhan-community' )
		);

		EmailTemplate::send(
			$user->user_email,
			$subject,
			EmailTemplate::render(
				$subject,
				$card,
				sprintf(
					/* translators: %s: site name */
					__( 'You are receiving this because an account was created for you on %s.', 'bandhan-community' ),
					$site
				)
			),
			$message
		);
	}

	/**
	 * Mark a user rejected (they remain blocked from logging in).
	 *
	 * @param int $user_id User ID.
	 */
	public static function reject_user( int $user_id ): void {
		update_user_meta( $user_id, self::STATUS_META, self::STATUS_REJECTED );

		/**
		 * Fires after a pending user has been rejected.
		 *
		 * @since 1.2.0
		 * @param int $user_id The rejected user ID.
		 */
		do_action( 'bndc_auth_user_rejected', $user_id );
	}

	/**
	 * Block authentication for users who are pending or rejected.
	 *
	 * Hooked on `wp_authenticate_user`, so it covers the popup (wp_signon) and
	 * the default wp-login.php form.
	 *
	 * @param \WP_User|\WP_Error $user The authenticating user (or an error).
	 * @return \WP_User|\WP_Error
	 */
	public function block_unapproved_login( $user ) {
		if ( ! $user instanceof \WP_User ) {
			return $user;
		}

		if ( self::is_pending( $user->ID ) ) {
			return new \WP_Error(
				'bndc_pending_approval',
				__( 'Your account is awaiting administrator approval. You will be able to log in once it is approved.', 'bandhan-community' )
			);
		}

		if ( self::is_rejected( $user->ID ) ) {
			return new \WP_Error(
				'bndc_rejected',
				__( 'Your account registration was not approved. Please contact the site administrator.', 'bandhan-community' )
			);
		}

		return $user;
	}

	/**
	 * Exclude pending and rejected users from every frontend WP_User_Query.
	 *
	 * Hooked on `pre_get_users` (fires before the query runs). Injects a
	 * meta_query clause so that users whose bndc_auth_status is 'pending' or
	 * 'rejected' are invisible everywhere on the frontend — member lists,
	 * search results, "People You May Know", group invite search, @mention
	 * autocomplete, and any other query that calls get_users() or WP_User_Query.
	 *
	 * Users with NO status meta (site admin, legacy accounts created before this
	 * feature) are treated as approved and remain visible.
	 *
	 * Admin screens and WP-Cron are exempted so the Members approval panel and
	 * background processes continue to work normally.
	 *
	 * @param \WP_User_Query $query The user query about to run.
	 */
	public function exclude_unapproved_from_user_queries( \WP_User_Query $query ): void {
		// Admin screens need to see all users (e.g. the pending-members table).
		if ( is_admin() ) {
			return;
		}

		// WP-Cron / internal background processes should not be filtered.
		if ( defined( 'DOING_CRON' ) && DOING_CRON ) {
			return;
		}

		$status_clause = [
			'relation' => 'OR',
			// Users with no status meta (admin, legacy) → treat as approved.
			[
				'key'     => self::STATUS_META,
				'compare' => 'NOT EXISTS',
			],
			// Users whose status is explicitly NOT pending/rejected.
			[
				'key'     => self::STATUS_META,
				'value'   => [ self::STATUS_PENDING, self::STATUS_REJECTED ],
				'compare' => 'NOT IN',
			],
		];

		$existing = $query->get( 'meta_query' );
		if ( ! empty( $existing ) ) {
			$query->set( 'meta_query', [
				'relation' => 'AND',
				$status_clause,
				...(array) $existing,
			] );
		} else {
			$query->set( 'meta_query', $status_clause );
		}
	}

	/**
	 * The URL to send the user to after a successful login / registration.
	 *
	 * Prefers an explicit `redirect_to` in the request, then the admin option,
	 * then the current page, then the community feed page.
	 */
	public static function redirect_url(): string {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only, validated below.
		$requested = isset( $_REQUEST['redirect_to'] ) ? esc_url_raw( wp_unslash( (string) $_REQUEST['redirect_to'] ) ) : '';
		if ( '' !== $requested ) {
			return wp_validate_redirect( $requested, home_url( '/' ) );
		}

		$option = (string) get_option( 'bndc_auth_redirect', '' );
		if ( '' !== $option ) {
			return $option;
		}

		$feed = (int) get_option( 'bndc_page_feed' );
		if ( $feed ) {
			$link = get_permalink( $feed );
			if ( $link ) {
				return (string) $link;
			}
		}

		return home_url( '/' );
	}

	/**
	 * Whether the "use community login pages" override is enabled — sending
	 * theme and default WordPress login/register links to the plugin's auth
	 * screen instead of wp-login.php.
	 */
	public static function override_wp_login_enabled(): bool {
		$enabled = (bool) get_option( 'bndc_auth_override_wp_login', false );

		/**
		 * Filter whether WordPress login/register links are redirected to the
		 * community auth screen.
		 *
		 * @since 1.0.0
		 * @param bool $enabled Default from the bndc_auth_override_wp_login option.
		 */
		return (bool) apply_filters( 'bndc_auth_override_wp_login', $enabled );
	}

	/**
	 * URL of the community auth screen (a community page that renders the auth
	 * modal / login wall), with a `bndc_auth` query arg so the correct tab opens
	 * and the modal auto-opens even when the login wall is off.
	 *
	 * Returns '' when no suitable community page exists yet — callers must then
	 * fall back to the native URL, so enabling the override can never strand
	 * visitors on a page that has no auth screen (and never lock admins out).
	 *
	 * @param string $tab         'login' | 'register'.
	 * @param string $redirect_to Optional post-login destination to preserve.
	 */
	public static function auth_page_url( string $tab = 'login', string $redirect_to = '' ): string {
		$tab = 'register' === $tab ? 'register' : 'login';

		// Prefer the feed page; fall back to any assigned community page. These
		// pages render the auth modal in their footer, so the screen works on
		// them regardless of the login-wall setting.
		$page_id = (int) get_option( 'bndc_page_feed' );
		if ( ! $page_id ) {
			foreach ( array_keys( bndc_community_pages() ) as $opt ) {
				$candidate = (int) get_option( $opt );
				if ( $candidate ) {
					$page_id = $candidate;
					break;
				}
			}
		}

		$base = $page_id ? get_permalink( $page_id ) : '';
		if ( ! $base ) {
			return ''; // No community page — signal callers to use the native URL.
		}

		$args = [ 'bndc_auth' => $tab ];
		if ( '' !== $redirect_to ) {
			// add_query_arg() URL-encodes values itself — do not pre-encode.
			$args['redirect_to'] = $redirect_to;
		}

		return add_query_arg( $args, $base );
	}

	/**
	 * The tab requested via ?bndc_auth=… on the current request, or '' if none.
	 * Used to auto-open the footer modal on the right tab after a redirect.
	 */
	public static function requested_auth_tab(): string {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only display hint, no state change.
		$tab = isset( $_GET['bndc_auth'] ) ? sanitize_key( wp_unslash( (string) $_GET['bndc_auth'] ) ) : '';
		return in_array( $tab, [ 'login', 'register' ], true ) ? $tab : '';
	}

	// -------------------------------------------------------------------------
	// WordPress login/register override
	// -------------------------------------------------------------------------

	/**
	 * Filter callback for `login_url`: point WordPress + theme login links at
	 * the community auth screen. Falls back to the native URL when the
	 * override is off or no community page is available.
	 *
	 * @param string $login_url   The WordPress login URL.
	 * @param string $redirect    The post-login redirect path, if any.
	 */
	public function filter_login_url( string $login_url, string $redirect = '' ): string {
		if ( ! self::override_wp_login_enabled() ) {
			return $login_url;
		}
		$url = self::auth_page_url( 'login', $redirect );
		return '' !== $url ? $url : $login_url;
	}

	/**
	 * Filter callback for `register_url`.
	 *
	 * @param string $register_url The WordPress registration URL.
	 */
	public function filter_register_url( string $register_url ): string {
		if ( ! self::override_wp_login_enabled() || ! self::registration_enabled() ) {
			return $register_url;
		}
		$url = self::auth_page_url( 'register' );
		return '' !== $url ? $url : $register_url;
	}

	/**
	 * Redirect direct hits to wp-login.php's login/register views to the
	 * community auth screen. Runs on `login_init`.
	 *
	 * Deliberately narrow: only plain GET views of the default `login` and
	 * `register` actions are intercepted. Everything else — logout,
	 * lost-password and reset flows, password-protected-post prompts, the
	 * admin-email confirmation, interim-login (the wp-admin session-expired
	 * modal), and ALL POST submissions — passes through untouched so no core
	 * auth flow breaks. `?bndc_default=1` is an always-open escape hatch to the
	 * native form, so enabling this can never lock an admin out.
	 */
	public function maybe_redirect_wp_login(): void {
		if ( ! self::override_wp_login_enabled() ) {
			return;
		}
		if ( defined( 'WP_CLI' ) && WP_CLI ) {
			return;
		}

		// Only intercept simple page views, never form submissions.
		$method = strtoupper( isset( $_SERVER['REQUEST_METHOD'] ) ? sanitize_text_field( wp_unslash( (string) $_SERVER['REQUEST_METHOD'] ) ) : 'GET' );
		if ( 'GET' !== $method ) {
			return;
		}

		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only routing of a public page view.
		$action = isset( $_GET['action'] ) ? sanitize_key( wp_unslash( (string) $_GET['action'] ) ) : 'login';

		// Escape hatch + interim-login (wp-admin re-auth modal) always pass.
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only routing flags.
		if ( isset( $_GET['bndc_default'] ) || isset( $_GET['interim-login'] ) ) {
			return;
		}

		/**
		 * Allow finer control over which wp-login.php actions are intercepted.
		 *
		 * @since 1.0.0
		 * @param bool   $intercept Whether to redirect this action.
		 * @param string $action    The wp-login.php action (default 'login').
		 */
		if ( ! (bool) apply_filters( 'bndc_auth_intercept_wp_login', true, $action ) ) {
			return;
		}

		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only, validated by wp_validate_redirect downstream.
		$redirect_to = isset( $_GET['redirect_to'] ) ? esc_url_raw( wp_unslash( (string) $_GET['redirect_to'] ) ) : '';

		if ( 'login' === $action ) {
			$url = self::auth_page_url( 'login', $redirect_to );
			if ( '' !== $url ) {
				wp_safe_redirect( $url );
				exit;
			}
			return;
		}

		if ( 'register' === $action && self::registration_enabled() ) {
			$url = self::auth_page_url( 'register' );
			if ( '' !== $url ) {
				wp_safe_redirect( $url );
				exit;
			}
		}

		// Any other action (logout, lostpassword, rp, resetpass, postpass,
		// confirm_admin_email, …) is intentionally left to WordPress.
	}

	// -------------------------------------------------------------------------
	// Assets
	// -------------------------------------------------------------------------

	/**
	 * Whether the auth UI should load on the current request.
	 *
	 * True on any standalone community page when the visitor is logged out.
	 */
	private function should_load(): bool {
		if ( is_user_logged_in() || is_admin() ) {
			return false;
		}

		if ( Dashboard::is_standalone_request() ) {
			return true;
		}

		// Embedded [bndc_login] / [bndc_register] shortcode on a normal page.
		$post = get_post();
		if ( $post instanceof \WP_Post ) {
			$content = (string) $post->post_content;

			if ( has_shortcode( $content, 'bndc_login' ) || has_shortcode( $content, 'bndc_register' ) ) {
				return true;
			}

			// Same check for the bandhan-community/login and bandhan-community/register
			// blocks (BlocksModule) — a block leaves `<!-- wp:bandhan-community/login -->`
			// markup, not the shortcode text has_shortcode() looks for above, so
			// without this the modal's CSS/JS (auth.css, bc-auth.js) would never
			// load on a page built from those blocks and the modal would render
			// completely unstyled. See Assets::is_plugin_page() for the matching fix.
			if ( str_contains( $content, '<!-- wp:bandhan-community/login' )
				|| str_contains( $content, '<!-- wp:bandhan-community/register' ) ) {
				return true;
			}
		}

		return false;
	}

	/**
	 * Enqueue the auth stylesheet + script and pass config to JavaScript.
	 */
	public function enqueue(): void {
		if ( ! $this->should_load() ) {
			return;
		}

		wp_enqueue_style(
			'bandhan-community-auth',
			BNDC_PLUGIN_URL . 'public/assets/css/auth.css',
			[ 'bandhan-community' ],
			// filemtime so every edit busts the browser cache (plugin-wide
			// convention, see Assets::asset_version()).
			is_readable( BNDC_PLUGIN_DIR . 'public/assets/css/auth.css' )
				? (string) filemtime( BNDC_PLUGIN_DIR . 'public/assets/css/auth.css' )
				: BNDC_VERSION
		);

		wp_enqueue_script(
			'bandhan-community-auth',
			BNDC_PLUGIN_URL . 'public/assets/js/bc-auth.js',
			[],
			BNDC_VERSION,
			[ 'in_footer' => true ]
		);

		wp_localize_script(
			'bandhan-community-auth',
			'bndcAuth',
			[
				'ajaxUrl'  => admin_url( 'admin-ajax.php' ),
				'nonce'    => wp_create_nonce( self::NONCE ),
				'redirect' => self::redirect_url(),
				'wall'     => self::login_wall_enabled(),
				'canRegister' => self::registration_enabled(),
				'i18n'     => [
					'genericError'   => __( 'Something went wrong. Please try again.', 'bandhan-community' ),
					'fillFields'     => __( 'Please fill in all required fields.', 'bandhan-community' ),
					'working'        => __( 'Please wait…', 'bandhan-community' ),
					'passwordWeak'    => __( 'Weak', 'bandhan-community' ),
					'passwordMedium'  => __( 'Medium', 'bandhan-community' ),
					'passwordStrong'  => __( 'Strong', 'bandhan-community' ),
					'passwordTooWeak' => __( 'Your password is too weak. Try adding numbers, symbols, or uppercase letters.', 'bandhan-community' ),
				],
			]
		);
	}

	// -------------------------------------------------------------------------
	// Rendering
	// -------------------------------------------------------------------------

	/**
	 * Inject the modal markup into the footer of community pages (popup mode).
	 *
	 * Skipped when the login wall is active, because the wall template already
	 * renders the auth card full-screen.
	 */
	public function render_modal_in_footer(): void {
		if ( ! $this->should_load() ) {
			return;
		}
		if ( self::login_wall_enabled() ) {
			return;
		}
		// Auto-open on the requested tab when arriving via the login-page
		// override (?bndc_auth=login|register); otherwise the popup stays closed
		// until a trigger is clicked, exactly as before.
		$this->render_modal( false, self::requested_auth_tab() );
	}

	/**
	 * Render the auth modal partial.
	 *
	 * Idempotent per request/mode — see $modal_rendered for why. A second
	 * call with the same $wall value is a silent no-op, not an error: the
	 * first caller (whichever of footer-inject / shortcode / block ran
	 * first) already put the modal on the page.
	 *
	 * @param bool   $wall     Whether it is rendered as a full-screen login wall.
	 * @param string $open_tab Tab to open on ('login'|'register'), or '' to
	 *                         leave the popup closed (default trigger behaviour).
	 */
	public function render_modal( bool $wall = false, string $open_tab = '' ): void {
		$key = $wall ? 'wall' : 'popup';
		if ( $this->modal_rendered[ $key ] ) {
			return;
		}
		$this->modal_rendered[ $key ] = true;

		bndc_get_template(
			'auth/auth-modal.php',
			[
				'bndc_auth_wall'        => $wall,
				'bndc_auth_can_register'=> self::registration_enabled(),
				'bndc_auth_redirect'    => self::redirect_url(),
				'bndc_auth_open_tab'    => $open_tab,
			]
		);
	}

	/**
	 * Swap the page for the standalone login-wall document when a guest hits a
	 * community page and the wall is enabled.
	 *
	 * @param string $template The template WordPress (or Dashboard) resolved.
	 * @return string
	 */
	public function maybe_login_wall( string $template ): string {
		if ( is_user_logged_in() || is_admin() ) {
			return $template;
		}
		if ( ! self::login_wall_enabled() ) {
			return $template;
		}
		if ( ! Dashboard::is_standalone_request() ) {
			return $template;
		}

		$override = locate_template( 'bandhan-community/auth/auth-wall.php' );
		if ( $override ) {
			return $override;
		}

		$wall = BNDC_PLUGIN_DIR . 'public/views/auth/auth-wall.php';
		return file_exists( $wall ) ? $wall : $template;
	}

	/**
	 * [bndc_login] — render just the login card (for embedding on a normal page).
	 */
	public function render_login_shortcode(): string {
		if ( is_user_logged_in() ) {
			return '';
		}
		ob_start();
		$this->render_modal( false );
		return (string) ob_get_clean();
	}

	/**
	 * [bndc_register] — alias of the login card opened on the register tab.
	 */
	public function render_register_shortcode(): string {
		return $this->render_login_shortcode();
	}

	// -------------------------------------------------------------------------
	// AJAX handlers
	// -------------------------------------------------------------------------

	/**
	 * Handle a login request (admin-ajax action: bndc_login).
	 */
	public function ajax_login(): void {
		check_ajax_referer( self::NONCE, 'nonce' );

		if ( is_user_logged_in() ) {
			wp_send_json_success( [ 'redirect' => self::redirect_url() ] );
		}

		// Brute-force protection: 10 attempts / 10 minutes per IP.
		$limited = bndc_rate_limit( 'login', 10, 10 * MINUTE_IN_SECONDS );
		if ( is_wp_error( $limited ) ) {
			wp_send_json_error( [ 'message' => $limited->get_error_message() ], 429 );
		}

		$login    = isset( $_POST['log'] ) ? sanitize_text_field( wp_unslash( (string) $_POST['log'] ) ) : '';
		$password = isset( $_POST['pwd'] ) ? (string) wp_unslash( $_POST['pwd'] ) : ''; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- passwords must not be altered by sanitizing.
		$remember = ! empty( $_POST['rememberme'] );

		if ( '' === $login || '' === $password ) {
			wp_send_json_error( [ 'message' => __( 'Please enter your username and password.', 'bandhan-community' ) ], 400 );
		}

		$user = wp_signon(
			[
				'user_login'    => $login,
				'user_password' => $password,
				'remember'      => $remember,
			],
			is_ssl()
		);

		if ( is_wp_error( $user ) ) {
			$code = $user->get_error_code();

			// Surface the real reason when the account is held for approval.
			if ( in_array( $code, [ 'bndc_pending_approval', 'bndc_rejected' ], true ) ) {
				wp_send_json_error( [ 'message' => $user->get_error_message() ], 403 );
			}

			// Two-factor: the password was correct but a second factor is
			// needed (or was wrong). Signal the modal to show the code field
			// instead of masking it as a bad password.
			if ( 'bndc_2fa_required' === $code ) {
				$data = $user->get_error_data();
				$via  = is_array( $data ) && isset( $data['via'] ) ? (string) $data['via'] : 'app';
				wp_send_json_error( [ 'require_2fa' => true, 'via' => $via, 'message' => $user->get_error_message() ], 401 );
			}
			if ( in_array( $code, [ 'bndc_2fa_invalid', 'bndc_2fa_rate_limited' ], true ) ) {
				wp_send_json_error( [ 'require_2fa' => true, 'invalid_2fa' => true, 'message' => $user->get_error_message() ], 401 );
			}

			wp_send_json_error(
				[ 'message' => __( 'Invalid username or password. Please try again.', 'bandhan-community' ) ],
				401
			);
		}

		// Successful login: clear this IP's attempt counter so only FAILED
		// attempts accumulate — a shared IP (office, school, household) must
		// never be locked out by normal successful logins.
		bndc_rate_limit_reset( 'login' );

		wp_set_current_user( $user->ID );

		wp_send_json_success(
			[
				'message'  => __( 'Welcome back! Redirecting…', 'bandhan-community' ),
				'redirect' => self::redirect_url(),
			]
		);
	}

	/**
	 * Handle a registration request (admin-ajax action: bndc_register).
	 */
	public function ajax_register(): void {
		check_ajax_referer( self::NONCE, 'nonce' );

		if ( ! self::registration_enabled() ) {
			wp_send_json_error( [ 'message' => __( 'Registration is currently disabled.', 'bandhan-community' ) ], 403 );
		}

		// Anti-spam: 5 account registrations / hour per IP.
		$limited = bndc_rate_limit( 'register', 5, HOUR_IN_SECONDS );
		if ( is_wp_error( $limited ) ) {
			wp_send_json_error( [ 'message' => $limited->get_error_message() ], 429 );
		}

		if ( is_user_logged_in() ) {
			wp_send_json_success( [ 'redirect' => self::redirect_url() ] );
		}

		$username = isset( $_POST['user_login'] ) ? sanitize_user( wp_unslash( (string) $_POST['user_login'] ), true ) : '';
		$email    = isset( $_POST['user_email'] ) ? sanitize_email( wp_unslash( (string) $_POST['user_email'] ) ) : '';
		$password = isset( $_POST['user_pass'] ) ? (string) wp_unslash( $_POST['user_pass'] ) : ''; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- passwords must not be altered by sanitizing.

		// Basic validation.
		if ( '' === $username || '' === $email || '' === $password ) {
			wp_send_json_error( [ 'message' => __( 'Please fill in all fields.', 'bandhan-community' ) ], 400 );
		}

		// Terms agreement. Checked here rather than trusting the form: the
		// checkbox is a courtesy to the member, but this endpoint accepts a
		// plain POST, so a required agreement that lived only in the browser
		// would be satisfied by simply not sending the field.
		$consented = ! empty( $_POST['bndc_legal_consent'] );
		if ( bndc_legal_consent_required() && ! $consented ) {
			wp_send_json_error(
				[ 'message' => __( 'Please agree to the terms before creating your account.', 'bandhan-community' ) ],
				400
			);
		}
		if ( ! validate_username( $username ) ) {
			wp_send_json_error( [ 'message' => __( 'That username is not valid. Use letters and numbers only.', 'bandhan-community' ) ], 400 );
		}
		if ( username_exists( $username ) ) {
			wp_send_json_error( [ 'message' => __( 'That username is already taken.', 'bandhan-community' ) ], 409 );
		}
		if ( ! is_email( $email ) ) {
			wp_send_json_error( [ 'message' => __( 'Please enter a valid email address.', 'bandhan-community' ) ], 400 );
		}
		if ( email_exists( $email ) ) {
			wp_send_json_error( [ 'message' => __( 'An account already exists with that email.', 'bandhan-community' ) ], 409 );
		}
		if ( strlen( $password ) < 6 ) {
			wp_send_json_error( [ 'message' => __( 'Password must be at least 6 characters.', 'bandhan-community' ) ], 400 );
		}

		/**
		 * Last-chance validation before the account is created. Return a
		 * WP_Error to abort registration with its message (used by the
		 * Profile Fields engine to validate registration-form fields; its
		 * error data['fields'] map carries per-field messages).
		 *
		 * @since 1.9.0
		 * @param \WP_Error|null $error null to proceed.
		 */
		$pre_error = apply_filters( 'bndc_register_pre_insert_error', null );
		if ( is_wp_error( $pre_error ) ) {
			$pre_data = (array) $pre_error->get_error_data();
			wp_send_json_error(
				[
					'message' => $pre_error->get_error_message(),
					'fields'  => (array) ( $pre_data['fields'] ?? [] ),
				],
				400
			);
		}

		$user_id = wp_create_user( $username, $password, $email );
		if ( is_wp_error( $user_id ) ) {
			wp_send_json_error(
				[ 'message' => __( 'Could not create your account. Please try again.', 'bandhan-community' ) ],
				500
			);
		}

		// Record the agreement. A boolean would not be worth storing — the
		// value is in being able to say *when* they agreed and *to what*, since
		// the pages behind those links change over time.
		if ( $consented ) {
			$links = bndc_legal_links();
			update_user_meta( $user_id, 'bndc_legal_consent', [
				'at'           => gmdate( 'Y-m-d H:i:s' ),
				'required'     => bndc_legal_consent_required(),
				'terms_page'   => (int) get_option( 'bndc_legal_terms_page', 0 ),
				'terms_url'    => $links['terms'],
				'privacy_url'  => $links['privacy'],
			] );
		}

		// Default role.
		$role = (string) apply_filters( 'bndc_auth_default_role', get_option( 'default_role', 'subscriber' ) );
		$user = new \WP_User( $user_id );
		$user->set_role( $role );

		/**
		 * Fires after a user registers through the Bandhan Community auth popup.
		 *
		 * @since 1.2.0
		 * @param int $user_id The new user ID.
		 */
		do_action( 'bndc_auth_user_registered', $user_id );

		// Always notify the admin a new account was created.
		wp_new_user_notification( $user_id, null, 'admin' );

		// Approval workflow: hold the account until an admin approves it. The
		// user is NOT logged in and cannot authenticate until approved.
		if ( self::approval_required() ) {
			update_user_meta( $user_id, self::STATUS_META, self::STATUS_PENDING );

			/**
			 * Fires when a new registration is placed in the pending queue.
			 *
			 * @since 1.2.0
			 * @param int $user_id The pending user ID.
			 */
			do_action( 'bndc_auth_user_pending', $user_id );

			wp_send_json_success(
				[
					'pending' => true,
					'message' => __( 'Thanks for registering! Your account is awaiting administrator approval. You will be able to log in once it is approved.', 'bandhan-community' ),
				]
			);
		}

		// No approval needed — mark approved and log the new user straight in.
		update_user_meta( $user_id, self::STATUS_META, self::STATUS_APPROVED );
		wp_set_current_user( $user_id );
		wp_set_auth_cookie( $user_id, true, is_ssl() );

		wp_send_json_success(
			[
				'message'  => __( 'Account created! Redirecting…', 'bandhan-community' ),
				'redirect' => self::redirect_url(),
			]
		);
	}

	// -------------------------------------------------------------------------
	// Admin approve / reject handlers (admin-post.php)
	// -------------------------------------------------------------------------

	/**
	 * Approve a pending member (admin-post action: bndc_approve_user).
	 */
	public function handle_approve_user(): void {
		$user_id = $this->verify_member_action( 'bndc_approve_user' );
		self::approve_user( $user_id );
		$this->redirect_after_member_action( 'approved' );
	}

	/**
	 * Reject a pending member (admin-post action: bndc_reject_user).
	 */
	public function handle_reject_user(): void {
		$user_id = $this->verify_member_action( 'bndc_reject_user' );
		self::reject_user( $user_id );
		$this->redirect_after_member_action( 'rejected' );
	}

	/**
	 * Validate capability + nonce for an approve/reject request and return the
	 * target user ID.
	 *
	 * @param string $action The nonce / form action name.
	 * @return int The target user ID.
	 */
	private function verify_member_action( string $action ): int {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You are not allowed to do that.', 'bandhan-community' ), 403 );
		}

		$user_id = isset( $_GET['user'] ) ? absint( wp_unslash( $_GET['user'] ) ) : 0;
		check_admin_referer( $action . '_' . $user_id );

		if ( ! $user_id || ! get_userdata( $user_id ) ) {
			wp_die( esc_html__( 'That user could not be found.', 'bandhan-community' ), 404 );
		}

		return $user_id;
	}

	/**
	 * Redirect back to the Members screen after an approve/reject action.
	 *
	 * @param string $result Result key for the admin notice.
	 */
	private function redirect_after_member_action( string $result ): void {
		$back = wp_get_referer();
		if ( ! $back ) {
			$back = admin_url( 'admin.php?page=bndc-members' );
		}
		wp_safe_redirect( add_query_arg( 'bndc_member_action', $result, $back ) );
		exit;
	}

	/**
	 * Build a nonced approve / reject action URL for a user.
	 *
	 * @param string $action  Either 'approve' or 'reject'.
	 * @param int    $user_id Target user ID.
	 */
	public static function action_url( string $action, int $user_id ): string {
		$slug = 'reject' === $action ? 'bndc_reject_user' : 'bndc_approve_user';
		$url  = add_query_arg(
			[
				'action' => $slug,
				'user'   => $user_id,
			],
			admin_url( 'admin-post.php' )
		);
		return wp_nonce_url( $url, $slug . '_' . $user_id );
	}
}
