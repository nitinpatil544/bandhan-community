<?php
/**
 * Media Module — photo albums, video posts, and media management.
 *
 * @package BandhanCommunity\Modules\Media
 */

declare( strict_types=1 );

namespace BandhanCommunity\Modules\Media;

use BandhanCommunity\Core\Loader;
use BandhanCommunity\Core\Module;
use BandhanCommunity\Core\Plugin;

class MediaModule implements Module {

	private MediaRepository $repository;

	/** Allowed MIME types and their media type mapping. */
	private const ALLOWED_MIME = [
		'image/jpeg'  => 'photo',
		'image/png'   => 'photo',
		'image/webp'  => 'photo',
		'image/gif'   => 'gif',
		'video/mp4'   => 'video',
		'video/webm'  => 'video',
		'video/ogg'   => 'video',
	];

	/**
	 * Max attachments allowed on a single comment, forum reply/topic, or
	 * message (when enabled by an add-on — these are compact input rows, not the full
	 * composer, so the cap is smaller than the feed's admin-configurable limit).
	 */
	private const MAX_CONTEXT_MEDIA = 4;

	/** Default max file sizes in bytes per type (admin-adjustable, see max_size_for()). */
	private const MAX_SIZES = [
		'photo'    => 8 * 1024 * 1024,   //   8 MB
		'gif'      => 5 * 1024 * 1024,   //   5 MB
		'video'    => 100 * 1024 * 1024, // 100 MB
		'document' => 10 * 1024 * 1024,  //  10 MB
	];

	/**
	 * Effective upload size limit for a media type, honouring the admin
	 * options from Settings → Modules → Media ⚙. Defaults mirror MAX_SIZES so
	 * behaviour is unchanged until an admin edits a limit. GIFs follow the
	 * image limit but stay capped at the 5 MB default (animated GIFs balloon
	 * quickly and are re-served on every feed render).
	 */
	private function max_size_for( string $media_type ): int {
		$mb = 1024 * 1024;

		$limit = match ( $media_type ) {
			'photo'    => (int) get_option( 'bndc_media_max_image_mb', 8 ) * $mb,
			'gif'      => min( (int) get_option( 'bndc_media_max_image_mb', 8 ) * $mb, self::MAX_SIZES['gif'] ),
			'video'    => (int) get_option( 'bndc_media_max_video_mb', 100 ) * $mb,
			'document' => (int) get_option( 'bndc_media_max_document_mb', 10 ) * $mb,
			default    => self::MAX_SIZES[ $media_type ] ?? $mb,
		};

		return max( $mb, $limit );
	}

	public function __construct( private readonly Plugin $plugin ) {
		$this->repository = new MediaRepository();
	}

	public function get_id(): string {
		return 'media';
	}

	public function register( Loader $loader ): void {
		// AJAX upload handler.
		$loader->add_action( 'wp_ajax_bndc_upload_media', $this, 'handle_upload' );

		// Filter activity content to render media galleries.
		$loader->add_filter( 'bndc_activity_content',  $this, 'inject_media_html', 20, 3 );

		// Clean up media when an activity is deleted.
		$loader->add_action( 'bndc_activity_deleted', $this, 'on_activity_deleted', 10, 2 );

		// Clean up media when a comment, forum topic/reply, or conversation is deleted.
		$loader->add_action( 'bndc_comment_deleted',       $this, 'on_comment_deleted', 10, 1 );
		$loader->add_action( 'bndc_forum_topic_deleted',   $this, 'on_topic_deleted', 10, 1 );
		$loader->add_action( 'bndc_forum_reply_deleted',   $this, 'on_reply_deleted', 10, 1 );
		$loader->add_action( 'bndc_conversation_deleted',  $this, 'on_conversation_deleted', 10, 1 );

		// Render media galleries inside comments, forum posts, and messages.
		$loader->add_filter( 'bndc_comment_formatted',     $this, 'inject_comment_media', 20, 2 );
		$loader->add_filter( 'bndc_forum_format_topic',    $this, 'inject_topic_media', 20, 2 );
		$loader->add_filter( 'bndc_forum_format_reply',    $this, 'inject_reply_media', 20, 2 );
		$loader->add_filter( 'bndc_message_formatted',     $this, 'inject_message_media', 20, 2 );

		// Add media type to composer toolbar (JS picks this up via inline data).
		$loader->add_action( 'bndc_composer_toolbar_buttons', $this, 'render_media_button' );
	}

