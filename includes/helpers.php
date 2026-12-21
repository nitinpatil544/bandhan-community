<?php
/**
 * Bandhan Community global helper functions.
 *
 * Loaded via Composer's autoload.files, so these functions are available
 * everywhere without requiring a specific class instance.
 *
 * @package Bandhan Community
 */

declare( strict_types=1 );

defined( 'ABSPATH' ) || exit;

if ( ! function_exists( 'bndc_member_url' ) ) {
	/**
	 * Build a canonical member profile URL from the site root.
	 *
	 * Always constructs the URL as home_url('/members/{username}/{tab}/') so
	 * it is never relative to the current page and cannot produce stacked
	 * path segments such as /members/puja/media/about/media/.
	 *
	 * @param string $username WordPress user_nicename / login slug.
	 * @param string $tab      Optional tab slug (e.g. 'about', 'media', 'edit').
	 *                         Omit or pass '' for the base profile URL.
	 * @return string Absolute URL with trailing slash.
	 */
	function bndc_member_url( string $username, string $tab = '' ): string {
		$path = '/members/' . rawurlencode( $username ) . '/';
		if ( '' !== $tab ) {
			$path .= sanitize_key( $tab ) . '/';
		}
		return trailingslashit( home_url( $path ) );
	}
}

if ( ! function_exists( 'bndc_group_url' ) ) {
	/**
	 * Build a canonical group URL from the site root.
	 *
	 * Always constructs the URL as home_url('/groups/{slug}/{tab}/') so it
	 * is never relative to the current page and cannot produce stacked path
	 * segments such as /groups/my-group/media/members/media/.
	 *
	 * @param string $slug Group slug stored in bndc_groups.slug.
	 * @param string $tab  Optional tab slug (e.g. 'about', 'media', 'manage').
	 *                     Omit or pass '' for the base group URL.
	 * @return string Absolute URL with trailing slash.
	 */
	function bndc_group_url( string $slug, string $tab = '' ): string {
		$path = '/groups/' . rawurlencode( $slug ) . '/';
		if ( '' !== $tab ) {
			$path .= sanitize_key( $tab ) . '/';
		}
		return trailingslashit( home_url( $path ) );
	}
}

if ( ! function_exists( 'bndc_get_template' ) ) {
	/**
	 * Load a plugin template, with theme override support.
	 *
	 * Theme authors can override any plugin template by creating a file at:
	 *   {theme}/bandhan-community/{template}.php
	 *
	 * @param string               $template Relative template path (e.g. 'feed/feed.php').
	 * @param array<string, mixed> $args     Variables to extract into the template scope.
	 */
	function bndc_get_template( string $template, array $args = [] ): void {
		// Allow themes to override templates.
		$theme_override = locate_template( 'bandhan-community/' . $template );

		if ( $theme_override ) {
			$file = $theme_override;
		} else {
			$file = BNDC_PLUGIN_DIR . 'public/views/' . $template;
		}

		/**
		 * Filter the resolved template file path.
		 *
		 * @since 1.0.0
		 * @param string               $file     Absolute path to the template file.
		 * @param string               $template Relative template path.
		 * @param array<string, mixed> $args     Template variables.
		 */
		$file = (string) apply_filters( 'bndc_template_path', $file, $template, $args );

		if ( ! file_exists( $file ) ) {
			return;
		}

		// Extract $args into local scope for the template.
		if ( $args ) {
			// phpcs:ignore WordPress.PHP.DontExtract.extract_extract
			extract( $args, EXTR_SKIP );
		}

		// phpcs:ignore WordPressVIPMinimum.Files.IncludingFile.UsingVariable
		include $file;
	}
}

if ( ! function_exists( 'bndc_get_template_part' ) ) {
	/**
	 * Load a partial template part (similar to get_template_part()).
	 *
	 * @param string               $slug Partial slug (e.g. 'feed/activity-item').
	 * @param array<string, mixed> $args Variables for the template.
	 */
	function bndc_get_template_part( string $slug, array $args = [] ): void {
		bndc_get_template( $slug . '.php', $args );
	}
}

if ( ! function_exists( 'bndc_current_user_id' ) ) {
	/**
	 * Typed alias for get_current_user_id().
	 */
	function bndc_current_user_id(): int {
		return (int) get_current_user_id();
	}
}

if ( ! function_exists( 'bndc_pro_url' ) ) {
	/**
	 * URL of the page where the Bandhan Community Pro add-on is offered.
	 * Empty by default, so no upgrade link is shown until a real page exists.
	 *
	 * @since 1.0.0
	 */
	function bndc_pro_url(): string {
		return (string) apply_filters( 'bndc_pro_url', '' );
	}
}

if ( ! function_exists( 'bndc_rest_public_permission' ) ) {
	/**
	 * REST permission callback for intentionally public routes (reads, plus the
	 * rate-limited ad impression counter).
	 *
	 * Used instead of __return_true so every public route is easy to find and
	 * audit. Routes using it expose only data the visitor may already see on the
	 * public site; each handler still applies its own privacy checks (profile
	 * field privacy, group visibility, blocked users, held content) before it
	 * returns anything. Routes that create or change member content never use this callback.
	 *
	 * @return bool Always true.
	 */
	function bndc_rest_public_permission(): bool {
		return true;
	}
}

if ( ! function_exists( 'bndc_brand_mark_url' ) ) {
	/**
	 * URL of the Bandhan Community mark (two linked rings), or '' if missing.
	 *
	 * @since 1.0.0
	 */
	function bndc_brand_mark_url(): string {
		$file = BNDC_PLUGIN_DIR . 'public/assets/images/menu-icon.svg';
		return file_exists( $file )
			? BNDC_PLUGIN_URL . 'public/assets/images/menu-icon.svg?ver=' . filemtime( $file )
			: '';
	}
}

if ( ! function_exists( 'bndc_admin_menu_icon' ) ) {
	/**
	 * Icon for the Bandhan Community item in the WordPress admin menu.
	 *
	 * Two linked rings (coral and amber), served as an image so the colours
	 * are kept. Falls back to a dashicon if the file is missing.
	 *
	 * @since 1.0.0
	 */
	function bndc_admin_menu_icon(): string {
		$icon = '' !== bndc_brand_mark_url() ? bndc_brand_mark_url() : 'dashicons-groups';

		/**
		 * Filters the admin menu icon (a dashicon class or an image URL).
		 *
		 * @since 1.0.0
		 * @param string $icon Icon value passed to add_menu_page().
		 */
		return (string) apply_filters( 'bndc_admin_menu_icon', $icon );
	}
}

if ( ! function_exists( 'bndc_docs_url' ) ) {
	/**
	 * URL of the plugin documentation.
	 *
	 * @since 1.0.0
	 */
	function bndc_docs_url(): string {
		return (string) apply_filters( 'bndc_docs_url', 'https://github.com/nitinpatil544/bandhan-community' );
	}
}

if ( ! function_exists( 'bndc_is_pro' ) ) {
	/**
	 * Whether an add-on has unlocked its extra features.
	 *
	 * The free plugin contains no licence logic. An add-on such as
	 * Bandhan Community Pro reports its own status through this filter.
	 *
	 * @since 1.0.0
	 * @return bool True when an add-on reports itself as active.
	 */
	function bndc_is_pro(): bool {
		/**
		 * Filter whether an add-on has unlocked its extra features.
		 *
		 * @since 1.0.0
		 * @param bool $is_pro Default false.
		 */
		return (bool) apply_filters( 'bndc_is_pro', false );
	}
}

if ( ! function_exists( 'bndc_media_document_types' ) ) {
	/**
	 * Document types that members may attach (PDF, Office, text and CSV by default).
	 *
	 * Photos, GIFs, videos and these documents are supported out of the box. A
	 * site can narrow or extend the list with the filter below.
	 *
	 * @since 1.0.0
	 * @return array{mimes: array<string,string>, extensions: string[]}
	 */
	function bndc_media_document_types(): array {
		/**
		 * Filter the document types that can be attached to posts.
		 *
		 * @since 1.0.0
		 * @param array $types {
		 *     @type array<string,string> $mimes      MIME type => 'document'.
		 *     @type string[]             $extensions Lower-case extensions without the dot.
		 * }
		 */
		$types = (array) apply_filters(
			'bndc_media_document_types',
			[
				'mimes'      => [
					'application/pdf'    => 'document',
					'application/msword' => 'document',
					'application/vnd.openxmlformats-officedocument.wordprocessingml.document' => 'document',
					'application/vnd.ms-excel' => 'document',
					'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet' => 'document',
					'application/vnd.ms-powerpoint' => 'document',
					'application/vnd.openxmlformats-officedocument.presentationml.presentation' => 'document',
					'text/plain'         => 'document',
					'text/csv'           => 'document',
				],
				'extensions' => [ 'pdf', 'doc', 'docx', 'xls', 'xlsx', 'ppt', 'pptx', 'txt', 'csv' ],
			]
		);

		return [
			'mimes'      => isset( $types['mimes'] ) ? (array) $types['mimes'] : [],
			'extensions' => isset( $types['extensions'] ) ? array_values( array_map( 'strtolower', (array) $types['extensions'] ) ) : [],
		];
	}
}

if ( ! function_exists( 'bndc_media_files_enabled' ) ) {
	/**
	 * Whether file / document attachments are available on this site.
	 */
	function bndc_media_files_enabled(): bool {
		$types = bndc_media_document_types();
		return [] !== $types['mimes'] || [] !== $types['extensions'];
	}
}

if ( ! function_exists( 'bndc_context_media_enabled' ) ) {
	/**
	 * Whether media can be attached to comments, forum topics/replies and
	 * direct messages. On by default; a site can turn it off with the filter.
	 *
	 * @since 1.13.0
	 */
	function bndc_context_media_enabled(): bool {
		/**
		 * Filter whether media attachments are allowed on comments, forum
		 * posts and messages.
		 *
		 * @since 1.0.0
		 * @param bool $enabled Default true.
		 */
		return (bool) apply_filters( 'bndc_context_media_enabled', true );
	}
}

if ( ! function_exists( 'bndc_media_accept_attr' ) ) {
	/**
	 * The value for a media upload input's `accept` attribute. Photos and videos
	 * are always allowed; the allowed document types are appended.
	 */
	function bndc_media_accept_attr(): string {
		$accept = 'image/jpeg,image/png,image/webp,image/gif,video/mp4,video/webm,video/ogg';
		if ( bndc_media_files_enabled() ) {
			$types   = bndc_media_document_types();
			$accept .= ',' . implode( ',', array_merge( array_keys( $types['mimes'] ), array_map( static fn( $e ) => '.' . $e, $types['extensions'] ) ) );
		}
		return $accept;
	}
}

if ( ! function_exists( 'bndc_get_user_pref' ) ) {
	/**
	 * Get a member's self-service preference (see MemberSettingsModule).
	 *
	 * @param int    $user_id User ID.
	 * @param string $key     Preference key (without the bndc_pref_ prefix).
	 * @param mixed  $default Fallback if the module is unavailable.
	 * @return mixed
	 */
	function bndc_get_user_pref( int $user_id, string $key, mixed $default = null ): mixed {
		if ( class_exists( \BandhanCommunity\Modules\MemberSettings\MemberSettingsModule::class ) ) {
			$prefs = \BandhanCommunity\Modules\MemberSettings\MemberSettingsModule::get( $user_id );
			if ( array_key_exists( $key, $prefs ) ) {
				return $prefs[ $key ];
			}
		}
		return $default;
	}
}

if ( ! function_exists( 'bndc_is_user_online' ) ) {
	/**
	 * Whether a user has been active within the online window.
	 *
	 * Presence is recorded in the `bndc_last_active_ts` user meta on each
	 * authenticated page load (see Plugin::track_user_presence()). A user
	 * with no recorded activity is considered offline.
	 *
	 * @param int $user_id User ID to check.
	 */
	function bndc_is_user_online( int $user_id ): bool {
		if ( $user_id <= 0 ) {
			return false;
		}

		$last = (int) get_user_meta( $user_id, 'bndc_last_active_ts', true );

		if ( $last <= 0 ) {
			return false;
		}

		/**
		 * Filter the window (in seconds) a user is considered "online" after
		 * their last recorded activity.
		 *
		 * @since 1.1.0
		 * @param int $seconds Default 5 minutes.
		 */
		$window = (int) apply_filters( 'bndc_online_window_seconds', 5 * MINUTE_IN_SECONDS );

		return ( time() - $last ) <= $window;
	}
}

if ( ! function_exists( 'bndc_nonce_field' ) ) {
	/**
	 * Output a hidden nonce field for plugin forms.
	 *
	 * @param string $action Nonce action name.
	 */
	function bndc_nonce_field( string $action ): void {
		wp_nonce_field( $action, 'bndc_nonce', false );
	}
}

if ( ! function_exists( 'bndc_verify_nonce' ) ) {
	/**
	 * Verify a plugin nonce and die on failure.
	 *
	 * @param string $action Nonce action name.
	 */
	function bndc_verify_nonce( string $action ): void {
		$nonce = sanitize_text_field( wp_unslash( $_REQUEST['bndc_nonce'] ?? $_REQUEST['nonce'] ?? '' ) );
		if ( ! wp_verify_nonce( $nonce, $action ) ) {
			wp_die( esc_html__( 'Security check failed.', 'bandhan-community' ), 403 );
		}
	}
}

if ( ! function_exists( 'bndc_esc_avatar_url' ) ) {
	/**
	 * Escape an avatar URL.
	 *
	 * A thin wrapper over esc_url(). It exists so avatar output has one place
	 * to change: an earlier version served generated avatars as data: URIs,
	 * which esc_url() strips, and every printer had to be found and corrected
	 * one at a time. Generated avatars are now plain URLs and no exception is
	 * needed, but the seam is worth keeping.
	 *
	 * @param string $url Avatar URL.
	 */
	function bndc_esc_avatar_url( string $url ): string {
		return esc_url( $url );
	}
}

if ( ! function_exists( 'bndc_get_user' ) ) {
	/**
	 * A user, or null — never false.
	 *
	 * get_userdata() returns boolean false for a user that does not exist, which
	 * reads as "no user" and behaves like it in every truthiness test, so the
	 * difference is invisible right up until the value reaches a parameter typed
	 * ?WP_User. Then it is a fatal TypeError, and because the request dies
	 * mid-response the caller sees a 500 with no JSON — which in the notifications
	 * list showed up as a permanently empty list beside a non-zero unread badge,
	 * the count and the list being two different endpoints.
	 *
	 * Rows referencing a since-deleted member are normal: members get deleted,
	 * and an imported community can name actors that were never created here.
	 * So the null case is expected and must be representable.
	 *
	 * @since 1.0.0
	 */
	function bndc_get_user( int $user_id ): ?\WP_User {
		if ( $user_id < 1 ) {
			return null;
		}

		$user = get_userdata( $user_id );

		return $user instanceof \WP_User ? $user : null;
	}
}

