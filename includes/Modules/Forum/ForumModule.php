<?php
/**
 * Forum Module (free tier) — discussion forums with categories, topics, and
 * threaded replies, plus basic author/admin moderation.
 *
 * Advanced options (best answer, sticky/locked topics, tags, subscriptions,
 * reply reactions) are added by the Pro ForumProModule, which hooks into the
 * action/filter extension points fired here.
 *
 * @package BandhanCommunity\Modules\Forum
 */

declare( strict_types=1 );

namespace BandhanCommunity\Modules\Forum;

defined( 'ABSPATH' ) || exit;

use BandhanCommunity\Core\Loader;
use BandhanCommunity\Core\Module;
use BandhanCommunity\Core\Plugin;

class ForumModule implements Module {

	private ForumRepository $repository;

	public function __construct( private readonly Plugin $plugin ) {
		$this->repository = new ForumRepository();
	}

	public function get_id(): string {
		return 'forum';
	}

	public function register( Loader $loader ): void {
		add_shortcode( 'bndc_forum', [ $this, 'render_shortcode' ] );

		// Add a "Forum" item to the standalone dashboard sidebar.
		$loader->add_filter( 'bndc_dashboard_sections', $this, 'register_dashboard_section' );

		// Dedicated "Forum" page (Settings → Pages), so it can get a clean
		// canonical URL like /forum/ instead of always falling back to
		// ?section=forum — same pattern as Members/Groups/Messages and Pro's
		// Membership page; see Dashboard::section_page_url().
		$loader->add_filter( 'bndc_community_pages', $this, 'register_community_page' );

		// Developer helper: `wp bandhan-community seed-forum [--force] [--reset]`.
		if ( defined( 'WP_CLI' ) && \WP_CLI ) {
			\WP_CLI::add_command( 'bandhan-community seed-forum', [ $this, 'cli_seed_forum' ] );
		}

		// (The admin-UI "Seed sample data" panel that used to live on the
		// Forum settings tab was removed — Settings → Demo Data now covers
		// this, with tracked install/uninstall across Forum, Forum Pro
		// extras, and everything else. The WP-CLI command above remains as
		// a lightweight dev-only alternative.)
	}

	/**
	 * WP-CLI: seed (or reset) sample forum data for testing.
	 *
	 * ## OPTIONS
	 *
	 * [--force]
	 * : Seed again even if sample data already exists.
	 *
	 * [--reset]
	 * : Delete seeded sample forum data and clear the seed marker.
	 *
	 * @param array<int,string>    $args       Positional args (unused).
	 * @param array<string,string> $assoc_args Flags.
	 */
	public function cli_seed_forum( array $args, array $assoc_args ): void {
		$seeder = new ForumSeeder( $this->repository );

		if ( isset( $assoc_args['reset'] ) ) {
			$seeder->reset();
			\WP_CLI::success( 'Forum sample data cleared.' );
			return;
		}

		$result = $seeder->run( isset( $assoc_args['force'] ) );

		if ( ! empty( $result['skipped'] ) ) {
			\WP_CLI::warning( 'Sample data already present. Use --force to seed again, or --reset to clear.' );
			return;
		}

		\WP_CLI::success( sprintf(
			'Seeded %d forums, %d topics, %d replies.',
			$result['forums'],
			$result['topics'],
			$result['replies']
		) );
	}

	/**
	 * Insert the Forum section into the dashboard sidebar (after Groups).
	 *
	 * @param array<string,array{label:string,icon:string,shortcode:string}> $sections
	 * @return array<string,array{label:string,icon:string,shortcode:string}>
	 */
	public function register_dashboard_section( array $sections ): array {
		$new = [];
		foreach ( $sections as $key => $section ) {
			$new[ $key ] = $section;
			if ( 'groups' === $key ) {
				$new['forum'] = [
					'label'     => __( 'Forums', 'bandhan-community' ),
					'icon'      => 'comment',
					'shortcode' => 'bndc_forum',
				];
			}
		}
		// If Groups was not present, append Forum at the end.
		if ( ! isset( $new['forum'] ) ) {
			$new['forum'] = [
				'label'     => __( 'Forums', 'bandhan-community' ),
				'icon'      => 'comment',
				'shortcode' => 'bndc_forum',
			];
		}
		return $new;
	}