	public function register_rest_routes(): void {
		// Upload media (multipart).
		register_rest_route( BNDC_REST_NS, '/media', [
			[
				'methods'             => \WP_REST_Server::CREATABLE,
				'callback'            => [ $this, 'rest_upload' ],
				'permission_callback' => [ $this, 'rest_require_login' ],
			],
		] );

		// List media for an activity.
		register_rest_route( BNDC_REST_NS, '/media/activity/(?P<activity_id>\d+)', [
			[
				'methods'             => \WP_REST_Server::READABLE,
				'callback'            => [ $this, 'rest_get_activity_media' ],
				'permission_callback' => 'bndc_rest_public_permission',
			],
		] );

		// List all media uploaded by a member.
		register_rest_route( BNDC_REST_NS, '/media/user/(?P<user_id>\d+)', [
			[
				'methods'             => \WP_REST_Server::READABLE,
				'callback'            => [ $this, 'rest_get_user_media' ],
				'permission_callback' => 'bndc_rest_public_permission',
				'args'                => $this->collection_args(),
			],
		] );

		// List all media posted within a group.
		register_rest_route( BNDC_REST_NS, '/media/group/(?P<group_id>\d+)', [
			[
				'methods'             => \WP_REST_Server::READABLE,
				'callback'            => [ $this, 'rest_get_group_media' ],
				'permission_callback' => 'bndc_rest_public_permission',
				'args'                => $this->collection_args(),
			],
		] );

		// Delete a media item.
		register_rest_route( BNDC_REST_NS, '/media/(?P<id>\d+)', [
			[
				'methods'             => \WP_REST_Server::DELETABLE,
				'callback'            => [ $this, 'rest_delete' ],
				'permission_callback' => [ $this, 'rest_can_delete' ],
			],
		] );
	}

	// -------------------------------------------------------------------------
	// REST handlers
	// -------------------------------------------------------------------------

	/**
	 * Make sure every item the upload is being attached to belongs to the
	 * current member (admins may attach to anything).
	 *
	 * @return true|\WP_Error
	 */
	private function check_attach_targets( \WP_REST_Request $request ) {
		global $wpdb;

		$uid = get_current_user_id();
		if ( current_user_can( 'manage_options' ) ) {
			return true;
		}

		// param => [ table, owner column ].
		$targets = [
			'activity_id' => [ $wpdb->prefix . 'bndc_activities', 'user_id' ],
			'comment_id'  => [ $wpdb->prefix . 'bndc_comments', 'user_id' ],
			'topic_id'    => [ $wpdb->prefix . 'bndc_topics', 'user_id' ],
			'reply_id'    => [ $wpdb->prefix . 'bndc_replies', 'user_id' ],
			'message_id'  => [ $wpdb->prefix . 'bndc_messages', 'sender_id' ],
		];

		foreach ( $targets as $param => $target ) {
			$id = (int) $request->get_param( $param );
			if ( $id <= 0 ) {
				continue;
			}
			// Table and column names are fixed above; only the ids are values.
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			$owner = $wpdb->get_var( $wpdb->prepare( "SELECT {$target[1]} FROM {$target[0]} WHERE id = %d LIMIT 1", $id ) );
			if ( null === $owner || (int) $owner !== $uid ) {
				return new \WP_Error( 'bndc_forbidden', __( 'You can only attach files to your own content.', 'bandhan-community' ), [ 'status' => 403 ] );
			}
		}

		return true;
	}

