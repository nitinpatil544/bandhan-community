<?php
/**
 * Notifications Module — bell notifications, email delivery, and read state.
 *
 * @package BandhanCommunity\Modules\Notifications
 */
declare( strict_types=1 );
namespace BandhanCommunity\Modules\Notifications;

defined( 'ABSPATH' ) || exit;
use BandhanCommunity\Core\Loader;
use BandhanCommunity\Core\Module;
use BandhanCommunity\Core\Plugin;

class NotificationsModule implements Module {

	private NotificationRepository $repository;
	private NotificationSender     $sender;

	public function __construct( private readonly Plugin $plugin ) {
		$this->repository = new NotificationRepository();
		$this->sender     = new NotificationSender();
	}

	public function get_id(): string { return 'notifications'; }

	public function register( Loader $loader ): void {
		// Listen to events from other modules and create notifications.
		$loader->add_action( 'bndc_after_activity_posted',   $this, 'on_post_created',      10, 2 );
		$loader->add_action( 'bndc_activity_liked',          $this, 'on_activity_liked',     10, 3 );
		$loader->add_action( 'bndc_comment_added',           $this, 'on_comment_added',      10, 3 );
		$loader->add_action( 'bndc_activity_reshared',       $this, 'on_activity_reshared',  10, 3 );
		$loader->add_action( 'bndc_friend_request_sent',     $this, 'on_friend_request',     10, 2 );
		$loader->add_action( 'bndc_friend_request_accepted', $this, 'on_friend_accepted',    10, 2 );
		// Following someone produced no notification at all: FollowModule fired
		// bndc_user_followed but nothing listened, so gaining a follower was
		// silent everywhere — bell, email and now pop-ups.
		$loader->add_action( 'bndc_user_followed',           $this, 'on_user_followed',      10, 2 );
		$loader->add_action( 'bndc_member_joined_group',     $this, 'on_group_join',         10, 3 );
		$loader->add_action( 'bndc_message_sent',            $this, 'on_message_sent',       10, 3 );

		// Moderation events: notify affected members.
		$loader->add_action( 'bndc_group_deleted',           $this, 'on_group_deleted',      10, 1 );
		$loader->add_action( 'bndc_activity_deleted',        $this, 'on_post_deleted',       10, 2 );
		$loader->add_action( 'bndc_member_removed_from_group', $this, 'on_member_removed',    10, 3 );

		// Digest email via cron.
		$loader->add_action( 'bndc_send_notification_digest', $this, 'send_daily_digests' );

		add_shortcode( 'bndc_notifications',     [ $this, 'render_shortcode' ] );
		add_shortcode( 'bndc_notification_bell', [ $this, 'render_bell_shortcode' ] );
	}

	public function register_rest_routes(): void {
		register_rest_route( BNDC_REST_NS, '/notifications', [
			[ 'methods' => \WP_REST_Server::READABLE, 'callback' => [ $this, 'rest_list' ], 'permission_callback' => [ $this, 'rest_require_login' ], 'args' => [ 'per_page' => [ 'default' => 20, 'sanitize_callback' => 'absint' ], 'cursor' => [ 'default' => 0, 'sanitize_callback' => 'absint' ], 'unread_only' => [ 'default' => false, 'sanitize_callback' => 'rest_sanitize_boolean' ], 'category' => [ 'default' => 'all', 'sanitize_callback' => 'sanitize_key' ], 'search' => [ 'default' => '', 'sanitize_callback' => 'sanitize_text_field' ] ] ],
		] );
		register_rest_route( BNDC_REST_NS, '/notifications/filter-counts', [
			[ 'methods' => \WP_REST_Server::READABLE, 'callback' => [ $this, 'rest_filter_counts' ], 'permission_callback' => [ $this, 'rest_require_login' ] ],
		] );
		register_rest_route( BNDC_REST_NS, '/notifications/(?P<id>\d+)/read', [
			[ 'methods' => \WP_REST_Server::EDITABLE, 'callback' => [ $this, 'rest_mark_read' ], 'permission_callback' => [ $this, 'rest_require_login' ] ],
		] );
		register_rest_route( BNDC_REST_NS, '/notifications/read-all', [
			[ 'methods' => \WP_REST_Server::EDITABLE, 'callback' => [ $this, 'rest_mark_all_read' ], 'permission_callback' => [ $this, 'rest_require_login' ] ],
		] );
		register_rest_route( BNDC_REST_NS, '/notifications/unread-count', [
			[ 'methods' => \WP_REST_Server::READABLE, 'callback' => [ $this, 'rest_unread_count' ], 'permission_callback' => [ $this, 'rest_require_login' ] ],
		] );
		// Deliberately the cheapest endpoint in the plugin: one user meta read,
		// no table access. The bell polls this frequently and only calls
		// unread-count when the number has moved.
		register_rest_route( BNDC_REST_NS, '/notifications/version', [
			[ 'methods' => \WP_REST_Server::READABLE, 'callback' => [ $this, 'rest_version' ], 'permission_callback' => [ $this, 'rest_require_login' ] ],
		] );
		register_rest_route( BNDC_REST_NS, '/notifications/bulk', [
			[ 'methods' => \WP_REST_Server::CREATABLE, 'callback' => [ $this, 'rest_bulk' ], 'permission_callback' => [ $this, 'rest_require_login' ] ],
		] );
	}

