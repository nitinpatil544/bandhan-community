<?php
/**
 * Messaging Module — 1:1 direct messages and conversation threads.
 *
 * @package BandhanCommunity\Modules\Messaging
 */
declare( strict_types=1 );
namespace BandhanCommunity\Modules\Messaging;

defined( 'ABSPATH' ) || exit;
use BandhanCommunity\Core\Loader;
use BandhanCommunity\Core\Module;
use BandhanCommunity\Core\Plugin;

class MessagingModule implements Module {

	private MessageRepository $repository;

	public function __construct( private readonly Plugin $plugin ) {
		$this->repository = new MessageRepository();
	}

	public function get_id(): string { return 'messaging'; }

	public function register( Loader $loader ): void {
		$loader->add_action( 'wp_ajax_bndc_send_message',      $this, 'ajax_send_message' );
		$loader->add_action( 'wp_ajax_bndc_mark_message_read', $this, 'ajax_mark_read' );
		$loader->add_action( 'wp_ajax_bndc_delete_message',    $this, 'ajax_delete_message' );

		// Update a media-only message's `type` once its first attachment lands
		// (see MediaModule::rest_upload()).
		$loader->add_action( 'bndc_media_attached_to_message', $this, 'on_media_attached', 10, 2 );

		add_shortcode( 'bndc_messages', [ $this, 'render_shortcode' ] );
	}

	public function register_rest_routes(): void {
		register_rest_route( BNDC_REST_NS, '/messages', [
			[ 'methods' => \WP_REST_Server::READABLE,  'callback' => [ $this, 'rest_list_conversations' ], 'permission_callback' => [ $this, 'rest_require_login' ], 'args' => [ 'per_page' => [ 'default' => 20, 'sanitize_callback' => 'absint' ], 'cursor' => [ 'default' => 0, 'sanitize_callback' => 'absint' ], 'status' => [ 'default' => 'inbox', 'sanitize_callback' => static fn( $v ) => in_array( (string) $v, [ 'inbox', 'archived' ], true ) ? (string) $v : 'inbox' ] ] ],
			[ 'methods' => \WP_REST_Server::CREATABLE,  'callback' => [ $this, 'rest_send_message' ],       'permission_callback' => [ $this, 'rest_require_login' ] ],
		] );
		register_rest_route( BNDC_REST_NS, '/messages/unread-count', [
			[ 'methods' => \WP_REST_Server::READABLE, 'callback' => [ $this, 'rest_unread_count' ], 'permission_callback' => [ $this, 'rest_require_login' ] ],
		] );
		register_rest_route( BNDC_REST_NS, '/messages/(?P<conversation_id>\d+)', [
			[ 'methods' => \WP_REST_Server::READABLE,  'callback' => [ $this, 'rest_get_conversation' ],    'permission_callback' => [ $this, 'rest_can_access_conversation' ], 'args' => [ 'per_page' => [ 'default' => 30, 'sanitize_callback' => 'absint' ], 'cursor' => [ 'default' => 0, 'sanitize_callback' => 'absint' ] ] ],
			[ 'methods' => \WP_REST_Server::DELETABLE, 'callback' => [ $this, 'rest_delete_conversation' ], 'permission_callback' => [ $this, 'rest_can_access_conversation' ] ],
		] );
		register_rest_route( BNDC_REST_NS, '/messages/(?P<conversation_id>\d+)/read', [
			[ 'methods' => \WP_REST_Server::EDITABLE, 'callback' => [ $this, 'rest_mark_read' ], 'permission_callback' => [ $this, 'rest_can_access_conversation' ] ],
		] );
		register_rest_route( BNDC_REST_NS, '/messages/(?P<conversation_id>\d+)/archive', [
			[ 'methods' => \WP_REST_Server::EDITABLE, 'callback' => [ $this, 'rest_archive_conversation' ], 'permission_callback' => [ $this, 'rest_can_access_conversation' ] ],
		] );
		register_rest_route( BNDC_REST_NS, '/messages/(?P<conversation_id>\d+)/unarchive', [
			[ 'methods' => \WP_REST_Server::EDITABLE, 'callback' => [ $this, 'rest_unarchive_conversation' ], 'permission_callback' => [ $this, 'rest_can_access_conversation' ] ],
		] );
	}