	public function rest_upload( \WP_REST_Request $request ): \WP_REST_Response|\WP_Error {
		// Anti-abuse: every upload creates a library attachment.
		$limited = bndc_rate_limit( 'media_upload', 30, 5 * MINUTE_IN_SECONDS );
		if ( is_wp_error( $limited ) ) {
			return $limited;
		}

		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- REST route: cookie nonce and capability are enforced by the route's permission_callback.
		if ( empty( $_FILES['file'] ) ) {
			return new \WP_Error( 'bndc_no_file', __( 'No file received.', 'bandhan-community' ), [ 'status' => 400 ] );
		}

		$file = $_FILES['file']; // phpcs:ignore WordPress.Security.NonceVerification.Missing,WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- checked by permission_callback; MIME type and extension are validated below.
		$finfo = new \finfo( FILEINFO_MIME_TYPE );
		$mime  = (string) $finfo->file( $file['tmp_name'] );
		$ext   = strtolower( pathinfo( (string) $file['name'], PATHINFO_EXTENSION ) );

		// Resolve the media type: prefer the detected MIME, then fall back to the
		// file extension for Office documents (docx/xlsx/pptx detect as ZIP).
		$doc_types  = bndc_media_document_types();
		$media_type = self::ALLOWED_MIME[ $mime ] ?? ( isset( $doc_types['mimes'][ $mime ] ) ? 'document' : null );
		if ( null === $media_type && in_array( $ext, $doc_types['extensions'], true ) ) {
			$media_type = 'document';
		}

		if ( null === $media_type ) {
			return new \WP_Error( 'bndc_invalid_type', __( 'File type not allowed.', 'bandhan-community' ), [ 'status' => 415 ] );
		}

		// Photos, videos and documents, on the feed and on comments, forum posts
		// and messages, are all available by default. A site owner can narrow this
		// with the bndc_media_document_types and bndc_context_media_enabled filters.
		$context_param = $this->resolve_context_param( $request );
		if ( null !== $context_param && ! bndc_context_media_enabled() ) {
			return new \WP_Error(
				'bndc_media_unavailable',
				__( 'Attaching media to comments, forum posts, and messages is not available on this site.', 'bandhan-community' ),
				[ 'status' => 403 ]
			);
		}

		if ( 'document' === $media_type && null === $context_param && ! bndc_media_files_enabled() ) {
			return new \WP_Error(
				'bndc_media_unavailable',
				__( 'File attachments are not available on this site. You can still post photos and videos.', 'bandhan-community' ),
				[ 'status' => 403 ]
			);
		}

		// A file may only be attached to something the current member owns
		// (their own post, comment, topic, reply or message).
		$not_allowed = $this->check_attach_targets( $request );
		if ( is_wp_error( $not_allowed ) ) {
			return $not_allowed;
		}

		// Comments / forum replies & topics / messages are compact input rows,
		// not a full composer — cap the gallery so the thread stays readable.
		if ( null !== $context_param ) {
			$context_id = (int) $request->get_param( $context_param );
			if ( $context_id > 0 ) {
				$existing = match ( $context_param ) {
					'comment_id' => $this->repository->get_by_comment( $context_id ),
					'topic_id'   => $this->repository->get_by_topic( $context_id ),
					'reply_id'   => $this->repository->get_by_reply( $context_id ),
					'message_id' => $this->repository->get_by_message( $context_id ),
					default      => [],
				};
				if ( count( $existing ) >= self::MAX_CONTEXT_MEDIA ) {
					return new \WP_Error(
						'bndc_too_many_files',
						sprintf(
							/* translators: %d = max attachment count */
							__( 'You can attach up to %d files here.', 'bandhan-community' ),
							self::MAX_CONTEXT_MEDIA
						),
						[ 'status' => 400 ]
					);
				}
			}
		}

		$max_size = $this->max_size_for( $media_type );

		if ( $file['size'] > $max_size ) {
			return new \WP_Error( 'bndc_file_too_large', sprintf(
				/* translators: %s = file size limit */
				__( 'File too large. Maximum size: %s.', 'bandhan-community' ),
				size_format( $max_size )
			), [ 'status' => 413 ] );
		}

		// Upload to WordPress media library.
		require_once ABSPATH . 'wp-admin/includes/file.php';
		require_once ABSPATH . 'wp-admin/includes/media.php';
		require_once ABSPATH . 'wp-admin/includes/image.php';

		// Community members (subscribers) normally lack the `upload_files`
		// capability, so a front-end media/story upload would be rejected. Grant
		// it just for the duration of this authenticated request.
		$grant_upload = static function ( array $allcaps ): array {
			$allcaps['upload_files'] = true;
			return $allcaps;
		};
		add_filter( 'user_has_cap', $grant_upload );

		$attachment_id = media_handle_upload( 'file', 0 );

		remove_filter( 'user_has_cap', $grant_upload );

		if ( is_wp_error( $attachment_id ) ) {
			return new \WP_Error(
				'bndc_upload_failed',
				$attachment_id->get_error_message(),
				[ 'status' => 400 ]
			);
		}

		$url         = wp_get_attachment_url( $attachment_id );
		$user_id     = get_current_user_id();
		$activity_id = (int) $request->get_param( 'activity_id' );
		$comment_id  = 'comment_id' === $context_param ? (int) $request->get_param( 'comment_id' ) : 0;
		$topic_id    = 'topic_id'   === $context_param ? (int) $request->get_param( 'topic_id' )   : 0;
		$reply_id    = 'reply_id'   === $context_param ? (int) $request->get_param( 'reply_id' )   : 0;
		$message_id  = 'message_id' === $context_param ? (int) $request->get_param( 'message_id' ) : 0;
		$is_bg_image = (bool) $request->get_param( 'is_bg_image' );
		$is_document = 'document' === $media_type;
		$alt_text    = sanitize_text_field( (string) ( $request->get_param( 'alt_text' ) ?? '' ) );

		// Background image — store as activity meta, skip bndc_media table entry so
		// it does not appear in the member's Media tab or feed gallery.
		if ( $is_bg_image && $activity_id ) {
			bndc_set_activity_meta( $activity_id, 'bndc_post_bg_image', esc_url_raw( (string) $url ) );
			return rest_ensure_response( [ 'success' => true, 'url' => $url ] );
		}

		if ( $is_document ) {
			// Documents have no visual thumbnail; store the original filename
			// (used as the display label) and skip image-only metadata.
			$thumbnail_url     = '';
			$width             = null;
			$height            = null;
			$alt_text          = $alt_text ?: ( get_the_title( $attachment_id ) ?: basename( (string) $url ) );
		} else {
			// NOTE: do not call getimagesize() on $file['tmp_name'] here —
			// media_handle_upload() has already MOVED the temp file, so the path
			// no longer exists and getimagesize() would emit a PHP warning that
			// corrupts the JSON response (200 OK with unparseable body). Read the
			// dimensions from the saved attachment metadata instead.
			$thumbnail_url = wp_get_attachment_image_url( $attachment_id, 'medium' ) ?: $url;
			$meta          = wp_get_attachment_metadata( $attachment_id );
			$width         = isset( $meta['width'] )  ? (int) $meta['width']  : null;
			$height        = isset( $meta['height'] ) ? (int) $meta['height'] : null;
		}

		$media_id = $this->repository->create( [
			'user_id'       => $user_id,
			'activity_id'   => $activity_id ?: null,
			'comment_id'    => $comment_id  ?: null,
			'topic_id'      => $topic_id    ?: null,
			'reply_id'      => $reply_id    ?: null,
			'message_id'    => $message_id  ?: null,
			'attachment_id' => $attachment_id,
			'type'          => $media_type,
			'url'           => $url,
			'thumbnail_url' => $thumbnail_url,
			'mime_type'     => $mime,
			'file_size'     => $file['size'],
			'width'         => $width,
			'height'        => $height,
			'alt_text'      => $alt_text,
		] );

		if ( false === $media_id ) {
			// The WP attachment was created above, but the bndc_media row failed
			// (e.g. a pending DB migration hasn't run yet — see BNDC_DB_VERSION).
			// Clean up the orphaned attachment and report a real error instead
			// of returning a fake "success" with a broken record.
			wp_delete_attachment( (int) $attachment_id, true );
			return new \WP_Error(
				'bndc_media_save_failed',
				__( 'The file uploaded but could not be saved. Please try again or contact the site admin.', 'bandhan-community' ),
				[ 'status' => 500 ]
			);
		}

		/**
		 * Fires after a media file is uploaded.
		 *
		 * @since 1.0.0
		 * @param int    $media_id      Media record ID.
		 * @param int    $attachment_id WP attachment ID.
		 * @param int    $user_id       Uploader user ID.
		 * @param string $media_type    photo|video|gif.
		 */
		do_action( 'bndc_media_uploaded', $media_id, $attachment_id, $user_id, $media_type );

		/**
		 * Fires after media is attached to a message — lets MessagingModule
		 * update the message's `type` column so a media-only message (empty
		 * text) shows the right preview label instead of "No messages yet".
		 *
		 * @since 1.13.0
		 * @param int    $message_id Message the media was attached to.
		 * @param string $media_type photo|gif|video|document.
		 */
		if ( $message_id ) {
			do_action( 'bndc_media_attached_to_message', $message_id, $media_type );
		}

		return rest_ensure_response( [
			'success'  => true,
			'data'     => [
				'id'            => $media_id,
				'attachment_id' => (int) $attachment_id,
				'url'           => $url,
				'thumbnail_url' => $thumbnail_url,
				'type'          => $media_type,
				'mime_type'     => $mime,
				'width'         => $width,
				'height'        => $height,
				'name'          => $is_document ? $alt_text : '',
				'ext'           => $is_document ? $ext : '',
				'file_size'     => (int) $file['size'],
			],
		] );
	}

