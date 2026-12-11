<?php
/**
 * Profile Module — user profiles, avatars, and custom profile fields.
 *
 * @package BandhanCommunity\Modules\Profile
 */

declare( strict_types=1 );

namespace BandhanCommunity\Modules\Profile;

defined( 'ABSPATH' ) || exit;

use BandhanCommunity\Core\Loader;
use BandhanCommunity\Core\Module;
use BandhanCommunity\Core\Plugin;

/**
 * Class ProfileModule
 */
class ProfileModule implements Module {

	private ProfileRepository $repository;
	private AvatarHandler     $avatar_handler;

	public function __construct( private readonly Plugin $plugin ) {
		$this->repository     = new ProfileRepository();
		$this->avatar_handler = new AvatarHandler();
	}

	public function get_id(): string {
		return 'profile';
	}

	public function register( Loader $loader ): void {
		// Rewrite rules for /members/{username} URLs.
		$loader->add_action( 'init',               $this, 'add_rewrite_rules' );
		$loader->add_filter( 'query_vars',          $this, 'add_query_vars',    10, 1 );
		$loader->add_action( 'template_include',    $this, 'load_profile_template', 10, 1 );

		// Avatar handling.
		$loader->add_action( 'wp_ajax_bndc_upload_avatar',        $this->avatar_handler, 'handle_upload' );
		$loader->add_action( 'wp_ajax_bndc_remove_avatar',        $this->avatar_handler, 'handle_remove' );

		// Populate the dashboard profile card's Posts count.
		$loader->add_filter( 'bndc_dashboard_profile_stats', $this, 'inject_dashboard_post_count', 10, 2 );

		// Profile completion widget in the right sidebar. Explicit priority
		// 10 — first of the dashboard widget tiers (Trending 20, Birthdays
		// 30, Events 40 (Pro)); see AdsModule::sidebar_priority() (Pro) for
		// how "Top / Middle / Bottom" slots the Advertising card between them.
		$loader->add_action( 'bndc_dashboard_widgets', $this, 'render_completion_widget', 10 );

		// Make the custom uploaded avatar appear EVERYWHERE WordPress renders an
		// avatar (top bar, profile card, members list, feed posts, comments…).
		// Both get_avatar() and get_avatar_url() flow through this filter.
		$loader->add_filter( 'pre_get_avatar_data', $this, 'filter_avatar_data', 10, 2 );

		// Serves the generated avatar image itself.
		$loader->add_action( 'init', $this, 'maybe_serve_avatar' );

		// Cover photo handling.
		$loader->add_action( 'wp_ajax_bndc_upload_cover',         $this->avatar_handler, 'handle_cover_upload' );
		$loader->add_action( 'wp_ajax_bndc_remove_cover',         $this->avatar_handler, 'handle_cover_remove' );

		// Profile update.
		$loader->add_action( 'wp_ajax_bndc_update_profile',       $this, 'handle_profile_update' );

		// Shortcodes.
		add_shortcode( 'bndc_profile', [ $this, 'render_profile_shortcode' ] );
		add_shortcode( 'bndc_members', [ $this, 'render_members_shortcode' ] );

		// Profile Fields system (registration, edit tab, About tab, directory,
		// member privacy) + its admin manager. All wiring is additive — with
		// zero custom fields defined every hook is a no-op.
		// See docs/profile-fields-plan.md.
		Fields\ProfileFieldsEngine::instance()->register();
		if ( is_admin() ) {
			( new Fields\FieldsAdmin() )->register();
		}
	}

	/**
	 * Add the real post count to the dashboard profile card stats.
	 *
	 * @param array<string,int> $stats   Stat map (posts, followers, following).
	 * @param int               $user_id The user the card is for.
	 * @return array<string,int>
	 */
	public function inject_dashboard_post_count( array $stats, int $user_id ): array {
		if ( $user_id > 0 ) {
			$stats['posts'] = $this->repository->get_post_count( $user_id );
		}
		return $stats;
	}

	public function register_rest_routes(): void {
		// GET /users/{id}/profile.
		register_rest_route( BNDC_REST_NS, '/users/(?P<id>\d+)/profile', [
			[
				'methods'             => \WP_REST_Server::READABLE,
				'callback'            => [ $this, 'rest_get_profile' ],
				'permission_callback' => 'bndc_rest_public_permission',
				'args'                => [
					'id' => [ 'validate_callback' => fn( $v ) => is_numeric( $v ) ],
				],
			],
			[
				'methods'             => \WP_REST_Server::EDITABLE,
				'callback'            => [ $this, 'rest_update_profile' ],
				'permission_callback' => [ $this, 'rest_can_update_profile' ],
			],
		] );

		// GET /users/{id}/friends.
		register_rest_route( BNDC_REST_NS, '/users/(?P<id>\d+)/friends', [
			'methods'             => \WP_REST_Server::READABLE,
			'callback'            => [ $this, 'rest_get_friends' ],
			'permission_callback' => 'bndc_rest_public_permission',
		] );
	}