if ( ! function_exists( 'bndc_avatar' ) ) {
	/**
	 * Output a user avatar img tag with fallback initials.
	 *
	 * @param int    $user_id
	 * @param int    $size    Pixel size.
	 * @param string $class   Extra CSS classes.
	 */
	function bndc_avatar( int $user_id, int $size = 40, string $class = '' ): void {
		$url  = get_avatar_url( $user_id, [ 'size' => $size ] );
		$user = get_userdata( $user_id );
		$name = $user ? esc_attr( $user->display_name ) : '';
		$css  = trim( 'bc-avatar ' . $class );

		printf(
			'<img src="%s" alt="%s" width="%d" height="%d" class="%s" loading="lazy">',
			bndc_esc_avatar_url( $url ), // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped by bndc_esc_avatar_url().
			esc_attr( $name ),
			absint( $size ),
			absint( $size ),
			esc_attr( $css )
		);
	}
}

if ( ! function_exists( 'bndc_rate_limit' ) ) {
	/**
	 * Fixed-window rate limiter for write actions (posting, messaging,
	 * registering, reporting, …). Returns true when the action may proceed,
	 * or a WP_Error (HTTP 429) when the caller has exceeded the window.
	 *
	 * Keyed per logged-in user, falling back to the client IP for guests
	 * (REMOTE_ADDR only — proxy headers are spoofable and deliberately not
	 * trusted). Counters live in transients, so persistent object caches are
	 * used automatically when present.
	 *
	 * Administrators (manage_options) are exempt, and the whole mechanism
	 * can be disabled or tuned per-action with the filters below.
	 *
	 * @param string $action  Action slug, e.g. 'post_create'.
	 * @param int    $limit   Max actions per window.
	 * @param int    $window  Window length in seconds.
	 * @return true|\WP_Error
	 */
	function bndc_rate_limit( string $action, int $limit, int $window ) {
		/**
		 * Master switch for Bandhan Community rate limiting.
		 *
		 * @since 1.0.0
		 * @param bool $enabled Default true.
		 */
		if ( ! (bool) apply_filters( 'bndc_rate_limiting_enabled', true ) ) {
			return true;
		}

		if ( function_exists( 'current_user_can' ) && current_user_can( 'manage_options' ) ) {
			return true;
		}

		/**
		 * Tune a specific action's limit/window.
		 *
		 * @since 1.0.0
		 * @param array{limit:int, window:int} $config Current config.
		 * @param string                       $action The action slug.
		 */
		$config = (array) apply_filters( 'bndc_rate_limit_config', [ 'limit' => $limit, 'window' => $window ], $action );
		$limit  = max( 1, (int) ( $config['limit'] ?? $limit ) );
		$window = max( 1, (int) ( $config['window'] ?? $window ) );

		$key   = bndc_rate_limit_key( $action );
		$count = (int) get_transient( $key );

		if ( $count >= $limit ) {
			return new \WP_Error(
				'bndc_rate_limited',
				__( 'You are doing that too often. Please wait a moment and try again.', 'bandhan-community' ),
				[ 'status' => 429 ]
			);
		}

		// Not atomic (get+set), which is acceptable here: a rare lost
		// increment under heavy concurrency only makes the limit slightly
		// more permissive, never stricter.
		set_transient( $key, $count + 1, $window );

		return true;
	}
}

if ( ! function_exists( 'bndc_rate_limit_key' ) ) {
	/**
	 * Transient key identifying "who" for a rate-limited action: the
	 * logged-in user ID, or a hash of the client IP for guests.
	 *
	 * REMOTE_ADDR only by default — proxy headers are spoofable and are
	 * deliberately not trusted. Sites behind a trusted reverse proxy or CDN
	 * (where REMOTE_ADDR is the proxy and all guests would otherwise share
	 * one counter) should supply the real client IP:
	 *
	 *   add_filter( 'bndc_rate_limit_identity', function () {
	 *       return $_SERVER['HTTP_CF_CONNECTING_IP'] ?? $_SERVER['REMOTE_ADDR'];
	 *   } );
	 */
	function bndc_rate_limit_key( string $action ): string {
		$uid = get_current_user_id();

		if ( $uid > 0 ) {
			$who = 'u' . $uid;
		} else {
			/**
			 * Filter the identity string used for guest rate limiting.
			 *
			 * @since 1.0.0
			 * @param string $identity Default: the REMOTE_ADDR client IP.
			 */
			$remote_addr = isset( $_SERVER['REMOTE_ADDR'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ) ) : '';
			$identity    = (string) apply_filters( 'bndc_rate_limit_identity', $remote_addr );
			$who      = 'ip' . md5( $identity );
		}

		return 'bndc_rl_' . sanitize_key( $action ) . '_' . $who;
	}
}

if ( ! function_exists( 'bndc_rate_limit_reset' ) ) {
	/**
	 * Clear the caller's counter for an action. Used after a SUCCESSFUL
	 * login so only failed attempts accumulate — otherwise an office or
	 * household sharing one IP could be locked out by normal logins.
	 */
	function bndc_rate_limit_reset( string $action ): void {
		delete_transient( bndc_rate_limit_key( $action ) );
	}
}

if ( ! function_exists( 'bndc_get_muted_ids' ) ) {
	/**
	 * IDs of users the given user has muted.
	 *
	 * Mute is one-directional and private (unlike block): the muted user's
	 * posts/comments disappear from the muter's feed, but the muted user is
	 * unaffected and unaware. Stored as a user-meta array — no table needed.
	 *
	 * @param int $user_id The muter.
	 * @return int[]
	 */
	function bndc_get_muted_ids( int $user_id ): array {
		if ( $user_id <= 0 ) {
			return [];
		}
		$ids = get_user_meta( $user_id, 'bndc_muted_users', true );
		return is_array( $ids ) ? array_values( array_filter( array_map( 'intval', $ids ) ) ) : [];
	}
}

if ( ! function_exists( 'bndc_is_muted' ) ) {
	/**
	 * Whether $user_id has muted $target_id.
	 */
	function bndc_is_muted( int $user_id, int $target_id ): bool {
		return in_array( $target_id, bndc_get_muted_ids( $user_id ), true );
	}
}

// -----------------------------------------------------------------------------
// Read authorisation
//
// One place that decides whether somebody may see a group or a post, because
// the alternative was measured and found wanting: the *list* endpoints filtered
// correctly while the single-item endpoints did not, so a private post was
// hidden from the feed and served in full from /feed/{id}. Every rule split
// across two implementations eventually diverges; these exist so the by-id path
// and the list path can never disagree again.
//
// Both are read checks only. Nothing here grants a capability, and the answer is
// always "may this person see it", never "may they change it".
// -----------------------------------------------------------------------------

if ( ! function_exists( 'bndc_user_can_view_group' ) ) {
	/**
	 * Whether a member may see a group at all.
	 *
	 * Public groups are visible to everyone including guests. Private and hidden
	 * groups are visible only to active members — and to administrators, who
	 * need to be able to moderate what they cannot otherwise see.
	 *
	 * The difference between private and hidden is discoverability (whether the
	 * group appears in the directory), not readability, so both are treated the
	 * same here. The directory already excludes them.
	 *
	 * @since 1.0.0
	 * @param object|int $group   Group row, or its id.
	 * @param int|null   $user_id Viewer; defaults to the current user.
	 */
	function bndc_user_can_view_group( $group, ?int $user_id = null ): bool {
		static $cache = [];

		$user_id = null === $user_id ? get_current_user_id() : $user_id;

		if ( is_numeric( $group ) ) {
			$group = ( new \BandhanCommunity\Modules\Groups\GroupRepository() )->get_group( (int) $group );
		}

		if ( ! is_object( $group ) || empty( $group->id ) ) {
			return false;
		}

		$group_id   = (int) $group->id;
		$visibility = (string) ( $group->visibility ?? 'public' );

		if ( 'public' === $visibility ) {
			return true;
		}

		if ( $user_id < 1 ) {
			return false;
		}

		$key = $group_id . ':' . $user_id;

		if ( ! isset( $cache[ $key ] ) ) {
			// Memoised because a feed render can ask about the same group for
			// every item on the page; without it this is one query per post.
			$cache[ $key ] = ( new \BandhanCommunity\Modules\Groups\GroupRepository() )->is_member( $group_id, $user_id )
				|| user_can( $user_id, 'manage_options' );
		}

		/**
		 * Filter whether a member may view a group.
		 *
		 * @since 1.0.0
		 * @param bool   $can_view
		 * @param object $group
		 * @param int    $user_id
		 */
		return (bool) apply_filters( 'bndc_user_can_view_group', $cache[ $key ], $group, $user_id );
	}
}

if ( ! function_exists( 'bndc_user_can_view_activity' ) ) {
	/**
	 * Whether a member may see a single post.
	 *
	 * Mirrors the WHERE clause in FeedRepository::get_feed() exactly:
	 *   public  — everyone
	 *   friends — the author and their friends
	 *   private — the author alone
	 * and on top of that, a post inside a non-public group is readable only by
	 * people who can see the group.
	 *
	 * Administrators are exempt so moderation still works on content that is,
	 * by definition, hidden from them.
	 *
	 * @since 1.0.0
	 * @param object   $activity Activity row.
	 * @param int|null $user_id  Viewer; defaults to the current user.
	 */
	function bndc_user_can_view_activity( $activity, ?int $user_id = null ): bool {
		$user_id = null === $user_id ? get_current_user_id() : $user_id;

		if ( ! is_object( $activity ) || empty( $activity->id ) ) {
			return false;
		}

		$author  = (int) ( $activity->user_id ?? 0 );
		$privacy = (string) ( $activity->privacy ?? 'public' );
		$can     = false;

		$status = (string) ( $activity->status ?? 'published' );

		if ( $user_id > 0 && $user_id === $author ) {
			$can = true;
		} elseif ( $user_id > 0 && user_can( $user_id, 'manage_options' ) ) {
			$can = true;
		} elseif ( 'published' !== $status ) {
			// Drafts, scheduled and held posts are visible to their author
			// and to site administrators only, whatever their privacy is.
			$can = false;
		} elseif ( 'public' === $privacy ) {
			$can = true;
		} elseif ( 'friends' === $privacy && $user_id > 0 ) {
			$can = ( new \BandhanCommunity\Modules\Friends\FriendRepository() )->are_friends( $user_id, $author );
		}
		// 'private' for anyone but the author falls through as false.

		// A member who is blocked by the author (or whom the author blocked)
		// cannot see, react to or comment on the post. Admins are exempt.
		if ( $can && $user_id > 0 && $user_id !== $author && ! user_can( $user_id, 'manage_options' ) ) {
			if ( in_array( $author, bndc_get_blocked_pair_ids( $user_id ), true ) ) {
				$can = false;
			}
		}

		// A group post is gated by the group as well as by its own privacy. Both
		// have to pass: a "public" post inside a private group is public only to
		// the people who can see that group.
		if ( $can && ! empty( $activity->group_id ) ) {
			$can = bndc_user_can_view_group( (int) $activity->group_id, $user_id );
		}

		/**
		 * Filter whether a member may view an activity.
		 *
		 * @since 1.0.0
		 * @param bool   $can_view
		 * @param object $activity
		 * @param int    $user_id
		 */
		return (bool) apply_filters( 'bndc_user_can_view_activity', $can, $activity, $user_id );
	}
}

if ( ! function_exists( 'bndc_is_safe_remote_url' ) ) {
	/**
	 * Whether a URL supplied by a member is safe for the server to request.
	 *
	 * This exists because a push subscription's endpoint is chosen by the
	 * client and later fetched by the server on cron. Without a check, any
	 * logged-in member could point it at http://127.0.0.1:6379/, at a cloud
	 * provider's metadata address, or at an internal admin panel, and have the
	 * site issue requests there on their behalf — a server-side request forgery
	 * whose only prerequisite is an account. Confirmed by storing exactly those
	 * values before this function existed.
	 *
	 * Three gates, in order of cheapness:
	 *
	 * 1. HTTPS only. file://, gopher:// and friends are not transport for
	 *    anything this plugin sends, and plain HTTP would leak the payload.
	 * 2. wp_http_validate_url(), which resolves the host and rejects the
	 *    private and loopback ranges.
	 * 3. An explicit re-check of the resolved address, because core makes an
	 *    exception for the site's own host — reasonable for core's purposes,
	 *    and not something to inherit for a member-supplied URL.
	 *
	 * @since 1.0.0
	 */
	function bndc_is_safe_remote_url( string $url ): bool {
		$url = trim( $url );

		if ( '' === $url || strlen( $url ) > 2000 ) {
			return false;
		}

		$parts = wp_parse_url( $url );

		if ( ! $parts || empty( $parts['host'] ) || ( $parts['scheme'] ?? '' ) !== 'https' ) {
			return false;
		}

		if ( ! wp_http_validate_url( $url ) ) {
			return false;
		}

		$host = $parts['host'];
		$ip   = filter_var( $host, FILTER_VALIDATE_IP ) ? $host : gethostbyname( $host );

		// gethostbyname() hands back the input unchanged when it cannot
		// resolve. A name that does not resolve is not safe to request.
		if ( $ip === $host && ! filter_var( $host, FILTER_VALIDATE_IP ) ) {
			return false;
		}

		$public = filter_var(
			$ip,
			FILTER_VALIDATE_IP,
			FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE
		);

		/**
		 * Filter whether a member-supplied URL may be requested by the server.
		 *
		 * Sites that genuinely need an internal endpoint can allow it here.
		 * Loosening this re-opens an SSRF, so it is deliberately a decision
		 * somebody has to write code to make.
		 *
		 * @since 1.0.0
		 * @param bool   $safe
		 * @param string $url
		 * @param string $ip  Resolved address.
		 */
		return (bool) apply_filters( 'bndc_is_safe_remote_url', false !== $public, $url, (string) $ip );
	}
}

if ( ! function_exists( 'bndc_forbidden_error' ) ) {
	/**
	 * The response for "you may not see this".
	 *
	 * Deliberately 404, not 403. A 403 on /feed/{id} confirms that the post
	 * exists, which lets anyone enumerate ids to learn how much private content
	 * a member has and when they posted it. Refusing to distinguish "no such
	 * post" from "not yours" gives that away for free.
	 *
	 * @since 1.0.0
	 */
	function bndc_forbidden_error( string $code = 'bndc_not_found', string $message = '' ): \WP_Error {
		return new \WP_Error(
			$code,
			'' !== $message ? $message : __( 'Not found.', 'bandhan-community' ),
			[ 'status' => 404 ]
		);
	}
}

if ( ! function_exists( 'bndc_mute_user' ) ) {
	/**
	 * Mute a user. Idempotent; refuses self-mutes.
	 */
	function bndc_mute_user( int $user_id, int $target_id ): bool {
		if ( $user_id <= 0 || $target_id <= 0 || $user_id === $target_id ) {
			return false;
		}
		$ids = bndc_get_muted_ids( $user_id );
		if ( in_array( $target_id, $ids, true ) ) {
			return true;
		}
		$ids[] = $target_id;
		update_user_meta( $user_id, 'bndc_muted_users', $ids );

		/**
		 * Fires after a user mutes another user.
		 *
		 * @since 1.0.0
		 * @param int $user_id   The muter.
		 * @param int $target_id The muted user.
		 */
		do_action( 'bndc_user_muted', $user_id, $target_id );
		return true;
	}
}

