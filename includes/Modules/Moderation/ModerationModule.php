<?php
/**
 * Moderation Module — content reporting, admin queue, and word filter.
 *
 * @package BuddyCommunity\Modules\Moderation
 */
declare( strict_types=1 );
namespace BuddyCommunity\Modules\Moderation;
use BuddyCommunity\Core\Loader;
use BuddyCommunity\Core\Module;
use BuddyCommunity\Core\Plugin;

class ModerationModule implements Module {

	private ModerationRepository $repository;
	private WordFilter $filter;
	private TermRepository $terms;
	private ModerationLogRepository $log;
	private ContentGuard $guard;

	public function __construct( private readonly Plugin $plugin ) {
		$this->repository = new ModerationRepository();
		$this->terms      = new TermRepository();
		$this->filter     = new WordFilter( $this->terms );
		$this->log        = new ModerationLogRepository();
		$this->guard      = new ContentGuard( $this->filter, $this->log );
	}

	public function get_id(): string { return 'moderation'; }

	public function register( Loader $loader ): void {
		// Enforcement, at write time, in one place.
		//
		// Everything members write goes through this plugin's REST namespace —
		// posts, comments, messages, workspaces, tasks, documents, groups,
		// forum — and a mobile client would use the same routes, so one guard
		// covers web and mobile rather than each handler remembering to check.
		$loader->add_filter( 'rest_request_before_callbacks', $this->guard, 'guard', 10, 3 );

		// Display mask, kept for content published before a term was added.
		// Enforcement now happens at write time, so this only exists to cover
		// history; it is one compiled pattern per request rather than the
		// per-word loop it replaced.
		$loader->add_filter( 'bc_activity_content', $this, 'filter_profanity', 5, 3 );

		// NOTE: the admin reports queue is registered once by Admin::register_menus
		// (the "Moderation" submenu → admin/views/reports.php). We intentionally do
		// NOT add a second submenu here to avoid a duplicate menu item on the same
		// `bc-reports` slug. Actions go through the REST route PUT /reports/{id}.

		// Legacy AJAX fallbacks (kept for back-compat; the admin UI uses REST).
		$loader->add_action( 'wp_ajax_bc_resolve_report', $this, 'ajax_resolve_report' );
		$loader->add_action( 'wp_ajax_bc_dismiss_report', $this, 'ajax_dismiss_report' );

		// Restricted-word management.
		$loader->add_action( 'admin_menu', $this, 'register_words_menu', 20 );
		$loader->add_action( 'admin_post_bc_mod_add_term', $this, 'handle_add_term' );
		$loader->add_action( 'admin_post_bc_mod_remove_term', $this, 'handle_remove_term' );
		$loader->add_action( 'admin_post_bc_mod_import_terms', $this, 'handle_import_terms' );
		$loader->add_action( 'wp_ajax_bc_mod_test', $this, 'ajax_test_text' );
	}

	public function register_rest_routes(): void {
		register_rest_route( BC_REST_NS, '/reports', [
			[
				'methods'             => \WP_REST_Server::CREATABLE,
				'callback'            => [ $this, 'rest_create_report' ],
				'permission_callback' => [ $this, 'rest_require_login' ],
			],
			[
				'methods'             => \WP_REST_Server::READABLE,
				'callback'            => [ $this, 'rest_list_reports' ],
				'permission_callback' => [ $this, 'rest_require_moderator' ],
				'args'                => [
					'status'   => [ 'default' => 'pending', 'sanitize_callback' => 'sanitize_key' ],
					'per_page' => [ 'default' => 20, 'sanitize_callback' => 'absint' ],
				],
			],
		] );

		register_rest_route( BC_REST_NS, '/reports/(?P<id>\d+)', [
			[
				'methods'             => \WP_REST_Server::EDITABLE,
				'callback'            => [ $this, 'rest_resolve_report' ],
				'permission_callback' => [ $this, 'rest_require_moderator' ],
			],
		] );
	}

	// -------------------------------------------------------------------------
	// REST handlers
	// -------------------------------------------------------------------------

