<?php
/**
 * Feed Module — activity feed, posts, reactions, and comments.
 *
 * @package BandhanCommunity\Modules\Feed
 */

declare( strict_types=1 );

namespace BandhanCommunity\Modules\Feed;

defined( 'ABSPATH' ) || exit;

use BandhanCommunity\Core\Loader;
use BandhanCommunity\Core\Module;
use BandhanCommunity\Core\Plugin;

/**
 * Class FeedModule
 */
class FeedModule implements Module {

	private FeedRepository $repository;

	public function __construct( private readonly Plugin $plugin ) {
		$this->repository = new FeedRepository();
	}

	public function get_id(): string {
		return 'feed';
	}

	public function register( Loader $loader ): void {
		// Shortcode for embedding the feed.
		add_shortcode( 'bndc_feed', [ $this, 'render_feed_shortcode' ] );

		// AJAX handlers for logged-in and guest users.
		$loader->add_action( 'wp_ajax_bndc_create_post',        $this, 'ajax_create_post' );
		$loader->add_action( 'wp_ajax_bndc_delete_post',        $this, 'ajax_delete_post' );
		$loader->add_action( 'wp_ajax_bndc_react_to_post',      $this, 'ajax_react' );
		$loader->add_action( 'wp_ajax_bndc_add_comment',        $this, 'ajax_add_comment' );
		$loader->add_action( 'wp_ajax_bndc_delete_comment',     $this, 'ajax_delete_comment' );
		$loader->add_action( 'wp_ajax_nopriv_bndc_react_to_post', $this, 'ajax_not_logged_in' );

		/**
		 * Expose the full format_activity() pipeline to Pro modules via a filter.
		 *
		 * Usage (from any module, e.g. PinModule):
		 *   $formatted = (array) apply_filters( 'bndc_format_single_activity', $raw_row );
		 *
		 * The filter passes the raw activity DB row as both the filterable value
		 * and the first argument, so external callers never need a FeedModule ref.
		 * Returns the full array produced by format_activity() — identical to what
		 * every post in the regular feed receives.
		 */
		add_filter( 'bndc_format_single_activity', [ $this, 'format_activity_public' ] );

		// Rich-text markers → HTML at render time. Priority 6: after the
		// profanity filter (5), before hashtag anchors are inserted (7).
		// Gated at runtime by the Settings → Feed "Text formatting" toggle.
		$loader->add_filter( 'bndc_activity_content', $this, 'render_rich_text', 6, 1 );
	}

	/**
	 * bndc_activity_content callback: convert formatting markers to HTML.
	 */
	public function render_rich_text( string $content ): string {
		return bndc_rich_text_enabled() ? bndc_render_rich_text( $content ) : bndc_escape_code_fences( $content );
	}

	/**
	 * Public wrapper so external code (Pro modules) can invoke the full
	 * format_activity() pipeline without holding a FeedModule reference.
	 *
	 * Called exclusively via the `bndc_format_single_activity` filter.
	 *
	 * @param object $activity Raw activity DB row.
	 * @return array<string,mixed> Fully formatted activity array.
	 */
	public function format_activity_public( object $activity ): array {
		return $this->format_activity( $activity );
	}

	public function register_rest_routes(): void {
		// Feed list.
		register_rest_route( BNDC_REST_NS, '/feed', [
			[
				'methods'             => \WP_REST_Server::READABLE,
				'callback'            => [ $this, 'rest_get_feed' ],
				'permission_callback' => 'bndc_rest_public_permission',
				'args'                => $this->get_feed_args(),
			],
			[
				'methods'             => \WP_REST_Server::CREATABLE,
				'callback'            => [ $this, 'rest_create_post' ],
				'permission_callback' => [ $this, 'rest_require_login' ],
			],
		] );

		// Single activity.
		register_rest_route( BNDC_REST_NS, '/feed/(?P<id>\d+)', [
			[
				'methods'             => \WP_REST_Server::READABLE,
				'callback'            => [ $this, 'rest_get_activity' ],
				'permission_callback' => 'bndc_rest_public_permission',
			],
			[
				'methods'             => \WP_REST_Server::EDITABLE,
				'callback'            => [ $this, 'rest_update_activity' ],
				'permission_callback' => [ $this, 'rest_can_edit_activity' ],
			],
			[
				'methods'             => \WP_REST_Server::DELETABLE,
				'callback'            => [ $this, 'rest_delete_activity' ],
				'permission_callback' => [ $this, 'rest_can_edit_activity' ],
			],
		] );

		// Comments.
		register_rest_route( BNDC_REST_NS, '/feed/(?P<id>\d+)/comments', [
			[
				'methods'             => \WP_REST_Server::READABLE,
				'callback'            => [ $this, 'rest_get_comments' ],
				'permission_callback' => 'bndc_rest_public_permission',
			],
			[
				'methods'             => \WP_REST_Server::CREATABLE,
				'callback'            => [ $this, 'rest_create_comment' ],
				'permission_callback' => [ $this, 'rest_require_login' ],
			],
		] );

		register_rest_route( BNDC_REST_NS, '/comments/(?P<id>\d+)', [
			[
				'methods'             => \WP_REST_Server::DELETABLE,
				'callback'            => [ $this, 'rest_delete_comment' ],
				'permission_callback' => [ $this, 'rest_require_login' ],
			],
		] );

		// Reactions.
		register_rest_route( BNDC_REST_NS, '/reactions', [
			[
				'methods'             => \WP_REST_Server::CREATABLE,
				'callback'            => [ $this, 'rest_add_reaction' ],
				'permission_callback' => [ $this, 'rest_require_login' ],
			],
		] );

		register_rest_route( BNDC_REST_NS, '/reactions/(?P<id>\d+)', [
			[
				'methods'             => \WP_REST_Server::DELETABLE,
				'callback'            => [ $this, 'rest_remove_reaction' ],
				'permission_callback' => [ $this, 'rest_require_login' ],
			],
		] );

		// Who reacted to an object (for the "people who liked this" list).
		register_rest_route( BNDC_REST_NS, '/reactions/(?P<id>\d+)/users', [
			[
				'methods'             => \WP_REST_Server::READABLE,
				'callback'            => [ $this, 'rest_reaction_users' ],
				'permission_callback' => 'bndc_rest_public_permission',
				'args'                => [
					'object_type' => [ 'default' => 'activity', 'sanitize_callback' => 'sanitize_key' ],
				],
			],
		] );
	}