	/**
	 * Register a dedicated "Forum" page in Settings → Pages
	 * (`bndc_community_pages()`), so admins can create/assign one there and get
	 * a clean canonical URL for the Forum section instead of always falling
	 * back to ?section=forum. See `Dashboard::section_page_url()`.
	 *
	 * @param array<string,array{title:string,shortcode:string}> $pages
	 * @return array<string,array{title:string,shortcode:string}>
	 */
	public function register_community_page( array $pages ): array {
		$pages['bndc_page_forum'] = [
			// Plural page title + explicit slug so the page is named "Forums"
			// and lands on /forums/ — matching the existing plural convention
			// used by Members/Groups (/members/, /groups/) — while the
			// sidebar nav item itself stays singular ("Forum"), unaffected by
			// this (see register_dashboard_section() above).
			'title'     => __( 'Forums', 'bandhan-community' ),
			'shortcode' => '[bndc_forum]',
			'slug'      => 'forums',
		];
		return $pages;
	}

	// -------------------------------------------------------------------------
	// REST routes
	// -------------------------------------------------------------------------

	public function register_rest_routes(): void {
		// Forums (categories).
		register_rest_route( BNDC_REST_NS, '/forums', [
			[
				'methods'             => \WP_REST_Server::READABLE,
				'callback'            => [ $this, 'rest_list_forums' ],
				'permission_callback' => 'bndc_rest_public_permission',
			],
			[
				'methods'             => \WP_REST_Server::CREATABLE,
				'callback'            => [ $this, 'rest_create_forum' ],
				'permission_callback' => [ $this, 'rest_can_manage_forums' ],
			],
		] );

		register_rest_route( BNDC_REST_NS, '/forums/(?P<id>\d+)', [
			[
				'methods'             => \WP_REST_Server::READABLE,
				'callback'            => [ $this, 'rest_get_forum' ],
				'permission_callback' => 'bndc_rest_public_permission',
			],
			[
				'methods'             => \WP_REST_Server::EDITABLE,
				'callback'            => [ $this, 'rest_update_forum' ],
				'permission_callback' => [ $this, 'rest_can_manage_forums' ],
			],
			[
				'methods'             => \WP_REST_Server::DELETABLE,
				'callback'            => [ $this, 'rest_delete_forum' ],
				'permission_callback' => [ $this, 'rest_can_manage_forums' ],
			],
		] );

		// Topics within a forum.
		register_rest_route( BNDC_REST_NS, '/forums/(?P<id>\d+)/topics', [
			[
				'methods'             => \WP_REST_Server::READABLE,
				'callback'            => [ $this, 'rest_list_topics' ],
				'permission_callback' => 'bndc_rest_public_permission',
				'args'                => [
					// Default comes from Settings → Modules → Forum ⚙.
					'per_page' => [ 'default' => (int) get_option( 'bndc_forum_topics_per_page', 20 ), 'sanitize_callback' => 'absint' ],
					'cursor'   => [ 'default' => 0, 'sanitize_callback' => 'absint' ],
					'search'   => [ 'default' => '', 'sanitize_callback' => 'sanitize_text_field' ],
				],
			],
			[
				'methods'             => \WP_REST_Server::CREATABLE,
				'callback'            => [ $this, 'rest_create_topic' ],
				'permission_callback' => [ $this, 'rest_require_login' ],
			],
		] );

		// Single topic (with replies) + edit / delete.
		register_rest_route( BNDC_REST_NS, '/topics/(?P<id>\d+)', [
			[
				'methods'             => \WP_REST_Server::READABLE,
				'callback'            => [ $this, 'rest_get_topic' ],
				'permission_callback' => 'bndc_rest_public_permission',
			],
			[
				'methods'             => \WP_REST_Server::EDITABLE,
				'callback'            => [ $this, 'rest_update_topic' ],
				'permission_callback' => [ $this, 'rest_require_login' ],
			],
			[
				'methods'             => \WP_REST_Server::DELETABLE,
				'callback'            => [ $this, 'rest_delete_topic' ],
				'permission_callback' => [ $this, 'rest_require_login' ],
			],
		] );

		// Replies.
		register_rest_route( BNDC_REST_NS, '/topics/(?P<id>\d+)/replies', [
			[
				'methods'             => \WP_REST_Server::CREATABLE,
				'callback'            => [ $this, 'rest_create_reply' ],
				'permission_callback' => [ $this, 'rest_require_login' ],
			],
		] );

		register_rest_route( BNDC_REST_NS, '/replies/(?P<id>\d+)', [
			[
				'methods'             => \WP_REST_Server::EDITABLE,
				'callback'            => [ $this, 'rest_update_reply' ],
				'permission_callback' => [ $this, 'rest_require_login' ],
			],
			[
				'methods'             => \WP_REST_Server::DELETABLE,
				'callback'            => [ $this, 'rest_delete_reply' ],
				'permission_callback' => [ $this, 'rest_require_login' ],
			],
		] );
	}