	public function rest_list_conversations( \WP_REST_Request $request ): \WP_REST_Response {
		$user_id         = get_current_user_id();
		$archive_enabled = $this->archive_enabled();

		// With archiving switched off (filter) or not yet migrated, the list is
		// exactly what it was before this feature: every conversation.
		$status = 'all';
		if ( $archive_enabled ) {
			$status = 'archived' === (string) $request->get_param( 'status' ) ? 'archived' : 'inbox';
		}

		$result = $this->repository->get_user_conversations( $user_id, max( 1, min( 50, (int) $request->get_param( 'per_page' ) ) ), (int) $request->get_param( 'cursor' ), $status );

		$meta = [ 'next_cursor' => $result['next_cursor'] ];
		if ( $archive_enabled ) {
			$meta['archive_enabled'] = true;
			$meta['archived_count']  = $this->repository->count_archived( $user_id );
		}

		return rest_ensure_response( [ 'success' => true, 'data' => array_map( fn( $c ) => $this->format_conversation( $c, $user_id ), $result['items'] ), 'meta' => $meta ] );
	}

	/**
	 * Whether the archive feature is active: the column exists (migration ran)
	 * and nobody has switched it off with the filter below. When false the
	 * messaging module behaves exactly as it did before archiving existed.
	 */
	private function archive_enabled(): bool {
		if ( ! $this->repository->supports_archive() ) {
			return false;
		}

		/**
		 * Filter whether members can archive conversations.
		 *
		 * @since 1.23.0
		 * @param bool $enabled Default true.
		 */
		return (bool) apply_filters( 'bndc_messages_archive_enabled', true );
	}

	public function rest_send_message( \WP_REST_Request $request ): \WP_REST_Response|\WP_Error {
		$sender_id    = get_current_user_id();
		$data         = $request->get_json_params();

		// Anti-flood: 60 messages / 5 minutes — generous for real chat, a wall
		// for spam loops (tunable via bndc_rate_limit_config).
		$limited = bndc_rate_limit( 'message_send', 60, 5 * MINUTE_IN_SECONDS );
		if ( is_wp_error( $limited ) ) {
			return $limited;
		}
		$recipient_id = (int) ( $data['recipient_id'] ?? 0 );
		$content      = sanitize_textarea_field( is_string( $data['content'] ?? '' ) ? ( $data['content'] ?? '' ) : '' );
		if ( function_exists( 'mb_substr' ) ) {
			$content = mb_substr( $content, 0, 5000 );
		}

		// A message may contain only media (no text) — same has_media contract
		// used by post/comment/topic creation; the media itself is uploaded
		// and linked to this message in a follow-up request to /media.
		$has_media = ! empty( $data['has_media'] );

		if ( ! $recipient_id || ( ! $content && ! $has_media ) )
			return new \WP_Error( 'bndc_invalid', __( 'Recipient and content are required.', 'bandhan-community' ), [ 'status' => 400 ] );
		if ( $recipient_id === $sender_id )
			return new \WP_Error( 'bndc_invalid', __( 'You cannot message yourself.', 'bandhan-community' ), [ 'status' => 400 ] );
		if ( ! get_userdata( $recipient_id ) )
			return new \WP_Error( 'bndc_not_found', __( 'Recipient not found.', 'bandhan-community' ), [ 'status' => 404 ] );

		// "Friends only" messaging (Settings → Modules → Messages ⚙). Replies in
		// an existing conversation are always allowed so admins tightening the
		// rule later never cut off in-flight conversations mid-thread.
		if ( 'friends' === (string) get_option( 'bndc_messages_who_can_message', 'everyone' )
			&& bndc_is_module_enabled( 'friends' )
			&& ! $this->repository->find_conversation( $sender_id, $recipient_id )
			&& ! ( new \BandhanCommunity\Modules\Friends\FriendRepository() )->are_friends( $sender_id, $recipient_id )
		) {
			return new \WP_Error( 'bndc_forbidden', __( 'You can only message members you are friends with.', 'bandhan-community' ), [ 'status' => 403 ] );
		}

		$can_message = (bool) apply_filters( 'bndc_user_can_message', true, $sender_id, $recipient_id );
		if ( ! $can_message )
			return new \WP_Error( 'bndc_forbidden', __( 'You cannot message this user.', 'bandhan-community' ), [ 'status' => 403 ] );

		$conversation_id = $this->repository->find_or_create_conversation( $sender_id, $recipient_id );
		if ( ! $conversation_id )
			return new \WP_Error( 'bndc_failed', __( 'Failed to create conversation.', 'bandhan-community' ), [ 'status' => 500 ] );

		$message_id = $this->repository->create_message( [ 'conversation_id' => $conversation_id, 'sender_id' => $sender_id, 'content' => $content, 'type' => 'text' ] );
		if ( ! $message_id )
			return new \WP_Error( 'bndc_failed', __( 'Failed to send message.', 'bandhan-community' ), [ 'status' => 500 ] );

		$this->repository->touch_conversation( $conversation_id, $message_id );

		// A new message brings an archived conversation back to the inbox of
		// every member who had archived it, so nobody misses a reply.
		$conversation_unarchived = false;
		if ( $this->archive_enabled() ) {
			/**
			 * Filter whether a new message moves an archived conversation back to the inbox.
			 *
			 * @since 1.23.0
			 * @param bool $restore         Default true.
			 * @param int  $conversation_id Conversation ID.
			 * @param int  $sender_id       Sender user ID.
			 */
			if ( (bool) apply_filters( 'bndc_messages_unarchive_on_new_message', true, $conversation_id, $sender_id ) ) {
				$restored = $this->repository->unarchive_all_participants( $conversation_id );
				foreach ( $restored as $restored_user_id ) {
					/** Fires after a conversation is moved back to a member's inbox. @since 1.23.0 @param int $conversation_id @param int $user_id */
					do_action( 'bndc_conversation_unarchived', $conversation_id, $restored_user_id );
				}
				$conversation_unarchived = in_array( $sender_id, $restored, true );
			}
		}

		/** Fires after a message is sent. @since 1.0.0 @param int $message_id @param int $sender_id @param int $conversation_id */
		do_action( 'bndc_message_sent', $message_id, $sender_id, $conversation_id );

		return rest_ensure_response( [ 'success' => true, 'data' => $this->format_message( $this->repository->get_message( $message_id ) ), 'conversation_id' => $conversation_id, 'conversation_unarchived' => $conversation_unarchived ] );
	}

