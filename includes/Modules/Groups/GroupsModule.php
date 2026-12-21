<?php
/**
 * Groups Module — community groups with roles, feeds, and member management.
 *
 * @package BandhanCommunity\Modules\Groups
 */

declare( strict_types=1 );

namespace BandhanCommunity\Modules\Groups;

use BandhanCommunity\Core\Loader;
use BandhanCommunity\Core\Module;
use BandhanCommunity\Core\Plugin;

class GroupsModule implements Module {

	private GroupRepository $repository;

	public function __construct( private readonly Plugin $plugin ) {
		$this->repository = new GroupRepository();
	}

	public function get_id(): string {
		return 'groups';
	}

	public function register( Loader $loader ): void {
		$loader->add_action( 'init', $this, 'add_rewrite_rules' );
		$loader->add_filter( 'query_vars', $this, 'add_query_vars', 10, 1 );
		$loader->add_action( 'template_include', $this, 'load_group_template', 10, 1 );


		// Group image uploads (admin only).
		$loader->add_action( 'wp_ajax_bndc_upload_group_avatar',  $this, 'ajax_upload_group_avatar' );
		$loader->add_action( 'wp_ajax_bndc_upload_group_cover',   $this, 'ajax_upload_group_cover' );
		$loader->add_action( 'wp_ajax_bndc_remove_group_avatar',  $this, 'ajax_remove_group_avatar' );
		$loader->add_action( 'wp_ajax_bndc_remove_group_cover',   $this, 'ajax_remove_group_cover' );

		add_shortcode( 'bndc_groups', [ $this, 'render_shortcode' ] );
	}

	public function register_rest_routes(): void {
		register_rest_route( BNDC_REST_NS, '/groups', [
			[
				'methods'             => \WP_REST_Server::READABLE,
				'callback'            => [ $this, 'rest_list_groups' ],
				'permission_callback' => 'bndc_rest_public_permission',
				'args'                => [
					'per_page'  => [ 'default' => 20, 'sanitize_callback' => 'absint' ],
					'cursor'    => [ 'default' => 0,  'sanitize_callback' => 'absint' ],
					'search'    => [ 'default' => '',  'sanitize_callback' => 'sanitize_text_field' ],
					'filter'    => [ 'default' => 'all', 'sanitize_callback' => 'sanitize_key' ],
					'type_id'   => [ 'default' => 0,  'sanitize_callback' => 'absint' ],
				],
			],
			[
				'methods'             => \WP_REST_Server::CREATABLE,
				'callback'            => [ $this, 'rest_create_group' ],
				'permission_callback' => [ $this, 'rest_require_login' ],
			],
		] );

		register_rest_route( BNDC_REST_NS, '/groups/(?P<id>\d+)', [
			[
				'methods'             => \WP_REST_Server::READABLE,
				'callback'            => [ $this, 'rest_get_group' ],
				'permission_callback' => 'bndc_rest_public_permission',
			],
			[
				'methods'             => \WP_REST_Server::EDITABLE,
				'callback'            => [ $this, 'rest_update_group' ],
				'permission_callback' => [ $this, 'rest_can_manage_group' ],
			],
			[
				'methods'             => \WP_REST_Server::DELETABLE,
				'callback'            => [ $this, 'rest_delete_group' ],
				'permission_callback' => [ $this, 'rest_can_admin_group' ],
			],
		] );

		register_rest_route( BNDC_REST_NS, '/groups/(?P<id>\d+)/members', [
			[
				'methods'             => \WP_REST_Server::READABLE,
				'callback'            => [ $this, 'rest_list_members' ],
				'permission_callback' => 'bndc_rest_public_permission',
			],
			[
				'methods'             => \WP_REST_Server::CREATABLE,
				'callback'            => [ $this, 'rest_join_group' ],
				'permission_callback' => [ $this, 'rest_require_login' ],
			],
		] );

		// Mute / unmute a group (hide its posts from the viewer's MAIN feed
		// only — see bndc_mute_group()).
		register_rest_route( BNDC_REST_NS, '/groups/(?P<id>\d+)/mute', [
			[
				'methods'             => \WP_REST_Server::CREATABLE,
				'callback'            => [ $this, 'rest_mute_group' ],
				'permission_callback' => [ $this, 'rest_require_login' ],
			],
			[
				'methods'             => \WP_REST_Server::DELETABLE,
				'callback'            => [ $this, 'rest_unmute_group' ],
				'permission_callback' => [ $this, 'rest_require_login' ],
			],
		] );

		register_rest_route( BNDC_REST_NS, '/groups/(?P<id>\d+)/members/(?P<user_id>\d+)', [
			[
				'methods'             => \WP_REST_Server::DELETABLE,
				'callback'            => [ $this, 'rest_leave_group' ],
				'permission_callback' => [ $this, 'rest_require_login' ],
			],
		] );

		// Change a member's role (group admin only).
		register_rest_route( BNDC_REST_NS, '/groups/(?P<id>\d+)/members/(?P<user_id>\d+)/role', [
			[
				'methods'             => \WP_REST_Server::CREATABLE,
				'callback'            => [ $this, 'rest_update_member_role' ],
				'permission_callback' => [ $this, 'rest_can_manage_group' ],
			],
		] );

		// List groups a specific user belongs to (used by the profile Groups tab).
		register_rest_route( BNDC_REST_NS, '/users/(?P<id>\d+)/groups', [
			[
				'methods'             => \WP_REST_Server::READABLE,
				'callback'            => [ $this, 'rest_user_groups' ],
				'permission_callback' => 'bndc_rest_public_permission',
				'args'                => [
					'per_page' => [ 'default' => 20, 'sanitize_callback' => 'absint' ],
					'cursor'   => [ 'default' => 0,  'sanitize_callback' => 'absint' ],
				],
			],
		] );

		// Invites: list pending, send, and search invitable users (admin/mod).
		register_rest_route( BNDC_REST_NS, '/groups/(?P<id>\d+)/invites', [
			[
				'methods'             => \WP_REST_Server::READABLE,
				'callback'            => [ $this, 'rest_list_invites' ],
				'permission_callback' => [ $this, 'rest_can_manage_group' ],
			],
			[
				'methods'             => \WP_REST_Server::CREATABLE,
				'callback'            => [ $this, 'rest_invite_member' ],
				'permission_callback' => [ $this, 'rest_can_manage_group' ],
			],
		] );

		register_rest_route( BNDC_REST_NS, '/groups/(?P<id>\d+)/invite-candidates', [
			[
				'methods'             => \WP_REST_Server::READABLE,
				'callback'            => [ $this, 'rest_invite_candidates' ],
				'permission_callback' => [ $this, 'rest_can_manage_group' ],
				'args'                => [
					'search' => [ 'default' => '', 'sanitize_callback' => 'sanitize_text_field' ],
				],
			],
		] );
	}