	/**
	 * REST: list the users who reacted to an object.
	 */
	public function rest_reaction_users( \WP_REST_Request $request ): \WP_REST_Response {
		$object_id   = (int) $request->get_param( 'id' );
		$object_type = sanitize_key( (string) ( $request->get_param( 'object_type' ) ?: 'activity' ) );

		// Who reacted is part of the post's audience too. Without this, the
		// names of everyone who liked a private post are readable by anyone who
		// knows its id — the post stays hidden while its readership does not.
		if ( ! in_array( $object_type, [ 'activity', 'comment' ], true ) ) {
			return rest_ensure_response( [ 'success' => true, 'data' => [] ] );
		}

		if ( 'activity' === $object_type ) {
			$activity = $this->repository->get_activity( $object_id );
		} else {
			$comment  = $this->repository->get_comment( $object_id );
			$activity = $comment ? $this->repository->get_activity( (int) $comment->activity_id ) : null;
		}

		if ( ! $activity || ! bndc_user_can_view_activity( $activity ) ) {
			return rest_ensure_response( [ 'success' => true, 'data' => [] ] );
		}

		$rows = $this->repository->get_reactors( $object_id, $object_type, 100 );

		$data = array_map( static function ( object $row ): array {
			$user = get_userdata( (int) $row->user_id );
			return [
				'user_id'       => (int) $row->user_id,
				'name'          => $user ? $user->display_name : __( 'Unknown', 'bandhan-community' ),
				'username'      => $user ? $user->user_login : '',
				'avatar_url'    => get_avatar_url( (int) $row->user_id, [ 'size' => 48 ] ),
				'reaction_type' => $row->reaction_type,
			];
		}, $rows );

		return rest_ensure_response( [ 'success' => true, 'data' => $data ] );
	}

	// -------------------------------------------------------------------------
	// REST handlers
	// -------------------------------------------------------------------------

	public function rest_get_feed( \WP_REST_Request $request ): \WP_REST_Response {
		try {
			return $this->build_feed_response( $request );
		} catch ( \Throwable $e ) {
			bndc_log( 'feed read error: ' . $e->getMessage() . ' @ ' . $e->getFile() . ':' . $e->getLine() );
			return rest_ensure_response( [
				'success' => false,
				'data'    => [],
				'meta'    => [ 'next_cursor' => null ],
				'message' => current_user_can( 'manage_options' )
					? 'Feed error: ' . $e->getMessage() . ' @ ' . str_replace( BNDC_PLUGIN_DIR, '', $e->getFile() ) . ':' . $e->getLine()
					: __( 'Could not load the feed.', 'bandhan-community' ),
			] );
		}
	}

	/**
	 * Validate the feed filter tab value.
	 *
	 * `following` requires a logged-in user (guests fall back to All);
	 * unknown values fall back to '' (All).
	 */
	private function sanitize_feed_filter( string $filter ): string {
		if ( ! in_array( $filter, [ 'following', 'trending', 'media' ], true ) ) {
			return '';
		}
		if ( 'following' === $filter && ! is_user_logged_in() ) {
			return '';
		}
		return $filter;
	}

