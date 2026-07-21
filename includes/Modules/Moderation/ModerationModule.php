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

	public function __construct( private readonly Plugin $plugin ) {
		$this->repository = new ModerationRepository();
	}

	public function get_id(): string { return 'moderation'; }

	public function register( Loader $loader ): void {
		// Filter post content before saving.
		$loader->add_filter( 'bc_activity_content', $this, 'filter_profanity', 5, 3 );

		// NOTE: the admin reports queue is registered once by Admin::register_menus
		// (the "Moderation" submenu → admin/views/reports.php). We intentionally do
		// NOT add a second submenu here to avoid a duplicate menu item on the same
		// `bc-reports` slug. Actions go through the REST route PUT /reports/{id}.

		// Legacy AJAX fallbacks (kept for back-compat; the admin UI uses REST).
		$loader->add_action( 'wp_ajax_bc_resolve_report', $this, 'ajax_resolve_report' );
		$loader->add_action( 'wp_ajax_bc_dismiss_report', $this, 'ajax_dismiss_report' );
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

	public function filter_profanity( string $content, int $activity_id, int $user_id ): string {
		if ( ! get_option( 'bc_profanity_filter_enabled', true ) ) return $content;

		$words = (array) get_option( 'bc_profanity_list', [] );
		if ( empty( $words ) ) return $content;

		foreach ( $words as $word ) {
			$word    = trim( sanitize_text_field( $word ) );
			if ( ! $word ) continue;
			$pattern = '/\b' . preg_quote( $word, '/' ) . '\b/iu';
			$replace = str_repeat( '*', mb_strlen( $word ) );
			$content = preg_replace( $pattern, $replace, $content ) ?? $content;
		}

		return $content;
	}

	// -------------------------------------------------------------------------
	// Admin
	// -------------------------------------------------------------------------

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