	public function rest_get_activity_media( \WP_REST_Request $request ): \WP_REST_Response {
		$activity_id = (int) $request->get_param( 'activity_id' );
		$items       = $this->repository->get_by_activity( $activity_id );

		// Media inherits the audience of its post.
		return rest_ensure_response( [
			'success' => true,
			'data'    => $this->filter_viewable_items( is_array( $items ) ? $items : [] ),
		] );
	}

	public function rest_get_user_media( \WP_REST_Request $request ): \WP_REST_Response {
		$result = $this->repository->get_by_user( (int) $request->get_param( 'user_id' ), [
			'per_page' => (int) $request->get_param( 'per_page' ),
			'cursor'   => (int) $request->get_param( 'cursor' ),
			'type'     => (string) $request->get_param( 'type' ),
		] );

		// Only media that belongs to a post the viewer may see. Attachments on
		// comments, forum posts and private messages are never listed here.
		return rest_ensure_response( [
			'success' => true,
			'data'    => $this->filter_viewable_items( $result['items'] ),
			'meta'    => [ 'next_cursor' => $result['next_cursor'] ],
		] );
	}

	public function rest_get_group_media( \WP_REST_Request $request ): \WP_REST_Response {
		$group_id = (int) $request->get_param( 'group_id' );

		// Same gate as the group itself: private and hidden groups are not
		// readable by outsiders.
		if ( ! bndc_user_can_view_group( $group_id ) ) {
			return rest_ensure_response( [ 'success' => true, 'data' => [], 'meta' => [ 'next_cursor' => null ] ] );
		}

		$result = $this->repository->get_by_group( $group_id, [
			'per_page' => (int) $request->get_param( 'per_page' ),
			'cursor'   => (int) $request->get_param( 'cursor' ),
			'type'     => (string) $request->get_param( 'type' ),
		] );

		return rest_ensure_response( [
			'success' => true,
			'data'    => $this->filter_viewable_items( $result['items'] ),
			'meta'    => [ 'next_cursor' => $result['next_cursor'] ],
		] );
	}