	public function rest_get_conversation( \WP_REST_Request $request ): \WP_REST_Response {
		$result = $this->repository->get_conversation_messages( (int) $request->get_param( 'conversation_id' ), max( 1, min( 50, (int) $request->get_param( 'per_page' ) ) ), (int) $request->get_param( 'cursor' ) );
		return rest_ensure_response( [ 'success' => true, 'data' => array_map( [ $this, 'format_message' ], $result['items'] ), 'meta' => [ 'next_cursor' => $result['next_cursor'] ] ] );
	}

	public function rest_delete_conversation( \WP_REST_Request $request ): \WP_REST_Response|\WP_Error {
		$conversation_id = (int) $request->get_param( 'conversation_id' );
		$user_id         = get_current_user_id();

		if ( ! $this->repository->delete_conversation_for_user( $conversation_id, $user_id ) ) {
			return new \WP_Error( 'bndc_failed', __( 'Failed to delete conversation.', 'bandhan-community' ), [ 'status' => 500 ] );
		}

		/** Fires after a user deletes a conversation. @since 1.0.0 @param int $conversation_id @param int $user_id */
		do_action( 'bndc_conversation_deleted', $conversation_id, $user_id );

		return rest_ensure_response( [ 'success' => true ] );
	}

	public function rest_archive_conversation( \WP_REST_Request $request ): \WP_REST_Response|\WP_Error {
		return $this->set_archived( $request, true );
	}

	public function rest_unarchive_conversation( \WP_REST_Request $request ): \WP_REST_Response|\WP_Error {
		return $this->set_archived( $request, false );
	}