	/**
	 * Bulk action on the current user's notifications: mark read or delete.
	 */
	public function rest_bulk( \WP_REST_Request $request ): \WP_REST_Response|\WP_Error {
		$user_id = get_current_user_id();
		$action  = sanitize_key( (string) $request->get_param( 'action' ) );
		$ids     = array_slice( array_values( array_filter( array_map( 'absint', (array) $request->get_param( 'ids' ) ) ) ), 0, 100 );

		if ( empty( $ids ) ) {
			return new \WP_Error( 'bndc_invalid', __( 'No notifications selected.', 'bandhan-community' ), [ 'status' => 400 ] );
		}

		if ( 'delete' === $action ) {
			$affected = $this->repository->delete_for_user( $ids, $user_id );
		} elseif ( 'read' === $action ) {
			$affected = $this->repository->mark_read_for_user( $ids, $user_id );
		} else {
			return new \WP_Error( 'bndc_invalid', __( 'Invalid bulk action.', 'bandhan-community' ), [ 'status' => 400 ] );
		}

		/**
		 * Fires after a bulk notification action.
		 *
		 * @since 1.1.0
		 * @param string $action   'read' or 'delete'.
		 * @param int[]  $ids      Affected notification IDs.
		 * @param int    $user_id  Owner user ID.
		 */
		do_action( 'bndc_notifications_bulk', $action, $ids, $user_id );

		return rest_ensure_response( [ 'success' => true, 'data' => [ 'affected' => $affected ] ] );
	}

	// -------------------------------------------------------------------------
	// REST handlers
	// -------------------------------------------------------------------------

	/**
	 * Map a UI filter "category" to the notification types it covers.
	 * Single source of truth shared by rest_list() and rest_filter_counts().
	 * 'all' and 'unread' return no types (they filter on read-state, not type).
	 *
	 * @return array<string,string[]>
	 */
	/**
	 * Static so the map has one definition that helpers and templates can read
	 * without constructing the module (its constructor needs the Plugin).
	 */
	public static function filter_category_types(): array {
		/**
		 * Filter the notification filter-category → types map so other modules
		 * (e.g. Pro events) can register their own notification types under a tab.
		 *
		 * @since 1.1.0
		 * @param array<string,string[]> $map Category slug => list of notification types.
		 */
		return (array) apply_filters( 'bndc_notification_filter_categories', [
			'comments'  => [ 'comment_added', 'forum_reply' ],
			'reactions' => [ 'activity_liked', 'activity_reshared' ],
			'social'    => [ 'friend_request', 'friend_accepted', 'new_follower', 'profile_view', 'group_new_member', 'group_invite', 'group_deleted', 'group_removed' ],
			'events'    => [ 'event_created', 'event_rsvp', 'event_cancelled', 'event_reminder' ],
			'messages'  => [ 'new_message' ],
			// These types were created by modules but belonged to no category,
			// so they could never be filtered on the notifications page and
			// could never be configured for pop-ups. Grouping them here fixes
			// both at once, because every consumer reads this one map.
			'moderation' => [ 'post_removed', 'admin_broadcast' ],
			'membership' => [ 'membership_plan' ],
			'workspaces' => [ 'workspace_invited', 'workspace_role_changed', 'workspace_task_assigned', 'workspace_task_due', 'workspace_lock_taken' ],
		] );
	}

	public function rest_list( \WP_REST_Request $request ): \WP_REST_Response {
		$user_id     = get_current_user_id();
		$per_page    = max( 1, min( 50, (int) $request->get_param( 'per_page' ) ) );
		$cursor      = (int) $request->get_param( 'cursor' );
		$unread_only = (bool) $request->get_param( 'unread_only' );
		$category    = (string) $request->get_param( 'category' );
		$search      = (string) $request->get_param( 'search' );

		// 'unread' is a read-state filter; everything else may be a type category.
		if ( 'unread' === $category ) {
			$unread_only = true;
		}
		$types = self::filter_category_types()[ $category ] ?? [];

		$result = $this->repository->get_notifications( $user_id, $per_page, $cursor, $unread_only, $types, $search );

		return rest_ensure_response( [
			'success' => true,
			'data'    => array_map( [ $this, 'format_notification' ], $result['items'] ),
			'meta'    => [ 'next_cursor' => $result['next_cursor'] ],
		] );
	}

