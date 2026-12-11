<?php
/**
 * Friends Module — friend requests, mutual friends, and user blocking.
 *
 * @package BandhanCommunity\Modules\Friends
 */
declare( strict_types=1 );
namespace BandhanCommunity\Modules\Friends;

defined( 'ABSPATH' ) || exit;
use BandhanCommunity\Core\Loader;
use BandhanCommunity\Core\Module;
use BandhanCommunity\Core\Plugin;

class FriendsModule implements Module {

	private FriendRepository $repository;

	public function __construct( private readonly Plugin $plugin ) {
		$this->repository = new FriendRepository();
	}

	public function get_id(): string { return 'friends'; }

	public function register( Loader $loader ): void {
		// Add a permission gate on messaging: blocked users cannot message.
		$loader->add_filter( 'bndc_user_can_message', $this, 'gate_messaging', 10, 3 );
		// Feed privacy: only show private posts to friends.
		$loader->add_filter( 'bndc_feed_query_args', $this, 'apply_privacy_filter', 10, 3 );

		$loader->add_action( 'wp_ajax_bndc_send_friend_request',   $this, 'ajax_send_request' );
		$loader->add_action( 'wp_ajax_bndc_accept_friend_request', $this, 'ajax_accept_request' );
		$loader->add_action( 'wp_ajax_bndc_reject_friend_request', $this, 'ajax_reject_request' );
		$loader->add_action( 'wp_ajax_bndc_remove_friend',         $this, 'ajax_remove_friend' );
		$loader->add_action( 'wp_ajax_bndc_block_user',            $this, 'ajax_block_user' );
	}

	public function register_rest_routes(): void {
		// Friend list.
		register_rest_route( BNDC_REST_NS, '/users/(?P<id>\d+)/friends', [
			[
				'methods'             => \WP_REST_Server::READABLE,
				'callback'            => [ $this, 'rest_get_friends' ],
				'permission_callback' => 'bndc_rest_public_permission',
			],
			[
				'methods'             => \WP_REST_Server::CREATABLE,
				'callback'            => [ $this, 'rest_send_request' ],
				'permission_callback' => [ $this, 'rest_require_login' ],
			],
		] );

		// Accept / reject / remove.
		register_rest_route( BNDC_REST_NS, '/users/(?P<id>\d+)/friends/(?P<fid>\d+)', [
			[
				'methods'             => \WP_REST_Server::EDITABLE,
				'callback'            => [ $this, 'rest_respond_request' ],
				'permission_callback' => [ $this, 'rest_require_login' ],
			],
			[
				'methods'             => \WP_REST_Server::DELETABLE,
				'callback'            => [ $this, 'rest_remove_friend' ],
				'permission_callback' => [ $this, 'rest_require_login' ],
			],
		] );

		// Pending requests.
		register_rest_route( BNDC_REST_NS, '/friends/requests', [
			[
				'methods'             => \WP_REST_Server::READABLE,
				'callback'            => [ $this, 'rest_pending_requests' ],
				'permission_callback' => [ $this, 'rest_require_login' ],
			],
		] );

		// Friendship status between current user and another.
		register_rest_route( BNDC_REST_NS, '/friends/status/(?P<id>\d+)', [
			[
				'methods'             => \WP_REST_Server::READABLE,
				'callback'            => [ $this, 'rest_friendship_status' ],
				'permission_callback' => [ $this, 'rest_require_login' ],
			],
		] );

		// Block / unblock.
		register_rest_route( BNDC_REST_NS, '/users/(?P<id>\d+)/block', [
			[
				'methods'             => \WP_REST_Server::CREATABLE,
				'callback'            => [ $this, 'rest_block_user' ],
				'permission_callback' => [ $this, 'rest_require_login' ],
			],
			[
				'methods'             => \WP_REST_Server::DELETABLE,
				'callback'            => [ $this, 'rest_unblock_user' ],
				'permission_callback' => [ $this, 'rest_require_login' ],
			],
		] );

		// The current user's own block list (Settings → Blocked members).
		register_rest_route( BNDC_REST_NS, '/me/blocked', [
			[
				'methods'             => \WP_REST_Server::READABLE,
				'callback'            => [ $this, 'rest_blocked_list' ],
				'permission_callback' => [ $this, 'rest_require_login' ],
			],
		] );

		// Mute / unmute (one-directional, private — see bndc_mute_user()).
		register_rest_route( BNDC_REST_NS, '/users/(?P<id>\d+)/mute', [
			[
				'methods'             => \WP_REST_Server::CREATABLE,
				'callback'            => [ $this, 'rest_mute_user' ],
				'permission_callback' => [ $this, 'rest_require_login' ],
			],
			[
				'methods'             => \WP_REST_Server::DELETABLE,
				'callback'            => [ $this, 'rest_unmute_user' ],
				'permission_callback' => [ $this, 'rest_require_login' ],
			],
		] );
	}