	public function rest_create_report( \WP_REST_Request $request ): \WP_REST_Response|\WP_Error {
		$reporter_id = get_current_user_id();
		$data        = $request->get_json_params();

		// Anti-abuse: 10 reports / hour (tunable via bc_rate_limit_config).
		$limited = bc_rate_limit( 'report_create', 10, HOUR_IN_SECONDS );
		if ( is_wp_error( $limited ) ) {
			return $limited;
		}

		$object_type = sanitize_key( $data['object_type'] ?? '' );
		$object_id   = (int) ( $data['object_id'] ?? 0 );
		$reason      = sanitize_text_field( $data['reason'] ?? '' );
		$details     = sanitize_textarea_field( $data['details'] ?? '' );

		if ( ! $object_type || ! $object_id || ! $reason ) {
			return new \WP_Error( 'bc_invalid', __( 'object_type, object_id, and reason are required.', 'buddycommunity' ), [ 'status' => 400 ] );
		}

		// Prevent duplicate reports from same user.
		if ( $this->repository->has_existing_report( $reporter_id, $object_type, $object_id ) ) {
			return new \WP_Error( 'bc_duplicate', __( 'You have already reported this content.', 'buddycommunity' ), [ 'status' => 409 ] );
		}

		$report_id = $this->repository->create_report( [
			'reporter_id' => $reporter_id,
			'object_type' => $object_type,
			'object_id'   => $object_id,
			'reason'      => $reason,
			'details'     => $details,
		] );

		if ( ! $report_id ) {
			return new \WP_Error( 'bc_failed', __( 'Failed to submit report.', 'buddycommunity' ), [ 'status' => 500 ] );
		}

		/**
		 * Fires when content is reported.
		 *
		 * @since 1.0.0
		 * @param int    $report_id   Report ID.
		 * @param int    $reporter_id Reporter user ID.
		 * @param string $object_type Type of object reported.
		 * @param int    $object_id   Object ID.
		 */
		do_action( 'bc_content_reported', $report_id, $reporter_id, $object_type, $object_id );

		return rest_ensure_response( [
			'success' => true,
			'message' => __( 'Thank you. Your report has been submitted.', 'buddycommunity' ),
		] );
	}

	public function rest_list_reports( \WP_REST_Request $request ): \WP_REST_Response {
		$reports = $this->repository->get_reports( [
			'status'   => $request->get_param( 'status' ),
			'per_page' => (int) $request->get_param( 'per_page' ),
		] );

		return rest_ensure_response( [
			'success' => true,
			'data'    => array_map( [ $this, 'format_report' ], $reports ),
		] );
	}

	public function rest_resolve_report( \WP_REST_Request $request ): \WP_REST_Response|\WP_Error {
		$report_id   = (int) $request->get_param( 'id' );
		$data        = $request->get_json_params();
		$action      = sanitize_key( $data['action'] ?? 'dismiss' );
		$moderator_id = get_current_user_id();

		$report = $this->repository->get_report( $report_id );
		if ( ! $report ) {
			return new \WP_Error( 'bc_not_found', __( 'Report not found.', 'buddycommunity' ), [ 'status' => 404 ] );
		}

		// Handle the moderation action.
		if ( 'delete_content' === $action ) {
			$this->delete_reported_content( $report );
		}

		$this->repository->resolve_report( $report_id, $moderator_id, $action );

		/**
		 * Fires when a report is resolved.
		 *
		 * @since 1.0.0
		 * @param int    $report_id    Report ID.
		 * @param int    $moderator_id Moderator user ID.
		 * @param string $action       Action taken.
		 */
		do_action( 'bc_report_resolved', $report_id, $moderator_id, $action );

		return rest_ensure_response( [ 'success' => true ] );
	}

	// -------------------------------------------------------------------------
	// Content filter
	// -------------------------------------------------------------------------

