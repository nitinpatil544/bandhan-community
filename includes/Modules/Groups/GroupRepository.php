<?php
/**
 * GroupRepository — database access for groups and membership.
 *
 * @package BandhanCommunity\Modules\Groups
 */

declare( strict_types=1 );

namespace BandhanCommunity\Modules\Groups;

defined( 'ABSPATH' ) || exit;

use BandhanCommunity\Database\Repository;

class GroupRepository extends Repository {

	protected function get_table_name(): string {
		return 'bndc_groups';
	}

	// -------------------------------------------------------------------------
	// Group CRUD
	// -------------------------------------------------------------------------

	/**
	 * @param array{creator_id:int,name:string,slug:string,description:string,visibility:string} $data
	 */
	public function create_group( array $data ): int|false {
		return $this->insert( [
			'creator_id'  => (int) $data['creator_id'],
			'name'        => $data['name'],
			'slug'        => $data['slug'],
			'description' => $data['description'] ?? '',
			'visibility'  => $data['visibility'] ?? 'public',
			'status'      => 'active',
		], [ '%d', '%s', '%s', '%s', '%s', '%s' ] );
	}

	public function get_group( int $id ): ?object {
		global $wpdb;
		return $wpdb->get_row( $wpdb->prepare(
			"SELECT * FROM {$this->table} WHERE id = %d AND deleted_at IS NULL LIMIT 1",
			$id
		) );
	}

	public function get_group_by_slug( string $slug ): ?object {
		global $wpdb;
		return $wpdb->get_row( $wpdb->prepare(
			"SELECT * FROM {$this->table} WHERE slug = %s AND deleted_at IS NULL LIMIT 1",
			$slug
		) );
	}

	/** @param array<string,mixed> $data */
	public function update_group( int $id, array $data ): void {
		$this->update( $data, [ 'id' => $id ] );
	}

	public function delete_group( int $id ): void {
		$this->soft_delete( $id );
	}

	/**
	 * @param array{per_page:int,cursor:int,search:string} $args
	 * @return array{items:object[],next_cursor:int|null}
	 */
	public function get_groups( array $args ): array {
		global $wpdb;

		$per_page   = max( 1, min( $args['per_page'] ?? 20, 50 ) );
		$cursor     = (int) ( $args['cursor'] ?? 0 );
		$search     = $args['search'] ?? '';
		$filter     = $args['filter'] ?? 'all';
		$user_id    = (int) ( $args['user_id'] ?? 0 );
		$type_id    = isset( $args['type_id'] ) ? (int) $args['type_id'] : 0;
		$members_t  = $wpdb->prefix . 'bndc_group_members';

		$join   = '';
		$where  = [ "g.status = 'active'", "g.deleted_at IS NULL" ];
		$values = [];

		// 'mine' shows groups the current user is a member of (any visibility).
		if ( $filter === 'mine' && $user_id > 0 ) {
			$join    = "INNER JOIN {$members_t} gm ON gm.group_id = g.id AND gm.user_id = %d AND gm.status = 'active'";
			$values[] = $user_id;
		} else {
			$where[] = "g.visibility = 'public'";
		}

		if ( $cursor > 0 ) {
			$where[]  = 'g.id < %d';
			$values[] = $cursor;
		}

		if ( $search !== '' ) {
			$where[]  = '(g.name LIKE %s OR g.description LIKE %s)';
			$like     = '%' . $wpdb->esc_like( $search ) . '%';
			$values[] = $like;
			$values[] = $like;
		}

		if ( $type_id > 0 ) {
			$where[]  = 'g.type_id = %d';
			$values[] = $type_id;
		}

		$where_sql = implode( ' AND ', $where );
		$limit     = $per_page + 1;
		$values[]  = $limit;

		// Order: popular sorts by member_count DESC, newest/default by id DESC.
		$order = $filter === 'popular' ? 'g.member_count DESC, g.id DESC' : 'g.id DESC';

		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$sql = "SELECT g.* FROM {$this->table} g {$join} WHERE {$where_sql} ORDER BY {$order} LIMIT %d";

		// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
		$sql = $wpdb->prepare( $sql, ...$values );

		// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
		$rows        = $wpdb->get_results( $sql ) ?? [];
		$has_more    = count( $rows ) > $per_page;
		$items       = array_slice( $rows, 0, $per_page );
		$next_cursor = $has_more && $items ? (int) end( $items )->id : null;

		return [ 'items' => $items, 'next_cursor' => $next_cursor ];
	}

	// -------------------------------------------------------------------------
	// Membership
	// -------------------------------------------------------------------------