	private function build_feed_response( \WP_REST_Request $request ): \WP_REST_Response {
		$args = [
			'per_page' => min( max( 1, (int) ( $request->get_param( 'per_page' ) ?? 20 ) ), 50 ),
			'cursor'   => max( 0, (int) ( $request->get_param( 'cursor' ) ?? 0 ) ),
			'user_id'  => max( 0, (int) ( $request->get_param( 'user_id' ) ?? 0 ) ),
			'group_id' => max( 0, (int) ( $request->get_param( 'group_id' ) ?? 0 ) ),
			'type'     => sanitize_key( (string) ( $request->get_param( 'type' ) ?? '' ) ),
			'hashtag'  => sanitize_title( (string) ( $request->get_param( 'hashtag' ) ?? '' ) ),
			'filter'   => $this->sanitize_feed_filter( (string) ( $request->get_param( 'filter' ) ?? '' ) ),
		];

		/**
		 * Filter the feed query arguments.
		 *
		 * @since 1.0.0
		 * @param array           $args    Feed query arguments.
		 * @param int             $user_id Currently logged-in user ID (0 if guest).
		 * @param string          $context Request context.
		 */
		$filtered = apply_filters( 'bndc_feed_query_args', $args, get_current_user_id(), 'rest' );
		$args = is_array( $filtered ) ? $filtered : $args;

		$result = $this->repository->get_feed( $args );

		/**
		 * Filter the feed items before they are returned.
		 *
		 * @since 1.0.0
		 * @param object[] $items   Array of activity objects.
		 * @param int      $user_id Currently logged-in user ID.
		 */
		$result['items'] = apply_filters( 'bndc_feed_items', $result['items'], get_current_user_id() );

		// Format each item defensively: a single post that errors while being
		// formatted (e.g. a misbehaving content filter) must never blank the
		// whole feed — skip it and log instead.
		$data = [];
		foreach ( $result['items'] as $item ) {
			try {
				$data[] = $this->format_activity( $item );
			} catch ( \Throwable $e ) {
				bndc_log( 'feed item format error (id ' . ( $item->id ?? '?' ) . '): ' . $e->getMessage() );
			}
		}

		/**
		 * Filter the complete feed REST response before it is returned.
		 *
		 * The Pro PinModule hooks here (priority 10) to:
		 *   1. Query pinned posts for the current context.
		 *   2. Remove pinned post IDs from $response['data'] to avoid duplicates.
		 *   3. Prepend pinned posts (with is_pinned:true) to $response['data'].
		 *
		 * @since 1.11.0
		 * @param array{success:bool,data:array,meta:array} $response The assembled response.
		 * @param array                                      $args     The feed query args (per_page, cursor, user_id, group_id, …).
		 */
		$response = (array) apply_filters( 'bndc_feed_response', [
			'success' => true,
			'data'    => $data,
			'meta'    => [ 'next_cursor' => $result['next_cursor'] ],
		], $args );

		return rest_ensure_response( $response );
	}

	public function rest_create_post( \WP_REST_Request $request ): \WP_REST_Response|\WP_Error {
		$user_id = get_current_user_id();
		$data    = $request->get_json_params();

		// Anti-flood: 15 posts / 5 minutes (tunable via bndc_rate_limit_config).
		$limited = bndc_rate_limit( 'post_create', 15, 5 * MINUTE_IN_SECONDS );
		if ( is_wp_error( $limited ) ) {
			return $limited;
		}

		// Strips all tags except inside ``` code fences (displayed escaped).
		$content = bndc_sanitize_post_content( (string) ( $data['content'] ?? '' ) );

		// A post may contain only media (no text). The client sets has_media when
		// files are attached; the media itself is uploaded and linked to this
		// activity in a follow-up request to the /media endpoint.
		$has_media = ! empty( $data['has_media'] );

		if ( '' === $content && ! $has_media ) {
			return new \WP_Error( 'bndc_empty_post', __( 'Post content cannot be empty.', 'bandhan-community' ), [ 'status' => 400 ] );
		}

		$max_length = (int) get_option( 'bndc_max_post_length', 5000 );
		if ( mb_strlen( $content ) > $max_length ) {
			return new \WP_Error( 'bndc_post_too_long', __( 'Post content is too long.', 'bandhan-community' ), [ 'status' => 400 ] );
		}

		$activity_data = [
			'user_id'  => $user_id,
			'type'     => 'status',
			'content'  => $content,
			'privacy'  => in_array( $data['privacy'] ?? 'public', [ 'public', 'friends', 'private' ], true )
				? $data['privacy']
				: 'public',
		];

		// Associate the post with a group when created from a group feed.
		$group_id = isset( $data['group_id'] ) ? (int) $data['group_id'] : 0;
		if ( $group_id > 0 ) {
			// Only members of a group may post into it (site admins excepted).
			// This also rejects ids that are not a group at all.
			$posting_group = ( new \BandhanCommunity\Modules\Groups\GroupRepository() )->get_group( $group_id );
			if ( ! $posting_group ) {
				return new \WP_Error( 'bndc_not_found', __( 'Group not found.', 'bandhan-community' ), [ 'status' => 404 ] );
			}
			if ( ! current_user_can( 'manage_options' )
				&& ! ( new \BandhanCommunity\Modules\Groups\GroupRepository() )->is_member( $group_id, $user_id )
			) {
				return new \WP_Error( 'bndc_forbidden', __( 'Join this group to post in it.', 'bandhan-community' ), [ 'status' => 403 ] );
			}
			$activity_data['group_id'] = $group_id;
		}

		/**
		 * Filter the activity insert data before it is written to the database.
		 *
		 * Lets modules augment or override the row (e.g. the Pro Scheduling
		 * module sets `status` to "scheduled" and a `publish_at` timestamp when
		 * the request carries a future publish date). Implementations should
		 * return a WP_Error to abort creation with a client-facing message.
		 *
		 * @since 1.7.0
		 * @param array<string,mixed>            $activity_data The data to be inserted.
		 * @param array<string,mixed>            $request_data  The raw JSON request body.
		 * @param int                            $user_id       The posting user's ID.
		 */
		$activity_data = apply_filters( 'bndc_activity_create_data', $activity_data, $data, $user_id );

		if ( is_wp_error( $activity_data ) ) {
			return $activity_data;
		}

		/**
		 * Fires before an activity post is created.
		 *
		 * @since 1.0.0
		 * @param array $activity_data Data to be inserted.
		 * @param int   $user_id       The posting user's ID.
		 */
		do_action( 'bndc_before_activity_posted', $activity_data, $user_id );

		$activity_id = $this->repository->create_activity( $activity_data );

		if ( ! $activity_id ) {
			global $wpdb;
			if ( $wpdb->last_error ) {
				bndc_log( 'Post insert failed: ' . $wpdb->last_error );
			}
			return new \WP_Error( 'bndc_post_failed', __( 'Failed to create post. Please try again.', 'bandhan-community' ), [ 'status' => 500 ] );
		}

		/**
		 * Fires after an activity post is created.
		 *
		 * @since 1.0.0
		 * @param int   $activity_id   The new activity ID.
		 * @param array $activity_data The data that was inserted.
		 */
		do_action( 'bndc_after_activity_posted', $activity_id, $activity_data );

		// Background ("status card") — only for short, text-only posts. Store the
		// validated preset key; the CSS is resolved at render time.
		$bg_key = sanitize_key( (string) ( $data['background'] ?? '' ) );
		if (
			'' !== $bg_key
			&& ! $has_media
			&& '' !== $content
			&& mb_strlen( $content ) <= (int) apply_filters( 'bndc_post_background_max_chars', 280 )
			&& '' !== bndc_post_background_css( $bg_key )
		) {
			bndc_set_activity_meta( $activity_id, 'bndc_post_bg', $bg_key );
		}

		$activity = $this->repository->get_activity( $activity_id );

		$message = ( $activity && 'scheduled' === $activity->status )
			? __( 'Post scheduled!', 'bandhan-community' )
			: __( 'Post published!', 'bandhan-community' );

		return rest_ensure_response( [
			'success' => true,
			'data'    => $this->format_activity( $activity ),
			'message' => $message,
		] );
	}