	/**
	 * Per-tab counts for the notifications filter bar: total ("all"), unread,
	 * and one total per category. Categories with no matching types return 0.
	 */
	public function rest_filter_counts( \WP_REST_Request $request ): \WP_REST_Response {
		$user_id  = get_current_user_id();
		$by_type  = $this->repository->get_counts_by_type( $user_id );

		$counts = [
			'all'    => array_sum( $by_type ),
			'unread' => $this->repository->get_unread_count( $user_id ),
		];

		foreach ( self::filter_category_types() as $category => $types ) {
			$counts[ $category ] = 0;
			foreach ( $types as $type ) {
				$counts[ $category ] += $by_type[ $type ] ?? 0;
			}
		}

		return rest_ensure_response( [ 'success' => true, 'data' => $counts ] );
	}

	public function rest_mark_read( \WP_REST_Request $request ): \WP_REST_Response|\WP_Error {
		$id      = (int) $request->get_param( 'id' );
		$user_id = get_current_user_id();

		$notification = $this->repository->get_notification( $id );
		if ( ! $notification || (int) $notification->user_id !== $user_id ) {
			return new \WP_Error( 'bndc_not_found', __( 'Notification not found.', 'bandhan-community' ), [ 'status' => 404 ] );
		}

		$this->repository->mark_read( $id );

		/** @since 1.0.0 */
		do_action( 'bndc_notification_read', $id, $user_id );

		return rest_ensure_response( [ 'success' => true ] );
	}

	public function rest_mark_all_read( \WP_REST_Request $request ): \WP_REST_Response {
		$user_id = get_current_user_id();
		$this->repository->mark_all_read( $user_id );

		/** @since 1.0.0 */
		do_action( 'bndc_all_notifications_read', $user_id );

		return rest_ensure_response( [ 'success' => true ] );
	}

	public function rest_unread_count( \WP_REST_Request $request ): \WP_REST_Response {
		return rest_ensure_response( [ 'success' => true, 'data' => [ 'count' => $this->repository->get_unread_count( get_current_user_id() ) ] ] );
	}

	/**
	 * The caller's notification version — a number that changes whenever their
	 * notifications do. Says nothing about what changed, only that something
	 * did, which is all the client needs to decide whether to fetch properly.
	 *
	 * Marked no-store because a cached response here would freeze the bell for
	 * the length of the cache.
	 */
	public function rest_version( \WP_REST_Request $request ): \WP_REST_Response {
		$response = rest_ensure_response( [
			'success' => true,
			'data'    => [ 'version' => $this->repository->get_version( get_current_user_id() ) ],
		] );

		$response->header( 'Cache-Control', 'no-store, max-age=0' );

		return $response;
	}

	// -------------------------------------------------------------------------
	// Event listeners — create notifications from other module actions
	// -------------------------------------------------------------------------

	public function on_post_created( int $activity_id, array $data ): void {
		// Notify followers of the poster — placeholder for follower logic.
		// In Phase 2 free tier we skip follower feed, but hook is wired.
	}

	public function on_activity_liked( int $activity_id, int $liker_id, string $reaction_type ): void {
		global $wpdb;
		$table = $wpdb->prefix . 'bndc_activities';
		$post  = $wpdb->get_row( $wpdb->prepare( "SELECT user_id FROM {$table} WHERE id = %d LIMIT 1", $activity_id ) );
		if ( ! $post || (int) $post->user_id === $liker_id ) return;

		$notif_id = $this->repository->create( [
			'user_id'     => (int) $post->user_id,
			'type'        => 'activity_liked',
			'actor_id'    => $liker_id,
			'object_type' => 'activity',
			'object_id'   => $activity_id,
			'data'        => [ 'reaction' => $reaction_type ],
		] );

		if ( $notif_id ) {
			$this->sender->maybe_send_email( $notif_id );
			do_action( 'bndc_notification_sent', $notif_id, (int) $post->user_id, 'activity_liked' );
		}
	}

	/**
	 * Someone followed a member.
	 *
	 * Follow is one-way and needs no approval, so this is purely informational
	 * — unlike a friend request, there is nothing to accept.
	 */
	public function on_user_followed( int $follower_id, int $following_id ): void {
		if ( $follower_id === $following_id ) {
			return;
		}

		$notif_id = $this->repository->create( [
			'user_id'     => $following_id,
			'type'        => 'new_follower',
			'actor_id'    => $follower_id,
			'object_type' => 'user',
			'object_id'   => $follower_id,
		] );

		if ( $notif_id ) {
			$this->sender->maybe_send_email( $notif_id );
			do_action( 'bndc_notification_sent', $notif_id, $following_id, 'new_follower' );
		}
	}