	// -------------------------------------------------------------------------
	// REST: forums
	// -------------------------------------------------------------------------

	public function rest_list_forums(): \WP_REST_Response {
		// Only list forums the current viewer is allowed to see.
		$visible = array_filter(
			$this->repository->get_forums(),
			fn( $forum ): bool => null === $this->check_view( (int) $forum->id )
		);
		$forums = array_map( [ $this, 'format_forum' ], array_values( $visible ) );
		return rest_ensure_response( [ 'success' => true, 'data' => $forums ] );
	}

	public function rest_get_forum( \WP_REST_Request $request ): \WP_REST_Response|\WP_Error {
		$forum = $this->repository->get_forum( (int) $request->get_param( 'id' ) );
		if ( ! $forum ) {
			return new \WP_Error( 'bndc_not_found', __( 'Forum not found.', 'bandhan-community' ), [ 'status' => 404 ] );
		}
		if ( $denied = $this->check_view( (int) $forum->id ) ) {
			return $denied;
		}
		return rest_ensure_response( [ 'success' => true, 'data' => $this->format_forum( $forum ) ] );
	}

	public function rest_create_forum( \WP_REST_Request $request ): \WP_REST_Response|\WP_Error {
		$data = $request->get_json_params();
		$name = sanitize_text_field( $data['name'] ?? '' );

		if ( '' === $name ) {
			return new \WP_Error( 'bndc_invalid', __( 'Forum name is required.', 'bandhan-community' ), [ 'status' => 400 ] );
		}

		$visibility = (string) ( $data['visibility'] ?? 'public' );
		if ( ! in_array( $visibility, [ 'public', 'private', 'hidden' ], true ) ) {
			$visibility = 'public';
		}

		$forum_id = $this->repository->create_forum( [
			'creator_id'  => get_current_user_id(),
			'name'        => $name,
			'slug'        => $this->repository->unique_slug( sanitize_title( $name ) ),
			'description' => sanitize_textarea_field( $data['description'] ?? '' ),
			'parent_id'   => ! empty( $data['parent_id'] ) ? (int) $data['parent_id'] : null,
			'visibility'  => $visibility,
			'sort_order'  => (int) ( $data['sort_order'] ?? 0 ),
		] );

		if ( ! $forum_id ) {
			return new \WP_Error( 'bndc_failed', __( 'Failed to create forum.', 'bandhan-community' ), [ 'status' => 500 ] );
		}

		/**
		 * Fires after a forum (category) is created.
		 *
		 * @since 1.4.0
		 * @param int $forum_id   New forum ID.
		 * @param int $creator_id Creator user ID.
		 */
		do_action( 'bndc_forum_created', $forum_id, get_current_user_id() );

		return rest_ensure_response( [ 'success' => true, 'data' => $this->format_forum( $this->repository->get_forum( $forum_id ) ) ] );
	}

	public function rest_update_forum( \WP_REST_Request $request ): \WP_REST_Response {
		$forum_id = (int) $request->get_param( 'id' );
		$data     = $request->get_json_params();

		$update = [];
		if ( isset( $data['name'] ) )        $update['name']        = sanitize_text_field( $data['name'] );
		if ( isset( $data['description'] ) ) $update['description'] = sanitize_textarea_field( $data['description'] );
		if ( isset( $data['sort_order'] ) )  $update['sort_order']  = (int) $data['sort_order'];
		if ( isset( $data['visibility'] ) && in_array( $data['visibility'], [ 'public', 'private', 'hidden' ], true ) ) {
			$update['visibility'] = $data['visibility'];
		}

		if ( $update ) {
			$this->repository->update_forum( $forum_id, $update );
		}

		do_action( 'bndc_forum_updated', $forum_id, $update );

		return rest_ensure_response( [ 'success' => true ] );
	}