	public function rest_get_activity( \WP_REST_Request $request ): \WP_REST_Response|\WP_Error {
		$activity = $this->repository->get_activity( (int) $request->get_param( 'id' ) );

		if ( ! $activity ) {
			return new \WP_Error( 'bndc_not_found', __( 'Activity not found.', 'bandhan-community' ), [ 'status' => 404 ] );
		}

		// The feed list has filtered by privacy since day one; this by-id path
		// never did, so a friends-only or private post was hidden from the feed
		// and then served in full to a guest who simply asked for its id.
		// Verified against a live site before and after this line.
		if ( ! bndc_user_can_view_activity( $activity ) ) {
			return bndc_forbidden_error();
		}

		return rest_ensure_response( [ 'success' => true, 'data' => $this->format_activity( $activity ) ] );
	}

	public function rest_update_activity( \WP_REST_Request $request ): \WP_REST_Response|\WP_Error {
		$activity_id = (int) $request->get_param( 'id' );
		$data        = $request->get_json_params();
		// Same sanitizer as post creation so ``` code fences (which may keep
		// HTML tags for display) survive an edit round-trip.
		$content     = bndc_sanitize_post_content( (string) ( $data['content'] ?? '' ) );

		$activity = $this->repository->get_activity( $activity_id );
		if ( ! $activity ) {
			return new \WP_Error( 'bndc_not_found', __( 'Post not found.', 'bandhan-community' ), [ 'status' => 404 ] );
		}

		// Only user-authored posts (normal posts and reshares) may be edited.
		// System / activity-stream entries (group_join, friendship, photo
		// updates, …) store machine-generated content with an embedded card
		// marker and must never be opened in the text editor.
		$editable = in_array( (string) $activity->type, [ 'activity', 'status', 'share' ], true );

		/**
		 * Filter whether an activity's text content may be edited.
		 *
		 * @since 1.9.1
		 * @param bool   $editable Whether the post is editable.
		 * @param object $activity The activity row.
		 */
		if ( ! apply_filters( 'bndc_activity_editable', $editable, $activity ) ) {
			return new \WP_Error( 'bndc_not_editable', __( 'This post can’t be edited.', 'bandhan-community' ), [ 'status' => 403 ] );
		}

		$this->repository->update_activity( $activity_id, [ 'content' => $content ] );

		// Mark the post as edited — but only when the text really changed
		// (saving without a change must not add the "Edited" label). The
		// updated_at column can't be used for this: it also moves on
		// reaction/comment count updates.
		if ( (string) $activity->content !== $content ) {
			bndc_set_activity_meta( $activity_id, 'edited_at', gmdate( 'Y-m-d H:i:s' ) );
		}

		do_action( 'bndc_activity_updated', $activity_id, get_current_user_id() );

		return rest_ensure_response( [ 'success' => true ] );
	}

	public function rest_delete_activity( \WP_REST_Request $request ): \WP_REST_Response {
		$activity_id = (int) $request->get_param( 'id' );

		// If this activity is a reshare, keep the original's share count in sync.
		$activity = $this->repository->get_activity( $activity_id );
		if ( $activity && 'share' === $activity->type && ! empty( $activity->parent_id ) ) {
			$this->repository->decrement_share_count( (int) $activity->parent_id );
		}

		$this->repository->delete_activity( $activity_id );

		/**
		 * Fires after an activity is deleted.
		 *
		 * @since 1.0.0
		 * @param int $activity_id The deleted activity ID.
		 * @param int $user_id     The user who deleted it.
		 */
		do_action( 'bndc_activity_deleted', $activity_id, get_current_user_id() );

		return rest_ensure_response( [ 'success' => true ] );
	}