	/**
	 * Mask restricted words in already-published content.
	 *
	 * Rewritten to one compiled alternation for the whole list. The previous
	 * version ran a separate preg_replace per banned word per activity — a
	 * 200-word list on a 20-item feed was 4,000 regex executions per page view,
	 * repeated on every view of content that had not changed. This is one pass
	 * per activity.
	 *
	 * It masks and no longer decides anything: content that would be refused
	 * today is refused at write time by ContentGuard. This exists so a term
	 * added on Tuesday still hides matches in Monday's posts.
	 */
	public function filter_profanity( string $content, int $activity_id, int $user_id ): string {
		if ( ! get_option( 'bc_profanity_filter_enabled', true ) || '' === $content ) {
			return $content;
		}

		$pattern = $this->filter->mask_pattern();

		if ( '' === $pattern ) {
			return $content;
		}

		return (string) preg_replace_callback(
			$pattern,
			static fn( array $m ): string => str_repeat( '*', mb_strlen( $m[0], 'UTF-8' ) ),
			$content
		) ?: $content;
	}

	// -------------------------------------------------------------------------
	// Admin
	// -------------------------------------------------------------------------

	// -------------------------------------------------------------------------
	// Restricted words admin
	// -------------------------------------------------------------------------

	public function register_words_menu(): void {
		add_submenu_page(
			'buddycommunity',
			__( 'Restricted words', 'buddycommunity' ),
			__( 'Restricted words', 'buddycommunity' ),
			'manage_options',
			'bc-words',
			[ $this, 'render_words_page' ]
		);
	}