	public function rest_delete_forum( \WP_REST_Request $request ): \WP_REST_Response {
		$forum_id = (int) $request->get_param( 'id' );
		$this->repository->delete_forum( $forum_id );
		do_action( 'bndc_forum_deleted', $forum_id );
		return rest_ensure_response( [ 'success' => true ] );
	}

	// -------------------------------------------------------------------------
	// REST: topics
	// -------------------------------------------------------------------------

	public function rest_list_topics( \WP_REST_Request $request ): \WP_REST_Response|\WP_Error {
		$forum_id = (int) $request->get_param( 'id' );
		if ( ! $this->repository->get_forum( $forum_id ) ) {
			return new \WP_Error( 'bndc_not_found', __( 'Forum not found.', 'bandhan-community' ), [ 'status' => 404 ] );
		}
		if ( $denied = $this->check_view( $forum_id ) ) {
			return $denied;
		}

		$result = $this->repository->get_topics( [
			'forum_id' => $forum_id,
			'per_page' => (int) $request->get_param( 'per_page' ),
			'cursor'   => (int) $request->get_param( 'cursor' ),
			'search'   => sanitize_text_field( $request->get_param( 'search' ) ?? '' ),
		] );

		return rest_ensure_response( [
			'success' => true,
			'data'    => array_map( [ $this, 'format_topic' ], $result['items'] ),
			'meta'    => [ 'next_cursor' => $result['next_cursor'] ],
		] );
	}

	public function rest_create_topic( \WP_REST_Request $request ): \WP_REST_Response|\WP_Error {
		$forum_id = (int) $request->get_param( 'id' );
		$user_id  = get_current_user_id();
		$data     = $request->get_json_params();

		// Anti-flood: 10 topics / 10 minutes.
		$limited = bndc_rate_limit( 'forum_topic_create', 10, 10 * MINUTE_IN_SECONDS );
		if ( is_wp_error( $limited ) ) {
			return $limited;
		}

		$forum = $this->repository->get_forum( $forum_id );
		if ( ! $forum ) {
			return new \WP_Error( 'bndc_not_found', __( 'Forum not found.', 'bandhan-community' ), [ 'status' => 404 ] );
		}
		if ( $denied = $this->check_view( $forum_id ) ) {
			return $denied;
		}
		if ( $denied = $this->check_post( $forum_id, 'topic' ) ) {
			return $denied;
		}

		$title   = sanitize_text_field( $data['title'] ?? '' );
		$content = (string) ( $data['content'] ?? '' );

		// A topic's content may be media-only — same has_media contract used
		// by post/comment creation; the media itself is uploaded and linked
		// to this topic in a follow-up request to the /media endpoint.
		$has_media = ! empty( $data['has_media'] );

		if ( '' === $title || ( '' === trim( wp_strip_all_tags( $content ) ) && ! $has_media ) ) {
			return new \WP_Error( 'bndc_invalid', __( 'Title and content are required.', 'bandhan-community' ), [ 'status' => 400 ] );
		}

		$topic_id = $this->repository->create_topic( [
			'forum_id'     => $forum_id,
			'user_id'      => $user_id,
			'title'        => $title,
			'slug'         => $this->repository->unique_slug( sanitize_title( $title ), 'topics' ),
			'content'      => wp_kses_post( $content ),
			'content_html' => $this->format_content( $content ),
		] );

		if ( ! $topic_id ) {
			return new \WP_Error( 'bndc_failed', __( 'Failed to create topic.', 'bandhan-community' ), [ 'status' => 500 ] );
		}

		/**
		 * Fires after a forum topic is created.
		 *
		 * @since 1.4.0
		 * @param int                  $topic_id New topic ID.
		 * @param int                  $forum_id Parent forum ID.
		 * @param int                  $user_id  Author user ID.
		 * @param array<string,mixed>  $data     Raw request payload (for Pro: tags, etc.).
		 */
		do_action( 'bndc_forum_topic_created', $topic_id, $forum_id, $user_id, $data );

		return rest_ensure_response( [ 'success' => true, 'data' => $this->format_topic( $this->repository->get_topic( $topic_id ) ) ] );
	}