	public function on_comment_added( int $comment_id, int $activity_id, int $commenter_id ): void {
		global $wpdb;
		$table = $wpdb->prefix . 'bndc_activities';
		$post  = $wpdb->get_row( $wpdb->prepare( "SELECT user_id FROM {$table} WHERE id = %d LIMIT 1", $activity_id ) );
		if ( ! $post || (int) $post->user_id === $commenter_id ) return;

		$notif_id = $this->repository->create( [
			'user_id'     => (int) $post->user_id,
			'type'        => 'comment_added',
			'actor_id'    => $commenter_id,
			'object_type' => 'activity',
			'object_id'   => $activity_id,
			'data'        => [ 'comment_id' => $comment_id ],
		] );

		if ( $notif_id ) {
			$this->sender->maybe_send_email( $notif_id );
			do_action( 'bndc_notification_sent', $notif_id, (int) $post->user_id, 'comment_added' );
		}
	}

	public function on_activity_reshared( int $share_id, int $original_id, int $sharer_id ): void {
		// Admin toggle — Settings → Modules → Reshare ⚙ → "Author notification".
		if ( ! (bool) get_option( 'bndc_reshare_notify_author', true ) ) {
			return;
		}

		global $wpdb;
		$table = $wpdb->prefix . 'bndc_activities';
		$post  = $wpdb->get_row( $wpdb->prepare( "SELECT user_id FROM {$table} WHERE id = %d LIMIT 1", $original_id ) );
		if ( ! $post || (int) $post->user_id === $sharer_id ) return;

		$notif_id = $this->repository->create( [
			'user_id'     => (int) $post->user_id,
			'type'        => 'activity_reshared',
			'actor_id'    => $sharer_id,
			'object_type' => 'activity',
			'object_id'   => $original_id,
			'data'        => [ 'share_id' => $share_id ],
		] );

		if ( $notif_id ) {
			$this->sender->maybe_send_email( $notif_id );
			do_action( 'bndc_notification_sent', $notif_id, (int) $post->user_id, 'activity_reshared' );
		}
	}

	public function on_friend_request( int $sender_id, int $receiver_id ): void {
		$notif_id = $this->repository->create( [
			'user_id'     => $receiver_id,
			'type'        => 'friend_request',
			'actor_id'    => $sender_id,
			'object_type' => 'user',
			'object_id'   => $sender_id,
		] );
		if ( $notif_id ) {
			$this->sender->maybe_send_email( $notif_id );
			do_action( 'bndc_notification_sent', $notif_id, $receiver_id, 'friend_request' );
		}
	}

	public function on_friend_accepted( int $user_id, int $friend_id ): void {
		$notif_id = $this->repository->create( [
			'user_id'     => $friend_id,
			'type'        => 'friend_accepted',
			'actor_id'    => $user_id,
			'object_type' => 'user',
			'object_id'   => $user_id,
		] );
		if ( $notif_id ) {
			$this->sender->maybe_send_email( $notif_id );
			do_action( 'bndc_notification_sent', $notif_id, $friend_id, 'friend_accepted' );
		}
	}

	public function on_group_join( int $user_id, int $group_id, string $role ): void {
		// Notify group admin when a new member joins.
		global $wpdb;
		$table  = $wpdb->prefix . 'bndc_group_members';
		$admin  = $wpdb->get_var( $wpdb->prepare(
			"SELECT user_id FROM {$table} WHERE group_id = %d AND role = 'admin' AND status = 'active' LIMIT 1",
			$group_id
		) );
		if ( ! $admin || (int) $admin === $user_id ) return;

		$notif_id = $this->repository->create( [
			'user_id'     => (int) $admin,
			'type'        => 'group_new_member',
			'actor_id'    => $user_id,
			'object_type' => 'group',
			'object_id'   => $group_id,
		] );
		if ( $notif_id ) do_action( 'bndc_notification_sent', $notif_id, (int) $admin, 'group_new_member' );
	}