if ( ! function_exists( 'bndc_unmute_user' ) ) {
	/**
	 * Unmute a user. Idempotent.
	 */
	function bndc_unmute_user( int $user_id, int $target_id ): bool {
		$ids = bndc_get_muted_ids( $user_id );
		$new = array_values( array_diff( $ids, [ $target_id ] ) );
		if ( count( $new ) === count( $ids ) ) {
			return true;
		}
		update_user_meta( $user_id, 'bndc_muted_users', $new );

		/**
		 * Fires after a user unmutes another user.
		 *
		 * @since 1.0.0
		 * @param int $user_id   The muter.
		 * @param int $target_id The unmuted user.
		 */
		do_action( 'bndc_user_unmuted', $user_id, $target_id );
		return true;
	}
}

if ( ! function_exists( 'bndc_get_muted_group_ids' ) ) {
	/**
	 * IDs of groups the given user has muted. A muted group's posts are
	 * hidden from the user's MAIN feed only — the group's own page still
	 * shows everything (the user chose to visit it), and membership is
	 * unaffected. Stored like bndc_muted_users, as a user-meta array.
	 *
	 * @param int $user_id The muter.
	 * @return int[]
	 */
	function bndc_get_muted_group_ids( int $user_id ): array {
		if ( $user_id <= 0 ) {
			return [];
		}
		$ids = get_user_meta( $user_id, 'bndc_muted_groups', true );
		return is_array( $ids ) ? array_values( array_filter( array_map( 'intval', $ids ) ) ) : [];
	}
}

if ( ! function_exists( 'bndc_is_group_muted' ) ) {
	/**
	 * Whether $user_id has muted group $group_id.
	 */
	function bndc_is_group_muted( int $user_id, int $group_id ): bool {
		return in_array( $group_id, bndc_get_muted_group_ids( $user_id ), true );
	}
}

if ( ! function_exists( 'bndc_mute_group' ) ) {
	/**
	 * Mute a group for a user. Idempotent.
	 */
	function bndc_mute_group( int $user_id, int $group_id ): bool {
		if ( $user_id <= 0 || $group_id <= 0 ) {
			return false;
		}
		$ids = bndc_get_muted_group_ids( $user_id );
		if ( in_array( $group_id, $ids, true ) ) {
			return true;
		}
		$ids[] = $group_id;
		update_user_meta( $user_id, 'bndc_muted_groups', $ids );

		/**
		 * Fires after a user mutes a group.
		 *
		 * @since 1.0.0
		 * @param int $user_id  The muter.
		 * @param int $group_id The muted group.
		 */
		do_action( 'bndc_group_muted', $user_id, $group_id );
		return true;
	}
}

if ( ! function_exists( 'bndc_unmute_group' ) ) {
	/**
	 * Unmute a group for a user. Idempotent.
	 */
	function bndc_unmute_group( int $user_id, int $group_id ): bool {
		$ids = bndc_get_muted_group_ids( $user_id );
		$new = array_values( array_diff( $ids, [ $group_id ] ) );
		if ( count( $new ) === count( $ids ) ) {
			return true;
		}
		update_user_meta( $user_id, 'bndc_muted_groups', $new );

		/**
		 * Fires after a user unmutes a group.
		 *
		 * @since 1.0.0
		 * @param int $user_id  The muter.
		 * @param int $group_id The unmuted group.
		 */
		do_action( 'bndc_group_unmuted', $user_id, $group_id );
		return true;
	}
}

if ( ! function_exists( 'bndc_get_blocked_pair_ids' ) ) {
	/**
	 * IDs of every user with a block in EITHER direction relative to $user_id
	 * (users they blocked + users who blocked them). Blocking is mutual
	 * invisibility: both sides disappear from each other's feeds, directories,
	 * and search.
	 *
	 * @param int $user_id The viewer.
	 * @return int[]
	 */
	function bndc_get_blocked_pair_ids( int $user_id ): array {
		if ( $user_id <= 0 ) {
			return [];
		}
		// Remembered for the rest of the request: feeds ask once per post.
		static $cache = [];
		if ( isset( $cache[ $user_id ] ) ) {
			return $cache[ $user_id ];
		}

		global $wpdb;
		$table = $wpdb->prefix . 'bndc_friendships';

		$ids = $wpdb->get_col( $wpdb->prepare(
			"SELECT CASE WHEN initiator_id = %d THEN friend_id ELSE initiator_id END
			 FROM {$table}
			 WHERE status = 'blocked' AND (initiator_id = %d OR friend_id = %d)",
			$user_id,
			$user_id,
			$user_id
		) );

		$cache[ $user_id ] = array_values( array_unique( array_map( 'intval', (array) $ids ) ) );

		return $cache[ $user_id ];
	}
}

if ( ! function_exists( 'bndc_excluded_author_ids' ) ) {
	/**
	 * All author IDs whose content the viewer should never see in feeds and
	 * comment lists: blocked (both directions) plus muted. Central helper so
	 * every content query applies the same rule.
	 *
	 * @param int $viewer_id The viewer (0 = guest, nothing excluded).
	 * @return int[]
	 */
	function bndc_excluded_author_ids( int $viewer_id ): array {
		if ( $viewer_id <= 0 ) {
			return [];
		}
		$ids = array_merge( bndc_get_blocked_pair_ids( $viewer_id ), bndc_get_muted_ids( $viewer_id ) );

		/**
		 * Filter the author IDs excluded from the viewer's feeds/comments.
		 *
		 * @since 1.0.0
		 * @param int[] $ids       Excluded author IDs.
		 * @param int   $viewer_id The viewer.
		 */
		$ids = (array) apply_filters( 'bndc_excluded_author_ids', $ids, $viewer_id );
		return array_values( array_unique( array_map( 'intval', $ids ) ) );
	}
}

if ( ! function_exists( 'bndc_log' ) ) {
	/**
	 * Log a debug message to the PHP error log — only when WP_DEBUG is on.
	 *
	 * Production sites (WP_DEBUG off) never write anything, per WordPress.org
	 * plugin-review expectations: development functions like error_log() must
	 * not run unconditionally in released code.
	 *
	 * @param string $message The message (the "[Bandhan Community]" prefix is added here).
	 */
	function bndc_log( string $message ): void {
		if ( defined( 'WP_DEBUG' ) && WP_DEBUG ) {
			// phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log -- intentionally gated behind WP_DEBUG.
			error_log( '[Bandhan Community] ' . $message );
		}
	}
}

if ( ! function_exists( 'bndc_icon' ) ) {
	/**
	 * Output an inline SVG icon from the plugin's sprite sheet.
	 *
	 * @param string $name  Icon slug (matches <symbol id="bc-icon-{name}"> in sprite.svg).
	 * @param string $class Extra CSS classes appended to the <svg> element.
	 * @param int    $size  Width and height in pixels (default 16).
	 */
	function bndc_icon( string $name, string $class = '', int $size = 16 ): void {
		$classes = trim( 'bc-icon bc-icon--' . $name . ( $class ? ' ' . $class : '' ) );
		printf(
			'<svg class="%s" width="%d" height="%d" aria-hidden="true" focusable="false"><use href="#bc-icon-%s"></use></svg>',
			esc_attr( $classes ),
			absint( $size ),
			absint( $size ),
			esc_attr( $name )
		);
	}
}

if ( ! function_exists( 'bndc_icon_html' ) ) {
	/**
	 * Return an icon SVG as a string (for use in PHP string concatenation).
	 */
	function bndc_icon_html( string $name, string $class = '', int $size = 16 ): string {
		ob_start();
		bndc_icon( $name, $class, $size );
		return (string) ob_get_clean();
	}
}

if ( ! function_exists( 'bndc_notif_live_enabled' ) ) {
	/**
	 * Whether the bell refreshes on a live cadence.
	 *
	 * Off returns the bell to exactly its previous behaviour — a single 60s
	 * interval — so a site that hits trouble reverts with one checkbox rather
	 * than a rollback.
	 *
	 * @since 1.0.0
	 */
	function bndc_notif_live_enabled(): bool {
		return (bool) get_option( 'bndc_notif_live', true );
	}
}

if ( ! function_exists( 'bndc_moderation_enabled' ) ) {
	/**
	 * Whether restricted-word enforcement is on.
	 *
	 * Defaults to true. Unlike the AI features, nothing leaves the site and
	 * there is no cost, so the safe default is protection on — and a site with
	 * an empty word list is unaffected either way.
	 *
	 * @since 1.0.0
	 */
	function bndc_moderation_enabled(): bool {
		return (bool) apply_filters( 'bndc_moderation_enabled', (bool) get_option( 'bndc_moderation_enabled', true ) );
	}
}

if ( ! function_exists( 'bndc_moderate_text' ) ) {
	/**
	 * Check a string against the restricted-word list.
	 *
	 * For code that is not behind a REST route — admin-post handlers, shortcode
	 * forms, third-party integrations. REST writes are already covered
	 * centrally by ContentGuard and do not need to call this.
	 *
	 * Returns the verdict rather than throwing or echoing, so the caller
	 * decides what to do. The excerpt is redacted; the matched term is never
	 * included.
	 *
	 * @return array{matched:bool,severity:string,term_id:int,excerpt:string}
	 * @since 1.0.0
	 */
	function bndc_moderate_text( string $text, string $context = '' ): array {
		static $filter = null;

		if ( ! bndc_moderation_enabled() ) {
			return [ 'matched' => false, 'severity' => '', 'term_id' => 0, 'excerpt' => '' ];
		}

		if ( null === $filter ) {
			$filter = new \BandhanCommunity\Modules\Moderation\WordFilter();
		}

		$result = $filter->inspect( $text );

		/**
		 * Filter a moderation verdict before the caller acts on it.
		 *
		 * @since 1.0.0
		 * @param array  $result
		 * @param string $text
		 * @param string $context
		 */
		return (array) apply_filters( 'bndc_moderation_verdict', $result, $text, $context );
	}
}

if ( ! function_exists( 'bndc_ai_api_key' ) ) {
	/**
	 * The configured AI API key.
	 *
	 * Prefers the BNDC_AI_API_KEY constant, so an operator who can edit
	 * wp-config.php can keep the key out of the database entirely — it then
	 * never appears in a database dump, a migration, or a staging clone. That
	 * is the posture worth recommending; the option exists because most site
	 * owners cannot edit that file.
	 *
	 * Never echo the return value, expose it through REST, or pass it to
	 * wp_localize_script(). Every provider call is server-side.
	 *
	 * @since 1.0.0
	 */
	function bndc_ai_api_key(): string {
		if ( defined( 'BNDC_AI_API_KEY' ) && is_string( BNDC_AI_API_KEY ) ) {
			return trim( BNDC_AI_API_KEY );
		}

		return trim( (string) get_option( 'bndc_ai_api_key', '' ) );
	}
}

if ( ! function_exists( 'bndc_ai_enabled' ) ) {
	/**
	 * Whether AI features are switched on.
	 *
	 * Defaults to false. Sending member content to a third party is a decision
	 * a site operator has to make deliberately — in some jurisdictions with a
	 * data processing agreement in place — so the plugin does not make it for
	 * them by shipping this on.
	 *
	 * @since 1.0.0
	 */
	function bndc_ai_enabled(): bool {
		return (bool) get_option( 'bndc_ai_enabled', false );
	}
}

if ( ! function_exists( 'bndc_ai_feature_enabled' ) ) {
	/**
	 * Whether one AI feature is on. Requires the master switch as well.
	 *
	 * @param string $feature moderation | triage | composer
	 * @since 1.0.0
	 */
	function bndc_ai_feature_enabled( string $feature ): bool {
		if ( ! bndc_ai_enabled() ) {
			return false;
		}

		return (bool) get_option( 'bndc_ai_feature_' . sanitize_key( $feature ), true );
	}
}

if ( ! function_exists( 'bndc_ai_moderation_categories' ) ) {
	/**
	 * Categories a model may return, and the only ones ever acted on.
	 *
	 * This list is the allow-list that classification output is validated
	 * against. Anything a model invents outside it is discarded rather than
	 * trusted, so a hallucinated label cannot reach a moderation decision.
	 *
	 * @return string[]
	 * @since 1.0.0
	 */
	function bndc_ai_moderation_categories(): array {
		return (array) apply_filters( 'bndc_ai_moderation_categories', [
			'harassment',
			'hate',
			'sexual',
			'violence',
			'self_harm',
			'spam',
		] );
	}
}

if ( ! function_exists( 'bndc_generated_palette' ) ) {
	/**
	 * Colours used wherever a cover or avatar has to be generated — groups and
	 * members alike, so a group placeholder and a member placeholder sitting
	 * next to each other look like one system.
	 *
	 * This is the single definition. It is printed into the groups and members
	 * directory scripts rather than copied into them, because copies drift:
	 * these twelve colours had been written out five separate times, and the
	 * group directory and the single group page had already fallen onto
	 * different palettes entirely.
	 *
	 * Every entry is dark enough for white lettering.
	 *
	 * @return string[]
	 * @since 1.0.0
	 */
	function bndc_generated_palette(): array {
		return [
			'#7C3AED', '#EC4899', '#059669', '#F59E0B', '#2563EB', '#0891B2',
			'#DC2626', '#D946EF', '#0EA5A4', '#E11D48', '#6366F1', '#CA8A04',
		];
	}
}

if ( ! function_exists( 'bndc_group_palette' ) ) {
	/**
	 * Group-facing spelling of bndc_generated_palette().
	 *
	 * @return string[]
	 * @since 1.0.0
	 */
	function bndc_group_palette(): array {
		return bndc_generated_palette();
	}
}

if ( ! function_exists( 'bndc_generated_color' ) ) {
	/**
	 * Deterministic colour for a group or a member, from an id or a name.
	 *
	 * Mirrors groupColor() and memberColor() in the directory scripts exactly —
	 * same palette, same hash — so the subject looks identical wherever it
	 * appears. An integer seed is used directly (ids are already well
	 * distributed); a string is hashed with the same 31-multiplier the JS uses,
	 * wrapped to uint32 to stand in for JavaScript's `>>> 0`.
	 *
	 * The characters are read as UTF-16 code units rather than bytes, because
	 * that is what charCodeAt() gives the JS side. Reading bytes instead looked
	 * correct across 24,000 ASCII inputs but sent every non-ASCII name — "Café
	 * Group", "日本語" — to a different colour here than in the directory.
	 *
	 * @param int|string $seed Numeric id, or a display name.
	 * @since 1.0.0
	 */
	function bndc_generated_color( int|string $seed ): string {
		$palette = bndc_generated_palette();

		if ( is_int( $seed ) ) {
			$n = $seed;
		} else {
			$s = (string) $seed;

			// Match charCodeAt(): UTF-16 code units, not bytes. Falls back to
			// bytes only if mbstring is unavailable, which stays correct for
			// ASCII names and is the same answer the old code gave.
			$units = [];
			if ( '' !== $s ) {
				if ( function_exists( 'mb_convert_encoding' ) ) {
					$utf16 = mb_convert_encoding( $s, 'UTF-16LE', 'UTF-8' );
					$units = is_string( $utf16 ) && '' !== $utf16 ? (array) unpack( 'v*', $utf16 ) : [];
				}
				if ( ! $units ) {
					$units = array_map( 'ord', str_split( $s ) );
				}
			}

			$n = 0;
			foreach ( (array) $units as $unit ) {
				// n stays below 2^32, so n * 31 peaks around 2^37 — comfortably
				// inside PHP's 64-bit int, no silent promotion to float.
				$n = ( $n * 31 + (int) $unit ) % 4294967296;
			}
		}

		return $palette[ abs( (int) $n ) % count( $palette ) ];
	}
}