	// -------------------------------------------------------------------------
	// REST handlers
	// -------------------------------------------------------------------------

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
		return rest_ensure_response( [ 'success' => true, 'data' => $friends ] );
	}

	public function rest_send_request( \WP_REST_Request $request ): \WP_REST_Response|\WP_Error {
		$sender_id   = get_current_user_id();
		$receiver_id = (int) $request->get_param( 'id' );

		// Anti-abuse: 20 friend requests / hour (tunable via bndc_rate_limit_config).
		$limited = bndc_rate_limit( 'friend_request', 20, HOUR_IN_SECONDS );
		if ( is_wp_error( $limited ) ) {
			return $limited;
		}

		// Reuses the same bndc_user_can_follow capability FollowModule checks —
		// "follow & connect" is one plan capability covering both following
		// and sending friend requests (see the Pro add-on documentation).
		if ( ! (bool) apply_filters( 'bndc_user_can_follow', true, $sender_id ) ) {
			return new \WP_Error( 'bndc_forbidden', __( 'Your plan does not include sending connection requests.', 'bandhan-community' ), [ 'status' => 403 ] );
		}

		if ( $sender_id === $receiver_id )
			return new \WP_Error( 'bndc_invalid', __( 'You cannot send a request to yourself.', 'bandhan-community' ), [ 'status' => 400 ] );
		if ( ! get_userdata( $receiver_id ) )
			return new \WP_Error( 'bndc_not_found', __( 'User not found.', 'bandhan-community' ), [ 'status' => 404 ] );

		$status = $this->repository->get_friendship_status( $sender_id, $receiver_id );
		if ( 'accepted' === $status )
			return new \WP_Error( 'bndc_conflict', __( 'You are already friends.', 'bandhan-community' ), [ 'status' => 409 ] );
		if ( 'blocked' === $status )
			return new \WP_Error( 'bndc_forbidden', __( 'You cannot send a request to this user.', 'bandhan-community' ), [ 'status' => 403 ] );
		if ( in_array( $status, [ 'request_sent', 'request_received' ], true ) )
			return new \WP_Error( 'bndc_conflict', __( 'A friend request already exists.', 'bandhan-community' ), [ 'status' => 409 ] );

		$this->repository->send_request( $sender_id, $receiver_id );

		/** @since 1.0.0 */
		do_action( 'bndc_friend_request_sent', $sender_id, $receiver_id );

		return rest_ensure_response( [ 'success' => true, 'message' => __( 'Friend request sent!', 'bandhan-community' ) ] );
	}

	public function rest_respond_request( \WP_REST_Request $request ): \WP_REST_Response|\WP_Error {
		$current_user = get_current_user_id();
		$sender_id    = (int) $request->get_param( 'fid' );
		$data         = $request->get_json_params();
		$action       = sanitize_key( $data['action'] ?? 'accept' );

		if ( 'accept' === $action ) {
			$this->repository->accept_request( $current_user, $sender_id );
			do_action( 'bndc_friend_request_accepted', $current_user, $sender_id );
			return rest_ensure_response( [ 'success' => true, 'message' => __( 'Friend request accepted!', 'bandhan-community' ) ] );
		}

		$this->repository->reject_request( $current_user, $sender_id );
		do_action( 'bndc_friend_request_rejected', $current_user, $sender_id );
		return rest_ensure_response( [ 'success' => true ] );
	}

	public function rest_remove_friend( \WP_REST_Request $request ): \WP_REST_Response {
		$user_id  = get_current_user_id();
		$friend_id = (int) $request->get_param( 'fid' );

		$this->repository->remove_friendship( $user_id, $friend_id );

		/** @since 1.0.0 */
		do_action( 'bndc_friendship_removed', $user_id, $friend_id );

		return rest_ensure_response( [ 'success' => true ] );
	}

	public function rest_pending_requests( \WP_REST_Request $request ): \WP_REST_Response {
		return rest_ensure_response( [
			'success' => true,
			'data'    => $this->repository->get_pending_requests( get_current_user_id() ),
		] );
	}

	public function rest_friendship_status( \WP_REST_Request $request ): \WP_REST_Response {
		$user_id  = get_current_user_id();
		$other_id = (int) $request->get_param( 'id' );

		$mutual = $this->repository->get_mutual_friends( $user_id, $other_id );

		return rest_ensure_response( [
			'success' => true,
			'data'    => [
				'status'          => $this->repository->get_friendship_status( $user_id, $other_id ),
				'mutual_friends'  => count( $mutual ),
				'friend_count'    => $this->repository->count_friends( $other_id ),
			],
		] );
	}

	public function rest_block_user( \WP_REST_Request $request ): \WP_REST_Response|\WP_Error {
		$blocker_id = get_current_user_id();
		$blocked_id = (int) $request->get_param( 'id' );

		if ( $blocker_id === $blocked_id ) {
			return new \WP_Error( 'bndc_invalid', __( 'You cannot block yourself.', 'bandhan-community' ), [ 'status' => 400 ] );
		}
		if ( ! get_userdata( $blocked_id ) ) {
			return new \WP_Error( 'bndc_not_found', __( 'User not found.', 'bandhan-community' ), [ 'status' => 404 ] );
		}

		$this->repository->block_user( $blocker_id, $blocked_id );

		/** @since 1.0.0 */
		do_action( 'bndc_user_blocked', $blocker_id, $blocked_id );

		return rest_ensure_response( [ 'success' => true, 'message' => __( 'User blocked.', 'bandhan-community' ) ] );
	}

	public function rest_unblock_user( \WP_REST_Request $request ): \WP_REST_Response {
		$this->repository->unblock_user( get_current_user_id(), (int) $request->get_param( 'id' ) );
		return rest_ensure_response( [ 'success' => true, 'message' => __( 'User unblocked.', 'bandhan-community' ) ] );
	}

	public function rest_blocked_list( \WP_REST_Request $request ): \WP_REST_Response {
		return rest_ensure_response( [
			'success' => true,
			'data'    => $this->repository->get_blocked_users( get_current_user_id() ),
		] );
	}

	public function rest_mute_user( \WP_REST_Request $request ): \WP_REST_Response|\WP_Error {
		$user_id   = get_current_user_id();
		$target_id = (int) $request->get_param( 'id' );

		if ( $user_id === $target_id ) {
			return new \WP_Error( 'bndc_invalid', __( 'You cannot mute yourself.', 'bandhan-community' ), [ 'status' => 400 ] );
		}
		if ( ! get_userdata( $target_id ) ) {
			return new \WP_Error( 'bndc_not_found', __( 'User not found.', 'bandhan-community' ), [ 'status' => 404 ] );
		}

		bndc_mute_user( $user_id, $target_id );

		return rest_ensure_response( [ 'success' => true, 'message' => __( 'User muted. You will no longer see their posts.', 'bandhan-community' ) ] );
	}

	public function rest_unmute_user( \WP_REST_Request $request ): \WP_REST_Response {
		bndc_unmute_user( get_current_user_id(), (int) $request->get_param( 'id' ) );
		return rest_ensure_response( [ 'success' => true, 'message' => __( 'User unmuted.', 'bandhan-community' ) ] );
	}

	// -------------------------------------------------------------------------
	// Filters
	// -------------------------------------------------------------------------

	public function gate_messaging( bool $can_message, int $sender_id, int $recipient_id ): bool {
		if ( ! $can_message ) return false;
		// Block if either user has blocked the other.
		if ( $this->repository->is_blocked( $sender_id, $recipient_id ) ) return false;
		if ( $this->repository->is_blocked( $recipient_id, $sender_id ) ) return false;
		return true;
	}

	public function apply_privacy_filter( array $args, int $user_id, string $context ): array {
		// If viewing another user's profile, hide their private posts unless friends.
		if ( ! empty( $args['user_id'] ) && $args['user_id'] !== $user_id ) {
			$are_friends = $this->repository->are_friends( $user_id, (int) $args['user_id'] );
			if ( ! $are_friends ) {
				$args['privacy'] = 'public';
			}
		}
		return $args;
	}

	// -------------------------------------------------------------------------
	// Permission + AJAX
	// -------------------------------------------------------------------------

	public function rest_require_login(): bool|\WP_Error {
		if ( ! is_user_logged_in() ) return new \WP_Error( 'bndc_not_logged_in', __( 'You must be logged in.', 'bandhan-community' ), [ 'status' => 401 ] );
		return true;
	}

	public function ajax_send_request(): void {
		check_ajax_referer( 'bndc_friends_nonce', 'nonce' );
		if ( ! is_user_logged_in() ) wp_send_json_error( [], 401 );
		$receiver_id = absint( wp_unslash( $_POST['user_id'] ?? 0 ) );
		$this->repository->send_request( get_current_user_id(), $receiver_id );
		do_action( 'bndc_friend_request_sent', get_current_user_id(), $receiver_id );
		wp_send_json_success( [ 'message' => __( 'Friend request sent!', 'bandhan-community' ) ] );
	}

	public function ajax_accept_request(): void {
		check_ajax_referer( 'bndc_friends_nonce', 'nonce' );
		if ( ! is_user_logged_in() ) wp_send_json_error( [], 401 );
		$sender_id = absint( wp_unslash( $_POST['user_id'] ?? 0 ) );
		$this->repository->accept_request( get_current_user_id(), $sender_id );
		do_action( 'bndc_friend_request_accepted', get_current_user_id(), $sender_id );
		wp_send_json_success( [ 'message' => __( 'Friend request accepted!', 'bandhan-community' ) ] );
	}

	public function ajax_reject_request(): void {
		check_ajax_referer( 'bndc_friends_nonce', 'nonce' );
		if ( ! is_user_logged_in() ) wp_send_json_error( [], 401 );
		$sender_id = absint( wp_unslash( $_POST['user_id'] ?? 0 ) );
		$this->repository->reject_request( get_current_user_id(), $sender_id );
		do_action( 'bndc_friend_request_rejected', get_current_user_id(), $sender_id );
		wp_send_json_success();
	}

	public function ajax_remove_friend(): void {
		check_ajax_referer( 'bndc_friends_nonce', 'nonce' );
		if ( ! is_user_logged_in() ) wp_send_json_error( [], 401 );
		$friend_id = absint( wp_unslash( $_POST['user_id'] ?? 0 ) );
		$this->repository->remove_friendship( get_current_user_id(), $friend_id );
		do_action( 'bndc_friendship_removed', get_current_user_id(), $friend_id );
		wp_send_json_success();
	}

	public function ajax_block_user(): void {
		check_ajax_referer( 'bndc_friends_nonce', 'nonce' );
		if ( ! is_user_logged_in() ) wp_send_json_error( [], 401 );
		$blocked_id = absint( wp_unslash( $_POST['user_id'] ?? 0 ) );
		$this->repository->block_user( get_current_user_id(), $blocked_id );
		do_action( 'bndc_user_blocked', get_current_user_id(), $blocked_id );
		wp_send_json_success();
	}
}