	/**
	 * Keep only media attached to an activity the current viewer may see.
	 *
	 * Items without an activity (comment, forum and message attachments) are
	 * dropped, because their audience is not the public feed.
	 *
	 * @param array<int,array<string,mixed>> $items Media items from the repository.
	 * @return array<int,array<string,mixed>>
	 */
	private function filter_viewable_items( array $items ): array {
		$feed  = new \BandhanCommunity\Modules\Feed\FeedRepository();
		$cache = [];
		$out   = [];

		foreach ( $items as $item ) {
			$activity_id = (int) ( $item['activity_id'] ?? 0 );
			if ( $activity_id <= 0 ) {
				continue;
			}
			if ( ! array_key_exists( $activity_id, $cache ) ) {
				$activity = $feed->get_activity( $activity_id );
				$cache[ $activity_id ] = $activity && bndc_user_can_view_activity( $activity );
			}
			if ( $cache[ $activity_id ] ) {
				$out[] = $item;
			}
		}

		return $out;
	}

	/**
	 * Resolve which single context param (if any) this upload targets.
	 * Exactly one of comment_id / reply_id / message_id may be sent — the
	 * first one present with a positive value wins; a request with none of
	 * them (or only activity_id) is a normal feed/story upload.
	 *
	 * @return string|null One of 'comment_id' | 'reply_id' | 'message_id', or null.
	 */
	private function resolve_context_param( \WP_REST_Request $request ): ?string {
		foreach ( [ 'comment_id', 'topic_id', 'reply_id', 'message_id' ] as $param ) {
			if ( (int) $request->get_param( $param ) > 0 ) {
				return $param;
			}
		}
		return null;
	}