if ( ! function_exists( 'bndc_group_color' ) ) {
	/**
	 * Group-facing spelling of bndc_generated_color().
	 *
	 * @param int|string $seed Group id, or group name.
	 * @since 1.0.0
	 */
	function bndc_group_color( int|string $seed ): string {
		return bndc_generated_color( $seed );
	}
}

if ( ! function_exists( 'bndc_member_color' ) ) {
	/**
	 * Colour generated for a member.
	 *
	 * Seeded by display name, because that is what the members directory has
	 * always hashed for its card covers and changing it would repaint every
	 * card in the list. Note the member's *avatar* is seeded by user id
	 * instead — see ProfileModule::avatar_parts() — so a member's cover and
	 * their letter tile are two different colours by design, the same way a
	 * group's are.
	 *
	 * @param string $name Display name.
	 * @since 1.0.0
	 */
	function bndc_member_color( string $name ): string {
		return bndc_generated_color( $name );
	}
}

if ( ! function_exists( 'bndc_notif_toast_categories' ) ) {
	/**
	 * Notification categories allowed to pop up as a toast.
	 *
	 * Uses the same category names as the notifications filter bar and Pro's
	 * push preferences, so a site has one taxonomy rather than three competing
	 * lists. Defaults to every category, which keeps behaviour identical for
	 * anyone who never opens the setting.
	 *
	 * @return string[]
	 * @since 1.0.0
	 */
	function bndc_notif_toast_categories(): array {
		$all   = array_keys( bndc_notif_category_map() );
		$saved = get_option( 'bndc_notif_toast_categories', null );

		// null means "never configured" — not the same as "all unticked",
		// which must be respected as a deliberate choice to show none.
		if ( null === $saved ) {
			return $all;
		}

		return array_values( array_intersect( $all, (array) $saved ) );
	}
}

if ( ! function_exists( 'bndc_notif_toast_types' ) ) {
	/**
	 * Notification types allowed to pop up, flattened from the enabled
	 * categories. This is what the browser is given, so the type→category
	 * mapping stays defined once, on the server.
	 *
	 * @return string[]
	 * @since 1.0.0
	 */
	function bndc_notif_toast_types(): array {
		$map   = bndc_notif_category_map();
		$types = [];

		foreach ( bndc_notif_toast_categories() as $category ) {
			foreach ( (array) ( $map[ $category ] ?? [] ) as $type ) {
				$types[] = $type;
			}
		}

		return array_values( array_unique( $types ) );
	}
}

if ( ! function_exists( 'bndc_notif_category_map' ) ) {
	/**
	 * category => notification types, read from the Notifications module so
	 * the map has a single definition. Anything a module registers through
	 * bndc_notification_filter_categories is included automatically.
	 *
	 * @return array<string,string[]>
	 * @since 1.0.0
	 */
	function bndc_notif_category_map(): array {
		static $map = null;

		if ( null !== $map ) {
			return $map;
		}

		$map = \BandhanCommunity\Modules\Notifications\NotificationsModule::filter_category_types();

		return $map;
	}
}

if ( ! function_exists( 'bndc_notif_live_interval' ) ) {
	/**
	 * Seconds between checks while the tab is focused.
	 *
	 * Clamped to 5–120. Below five seconds the request cost stops being
	 * justified by the freshness gained, and an unbounded value from a stale
	 * option should not be able to hammer a site.
	 *
	 * @since 1.0.0
	 */
	function bndc_notif_live_interval(): int {
		return max( 5, min( 120, (int) get_option( 'bndc_notif_live_interval', 10 ) ) );
	}
}

if ( ! function_exists( 'bndc_legal_links' ) ) {
	/**
	 * The Terms and Privacy destinations for the registration notice.
	 *
	 * Terms prefers a selected page, then an external URL. Privacy prefers a
	 * selected page, then whatever WordPress already has under Settings →
	 * Privacy — so a site that has configured its privacy page once does not
	 * have to configure it again here.
	 *
	 * @return array{terms:string,privacy:string}
	 * @since 1.0.0
	 */
	function bndc_legal_links(): array {
		$terms_page = (int) get_option( 'bndc_legal_terms_page', 0 );
		$terms      = $terms_page ? (string) get_permalink( $terms_page ) : (string) get_option( 'bndc_legal_terms_url', '' );

		$privacy_page = (int) get_option( 'bndc_legal_privacy_page', 0 );
		if ( ! $privacy_page ) {
			$privacy_page = (int) get_option( 'wp_page_for_privacy_policy', 0 );
		}
		$privacy = $privacy_page ? (string) get_permalink( $privacy_page ) : '';

		/**
		 * Filter the legal links shown on the registration form.
		 *
		 * @since 1.0.0
		 * @param array{terms:string,privacy:string} $links
		 */
		return (array) apply_filters( 'bndc_legal_links', [
			'terms'   => $terms ?: '',
			'privacy' => $privacy,
		] );
	}
}

if ( ! function_exists( 'bndc_legal_consent_required' ) ) {
	/**
	 * Whether registration requires an explicit tick.
	 *
	 * Read by both the form and the server-side check in AuthModule, so the
	 * two can never disagree about whether consent is mandatory.
	 *
	 * @since 1.0.0
	 */
	function bndc_legal_consent_required(): bool {
		return (bool) get_option( 'bndc_legal_show', true ) && (bool) get_option( 'bndc_legal_require', false );
	}
}

if ( ! function_exists( 'bndc_legal_notice' ) ) {
	/**
	 * Print the terms notice for the registration form.
	 *
	 * Three shapes from one place: a required checkbox, a linked sentence, or —
	 * when the notice is on but nothing has been configured — the plain
	 * sentence the form has always shown. That last case matters: the form
	 * already claimed people were agreeing to "the site terms" while linking
	 * nowhere, and a half-configured setting must not turn that into a link
	 * to the home page.
	 *
	 * Links open in a new tab so reading the terms does not discard a
	 * half-completed form.
	 *
	 * @since 1.0.0
	 */
	function bndc_legal_notice(): void {
		if ( ! get_option( 'bndc_legal_show', true ) ) {
			return;
		}

		$links = bndc_legal_links();
		$parts = [];

		if ( $links['terms'] ) {
			$parts[] = sprintf(
				'<a href="%s" target="_blank" rel="noopener">%s</a>',
				esc_url( $links['terms'] ),
				esc_html__( 'Terms', 'bandhan-community' )
			);
		}

		if ( $links['privacy'] ) {
			$parts[] = sprintf(
				'<a href="%s" target="_blank" rel="noopener">%s</a>',
				esc_url( $links['privacy'] ),
				esc_html__( 'Privacy Policy', 'bandhan-community' )
			);
		}

		// Nothing configured — keep the original wording rather than inventing
		// a link that goes nowhere useful.
		if ( empty( $parts ) ) {
			printf(
				'<p class="bc-auth__fineprint">%s</p>',
				esc_html__( 'By registering you agree to the site terms.', 'bandhan-community' )
			);
			return;
		}

		$joined = 1 === count( $parts )
			? $parts[0]
			/* translators: %1$s: Terms link, %2$s: Privacy Policy link. */
			: sprintf( __( '%1$s and %2$s', 'bandhan-community' ), $parts[0], $parts[1] );

		if ( bndc_legal_consent_required() ) {
			printf(
				'<label class="bc-auth__consent"><input type="checkbox" name="bndc_legal_consent" value="1" x-model="consent" required> <span>%s</span></label>',
				/* translators: %s: one or two links to the Terms and Privacy Policy. */
				wp_kses( sprintf( __( 'I agree to the %s.', 'bandhan-community' ), $joined ), [ 'a' => [ 'href' => [], 'target' => [], 'rel' => [] ] ] )
			);
			return;
		}

		printf(
			'<p class="bc-auth__fineprint">%s</p>',
			/* translators: %s: one or two links to the Terms and Privacy Policy. */
			wp_kses( sprintf( __( 'By registering you agree to the %s.', 'bandhan-community' ), $joined ), [ 'a' => [ 'href' => [], 'target' => [], 'rel' => [] ] ] )
		);
	}
}

if ( ! function_exists( 'bndc_is_user_verified' ) ) {
	/**
	 * Whether a member holds an approved verification.
	 *
	 * Lives in the free plugin so templates can ask without knowing whether Pro
	 * is installed. Pro's VerificationModule answers the filter; with Pro
	 * inactive nothing hooks it, this stays false, and no badge renders.
	 *
	 * @since 1.0.0
	 */
	function bndc_is_user_verified( int $user_id ): bool {
		if ( $user_id <= 0 ) {
			return false;
		}

		/**
		 * Filter whether a member counts as verified.
		 *
		 * @since 1.0.0
		 * @param bool $verified Default false.
		 * @param int  $user_id  Member being checked.
		 */
		return (bool) apply_filters( 'bndc_user_is_verified', false, $user_id );
	}
}

if ( ! function_exists( 'bndc_verified_badge' ) ) {
	/**
	 * Print the verified badge for a member, or nothing.
	 *
	 * One helper rather than the markup repeated per template: the block this
	 * replaces had already been copy-pasted into two profile templates that
	 * then drifted apart, and the badge needs to appear in several more places.
	 *
	 * Returns silently when the member is not verified, when badges are
	 * switched off in settings, or when Pro is inactive — so callers can invoke
	 * it unconditionally without guarding each call site.
	 *
	 * @since 1.0.0
	 */
	function bndc_verified_badge( int $user_id, int $size = 16 ): void {
		if ( ! get_option( 'bndc_verification_show_badges', true ) || ! bndc_is_user_verified( $user_id ) ) {
			return;
		}

		$icon = (string) get_option( 'bndc_verification_icon', 'check-circle' );

		printf(
			'<span class="bc-verified" title="%s" aria-label="%s">%s</span>',
			esc_attr__( 'Verified', 'bandhan-community' ),
			esc_attr__( 'Verified member', 'bandhan-community' ),
			bndc_icon_html( $icon, 'bc-verified__icon', $size ) // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- bndc_icon_html escapes its own attributes.
		);
	}
}

if ( ! function_exists( 'bndc_verified_badge_alpine' ) ) {
	/**
	 * Print a verified badge bound to an Alpine expression.
	 *
	 * The companion to bndc_verified_badge() for lists rendered client-side,
	 * where the member is not known at PHP render time. Both emit the same
	 * markup so a badge looks identical whichever path drew it — the whole
	 * point of routing every placement through a helper.
	 *
	 * Renders nothing at all when badges are switched off or Pro is inactive,
	 * so call sites do not each need their own guard.
	 *
	 * @param string $expr Alpine expression that is truthy when verified,
	 *                     e.g. "activity.author_verified".
	 * @since 1.0.0
	 */
	function bndc_verified_badge_alpine( string $expr, int $size = 15 ): void {
		if ( ! get_option( 'bndc_verification_show_badges', true ) ) {
			return;
		}

		/**
		 * Filter whether verified badges are displayed. Off unless an add-on
		 * that manages member verification enables it.
		 *
		 * @since 1.0.0
		 * @param bool $enabled Default false.
		 */
		if ( ! apply_filters( 'bndc_verified_badges_enabled', false ) ) {
			return;
		}

		printf(
			'<span class="bc-verified" x-show="%s" x-cloak title="%s" aria-label="%s">%s</span>',
			esc_attr( $expr ),
			esc_attr__( 'Verified', 'bandhan-community' ),
			esc_attr__( 'Verified member', 'bandhan-community' ),
			bndc_icon_html( (string) get_option( 'bndc_verification_icon', 'check-circle' ), 'bc-verified__icon', $size ) // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- bndc_icon_html escapes its own attributes.
		);
	}
}

if ( ! function_exists( 'bndc_output_icon_sprite' ) ) {
	/**
	 * Output the inline SVG sprite into the page (hooked onto wp_footer).
	 * Called once; subsequent calls are no-ops.
	 */
	function bndc_output_icon_sprite(): void {
		static $done = false;
		if ( $done ) return;
		$done = true;

		$file = BNDC_PLUGIN_DIR . 'public/assets/icons/sprite.svg';
		if ( file_exists( $file ) ) {
			// Local, plugin-shipped SVG sprite (never a remote URL, never user input).
			// phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents, WordPress.Security.EscapeOutput.OutputNotEscaped -- trusted local file.
			echo file_get_contents( $file );
		}
	}
}

if ( ! function_exists( 'bndc_time_ago' ) ) {
	/**
	 * Return a human-readable time-ago string (e.g. "3 minutes ago").
	 *
	 * @param string $datetime MySQL datetime string.
	 */
	function bndc_time_ago( string $datetime ): string {
		$timestamp = strtotime( $datetime );
		if ( ! $timestamp ) {
			return '';
		}

		$diff = time() - $timestamp;

		if ( $diff < 60 ) {
			return __( 'Just now', 'bandhan-community' );
		}

		return human_time_diff( $timestamp, time() ) . ' ' . __( 'ago', 'bandhan-community' );
	}
}

if ( ! function_exists( 'bndc_post_backgrounds' ) ) {
	/**
	 * Background presets for "status card" text posts. Key => CSS background value.
	 * Only the KEY is ever stored on a post; the CSS is resolved here at render
	 * time, so user input can never inject arbitrary CSS.
	 *
	 * @return array<string,string>
	 */
	function bndc_post_backgrounds(): array {
		$presets = [
			'c-purple' => '#7c3aed',
			'c-red'    => '#e11d48',
			'c-blue'   => '#2563eb',
			'c-green'  => '#059669',
			'c-dark'   => '#1f2937',
			'g-sunset' => 'linear-gradient(135deg, #ff6a00, #ee0979)',
			'g-ocean'  => 'linear-gradient(135deg, #2193b0, #6dd5ed)',
			'g-grape'  => 'linear-gradient(135deg, #8e2de2, #4a00e0)',
			'g-peach'  => 'linear-gradient(135deg, #f7971e, #ffd200)',
			'g-rose'   => 'linear-gradient(135deg, #ee9ca7, #ff6a88)',
			'g-night'  => 'linear-gradient(135deg, #232526, #414345)',
			'g-candy'  => 'linear-gradient(135deg, #ff5f6d, #ffc371)',
		];

		/**
		 * Filter the available text-post background presets.
		 *
		 * @since 1.8.0
		 * @param array<string,string> $presets Key => CSS background.
		 */
		return (array) apply_filters( 'bndc_post_backgrounds', $presets );
	}
}