	/**
	 * Archive or unarchive a conversation for the CURRENT member only.
	 * Both directions are idempotent. The caller is already known to be a
	 * participant (rest_can_access_conversation).
	 */
	private function set_archived( \WP_REST_Request $request, bool $archive ): \WP_REST_Response|\WP_Error {
		if ( ! $this->archive_enabled() ) {
			return new \WP_Error( 'bndc_not_found', __( 'Archiving is not available.', 'bandhan-community' ), [ 'status' => 404 ] );
		}

		$conversation_id = (int) $request->get_param( 'conversation_id' );
		$user_id         = get_current_user_id();

		/**
		 * Filter whether a member may archive / unarchive a conversation.
		 *
		 * @since 1.23.0
		 * @param bool $allowed         Default true.
		 * @param int  $conversation_id Conversation ID.
		 * @param int  $user_id         Current user ID.
		 */
		if ( ! (bool) apply_filters( 'bndc_user_can_archive_conversation', true, $conversation_id, $user_id ) ) {
			return new \WP_Error( 'bndc_forbidden', __( 'You cannot archive this conversation.', 'bandhan-community' ), [ 'status' => 403 ] );
		}

		$changed = $archive
			? $this->repository->archive_conversation( $conversation_id, $user_id )
			: $this->repository->unarchive_conversation( $conversation_id, $user_id );

		if ( false === $changed ) {
			return new \WP_Error( 'bndc_failed', $archive
				? __( 'Failed to archive conversation.', 'bandhan-community' )
				: __( 'Failed to move conversation to inbox.', 'bandhan-community' ), [ 'status' => 500 ] );
		}

		// Only announce a real state change (a repeat call is a quiet no-op).
		if ( $changed > 0 ) {
			if ( $archive ) {
				/** Fires after a member archives a conversation. @since 1.23.0 @param int $conversation_id @param int $user_id */
				do_action( 'bndc_conversation_archived', $conversation_id, $user_id );
			} else {
				do_action( 'bndc_conversation_unarchived', $conversation_id, $user_id );
			}
		}

		return rest_ensure_response( [
			'success' => true,
			'data'    => [ 'id' => $conversation_id, 'is_archived' => $archive ],
			'meta'    => [ 'archived_count' => $this->repository->count_archived( $user_id ) ],
		] );
	}

	public function rest_mark_read( \WP_REST_Request $request ): \WP_REST_Response {
		$cid = (int) $request->get_param( 'conversation_id' );
		$uid = get_current_user_id();
		$this->repository->mark_conversation_read( $cid, $uid );
		do_action( 'bndc_message_read', $cid, $uid );
		return rest_ensure_response( [ 'success' => true ] );
	}

	public function rest_unread_count( \WP_REST_Request $request ): \WP_REST_Response {
		return rest_ensure_response( [ 'success' => true, 'data' => [ 'count' => $this->repository->get_unread_count( get_current_user_id(), ! $this->archive_enabled() ) ] ] );
	}

	public function rest_require_login(): bool|\WP_Error {
		if ( ! is_user_logged_in() ) return new \WP_Error( 'bndc_not_logged_in', __( 'You must be logged in.', 'bandhan-community' ), [ 'status' => 401 ] );
		return true;
	}

	public function rest_can_access_conversation( \WP_REST_Request $request ): bool|\WP_Error {
		if ( ! is_user_logged_in() ) return new \WP_Error( 'bndc_not_logged_in', __( 'You must be logged in.', 'bandhan-community' ), [ 'status' => 401 ] );
		if ( ! $this->repository->is_participant( (int) $request->get_param( 'conversation_id' ), get_current_user_id() ) )
			return new \WP_Error( 'bndc_forbidden', __( 'Access denied.', 'bandhan-community' ), [ 'status' => 403 ] );
		return true;
	}

	private function format_message( object $message ): array {
		$user = get_userdata( (int) $message->sender_id );
		$payload = [
			'id'              => (int) $message->id,
			'conversation_id' => (int) $message->conversation_id,
			'sender_id'       => (int) $message->sender_id,
			'sender_name'     => $user ? $user->display_name : '',
			'sender_avatar'   => get_avatar_url( (int) $message->sender_id, [ 'size' => 32 ] ),
			'content'         => $message->content,
			'type'            => $message->type,
			'status'          => $message->status,
			'created_at'      => $message->created_at,
			'is_mine'         => (int) $message->sender_id === get_current_user_id(),
		];

		/**
		 * Filter the formatted message payload (e.g. MediaModule attaches a
		 * `media` array here for messages with attachments — Pro feature).
		 *
		 * @since 1.13.0
		 * @param array  $payload Formatted message payload.
		 * @param object $message Raw message row.
		 */
		return (array) apply_filters( 'bndc_message_formatted', $payload, $message );
	}