	/**
	 * Notify all members when a group is deleted (except the person who deleted it).
	 */
	public function on_group_deleted( int $group_id ): void {
		global $wpdb;
		$deleter   = get_current_user_id();
		$groups_t  = $wpdb->prefix . 'bndc_groups';
		$members_t = $wpdb->prefix . 'bndc_group_members';

		$group_name = (string) $wpdb->get_var( $wpdb->prepare( "SELECT name FROM {$groups_t} WHERE id = %d", $group_id ) );
		$members    = $wpdb->get_col( $wpdb->prepare(
			"SELECT user_id FROM {$members_t} WHERE group_id = %d AND status = 'active'",
			$group_id
		) ) ?: [];

		foreach ( $members as $member_id ) {
			$member_id = (int) $member_id;
			if ( $member_id <= 0 || $member_id === $deleter ) {
				continue;
			}
			$notif_id = $this->repository->create( [
				'user_id'     => $member_id,
				'type'        => 'group_deleted',
				'actor_id'    => $deleter,
				'object_type' => 'group',
				'object_id'   => $group_id,
				'data'        => [ 'group_name' => $group_name ],
			] );
			if ( $notif_id ) {
				do_action( 'bndc_notification_sent', $notif_id, $member_id, 'group_deleted' );
			}
		}
	}

	/**
	 * Notify a member when an admin/moderator removes them from a group.
	 */
	public function on_member_removed( int $user_id, int $group_id, int $actor_id ): void {
		if ( $user_id <= 0 || $user_id === $actor_id ) {
			return;
		}
		$notif_id = $this->repository->create( [
			'user_id'     => $user_id,
			'type'        => 'group_removed',
			'actor_id'    => $actor_id,
			'object_type' => 'group',
			'object_id'   => $group_id,
		] );
		if ( $notif_id ) {
			do_action( 'bndc_notification_sent', $notif_id, $user_id, 'group_removed' );
		}
	}

	/**
	 * Notify a post's author when someone else (a moderator/admin) deletes it.
	 */
	public function on_post_deleted( int $activity_id, int $deleter_id ): void {
		global $wpdb;
		$table  = $wpdb->prefix . 'bndc_activities';
		$author = (int) $wpdb->get_var( $wpdb->prepare( "SELECT user_id FROM {$table} WHERE id = %d", $activity_id ) );

		// Only notify when removed by someone other than the author.
		if ( $author <= 0 || $author === $deleter_id ) {
			return;
		}

		$notif_id = $this->repository->create( [
			'user_id'     => $author,
			'type'        => 'post_removed',
			'actor_id'    => $deleter_id,
			'object_type' => 'activity',
			'object_id'   => $activity_id,
		] );
		if ( $notif_id ) {
			do_action( 'bndc_notification_sent', $notif_id, $author, 'post_removed' );
		}
	}

	public function on_message_sent( int $message_id, int $sender_id, int $conversation_id ): void {
		global $wpdb;
		$table     = $wpdb->prefix . 'bndc_conversation_participants';
		$recipients = $wpdb->get_col( $wpdb->prepare(
			"SELECT user_id FROM {$table} WHERE conversation_id = %d AND user_id != %d",
			$conversation_id,
			$sender_id
		) );

		foreach ( (array) $recipients as $recipient_id ) {
			$notif_id = $this->repository->create( [
				'user_id'     => (int) $recipient_id,
				'type'        => 'new_message',
				'actor_id'    => $sender_id,
				'object_type' => 'conversation',
				'object_id'   => $conversation_id,
			] );
			if ( $notif_id ) do_action( 'bndc_notification_sent', $notif_id, (int) $recipient_id, 'new_message' );
		}
	}

	// -------------------------------------------------------------------------
	// Daily digest (cron)
	// -------------------------------------------------------------------------

	public function send_daily_digests(): void {
		$this->sender->send_digests();
	}

	// -------------------------------------------------------------------------
	// Helpers
	// -------------------------------------------------------------------------

	private function format_notification( object $n ): array {
		$actor = bndc_get_user( (int) ( $n->actor_id ?? 0 ) );
		$data  = $n->data ? json_decode( $n->data, true ) : [];

		/** @since 1.0.0 */
		$message = (string) apply_filters(
			'bndc_notification_message',
			$this->build_message( $n->type, $actor, $data ),
			$n->type,
			$data
		);

		return [
			'id'          => (int) $n->id,
			'type'        => $n->type,
			'message'     => $message,
			'preview'     => NotificationFormatter::preview( $n->type, (int) ( $n->object_id ?? 0 ), $data ),
			'priority'    => NotificationFormatter::priority( $n->type ),
			'actor_id'    => $n->actor_id ? (int) $n->actor_id : null,
			'actor_name'  => $actor ? $actor->display_name : '',
			'actor_avatar'=> $n->actor_id ? get_avatar_url( (int) $n->actor_id, [ 'size' => 32 ] ) : '',
			'object_type' => $n->object_type,
			'object_id'   => $n->object_id ? (int) $n->object_id : null,
			'is_read'     => (bool) $n->is_read,
			'created_at'  => $n->created_at,
			'link'        => $this->build_link( $n ),
		];
	}