	// -------------------------------------------------------------------------
	// Avatar override
	// -------------------------------------------------------------------------

	/**
	 * Replace the core avatar with the user's custom uploaded avatar.
	 *
	 * Hooked on `pre_get_avatar_data`, so it transparently feeds both
	 * get_avatar() (the <img> tag) and get_avatar_url() (the raw URL) used
	 * across the dashboard, members list, feed, comments, and admin.
	 *
	 * @param array                                            $args        Avatar data arguments.
	 * @param mixed $id_or_email User ID, email, WP_User, WP_Post, or WP_Comment.
	 * @return array
	 */
	public function filter_avatar_data( array $args, $id_or_email ): array {
		/**
		 * Filters the placeholder shown for a member with no avatar.
		 *
		 * Set here rather than at each call site. get_avatar_url() otherwise
		 * falls back to the site's Discussion setting, and the plugin asks for
		 * avatars from roughly fifty places — only two of which passed a
		 * default. The result was that most of the community showed one
		 * placeholder while the profile header showed whatever that setting
		 * happened to be, commonly the Gravatar logo.
		 *
		 * Note this does override the Discussion setting. Return an empty
		 * string from this filter to hand control back to it.
		 *
		 * @since 1.0.0
		 * @param string $default Gravatar default keyword, or a URL.
		 */
		$user_id = $this->resolve_user_id( $id_or_email );

		// An uploaded photo always wins.
		if ( $user_id ) {
			$custom = get_user_meta( $user_id, 'bndc_avatar_url', true );

			if ( is_string( $custom ) && '' !== $custom ) {
				$args['url']          = esc_url_raw( $custom );
				$args['found_avatar'] = true;

				return $args;
			}
		}

		// Site owners who would rather show their members' existing Gravatar
		// pictures can say so (Settings → Users → Default profile photo). We
		// then step aside entirely and let WordPress build the Gravatar URL,
		// including honouring the Discussion setting for members who have none.
		if ( 'gravatar' === get_option( 'bndc_avatar_fallback', 'local' ) ) {
			return $args;
		}

		/**
		 * Filters the image shown for a member with no uploaded photo.
		 *
		 * Served from the plugin rather than Gravatar. Asking Gravatar for a
		 * placeholder made the result depend on the site's Discussion setting,
		 * on Gravatar's own handling of the default keyword, and on the request
		 * succeeding at all — which is why the same member could appear with a
		 * silhouette in one place and the Gravatar logo in another. A bundled
		 * file cannot vary.
		 *
		 * It also means no request is made to Gravatar, and therefore no hashed
		 * email address is disclosed, for members who have not uploaded a photo.
		 *
		 * Return an empty string to fall back to Gravatar as WordPress normally
		 * would.
		 *
		 * @since 1.0.0
		 * @param string $url     Placeholder image URL.
		 * @param int    $user_id User ID, or 0 when it could not be resolved.
		 */
		$placeholder = (string) apply_filters(
			'bndc_avatar_placeholder',
			self::initial_avatar( $user_id ) ?: BNDC_PLUGIN_URL . 'public/assets/images/avatar-placeholder.svg',
			$user_id
		);

		if ( '' !== $placeholder ) {
			$args['url'] = esc_url_raw( $placeholder );

			// Marks the avatar as resolved, so core stops here and never builds
			// a Gravatar URL.
			$args['found_avatar'] = true;
		}

		return $args;
	}

	/**
	 * Query variable the generated avatar is served from.
	 *
	 * The palette these avatars use is bndc_generated_palette(). It used to be
	 * copied into this class as a private const — correctly, and with a comment
	 * saying it was "the same twelve colours the group cards use", which is
	 * exactly the kind of note that stops being true the first time someone
	 * edits one of the two lists.
	 */
	public const AVATAR_QUERY_VAR = 'bndc_avatar';