if ( ! function_exists( 'bndc_post_background_css' ) ) {
	/**
	 * Resolve a stored background key to its CSS value, or '' if unknown/empty.
	 */
	function bndc_post_background_css( string $key ): string {
		if ( '' === $key ) {
			return '';
		}
		$map = bndc_post_backgrounds();
		return $map[ $key ] ?? '';
	}
}

if ( ! function_exists( 'bndc_get_activity_meta' ) ) {
	/** Read a single activity meta value (empty string if not set). */
	function bndc_get_activity_meta( int $activity_id, string $key ): string {
		global $wpdb;
		$table = $wpdb->prefix . 'bndc_activity_meta';
		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$val = $wpdb->get_var( $wpdb->prepare(
			"SELECT meta_value FROM {$table} WHERE activity_id = %d AND meta_key = %s LIMIT 1",
			$activity_id,
			$key
		) );
		return null === $val ? '' : (string) $val;
	}
}

if ( ! function_exists( 'bndc_set_activity_meta' ) ) {
	/** Insert or update a single activity meta value. */
	function bndc_set_activity_meta( int $activity_id, string $key, string $value ): void {
		global $wpdb;
		$table    = $wpdb->prefix . 'bndc_activity_meta';
		$existing = bndc_get_activity_meta( $activity_id, $key );
		if ( '' === $existing && '' === $value ) {
			return;
		}
		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$has = $wpdb->get_var( $wpdb->prepare(
			"SELECT meta_id FROM {$table} WHERE activity_id = %d AND meta_key = %s LIMIT 1",
			$activity_id,
			$key
		) );
		if ( $has ) {
			$wpdb->update( $table, [ 'meta_value' => $value ], [ 'meta_id' => (int) $has ], [ '%s' ], [ '%d' ] );
		} else {
			$wpdb->insert( $table, [ 'activity_id' => $activity_id, 'meta_key' => $key, 'meta_value' => $value ], [ '%d', '%s', '%s' ] );
		}
	}
}

if ( ! function_exists( 'bndc_render_rich_text' ) ) {
	/**
	 * Convert lightweight inline formatting markers to HTML (render time only).
	 *
	 *   **bold**  → <strong>   *italic* → <em>
	 *   `code`    → <code>     ~~strike~~ → <del>
	 *
	 * Rules (deliberately conservative):
	 *  - Content is stored as plain text; this runs at render time only, so
	 *    old posts (no markers) pass through byte-for-byte unchanged.
	 *  - Asterisk-only emphasis — no underscore syntax, so @user_names and
	 *    URLs containing underscores can never trigger italics.
	 *  - Markers never span newlines; unbalanced markers stay literal text.
	 *  - Code spans are extracted first: markers inside them stay literal.
	 *  - No HTML is accepted from the input; the only tags produced are the
	 *    four generated here.
	 *
	 * @param string $text        Plain-text (or pre-escaped) content.
	 * @param bool   $escape_code Escape fenced-block contents (```) with
	 *                            htmlspecialchars. TRUE for raw feed content
	 *                            (fences may legitimately contain HTML tags
	 *                            preserved by bndc_sanitize_post_content);
	 *                            FALSE when the whole string was already
	 *                            escaped (quote cards) to avoid double-escaping.
	 * @return string Content with formatting markers converted to HTML.
	 */
	function bndc_render_rich_text( string $text, bool $escape_code = true ): string {
		if (
			'' === $text
			|| ( ! preg_match( '/[*`~]/', $text ) && ! preg_match( '/^(?:- |\d+\. )/m', $text ) )
		) {
			return $text; // Fast path: nothing to do for plain posts.
		}

		$placeholders = [];

		// 0) Fenced code blocks first: ``` on its own line … ``` — contents are
		//    protected from every pass below and (for raw content) escaped, so
		//    HTML tags kept inside fences render as visible code, never as markup.
		$text = (string) preg_replace_callback(
			'/```[^\n`]*\n(.*?)\n?```/su',
			static function ( array $m ) use ( &$placeholders, $escape_code ): string {
				$key  = "\x1A" . count( $placeholders ) . "\x1A";
				// Always escape: already-escaped input is decoded first so it is never double-escaped.
				$code = htmlspecialchars( $escape_code ? $m[1] : htmlspecialchars_decode( $m[1], ENT_QUOTES ), ENT_QUOTES, 'UTF-8' );
				$placeholders[ $key ] = '<pre class="bc-rt-pre"><code>' . $code . '</code></pre>';
				return $key;
			},
			$text
		);

		// 1) Extract inline `code` spans into placeholders so their contents
		//    are protected from the emphasis passes below. \x1A (substitute
		//    char) is removed from input by bndc_sanitize_post_content().
		$text = (string) preg_replace_callback(
			'/`([^`\n]+)`/u',
			static function ( array $m ) use ( &$placeholders, $escape_code ): string {
				$key                  = "\x1A" . count( $placeholders ) . "\x1A";
				$inline               = htmlspecialchars( $escape_code ? $m[1] : htmlspecialchars_decode( $m[1], ENT_QUOTES ), ENT_QUOTES, 'UTF-8' );
				$placeholders[ $key ] = '<code class="bc-rt-code">' . $inline . '</code>';
				return $key;
			},
			$text
		);

		// 2) ***bold italic*** (must run before ** and *).
		$text = (string) preg_replace(
			'/\*\*\*([^\s*](?:[^\n*]*?[^\s*])?)\*\*\*/u',
			'<strong><em>$1</em></strong>',
			$text
		);

		// 3) **bold** — content may not start/end with whitespace or contain *.
		$text = (string) preg_replace(
			'/\*\*([^\s*](?:[^\n*]*?[^\s*])?)\*\*/u',
			'<strong>$1</strong>',
			$text
		);

		// 4) *italic* — not part of a ** pair.
		$text = (string) preg_replace(
			'/(?<!\*)\*([^\s*](?:[^\n*]*?[^\s*])?)\*(?!\*)/u',
			'<em>$1</em>',
			$text
		);

		// 5) ~~strikethrough~~.
		$text = (string) preg_replace(
			'/~~([^\s~](?:[^\n~]*?[^\s~])?)~~/u',
			'<del>$1</del>',
			$text
		);

		// 6) Line-based lists: consecutive "- item" lines → <ul>, "1. item"
		//    lines → <ol>. Runs after the inline passes so item text already
		//    carries its <strong>/<em>/… markup. List items are joined WITHOUT
		//    newlines so the pre-wrap container doesn't add phantom breaks.
		if ( preg_match( '/^(?:- |\d+\. )/m', $text ) ) {
			$lines = explode( "\n", $text );
			$out   = [];
			$list  = '';   // '' | 'ul' | 'ol'
			$items = [];
			$flush = static function () use ( &$out, &$list, &$items ): void {
				if ( '' !== $list && $items ) {
					$out[] = '<' . $list . ' class="bc-rt-list">' . implode( '', $items ) . '</' . $list . '>';
				}
				$list  = '';
				$items = [];
			};
			foreach ( $lines as $line ) {
				if ( preg_match( '/^- (.+)$/u', $line, $m ) ) {
					if ( 'ul' !== $list ) {
						$flush();
						$list = 'ul';
					}
					$items[] = '<li>' . $m[1] . '</li>';
				} elseif ( preg_match( '/^\d+\. (.+)$/u', $line, $m ) ) {
					if ( 'ol' !== $list ) {
						$flush();
						$list = 'ol';
					}
					$items[] = '<li>' . $m[1] . '</li>';
				} else {
					$flush();
					$out[] = $line;
				}
			}
			$flush();
			$text = implode( "\n", $out );
		}

		// 7) Restore protected code spans/blocks.
		return $placeholders ? strtr( $text, $placeholders ) : $text;
	}
}

if ( ! function_exists( 'bndc_rich_text_enabled' ) ) {
	/** Whether composer rich-text formatting is enabled (Settings → Feed). */
	function bndc_rich_text_enabled(): bool {
		return (bool) get_option( 'bndc_rich_text_enabled', true );
	}
}

if ( ! function_exists( 'bndc_sanitize_post_content' ) ) {
	/**
	 * Sanitize incoming post content (create + edit).
	 *
	 * Behaves exactly like the previous trim(wp_strip_all_tags()) EXCEPT that
	 * text inside ``` fenced code blocks keeps its HTML tags, so members can
	 * share code snippets. This is safe because bndc_render_rich_text() escapes
	 * fence contents at render time — the tags are only ever DISPLAYED as
	 * text, never parsed as markup.
	 *
	 * @param string $raw Raw content from the request body.
	 * @return string Sanitized plain-text content (fences preserved verbatim).
	 */
	function bndc_sanitize_post_content( string $raw ): string {
		// \x1A is our internal placeholder delimiter — never allow it in input.
		$raw = str_replace( "\x1A", '', $raw );

		if ( ! str_contains( $raw, '```' ) || ! bndc_rich_text_enabled() ) {
			return trim( wp_strip_all_tags( $raw ) );
		}

		// Lift fenced blocks out, strip tags everywhere else, put them back.
		$fences = [];
		$text   = (string) preg_replace_callback(
			'/```[^\n`]*\n.*?\n?```/su',
			static function ( array $m ) use ( &$fences ): string {
				$key            = "\x1A" . count( $fences ) . "\x1A";
				$fences[ $key ] = $m[0];
				return $key;
			},
			$raw
		);

		$text = wp_strip_all_tags( $text );

		return trim( $fences ? strtr( $text, $fences ) : $text );
	}
}

if ( ! function_exists( 'bndc_lower' ) ) {
	/**
	 * Lower-case a string; works even when the mbstring extension is missing.
	 */
	function bndc_lower( string $text ): string {
		return function_exists( 'mb_strtolower' ) ? mb_strtolower( $text, 'UTF-8' ) : strtolower( $text );
	}
}

if ( ! function_exists( 'bndc_upper' ) ) {
	/**
	 * Upper-case a string; works even when the mbstring extension is missing.
	 */
	function bndc_upper( string $text ): string {
		return function_exists( 'mb_strtoupper' ) ? mb_strtoupper( $text, 'UTF-8' ) : strtoupper( $text );
	}
}

if ( ! function_exists( 'bndc_strpos' ) ) {
	/**
	 * Character-based strpos; falls back to byte offsets without mbstring.
	 *
	 * @return int|false
	 */
	function bndc_strpos( string $haystack, string $needle, int $offset = 0 ) {
		return function_exists( 'mb_strpos' ) ? mb_strpos( $haystack, $needle, $offset, 'UTF-8' ) : strpos( $haystack, $needle, $offset );
	}
}

if ( ! function_exists( 'bndc_toggleable_modules' ) ) {
	/**
	 * The optional feature modules that can be switched on/off from
	 * Settings → Modules. Core modules (feed, profile, auth, notifications,
	 * search, moderation) are intentionally not listed — they always load.
	 *
	 * @return array<string,array{label:string,desc:string,pro:bool,icon:string}>
	 */
	function bndc_toggleable_modules(): array {
		$modules = [
			'groups'     => [ 'label' => __( 'Groups', 'bandhan-community' ),            'desc' => __( 'Member-created groups with their own feeds.', 'bandhan-community' ),            'pro' => false, 'icon' => '👥' ],
			'forum'      => [ 'label' => __( 'Forum', 'bandhan-community' ),             'desc' => __( 'Discussion forums, topics and replies.', 'bandhan-community' ),                  'pro' => false, 'icon' => '💬' ],
			'messaging'  => [ 'label' => __( 'Messages', 'bandhan-community' ),          'desc' => __( 'Private direct messaging between members.', 'bandhan-community' ),               'pro' => false, 'icon' => '✉️' ],
			'friends'    => [ 'label' => __( 'Friends', 'bandhan-community' ),           'desc' => __( 'Friend requests and connections.', 'bandhan-community' ),                        'pro' => false, 'icon' => '🤝' ],
			'media'      => [ 'label' => __( 'Media', 'bandhan-community' ),             'desc' => __( 'Photo, video and document attachments on posts, comments, forum posts and messages.', 'bandhan-community' ), 'pro' => false, 'icon' => '🖼️' ],
			'polls'      => [ 'label' => __( 'Polls', 'bandhan-community' ),             'desc' => __( 'Attach polls to posts.', 'bandhan-community' ),                                  'pro' => true,  'icon' => '📊' ],
			'reactions'  => [ 'label' => __( 'Reactions', 'bandhan-community' ),         'desc' => __( 'Custom emoji reactions beyond a simple like.', 'bandhan-community' ),            'pro' => true,  'icon' => '❤️' ],
			'stories'    => [ 'label' => __( 'Stories', 'bandhan-community' ),           'desc' => __( 'Facebook-style 24h stories.', 'bandhan-community' ),                             'pro' => true,  'icon' => '📸' ],
			'events'     => [ 'label' => __( 'Events', 'bandhan-community' ),            'desc' => __( 'Community events with RSVP and reminders.', 'bandhan-community' ),               'pro' => true,  'icon' => '📅' ],
			'feelings'   => [ 'label' => __( 'Feelings & activity', 'bandhan-community' ), 'desc' => __( 'Add a feeling or activity to a post.', 'bandhan-community' ),                  'pro' => true,  'icon' => '😊' ],
			'scheduling' => [ 'label' => __( 'Scheduled posts', 'bandhan-community' ),   'desc' => __( 'Schedule posts to publish later.', 'bandhan-community' ),                        'pro' => true,  'icon' => '⏰' ],
			'bookmarks'  => [ 'label' => __( 'Bookmarks', 'bandhan-community' ),         'desc' => __( 'Let members save posts and browse them later.', 'bandhan-community' ),          'pro' => true,  'icon' => '🔖' ],
			'reshare'    => [ 'label' => __( 'Reshare', 'bandhan-community' ),           'desc' => __( 'Let members reshare posts to their own feed.', 'bandhan-community' ),           'pro' => true,  'icon' => '🔁' ],
			'gif'        => [ 'label' => __( 'GIF Picker', 'bandhan-community' ),          'desc' => __( 'Search and attach animated GIFs to posts (Giphy).', 'bandhan-community' ),       'pro' => true,  'icon' => '🎞️' ],
			'location'   => [ 'label' => __( 'Location / Check-in', 'bandhan-community' ), 'desc' => __( 'Tag a location on posts with an interactive map.', 'bandhan-community' ),         'pro' => true,  'icon' => '📍' ],
			'tags'       => [ 'label' => __( 'Tag friends', 'bandhan-community' ),          'desc' => __( 'Mention members with @username autocomplete.', 'bandhan-community' ),              'pro' => true,  'icon' => '🏷️' ],
			'link_preview' => [ 'label' => __( 'Link previews', 'bandhan-community' ),      'desc' => __( 'Show a title/image preview card for links shared in posts.', 'bandhan-community' ), 'pro' => true,  'icon' => '🔗' ],
			'push_notifications' => [ 'label' => __( 'Push Notifications', 'bandhan-community' ), 'desc' => __( 'Browser push notifications for activity, membership events, and admin broadcasts.', 'bandhan-community' ), 'pro' => true, 'icon' => '🔔' ],
			'profile_views' => [ 'label' => __( 'Profile Views', 'bandhan-community' ), 'desc' => __( 'Track and show members who viewed their profile, with stats and a trend chart.', 'bandhan-community' ), 'pro' => true, 'icon' => '👁️' ],
			'birthdays'  => [ 'label' => __( 'Birthdays', 'bandhan-community' ),         'desc' => __( 'A sidebar widget showing today\'s and upcoming member birthdays.', 'bandhan-community' ), 'pro' => false, 'icon' => '🎂' ],
			// Pin Posts and Membership MUST be listed here statically (like every
			// other Pro module) rather than added via the bndc_toggleable_modules
			// filter from their module classes: a disabled module doesn't load,
			// so a filter-registered card would vanish from the Modules grid the
			// moment it's switched off — making it impossible to re-enable, and
			// causing the next "Save modules" (which recomputes bndc_disabled_modules
			// from the visible cards) to silently re-enable it.
			'pin_posts'  => [ 'label' => __( 'Pin Posts', 'bandhan-community' ),         'desc' => __( 'Let admins and group admins pin posts to the top of their feeds.', 'bandhan-community' ), 'pro' => true, 'icon' => '📌' ],
			'workspaces' => [ 'label' => __( 'Workspaces', 'bandhan-community' ),        'desc' => __( 'Shared workspaces with collaborative documents and task boards.', 'bandhan-community' ), 'pro' => true, 'icon' => '🗂️' ],
			'membership' => [ 'label' => __( 'Membership', 'bandhan-community' ),        'desc' => __( 'Paid membership plans/tiers with gated content and feature limits.', 'bandhan-community' ), 'pro' => true, 'icon' => '💳' ],
			'ads'        => [ 'label' => __( 'Advertising', 'bandhan-community' ),       'desc' => __( 'Sponsored cards in the feed and sidebar with scheduling, caps and click stats.', 'bandhan-community' ), 'pro' => true, 'icon' => '📢' ],
			'verification' => [ 'label' => __( 'Verification', 'bandhan-community' ),   'desc' => __( 'Verified badges for members you have vetted, granted from the Members screen.', 'bandhan-community' ), 'pro' => true, 'icon' => '✅' ],
			'ai'         => [ 'label' => __( 'AI Assistant', 'bandhan-community' ),      'desc' => __( 'Moderation, report triage and writing help. Needs your own API key and is off until you enable it.', 'bandhan-community' ), 'pro' => true, 'icon' => '✨' ],
			'app'        => [ 'label' => __( 'App Support', 'bandhan-community' ),       'desc' => __( 'Let a mobile app sign in. Adds token authentication, a device list members control, and a versioned API for whoever builds the client.', 'bandhan-community' ), 'pro' => true, 'icon' => '📱' ],
		];

		/**
		 * Filter the list of toggleable feature modules.
		 *
		 * @since 1.8.0
		 * @param array $modules id => { label, desc, pro, icon }.
		 */
		return (array) apply_filters( 'bndc_toggleable_modules', $modules );
	}
}