	public function rest_get_topic( \WP_REST_Request $request ): \WP_REST_Response|\WP_Error {
		$topic = $this->repository->get_topic( (int) $request->get_param( 'id' ) );
		if ( ! $topic ) {
			return new \WP_Error( 'bndc_not_found', __( 'Topic not found.', 'bandhan-community' ), [ 'status' => 404 ] );
		}
		if ( $denied = $this->check_view( (int) $topic->forum_id ) ) {
			return $denied;
		}

		$this->repository->increment_topic_views( (int) $topic->id );

		$replies = array_map( [ $this, 'format_reply' ], $this->repository->get_replies( (int) $topic->id ) );

		return rest_ensure_response( [
			'success' => true,
			'data'    => [
				'topic'   => $this->format_topic( $topic ),
				'replies' => $replies,
			],
		] );
	}

	public function rest_update_topic( \WP_REST_Request $request ): \WP_REST_Response|\WP_Error {
		$topic_id = (int) $request->get_param( 'id' );
		$topic    = $this->repository->get_topic( $topic_id );

		if ( ! $topic ) {
			return new \WP_Error( 'bndc_not_found', __( 'Topic not found.', 'bandhan-community' ), [ 'status' => 404 ] );
		}
		if ( ! $this->can_edit( (int) $topic->user_id ) ) {
			return new \WP_Error( 'bndc_forbidden', __( 'You cannot edit this topic.', 'bandhan-community' ), [ 'status' => 403 ] );
		}
		if ( (int) $topic->is_locked === 1 && ! current_user_can( 'manage_options' ) ) {
			return new \WP_Error( 'bndc_locked', __( 'This topic is locked.', 'bandhan-community' ), [ 'status' => 403 ] );
		}

		$data   = $request->get_json_params();
		$update = [];
		if ( isset( $data['title'] ) )   $update['title'] = sanitize_text_field( $data['title'] );
		if ( isset( $data['content'] ) ) {
			$update['content']      = wp_kses_post( (string) $data['content'] );
			$update['content_html'] = $this->format_content( (string) $data['content'] );
		}

		if ( $update ) {
			$this->repository->update_topic( $topic_id, $update );
		}

		do_action( 'bndc_forum_topic_updated', $topic_id, $update );

		return rest_ensure_response( [ 'success' => true ] );
	}

	public function rest_delete_topic( \WP_REST_Request $request ): \WP_REST_Response|\WP_Error {
		$topic_id = (int) $request->get_param( 'id' );
		$topic    = $this->repository->get_topic( $topic_id );

		if ( ! $topic ) {
			return new \WP_Error( 'bndc_not_found', __( 'Topic not found.', 'bandhan-community' ), [ 'status' => 404 ] );
		}
		if ( ! $this->can_edit( (int) $topic->user_id ) ) {
			return new \WP_Error( 'bndc_forbidden', __( 'You cannot delete this topic.', 'bandhan-community' ), [ 'status' => 403 ] );
		}

		$this->repository->delete_topic( $topic_id );
		do_action( 'bndc_forum_topic_deleted', $topic_id, (int) $topic->forum_id );

		return rest_ensure_response( [ 'success' => true ] );
	}

	// -------------------------------------------------------------------------
	// REST: replies
	// -------------------------------------------------------------------------