	/**
	 * Update a media-only message's `type` once its first attachment lands,
	 * so the conversation list preview shows the right icon/label instead of
	 * falling back to "No messages yet".
	 */
	public function on_media_attached( int $message_id, string $media_type ): void {
		$message = $this->repository->get_message( $message_id );
		if ( ! $message || '' !== trim( (string) $message->content ) || 'text' !== $message->type ) {
			return; // Has real text already, or type was already updated.
		}

		$type = match ( $media_type ) {
			'photo', 'gif' => 'image',
			'video'        => 'video',
			default        => 'file',
		};

		$this->repository->update_message_type( $message_id, $type );
	}

	private function format_conversation( object $conv, int $user_id ): array {
		$other      = $this->repository->get_other_participant( (int) $conv->id, $user_id );
		$other_user = $other ? get_userdata( $other ) : null;

		// A direct conversation has no stored title, so fall back to the other
		// participant's name. NOTE: use an empty-string check, not `??` — the
		// `title` column is often '' (not NULL) for DMs, which `??` would keep,
		// leaving the conversation showing a blank name.
		$title = isset( $conv->title ) ? trim( (string) $conv->title ) : '';
		if ( '' === $title ) {
			$title = ( $other_user && '' !== trim( (string) $other_user->display_name ) )
				? $other_user->display_name
				: __( 'Direct message', 'bandhan-community' );
		}

		return [
			'id'               => (int) $conv->id,
			'type'             => $conv->type,
			'title'            => $title,
			'other_user_id'    => $other,
			'other_avatar'     => get_avatar_url( $other ?: 0, [ 'size' => 40 ] ),
			'last_activity_at' => $conv->last_activity_at,
			'last_message'     => $this->format_last_message_preview( $conv, $user_id ),
			'unread_count'     => $this->repository->get_conversation_unread( (int) $conv->id, $user_id ),
			'is_archived'      => ! empty( $conv->archived_at ),
			'archived_at'      => $conv->archived_at ?? null,
		];
	}

	/**
	 * Build a short, single-line preview of a conversation's last message for the
	 * messages dropdown / list. Prefixes "You:" when the viewer sent it and
	 * substitutes a label for non-text messages (photos, videos, attachments).
	 */
	private function format_last_message_preview( object $conv, int $user_id ): string {
		$content = isset( $conv->last_message_content ) ? (string) $conv->last_message_content : '';
		$type    = isset( $conv->last_message_type ) ? (string) $conv->last_message_type : 'text';
		$sender  = isset( $conv->last_message_sender_id ) ? (int) $conv->last_message_sender_id : 0;

		$content = trim( preg_replace( '/\s+/', ' ', wp_strip_all_tags( $content ) ) );

		if ( '' === $content && 'text' !== $type ) {
			$labels  = [
				'image' => __( '📷 Photo', 'bandhan-community' ),
				'video' => __( '🎥 Video', 'bandhan-community' ),
			];
			$content = $labels[ $type ] ?? __( '📎 Attachment', 'bandhan-community' );
		}

		if ( '' === $content ) {
			return __( 'No messages yet', 'bandhan-community' );
		}

		// Cap length to keep the REST payload small; CSS handles the ellipsis.
		if ( function_exists( 'mb_strlen' ) && mb_strlen( $content ) > 120 ) {
			$content = rtrim( mb_substr( $content, 0, 120 ) ) . '…';
		}

		if ( $sender > 0 && $sender === $user_id ) {
			/* translators: %s = message preview text */
			return sprintf( __( 'You: %s', 'bandhan-community' ), $content );
		}

		return $content;
	}

	public function ajax_send_message(): void { check_ajax_referer( 'bndc_messages_nonce', 'nonce' ); if ( ! is_user_logged_in() ) wp_send_json_error( [], 401 ); wp_send_json_success(); }
	public function ajax_mark_read(): void    { check_ajax_referer( 'bndc_messages_nonce', 'nonce' ); wp_send_json_success(); }
	public function ajax_delete_message(): void { check_ajax_referer( 'bndc_messages_nonce', 'nonce' ); wp_send_json_success(); }

	public function render_shortcode( array $atts ): string {
		if ( ! is_user_logged_in() ) return sprintf( '<p class="bc-login-prompt"><a href="%s">%s</a></p>', esc_url( wp_login_url( get_permalink() ) ), esc_html__( 'Log in to view messages.', 'bandhan-community' ) );
		ob_start();
		bndc_get_template( 'messages/messages.php', [ 'atts' => $atts ] );
		return (string) ob_get_clean();
	}
}