if ( ! function_exists( 'bndc_module_settings_panels' ) ) {
	/**
	 * Registry of per-module settings panels reachable from Settings → Modules
	 * (the gear button on a module card). A module has a panel iff its id —
	 * which must match a {@see bndc_toggleable_modules()} id — is listed here.
	 *
	 * Everything else is derived from the id by convention, so registering a
	 * panel never requires wiring a bespoke tab:
	 *
	 *   option group   bndc_settings_module_{id}
	 *   settings page  bc-settings-module-{id}   (do_settings_sections)
	 *   panel URL      admin.php?page=bndc-settings&tab=modules&module={id}
	 *
	 * Free modules are registered directly below; Pro modules append their own
	 * entry via the `bndc_module_settings_panels` filter from their module class
	 * (same pattern as `bndc_toggleable_modules`), so a panel only exists while
	 * the module that owns it is actually loaded.
	 *
	 * A module that already has its own full admin screen (e.g. Reactions,
	 * Membership, Push Notifications) can register a 'url' instead — its gear
	 * button then deep-links to that screen rather than opening a convention
	 * panel.
	 *
	 * @return array<string,array{dashicon:string,intro:string,url?:string}>
	 */
	function bndc_module_settings_panels(): array {
		$panels = [
			'groups'    => [
				'dashicon' => 'groups',
				'intro'    => __( 'Limits and privacy rules for member-created groups.', 'bandhan-community' ),
			],
			'forum'     => [
				'dashicon' => 'format-chat',
				'intro'    => __( 'Discussion forum behaviour. Pro adds tags, best answer, reply reactions, subscriptions and group forums.', 'bandhan-community' ),
			],
			'messaging' => [
				'dashicon' => 'email',
				'intro'    => __( 'Private messaging between members.', 'bandhan-community' ),
			],
			'media'     => [
				'dashicon' => 'format-image',
				'intro'    => __( 'Upload limits for photo, GIF, video and document attachments.', 'bandhan-community' ),
			],
			'birthdays' => [
				'dashicon' => 'buddicons-community',
				'intro'    => __( 'The birthdays sidebar widget and [bndc_birthdays] shortcode.', 'bandhan-community' ),
			],
		];

		/**
		 * Filter the per-module settings panel registry.
		 *
		 * @since 1.15.0
		 * @param array $panels id => { dashicon, intro }.
		 */
		return (array) apply_filters( 'bndc_module_settings_panels', $panels );
	}
}

if ( ! function_exists( 'bndc_module_settings_url' ) ) {
	/**
	 * Admin URL of a module's settings panel on Settings → Modules.
	 */
	function bndc_module_settings_url( string $module_id ): string {
		return add_query_arg(
			[ 'page' => 'bndc-settings', 'tab' => 'modules', 'module' => $module_id ],
			admin_url( 'admin.php' )
		);
	}
}

if ( ! function_exists( 'bndc_community_pages' ) ) {
	/**
	 * Catalogue of "community pages" managed on Settings → Pages: each entry
	 * is a WordPress page auto-creatable from that screen and assignable to a
	 * front-end shortcode, tracked via a `bndc_page_{id}` option holding the
	 * page ID.
	 *
	 * This is the SINGLE SOURCE OF TRUTH for that list — Admin::handle_settings_forms()
	 * (page creation + saving assignments) and admin/views/settings.php (the
	 * Pages tab UI) both read it from here instead of each keeping their own
	 * copy, specifically so a module that needs a dedicated page doesn't have
	 * to be wired into three different places to show up consistently.
	 *
	 * Pro modules add their own page here via the `bndc_community_pages` filter
	 * (e.g. the Membership module registers a `bndc_page_membership` entry) so
	 * their page appears in "Create all pages automatically" and the
	 * assignment table the moment the module is active — no separate manual
	 * setup step, per this project's "automatic backend configuration" rule.
	 *
	 * @return array<string,array{title:string,shortcode:string}> option_name => { title, shortcode }.
	 */
	function bndc_community_pages(): array {
		$pages = [
			'bndc_page_feed'          => [ 'title' => __( 'Community Feed',   'bandhan-community' ), 'shortcode' => '[bndc_feed]' ],
			'bndc_page_members'       => [ 'title' => __( 'Members',          'bandhan-community' ), 'shortcode' => '[bndc_members]' ],
			'bndc_page_groups'        => [ 'title' => __( 'Groups',           'bandhan-community' ), 'shortcode' => '[bndc_groups]' ],
			'bndc_page_messages'      => [ 'title' => __( 'Messages',         'bandhan-community' ), 'shortcode' => '[bndc_messages]' ],
			'bndc_page_notifications' => [ 'title' => __( 'Notifications',    'bandhan-community' ), 'shortcode' => '[bndc_notifications]' ],
			'bndc_page_search'        => [ 'title' => __( 'Community Search', 'bandhan-community' ), 'shortcode' => '[bndc_search]' ],
		];

		/**
		 * Filter the list of auto-creatable/assignable community pages.
		 *
		 * @since 1.14.0
		 * @param array $pages option_name => { title, shortcode }.
		 */
		return (array) apply_filters( 'bndc_community_pages', $pages );
	}
}

if ( ! function_exists( 'bndc_get_page_id' ) ) {
	/**
	 * ID of one of Bandhan Community's pages, in the current language.
	 *
	 * Resolves through WPML / Polylang when either is active. Existing code
	 * that reads get_option( 'bndc_page_members' ) keeps working; this is the
	 * translation-aware way to ask.
	 *
	 * @param string $key 'members' or 'bndc_page_members'.
	 * @return int Page ID, or 0 when none is assigned.
	 */
	function bndc_get_page_id( string $key ): int {
		return \BandhanCommunity\Core\PageManager::get_page_id( $key );
	}
}

if ( ! function_exists( 'bndc_get_page_url' ) ) {
	/**
	 * URL of one of Bandhan Community's pages.
	 *
	 * An empty string means the page cannot be visited (not set, trashed,
	 * deleted or unpublished) — leave the link out rather than print it.
	 *
	 * @param string $key 'members' or 'bndc_page_members'.
	 */
	function bndc_get_page_url( string $key ): string {
		return \BandhanCommunity\Core\PageManager::get_url( $key );
	}
}

if ( ! function_exists( 'bndc_modules_disabled_from_request' ) ) {
	/**
	 * Build the `bndc_disabled_modules` list from the ids a form submitted as on.
	 *
	 * Pro modules keep their current state while Pro is not active: their
	 * switches are locked in the UI, and this makes sure a crafted request
	 * cannot change them either.
	 *
	 * @param string[] $enabled Module ids submitted as enabled (already sanitized).
	 * @return string[] Module ids to store as disabled.
	 */
	function bndc_modules_disabled_from_request( array $enabled ): array {
		$catalogue = function_exists( 'bndc_toggleable_modules' ) ? bndc_toggleable_modules() : [];
		$is_pro    = bndc_is_pro();
		$current   = (array) get_option( 'bndc_disabled_modules', [] );
		$disabled  = [];

		foreach ( $catalogue as $id => $meta ) {
			$id = (string) $id;
			if ( ! empty( $meta['pro'] ) && ! $is_pro ) {
				if ( in_array( $id, $current, true ) ) {
					$disabled[] = $id;
				}
				continue;
			}
			if ( ! in_array( $id, $enabled, true ) ) {
				$disabled[] = $id;
			}
		}

		return $disabled;
	}
}

if ( ! function_exists( 'bndc_demo_data_categories' ) ) {
	/**
	 * Catalogue of demo-data import categories offered on Settings → Demo Data.
	 *
	 * `required` categories are always installed (shown as an always-on card in
	 * the UI, mirroring how core modules are handled elsewhere) because every
	 * other category needs demo member accounts to attribute content to.
	 *
	 * Add-ons (such as the Pro plugin) add their own categories through the
	 * `bndc_demo_data_categories` filter and seed them through
	 * `bndc_demo_data_install_state`. Their entries set `pro` to true for the badge.
	 *
	 * @return array<string,array{label:string,desc:string,pro:bool,required:bool,icon:string}>
	 */
	function bndc_demo_data_categories(): array {
		$categories = [
			'members'    => [
				'label'    => __( 'Members & Friendships', 'bandhan-community' ),
				'desc'     => __( 'Demo member accounts with profiles and bios, connected as friends.', 'bandhan-community' ),
				'pro'      => false,
				'required' => true,
				'icon'     => '👤',
			],
			'groups'     => [
				'label'    => __( 'Groups', 'bandhan-community' ),
				'desc'     => __( 'Sample groups with the demo members joined as admins and members.', 'bandhan-community' ),
				'pro'      => false,
				'required' => false,
				'icon'     => '👥',
			],
			'activities' => [
				'label'    => __( 'Feed posts', 'bandhan-community' ),
				'desc'     => __( 'Sample feed posts, with likes and comments from the demo members.', 'bandhan-community' ),
				'pro'      => false,
				'required' => false,
				'icon'     => '📝',
			],
			'forum'      => [
				'label'    => __( 'Forum', 'bandhan-community' ),
				'desc'     => __( 'Sample forums, topics and replies.', 'bandhan-community' ),
				'pro'      => false,
				'required' => false,
				'icon'     => '💬',
			],
			'forum_pro'  => [
				'label'    => __( 'Forum extras', 'bandhan-community' ),
				'desc'     => __( 'Adds tags, sticky/locked topics, best-answer marking and subscriptions to the seeded forum content.', 'bandhan-community' ),
				'pro'      => false,
				'required' => false,
				'icon'     => '🏷️',
			],
			'messages'   => [
				'label'    => __( 'Messages', 'bandhan-community' ),
				'desc'     => __( 'Direct message conversations between the demo members.', 'bandhan-community' ),
				'pro'      => false,
				'required' => false,
				'icon'     => '✉️',
			],
			'follows'    => [
				'label'    => __( 'Follows', 'bandhan-community' ),
				'desc'     => __( 'Demo members follow each other, so Follow buttons, follower counts and the Following feed tab have data.', 'bandhan-community' ),
				'pro'      => false,
				'required' => false,
				'icon'     => '👣',
			],
			'birthdays'  => [
				'label'    => __( 'Birthdays', 'bandhan-community' ),
				'desc'     => __( 'Gives demo members birthdays — some today, some upcoming — so the Birthdays widget shows content.', 'bandhan-community' ),
				'pro'      => false,
				'required' => false,
				'icon'     => '🎂',
			],
			'hashtags'   => [
				'label'    => __( 'Hashtags', 'bandhan-community' ),
				'desc'     => __( 'A few posts full of #tags, indexed so tag links and the Trending widget work.', 'bandhan-community' ),
				'pro'      => false,
				'required' => false,
				'icon'     => '#️⃣',
			],
			'media'      => [
				'label'    => __( 'Photos', 'bandhan-community' ),
				'desc'     => __( 'Generated placeholder photos attached to a few posts, so the feed gallery, lightbox and Media tabs have content.', 'bandhan-community' ),
				'pro'      => false,
				'required' => false,
				'icon'     => '🖼️',
			],
			'profile_fields' => [
				'label'    => __( 'Profile fields', 'bandhan-community' ),
				'desc'     => __( 'Sample custom profile fields (City, Skill, Interests) with values for the demo members, shown on About tabs and directory cards.', 'bandhan-community' ),
				'pro'      => false,
				'required' => false,
				'icon'     => '🪪',
			],
		];

		/**
		 * Filter the list of demo-data import categories.
		 *
		 * @since 1.13.0
		 * @param array $categories id => { label, desc, pro, required, icon }.
		 */
		return (array) apply_filters( 'bndc_demo_data_categories', $categories );
	}
}