	// Priority tiers and preview snippets live in NotificationFormatter so the
	// REST API here and the transactional/digest emails in NotificationSender
	// stay in sync from one source of truth.

	private function build_message( string $type, ?\WP_User $actor, array $data ): string {
		$name = $actor ? esc_html( $actor->display_name ) : __( 'Someone', 'bandhan-community' );

		$messages = [
			'activity_liked'   => sprintf( /* translators: %s: name of the member who triggered the notification. */ __( '%s liked your post.', 'bandhan-community' ), $name ),
			'comment_added'    => sprintf( /* translators: %s: name of the member who triggered the notification. */ __( '%s commented on your post.', 'bandhan-community' ), $name ),
			'activity_reshared'=> sprintf( /* translators: %s: name of the member who triggered the notification. */ __( '%s reshared your post.', 'bandhan-community' ), $name ),
			'friend_request'   => sprintf( /* translators: %s: name of the member who triggered the notification. */ __( '%s sent you a friend request.', 'bandhan-community' ), $name ),
			'friend_accepted'  => sprintf( /* translators: %s: name of the member who triggered the notification. */ __( '%s accepted your friend request.', 'bandhan-community' ), $name ),
			'new_follower'     => sprintf( /* translators: %s: name of the member who triggered the notification. */ __( '%s started following you.', 'bandhan-community' ), $name ),
			'group_new_member' => sprintf( /* translators: %s: name of the member who triggered the notification. */ __( '%s joined your group.', 'bandhan-community' ), $name ),
			'group_invite'     => sprintf( /* translators: %s: name of the member who triggered the notification. */ __( '%s invited you to a group.', 'bandhan-community' ), $name ),
			'new_message'      => sprintf( /* translators: %s: name of the member who triggered the notification. */ __( '%s sent you a message.', 'bandhan-community' ), $name ),
			'group_deleted'    => sprintf(
				/* translators: %s = group name */
				__( 'The group “%s” was deleted.', 'bandhan-community' ),
				! empty( $data['group_name'] ) ? esc_html( $data['group_name'] ) : __( 'you were a member of', 'bandhan-community' )
			),
			'group_removed'    => sprintf( /* translators: %s: name of the member who triggered the notification. */ __( '%s removed you from a group.', 'bandhan-community' ), $name ),
			'post_removed'     => __( 'Your post was removed by a moderator.', 'bandhan-community' ),
		];

		return $messages[ $type ] ?? __( 'You have a new notification.', 'bandhan-community' );
	}

	private function build_link( object $n ): string {
		$type  = (string) $n->type;
		$oid   = (int) ( $n->object_id ?? 0 );
		$actor = bndc_get_user( (int) ( $n->actor_id ?? 0 ) );

		switch ( $type ) {
			case 'friend_request':
			case 'friend_accepted':
				if ( $actor ) {
					return bndc_member_url( $actor->user_login );
				}
				break;

			case 'group_invite':
			case 'group_new_member':
				if ( $oid ) {
					global $wpdb;
					$slug = $wpdb->get_var( $wpdb->prepare(
						"SELECT slug FROM {$wpdb->prefix}bndc_groups WHERE id = %d",
						$oid
					) );
					if ( $slug ) {
						return bndc_group_url( $slug );
					}
				}
				break;

			case 'new_message':
				return home_url( '/community/?section=messages' );

			case 'activity_liked':
			case 'comment_added':
				// The feed is a single view; deep-link to the post anchor.
				return home_url( '/community/?section=feed' ) . ( $oid ? '#bc-activity-' . $oid : '' );
		}

		/**
		 * Filter the destination URL for a notification when clicked.
		 *
		 * @since 1.7.0
		 * @param string $url  Default URL.
		 * @param object $n    The notification row.
		 */
		return (string) apply_filters( 'bndc_notification_link', home_url( '/community/' ), $n );
	}

	public function rest_require_login(): bool|\WP_Error {
		if ( ! is_user_logged_in() ) return new \WP_Error( 'bndc_not_logged_in', __( 'You must be logged in.', 'bandhan-community' ), [ 'status' => 401 ] );
		return true;
	}

	public function render_shortcode( array $atts ): string {
		ob_start();
		bndc_get_template( 'notifications/notifications.php', [ 'atts' => $atts ] );
		return (string) ob_get_clean();
	}