	public function rest_create_reply( \WP_REST_Request $request ): \WP_REST_Response|\WP_Error {
		$topic_id = (int) $request->get_param( 'id' );
		$user_id  = get_current_user_id();

		// Anti-flood: 30 replies / 10 minutes.
		$limited = bndc_rate_limit( 'forum_reply_create', 30, 10 * MINUTE_IN_SECONDS );
		if ( is_wp_error( $limited ) ) {
			return $limited;
		}

		$topic    = $this->repository->get_topic( $topic_id );

		if ( ! $topic ) {
			return new \WP_Error( 'bndc_not_found', __( 'Topic not found.', 'bandhan-community' ), [ 'status' => 404 ] );
		}
		if ( (int) $topic->is_locked === 1 && ! current_user_can( 'manage_options' ) ) {
			return new \WP_Error( 'bndc_locked', __( 'This topic is locked. No new replies allowed.', 'bandhan-community' ), [ 'status' => 403 ] );
		}
		// A member who cannot see the forum (private/hidden, or a group forum
		// they have not joined) must not be able to reply to its topics by ID.
		if ( $denied = $this->check_view( (int) $topic->forum_id ) ) {
			return $denied;
		}
		if ( $denied = $this->check_post( (int) $topic->forum_id, 'reply' ) ) {
			return $denied;
		}

		$data      = $request->get_json_params();
		$content   = (string) ( $data['content'] ?? '' );
		$has_media = ! empty( $data['has_media'] );

		if ( '' === trim( wp_strip_all_tags( $content ) ) && ! $has_media ) {
			return new \WP_Error( 'bndc_invalid', __( 'Reply content is required.', 'bandhan-community' ), [ 'status' => 400 ] );
		}

		$parent_id = ! empty( $data['parent_id'] ) ? (int) $data['parent_id'] : null;
		if ( $parent_id ) {
			$parent = $this->repository->get_reply( $parent_id );
			if ( ! $parent || (int) $parent->topic_id !== $topic_id ) {
				return new \WP_Error( 'bndc_invalid', __( 'The reply you are answering does not belong to this topic.', 'bandhan-community' ), [ 'status' => 400 ] );
			}
		}

		$reply_id = $this->repository->create_reply( [
			'topic_id'     => $topic_id,
			'user_id'      => $user_id,
			'parent_id'    => $parent_id,
			'content'      => wp_kses_post( $content ),
			'content_html' => $this->format_content( $content ),
		] );

		if ( ! $reply_id ) {
			return new \WP_Error( 'bndc_failed', __( 'Failed to post reply.', 'bandhan-community' ), [ 'status' => 500 ] );
		}

		/**
		 * Fires after a reply is posted to a topic.
		 *
		 * Pro uses this to notify subscribers and the topic author.
		 *
		 * @since 1.4.0
		 * @param int $reply_id New reply ID.
		 * @param int $topic_id Parent topic ID.
		 * @param int $user_id  Author user ID.
		 */
		do_action( 'bndc_forum_reply_created', $reply_id, $topic_id, $user_id );

		return rest_ensure_response( [ 'success' => true, 'data' => $this->format_reply( $this->repository->get_reply( $reply_id ) ) ] );
	}

	public function rest_update_reply( \WP_REST_Request $request ): \WP_REST_Response|\WP_Error {
		$reply_id = (int) $request->get_param( 'id' );
		$reply    = $this->repository->get_reply( $reply_id );

		if ( ! $reply ) {
			return new \WP_Error( 'bndc_not_found', __( 'Reply not found.', 'bandhan-community' ), [ 'status' => 404 ] );
		}
		if ( ! $this->can_edit( (int) $reply->user_id ) ) {
			return new \WP_Error( 'bndc_forbidden', __( 'You cannot edit this reply.', 'bandhan-community' ), [ 'status' => 403 ] );
		}
		$topic = $this->repository->get_topic( (int) $reply->topic_id );
		if ( $topic && ! empty( $topic->is_locked ) && ! current_user_can( 'manage_options' ) ) {
			return new \WP_Error( 'bndc_forbidden', __( 'This topic is locked.', 'bandhan-community' ), [ 'status' => 403 ] );
		}

		$content = (string) ( $request->get_json_params()['content'] ?? '' );
		if ( '' === trim( wp_strip_all_tags( $content ) ) ) {
			return new \WP_Error( 'bndc_invalid', __( 'Reply content is required.', 'bandhan-community' ), [ 'status' => 400 ] );
		}

		$this->repository->update_reply( $reply_id, [
			'content'      => wp_kses_post( $content ),
			'content_html' => $this->format_content( $content ),
		] );

		do_action( 'bndc_forum_reply_updated', $reply_id );

		return rest_ensure_response( [ 'success' => true ] );
	}