	// -------------------------------------------------------------------------
	// REST handlers
	// -------------------------------------------------------------------------

	public function rest_list_groups( \WP_REST_Request $request ): \WP_REST_Response {
		$filter = sanitize_key( $request->get_param( 'filter' ) ?? 'all' );
		$args   = [
			'per_page' => (int) $request->get_param( 'per_page' ),
			'cursor'   => (int) $request->get_param( 'cursor' ),
			'search'   => sanitize_text_field( $request->get_param( 'search' ) ?? '' ),
			'filter'   => in_array( $filter, [ 'all', 'popular', 'newest', 'mine' ], true ) ? $filter : 'all',
			'user_id'  => get_current_user_id(),
		];

		/**
		 * Filter the query args passed to GroupRepository::get_groups().
		 *
		 * Used by GroupTypesModule to inject type_id filtering.
		 *
		 * @since 1.8.0
		 * @param array            $args    Current query args.
		 * @param \WP_REST_Request $request The incoming REST request.
		 */
		$args   = (array) apply_filters( 'bndc_groups_query_args', $args, $request );
		$result = $this->repository->get_groups( $args );

		return rest_ensure_response( [
			'success' => true,
			'data'    => array_map( [ $this, 'format_group' ], $result['items'] ),
			'meta'    => [ 'next_cursor' => $result['next_cursor'] ],
		] );
	}

	/**
	 * GET /users/{id}/groups — groups the specified user belongs to.
	 * Public: hides private/hidden groups if the requester is not a member.
	 */
	public function rest_user_groups( \WP_REST_Request $request ): \WP_REST_Response {
		$profile_uid = (int) $request->get_param( 'id' );
		$args        = [
			'per_page' => (int) $request->get_param( 'per_page' ),
			'cursor'   => (int) $request->get_param( 'cursor' ),
			'search'   => '',
			'filter'   => 'mine',
			'user_id'  => $profile_uid,
		];
		$result = $this->repository->get_groups( $args );

		// The docblock above this method used to promise that private and
		// hidden groups were hidden from anyone who is not a member. Nothing
		// implemented it: filter 'mine' means "groups belonging to $user_id, any
		// visibility", and $user_id here is the profile being *viewed*, not the
		// viewer. So visiting any member's profile listed their private groups.
		//
		// Filtering after the query rather than before keeps this to one change:
		// get_groups()'s 'mine' filter is used by the member's own group list
		// too, where returning every visibility is correct.
		$items = array_values( array_filter(
			$result['items'],
			static fn( $group ): bool => bndc_user_can_view_group( $group )
		) );

		return rest_ensure_response( [
			'success' => true,
			'data'    => array_map( [ $this, 'format_group' ], $items ),
			'meta'    => [ 'next_cursor' => $result['next_cursor'] ],
		] );
	}