	/**
	 * Shared collection query args for the media listing endpoints.
	 *
	 * @return array<string, array<string, mixed>>
	 */
	private function collection_args(): array {
		return [
			'per_page' => [ 'default' => 24, 'sanitize_callback' => 'absint' ],
			'cursor'   => [ 'default' => 0,  'sanitize_callback' => 'absint' ],
			'type'     => [ 'default' => '', 'sanitize_callback' => 'sanitize_key' ],
		];
	}

	public function rest_delete( \WP_REST_Request $request ): \WP_REST_Response|\WP_Error {
		$media = $this->repository->find( (int) $request->get_param( 'id' ) );
		if ( ! $media ) {
			return new \WP_Error( 'bndc_not_found', __( 'Media not found.', 'bandhan-community' ), [ 'status' => 404 ] );
		}

		// Remove WP attachment.
		wp_delete_attachment( (int) $media->attachment_id, true );
		$this->repository->delete( [ 'id' => (int) $media->id ] );

		do_action( 'bndc_media_deleted', (int) $media->id, (int) $media->user_id );

		return rest_ensure_response( [ 'success' => true ] );
	}

	// -------------------------------------------------------------------------
	// Permission callbacks
	// -------------------------------------------------------------------------

	public function rest_require_login(): bool|\WP_Error {
		if ( ! is_user_logged_in() )
			return new \WP_Error( 'bndc_not_logged_in', __( 'You must be logged in.', 'bandhan-community' ), [ 'status' => 401 ] );
		return true;
	}

	public function rest_can_delete( \WP_REST_Request $request ): bool|\WP_Error {
		if ( ! is_user_logged_in() )
			return new \WP_Error( 'bndc_not_logged_in', __( 'You must be logged in.', 'bandhan-community' ), [ 'status' => 401 ] );
		$media = $this->repository->find( (int) $request->get_param( 'id' ) );
		if ( ! $media ) return true; // handled in callback
		if ( (int) $media->user_id !== get_current_user_id() && ! current_user_can( 'manage_options' ) )
			return new \WP_Error( 'bndc_forbidden', __( 'You cannot delete this media.', 'bandhan-community' ), [ 'status' => 403 ] );
		return true;
	}

	// -------------------------------------------------------------------------
	// Hooks
	// -------------------------------------------------------------------------