	public function rest_delete_reply( \WP_REST_Request $request ): \WP_REST_Response|\WP_Error {
		$reply_id = (int) $request->get_param( 'id' );
		$reply    = $this->repository->get_reply( $reply_id );

		if ( ! $reply ) {
			return new \WP_Error( 'bndc_not_found', __( 'Reply not found.', 'bandhan-community' ), [ 'status' => 404 ] );
		}
		if ( ! $this->can_edit( (int) $reply->user_id ) ) {
			return new \WP_Error( 'bndc_forbidden', __( 'You cannot delete this reply.', 'bandhan-community' ), [ 'status' => 403 ] );
		}

		$this->repository->delete_reply( $reply_id );
		do_action( 'bndc_forum_reply_deleted', $reply_id, (int) $reply->topic_id );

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

	public function rest_can_manage_forums(): bool|\WP_Error {
		if ( ! is_user_logged_in() ) {
			return new \WP_Error( 'bndc_not_logged_in', __( 'You must be logged in.', 'bandhan-community' ), [ 'status' => 401 ] );
		}
		/**
		 * Filter the capability required to manage forums (create/edit/delete).
		 *
		 * @since 1.4.0
		 * @param string $capability Default 'manage_options'.
		 */
		$cap = (string) apply_filters( 'bndc_forum_manage_capability', 'manage_options' );
		if ( ! current_user_can( $cap ) ) {
			return new \WP_Error( 'bndc_forbidden', __( 'You do not have permission to manage forums.', 'bandhan-community' ), [ 'status' => 403 ] );
		}
		return true;
	}

	/**
	 * Gate read access to a forum. Returns a WP_Error when access is denied,
	 * or null when allowed. Pro (group forums) hooks bndc_forum_can_view to
	 * enforce group privacy; by default everything is viewable.
	 */
	private function check_view( int $forum_id ): ?\WP_Error {
		/**
		 * Filter whether the current user may view a forum's contents.
		 *
		 * @since 1.5.0
		 * @param true|\WP_Error $allowed  True to allow; return a WP_Error to deny.
		 * @param int            $forum_id The forum being viewed.
		 * @param int            $user_id  Current user ID (0 if logged out).
		 */
		$default = true;
		$forum   = $this->repository->get_forum( $forum_id );
		if ( ! $forum ) {
			return new \WP_Error( 'bndc_not_found', __( 'Forum not found.', 'bandhan-community' ), [ 'status' => 404 ] );
		}
		if ( $forum ) {
			$visibility = (string) ( $forum->visibility ?? 'public' );
			if ( 'private' === $visibility ) {
				$default = is_user_logged_in();
			} elseif ( 'hidden' === $visibility ) {
				$default = current_user_can( 'manage_options' );
			}
			// A forum that belongs to a group follows that group's privacy.
			if ( $default && ! empty( $forum->group_id ) ) {
				$default = bndc_user_can_view_group( (int) $forum->group_id, get_current_user_id() );
			}
		}

		$allowed = apply_filters( 'bndc_forum_can_view', $default, $forum_id, get_current_user_id() );

		if ( is_wp_error( $allowed ) ) {
			return $allowed;
		}
		if ( false === $allowed ) {
			return new \WP_Error( 'bndc_forbidden', __( 'You do not have access to this forum.', 'bandhan-community' ), [ 'status' => 403 ] );
		}
		return null;
	}

	/**
	 * Gate posting (topics/replies) in a forum. Returns a WP_Error when denied,
	 * or null when allowed. Pro hooks bndc_forum_can_post to require group
	 * membership for group forums.
	 *
	 * @param string $context 'topic' or 'reply'.
	 */
	private function check_post( int $forum_id, string $context ): ?\WP_Error {
		/**
		 * Filter whether the current user may post in a forum.
		 *
		 * @since 1.5.0
		 * @param true|\WP_Error $allowed  True to allow; return a WP_Error to deny.
		 * @param int            $forum_id The target forum.
		 * @param int            $user_id  Current user ID.
		 * @param string         $context  'topic' or 'reply'.
		 */
		$default = true;
		$forum   = $this->repository->get_forum( $forum_id );
		// Posting in a group's forum needs membership of that group.
		if ( $forum && ! empty( $forum->group_id ) && ! current_user_can( 'manage_options' ) ) {
			$default = ( new \BandhanCommunity\Modules\Groups\GroupRepository() )->is_member( (int) $forum->group_id, get_current_user_id() );
		}

		$allowed = apply_filters( 'bndc_forum_can_post', $default, $forum_id, get_current_user_id(), $context );

		if ( is_wp_error( $allowed ) ) {
			return $allowed;
		}
		if ( false === $allowed ) {
			return new \WP_Error( 'bndc_forbidden', __( 'You do not have permission to post in this forum.', 'bandhan-community' ), [ 'status' => 403 ] );
		}
		return null;
	}

	/**
	 * Whether the current user may edit/delete content owned by $author_id.
	 */
	private function can_edit( int $author_id ): bool {
		$user_id = get_current_user_id();
		return ( $user_id > 0 && $user_id === $author_id ) || current_user_can( 'manage_options' );
	}

	// -------------------------------------------------------------------------
	// Formatting helpers
	// -------------------------------------------------------------------------

	private function format_forum( object $forum ): array {
		return [
			'id'          => (int) $forum->id,
			'parent_id'   => $forum->parent_id ? (int) $forum->parent_id : null,
			'group_id'    => isset( $forum->group_id ) && $forum->group_id ? (int) $forum->group_id : null,
			'name'        => $forum->name,
			'slug'        => $forum->slug,
			'description' => $forum->description ?? '',
			'visibility'  => $forum->visibility,
			'topic_count' => (int) $forum->topic_count,
			'reply_count' => (int) $forum->reply_count,
			'created_at'  => $forum->created_at,
		];
	}

	private function format_topic( object $topic ): array {
		$author = get_userdata( (int) $topic->user_id );

		$data = [
			'id'               => (int) $topic->id,
			'forum_id'         => (int) $topic->forum_id,
			'title'            => $topic->title,
			'slug'             => $topic->slug,
			'content_html'     => $topic->content_html,
			'status'           => $topic->status,
			'is_sticky'        => (bool) $topic->is_sticky,
			'is_locked'        => (bool) $topic->is_locked,
			'is_solved'        => (bool) $topic->is_solved,
			'solved_reply_id'  => $topic->solved_reply_id ? (int) $topic->solved_reply_id : null,
			'reply_count'      => (int) $topic->reply_count,
			'view_count'       => (int) $topic->view_count,
			'last_activity_at' => $topic->last_activity_at,
			'created_at'       => $topic->created_at,
			'author'          => [
				'id'         => (int) $topic->user_id,
				'name'       => $author ? $author->display_name : __( 'Unknown', 'bandhan-community' ),
				'avatar_url' => get_avatar_url( (int) $topic->user_id, [ 'size' => 48 ] ),
			],
			'can_edit'        => $this->can_edit( (int) $topic->user_id ),
		];

		/**
		 * Filter the formatted topic payload (Pro adds tags, subscription state).
		 *
		 * @since 1.4.0
		 * @param array<string,mixed> $data  Formatted topic.
		 * @param object              $topic Raw topic row.
		 */
		return (array) apply_filters( 'bndc_forum_format_topic', $data, $topic );
	}

	private function format_reply( object $reply ): array {
		$author = get_userdata( (int) $reply->user_id );

		$data = [
			'id'             => (int) $reply->id,
			'topic_id'       => (int) $reply->topic_id,
			'parent_id'      => $reply->parent_id ? (int) $reply->parent_id : null,
			'content_html'   => $reply->content_html,
			'reaction_count' => (int) $reply->reaction_count,
			'is_best_answer' => (bool) $reply->is_best_answer,
			'created_at'     => $reply->created_at,
			'author'        => [
				'id'         => (int) $reply->user_id,
				'name'       => $author ? $author->display_name : __( 'Unknown', 'bandhan-community' ),
				'avatar_url' => get_avatar_url( (int) $reply->user_id, [ 'size' => 40 ] ),
			],
			'can_edit'      => $this->can_edit( (int) $reply->user_id ),
		];

		/**
		 * Filter the formatted reply payload (Pro adds reaction state).
		 *
		 * @since 1.4.0
		 * @param array<string,mixed> $data  Formatted reply.
		 * @param object              $reply Raw reply row.
		 */
		return (array) apply_filters( 'bndc_forum_format_reply', $data, $reply );
	}

	/**
	 * Convert raw user input into safe display HTML (sanitise + auto-paragraphs).
	 */
	private function format_content( string $content ): string {
		return wpautop( wp_kses_post( $content ) );
	}

	// -------------------------------------------------------------------------
	// Shortcode
	// -------------------------------------------------------------------------

	/**
	 * @param array<string,mixed>|string $atts
	 */
	public function render_shortcode( $atts = [] ): string {
		ob_start();
		bndc_get_template( 'forum/forum.php', [ 'atts' => is_array( $atts ) ? $atts : [] ] );
		return (string) ob_get_clean();
	}
}