if ( ! function_exists( 'bndc_uninstall_table_list' ) ) {
	/**
	 * The full list of database tables (without the WordPress prefix) that
	 * Bandhan Community creates across all of its migrations, and which
	 * uninstall.php drops when "Delete ALL Bandhan Community data on uninstall"
	 * is enabled.
	 *
	 * This is the SINGLE SOURCE OF TRUTH for that list — uninstall.php reads
	 * it from here instead of hardcoding its own copy, specifically so it
	 * can't quietly drift out of sync with the migrations again (that drift
	 * is exactly what made the checkbox stop deleting "ALL" data previously).
	 * tools/verify-uninstall-tables.php also reads this list to non-destructively
	 * check it against what's actually in the database.
	 *
	 * When you add a migration that creates a new table, add the table name
	 * here too.
	 *
	 * @return string[] Table names without the $wpdb->prefix.
	 */
	function bndc_uninstall_table_list(): array {
		return [
			// 0001 — activities.
			'bndc_activities',
			'bndc_activity_meta',
			// 0002 — friendships, reactions, comments.
			'bndc_friendships',
			'bndc_reactions',
			'bndc_comments',
			// 0003 — groups, messages, notifications, hashtags, profile fields, reports.
			'bndc_groups',
			'bndc_group_members',
			'bndc_messages',
			'bndc_conversations',
			'bndc_conversation_participants',
			'bndc_notifications',
			'bndc_profile_fields',
			'bndc_profile_field_values',
			'bndc_hashtags',
			'bndc_hashtag_activity',
			'bndc_reports',
			// 0004 — Pro-tier tables (schema is created by the free plugin; the
			// features themselves stay gated behind bndc_is_pro()).
			'bndc_badges',
			'bndc_badge_awards',
			'bndc_points',
			'bndc_point_totals',
			'bndc_media',
			'bndc_polls',
			'bndc_poll_options',
			'bndc_poll_votes',
			'bndc_stories',
			'bndc_story_views',
			'bndc_woo_community_products',
			// 0005 — follows.
			'bndc_follows',
			// 0008 — forum.
			'bndc_forums',
			'bndc_topics',
			'bndc_replies',
			'bndc_topic_tags',
			'bndc_topic_subscriptions',
			// 0010 — reaction types.
			'bndc_reaction_types',
			// 0011 — events.
			'bndc_events',
			'bndc_event_rsvps',
			// 0012 — member/group types.
			'bndc_member_types',
			'bndc_group_types',
			'bndc_user_member_types',
			// 0014 — bookmarks.
			'bndc_bookmarks',
			// 0015 — activity tags (mentions).
			'bndc_activity_tags',
			// 0022 — profile views.
			'bndc_profile_views',
			// 0025 — advertising.
			'bndc_ads',
			'bndc_ad_stats',
			// 0027 — membership coupons.
			'bndc_membership_coupons',
			'bndc_coupon_redemptions',
			// 0013 — birthdays.
			'bndc_member_birthdays',
			// 0016/0017 — membership plans and access rules.
			'bndc_membership_plans',
			'bndc_membership_members',
			'bndc_membership_log',
			'bndc_membership_restrictions',
			// 0018 — paid group tiers.
			'bndc_group_membership_tiers',
			'bndc_group_membership_subscriptions',
			// 0023 — push notifications.
			'bndc_push_subscriptions',
			'bndc_push_campaigns',
			'bndc_push_notification_log',
			// 0029 — importer id map.
			'bndc_import_map',
			// 0030 — workspaces. Declared in that migration's tables() method
			// rather than as inline CREATE TABLE statements, which is why they
			// were missed here originally — see the guard test in
			// tests/Unit/UninstallTableListTest.php.
			'bndc_workspaces',
			'bndc_workspace_members',
			'bndc_workspace_documents',
			'bndc_workspace_document_versions',
			'bndc_workspace_boards',
			'bndc_workspace_board_columns',
			'bndc_workspace_tasks',
			'bndc_workspace_task_comments',
			'bndc_workspace_activity',
			'bndc_workspace_templates',
			// 0031 — member verification.
			'bndc_member_verification',
			// 0032 — AI support.
			'bndc_ai_verdicts',
			'bndc_ai_queue',
			// 0034 — restricted words and the moderation log.
			'bndc_moderation_terms',
			'bndc_moderation_log',
			// 0035 — app access tokens.
			'bndc_app_tokens',
			// Migration tracking table itself.
			'bndc_migrations',
		];
	}
}

if ( ! function_exists( 'bndc_pro_features' ) ) {
	/**
	 * Canonical catalogue of Pro features — the single source of truth for the
	 * "Pro Features" card on the Pro License screen (and anywhere else a Pro
	 * feature list is shown). The Pro add-on plugin renders this list, so it
	 * stays in sync automatically.
	 *
	 * ──────────────────────────────────────────────────────────────────────
	 * WHEN YOU ADD A NEW PRO FEATURE, ADD ONE ENTRY HERE. That is the only
	 * place the Pro Features list needs to be updated.
	 * ──────────────────────────────────────────────────────────────────────
	 *
	 * @return array<string,array{label:string,desc:string,icon:string}>
	 */
	function bndc_pro_features(): array {
		$features = [
			'gamification' => [ 'label' => __( 'Gamification', 'bandhan-community' ),       'desc' => __( 'Points, badges, levels & leaderboard.', 'bandhan-community' ),          'icon' => '🏆' ],
			'media_files'  => [ 'label' => __( 'File attachments', 'bandhan-community' ),    'desc' => __( 'Attach PDFs and Office documents to posts (photos & videos are free).', 'bandhan-community' ), 'icon' => '📎' ],
			'polls'        => [ 'label' => __( 'Polls', 'bandhan-community' ),               'desc' => __( 'Single and multiple-choice polls in the feed.', 'bandhan-community' ),   'icon' => '📊' ],
			'reactions'    => [ 'label' => __( 'Reactions', 'bandhan-community' ),           'desc' => __( 'Custom emoji reactions beyond a simple like.', 'bandhan-community' ),    'icon' => '❤️' ],
			'stories'      => [ 'label' => __( 'Stories', 'bandhan-community' ),             'desc' => __( '24-hour ephemeral posts — Instagram-style stories.', 'bandhan-community' ), 'icon' => '✨' ],
			'events'       => [ 'label' => __( 'Events', 'bandhan-community' ),              'desc' => __( 'Community events with RSVP and reminders.', 'bandhan-community' ),       'icon' => '📅' ],
			'feelings'     => [ 'label' => __( 'Feelings & activity', 'bandhan-community' ), 'desc' => __( 'Add a feeling or activity to a post.', 'bandhan-community' ),             'icon' => '😊' ],
			'scheduling'   => [ 'label' => __( 'Scheduled posts', 'bandhan-community' ),     'desc' => __( 'Schedule posts to publish later.', 'bandhan-community' ),                'icon' => '⏰' ],
			'bookmarks'    => [ 'label' => __( 'Bookmarks', 'bandhan-community' ),           'desc' => __( 'Members can save posts and browse them later.', 'bandhan-community' ),   'icon' => '🔖' ],
			'reshare'      => [ 'label' => __( 'Reshare', 'bandhan-community' ),             'desc' => __( 'Members can reshare posts to their own feed.', 'bandhan-community' ),    'icon' => '🔁' ],
			'gif'          => [ 'label' => __( 'GIF Picker', 'bandhan-community' ),           'desc' => __( 'Search and attach animated GIFs to posts via Giphy.', 'bandhan-community' ), 'icon' => '🎞️' ],
			'location'     => [ 'label' => __( 'Location / Check-in', 'bandhan-community' ),  'desc' => __( 'Tag a location on posts with an interactive map popup.', 'bandhan-community' ), 'icon' => '📍' ],
			'tags'         => [ 'label' => __( 'Tag friends', 'bandhan-community' ),           'desc' => __( 'Mention members with @username autocomplete in posts.', 'bandhan-community' ), 'icon' => '🏷️' ],
			'forum_pro'    => [ 'label' => __( 'Forum (Pro)', 'bandhan-community' ),         'desc' => __( 'Subscriptions, tags, best answer & sticky topics.', 'bandhan-community' ), 'icon' => '💬' ],
			'member_types' => [ 'label' => __( 'Member types', 'bandhan-community' ),        'desc' => __( 'Categorise members into custom types.', 'bandhan-community' ),           'icon' => '🏷️' ],
			'group_types'  => [ 'label' => __( 'Group types', 'bandhan-community' ),         'desc' => __( 'Categorise groups into custom types.', 'bandhan-community' ),            'icon' => '🏷️' ],
			'woocommerce'  => [ 'label' => __( 'WooCommerce Bridge', 'bandhan-community' ),  'desc' => __( 'Sell group access, badges & point bundles.', 'bandhan-community' ),      'icon' => '🛒' ],
			'push_notifications' => [ 'label' => __( 'Push Notifications', 'bandhan-community' ), 'desc' => __( 'Browser push for activity, membership, billing, security & admin broadcasts.', 'bandhan-community' ), 'icon' => '🔔' ],
			'profile_views' => [ 'label' => __( 'Profile Views', 'bandhan-community' ), 'desc' => __( 'See who viewed your profile, with stats and a trend chart.', 'bandhan-community' ), 'icon' => '👁️' ],
		];

		/**
		 * Filter the Pro features catalogue.
		 *
		 * Third-party Pro add-ons can append their own features here so they
		 * appear in the Pro Features list automatically.
		 *
		 * @since 1.9.1
		 * @param array $features id => { label, desc, icon }.
		 */
		return (array) apply_filters( 'bndc_pro_features', $features );
	}
}

if ( ! function_exists( 'bndc_is_module_enabled' ) ) {
	/**
	 * Whether a feature module is enabled. Defaults to true (opt-out model);
	 * only ids stored in the `bndc_disabled_modules` option are off.
	 */
	function bndc_is_module_enabled( string $id ): bool {
		$disabled = (array) get_option( 'bndc_disabled_modules', [] );
		return ! in_array( $id, $disabled, true );
	}
}

if ( ! function_exists( 'bndc_filter_enabled_modules' ) ) {
	/**
	 * Remove disabled modules from a registration list. Hooked onto both the
	 * free (`bndc_registered_modules`) and Pro (`bndc_pro_modules`) module filters,
	 * so a toggle fully prevents a feature from loading.
	 *
	 * @param mixed $modules Array of Module instances.
	 * @return array<int,object>
	 */
	function bndc_filter_enabled_modules( $modules ): array {
		if ( ! is_array( $modules ) ) {
			return [];
		}

		$disabled = (array) get_option( 'bndc_disabled_modules', [] );
		if ( empty( $disabled ) ) {
			return $modules;
		}

		$forum_off = in_array( 'forum', $disabled, true );

		return array_values( array_filter( $modules, static function ( $module ) use ( $disabled, $forum_off ): bool {
			if ( ! is_object( $module ) || ! method_exists( $module, 'get_id' ) ) {
				return true;
			}
			$id = $module->get_id();

			// Forum extensions follow the main Forum toggle.
			if ( $forum_off && in_array( $id, [ 'forum_pro', 'forum_group' ], true ) ) {
				return false;
			}

			return ! in_array( $id, $disabled, true );
		} ) );
	}

	add_filter( 'bndc_registered_modules', 'bndc_filter_enabled_modules', 5 );
	add_filter( 'bndc_pro_modules',        'bndc_filter_enabled_modules', 5 );
}

if ( ! function_exists( 'bndc_reshare_active' ) ) {
	/**
	 * Whether resharing is available on this site. Off by default: an add-on
	 * that provides the reshare endpoint turns it on through the
	 * `bndc_reshare_active` filter. Existing reshares are always displayed.
	 */
	function bndc_reshare_active(): bool {
		return (bool) apply_filters( 'bndc_reshare_active', false );
	}

	// Hide the Share button (data-can-reshare) everywhere it is rendered
	// unless resharing is available.
	add_filter( 'bndc_reshare_enabled', static function ( $enabled ) {
		return $enabled && bndc_reshare_active();
	}, 5 );
}

if ( ! function_exists( 'bndc_pin_active' ) ) {
	/**
	 * Whether the Pin Posts feature is available. Off by default; an add-on
	 * that provides pinning turns it on through the `bndc_pin_active` filter.
	 */
	function bndc_pin_active(): bool {
		return (bool) apply_filters( 'bndc_pin_active', false );
	}

	// Controls the data-can-pin attribute on the feed component. The Pro
	// PinModule may add additional checks (e.g. user role) on top of this.
	add_filter( 'bndc_pin_enabled', static function ( bool $enabled ): bool {
		return $enabled && bndc_pin_active();
	}, 5 );
}

// -----------------------------------------------------------------------------
// Public activity API for other plugins
//
// ActivityStreamModule and WordPressPostsModule record their auto-activities
// through private methods. These functions give other plugins (an LMS plugin,
// for example) the same ability without reaching into internal classes, so
// Bandhan Community can change its repositories without breaking them.
//
// The pattern for a plugin is:
//   1. bndc_add_activity()     — record the event, with meta that links it back
//                              to the plugin's own object.
//   2. bndc_activity_formatted — mark it is_stream and attach a stream_card at
//                              render time, so the phrase stays translatable
//                              and the card always shows current data. The
//                              'link' card kind is meant for this.
//   3. bndc_delete_activities_by_meta() — clean up when that object is deleted.
// -----------------------------------------------------------------------------

if ( ! function_exists( 'bndc_reserved_activity_types' ) ) {
	/**
	 * Activity types Bandhan Community itself writes. bndc_add_activity() refuses
	 * them, so another plugin cannot create rows that Bandhan Community's own
	 * modules would then misread.
	 *
	 * @since 1.0.0
	 * @return string[]
	 */
	function bndc_reserved_activity_types(): array {
		return [ 'status', 'share', 'profile_photo', 'cover_photo', 'group_join', 'group_create', 'friendship', 'wp_post' ];
	}
}

