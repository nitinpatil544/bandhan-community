<?php
/**
 * Feed Module — activity feed, posts, reactions, and comments.
 *
 * @package BuddyCommunity\Modules\Feed
 */

declare( strict_types=1 );

namespace BuddyCommunity\Modules\Feed;

use BuddyCommunity\Core\Loader;
use BuddyCommunity\Core\Module;
use BuddyCommunity\Core\Plugin;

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
		add_shortcode( 'bc_feed', [ $this, 'render_feed_shortcode' ] );

		// AJAX handlers for logged-in and guest users.
		$loader->add_action( 'wp_ajax_bc_create_post',        $this, 'ajax_create_post' );
		$loader->add_action( 'wp_ajax_bc_delete_post',        $this, 'ajax_delete_post' );
		$loader->add_action( 'wp_ajax_bc_react_to_post',      $this, 'ajax_react' );
		$loader->add_action( 'wp_ajax_bc_add_comment',        $this, 'ajax_add_comment' );
		$loader->add_action( 'wp_ajax_bc_delete_comment',     $this, 'ajax_delete_comment' );
		$loader->add_action( 'wp_ajax_nopriv_bc_react_to_post', $this, 'ajax_not_logged_in' );

		/**
		 * Expose the full format_activity() pipeline to Pro modules via a filter.
		 *
		 * Usage (from any module, e.g. PinModule):
		 *   $formatted = (array) apply_filters( 'bc_format_single_activity', $raw_row );
		 *
		 * The filter passes the raw activity DB row as both the filterable value
		 * and the first argument, so external callers never need a FeedModule ref.
		 * Returns the full array produced by format_activity() — identical to what
		 * every post in the regular feed receives.
		 */
		add_filter( 'bc_format_single_activity', [ $this, 'format_activity_public' ] );

		// Rich-text markers → HTML at render time. Priority 6: after the
		// profanity filter (5), before hashtag anchors are inserted (7).
		// Gated at runtime by the Settings → Feed "Text formatting" toggle.
		$loader->add_filter( 'bc_activity_content', $this, 'render_rich_text', 6, 1 );
	}

	/**
	 * bc_activity_content callback: convert formatting markers to HTML.
	 */
	public function render_rich_text( string $content ): string {
		return bc_rich_text_enabled() ? bc_render_rich_text( $content ) : $content;
	}

	/**
	 * Public wrapper so external code (Pro modules) can invoke the full
	 * format_activity() pipeline without holding a FeedModule reference.
	 *
	 * Called exclusively via the `bc_format_single_activity` filter.
	 *
	 * @param object $activity Raw activity DB row.
	 * @return array<string,mixed> Fully formatted activity array.
	 */
	public function format_activity_public( object $activity ): array {
		return $this->format_activity( $activity );
	}

	public function register_rest_routes(): void {
		// Feed list.
		register_rest_route( BC_REST_NS, '/feed', [
			[
				'methods'             => \WP_REST_Server::READABLE,
				'callback'            => [ $this, 'rest_get_feed' ],
				'permission_callback' => '__return_true',
				'args'                => $this->get_feed_args(),
			],
			[
				'methods'             => \WP_REST_Server::CREATABLE,
				'callback'            => [ $this, 'rest_create_post' ],
				'permission_callback' => [ $this, 'rest_require_login' ],
			],
		] );

		// Single activity.
		register_rest_route( BC_REST_NS, '/feed/(?P<id>\d+)', [
			[
				'methods'             => \WP_REST_Server::READABLE,
				'callback'            => [ $this, 'rest_get_activity' ],
				'permission_callback' => '__return_true',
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

		// Reshare an activity.
		register_rest_route( BC_REST_NS, '/feed/(?P<id>\d+)/share', [
			[
				'methods'             => \WP_REST_Server::CREATABLE,
				'callback'            => [ $this, 'rest_create_share' ],
				'permission_callback' => [ $this, 'rest_require_login' ],
			],
		] );

		// Comments.
		register_rest_route( BC_REST_NS, '/feed/(?P<id>\d+)/comments', [
			[
				'methods'             => \WP_REST_Server::READABLE,
				'callback'            => [ $this, 'rest_get_comments' ],
				'permission_callback' => '__return_true',
			],
			[
				'methods'             => \WP_REST_Server::CREATABLE,
				'callback'            => [ $this, 'rest_create_comment' ],
				'permission_callback' => [ $this, 'rest_require_login' ],
			],
		] );

		register_rest_route( BC_REST_NS, '/comments/(?P<id>\d+)', [
			[
				'methods'             => \WP_REST_Server::DELETABLE,
				'callback'            => [ $this, 'rest_delete_comment' ],
				'permission_callback' => [ $this, 'rest_require_login' ],
			],
		] );

		// Reactions.
		register_rest_route( BC_REST_NS, '/reactions', [
			[
				'methods'             => \WP_REST_Server::CREATABLE,
				'callback'            => [ $this, 'rest_add_reaction' ],
				'permission_callback' => [ $this, 'rest_require_login' ],
			],
		] );

		register_rest_route( BC_REST_NS, '/reactions/(?P<id>\d+)', [
			[
				'methods'             => \WP_REST_Server::DELETABLE,
				'callback'            => [ $this, 'rest_remove_reaction' ],
				'permission_callback' => [ $this, 'rest_require_login' ],
			],
		] );

		// Who reacted to an object (for the "people who liked this" list).
		register_rest_route( BC_REST_NS, '/reactions/(?P<id>\d+)/users', [
			[
				'methods'             => \WP_REST_Server::READABLE,
				'callback'            => [ $this, 'rest_reaction_users' ],
				'permission_callback' => '__return_true',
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
		if ( 'activity' === $object_type ) {
			$activity = $this->repository->get_activity( $object_id );

			if ( ! $activity || ! bc_user_can_view_activity( $activity ) ) {
				return rest_ensure_response( [ 'success' => true, 'data' => [] ] );
			}
		}

		$rows = $this->repository->get_reactors( $object_id, $object_type, 100 );

		$data = array_map( static function ( object $row ): array {
			$user = get_userdata( (int) $row->user_id );
			return [
				'user_id'       => (int) $row->user_id,
				'name'          => $user ? $user->display_name : __( 'Unknown', 'buddycommunity' ),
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
			bc_log( 'feed read error: ' . $e->getMessage() . ' @ ' . $e->getFile() . ':' . $e->getLine() );
			return rest_ensure_response( [
				'success' => false,
				'data'    => [],
				'meta'    => [ 'next_cursor' => null ],
				'message' => current_user_can( 'manage_options' )
					? 'Feed error: ' . $e->getMessage() . ' @ ' . str_replace( BC_PLUGIN_DIR, '', $e->getFile() ) . ':' . $e->getLine()
					: __( 'Could not load the feed.', 'buddycommunity' ),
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
		$filtered = apply_filters( 'bc_feed_query_args', $args, get_current_user_id(), 'rest' );
		$args = is_array( $filtered ) ? $filtered : $args;

		$result = $this->repository->get_feed( $args );

		/**
		 * Filter the feed items before they are returned.
		 *
		 * @since 1.0.0
		 * @param object[] $items   Array of activity objects.
		 * @param int      $user_id Currently logged-in user ID.
		 */
		$result['items'] = apply_filters( 'bc_feed_items', $result['items'], get_current_user_id() );

		// Format each item defensively: a single post that errors while being
		// formatted (e.g. a misbehaving content filter) must never blank the
		// whole feed — skip it and log instead.
		$data = [];
		foreach ( $result['items'] as $item ) {
			try {
				$data[] = $this->format_activity( $item );
			} catch ( \Throwable $e ) {
				bc_log( 'feed item format error (id ' . ( $item->id ?? '?' ) . '): ' . $e->getMessage() );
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
		$response = (array) apply_filters( 'bc_feed_response', [
			'success' => true,
			'data'    => $data,
			'meta'    => [ 'next_cursor' => $result['next_cursor'] ],
		], $args );

		return rest_ensure_response( $response );
	}

	public function rest_create_post( \WP_REST_Request $request ): \WP_REST_Response|\WP_Error {
		$user_id = get_current_user_id();
		$data    = $request->get_json_params();

		// Anti-flood: 15 posts / 5 minutes (tunable via bc_rate_limit_config).
		$limited = bc_rate_limit( 'post_create', 15, 5 * MINUTE_IN_SECONDS );
		if ( is_wp_error( $limited ) ) {
			return $limited;
		}

		// Strips all tags except inside ``` code fences (displayed escaped).
		$content = bc_sanitize_post_content( (string) ( $data['content'] ?? '' ) );

		// A post may contain only media (no text). The client sets has_media when
		// files are attached; the media itself is uploaded and linked to this
		// activity in a follow-up request to the /media endpoint.
		$has_media = ! empty( $data['has_media'] );

		if ( '' === $content && ! $has_media ) {
			return new \WP_Error( 'bc_empty_post', __( 'Post content cannot be empty.', 'buddycommunity' ), [ 'status' => 400 ] );
		}

		$max_length = (int) get_option( 'bc_max_post_length', 5000 );
		if ( mb_strlen( $content ) > $max_length ) {
			return new \WP_Error( 'bc_post_too_long', __( 'Post content is too long.', 'buddycommunity' ), [ 'status' => 400 ] );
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
		$activity_data = apply_filters( 'bc_activity_create_data', $activity_data, $data, $user_id );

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
		do_action( 'bc_before_activity_posted', $activity_data, $user_id );

		$activity_id = $this->repository->create_activity( $activity_data );

		if ( ! $activity_id ) {
			global $wpdb;
			if ( $wpdb->last_error ) {
				bc_log( 'Post insert failed: ' . $wpdb->last_error );
			}
			return new \WP_Error( 'bc_post_failed', __( 'Failed to create post. Please try again.', 'buddycommunity' ), [ 'status' => 500 ] );
		}

		/**
		 * Fires after an activity post is created.
		 *
		 * @since 1.0.0
		 * @param int   $activity_id   The new activity ID.
		 * @param array $activity_data The data that was inserted.
		 */
		do_action( 'bc_after_activity_posted', $activity_id, $activity_data );

		// Background ("status card") — only for short, text-only posts. Store the
		// validated preset key; the CSS is resolved at render time.
		$bg_key = sanitize_key( (string) ( $data['background'] ?? '' ) );
		if (
			'' !== $bg_key
			&& ! $has_media
			&& '' !== $content
			&& mb_strlen( $content ) <= (int) apply_filters( 'bc_post_background_max_chars', 280 )
			&& '' !== bc_post_background_css( $bg_key )
		) {
			bc_set_activity_meta( $activity_id, 'bc_post_bg', $bg_key );
		}

		$activity = $this->repository->get_activity( $activity_id );

		$message = ( $activity && 'scheduled' === $activity->status )
			? __( 'Post scheduled!', 'buddycommunity' )
			: __( 'Post published!', 'buddycommunity' );

		return rest_ensure_response( [
			'success' => true,
			'data'    => $this->format_activity( $activity ),
			'message' => $message,
		] );
	}

	/**
	 * REST: reshare an existing activity.
	 *
	 * A reshare is a new activity (type=share) whose parent_id points at the
	 * original post. Nesting is collapsed — resharing a reshare references the
	 * underlying original — and only public posts may be reshared, so the
	 * embedded content can never leak a friends-only or private post.
	 */
	public function rest_create_share( \WP_REST_Request $request ): \WP_REST_Response|\WP_Error {
		// Reshare is a Pro feature. Enforce it authoritatively here (not only via
		// the bc_can_reshare filter, which a high-priority hook could override):
		// bc_reshare_active() reads the verified licence directly.
		if ( function_exists( 'bc_reshare_active' ) && ! bc_reshare_active() ) {
			return new \WP_Error( 'bc_pro_required', __( 'Resharing is a Pro feature.', 'buddycommunity' ), [ 'status' => 403 ] );
		}

		$user_id  = get_current_user_id();
		$original = $this->repository->get_activity( (int) $request->get_param( 'id' ) );

		if ( ! $original ) {
			return new \WP_Error( 'bc_not_found', __( 'That post is no longer available.', 'buddycommunity' ), [ 'status' => 404 ] );
		}

		// Collapse nested reshares: always point at the true original.
		if ( 'share' === $original->type && ! empty( $original->parent_id ) ) {
			$root = $this->repository->get_activity( (int) $original->parent_id );
			if ( $root ) {
				$original = $root;
			}
		}

		$data     = (array) $request->get_json_params();
		$group_id = isset( $data['group_id'] ) ? (int) $data['group_id'] : 0;

		if ( $group_id > 0 ) {
			// Group reshare: the reshare stays inside the group, so the audience
			// is unchanged. Require the original to belong to that group and the
			// resharer to be a member — no privacy downgrade is possible.
			if ( (int) ( $original->group_id ?? 0 ) !== $group_id ) {
				return new \WP_Error( 'bc_forbidden', __( 'You can only reshare a post within its own group.', 'buddycommunity' ), [ 'status' => 403 ] );
			}
			if ( ! ( new \BuddyCommunity\Modules\Groups\GroupRepository() )->is_member( $group_id, $user_id ) ) {
				return new \WP_Error( 'bc_forbidden', __( 'Only group members can reshare posts here.', 'buddycommunity' ), [ 'status' => 403 ] );
			}
		} else {
			// Timeline reshare: never pull a group-scoped post out to a public
			// timeline, and only public posts may be reshared.
			if ( ! empty( $original->group_id ) ) {
				return new \WP_Error( 'bc_forbidden', __( 'Group posts can only be reshared within their group.', 'buddycommunity' ), [ 'status' => 403 ] );
			}
			if ( 'public' !== $original->privacy ) {
				return new \WP_Error( 'bc_forbidden', __( 'Only public posts can be reshared.', 'buddycommunity' ), [ 'status' => 403 ] );
			}
		}

		/**
		 * Filter whether a user may reshare a given activity.
		 *
		 * @since 1.9.0
		 * @param bool   $can_share Whether resharing is allowed (default true).
		 * @param object $original  The original activity row.
		 * @param int    $user_id   The resharing user.
		 */
		if ( ! apply_filters( 'bc_can_reshare', true, $original, $user_id ) ) {
			return new \WP_Error( 'bc_forbidden', __( 'You cannot reshare this post.', 'buddycommunity' ), [ 'status' => 403 ] );
		}

		$content = trim( wp_strip_all_tags( (string) ( $data['content'] ?? '' ) ) );

		$max_length = (int) get_option( 'bc_max_post_length', 5000 );
		if ( mb_strlen( $content ) > $max_length ) {
			return new \WP_Error( 'bc_post_too_long', __( 'Your comment is too long.', 'buddycommunity' ), [ 'status' => 400 ] );
		}

		$share_data = [
			'user_id'   => $user_id,
			'type'      => 'share',
			'content'   => $content,
			'privacy'   => in_array( $data['privacy'] ?? 'public', [ 'public', 'friends', 'private' ], true )
				? $data['privacy']
				: 'public',
			'parent_id' => (int) $original->id,
		];
		// Keep group reshares inside the group feed.
		if ( $group_id > 0 ) {
			$share_data['group_id'] = $group_id;
		}

		$share_id = $this->repository->create_activity( $share_data );

		if ( ! $share_id ) {
			return new \WP_Error( 'bc_share_failed', __( 'Failed to reshare. Please try again.', 'buddycommunity' ), [ 'status' => 500 ] );
		}

		$this->repository->increment_share_count( (int) $original->id );

		/**
		 * Fires after an activity is reshared.
		 *
		 * @since 1.9.0
		 * @param int $share_id    The new reshare activity ID.
		 * @param int $original_id The reshared (original) activity ID.
		 * @param int $user_id     The resharing user.
		 */
		do_action( 'bc_activity_reshared', (int) $share_id, (int) $original->id, $user_id );

		$share = $this->repository->get_activity( $share_id );

		return rest_ensure_response( [
			'success' => true,
			'data'    => $this->format_activity( $share ),
			'message' => __( 'Post reshared!', 'buddycommunity' ),
		] );
	}

	public function rest_get_activity( \WP_REST_Request $request ): \WP_REST_Response|\WP_Error {
		$activity = $this->repository->get_activity( (int) $request->get_param( 'id' ) );

		if ( ! $activity ) {
			return new \WP_Error( 'bc_not_found', __( 'Activity not found.', 'buddycommunity' ), [ 'status' => 404 ] );
		}

		// The feed list has filtered by privacy since day one; this by-id path
		// never did, so a friends-only or private post was hidden from the feed
		// and then served in full to a guest who simply asked for its id.
		// Verified against a live site before and after this line.
		if ( ! bc_user_can_view_activity( $activity ) ) {
			return bc_forbidden_error();
		}

		return rest_ensure_response( [ 'success' => true, 'data' => $this->format_activity( $activity ) ] );
	}

	public function rest_update_activity( \WP_REST_Request $request ): \WP_REST_Response|\WP_Error {
		$activity_id = (int) $request->get_param( 'id' );
		$data        = $request->get_json_params();
		// Same sanitizer as post creation so ``` code fences (which may keep
		// HTML tags for display) survive an edit round-trip.
		$content     = bc_sanitize_post_content( (string) ( $data['content'] ?? '' ) );

		$activity = $this->repository->get_activity( $activity_id );
		if ( ! $activity ) {
			return new \WP_Error( 'bc_not_found', __( 'Post not found.', 'buddycommunity' ), [ 'status' => 404 ] );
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
		if ( ! apply_filters( 'bc_activity_editable', $editable, $activity ) ) {
			return new \WP_Error( 'bc_not_editable', __( 'This post can’t be edited.', 'buddycommunity' ), [ 'status' => 403 ] );
		}

		$this->repository->update_activity( $activity_id, [ 'content' => $content ] );

		// Mark the post as edited — but only when the text really changed
		// (saving without a change must not add the "Edited" label). The
		// updated_at column can't be used for this: it also moves on
		// reaction/comment count updates.
		if ( (string) $activity->content !== $content ) {
			bc_set_activity_meta( $activity_id, 'edited_at', gmdate( 'Y-m-d H:i:s' ) );
		}

		do_action( 'bc_activity_updated', $activity_id, get_current_user_id() );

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
		do_action( 'bc_activity_deleted', $activity_id, get_current_user_id() );

		return rest_ensure_response( [ 'success' => true ] );
	}

	public function rest_add_reaction( \WP_REST_Request $request ): \WP_REST_Response|\WP_Error {
		$data         = $request->get_json_params();
		$user_id      = get_current_user_id();
		$object_type  = sanitize_key( $data['object_type'] ?? 'activity' );
		$object_id    = (int) ( $data['object_id'] ?? 0 );
		$reaction     = sanitize_key( $data['reaction'] ?? 'like' );

		if ( ! $object_id ) {
			return new \WP_Error( 'bc_invalid', __( 'Invalid object.', 'buddycommunity' ), [ 'status' => 400 ] );
		}

		$this->repository->add_reaction( $user_id, $object_type, $object_id, $reaction );

		/**
		 * Fires when a user reacts to an activity.
		 *
		 * @since 1.0.0
		 * @param int    $object_id     The activity/comment ID.
		 * @param int    $user_id       The reacting user.
		 * @param string $reaction_type The reaction type (like, love, etc).
		 */
		do_action( 'bc_activity_liked', $object_id, $user_id, $reaction );

		return rest_ensure_response( [ 'success' => true ] );
	}

	public function rest_remove_reaction( \WP_REST_Request $request ): \WP_REST_Response {
		$reaction_id = (int) $request->get_param( 'id' );
		$user_id     = get_current_user_id();

		$this->repository->remove_reaction( $reaction_id, $user_id );

		do_action( 'bc_activity_unliked', $reaction_id, $user_id );

		return rest_ensure_response( [ 'success' => true ] );
	}

	// -------------------------------------------------------------------------
	// Permission callbacks
	// -------------------------------------------------------------------------

	public function rest_require_login(): bool|\WP_Error {
		if ( ! is_user_logged_in() ) {
			return new \WP_Error( 'bc_not_logged_in', __( 'You must be logged in.', 'buddycommunity' ), [ 'status' => 401 ] );
		}
		return true;
	}

	public function rest_can_edit_activity( \WP_REST_Request $request ): bool|\WP_Error {
		if ( ! is_user_logged_in() ) {
			return new \WP_Error( 'bc_not_logged_in', __( 'You must be logged in.', 'buddycommunity' ), [ 'status' => 401 ] );
		}

		$activity = $this->repository->get_activity( (int) $request->get_param( 'id' ) );

		if ( ! $activity ) {
			return new \WP_Error( 'bc_not_found', __( 'Activity not found.', 'buddycommunity' ), [ 'status' => 404 ] );
		}

		if ( (int) $activity->user_id !== get_current_user_id() && ! current_user_can( 'manage_options' ) ) {
			return new \WP_Error( 'bc_forbidden', __( 'You cannot edit this post.', 'buddycommunity' ), [ 'status' => 403 ] );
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

		$bg_key   = bc_get_activity_meta( (int) $activity->id, 'bc_post_bg' );
		$bg_image = bc_get_activity_meta( (int) $activity->id, 'bc_post_bg_image' );
		$content  = $this->rendered_content( $activity, $bg_key );

		$user_reacted = false;
		if ( $current_uid ) {
			$reactions_table = $wpdb->prefix . 'bc_reactions';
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
			'is_edited'       => '' !== bc_get_activity_meta( (int) $activity->id, 'edited_at' ),
			// Pin state — is_pinned comes from the DB column; can_pin is overridden
			// by the Pro PinModule via the bc_activity_formatted filter based on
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
				$group_repo          = new \BuddyCommunity\Modules\Groups\GroupRepository();
				$group_cache[ $gid ] = $group_repo->get_group( $gid );
			}

			$group = $group_cache[ $gid ];
			if ( $group ) {
				$formatted['group_id']   = $gid;
				$formatted['group_name'] = $group->name;
				$formatted['group_url']  = bc_group_url( $group->slug );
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
		return (array) apply_filters( 'bc_activity_formatted', $formatted, $activity );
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
		$content = apply_filters( 'bc_activity_content', (string) $activity->content, (int) $activity->id, (int) $activity->user_id );

		// Quote-card text: escaped first (XSS-safe), then formatting markers
		// converted, then newlines. Shared by both card branches below.
		$quote_text = static function ( string $raw ): string {
			$safe = esc_html( $raw );
			if ( bc_rich_text_enabled() ) {
				// escape_code=false: the whole string is already esc_html'd,
				// so fence contents must not be escaped a second time.
				$safe = bc_render_rich_text( $safe, false );
			}
			return nl2br( $safe );
		};

		// Image background card — takes priority over colour presets.
		$bg_image = bc_get_activity_meta( (int) $activity->id, 'bc_post_bg_image' );
		if ( '' !== $bg_image ) {
			$content = sprintf(
				'<div class="bc-post-quote bc-post-quote--image" style="background-image:url(%s)"><p class="bc-post-quote__text">%s</p></div>',
				esc_url( $bg_image ),
				$quote_text( (string) $activity->content )
			);
			return $content;
		}

		// Colour / gradient "status card" background.
		$bg_css = bc_post_background_css( $bg_key );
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

		if ( ! $original ) {
			return [ 'available' => false, 'id' => $parent_id ];
		}

		$user   = get_userdata( (int) $original->user_id );
		$bg_key = bc_get_activity_meta( (int) $original->id, 'bc_post_bg' );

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
			'url'             => $user ? bc_member_url( $user->user_login ) : '',
		];

		// Apply the same filter chain as format_activity() so that stream
		// activities (group_join, group_create, friendship …) have their
		// ::bcimg:: marker stripped from content and get is_stream/stream_card.
		$payload = (array) apply_filters( 'bc_activity_formatted', $payload, $original );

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
		check_ajax_referer( 'bc_feed_nonce', 'nonce' );
		wp_send_json_success( [ 'message' => __( 'Use REST API for post creation.', 'buddycommunity' ) ] );
	}

	public function ajax_delete_post(): void {
		check_ajax_referer( 'bc_feed_nonce', 'nonce' );
		wp_send_json_success();
	}

	public function ajax_react(): void {
		check_ajax_referer( 'bc_feed_nonce', 'nonce' );
		wp_send_json_success();
	}

	// -------------------------------------------------------------------------
	// Comment REST handlers
	// -------------------------------------------------------------------------

	public function rest_get_comments( \WP_REST_Request $request ): \WP_REST_Response|\WP_Error {
		$activity_id = (int) $request->get_param( 'id' );
		$activity    = $this->repository->get_activity( $activity_id );

		if ( ! $activity ) {
			return new \WP_Error( 'bc_not_found', __( 'Activity not found.', 'buddycommunity' ), [ 'status' => 404 ] );
		}

		// Comments inherit the post's audience. Checking only that the post
		// exists would hand back the whole discussion under a private post —
		// the replies are often more revealing than the post itself.
		if ( ! bc_user_can_view_activity( $activity ) ) {
			return bc_forbidden_error();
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

		// Anti-flood: 30 comments / 5 minutes (tunable via bc_rate_limit_config).
		$limited = bc_rate_limit( 'comment_create', 30, 5 * MINUTE_IN_SECONDS );
		if ( is_wp_error( $limited ) ) {
			return $limited;
		}

		$content = sanitize_textarea_field( trim( $data['content'] ?? '' ) );

		// A comment may contain only media (no text) — same has_media
		// contract as post creation; the media itself is uploaded and linked
		// to this comment in a follow-up request to the /media endpoint.
		$has_media = ! empty( $data['has_media'] );

		if ( empty( $content ) && ! $has_media ) {
			return new \WP_Error( 'bc_invalid', __( 'Comment cannot be empty.', 'buddycommunity' ), [ 'status' => 400 ] );
		}

		if ( mb_strlen( $content ) > 2000 ) {
			return new \WP_Error( 'bc_too_long', __( 'Comment is too long (max 2000 characters).', 'buddycommunity' ), [ 'status' => 400 ] );
		}

		if ( ! $this->repository->get_activity( $activity_id ) ) {
			return new \WP_Error( 'bc_not_found', __( 'Activity not found.', 'buddycommunity' ), [ 'status' => 404 ] );
		}

		$parent_id  = ! empty( $data['parent_id'] ) ? (int) $data['parent_id'] : null;
		$comment_id = $this->repository->create_comment( $activity_id, $user_id, $content, $parent_id );

		if ( ! $comment_id ) {
			return new \WP_Error( 'bc_failed', __( 'Failed to post comment.', 'buddycommunity' ), [ 'status' => 500 ] );
		}

		/**
		 * Fires after a comment is created.
		 *
		 * @since 1.0.0
		 * @param int $comment_id  New comment ID.
		 * @param int $activity_id Parent activity ID.
		 * @param int $user_id     Author user ID.
		 */
		do_action( 'bc_comment_added', $comment_id, $activity_id, $user_id );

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
			return new \WP_Error( 'bc_not_found', __( 'Comment not found.', 'buddycommunity' ), [ 'status' => 404 ] );
		}

		if ( (int) $comment->user_id !== $user_id && ! current_user_can( 'manage_options' ) ) {
			return new \WP_Error( 'bc_forbidden', __( 'You cannot delete this comment.', 'buddycommunity' ), [ 'status' => 403 ] );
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
		do_action( 'bc_comment_deleted', $comment_id, (int) $comment->activity_id );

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
			'author_name'     => $user ? $user->display_name : __( 'Unknown', 'buddycommunity' ),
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
		return (array) apply_filters( 'bc_comment_formatted', $payload, $comment );
	}

	public function ajax_add_comment(): void {
		check_ajax_referer( 'bc_feed_nonce', 'nonce' );
		wp_send_json_success();
	}

	public function ajax_delete_comment(): void {
		check_ajax_referer( 'bc_feed_nonce', 'nonce' );
		wp_send_json_success();
	}

	public function ajax_not_logged_in(): void {
		wp_send_json_error( [ 'message' => __( 'You must be logged in.', 'buddycommunity' ) ], 401 );
	}

	// -------------------------------------------------------------------------
	// Shortcode
	// -------------------------------------------------------------------------

	public function render_feed_shortcode( array $atts ): string {
		if ( ! is_user_logged_in() ) {
			return sprintf(
				'<p class="bc-login-prompt">%s <a href="%s">%s</a></p>',
				esc_html__( 'Please', 'buddycommunity' ),
				esc_url( wp_login_url( get_permalink() ) ),
				esc_html__( 'log in to view the community feed.', 'buddycommunity' )
			);
		}

		ob_start();
		bc_get_template( 'feed/feed.php', [ 'atts' => $atts ] );
		return (string) ob_get_clean();
	}
}