	public function rest_create_group( \WP_REST_Request $request ): \WP_REST_Response|\WP_Error {
		$user_id = get_current_user_id();
		$data    = $request->get_json_params();

		$limited = bndc_rate_limit( 'group_create', 5, HOUR_IN_SECONDS );
		if ( is_wp_error( $limited ) ) {
			return $limited;
		}

		$name = sanitize_text_field( $data['name'] ?? '' );
		if ( function_exists( 'mb_substr' ) ) {
			$name = mb_substr( $name, 0, 190 );
		}
		if ( empty( $name ) ) {
			return new \WP_Error( 'bndc_invalid', __( 'Group name is required.', 'bandhan-community' ), [ 'status' => 400 ] );
		}

		// Optional per-member group limit. The admin setting 0 (the default)
		// means unlimited. Add-ons (e.g. a membership plan) can override the
		// value with the filters below; there 0 means "no groups allowed".
		$setting = (int) get_option( 'bndc_group_limit_per_member', 0 );
		$limit   = $setting > 0 ? $setting : PHP_INT_MAX;

		/**
		 * Filter the maximum number of groups a member may create (PHP_INT_MAX = unlimited).
		 *
		 * @since 1.0.0
		 * @param int $limit   Group limit.
		 * @param int $user_id The member creating the group.
		 */
		$limit = (int) apply_filters( 'bndc_group_limit', $limit, $user_id );

		// Backwards-compatible alias used by existing add-ons.
		$limit = (int) apply_filters( 'bndc_group_limit_per_member', $limit, $user_id );

		if ( $limit < PHP_INT_MAX && $this->repository->count_user_groups( $user_id ) >= $limit ) {
			return new \WP_Error(
				'bndc_group_limit',
				sprintf(
					/* translators: %d = group limit */
					__( 'You can create up to %d groups.', 'bandhan-community' ),
					$limit
				),
				[ 'status' => 403 ]
			);
		}

		$slug       = $this->repository->unique_slug( sanitize_title( $name ) );
		$group_data = [
			'creator_id'  => $user_id,
			'name'        => $name,
			'slug'        => $slug,
			'description' => sanitize_textarea_field( $data['description'] ?? '' ),
			'visibility'  => in_array( $data['visibility'] ?? 'public', [ 'public', 'private', 'hidden' ], true )
				? $data['visibility'] : 'public',
		];

		// Optional group type (Pro: validated by GroupTypesModule via filter).
		if ( array_key_exists( 'type_id', $data ) ) {
			$group_data['type_id'] = $data['type_id'] === null ? null : absint( $data['type_id'] );
		}

		/**
		 * Filter group data before the group is created.
		 *
		 * @since 1.8.0
		 * @param array $group_data Group fields to be inserted.
		 * @param int   $user_id    Creator user ID.
		 */
		$group_data = (array) apply_filters( 'bndc_group_create_data', $group_data, $user_id );

		$group_id = $this->repository->create_group( $group_data );
		if ( ! $group_id ) {
			return new \WP_Error( 'bndc_failed', __( 'Failed to create group.', 'bandhan-community' ), [ 'status' => 500 ] );
		}

		// Creator becomes admin automatically.
		$this->repository->add_member( $group_id, $user_id, 'admin' );

		/**
		 * Fires after a group is created.
		 *
		 * @since 1.0.0
		 * @param int   $group_id    New group ID.
		 * @param int   $creator_id  Creator user ID.
		 * @param array $group_data  Group data array.
		 */
		do_action( 'bndc_group_created', $group_id, $user_id, $group_data );

		$group = $this->repository->get_group( $group_id );

		return rest_ensure_response( [
			'success' => true,
			'data'    => $this->format_group( $group ),
		] );
	}

	public function rest_get_group( \WP_REST_Request $request ): \WP_REST_Response|\WP_Error {
		$group = $this->repository->get_group( (int) $request->get_param( 'id' ) );
		if ( ! $group ) {
			return new \WP_Error( 'bndc_not_found', __( 'Group not found.', 'bandhan-community' ), [ 'status' => 404 ] );
		}

		// The directory has always excluded private and hidden groups; this
		// by-id path did not, so both were readable in full — name, description,
		// member count — by any guest who tried sequential ids. A hidden group
		// that is one URL away from being read is not hidden.
		if ( ! bndc_user_can_view_group( $group ) ) {
			return bndc_forbidden_error( 'bndc_not_found', __( 'Group not found.', 'bandhan-community' ) );
		}

		return rest_ensure_response( [ 'success' => true, 'data' => $this->format_group( $group ) ] );
	}

	public function rest_update_group( \WP_REST_Request $request ): \WP_REST_Response|\WP_Error {
		$group_id = (int) $request->get_param( 'id' );
		$data     = $request->get_json_params();

		$update = [];
		if ( isset( $data['name'] ) )        $update['name']        = sanitize_text_field( $data['name'] );
		if ( isset( $data['description'] ) ) $update['description'] = sanitize_textarea_field( $data['description'] );
		if ( isset( $data['visibility'] ) && in_array( $data['visibility'], [ 'public', 'private', 'hidden' ], true ) ) {
			$update['visibility'] = $data['visibility'];
		}

		// Visibility and group type are group-admin decisions; a moderator may
		// only edit the name and description.
		if ( 'admin' !== $this->repository->get_member_role( $group_id, get_current_user_id() ) && ! current_user_can( 'manage_options' ) ) {
			unset( $update['visibility'], $data['type_id'] );
		}

		// Allow clearing or changing the group type (Pro: validated by GroupTypesModule via filter).
		if ( array_key_exists( 'type_id', $data ) ) {
			$update['type_id'] = $data['type_id'] === null ? null : absint( $data['type_id'] );
		}

		/**
		 * Filter group update data before it is persisted.
		 *
		 * @since 1.8.0
		 * @param array $update   Fields to update.
		 * @param int   $group_id The group being updated.
		 */
		$update = (array) apply_filters( 'bndc_group_update_data', $update, $group_id );

		$this->repository->update_group( $group_id, $update );

		/**
		 * Fires after a group is updated.
		 *
		 * @since 1.0.0
		 * @param int   $group_id  The group ID.
		 * @param array $data      Updated fields.
		 */
		do_action( 'bndc_group_updated', $group_id, $update );

		return rest_ensure_response( [ 'success' => true ] );
	}