if ( ! function_exists( 'bndc_add_activity' ) ) {
	/**
	 * Record a feed activity on behalf of another plugin.
	 *
	 * The content is the fallback text shown when nothing formats the
	 * activity at render time; a small set of inline tags is allowed.
	 *
	 * @since 1.0.0
	 *
	 * @param array{user_id: int, type: string, content: string, privacy?: string, meta?: array<string, scalar>} $args Activity data.
	 *        - type should carry the plugin's prefix, e.g. 'myplugin_course_completed'.
	 *        - privacy is 'public' (default), 'friends' or 'private'.
	 *        - meta is stored in bndc_activity_meta, e.g. [ 'myplugin_course' => 12 ].
	 * @return int New activity ID, or 0 when the activity was not recorded.
	 */
	function bndc_add_activity( array $args ): int {
		$user_id = isset( $args['user_id'] ) ? (int) $args['user_id'] : 0;
		$type    = isset( $args['type'] ) ? sanitize_key( (string) $args['type'] ) : '';
		$content = isset( $args['content'] ) ? (string) $args['content'] : '';
		$privacy = isset( $args['privacy'] ) ? (string) $args['privacy'] : 'public';
		$meta    = isset( $args['meta'] ) && is_array( $args['meta'] ) ? $args['meta'] : [];

		if ( $user_id <= 0 || ! get_userdata( $user_id ) || '' === $type || '' === trim( $content ) ) {
			return 0;
		}

		if ( in_array( $type, bndc_reserved_activity_types(), true ) || ! bndc_is_module_enabled( 'feed' ) ) {
			return 0;
		}

		if ( ! in_array( $privacy, [ 'public', 'friends', 'private' ], true ) ) {
			$privacy = 'public';
		}

		$content = wp_kses(
			$content,
			[
				'a'      => [ 'href' => true ],
				'strong' => [],
				'em'     => [],
			]
		);

		/**
		 * Filter whether a plugin activity is recorded.
		 *
		 * @since 1.0.0
		 * @param bool                $record Whether to record (default true).
		 * @param array<string,mixed> $args   The activity data.
		 */
		if ( ! apply_filters( 'bndc_add_activity_enabled', true, $args ) ) {
			return 0;
		}

		$activity_id = ( new \BandhanCommunity\Modules\Feed\FeedRepository() )->create_activity( [
			'user_id' => $user_id,
			'type'    => $type,
			'content' => $content,
			'privacy' => $privacy,
		] );

		if ( ! $activity_id ) {
			return 0;
		}

		foreach ( $meta as $meta_key => $meta_value ) {
			$meta_key = sanitize_key( (string) $meta_key );

			if ( '' !== $meta_key && is_scalar( $meta_value ) ) {
				bndc_set_activity_meta( (int) $activity_id, $meta_key, (string) $meta_value );
			}
		}

		/**
		 * Fires after a plugin activity is recorded.
		 *
		 * @since 1.0.0
		 * @param int                 $activity_id New activity ID.
		 * @param array<string,mixed> $args        The activity data.
		 */
		do_action( 'bndc_activity_added', (int) $activity_id, $args );

		return (int) $activity_id;
	}
}

if ( ! function_exists( 'bndc_find_activity' ) ) {
	/**
	 * Find a member's live activity of one type linked to a meta value.
	 *
	 * Lets a plugin avoid posting the same event twice. The lookup starts
	 * from the member's own rows (indexed on user_id), so its cost depends on
	 * one member's activity, not the whole site's.
	 *
	 * @since 1.0.0
	 *
	 * @param int    $user_id    Member.
	 * @param string $type       Activity type.
	 * @param string $meta_key   Meta key.
	 * @param string $meta_value Meta value.
	 * @return int Activity ID, or 0.
	 */
	function bndc_find_activity( int $user_id, string $type, string $meta_key, string $meta_value ): int {
		global $wpdb;

		if ( $user_id <= 0 || '' === $type || '' === $meta_key ) {
			return 0;
		}

		$activities = $wpdb->prefix . 'bndc_activities';
		$meta       = $wpdb->prefix . 'bndc_activity_meta';

		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$id = $wpdb->get_var( $wpdb->prepare(
			"SELECT a.id FROM {$activities} a
			INNER JOIN {$meta} m ON m.activity_id = a.id
			WHERE a.user_id = %d AND a.type = %s AND a.deleted_at IS NULL
			AND m.meta_key = %s AND m.meta_value = %s
			LIMIT 1",
			$user_id,
			sanitize_key( $type ),
			$meta_key,
			$meta_value
		) );

		return $id ? (int) $id : 0;
	}
}

if ( ! function_exists( 'bndc_delete_activity' ) ) {
	/**
	 * Remove an activity from the feed (soft delete, like a member deleting
	 * their own post).
	 *
	 * @since 1.0.0
	 *
	 * @param int $activity_id Activity ID.
	 * @return void
	 */
	function bndc_delete_activity( int $activity_id ): void {
		if ( $activity_id > 0 ) {
			( new \BandhanCommunity\Modules\Feed\FeedRepository() )->delete_activity( $activity_id );
		}
	}
}

if ( ! function_exists( 'bndc_delete_activities_by_meta' ) ) {
	/**
	 * Remove every live activity linked to a meta value, e.g. all activities
	 * about a course that has been deleted.
	 *
	 * @since 1.0.0
	 *
	 * @param string $meta_key   Meta key.
	 * @param string $meta_value Meta value.
	 * @return int Number of activities removed.
	 */
	function bndc_delete_activities_by_meta( string $meta_key, string $meta_value ): int {
		global $wpdb;

		if ( '' === $meta_key ) {
			return 0;
		}

		$activities = $wpdb->prefix . 'bndc_activities';
		$meta       = $wpdb->prefix . 'bndc_activity_meta';

		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$ids = $wpdb->get_col( $wpdb->prepare(
			"SELECT a.id FROM {$activities} a
			INNER JOIN {$meta} m ON m.activity_id = a.id
			WHERE m.meta_key = %s AND m.meta_value = %s AND a.deleted_at IS NULL",
			$meta_key,
			$meta_value
		) );

		foreach ( $ids as $id ) {
			bndc_delete_activity( (int) $id );
		}

		return count( $ids );
	}
}

// -----------------------------------------------------------------------------
// Public group membership API for other plugins
//
// GroupsModule's join/leave logic lives inside its REST and AJAX handlers.
// These functions let another plugin (such as an LMS plugin, for example, adding course
// students to a course group) manage membership without calling internal
// classes, and fire the same actions a normal join/leave fires, so feed
// posts, counts and notifications behave exactly as usual.
//
// They do not check the current user's permissions: the calling plugin
// decides who may be added. They do respect bans and never remove the owner.
// -----------------------------------------------------------------------------

if ( ! function_exists( 'bndc_get_group' ) ) {
	/**
	 * Get a live group (not deleted).
	 *
	 * @since 1.0.0
	 *
	 * @param int $group_id Group ID.
	 * @return object|null Group row, or null.
	 */
	function bndc_get_group( int $group_id ): ?object {
		if ( $group_id <= 0 ) {
			return null;
		}

		$group = ( new \BandhanCommunity\Modules\Groups\GroupRepository() )->get_group( $group_id );

		return ( $group && 'active' === (string) $group->status ) ? $group : null;
	}
}

if ( ! function_exists( 'bndc_get_groups_list' ) ) {
	/**
	 * Live groups of every visibility, as id => name, sorted by name.
	 *
	 * For admin pickers. Includes private and hidden groups, so never show
	 * the result to a visitor.
	 *
	 * @since 1.0.0
	 *
	 * @param int $limit Maximum groups (1–500).
	 * @return array<int, string>
	 */
	function bndc_get_groups_list( int $limit = 200 ): array {
		global $wpdb;

		$table = $wpdb->prefix . 'bndc_groups';
		$limit = max( 1, min( $limit, 500 ) );

		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$rows = $wpdb->get_results( $wpdb->prepare(
			"SELECT id, name FROM {$table} WHERE status = 'active' AND deleted_at IS NULL ORDER BY name ASC LIMIT %d",
			$limit
		) );

		$list = [];
		foreach ( (array) $rows as $row ) {
			$list[ (int) $row->id ] = (string) $row->name;
		}

		return $list;
	}
}

if ( ! function_exists( 'bndc_get_group_membership' ) ) {
	/**
	 * A member's row in a group: role and status, or null when there is none.
	 *
	 * @since 1.0.0
	 *
	 * @param int $group_id Group ID.
	 * @param int $user_id  User ID.
	 * @return object|null Object with role and status, or null.
	 */
	function bndc_get_group_membership( int $group_id, int $user_id ): ?object {
		global $wpdb;

		if ( $group_id <= 0 || $user_id <= 0 ) {
			return null;
		}

		$table = $wpdb->prefix . 'bndc_group_members';

		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$row = $wpdb->get_row( $wpdb->prepare(
			"SELECT role, status FROM {$table} WHERE group_id = %d AND user_id = %d LIMIT 1",
			$group_id,
			$user_id
		) );

		return $row ?: null;
	}
}

if ( ! function_exists( 'bndc_is_group_member' ) ) {
	/**
	 * Whether a user is an active member of a group.
	 *
	 * @since 1.0.0
	 *
	 * @param int $group_id Group ID.
	 * @param int $user_id  User ID.
	 * @return bool
	 */
	function bndc_is_group_member( int $group_id, int $user_id ): bool {
		$row = bndc_get_group_membership( $group_id, $user_id );

		return $row && 'active' === (string) $row->status;
	}
}

if ( ! function_exists( 'bndc_get_group_member_role' ) ) {
	/**
	 * An active member's role: 'admin', 'moderator', 'member', or '' when not a member.
	 *
	 * @since 1.0.0
	 *
	 * @param int $group_id Group ID.
	 * @param int $user_id  User ID.
	 * @return string
	 */
	function bndc_get_group_member_role( int $group_id, int $user_id ): string {
		$row = bndc_get_group_membership( $group_id, $user_id );

		return ( $row && 'active' === (string) $row->status ) ? (string) $row->role : '';
	}
}

if ( ! function_exists( 'bndc_add_group_member' ) ) {
	/**
	 * Add a user to a group as a member, on behalf of another plugin.
	 *
	 * Works for private and hidden groups too (no invitation needed): the
	 * calling plugin is responsible for deciding that the user belongs there.
	 * A banned user is never added back.
	 *
	 * @since 1.0.0
	 *
	 * @param int $group_id Group ID.
	 * @param int $user_id  User ID.
	 * @return bool True when the user was added; false when the group or user
	 *              does not exist, the user is banned, or already a member.
	 */
	function bndc_add_group_member( int $group_id, int $user_id ): bool {
		if ( ! bndc_get_group( $group_id ) || $user_id <= 0 || ! get_userdata( $user_id ) ) {
			return false;
		}

		$row = bndc_get_group_membership( $group_id, $user_id );

		if ( $row && in_array( (string) $row->status, [ 'active', 'banned' ], true ) ) {
			return false;
		}

		/** This filter is documented in includes/Modules/Groups/GroupsModule.php */
		if ( ! apply_filters( 'bndc_user_can_join_group', true, $user_id, $group_id ) ) {
			return false;
		}

		( new \BandhanCommunity\Modules\Groups\GroupRepository() )->add_member( $group_id, $user_id, 'member' );

		/** This action is documented in includes/Modules/Groups/GroupsModule.php */
		do_action( 'bndc_member_joined_group', $user_id, $group_id, 'member' );

		return true;
	}
}

if ( ! function_exists( 'bndc_remove_group_member' ) ) {
	/**
	 * Remove a member from a group, on behalf of another plugin.
	 *
	 * The group owner (role 'admin') is never removed.
	 *
	 * @since 1.0.0
	 *
	 * @param int $group_id Group ID.
	 * @param int $user_id  User ID.
	 * @return bool True when the user was removed.
	 */
	function bndc_remove_group_member( int $group_id, int $user_id ): bool {
		$role = bndc_get_group_member_role( $group_id, $user_id );

		if ( '' === $role || 'admin' === $role ) {
			return false;
		}

		( new \BandhanCommunity\Modules\Groups\GroupRepository() )->remove_member( $group_id, $user_id );

		/** This action is documented in includes/Modules/Groups/GroupsModule.php */
		do_action( 'bndc_member_left_group', $user_id, $group_id );

		return true;
	}
}

if ( ! function_exists( 'bndc_inline_start' ) ) {
	/**
	 * Start capturing a template's inline JS/CSS so it can be attached to an
	 * enqueued handle with wp_add_inline_script() / wp_add_inline_style().
	 */
	function bndc_inline_start(): void {
		ob_start();
	}
}

if ( ! function_exists( 'bndc_inline_add' ) ) {
	/**
	 * Attach inline code to the plugin's inline handle.
	 *
	 * @param string $code Raw JS or CSS (no wrapping tags).
	 * @param string $type 'script' or 'style'.
	 */
	function bndc_inline_add( string $code, string $type = 'script' ): void {
		$code = trim( $code );
		if ( '' === $code ) {
			return;
		}

		if ( 'style' === $type ) {
			if ( ! wp_style_is( 'bndc-inline', 'registered' ) ) {
				wp_register_style( 'bndc-inline', false, [], BNDC_VERSION );
			}
			wp_enqueue_style( 'bndc-inline' );
			wp_add_inline_style( 'bndc-inline', $code );
			return;
		}

		if ( ! wp_script_is( 'bndc-inline', 'registered' ) ) {
			wp_register_script( 'bndc-inline', false, [], BNDC_VERSION, true );
		}
		wp_enqueue_script( 'bndc-inline' );
		wp_add_inline_script( 'bndc-inline', $code );
	}
}

if ( ! function_exists( 'bndc_inline_end' ) ) {
	/**
	 * Stop capturing and attach the captured code to the plugin's inline handle.
	 *
	 * @param string $type 'script' or 'style'.
	 */
	function bndc_inline_end( string $type = 'script' ): void {
		bndc_inline_add( (string) ob_get_clean(), $type );
	}
}

if ( ! function_exists( 'bndc_enqueue_emoji_picker' ) ) {
	/**
	 * Enqueue the locally bundled emoji-picker web component (ES module).
	 */
	function bndc_enqueue_emoji_picker(): void {
		if ( ! wp_script_is( 'bndc-emoji-picker', 'registered' ) ) {
			wp_register_script( 'bndc-emoji-picker', BNDC_PLUGIN_URL . 'public/assets/vendor/emoji-picker-element/index.js', [], BNDC_VERSION, true );
		}
		wp_enqueue_script( 'bndc-emoji-picker' );
	}
}

if ( ! function_exists( 'bndc_user_can_view_friend_list' ) ) {
	/**
	 * Whether the current viewer may see a member's friend list.
	 *
	 * Signed-in members only. When the site's default profile visibility is
	 * "friends only", the list is limited to the owner, their friends and
	 * administrators.
	 *
	 * @param int $owner_id The member whose friends are listed.
	 */
	function bndc_user_can_view_friend_list( int $owner_id ): bool {
		$viewer = get_current_user_id();
		if ( $viewer < 1 ) {
			return false;
		}
		if ( $viewer === $owner_id || current_user_can( 'manage_options' ) ) {
			return true;
		}
		if ( 'friends' === get_option( 'bndc_default_privacy', 'public' ) ) {
			return ( new \BandhanCommunity\Modules\Friends\FriendRepository() )->are_friends( $viewer, $owner_id );
		}
		return true;
	}
}

if ( ! function_exists( 'bndc_escape_code_fences' ) ) {
	/**
	 * Escape the HTML kept inside ``` fenced blocks.
	 *
	 * Posts saved while text formatting was on may hold HTML tags inside code
	 * fences. When formatting is later switched off those tags must be shown
	 * as text, never run as markup.
	 *
	 * @param string $text Stored post content.
	 */
	function bndc_escape_code_fences( string $text ): string {
		if ( ! str_contains( $text, '```' ) ) {
			return $text;
		}
		return (string) preg_replace_callback(
			'/(```[^\n`]*\n)(.*?)(\n?```)/su',
			static fn( array $m ): string => $m[1] . htmlspecialchars( htmlspecialchars_decode( $m[2], ENT_QUOTES ), ENT_QUOTES, 'UTF-8' ) . $m[3],
			$text
		);
	}
}