	/**
	 * URL of the generated initial-and-colour avatar for a member.
	 *
	 * Served from a real URL rather than inlined as a data URI. A data URI is
	 * stripped by esc_url(), which permits only the schemes in
	 * wp_allowed_protocols(), and that call happens in places this plugin does
	 * not control — inside core's get_avatar(), and in theme templates that
	 * escape the result of get_avatar_url(). A normal http URL survives all of
	 * them, and caches, and works in email.
	 *
	 * The v parameter is a short digest of the name and colour, so renaming a
	 * member changes the URL and defeats the year-long cache below.
	 *
	 * @param int $user_id User ID, or 0 when it could not be resolved.
	 * @return string URL, or an empty string when there is no name to take an
	 *                initial from — the caller then uses the plain silhouette.
	 */
	public static function initial_avatar( int $user_id ): string {
		$parts = self::avatar_parts( $user_id );

		if ( ! $parts ) {
			return '';
		}

		return add_query_arg(
			[
				self::AVATAR_QUERY_VAR => $user_id,
				'v'                    => substr( md5( $parts['initial'] . $parts['colour'] ), 0, 8 ),
			],
			home_url( '/' )
		);
	}

	/**
	 * Output the generated avatar and stop.
	 *
	 * Hooked early on init so nothing else renders first.
	 */
	public function maybe_serve_avatar(): void {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- public image, no state change.
		if ( ! isset( $_GET[ self::AVATAR_QUERY_VAR ] ) ) {
			return;
		}

		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$user_id = (int) $_GET[ self::AVATAR_QUERY_VAR ];
		$parts   = self::avatar_parts( $user_id );

		if ( ! $parts ) {
			status_header( 404 );
			exit;
		}

		// Immutable: the URL carries a digest of everything that affects the
		// image, so a changed name yields a different URL rather than a stale
		// cache. Without this every avatar would be a PHP request on every page.
		header( 'Content-Type: image/svg+xml; charset=UTF-8' );
		header( 'Cache-Control: public, max-age=31536000, immutable' );
		header( 'X-Content-Type-Options: nosniff' );

		echo self::avatar_svg( $parts['initial'], $parts['colour'] ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- built below, initial escaped there.
		exit;
	}

	/**
	 * Resolve the initial and colour for a member.
	 *
	 * @return array{initial:string,colour:string}|null Null when there is no
	 *         usable name.
	 */
	private static function avatar_parts( int $user_id ): ?array {
		if ( $user_id < 1 ) {
			return null;
		}

		$user = get_userdata( $user_id );
		$name = $user ? trim( (string) $user->display_name ) : '';

		if ( '' === $name ) {
			return null;
		}

		/*
		 * Take the first character, not the first byte.
		 *
		 * substr() would slice a multi-byte character in half and leave invalid
		 * UTF-8, which htmlspecialchars() then rejects — the avatar came out as
		 * a blank coloured tile for any name not written in Latin script.
		 *
		 * The PCRE /u route is used in preference to mb_substr() because
		 * mbstring is an optional extension and PCRE's UTF-8 support is not.
		 */
		if ( ! preg_match( '/./u', $name, $match ) ) {
			return null;
		}

		$initial = function_exists( 'mb_strtoupper' )
			? mb_strtoupper( $match[0], 'UTF-8' )
			: strtoupper( $match[0] );

		return [
			'initial' => $initial,
			// Seeded by id, not name: two members called "Alex" should not get
			// the same tile. bndc_generated_color() with an integer indexes the
			// palette directly, which is what the removed const did.
			'colour'  => bndc_generated_color( $user_id ),
		];
	}

	/**
	 * The avatar itself.
	 *
	 * Deliberately a full-bleed square, not a circle. Every avatar in the
	 * interface is already rounded by CSS, so a circle baked into the image is
	 * redundant there — and wrong everywhere else: the story tile is a rounded
	 * rectangle, and a circular image inside it left the corners empty with the
	 * circle bulging past the frame.
	 */
	private static function avatar_svg( string $initial, string $colour ): string {
		return sprintf(
			'<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 96 96" width="96" height="96">'
				. '<rect width="96" height="96" fill="%1$s"/>'
				. '<text x="48" y="50" fill="#ffffff" font-family="system-ui,-apple-system,\'Segoe UI\',Roboto,Helvetica,Arial,sans-serif"'
				. ' font-size="46" font-weight="600" text-anchor="middle" dominant-baseline="central">%2$s</text>'
			. '</svg>',
			$colour,
			// A display name can legitimately contain an ampersand, and this
			// goes into XML.
			htmlspecialchars( $initial, ENT_QUOTES | ENT_XML1, 'UTF-8' )
		);
	}

	/**
	 * Resolve a WordPress user ID from the many forms get_avatar() accepts.
	 *
	 * @param mixed $id_or_email User ID, email, WP_User, WP_Post, or WP_Comment.
	 * @return int The user ID, or 0 when it cannot be resolved.
	 */
	private function resolve_user_id( $id_or_email ): int {
		if ( is_numeric( $id_or_email ) ) {
			return (int) $id_or_email;
		}

		if ( $id_or_email instanceof \WP_User ) {
			return (int) $id_or_email->ID;
		}

		if ( $id_or_email instanceof \WP_Post ) {
			return (int) $id_or_email->post_author;
		}

		if ( $id_or_email instanceof \WP_Comment ) {
			if ( ! empty( $id_or_email->user_id ) ) {
				return (int) $id_or_email->user_id;
			}
			if ( ! empty( $id_or_email->comment_author_email ) ) {
				$user = get_user_by( 'email', $id_or_email->comment_author_email );
				return $user ? (int) $user->ID : 0;
			}
			return 0;
		}

		if ( is_string( $id_or_email ) && is_email( $id_or_email ) ) {
			$user = get_user_by( 'email', $id_or_email );
			return $user ? (int) $user->ID : 0;
		}

		return 0;
	}

	// -------------------------------------------------------------------------
	// REST handlers
	// -------------------------------------------------------------------------

	public function rest_get_profile( \WP_REST_Request $request ): \WP_REST_Response|\WP_Error {
		$user_id = (int) $request->get_param( 'id' );
		$user    = get_userdata( $user_id );

		if ( ! $user ) {
			return new \WP_Error( 'bndc_user_not_found', __( 'User not found.', 'bandhan-community' ), [ 'status' => 404 ] );
		}

		$profile_data = $this->repository->get_profile( $user_id );

		// Respect field privacy in the REST payload: values the current
		// viewer isn't allowed to see are blanked (shape unchanged).
		$engine    = Fields\ProfileFieldsEngine::instance();
		$viewer_id = get_current_user_id();
		$stored    = $engine->values->for_user( $user_id );
		$fields    = array_map( static function ( array $row ) use ( $engine, $stored, $user_id, $viewer_id ): array {
			$field_id = (int) ( $row['field_id'] ?? 0 );
			$field    = $engine->fields->find( $field_id );
			if ( $field && ! $engine->privacy->can_view( $field, $stored[ $field_id ]['privacy'] ?? null, $user_id, $viewer_id ) ) {
				$row['value'] = '';
			}
			return $row;
		}, $profile_data['fields'] ?? [] );

		$data = [
			'id'           => $user_id,
			'name'         => $user->display_name,
			'username'     => $user->user_login,
			'avatar_url'   => $this->avatar_handler->get_avatar_url( $user_id ),
			'bio'          => $profile_data['bio'] ?? '',
			'fields'       => $fields,
			'friend_count' => $this->repository->get_friend_count( $user_id ),
			'post_count'   => $this->repository->get_post_count( $user_id ),
			'group_count'  => $this->repository->get_group_count( $user_id ),
			'joined'       => $user->user_registered,
			// Viewer-relative moderation state, for the profile "..." menu.
			'is_muted'     => $viewer_id ? bndc_is_muted( $viewer_id, $user_id ) : false,
			'is_blocked'   => $viewer_id ? in_array( $user_id, bndc_get_blocked_pair_ids( $viewer_id ), true ) : false,
		];

		/**
		 * Filter the REST API profile response data.
		 *
		 * @since 1.0.0
		 * @param array           $data    Profile data array.
		 * @param int             $user_id The user ID.
		 * @param WP_REST_Request $request The current request.
		 */
		$data = apply_filters( 'bndc_rest_profile_response', $data, $user_id, $request );

		return rest_ensure_response( [
			'success' => true,
			'data'    => $data,
		] );
	}

	public function rest_update_profile( \WP_REST_Request $request ): \WP_REST_Response|\WP_Error {
		$user_id = (int) $request->get_param( 'id' );
		$data    = $request->get_json_params();

		$bio    = isset( $data['bio'] ) ? wp_strip_all_tags( $data['bio'] ) : null;
		$fields = $data['fields'] ?? [];

		/**
		 * Fires before a user profile is updated.
		 *
		 * @since 1.0.0
		 * @param int   $user_id The user ID.
		 * @param array $data    Raw request data.
		 */
		do_action( 'bndc_before_profile_update', $user_id, $data );

		if ( null !== $bio ) {
			/**
			 * Filter bio character limit.
			 *
			 * @since 1.0.0
			 * @param int $limit   Character limit (default 200, configurable in the admin settings).
			 * @param int $user_id The user ID.
			 */
			$limit = (int) apply_filters( 'bndc_profile_bio_limit', (int) get_option( 'bndc_profile_bio_limit', 200 ), $user_id );
			$bio   = mb_substr( $bio, 0, $limit );

			$this->repository->update_bio( $user_id, $bio );
		}

		if ( $fields && is_array( $fields ) ) {
			// Same payload shape as before (field_id => value), now routed
			// through the Profile Fields engine: per-type sanitising +
			// validation (required/length/regex/unique) + member privacy.
			// Unknown/disabled ids are ignored, exactly like the old path.
			$saved = Fields\ProfileFieldsEngine::instance()->save_profile_fields(
				$user_id,
				$fields,
				is_array( $data['fields_privacy'] ?? null ) ? $data['fields_privacy'] : []
			);
			if ( is_wp_error( $saved ) ) {
				return $saved;
			}
		}

		// --- Core identity fields (wp_update_user) ------------------------------
		$userdata = [ 'ID' => $user_id ];
		if ( isset( $data['display_name'] ) && '' !== trim( (string) $data['display_name'] ) ) {
			$userdata['display_name'] = sanitize_text_field( $data['display_name'] );
		}
		if ( isset( $data['first_name'] ) ) {
			$userdata['first_name'] = sanitize_text_field( $data['first_name'] );
		}
		if ( isset( $data['last_name'] ) ) {
			$userdata['last_name'] = sanitize_text_field( $data['last_name'] );
		}
		if ( isset( $data['nickname'] ) && '' !== trim( (string) $data['nickname'] ) ) {
			$userdata['nickname'] = sanitize_text_field( $data['nickname'] );
		}
		if ( isset( $data['website'] ) ) {
			$userdata['user_url'] = esc_url_raw( $data['website'] );
		}
		if ( count( $userdata ) > 1 ) {
			$result = wp_update_user( $userdata );
			if ( is_wp_error( $result ) ) {
				return new \WP_Error( 'bndc_update_failed', $result->get_error_message(), [ 'status' => 400 ] );
			}
		}

		// --- Profile meta fields ------------------------------------------------
		$text_meta = [ 'headline' => 'bndc_headline', 'location' => 'bndc_location' ];
		foreach ( $text_meta as $key => $meta ) {
			if ( array_key_exists( $key, $data ) ) {
				update_user_meta( $user_id, $meta, sanitize_text_field( (string) $data[ $key ] ) );
			}
		}
		// Social handles/URLs stored as plain text (may be @handle or full URL).
		$social = [ 'social_x', 'social_instagram', 'social_linkedin', 'social_github' ];
		foreach ( $social as $key ) {
			if ( array_key_exists( $key, $data ) ) {
				update_user_meta( $user_id, 'bndc_' . $key, sanitize_text_field( (string) $data[ $key ] ) );
			}
		}

		/**
		 * Fires after a user profile is updated.
		 *
		 * @since 1.0.0
		 * @param int   $user_id The user ID.
		 * @param array $data    The update data.
		 */
		do_action( 'bndc_after_profile_update', $user_id, $data );

		$fresh = get_userdata( $user_id );
		return rest_ensure_response( [
			'success' => true,
			'data'    => [
				'display_name' => $fresh ? $fresh->display_name : '',
				'bio'          => (string) get_user_meta( $user_id, 'bndc_bio', true ),
			],
		] );
	}

	public function rest_can_update_profile( \WP_REST_Request $request ): bool|\WP_Error {
		$user_id = (int) $request->get_param( 'id' );

		if ( ! is_user_logged_in() ) {
			return new \WP_Error( 'bndc_not_logged_in', __( 'You must be logged in.', 'bandhan-community' ), [ 'status' => 401 ] );
		}

		if ( get_current_user_id() !== $user_id && ! current_user_can( 'manage_options' ) ) {
			return new \WP_Error( 'bndc_forbidden', __( 'You cannot edit this profile.', 'bandhan-community' ), [ 'status' => 403 ] );
		}

		return true;
	}

	public function rest_get_friends( \WP_REST_Request $request ): \WP_REST_Response|\WP_Error {
		$user_id = (int) $request->get_param( 'id' );
		// Friend lists are for signed-in members of an existing user only.
		if ( ! is_user_logged_in() ) {
			return new \WP_Error( 'bndc_not_logged_in', __( 'You must be logged in.', 'bandhan-community' ), [ 'status' => 401 ] );
		}
		if ( ! get_userdata( $user_id ) ) {
			return new \WP_Error( 'bndc_not_found', __( 'User not found.', 'bandhan-community' ), [ 'status' => 404 ] );
		}
		if ( ! bndc_user_can_view_friend_list( $user_id ) ) {
			return bndc_forbidden_error();
		}
		$friends = $this->repository->get_friends( $user_id );

		return rest_ensure_response( [
			'success' => true,
			'data'    => $friends,
		] );
	}

	// -------------------------------------------------------------------------
	// Rewrite rules for /members/{username}/
	// -------------------------------------------------------------------------

	public function add_rewrite_rules(): void {
		add_rewrite_rule( '^members/([^/]+)/?$', 'index.php?bndc_member=$matches[1]', 'top' );
		add_rewrite_rule( '^members/([^/]+)/([^/]+)/?$', 'index.php?bndc_member=$matches[1]&bndc_profile_tab=$matches[2]', 'top' );
	}

	/**
	 * @param string[] $vars
	 * @return string[]
	 */
	public function add_query_vars( array $vars ): array {
		$vars[] = 'bndc_member';
		$vars[] = 'bndc_profile_tab';
		return $vars;
	}

	/**
	 * @param string $template
	 * @return string
	 */
	public function load_profile_template( string $template ): string {
		if ( ! get_query_var( 'bndc_member' ) ) {
			return $template;
		}

		// Theme override: theme authors can create bandhan-community/profile-page.php
		// which should call get_header(), the profile template, then get_footer().
		$custom = locate_template( 'bandhan-community/profile-page.php' );
		if ( $custom ) {
			return $custom;
		}

		// Default: use the plugin's full-page wrapper (includes get_header/footer).
		$wrapper = BNDC_PLUGIN_DIR . 'public/views/profile/profile-page.php';
		return file_exists( $wrapper ) ? $wrapper : $template;
	}

	// -------------------------------------------------------------------------
	// Shortcodes
	// -------------------------------------------------------------------------

	public function render_profile_shortcode( array $atts ): string {
		ob_start();
		bndc_get_template( 'profile/profile.php', [ 'atts' => $atts ] );
		return (string) ob_get_clean();
	}

	public function render_members_shortcode( array $atts ): string {
		ob_start();
		bndc_get_template( 'profile/members.php', [ 'atts' => $atts ] );
		return (string) ob_get_clean();
	}

	// -------------------------------------------------------------------------
	// Profile completion widget
	// -------------------------------------------------------------------------

	/**
	 * Render the profile completion widget in the right sidebar.
	 *
	 * Hooked on `bndc_dashboard_widgets`. Hidden when the user is not logged in
	 * or when the profile is already 100 % complete.
	 */
	public function render_completion_widget(): void {
		if ( ! is_user_logged_in() ) {
			return;
		}

		$user_id = get_current_user_id();
		$user    = get_userdata( $user_id );
		if ( ! $user ) {
			return;
		}

		// ---- collect field states ----
		$checks = [
			'photo'    => [
				'label' => __( 'Add a profile photo', 'bandhan-community' ),
				'done'  => '' !== (string) get_user_meta( $user_id, 'bndc_avatar_url', true ),
			],
			'cover'    => [
				'label' => __( 'Upload a cover photo', 'bandhan-community' ),
				'done'  => '' !== (string) get_user_meta( $user_id, 'bndc_cover_url', true ),
			],
			'name'     => [
				'label' => __( 'Set your full name', 'bandhan-community' ),
				'done'  => '' !== trim( (string) get_user_meta( $user_id, 'first_name', true ) )
				        || $user->display_name !== $user->user_login,
			],
			'bio'      => [
				'label' => __( 'Write a short bio', 'bandhan-community' ),
				'done'  => '' !== (string) get_user_meta( $user_id, 'bndc_bio', true ),
			],
			'headline' => [
				'label' => __( 'Add a headline', 'bandhan-community' ),
				'done'  => '' !== (string) get_user_meta( $user_id, 'bndc_headline', true ),
			],
			'location' => [
				'label' => __( 'Add your location', 'bandhan-community' ),
				'done'  => '' !== (string) get_user_meta( $user_id, 'bndc_location', true ),
			],
			'social'   => [
				'label' => __( 'Connect a social link', 'bandhan-community' ),
				'done'  => '' !== (string) get_user_meta( $user_id, 'bndc_social_x', true )
				        || '' !== (string) get_user_meta( $user_id, 'bndc_social_instagram', true )
				        || '' !== (string) get_user_meta( $user_id, 'bndc_social_linkedin', true )
				        || '' !== (string) get_user_meta( $user_id, 'bndc_social_github', true ),
			],
		];

		$total    = count( $checks );
		$complete = count( array_filter( $checks, static fn( $c ) => $c['done'] ) );
		$done_all = $complete >= $total;
		$percent  = (int) round( $complete / $total * 100 );

		// Base edit-tab URL — use the canonical helper so the path is always
		// constructed from the site root, never concatenated onto a current URL.
		$base_url = bndc_member_url( $user->user_nicename, 'edit' );

		// Per-field deep-link anchors — map to the input IDs in the edit form.
		$check_urls = [
			'photo'    => esc_url( $base_url ),                    // avatar overlay is in profile header
			'cover'    => esc_url( $base_url ),                    // cover overlay is in profile header
			'name'     => esc_url( $base_url . '#bc-pf-first' ),
			'bio'      => esc_url( $base_url . '#bc-pf-bio' ),
			'headline' => esc_url( $base_url . '#bc-pf-headline' ),
			'location' => esc_url( $base_url . '#bc-pf-loc' ),
			'social'   => esc_url( $base_url . '#bc-pf-x' ),
		];

		// SVG ring dimensions.
		$radius        = 38;
		$circumference = round( 2 * M_PI * $radius, 2 ); // ≈ 238.76
		$offset        = round( $circumference * ( 1 - $percent / 100 ), 2 );

		// ---- CSS (printed once per page) ----
		static $css_printed = false;
		if ( ! $css_printed ) {
			$css_printed = true;
			bndc_inline_add( '
.bc-completion__ring-wrap{display:flex;justify-content:center;padding:18px 0 8px}
.bc-completion__ring{position:relative;width:96px;height:96px}
.bc-completion__ring svg{transform:rotate(-90deg);display:block}
.bc-completion__ring-text{position:absolute;inset:0;display:flex;align-items:center;justify-content:center;pointer-events:none}
.bc-completion__pct{font-size:24px;font-weight:800;line-height:1;color:var(--bc-primary,#2563eb)}
.bc-completion__subhead{text-align:center;padding:4px 0 14px}
.bc-completion__count{font-size:12px;color:var(--bc-text-muted,#9ca3af);margin:0}
.bc-completion__count strong{color:var(--bc-text,#374151);font-weight:600}
.bc-completion__list{display:flex;flex-direction:column;gap:1px}
.bc-completion__item{display:flex;align-items:center;gap:10px;padding:6px 4px;border-radius:8px;font-size:13px;text-decoration:none;transition:background .15s}
.bc-completion__item--pending{color:var(--bc-text,#111827)}
.bc-completion__item--pending:hover{background:var(--bc-surface-alt,#f3f4f6)}
.bc-completion__item--done{color:var(--bc-text-muted,#9ca3af)}
.bc-completion__icon{width:20px;height:20px;border-radius:50%;flex-shrink:0;display:flex;align-items:center;justify-content:center;transition:background .15s}
.bc-completion__icon--done{background:var(--bc-primary,#2563eb);color:#fff}
.bc-completion__icon--todo{background:transparent;border:1.5px dashed var(--bc-border,#d1d5db)}
.bc-completion__cta{display:flex;align-items:center;justify-content:center;gap:6px;margin:14px 0 2px;padding:9px 16px;background:var(--bc-primary,#2563eb);color:#fff!important;border-radius:10px;font-size:13px;font-weight:600;text-decoration:none!important;transition:opacity .15s}
.bc-completion__cta:hover{opacity:.88}
.bc-completion__cta svg{flex-shrink:0}
.bc-completion__success{text-align:center;padding:6px 4px 2px}
.bc-completion__success-ring{width:56px;height:56px;border-radius:50%;background:var(--bc-primary,#2563eb);display:flex;align-items:center;justify-content:center;margin:10px auto 12px}
.bc-completion__success-title{font-size:14px;font-weight:700;color:var(--bc-text,#111827);margin:0 0 4px}
.bc-completion__success-sub{font-size:12px;color:var(--bc-text-muted,#9ca3af);margin:0 0 14px}
.bc-completion__profile-link{display:inline-flex;align-items:center;gap:5px;font-size:12px;color:var(--bc-primary,#2563eb);text-decoration:none;font-weight:500}
.bc-completion__profile-link:hover{text-decoration:underline}
', 'style' );
		}

		echo '<div class="bc-dash-card bc-dash-card--pad bc-completion">';
		echo '<p class="bc-dash-eyebrow">' . esc_html__( 'Profile strength', 'bandhan-community' ) . '</p>';

		if ( $done_all ) {
			// ---- 100% success state ----
			echo '<div class="bc-completion__success">';
			echo '<div class="bc-completion__success-ring">';
			echo '<svg width="26" height="26" viewBox="0 0 26 26" fill="none" aria-hidden="true"><path d="M5 13l5.5 5.5L21 7" stroke="#fff" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round"/></svg>';
			echo '</div>';
			echo '<p class="bc-completion__success-title">' . esc_html__( 'Profile complete!', 'bandhan-community' ) . '</p>';
			printf(
				'<p class="bc-completion__success-sub">%s</p>',
				esc_html( sprintf(
					/* translators: %d: total fields */
					__( 'All %d fields are filled in. Great job!', 'bandhan-community' ),
					$total
				) )
			);
			echo '<a class="bc-completion__profile-link" href="' . esc_url( $base_url ) . '">';
			echo esc_html__( 'View your profile', 'bandhan-community' );
			echo ' <svg width="12" height="12" viewBox="0 0 12 12" fill="none" aria-hidden="true"><path d="M2.5 6h7M6.5 3l3 3-3 3" stroke="currentColor" stroke-width="1.4" stroke-linecap="round" stroke-linejoin="round"/></svg>';
			echo '</a>';
			echo '</div>';
		} else {
			// ---- Circular progress ring ----
			echo '<div class="bc-completion__ring-wrap">';
			echo '<div class="bc-completion__ring">';
			echo '<svg width="96" height="96" viewBox="0 0 96 96" aria-hidden="true">';
			echo '<circle cx="48" cy="48" r="' . esc_attr( (string) $radius ) . '" fill="none" stroke="var(--bc-surface-alt,#e5e7eb)" stroke-width="7"/>';
			echo '<circle cx="48" cy="48" r="' . esc_attr( (string) $radius ) . '" fill="none" stroke="var(--bc-primary,#2563eb)" stroke-width="7"';
			echo ' stroke-linecap="round" stroke-dasharray="' . esc_attr( (string) $circumference ) . '" stroke-dashoffset="' . esc_attr( (string) $offset ) . '"';
			echo ' style="transition:stroke-dashoffset .6s ease"/>';
			echo '</svg>';
			echo '<div class="bc-completion__ring-text">';
			echo '<span class="bc-completion__pct">' . (int) $percent . '%</span>';
			echo '</div>';
			echo '</div>';
			echo '</div>';

			// Count below ring — e.g. "2 of 7 fields complete".
			echo '<div class="bc-completion__subhead">';
			echo '<p class="bc-completion__count">';
			printf(
				/* translators: 1: completed, 2: total */
				esc_html__( '%1$d of %2$d fields complete', 'bandhan-community' ),
				(int) $complete,
				(int) $total
			);
			echo '</p>';
			echo '</div>';

			// Checklist — each pending item links directly to its field.
			echo '<div class="bc-completion__list">';
			foreach ( $checks as $key => $check ) {
				$done     = (bool) $check['done'];
				$item_url = $check_urls[ $key ] ?? esc_url( $base_url );
				if ( $done ) {
					echo '<span class="bc-completion__item bc-completion__item--done">';
				} else {
					echo '<a class="bc-completion__item bc-completion__item--pending" href="' . esc_url( $item_url ) . '">';
				}
				echo '<span class="bc-completion__icon ' . ( $done ? 'bc-completion__icon--done' : 'bc-completion__icon--todo' ) . '">';
				if ( $done ) {
					echo '<svg width="11" height="11" viewBox="0 0 11 11" fill="none" aria-hidden="true"><path d="M2 5.5l2.5 2.5L9 3" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round"/></svg>';
				}
				echo '</span>';
				echo '<span>' . esc_html( $check['label'] ) . '</span>';
				echo $done ? '</span>' : '</a>';
			}
			echo '</div>';

			// CTA button.
			echo '<a class="bc-completion__cta" href="' . esc_url( $base_url ) . '">';
			echo esc_html__( 'Complete your profile', 'bandhan-community' );
			echo ' <svg width="14" height="14" viewBox="0 0 14 14" fill="none" aria-hidden="true"><path d="M3 7h8M8 4l3 3-3 3" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round"/></svg>';
			echo '</a>';
		}

		echo '</div>';
	}

	// -------------------------------------------------------------------------
	// AJAX
	// -------------------------------------------------------------------------

	public function handle_profile_update(): void {
		check_ajax_referer( 'bndc_profile_nonce', 'nonce' );

		if ( ! is_user_logged_in() ) {
			wp_send_json_error( [ 'message' => __( 'Not logged in.', 'bandhan-community' ) ], 401 );
		}

		wp_send_json_success( [ 'message' => __( 'Profile updated.', 'bandhan-community' ) ] );
	}
}