	public function rest_add_reaction( \WP_REST_Request $request ): \WP_REST_Response|\WP_Error {
		$data         = $request->get_json_params();
		$user_id      = get_current_user_id();
		$object_type  = sanitize_key( $data['object_type'] ?? 'activity' );
		$object_id    = (int) ( $data['object_id'] ?? 0 );
		$reaction     = sanitize_key( $data['reaction'] ?? 'like' );

		if ( ! $object_id || ! in_array( $object_type, [ 'activity', 'comment' ], true ) ) {
			return new \WP_Error( 'bndc_invalid', __( 'Invalid object.', 'bandhan-community' ), [ 'status' => 400 ] );
		}

		// Reactions only on content the user is allowed to see.
		$target_activity = null;
		if ( 'activity' === $object_type ) {
			$target_activity = $this->repository->get_activity( $object_id );
		} else {
			$target_comment  = $this->repository->get_comment( $object_id );
			$target_activity = $target_comment ? $this->repository->get_activity( (int) $target_comment->activity_id ) : null;
		}
		if ( ! $target_activity ) {
			return new \WP_Error( 'bndc_not_found', __( 'Content not found.', 'bandhan-community' ), [ 'status' => 404 ] );
		}
		if ( ! bndc_user_can_view_activity( $target_activity ) ) {
			return bndc_forbidden_error();
		}

		$limited = bndc_rate_limit( 'reaction', 120, 5 * MINUTE_IN_SECONDS );
		if ( is_wp_error( $limited ) ) {
			return $limited;
		}

		if ( ! preg_match( '/^[a-z0-9_-]{1,32}$/', $reaction ) ) {
			$reaction = 'like';
		}

		$is_new = $this->repository->add_reaction( $user_id, $object_type, $object_id, $reaction );
		if ( ! $is_new ) {
			// Changing an existing reaction must not notify the author again.
			return rest_ensure_response( [ 'success' => true ] );
		}

		/**
		 * Fires when a user reacts to an activity.
		 *
		 * @since 1.0.0
		 * @param int    $object_id     The activity/comment ID.
		 * @param int    $user_id       The reacting user.
		 * @param string $reaction_type The reaction type (like, love, etc).
		 */
		do_action( 'bndc_activity_liked', $object_id, $user_id, $reaction );

		return rest_ensure_response( [ 'success' => true ] );
	}

	public function rest_remove_reaction( \WP_REST_Request $request ): \WP_REST_Response {
		$reaction_id = (int) $request->get_param( 'id' );
		$user_id     = get_current_user_id();

		$this->repository->remove_reaction( $reaction_id, $user_id );

		do_action( 'bndc_activity_unliked', $reaction_id, $user_id );

		return rest_ensure_response( [ 'success' => true ] );
	}

	// -------------------------------------------------------------------------
	// Permission callbacks
	// -------------------------------------------------------------------------

	public function rest_require_login(): bool|\WP_Error {
		if ( ! is_user_logged_in() ) {
			return new \WP_Error( 'bndc_not_logged_in', __( 'You must be logged in.', 'bandhan-community' ), [ 'status' => 401 ] );
		}
		return true;
	}

	public function rest_can_edit_activity( \WP_REST_Request $request ): bool|\WP_Error {
		if ( ! is_user_logged_in() ) {
			return new \WP_Error( 'bndc_not_logged_in', __( 'You must be logged in.', 'bandhan-community' ), [ 'status' => 401 ] );
		}

		$activity = $this->repository->get_activity( (int) $request->get_param( 'id' ) );

		if ( ! $activity ) {
			return new \WP_Error( 'bndc_not_found', __( 'Activity not found.', 'bandhan-community' ), [ 'status' => 404 ] );
		}

		if ( (int) $activity->user_id !== get_current_user_id() && ! current_user_can( 'manage_options' ) ) {
			return new \WP_Error( 'bndc_forbidden', __( 'You cannot edit this post.', 'bandhan-community' ), [ 'status' => 403 ] );
		}

		return true;
	}

	// -------------------------------------------------------------------------
	// Helpers
	// -------------------------------------------------------------------------