	public function rest_delete_group( \WP_REST_Request $request ): \WP_REST_Response {
		$group_id = (int) $request->get_param( 'id' );
		$this->repository->delete_group( $group_id );

		/**
		 * Fires after a group is deleted.
		 *
		 * @since 1.0.0
		 * @param int $group_id The deleted group ID.
		 */
		do_action( 'bndc_group_deleted', $group_id );

		return rest_ensure_response( [ 'success' => true ] );
	}

	public function rest_list_members( \WP_REST_Request $request ): \WP_REST_Response {
		$group_id = (int) $request->get_param( 'id' );

		// Same gate as the group itself. A private group whose membership list
		// is public tells an outsider exactly who is in it, which is most of
		// what the privacy setting was meant to protect.
		if ( ! bndc_user_can_view_group( $group_id ) ) {
			return rest_ensure_response( [ 'success' => true, 'data' => [] ] );
		}

		$members  = $this->repository->get_members( $group_id );

		// Blocked users (either direction) are hidden from each other
		// everywhere — including shared groups' member lists. Same rule the
		// members directory applies (see SearchModule::search_members()).
		$blocked = bndc_get_blocked_pair_ids( get_current_user_id() );
		if ( $blocked ) {
			$members = array_values( array_filter(
				$members,
				static fn( $m ) => ! in_array( (int) ( $m->user_id ?? $m['user_id'] ?? 0 ), $blocked, true )
			) );
		}

		return rest_ensure_response( [ 'success' => true, 'data' => $members ] );
	}

	public function rest_mute_group( \WP_REST_Request $request ): \WP_REST_Response|\WP_Error {
		$group_id = (int) $request->get_param( 'id' );
		if ( ! $this->repository->get_group( $group_id ) || ! bndc_user_can_view_group( $group_id ) ) {
			return new \WP_Error( 'bndc_not_found', __( 'Group not found.', 'bandhan-community' ), [ 'status' => 404 ] );
		}

		bndc_mute_group( get_current_user_id(), $group_id );

		return rest_ensure_response( [ 'success' => true, 'message' => __( 'Group muted. Its posts will no longer appear in your main feed.', 'bandhan-community' ) ] );
	}

	public function rest_unmute_group( \WP_REST_Request $request ): \WP_REST_Response {
		bndc_unmute_group( get_current_user_id(), (int) $request->get_param( 'id' ) );
		return rest_ensure_response( [ 'success' => true, 'message' => __( 'Group unmuted.', 'bandhan-community' ) ] );
	}

	public function rest_join_group( \WP_REST_Request $request ): \WP_REST_Response|\WP_Error {
		$group_id = (int) $request->get_param( 'id' );
		$user_id  = get_current_user_id();
		$group    = $this->repository->get_group( $group_id );

		if ( ! $group ) {
			return new \WP_Error( 'bndc_not_found', __( 'Group not found.', 'bandhan-community' ), [ 'status' => 404 ] );
		}

		$can_join = ! $this->repository->is_member( $group_id, $user_id );

		// Private and hidden groups are invite-only (that's the whole point of
		// not listing them in the directory — see GroupRepository::get_groups()).
		// Without this check, anyone who obtains the group ID or URL could
		// self-join instantly, bypassing the invite requirement entirely.
		$is_gated = $can_join && in_array( $group->visibility ?? 'public', [ 'private', 'hidden' ], true );
		if ( $is_gated ) {
			$can_join = $this->repository->is_invited( $group_id, $user_id );
		}

		/**
		 * Filter whether a user can join a group.
		 *
		 * @since 1.0.0
		 * @param bool $can_join Whether joining is allowed.
		 * @param int  $user_id  The user ID.
		 * @param int  $group_id The group ID.
		 */
		$can_join = (bool) apply_filters( 'bndc_user_can_join_group', $can_join, $user_id, $group_id );

		if ( ! $can_join ) {
			$message = $is_gated
				? __( 'This group is invite-only. Ask a group admin to invite you.', 'bandhan-community' )
				: __( 'You cannot join this group.', 'bandhan-community' );
			return new \WP_Error( 'bndc_forbidden', $message, [ 'status' => 403 ] );
		}

		$this->repository->add_member( $group_id, $user_id, 'member' );

		/**
		 * Fires when a user joins a group.
		 *
		 * @since 1.0.0
		 * @param int    $user_id  The user ID.
		 * @param int    $group_id The group ID.
		 * @param string $role     Assigned role.
		 */
		do_action( 'bndc_member_joined_group', $user_id, $group_id, 'member' );

		return rest_ensure_response( [ 'success' => true ] );
	}