	public function add_member( int $group_id, int $user_id, string $role = 'member' ): void {
		global $wpdb;
		$table = $wpdb->prefix . 'bndc_group_members';

		$wpdb->replace( $table, [
			'group_id'  => $group_id,
			'user_id'   => $user_id,
			'role'      => $role,
			'status'    => 'active',
			'joined_at' => current_time( 'mysql', true ),
		], [ '%d', '%d', '%s', '%s', '%s' ] );

		// Update denormalized member count.
		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$wpdb->query( $wpdb->prepare(
			"UPDATE {$this->table} SET member_count = (
				SELECT COUNT(*) FROM {$table} WHERE group_id = %d AND status = 'active'
			) WHERE id = %d",
			$group_id,
			$group_id
		) );
	}

	public function remove_member( int $group_id, int $user_id ): void {
		global $wpdb;
		$table = $wpdb->prefix . 'bndc_group_members';

		$wpdb->delete( $table, [
			'group_id' => $group_id,
			'user_id'  => $user_id,
		], [ '%d', '%d' ] );

		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$wpdb->query( $wpdb->prepare(
			"UPDATE {$this->table} SET member_count = GREATEST(member_count - 1, 0) WHERE id = %d",
			$group_id
		) );
	}

	public function is_member( int $group_id, int $user_id ): bool {
		global $wpdb;
		$table = $wpdb->prefix . 'bndc_group_members';

		return (bool) $wpdb->get_var( $wpdb->prepare(
			"SELECT 1 FROM {$table} WHERE group_id = %d AND user_id = %d AND status = 'active' LIMIT 1",
			$group_id,
			$user_id
		) );
	}

	public function get_member_role( int $group_id, int $user_id ): string {
		global $wpdb;
		$table = $wpdb->prefix . 'bndc_group_members';

		$role = $wpdb->get_var( $wpdb->prepare(
			"SELECT role FROM {$table} WHERE group_id = %d AND user_id = %d AND status = 'active' LIMIT 1",
			$group_id,
			$user_id
		) );

		return $role ?? '';
	}

	/**
	 * Record a pending invite for a user (status = invited). Does not affect the
	 * active member count. Caller should ensure the user is not already a member.
	 */
	public function invite_member( int $group_id, int $user_id ): void {
		global $wpdb;
		$table = $wpdb->prefix . 'bndc_group_members';

		$wpdb->replace( $table, [
			'group_id'  => $group_id,
			'user_id'   => $user_id,
			'role'      => 'member',
			'status'    => 'invited',
			'joined_at' => current_time( 'mysql', true ),
		], [ '%d', '%d', '%s', '%s', '%s' ] );
	}

	/** Whether the user has a pending invite to the group. */
	public function is_invited( int $group_id, int $user_id ): bool {
		global $wpdb;
		$table = $wpdb->prefix . 'bndc_group_members';
		return (bool) $wpdb->get_var( $wpdb->prepare(
			"SELECT 1 FROM {$table} WHERE group_id = %d AND user_id = %d AND status = 'invited' LIMIT 1",
			$group_id,
			$user_id
		) );
	}

	/** Update a member's role (admin / moderator / member). */
	public function update_member_role( int $group_id, int $user_id, string $role ): void {
		global $wpdb;
		$table = $wpdb->prefix . 'bndc_group_members';
		$wpdb->update(
			$table,
			[ 'role' => $role ],
			[ 'group_id' => $group_id, 'user_id' => $user_id ],
			[ '%s' ],
			[ '%d', '%d' ]
		);
	}

	/**
	 * Pending invites for a group, with user info.
	 *
	 * @return array<int,array{user_id:int,name:string,username:string,avatar_url:string}>
	 */
	public function get_invites( int $group_id, int $limit = 50 ): array {
		global $wpdb;
		$table = $wpdb->prefix . 'bndc_group_members';

		$rows = $wpdb->get_results( $wpdb->prepare(
			"SELECT user_id FROM {$table} WHERE group_id = %d AND status = 'invited' ORDER BY joined_at DESC LIMIT %d",
			$group_id,
			$limit
		) );

		if ( ! $rows ) {
			return [];
		}

		return array_map( static function ( object $row ): array {
			$user = get_userdata( (int) $row->user_id );
			return [
				'user_id'    => (int) $row->user_id,
				'name'       => $user ? $user->display_name : '',
				'username'   => $user ? $user->user_login : '',
				'avatar_url' => get_avatar_url( (int) $row->user_id, [ 'size' => 40 ] ),
			];
		}, $rows );
	}

	/** @return array<int,array{user_id:int,name:string,role:string,avatar_url:string,joined_at:string}> */
	public function get_members( int $group_id, int $limit = 50 ): array {
		global $wpdb;
		$table = $wpdb->prefix . 'bndc_group_members';

		$rows = $wpdb->get_results( $wpdb->prepare(
			"SELECT user_id, role, joined_at FROM {$table}
			 WHERE group_id = %d AND status = 'active'
			 ORDER BY role = 'admin' DESC, joined_at ASC
			 LIMIT %d",
			$group_id,
			$limit
		) );

		if ( ! $rows ) return [];

		return array_map( static function ( object $row ): array {
			$user = get_userdata( (int) $row->user_id );
			return [
				'user_id'    => (int) $row->user_id,
				'name'       => $user ? $user->display_name : '',
				'username'   => $user ? $user->user_login : '',
				'role'       => $row->role,
				'avatar_url' => get_avatar_url( (int) $row->user_id, [ 'size' => 40 ] ),
				'joined_at'  => $row->joined_at,
			];
		}, $rows );
	}

	public function count_user_groups( int $user_id ): int {
		global $wpdb;
		$members = $wpdb->prefix . 'bndc_group_members';
		$groups  = $wpdb->prefix . 'bndc_groups';

		return (int) $wpdb->get_var( $wpdb->prepare(
			"SELECT COUNT(*) FROM {$members} m
			 JOIN {$groups} g ON g.id = m.group_id
			 WHERE m.user_id = %d AND m.role = 'admin' AND g.deleted_at IS NULL",
			$user_id
		) );
	}

	// -------------------------------------------------------------------------
	// Utilities
	// -------------------------------------------------------------------------

	public function unique_slug( string $base ): string {
		global $wpdb;
		$base  = substr( $base, 0, 180 ); // Column is VARCHAR(191); leave room for a "-N" suffix.
		$slug  = $base;
		$i     = 1;

		while ( $wpdb->get_var( $wpdb->prepare(
			"SELECT id FROM {$this->table} WHERE slug = %s LIMIT 1",
			$slug
		) ) ) {
			$slug = $base . '-' . $i++;
		}

		return $slug;
	}
}
