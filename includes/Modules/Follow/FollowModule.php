<?php
/**
 * Follow Module — Facebook-style one-directional follow / following.
 *
 * Coexists with the Friends module: following someone does not require their
 * approval and is independent of friendship status. Can be disabled from
 * Settings → Users & Groups → "Follow / Following".
 *
 * @package BandhanCommunity\Modules\Follow
 */

declare( strict_types=1 );

namespace BandhanCommunity\Modules\Follow;

defined( 'ABSPATH' ) || exit;

use BandhanCommunity\Core\Loader;
use BandhanCommunity\Core\Module;
use BandhanCommunity\Core\Plugin;

class FollowModule implements Module {

	private FollowRepository $repository;

	public function __construct( private readonly Plugin $plugin ) {
		$this->repository = new FollowRepository();
	}

	public function get_id(): string { return 'follow'; }

	/**
	 * Whether the follow feature is enabled in admin settings.
	 */
	public static function is_enabled(): bool {
		return (bool) get_option( 'bndc_enable_follow', true );
	}

	public function register( Loader $loader ): void {
		// Populate the dashboard profile card's Followers / Following counts.
		$loader->add_filter( 'bndc_dashboard_profile_stats', $this, 'inject_dashboard_stats', 10, 2 );
	}

	public function register_rest_routes(): void {
		// Follow / unfollow a user.
		register_rest_route( BNDC_REST_NS, '/users/(?P<id>\d+)/follow', [
			[
				'methods'             => \WP_REST_Server::CREATABLE,
				'callback'            => [ $this, 'rest_follow' ],
				'permission_callback' => [ $this, 'rest_require_login' ],
			],
			[
				'methods'             => \WP_REST_Server::DELETABLE,
				'callback'            => [ $this, 'rest_unfollow' ],
				'permission_callback' => [ $this, 'rest_require_login' ],
			],
		] );

		// Followers / following lists.
		register_rest_route( BNDC_REST_NS, '/users/(?P<id>\d+)/followers', [
			[
				'methods'             => \WP_REST_Server::READABLE,
				'callback'            => [ $this, 'rest_followers' ],
				'permission_callback' => 'bndc_rest_public_permission',
			],
		] );
		register_rest_route( BNDC_REST_NS, '/users/(?P<id>\d+)/following', [
			[
				'methods'             => \WP_REST_Server::READABLE,
				'callback'            => [ $this, 'rest_following' ],
				'permission_callback' => 'bndc_rest_public_permission',
			],
		] );

		// Follow status + counts between the current user and another user.
		register_rest_route( BNDC_REST_NS, '/follow/status/(?P<id>\d+)', [
			[
				'methods'             => \WP_REST_Server::READABLE,
				'callback'            => [ $this, 'rest_status' ],
				'permission_callback' => 'bndc_rest_public_permission',
			],
		] );
	}

	// -------------------------------------------------------------------------
	// REST handlers
	// -------------------------------------------------------------------------

	public function rest_follow( \WP_REST_Request $request ): \WP_REST_Response|\WP_Error {
		if ( ! self::is_enabled() ) {
			return new \WP_Error( 'bndc_disabled', __( 'Following is disabled.', 'bandhan-community' ), [ 'status' => 403 ] );
		}

		$follower_id  = get_current_user_id();
		$following_id = (int) $request->get_param( 'id' );

		/**
		 * Filter whether a user is allowed to follow others at all (a
		 * blanket capability check, distinct from is_enabled() which is a
		 * site-wide module toggle). Membership (Pro) hooks in here to gate
		 * this on a plan's `can_follow` capability.
		 *
		 * @since 1.12.0
		 * @param bool $can_follow  Whether the user may follow others.
		 * @param int  $follower_id The user attempting to follow.
		 */
		if ( ! (bool) apply_filters( 'bndc_user_can_follow', true, $follower_id ) ) {
			return new \WP_Error( 'bndc_forbidden', __( 'Your plan does not include following.', 'bandhan-community' ), [ 'status' => 403 ] );
		}

		if ( $follower_id === $following_id ) {
			return new \WP_Error( 'bndc_invalid', __( 'You cannot follow yourself.', 'bandhan-community' ), [ 'status' => 400 ] );
		}
		if ( ! get_userdata( $following_id ) ) {
			return new \WP_Error( 'bndc_not_found', __( 'User not found.', 'bandhan-community' ), [ 'status' => 404 ] );
		}

		// Anti-abuse: 60 follows / hour.
		$limited = bndc_rate_limit( 'follow', 60, HOUR_IN_SECONDS );
		if ( is_wp_error( $limited ) ) {
			return $limited;
		}

		// A blocked pair (either direction) cannot follow each other.
		if ( class_exists( \BandhanCommunity\Modules\Friends\FriendRepository::class ) ) {
			$friends = new \BandhanCommunity\Modules\Friends\FriendRepository();
			if ( $friends->is_blocked( $follower_id, $following_id ) || $friends->is_blocked( $following_id, $follower_id ) ) {
				return new \WP_Error( 'bndc_forbidden', __( 'You cannot follow this user.', 'bandhan-community' ), [ 'status' => 403 ] );
			}
		}

		$this->repository->follow( $follower_id, $following_id );

		/**
		 * Fires after a user follows another user.
		 *
		 * @since 1.1.0
		 * @param int $follower_id  The user doing the following.
		 * @param int $following_id The user being followed.
		 */
		do_action( 'bndc_user_followed', $follower_id, $following_id );

		return rest_ensure_response( [
			'success' => true,
			'data'    => [
				'is_following'    => true,
				'follower_count'  => $this->repository->count_followers( $following_id ),
				'following_count' => $this->repository->count_following( $following_id ),
			],
		] );
	}