	/**
	 * Format a raw activity object into the API response shape.
	 *
	 * @param object $activity Raw DB row.
	 * @return array<string, mixed>
	 */
	private function format_activity( object $activity ): array {
		global $wpdb;
		$user        = get_userdata( (int) $activity->user_id );
		$current_uid = get_current_user_id();

		$bg_key   = bndc_get_activity_meta( (int) $activity->id, 'bndc_post_bg' );
		$bg_image = bndc_get_activity_meta( (int) $activity->id, 'bndc_post_bg_image' );
		$content  = $this->rendered_content( $activity, $bg_key );

		$user_reacted = false;
		if ( $current_uid ) {
			$reactions_table = $wpdb->prefix . 'bndc_reactions';
			$user_reacted    = (bool) $wpdb->get_var( $wpdb->prepare(
				"SELECT 1 FROM {$reactions_table} WHERE object_type='activity' AND object_id=%d AND user_id=%d LIMIT 1",
				(int) $activity->id,
				$current_uid
			) );
		}

		$formatted = [
			'id'              => (int) $activity->id,
			'user_id'         => (int) $activity->user_id,
			'author_name'     => $user ? $user->display_name : '',
			'author_username' => $user ? $user->user_login : '',
			'author_avatar'   => get_avatar_url( (int) $activity->user_id, [ 'size' => 56 ] ),
			'type'            => $activity->type,
			'content'         => $content,
			'raw_content'     => (string) $activity->content,
			'background'      => $bg_key,
			'bg_image'        => $bg_image,
			'privacy'         => $activity->privacy,
			'reaction_count'  => (int) $activity->reaction_count,
			'comment_count'   => (int) $activity->comment_count,
			'share_count'     => (int) ( $activity->share_count ?? 0 ),
			'user_reacted'    => $user_reacted,
			'user_shared'     => $current_uid ? $this->repository->user_has_shared( $current_uid, (int) $activity->id ) : false,
			'created_at'      => $activity->created_at,
			// True when the author changed the text after publishing (edited_at
			// meta is only written by rest_update_activity on a real change).
			'is_edited'       => '' !== bndc_get_activity_meta( (int) $activity->id, 'edited_at' ),
			// Pin state — is_pinned comes from the DB column; can_pin is overridden
			// by the Pro PinModule via the bndc_activity_formatted filter based on
			// the current user's role and the activity's context.
			'is_pinned'       => (bool) ( $activity->is_pinned ?? false ),
			'can_pin'         => false,
			// Group context — populated below when the post belongs to a group.
			'group_id'        => null,
			'group_name'      => null,
			'group_url'       => null,
		];

		// If this activity was posted in a group, attach the group's name and URL
		// so the front-end can render the "in [Group Name]" context badge.
		// A per-request static cache avoids re-querying the same group row for
		// every post in the feed when many posts come from the same group.
		if ( ! empty( $activity->group_id ) ) {
			static $group_cache = [];
			$gid = (int) $activity->group_id;

			if ( ! array_key_exists( $gid, $group_cache ) ) {
				$group_repo          = new \BandhanCommunity\Modules\Groups\GroupRepository();
				$group_cache[ $gid ] = $group_repo->get_group( $gid );
			}

			$group = $group_cache[ $gid ];
			if ( $group ) {
				$formatted['group_id']   = $gid;
				$formatted['group_name'] = $group->name;
				$formatted['group_url']  = bndc_group_url( $group->slug );
			}
		}

		// Reshare: embed the original post (or flag it as unavailable).
		if ( 'share' === $activity->type && ! empty( $activity->parent_id ) ) {
			$formatted['is_share'] = true;
			$formatted['shared']   = $this->build_shared_payload( (int) $activity->parent_id );
		}

		/**
		 * Filter the fully formatted activity payload.
		 *
		 * Pro modules (e.g. custom Reactions) use this to add fields such as the
		 * viewer's current reaction without modifying the free serializer.
		 *
		 * @since 1.6.0
		 * @param array<string,mixed> $formatted The formatted activity.
		 * @param object              $activity  The raw activity row.
		 */
		return (array) apply_filters( 'bndc_activity_formatted', $formatted, $activity );
	}

	/**
	 * Render an activity's content to HTML: run the content filters (media,
	 * hashtags, etc.) and wrap short text-only posts in a coloured status card
	 * or an image-background card.
	 *
	 * @param object $activity Raw activity row.
	 * @param string $bg_key   Resolved background preset key ('' if none).
	 */
	private function rendered_content( object $activity, string $bg_key = '' ): string {
		/**
		 * Filter the rendered content of an activity post.
		 *
		 * @since 1.0.0
		 * @param string $content     The activity content.
		 * @param int    $activity_id The activity ID.
		 * @param int    $user_id     The author's user ID.
		 */
		$content = apply_filters( 'bndc_activity_content', (string) $activity->content, (int) $activity->id, (int) $activity->user_id );

		// Quote-card text: escaped first (XSS-safe), then formatting markers
		// converted, then newlines. Shared by both card branches below.
		$quote_text = static function ( string $raw ): string {
			$safe = esc_html( $raw );
			if ( bndc_rich_text_enabled() ) {
				// escape_code=false: the whole string is already esc_html'd,
				// so fence contents must not be escaped a second time.
				$safe = bndc_render_rich_text( $safe, false );
			}
			return nl2br( $safe );
		};

		// Image background card — takes priority over colour presets.
		$bg_image = bndc_get_activity_meta( (int) $activity->id, 'bndc_post_bg_image' );
		if ( '' !== $bg_image ) {
			$content = sprintf(
				'<div class="bc-post-quote bc-post-quote--image" style="background-image:url(%s)"><p class="bc-post-quote__text">%s</p></div>',
				esc_url( $bg_image ),
				$quote_text( (string) $activity->content )
			);
			return $content;
		}

		// Colour / gradient "status card" background.
		$bg_css = bndc_post_background_css( $bg_key );
		if ( '' !== $bg_css ) {
			$content = sprintf(
				'<div class="bc-post-quote" style="background:%s"><p class="bc-post-quote__text">%s</p></div>',
				esc_attr( $bg_css ),
				$quote_text( (string) $activity->content )
			);
		}

		return $content;
	}