	public function render_words_page(): void {
		$view = sanitize_key( $_GET['view'] ?? 'terms' ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended

		require BC_PLUGIN_DIR . 'admin/views/moderation-words.php';
	}

	private function words_url( string $view = 'terms' ): string {
		return add_query_arg(
			[ 'page' => 'bc-words', 'view' => $view ],
			admin_url( 'admin.php' )
		);
	}

	public function handle_add_term(): void {
		check_admin_referer( 'bc_mod_term' );

		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'Not allowed.', 'buddycommunity' ) );
		}

		$is_allow = ! empty( $_POST['is_allow'] );
		$raw      = sanitize_text_field( wp_unslash( (string) ( $_POST['term'] ?? '' ) ) );

		$this->terms->add(
			$raw,
			sanitize_key( (string) ( $_POST['severity'] ?? WordFilter::BLOCK ) ),
			$is_allow,
			sanitize_key( (string) ( $_POST['match_type'] ?? 'word' ) )
		);

		wp_safe_redirect( $this->words_url( $is_allow ? 'allow' : 'terms' ) );
		exit;
	}

	public function handle_remove_term(): void {
		check_admin_referer( 'bc_mod_term' );

		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'Not allowed.', 'buddycommunity' ) );
		}

		$this->terms->remove( absint( $_POST['id'] ?? 0 ) );

		wp_safe_redirect( $this->words_url( sanitize_key( (string) ( $_POST['view'] ?? 'terms' ) ) ) );
		exit;
	}

	/**
	 * Bulk import, one term per line.
	 *
	 * Exists because the realistic way an administrator populates this is by
	 * pasting a list they already have, not by typing two hundred words into a
	 * single-entry form.
	 */
	public function handle_import_terms(): void {
		check_admin_referer( 'bc_mod_term' );

		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'Not allowed.', 'buddycommunity' ) );
		}

		$is_allow = ! empty( $_POST['is_allow'] );
		$severity = sanitize_key( (string) ( $_POST['severity'] ?? WordFilter::BLOCK ) );
		$blob     = (string) wp_unslash( $_POST['terms'] ?? '' );

		foreach ( preg_split( '/\R/u', $blob ) ?: [] as $line ) {
			$line = sanitize_text_field( trim( $line ) );

			if ( '' !== $line ) {
				$this->terms->add( $line, $severity, $is_allow );
			}
		}

		wp_safe_redirect( $this->words_url( $is_allow ? 'allow' : 'terms' ) );
		exit;
	}

	/**
	 * "What would happen to this text?"
	 *
	 * Without it an administrator has no way to check a rule short of posting
	 * as a member and seeing whether they are refused — and no way at all to
	 * find out *why* something was allowed through.
	 */
	public function ajax_test_text(): void {
		check_ajax_referer( 'bc_mod_test', 'nonce' );

		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( [ 'message' => __( 'Not allowed.', 'buddycommunity' ) ], 403 );
		}

		$text   = (string) wp_unslash( $_POST['text'] ?? '' );
		$result = $this->filter->inspect( $text );

		if ( ! $result['matched'] ) {
			wp_send_json_success( [
				'action'  => 'allowed',
				'message' => __( 'Allowed — nothing in this text matches the list.', 'buddycommunity' ),
			] );
		}

		$labels = [
			WordFilter::BLOCK => __( 'Blocked — the member could not post this.', 'buddycommunity' ),
			WordFilter::WARN  => __( 'Warned — the member is asked to revise, and may confirm.', 'buddycommunity' ),
			WordFilter::FLAG  => __( 'Flagged — published, and sent for review.', 'buddycommunity' ),
		];

		wp_send_json_success( [
			'action'   => $result['severity'],
			'message'  => $labels[ $result['severity'] ] ?? '',
			'rule'     => $result['term_id'],
			'excerpt'  => $result['excerpt'],
		] );
	}

	public function register_admin_menu(): void {
		$pending_count = $this->repository->count_pending_reports();
		$badge         = $pending_count > 0
			? sprintf( ' <span class="awaiting-mod">%d</span>', $pending_count )
			: '';

		add_submenu_page(
			'buddycommunity',
			__( 'Reports', 'buddycommunity' ),
			__( 'Reports', 'buddycommunity' ) . $badge,
			'manage_options',
			'bc-reports',
			[ $this, 'render_admin_queue' ]
		);
	}

	public function render_admin_queue(): void {
		bc_get_template( 'admin/moderation-queue.php', [
			'reports' => $this->repository->get_reports( [ 'status' => 'pending', 'per_page' => 50 ] ),
		] );
	}

	public function ajax_resolve_report(): void {
		check_ajax_referer( 'bc_moderation_nonce', 'nonce' );
		if ( ! current_user_can( 'manage_options' ) ) wp_send_json_error( [], 403 );
		$this->repository->resolve_report( (int) $_POST['report_id'], get_current_user_id(), 'resolved' );
		wp_send_json_success();
	}

	public function ajax_dismiss_report(): void {
		check_ajax_referer( 'bc_moderation_nonce', 'nonce' );
		if ( ! current_user_can( 'manage_options' ) ) wp_send_json_error( [], 403 );
		$this->repository->resolve_report( (int) $_POST['report_id'], get_current_user_id(), 'dismissed' );
		wp_send_json_success();
	}

	// -------------------------------------------------------------------------
	// Permissions + helpers
	// -------------------------------------------------------------------------

	public function rest_require_login(): bool|\WP_Error {
		if ( ! is_user_logged_in() ) return new \WP_Error( 'bc_not_logged_in', __( 'You must be logged in.', 'buddycommunity' ), [ 'status' => 401 ] );
		return true;
	}

	public function rest_require_moderator(): bool|\WP_Error {
		if ( ! current_user_can( 'manage_options' ) ) return new \WP_Error( 'bc_forbidden', __( 'Access denied.', 'buddycommunity' ), [ 'status' => 403 ] );
		return true;
	}

	private function delete_reported_content( object $report ): void {
		global $wpdb;
		if ( 'activity' === $report->object_type ) {
			$table = $wpdb->prefix . 'bc_activities';
			$wpdb->update( $table, [ 'deleted_at' => current_time( 'mysql', true ) ], [ 'id' => (int) $report->object_id ], [ '%s' ], [ '%d' ] );
		} elseif ( 'comment' === $report->object_type ) {
			$table = $wpdb->prefix . 'bc_comments';
			$wpdb->update( $table, [ 'deleted_at' => current_time( 'mysql', true ) ], [ 'id' => (int) $report->object_id ], [ '%s' ], [ '%d' ] );
		}
	}

	private function format_report( object $r ): array {
		$reporter = get_userdata( (int) $r->reporter_id );
		return [
			'id'          => (int) $r->id,
			'reporter'    => $reporter ? $reporter->display_name : '',
			'object_type' => $r->object_type,
			'object_id'   => (int) $r->object_id,
			'reason'      => $r->reason,
			'details'     => $r->details,
			'status'      => $r->status,
			'created_at'  => $r->created_at,
		];
	}
}