	public function rest_leave_group( \WP_REST_Request $request ): \WP_REST_Response|\WP_Error {
		$group_id = (int) $request->get_param( 'id' );
		$current  = get_current_user_id();
		$target   = (int) $request->get_param( 'user_id' );

		// When removing someone else, the caller must be a group admin/moderator.
		if ( $target && $target !== $current ) {
			$role = $this->repository->get_member_role( $group_id, $current );
			if ( ! in_array( $role, [ 'admin', 'moderator' ], true ) && ! current_user_can( 'manage_options' ) ) {
				return new \WP_Error( 'bndc_forbidden', __( 'You cannot remove members from this group.', 'bandhan-community' ), [ 'status' => 403 ] );
			}
			if ( $this->repository->get_member_role( $group_id, $target ) === 'admin' ) {
				return new \WP_Error( 'bndc_forbidden', __( 'The group owner cannot be removed.', 'bandhan-community' ), [ 'status' => 403 ] );
			}
			// A moderator can remove ordinary members only, not fellow moderators.
			if ( 'moderator' === $role && 'moderator' === $this->repository->get_member_role( $group_id, $target ) && ! current_user_can( 'manage_options' ) ) {
				return new \WP_Error( 'bndc_forbidden', __( 'Only a group admin can remove a moderator.', 'bandhan-community' ), [ 'status' => 403 ] );
			}

			$this->repository->remove_member( $group_id, $target );
			do_action( 'bndc_member_removed_from_group', $target, $group_id, $current );

			return rest_ensure_response( [ 'success' => true ] );
		}

		// Otherwise, the current user is leaving themselves.
		if ( $this->repository->get_member_role( $group_id, $current ) === 'admin' ) {
			return new \WP_Error( 'bndc_forbidden', __( 'Admins must transfer ownership before leaving.', 'bandhan-community' ), [ 'status' => 403 ] );
		}

		$this->repository->remove_member( $group_id, $current );

		/**
		 * Fires when a user leaves a group.
		 *
		 * @since 1.0.0
		 * @param int $user_id  The user ID.
		 * @param int $group_id The group ID.
		 */
		do_action( 'bndc_member_left_group', $current, $group_id );

		return rest_ensure_response( [ 'success' => true ] );
	}

	/**
	 * Change a member's role (admin / moderator / member). Group admins only.
	 */
	public function rest_update_member_role( \WP_REST_Request $request ): \WP_REST_Response|\WP_Error {
		$group_id = (int) $request->get_param( 'id' );
		$user_id  = (int) $request->get_param( 'user_id' );
		$role     = sanitize_key( (string) ( $request->get_json_params()['role'] ?? '' ) );

		if ( ! in_array( $role, [ 'admin', 'moderator', 'member' ], true ) ) {
			return new \WP_Error( 'bndc_invalid', __( 'Invalid role.', 'bandhan-community' ), [ 'status' => 400 ] );
		}
		// Only a group admin (or a site administrator) may change roles; a
		// moderator must not be able to promote anyone to admin.
		if ( 'admin' !== $this->repository->get_member_role( $group_id, get_current_user_id() ) && ! current_user_can( 'manage_options' ) ) {
			return new \WP_Error( 'bndc_forbidden', __( 'Only group admins can change member roles.', 'bandhan-community' ), [ 'status' => 403 ] );
		}
		if ( ! $this->repository->is_member( $group_id, $user_id ) ) {
			return new \WP_Error( 'bndc_not_found', __( 'That user is not a member of this group.', 'bandhan-community' ), [ 'status' => 404 ] );
		}

		$this->repository->update_member_role( $group_id, $user_id, $role );
		do_action( 'bndc_group_member_role_changed', $group_id, $user_id, $role );

		return rest_ensure_response( [ 'success' => true ] );
	}

	/**
	 * List pending invites for a group.
	 */
	public function rest_list_invites( \WP_REST_Request $request ): \WP_REST_Response {
		$group_id = (int) $request->get_param( 'id' );
		return rest_ensure_response( [ 'success' => true, 'data' => $this->repository->get_invites( $group_id ) ] );
	}

	/**
	 * Invite a user to the group (creates a pending invite + notification).
	 */
	public function rest_invite_member( \WP_REST_Request $request ): \WP_REST_Response|\WP_Error {
		$group_id = (int) $request->get_param( 'id' );
		$user_id  = (int) ( $request->get_json_params()['user_id'] ?? 0 );

		if ( ! $user_id || ! get_userdata( $user_id ) ) {
			return new \WP_Error( 'bndc_invalid', __( 'Please choose a valid member to invite.', 'bandhan-community' ), [ 'status' => 400 ] );
		}
		if ( $user_id === get_current_user_id() ) {
			return new \WP_Error( 'bndc_invalid', __( 'You cannot invite yourself.', 'bandhan-community' ), [ 'status' => 400 ] );
		}
		if ( $this->repository->is_member( $group_id, $user_id ) ) {
			return new \WP_Error( 'bndc_conflict', __( 'That user is already a member.', 'bandhan-community' ), [ 'status' => 409 ] );
		}
		if ( ! $this->repository->get_group( $group_id ) ) {
			return new \WP_Error( 'bndc_not_found', __( 'Group not found.', 'bandhan-community' ), [ 'status' => 404 ] );
		}

		// Do not let someone invite a member who blocked them (or whom they blocked).
		if ( class_exists( \BandhanCommunity\Modules\Friends\FriendRepository::class ) ) {
			$friends = new \BandhanCommunity\Modules\Friends\FriendRepository();
			if ( $friends->is_blocked( $user_id, get_current_user_id() ) || $friends->is_blocked( get_current_user_id(), $user_id ) ) {
				return new \WP_Error( 'bndc_forbidden', __( 'You cannot invite this member.', 'bandhan-community' ), [ 'status' => 403 ] );
			}
		}

		$this->repository->invite_member( $group_id, $user_id );

		// Notify the invitee, if the Notifications module is available.
		if ( class_exists( \BandhanCommunity\Modules\Notifications\NotificationRepository::class ) ) {
			( new \BandhanCommunity\Modules\Notifications\NotificationRepository() )->create( [
				'user_id'     => $user_id,
				'type'        => 'group_invite',
				'actor_id'    => get_current_user_id(),
				'object_type' => 'group',
				'object_id'   => $group_id,
			] );
		}

		/**
		 * Fires after a user is invited to a group.
		 *
		 * @since 1.7.0
		 * @param int $group_id The group ID.
		 * @param int $user_id  The invited user ID.
		 * @param int $actor_id The inviter user ID.
		 */
		do_action( 'bndc_group_member_invited', $group_id, $user_id, get_current_user_id() );

		return rest_ensure_response( [ 'success' => true ] );
	}