	/**
	 * Inject media gallery HTML after activity content.
	 *
	 * @param string $content     Post content.
	 * @param int    $activity_id Activity ID.
	 * @param int    $user_id     Author user ID.
	 * @return string
	 */
	public function inject_media_html( string $content, int $activity_id, int $user_id ): string {
		$items = $this->repository->get_by_activity( $activity_id );
		if ( empty( $items ) ) return $content;

		// Separate visual media (rendered as a gallery) from documents/audio
		// (rendered as downloadable file cards).
		$visual = array_values( array_filter( $items, static fn( $i ) => in_array( $i['type'], [ 'photo', 'gif', 'video' ], true ) ) );
		$files  = array_values( array_filter( $items, static fn( $i ) => in_array( $i['type'], [ 'document', 'audio' ], true ) ) );

		$html = '';

		if ( ! empty( $visual ) ) {
			$count  = count( $visual );
			$shown  = min( $count, 5 );           // Show up to 5 tiles, Facebook-style.
			$layout = $count >= 5 ? 5 : $count;   // Layout bucket: 1..5.

			// Full media list (JSON) so the feed lightbox can show every item.
			$payload = array_map( static function ( array $i ): array {
				return [
					'type' => $i['type'],
					'url'  => $i['url'],
					'alt'  => (string) ( $i['alt_text'] ?? '' ),
				];
			}, $visual );

			$html .= sprintf(
				'<div class="bc-media-gallery bc-media-gallery--n%d" role="list" data-activity-id="%d" data-bc-media="%s">',
				$layout,
				$activity_id,
				esc_attr( (string) wp_json_encode( $payload ) )
			);

			foreach ( $visual as $idx => $item ) {
				if ( $idx >= $shown ) break;

				$is_last_tile = ( $idx === $shown - 1 );
				$remaining    = $count - $shown;
				$show_overlay = $remaining > 0 && $is_last_tile;

				if ( 'video' === $item['type'] ) {
					// Append a media fragment (#t=0.1) so Safari seeks to and paints
					// the first frame as a poster; without it Safari shows a blank tile.
					$inner = sprintf(
						'<video src="%s#t=0.1" preload="metadata" muted playsinline></video><span class="bc-media-gallery__play" aria-hidden="true"></span>',
						esc_url( $item['url'] )
					);
				} else {
					// Single-photo posts render at full card width, so use the
					// original image; multi-photo mosaics use the smaller thumbnail.
					$src = ( 1 === $count )
						? $item['url']
						: ( $item['thumbnail_url'] ?: $item['url'] );
					$inner = sprintf(
						'<img src="%s" alt="%s" loading="lazy">',
						esc_url( $src ),
						esc_attr( $item['alt_text'] ?: __( 'Photo', 'bandhan-community' ) )
					);
				}

				$html .= sprintf(
					'<div class="bc-media-gallery__item%s" role="listitem" data-index="%d"%s>%s</div>',
					$show_overlay ? ' bc-media-gallery__item--more' : '',
					$idx,
					$show_overlay ? sprintf( ' data-count="+%d"', $remaining ) : '',
					$inner
				);
			}

			$html .= '</div>';
		}

		if ( ! empty( $files ) ) {
			$html .= '<div class="bc-media-files" role="list">';
			foreach ( $files as $item ) {
				$html .= $this->render_file_card( $item );
			}
			$html .= '</div>';
		}

		return $content . $html;
	}

	/**
	 * Render a single downloadable document/audio attachment as a file card.
	 *
	 * @param array<string,mixed> $item Media item.
	 * @return string
	 */
	private function render_file_card( array $item ): string {
		$url  = (string) ( $item['url'] ?? '' );
		$name = (string) ( $item['alt_text'] ?? '' );
		if ( '' === $name ) {
			$name = basename( (string) wp_parse_url( $url, PHP_URL_PATH ) );
		}
		$ext  = strtoupper( pathinfo( $name ?: $url, PATHINFO_EXTENSION ) );
		$meta = $ext;
		if ( ! empty( $item['file_size'] ) ) {
			$meta = trim( $ext . ' · ' . size_format( (int) $item['file_size'] ) );
		}

		return sprintf(
			'<a class="bc-media-file" role="listitem" href="%s" target="_blank" rel="noopener noreferrer" download>'
				. '<span class="bc-media-file__icon" data-ext="%s" aria-hidden="true">%s</span>'
				. '<span class="bc-media-file__meta"><span class="bc-media-file__name">%s</span>'
				. '<span class="bc-media-file__sub">%s</span></span>'
				. '<span class="bc-media-file__action">%s</span></a>',
			esc_url( $url ),
			esc_attr( strtolower( $ext ) ),
			esc_html( $ext ?: 'FILE' ),
			esc_html( $name ),
			esc_html( $meta ),
			esc_html__( 'Download', 'bandhan-community' )
		);
	}

	public function on_activity_deleted( int $activity_id, int $user_id ): void {
		$items = $this->repository->get_by_activity( $activity_id );
		foreach ( $items as $item ) {
			wp_delete_attachment( (int) $item['attachment_id'], true );
		}
		global $wpdb;
		$wpdb->delete( $wpdb->prefix . 'bndc_media', [ 'activity_id' => $activity_id ], [ '%d' ] );
	}