	public function rest_unfollow( \WP_REST_Request $request ): \WP_REST_Response {
		$follower_id  = get_current_user_id();
		$following_id = (int) $request->get_param( 'id' );

		$this->repository->unfollow( $follower_id, $following_id );

		/**
		 * Fires after a user unfollows another user.
		 *
		 * @since 1.1.0
		 */
		do_action( 'bndc_user_unfollowed', $follower_id, $following_id );

		return rest_ensure_response( [
			'success' => true,
			'data'    => [
				'is_following'    => false,
				'follower_count'  => $this->repository->count_followers( $following_id ),
				'following_count' => $this->repository->count_following( $following_id ),
			],
		] );
	}

	public function rest_followers( \WP_REST_Request $request ): \WP_REST_Response|\WP_Error {
		$user_id = (int) $request->get_param( 'id' );
		if ( ! self::is_enabled() || ! get_userdata( $user_id ) ) {
			return new \WP_Error( 'bndc_not_found', __( 'User not found.', 'bandhan-community' ), [ 'status' => 404 ] );
		}
		if ( 'friends' === get_option( 'bndc_default_privacy', 'public' ) && ! bndc_user_can_view_friend_list( $user_id ) ) {
			return new \WP_Error( 'bndc_forbidden', __( 'You cannot view this list.', 'bandhan-community' ), [ 'status' => 403 ] );
		}
		return rest_ensure_response( [
			'success' => true,
			'data'    => $this->repository->get_followers( $user_id ),
		] );
	}

	public function rest_following( \WP_REST_Request $request ): \WP_REST_Response|\WP_Error {
		$user_id = (int) $request->get_param( 'id' );
		if ( ! self::is_enabled() || ! get_userdata( $user_id ) ) {
			return new \WP_Error( 'bndc_not_found', __( 'User not found.', 'bandhan-community' ), [ 'status' => 404 ] );
		}
		if ( 'friends' === get_option( 'bndc_default_privacy', 'public' ) && ! bndc_user_can_view_friend_list( $user_id ) ) {
			return new \WP_Error( 'bndc_forbidden', __( 'You cannot view this list.', 'bandhan-community' ), [ 'status' => 403 ] );
		}
		return rest_ensure_response( [
			'success' => true,
			'data'    => $this->repository->get_following( $user_id ),
		] );
	}

	public function rest_status( \WP_REST_Request $request ): \WP_REST_Response|\WP_Error {
		$other_id = (int) $request->get_param( 'id' );
		$me       = get_current_user_id();

		if ( ! get_userdata( $other_id ) ) {
			return new \WP_Error( 'bndc_not_found', __( 'User not found.', 'bandhan-community' ), [ 'status' => 404 ] );
		}

		return rest_ensure_response( [
			'success' => true,
			'data'    => [
				'enabled'         => self::is_enabled(),
				'is_following'    => $me ? $this->repository->is_following( $me, $other_id ) : false,
				'follower_count'  => $this->repository->count_followers( $other_id ),
				'following_count' => $this->repository->count_following( $other_id ),
			],
		] );
	}

	// -------------------------------------------------------------------------
	// Filters
	// -------------------------------------------------------------------------

	/**
	 * Add real follower / following counts to the dashboard profile card stats.
	 *
	 * @param array<string,int> $stats   Stat map (posts, followers, following).
	 * @param int               $user_id The user the card is for.
	 * @return array<string,int>
	 */
	public function inject_dashboard_stats( array $stats, int $user_id ): array {
		if ( $user_id <= 0 || ! self::is_enabled() ) {
			return $stats;
		}

		$stats['followers'] = $this->repository->count_followers( $user_id );
		$stats['following'] = $this->repository->count_following( $user_id );

		return $stats;
	}

	// -------------------------------------------------------------------------
	// Permission
	// -------------------------------------------------------------------------

	public function rest_require_login(): bool|\WP_Error {
		if ( ! is_user_logged_in() ) {
			return new \WP_Error( 'bndc_not_logged_in', __( 'You must be logged in.', 'bandhan-community' ), [ 'status' => 401 ] );
		}
		return true;
	}
}