	/**
	 * Build the embedded-original payload shown inside a reshare. Returns an
	 * "unavailable" marker if the original has been deleted.
	 *
	 * @return array<string,mixed>
	 */
	private function build_shared_payload( int $parent_id ): array {
		$original = $this->repository->get_activity( $parent_id );
		if ( $original && ! bndc_user_can_view_activity( $original ) ) {
			return [ 'available' => false, 'id' => $parent_id ];
		}

		if ( ! $original ) {
			return [ 'available' => false, 'id' => $parent_id ];
		}

		$user   = get_userdata( (int) $original->user_id );
		$bg_key = bndc_get_activity_meta( (int) $original->id, 'bndc_post_bg' );

		$payload = [
			'available'       => true,
			'id'              => (int) $original->id,
			'user_id'         => (int) $original->user_id,
			'author_name'     => $user ? $user->display_name : '',
			'author_username' => $user ? $user->user_login : '',
			'author_avatar'   => get_avatar_url( (int) $original->user_id, [ 'size' => 40 ] ),
			'type'            => $original->type,
			'content'         => $this->rendered_content( $original, $bg_key ),
			'created_at'      => $original->created_at,
			'url'             => $user ? bndc_member_url( $user->user_login ) : '',
		];

		// Apply the same filter chain as format_activity() so that stream
		// activities (group_join, group_create, friendship …) have their
		// ::bcimg:: marker stripped from content and get is_stream/stream_card.
		$payload = (array) apply_filters( 'bndc_activity_formatted', $payload, $original );

		// Keep only the fields the embed needs — prevents leaking reaction counts
		// or other viewer-specific data from the full activity payload.
		return array_intersect_key( $payload, array_flip( [
			'available', 'id', 'user_id', 'author_name', 'author_username',
			'author_avatar', 'type', 'content', 'created_at', 'url',
			'is_stream', 'stream_card', 'stream_image',
		] ) );
	}

	/**
	 * @return array<string, array<string, mixed>>
	 */
	private function get_feed_args(): array {
		return [
			'per_page' => [ 'default' => 20, 'sanitize_callback' => 'absint' ],
			'cursor'   => [ 'default' => 0,  'sanitize_callback' => 'absint' ],
			'user_id'  => [ 'default' => 0,  'sanitize_callback' => 'absint' ],
			'group_id' => [ 'default' => 0,  'sanitize_callback' => 'absint' ],
			'type'     => [ 'default' => '',  'sanitize_callback' => 'sanitize_key' ],
			'hashtag'  => [ 'default' => '',  'sanitize_callback' => static fn( $v ) => sanitize_title( (string) $v ) ],
		];
	}

	// -------------------------------------------------------------------------
	// AJAX (non-REST legacy fallbacks)
	// -------------------------------------------------------------------------

	public function ajax_create_post(): void {
		check_ajax_referer( 'bndc_feed_nonce', 'nonce' );
		wp_send_json_success( [ 'message' => __( 'Use REST API for post creation.', 'bandhan-community' ) ] );
	}

	public function ajax_delete_post(): void {
		check_ajax_referer( 'bndc_feed_nonce', 'nonce' );
		wp_send_json_success();
	}

	public function ajax_react(): void {
		check_ajax_referer( 'bndc_feed_nonce', 'nonce' );
		wp_send_json_success();
	}

	// -------------------------------------------------------------------------
	// Comment REST handlers
	// -------------------------------------------------------------------------

	public function rest_get_comments( \WP_REST_Request $request ): \WP_REST_Response|\WP_Error {
		$activity_id = (int) $request->get_param( 'id' );
		$activity    = $this->repository->get_activity( $activity_id );

		if ( ! $activity ) {
			return new \WP_Error( 'bndc_not_found', __( 'Activity not found.', 'bandhan-community' ), [ 'status' => 404 ] );
		}

		// Comments inherit the post's audience. Checking only that the post
		// exists would hand back the whole discussion under a private post —
		// the replies are often more revealing than the post itself.
		if ( ! bndc_user_can_view_activity( $activity ) ) {
			return bndc_forbidden_error();
		}

		$comments = $this->repository->get_comments( $activity_id );
		return rest_ensure_response( [
			'success' => true,
			'data'    => array_map( [ $this, 'format_comment' ], $comments ),
		] );
	}