	/** Clean up media attached to a deleted comment. */
	public function on_comment_deleted( int $comment_id ): void {
		$this->repository->delete_by_context( 'comment_id', $comment_id );
	}

	/** Clean up media attached to a deleted forum topic. */
	public function on_topic_deleted( int $topic_id ): void {
		$this->repository->delete_by_context( 'topic_id', $topic_id );
	}

	/** Clean up media attached to a deleted forum reply. */
	public function on_reply_deleted( int $reply_id ): void {
		$this->repository->delete_by_context( 'reply_id', $reply_id );
	}

	/**
	 * Clean up media attached to every message in a deleted conversation.
	 * Individual messages aren't deleted one at a time in this plugin — only
	 * whole conversations are — so this walks every message in one query.
	 */
	public function on_conversation_deleted( int $conversation_id ): void {
		$this->repository->delete_by_conversation( $conversation_id );
	}

	// -------------------------------------------------------------------------
	// Gallery injection for comments, forum topics/replies, and messages
	// -------------------------------------------------------------------------

	/**
	 * Add a `media` array to the formatted comment payload, matching the
	 * `bndc_comment_formatted` filter FeedModule::format_comment() already
	 * exposes.
	 *
	 * @param array<string,mixed> $payload
	 * @param object               $comment Raw comment row (has ->id).
	 * @return array<string,mixed>
	 */
	public function inject_comment_media( array $payload, object $comment ): array {
		$items = $this->repository->get_by_comment( (int) $comment->id );
		if ( ! empty( $items ) ) {
			$payload['media'] = $items;
		}
		return $payload;
	}

	/**
	 * @param array<string,mixed> $payload
	 * @param object               $topic Raw topic row (has ->id).
	 * @return array<string,mixed>
	 */
	public function inject_topic_media( array $payload, object $topic ): array {
		$items = $this->repository->get_by_topic( (int) $topic->id );
		if ( ! empty( $items ) ) {
			$payload['media'] = $items;
		}
		return $payload;
	}

	/**
	 * @param array<string,mixed> $payload
	 * @param object               $reply Raw reply row (has ->id).
	 * @return array<string,mixed>
	 */
	public function inject_reply_media( array $payload, object $reply ): array {
		$items = $this->repository->get_by_reply( (int) $reply->id );
		if ( ! empty( $items ) ) {
			$payload['media'] = $items;
		}
		return $payload;
	}

	/**
	 * @param array<string,mixed> $payload
	 * @param object               $message Raw message row (has ->id).
	 * @return array<string,mixed>
	 */
	public function inject_message_media( array $payload, object $message ): array {
		$items = $this->repository->get_by_message( (int) $message->id );
		if ( ! empty( $items ) ) {
			$payload['media'] = $items;
		}
		return $payload;
	}

	public function render_media_button( string $context ): void {
		$label = bndc_media_files_enabled()
			? __( 'Add a photo, video or document', 'bandhan-community' )
			: __( 'Add a photo or video', 'bandhan-community' );

		echo '<button type="button" class="bc-composer__tool-btn" id="bc-media-btn"
			x-on:click="openMediaPicker()"
			:class="{ \'is-active\': (typeof attachedMedia !== \'undefined\' && attachedMedia.length > 0) }"
			title="' . esc_attr( $label ) . '"
			aria-label="' . esc_attr( $label ) . '">'
			. bndc_icon_html( 'image', '', 18 ) // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- trusted inline SVG markup.
			. '<span class="bc-composer__tool-label">' . esc_html__( 'Media', 'bandhan-community' ) . '</span>'
			. '</button>';
	}

	/** AJAX fallback upload (non-REST). */
	public function handle_upload(): void {
		check_ajax_referer( 'bndc_media_nonce', 'nonce' );
		if ( ! is_user_logged_in() ) wp_send_json_error( [], 401 );
		wp_send_json_success( [ 'message' => __( 'Use REST API /media endpoint.', 'bandhan-community' ) ] );
	}
}