	public function render_bell_shortcode( array $atts ): string {
		if ( ! is_user_logged_in() ) return '';
		$nonce    = wp_create_nonce( 'wp_rest' );
		$rest_url = esc_url( rest_url( BNDC_REST_NS ) );
		ob_start();
		?>
		<div class="bc-notif-bell"
			x-data="bndcNotificationBell()"
			x-init="init()"
			data-rest-url="<?php echo esc_attr( $rest_url ); ?>"
			data-nonce="<?php echo esc_attr( $nonce ); ?>">

			<button class="bc-notif-bell__btn"
				x-on:click="toggle()"
				:aria-expanded="String(open)"
				aria-label="<?php esc_attr_e( 'Notifications', 'bandhan-community' ); ?>">
				<svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M18 8A6 6 0 0 0 6 8c0 7-3 9-3 9h18s-3-2-3-9"/><path d="M13.73 21a2 2 0 0 1-3.46 0"/></svg>
				<span class="bc-notif-bell__badge" x-show="count > 0" x-text="count > 99 ? '99+' : count" aria-hidden="true"></span>
			</button>

			<div class="bc-notif-bell__dropdown"
				x-show="open"
				x-on:click.outside="open = false"
				x-transition:enter="bc-anim-fade-in"
				role="dialog"
				aria-label="<?php esc_attr_e( 'Notifications panel', 'bandhan-community' ); ?>">

				<div class="bc-notif-bell__header">
					<span><?php esc_html_e( 'Notifications', 'bandhan-community' ); ?></span>
					<button x-show="count > 0"
						x-on:click="markAllRead()"
						style="background:none;border:none;color:var(--bc-primary);font-size:var(--bc-text-xs);cursor:pointer;font-weight:500;padding:0">
						<?php esc_html_e( 'Mark all read', 'bandhan-community' ); ?>
					</button>
				</div>

				<div class="bc-notif-bell__list">
					<template x-if="loading">
						<div style="padding:var(--bc-space-4);text-align:center">
							<div class="bc-spinner bc-spinner--sm" role="status">
								<span class="bc-sr-only"><?php esc_html_e( 'Loading…', 'bandhan-community' ); ?></span>
							</div>
						</div>
					</template>

					<template x-for="notif in items" :key="notif.id">
						<div class="bc-notif-bell__item"
							:class="{ unread: ! notif.is_read }"
							x-on:click="markRead(notif)"
							tabindex="0"
							x-on:keydown.enter="markRead(notif)"
							:aria-label="notif.message">
							<div style="display:flex;align-items:center;gap:6px">
								<div class="bc-notif-bell__item-text" x-text="notif.message" style="flex:1"></div>
								<span class="bc-dot" x-show="notif.priority === 'high' && ! notif.is_read" aria-label="<?php esc_attr_e( 'Important', 'bandhan-community' ); ?>"></span>
							</div>
							<div class="bc-notif-bell__item-preview" x-show="notif.preview" x-text="notif.preview"></div>
							<div class="bc-notif-bell__item-time" x-text="timeAgo(notif.created_at)"></div>
						</div>
					</template>

					<template x-if="! loading && items.length === 0">
						<div style="padding:var(--bc-space-5);text-align:center;color:var(--bc-text-muted);font-size:var(--bc-text-sm)">
							<?php esc_html_e( 'No notifications yet.', 'bandhan-community' ); ?>
						</div>
					</template>
				</div>

				<div style="padding:var(--bc-space-2) var(--bc-space-4);border-top:1px solid var(--bc-border);text-align:center">
					<a href="<?php echo esc_url( get_option( 'bndc_page_notifications' ) ? get_permalink( (int) get_option( 'bndc_page_notifications' ) ) : home_url( '/notifications/' ) ); ?>"
						style="font-size:var(--bc-text-xs);color:var(--bc-primary)">
						<?php esc_html_e( 'View all notifications', 'bandhan-community' ); ?>
					</a>
				</div>
			</div>
		</div>
		<?php bndc_inline_start(); ?>
		// bndcNotificationBell is registered by the main bundle.
		// Extend timeAgo here as a local fallback if bundle hasn't loaded.
		if (typeof window.bndcNotificationBell === 'undefined') {
			window.bndcNotificationBell = function() {
				return {
					count: 0, open: false, items: [], loading: false,
					restUrl: '<?php echo esc_js( rest_url( BNDC_REST_NS ) ); ?>',
					nonce:   '<?php echo esc_js( $nonce ); ?>',
					// Live-update state. `live` mirrors the admin setting; with it
					// off everything below collapses to the original single
					// 60s interval, which is the documented escape hatch.
					live: <?php echo bndc_notif_live_enabled() ? 'true' : 'false'; ?>,
					fastMs: <?php echo (int) bndc_notif_live_interval() * 1000; ?>,
					slowMs: 60000,
					_timer: null,
					_inFlight: false,
					_debounce: null,
					_version: null,

					async init() {
						if (!window.bndcData?.isLoggedIn && !<?php echo is_user_logged_in() ? 'true' : 'false'; ?>) return;
						await this.fetchCount();

						if (!this.live) {
							// Original behaviour, unchanged.
							this._timer = setInterval(() => this.fetchCount(), this.slowMs);
							return;
						}

						this.schedule();

						// A backgrounded tab used to poll exactly as hard as a
						// focused one. Back off when hidden, and catch up at once
						// on return rather than waiting out the interval.
						document.addEventListener('visibilitychange', () => {
							this.schedule();
							if (!document.hidden) this.refresh();
						});

						// The Pro service worker already broadcasts this whenever a
						// push arrives; nothing listened for it until now. When it
						// fires we are exactly as current as the server, so the
						// poll is redundant work rather than the source of truth.
						document.addEventListener('bc:push-received', () => this.refresh());

						window.addEventListener('pagehide', () => {
							clearInterval(this._timer);
							clearTimeout(this._debounce);
							this._timer = null;
						}, { once: true });
					},

					// One interval, rescheduled rather than stacked — the guard
					// that a previous timer bug in this plugin was missing.
					schedule() {
						clearInterval(this._timer);
						const every = document.hidden ? this.slowMs : this.fastMs;
						this._timer = setInterval(() => this.check(), every);
					},

					// Cheap "did anything change?" probe. Only escalates to a real
					// fetch when the counter moved, so a quiet tab never re-renders.
					async check() {
						if (this._inFlight) return;
						try {
							const r = await fetch(this.restUrl + '/notifications/version', {headers:{'X-WP-Nonce':this.nonce}});
							const j = await r.json();
							if (!j.success) return;
							const v = j.data?.version ?? 0;
							if (this._version !== null && v === this._version) return;
							this._version = v;
							this.refresh();
						} catch(_) {}
					},

					// Every path funnels through here so push and polling can
					// never drift into different behaviour. Debounced so a burst
					// of ten events costs one request, not ten.
					refresh() {
						clearTimeout(this._debounce);
						this._debounce = setTimeout(() => this.fetchCount(), 500);
					},

					async fetchCount() {
						if (this._inFlight) return;
						this._inFlight = true;
						try {
							const r = await fetch(this.restUrl + '/notifications/unread-count', {headers:{'X-WP-Nonce':this.nonce}});
							const j = await r.json();
							if (j.success) this.count = j.data?.count ?? 0;
							// Refresh the open list too, but never while the member
							// is reading it — only top up the badge in that case.
							if (this.open && !this.loading) this.reloadItems();
						} catch(_) {} finally { this._inFlight = false; }
					},

					async reloadItems() {
						try {
							const r = await fetch(bndcRest(this.restUrl, '/notifications', 'per_page=10'), {headers:{'X-WP-Nonce':this.nonce}});
							const j = await r.json();
							if (j.success) this.items = j.data || [];
						} catch(_) {}
					},
					async toggle() {
						this.open = !this.open;
						if (this.open && this.items.length === 0) {
							this.loading = true;
							try {
								const r = await fetch(bndcRest(this.restUrl, '/notifications', 'per_page=10'), {headers:{'X-WP-Nonce':this.nonce}});
								const j = await r.json();
								if (j.success) this.items = j.data;
							} catch(_) {} finally { this.loading = false; }
						}
					},
					async markRead(n) {
						if (n.is_read) return;
						try {
							await fetch(this.restUrl + '/notifications/' + n.id + '/read', {method:'PUT',headers:{'X-WP-Nonce':this.nonce}});
							n.is_read = true;
							this.count = Math.max(0, this.count - 1);
						} catch(_) {}
					},
					async markAllRead() {
						try {
							await fetch(this.restUrl + '/notifications/read-all', {method:'PUT',headers:{'X-WP-Nonce':this.nonce}});
							this.items.forEach(n => { n.is_read = true; });
							this.count = 0;
						} catch(_) {}
					},
					timeAgo(d) {
						if (!d) return '';
						const s = Math.floor((Date.now() - new Date(d)) / 1000);
						if (s < 60) return '<?php esc_html_e( 'now', 'bandhan-community' ); ?>';
						if (s < 3600) return Math.floor(s/60) + '<?php esc_html_e( 'm', 'bandhan-community' ); ?>';
						if (s < 86400) return Math.floor(s/3600) + '<?php esc_html_e( 'h', 'bandhan-community' ); ?>';
						return Math.floor(s/86400) + '<?php esc_html_e( 'd', 'bandhan-community' ); ?>';
					},
				};
			};
		}
		<?php bndc_inline_end( 'script' ); ?>
		<?php
		return (string) ob_get_clean();
	}
}