	public function rest_create_comment( \WP_REST_Request $request ): \WP_REST_Response|\WP_Error {
		$activity_id = (int) $request->get_param( 'id' );
		$user_id     = get_current_user_id();
		$data        = $request->get_json_params();

		// Anti-flood: 30 comments / 5 minutes (tunable via bndc_rate_limit_config).
		$limited = bndc_rate_limit( 'comment_create', 30, 5 * MINUTE_IN_SECONDS );
		if ( is_wp_error( $limited ) ) {
			return $limited;
		}

		$content = sanitize_textarea_field( trim( $data['content'] ?? '' ) );

		// A comment may contain only media (no text) — same has_media
		// contract as post creation; the media itself is uploaded and linked
		// to this comment in a follow-up request to the /media endpoint.
		$has_media = ! empty( $data['has_media'] );

		if ( empty( $content ) && ! $has_media ) {
			return new \WP_Error( 'bndc_invalid', __( 'Comment cannot be empty.', 'bandhan-community' ), [ 'status' => 400 ] );
		}

		if ( mb_strlen( $content ) > 2000 ) {
			return new \WP_Error( 'bndc_too_long', __( 'Comment is too long (max 2000 characters).', 'bandhan-community' ), [ 'status' => 400 ] );
		}

		$target_activity = $this->repository->get_activity( $activity_id );
		if ( ! $target_activity ) {
			return new \WP_Error( 'bndc_not_found', __( 'Activity not found.', 'bandhan-community' ), [ 'status' => 404 ] );
		}

		// Only members who may see a post may comment on it (private groups,
		// friends-only posts, blocked users).
		if ( ! bndc_user_can_view_activity( $target_activity, $user_id ) ) {
			return new \WP_Error( 'bndc_forbidden', __( 'You cannot comment on this post.', 'bandhan-community' ), [ 'status' => 403 ] );
		}

		$parent_id  = ! empty( $data['parent_id'] ) ? (int) $data['parent_id'] : null;
		if ( $parent_id ) {
			$parent_comment = $this->repository->get_comment( $parent_id );
			if ( ! $parent_comment || (int) $parent_comment->activity_id !== $activity_id ) {
				return new \WP_Error( 'bndc_invalid', __( 'Invalid reply target.', 'bandhan-community' ), [ 'status' => 400 ] );
			}
		}
		$comment_id = $this->repository->create_comment( $activity_id, $user_id, $content, $parent_id );

		if ( ! $comment_id ) {
			return new \WP_Error( 'bndc_failed', __( 'Failed to post comment.', 'bandhan-community' ), [ 'status' => 500 ] );
		}

		/**
		 * Fires after a comment is created.
		 *
		 * @since 1.0.0
		 * @param int $comment_id  New comment ID.
		 * @param int $activity_id Parent activity ID.
		 * @param int $user_id     Author user ID.
		 */
		do_action( 'bndc_comment_added', $comment_id, $activity_id, $user_id );

		$comment = $this->repository->get_comment( $comment_id );
		return rest_ensure_response( [
			'success' => true,
			'data'    => $this->format_comment( $comment ),
		] );
	}

	public function rest_delete_comment( \WP_REST_Request $request ): \WP_REST_Response|\WP_Error {
		$comment_id = (int) $request->get_param( 'id' );
		$user_id    = get_current_user_id();
		$comment    = $this->repository->get_comment( $comment_id );

		if ( ! $comment ) {
			return new \WP_Error( 'bndc_not_found', __( 'Comment not found.', 'bandhan-community' ), [ 'status' => 404 ] );
		}

		if ( (int) $comment->user_id !== $user_id && ! current_user_can( 'manage_options' ) ) {
			return new \WP_Error( 'bndc_forbidden', __( 'You cannot delete this comment.', 'bandhan-community' ), [ 'status' => 403 ] );
		}

		$this->repository->delete_comment( $comment_id );

		/**
		 * Fires after a comment is deleted (so listeners can clean up
		 * anything keyed to the comment id, e.g. attached media).
		 *
		 * @since 1.13.0
		 * @param int $comment_id  Deleted comment ID.
		 * @param int $activity_id Parent activity ID.
		 */
		do_action( 'bndc_comment_deleted', $comment_id, (int) $comment->activity_id );

		return rest_ensure_response( [ 'success' => true ] );
	}

	private function format_comment( object $comment ): array {
		$user    = get_userdata( (int) $comment->user_id );
		$payload = [
			'id'              => (int) $comment->id,
			'activity_id'     => (int) $comment->activity_id,
			'user_id'         => (int) $comment->user_id,
			'parent_id'       => $comment->parent_id ? (int) $comment->parent_id : null,
			'depth'           => (int) $comment->depth,
			'author_name'     => $user ? $user->display_name : __( 'Unknown', 'bandhan-community' ),
			'author_username' => $user ? $user->user_login : '',
			'author_avatar'   => get_avatar_url( (int) $comment->user_id, [ 'size' => 32 ] ),
			'content'         => $comment->content,
			// Pre-escaped HTML rendering of the comment. Filters below may add
			// safe markup (e.g. Pro Tags linkifies @mentions); templates render
			// this with x-html, so it MUST stay escaped/safe HTML only.
			'content_html'    => esc_html( (string) $comment->content ),
			'created_at'      => $comment->created_at,
		];

		/**
		 * Filter the formatted comment payload.
		 *
		 * The Pro TagsModule hooks here to linkify @mentions in content_html.
		 *
		 * @since 1.12.0
		 * @param array  $payload Formatted comment payload.
		 * @param object $comment Raw comment row.
		 */
		return (array) apply_filters( 'bndc_comment_formatted', $payload, $comment );
	}

	public function ajax_add_comment(): void {
		check_ajax_referer( 'bndc_feed_nonce', 'nonce' );
		wp_send_json_success();
	}

	public function ajax_delete_comment(): void {
		check_ajax_referer( 'bndc_feed_nonce', 'nonce' );
		wp_send_json_success();
	}

	public function ajax_not_logged_in(): void {
		wp_send_json_error( [ 'message' => __( 'You must be logged in.', 'bandhan-community' ) ], 401 );
	}

	// -------------------------------------------------------------------------
	// Shortcode
	// -------------------------------------------------------------------------

	public function render_feed_shortcode( array $atts ): string {
		if ( ! is_user_logged_in() ) {
			return sprintf(
				'<p class="bc-login-prompt">%s <a href="%s">%s</a></p>',
				esc_html__( 'Please', 'bandhan-community' ),
				esc_url( wp_login_url( get_permalink() ) ),
				esc_html__( 'log in to view the community feed.', 'bandhan-community' )
			);
		}

		ob_start();
		bndc_get_template( 'feed/feed.php', [ 'atts' => $atts ] );
		return (string) ob_get_clean();
	}
}