	/**
	 * Search users who can be invited (not already members or invited).
	 */
	public function rest_invite_candidates( \WP_REST_Request $request ): \WP_REST_Response {
		$group_id = (int) $request->get_param( 'id' );
		$search   = sanitize_text_field( (string) $request->get_param( 'search' ) );

		$users = get_users( [
			'number'         => 10,
			'search'         => $search ? '*' . $search . '*' : '',
			'search_columns' => [ 'user_login', 'user_nicename', 'display_name' ],
			'orderby'        => 'display_name',
			'fields'         => [ 'ID', 'display_name', 'user_login' ],
		] );

		$current_user_id = get_current_user_id();

		$data = [];
		foreach ( $users as $u ) {
			$uid = (int) $u->ID;
			if ( $uid === $current_user_id ) {
				continue; // You cannot invite yourself.
			}
			if ( $this->repository->is_member( $group_id, $uid ) || $this->repository->is_invited( $group_id, $uid ) ) {
				continue;
			}
			$data[] = [
				'user_id'    => $uid,
				'name'       => $u->display_name,
				'username'   => $u->user_login,
				'avatar_url' => get_avatar_url( $uid, [ 'size' => 40 ] ),
			];
		}

		return rest_ensure_response( [ 'success' => true, 'data' => $data ] );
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

	/**
	 * Editing or deleting the group itself is for group admins only
	 * (moderators keep member / invite management via rest_can_manage_group).
	 */
	public function rest_can_admin_group( \WP_REST_Request $request ): bool|\WP_Error {
		if ( ! is_user_logged_in() ) {
			return new \WP_Error( 'bndc_not_logged_in', __( 'You must be logged in.', 'bandhan-community' ), [ 'status' => 401 ] );
		}

		$role = $this->repository->get_member_role( (int) $request->get_param( 'id' ), get_current_user_id() );

		if ( 'admin' !== $role && ! current_user_can( 'manage_options' ) ) {
			return new \WP_Error( 'bndc_forbidden', __( 'Only group admins can do this.', 'bandhan-community' ), [ 'status' => 403 ] );
		}

		return true;
	}

	public function rest_can_manage_group( \WP_REST_Request $request ): bool|\WP_Error {
		if ( ! is_user_logged_in() ) {
			return new \WP_Error( 'bndc_not_logged_in', __( 'You must be logged in.', 'bandhan-community' ), [ 'status' => 401 ] );
		}

		$group_id = (int) $request->get_param( 'id' );
		$user_id  = get_current_user_id();
		$role     = $this->repository->get_member_role( $group_id, $user_id );

		if ( ! in_array( $role, [ 'admin', 'moderator' ], true ) && ! current_user_can( 'manage_options' ) ) {
			return new \WP_Error( 'bndc_forbidden', __( 'You do not have permission to manage this group.', 'bandhan-community' ), [ 'status' => 403 ] );
		}

		return true;
	}

	// -------------------------------------------------------------------------
	// Helpers
	// -------------------------------------------------------------------------

	private function format_group( object $group ): array {
		$user_id = get_current_user_id();
		$data    = [
			'id'           => (int) $group->id,
			'name'         => $group->name,
			'slug'         => $group->slug,
			'description'  => $group->description,
			'visibility'   => $group->visibility,
			'type_id'      => $group->type_id ? (int) $group->type_id : null,
			'creator_id'   => (int) ( $group->creator_id ?? 0 ),
			'member_count' => (int) $group->member_count,
			'post_count'   => (int) ( $group->post_count ?? 0 ),
			'avatar_url'   => $group->avatar_url ?? '',
			'cover_url'    => $group->cover_url ?? '',
			'created_at'   => $group->created_at,
			'is_member'    => $user_id ? $this->repository->is_member( (int) $group->id, $user_id ) : false,
			// Only meaningful for private/hidden groups, but harmless to include
			// for all — lets the frontend show "Invite only" instead of a "Join"
			// button that would just 403 (see rest_join_group's matching gate).
			'is_invited'   => $user_id ? $this->repository->is_invited( (int) $group->id, $user_id ) : false,
		];

		/**
		 * Filter the formatted group array before it is returned in REST responses.
		 *
		 * Used by GroupTypesModule to inject the full type object.
		 *
		 * @since 1.8.0
		 * @param array  $data  The formatted group array.
		 * @param object $group Raw group row from the database.
		 */
		return (array) apply_filters( 'bndc_format_group', $data, $group );
	}

	// -------------------------------------------------------------------------
	// Rewrite rules
	// -------------------------------------------------------------------------

	public function add_rewrite_rules(): void {
		add_rewrite_rule( '^groups/([^/]+)/?$', 'index.php?bndc_group=$matches[1]', 'top' );
		add_rewrite_rule( '^groups/([^/]+)/([^/]+)/?$', 'index.php?bndc_group=$matches[1]&bndc_group_tab=$matches[2]', 'top' );
	}

	public function add_query_vars( array $vars ): array {
		$vars[] = 'bndc_group';
		$vars[] = 'bndc_group_tab';
		return $vars;
	}

	public function load_group_template( string $template ): string {
		if ( ! get_query_var( 'bndc_group' ) ) return $template;
		$custom = locate_template( 'bandhan-community/groups/single-page.php' );
		if ( $custom ) return $custom;
		$plugin = BNDC_PLUGIN_DIR . 'public/views/groups/single-page.php';
		return file_exists( $plugin ) ? $plugin : $template;
	}

	// -------------------------------------------------------------------------
	// AJAX
	// -------------------------------------------------------------------------

	public function ajax_create_group(): void {
		check_ajax_referer( 'bndc_groups_nonce', 'nonce' );
		if ( ! is_user_logged_in() ) wp_send_json_error( [], 401 );
		wp_send_json_success( [ 'message' => __( 'Use REST API /groups endpoint.', 'bandhan-community' ) ] );
	}

	public function ajax_join_group(): void {
		check_ajax_referer( 'bndc_groups_nonce', 'nonce' );
		if ( ! is_user_logged_in() ) {
			wp_send_json_error( [ 'message' => __( 'Not logged in.', 'bandhan-community' ) ], 401 );
		}
		$group_id = absint( wp_unslash( $_POST['group_id'] ?? 0 ) ); // phpcs:ignore WordPress.Security.NonceVerification
		if ( ! $group_id ) wp_send_json_error( [ 'message' => __( 'Invalid group.', 'bandhan-community' ) ] );
		$user_id = get_current_user_id();
		if ( $this->repository->is_member( $group_id, $user_id ) ) {
			wp_send_json_error( [ 'message' => __( 'Already a member.', 'bandhan-community' ) ] );
		}
		$this->repository->add_member( $group_id, $user_id, 'member' );
		do_action( 'bndc_member_joined_group', $user_id, $group_id, 'member' );
		wp_send_json_success( [ 'message' => __( 'Joined!', 'bandhan-community' ) ] );
	}

	public function ajax_leave_group(): void {
		check_ajax_referer( 'bndc_groups_nonce', 'nonce' );
		if ( ! is_user_logged_in() ) {
			wp_send_json_error( [ 'message' => __( 'Not logged in.', 'bandhan-community' ) ], 401 );
		}
		$group_id = absint( wp_unslash( $_POST['group_id'] ?? 0 ) ); // phpcs:ignore WordPress.Security.NonceVerification
		if ( ! $group_id ) wp_send_json_error( [ 'message' => __( 'Invalid group.', 'bandhan-community' ) ] );
		$user_id = get_current_user_id();
		if ( $this->repository->get_member_role( $group_id, $user_id ) === 'admin' ) {
			wp_send_json_error( [ 'message' => __( 'Admins cannot leave.', 'bandhan-community' ) ] );
		}
		$this->repository->remove_member( $group_id, $user_id );
		do_action( 'bndc_member_left_group', $user_id, $group_id );
		wp_send_json_success( [ 'message' => __( 'Left group.', 'bandhan-community' ) ] );
	}

	public function render_shortcode( array $atts ): string {
		ob_start();
		bndc_get_template( 'groups/groups.php', [ 'atts' => $atts ] );
		return (string) ob_get_clean();
	}

	// -------------------------------------------------------------------------
	// Group image upload AJAX handlers
	// -------------------------------------------------------------------------

	/** Allowed image MIME types for group uploads. */
	private const IMAGE_TYPES = [ 'image/jpeg', 'image/png', 'image/gif', 'image/webp' ];

	/**
	 * Verify the request is from a logged-in group admin.
	 * Dies with JSON error on failure, returns group_id on success.
	 */
	private function verify_group_admin( string $nonce_action ): int {
		check_ajax_referer( $nonce_action, 'nonce' );

		if ( ! is_user_logged_in() ) {
			wp_send_json_error( [ 'message' => __( 'Not logged in.', 'bandhan-community' ) ], 401 );
		}

		$group_id = absint( wp_unslash( $_POST['group_id'] ?? 0 ) ); // phpcs:ignore WordPress.Security.NonceVerification
		if ( ! $group_id ) {
			wp_send_json_error( [ 'message' => __( 'Invalid group.', 'bandhan-community' ) ] );
		}

		$user_id = get_current_user_id();
		$role    = $this->repository->get_member_role( $group_id, $user_id );

		// Group images (avatar / cover) are a group-admin decision.
		if ( 'admin' !== $role && ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( [ 'message' => __( 'You do not have permission to manage this group.', 'bandhan-community' ) ], 403 );
		}

		return $group_id;
	}

	/**
	 * Upload a group image, replace the old attachment, persist URL in bndc_groups.
	 *
	 * Attachment IDs are stored in WordPress options keyed by group + column so we
	 * can clean up old files without adding extra DB columns.
	 *
	 * @param string $file_key Key in $_FILES ('avatar' or 'cover').
	 * @param string $col      Column in bndc_groups table ('avatar_url' or 'cover_url').
	 * @param int    $group_id
	 * @param int    $max_kb   Maximum upload size in KB.
	 * @return string The new public URL.
	 */
	private function handle_group_image(
		string $file_key,
		string $col,
		int $group_id,
		int $max_kb = 4096
	): string {
		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- nonce verified by verify_group_admin() in the calling handler.
		if ( empty( $_FILES[ $file_key ] ) ) {
			wp_send_json_error( [ 'message' => __( 'No file received.', 'bandhan-community' ) ] );
		}

		$file     = $_FILES[ $file_key ]; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput,WordPress.Security.NonceVerification.Missing -- nonce verified by the caller; the file is validated below.
		$max_size = $max_kb * 1024;

		if ( $file['size'] > $max_size ) {
			wp_send_json_error( [
				'message' => sprintf(
					/* translators: %s = MB limit */
					__( 'File is too large. Maximum size is %s MB.', 'bandhan-community' ),
					number_format( $max_size / 1024 / 1024, 1 )
				),
			] );
		}

		$finfo = new \finfo( FILEINFO_MIME_TYPE );
		if ( ! in_array( $finfo->file( $file['tmp_name'] ), self::IMAGE_TYPES, true ) ) {
			wp_send_json_error( [ 'message' => __( 'Invalid file type. Please upload a JPG, PNG, GIF, or WebP image.', 'bandhan-community' ) ] );
		}

		require_once ABSPATH . 'wp-admin/includes/file.php';
		require_once ABSPATH . 'wp-admin/includes/media.php';
		require_once ABSPATH . 'wp-admin/includes/image.php';

		// Rename the $_FILES key so media_handle_upload() picks it up.
		$_FILES[ $file_key . '_upload' ] = $file;
		$attachment_id                   = media_handle_upload( $file_key . '_upload', 0 );

		if ( is_wp_error( $attachment_id ) ) {
			wp_send_json_error( [ 'message' => $attachment_id->get_error_message() ] );
		}

		// Delete the previous attachment using the option-stored ID.
		$opt_key = "bndc_group_{$group_id}_{$col}_attach";
		$old_id  = (int) get_option( $opt_key, 0 );
		if ( $old_id ) {
			wp_delete_attachment( $old_id, true );
		}
		update_option( $opt_key, $attachment_id, false );

		$url = (string) wp_get_attachment_url( $attachment_id );

		// Persist the URL in the custom bndc_groups table.
		$this->repository->update_group( $group_id, [ $col => $url ] );

		return $url;
	}

	public function ajax_upload_group_avatar(): void {
		$group_id = $this->verify_group_admin( 'bndc_group_image_nonce' );
		$url      = $this->handle_group_image( 'avatar', 'avatar_url', $group_id, 2048 );
		do_action( 'bndc_group_avatar_updated', $group_id, $url );
		wp_send_json_success( [
			'avatar_url' => esc_url( $url ),
			'message'    => __( 'Group photo updated!', 'bandhan-community' ),
		] );
	}

	public function ajax_upload_group_cover(): void {
		$group_id = $this->verify_group_admin( 'bndc_group_image_nonce' );
		$url      = $this->handle_group_image( 'cover', 'cover_url', $group_id, 4096 );
		do_action( 'bndc_group_cover_updated', $group_id, $url );
		wp_send_json_success( [
			'cover_url' => esc_url( $url ),
			'message'   => __( 'Group cover updated!', 'bandhan-community' ),
		] );
	}

	public function ajax_remove_group_avatar(): void {
		$group_id = $this->verify_group_admin( 'bndc_group_image_nonce' );
		$old_id   = (int) get_option( "bndc_group_{$group_id}_avatar_url_attach", 0 );
		if ( $old_id ) wp_delete_attachment( $old_id, true );
		delete_option( "bndc_group_{$group_id}_avatar_url_attach" );
		$this->repository->update_group( $group_id, [ 'avatar_url' => '' ] );
		wp_send_json_success( [ 'message' => __( 'Group photo removed.', 'bandhan-community' ) ] );
	}

	public function ajax_remove_group_cover(): void {
		$group_id = $this->verify_group_admin( 'bndc_group_image_nonce' );
		$old_id   = (int) get_option( "bndc_group_{$group_id}_cover_url_attach", 0 );
		if ( $old_id ) wp_delete_attachment( $old_id, true );
		delete_option( "bndc_group_{$group_id}_cover_url_attach" );
		$this->repository->update_group( $group_id, [ 'cover_url' => '' ] );
		wp_send_json_success( [ 'message' => __( 'Group cover removed.', 'bandhan-community' ) ] );
	}
}
