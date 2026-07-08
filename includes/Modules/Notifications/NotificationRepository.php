<?php
/**
 * NotificationRepository — database access for user notifications.
 *
 * @package BuddyCommunity\Modules\Notifications
 */

declare( strict_types=1 );

namespace BuddyCommunity\Modules\Notifications;

use BuddyCommunity\Database\Repository;

class NotificationRepository extends Repository {

	protected function get_table_name(): string {
		return 'bc_notifications';
	}

	/**
	 * Create a notification. Prevents duplicate unread notifications of the same type.
	 *
	 * @param array{user_id:int,type:string,actor_id?:int,object_type?:string,object_id?:int,data?:array} $args
	 * @return int|false New notification ID, or false if duplicate/failure.
	 */
	public function create( array $args ): int|false {
		global $wpdb;

		// De-duplicate: skip if an identical unread notification already exists.
		$exists = $wpdb->get_var( $wpdb->prepare(
			"SELECT id FROM {$this->table}
			 WHERE user_id = %d AND type = %s AND actor_id = %d AND object_id = %d AND is_read = 0
			 LIMIT 1",
			(int) $args['user_id'],
			$args['type'],
			(int) ( $args['actor_id'] ?? 0 ),
			(int) ( $args['object_id'] ?? 0 )
		) );

		if ( $exists ) return false;

		return $this->insert( [
			'user_id'     => (int) $args['user_id'],
			'type'        => $args['type'],
			'actor_id'    => $args['actor_id']    ?? null,
			'object_type' => $args['object_type'] ?? null,
			'object_id'   => $args['object_id']   ?? null,
			'data'        => isset( $args['data'] ) ? wp_json_encode( $args['data'] ) : null,
			'is_read'     => 0,
		], [ '%d', '%s', '%d', '%s', '%d', '%s', '%d' ] );
	}

	public function get_notification( int $id ): ?object {
		global $wpdb;
		return $wpdb->get_row( $wpdb->prepare(
			"SELECT * FROM {$this->table} WHERE id = %d LIMIT 1",
			$id
		) );
	}

	/**
	 * @param string[] $types  Restrict to these notification types (empty = all types).
	 * @param string   $search Free-text search, matched against the actor's display name
	 *                         (e.g. searching "puja" finds notifications from that member).
	 * @return array{items:object[],next_cursor:int|null}
	 */
	public function get_notifications( int $user_id, int $per_page = 20, int $cursor = 0, bool $unread_only = false, array $types = [], string $search = '' ): array {
		global $wpdb;

		$where  = [ 'n.user_id = %d' ];
		$values = [ $user_id ];
		$joins  = '';

		if ( $cursor > 0 ) {
			$where[]  = 'n.id < %d';
			$values[] = $cursor;
		}

		if ( $unread_only ) {
			$where[] = 'n.is_read = 0';
		}

		$types = array_values( array_filter( array_map( 'strval', $types ) ) );
		if ( $types ) {
			$placeholders = implode( ',', array_fill( 0, count( $types ), '%s' ) );
			$where[]      = "n.type IN ($placeholders)";
			array_push( $values, ...$types );
		}

		$search = trim( $search );
		if ( '' !== $search ) {
			$joins    = "LEFT JOIN {$wpdb->users} u ON u.ID = n.actor_id";
			$where[]  = 'u.display_name LIKE %s';
			$values[] = '%' . $wpdb->esc_like( $search ) . '%';
		}

		$where_sql = implode( ' AND ', $where );
		$limit     = $per_page + 1;
		$values[]  = $limit;

		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$rows = $wpdb->get_results( $wpdb->prepare(
			"SELECT n.* FROM {$this->table} n {$joins} WHERE {$where_sql} ORDER BY n.id DESC LIMIT %d",
			...$values
		) ) ?? [];

		$has_more    = count( $rows ) > $per_page;
		$items       = array_slice( $rows, 0, $per_page );
		$next_cursor = $has_more && $items ? (int) end( $items )->id : null;

		return [ 'items' => $items, 'next_cursor' => $next_cursor ];
	}

	public function mark_read( int $id ): void {
		$this->update(
			[ 'is_read' => 1, 'read_at' => current_time( 'mysql', true ) ],
			[ 'id' => $id ],
			[ '%d', '%s' ],
			[ '%d' ]
		);
	}

	/**
	 * Mark a set of the user's notifications as read (scoped to the user for safety).
	 *
	 * @param int[] $ids     Notification IDs.
	 * @param int   $user_id Owner user ID.
	 * @return int Number of rows affected.
	 */
	public function mark_read_for_user( array $ids, int $user_id ): int {
		global $wpdb;
		$ids = array_values( array_filter( array_map( 'intval', $ids ) ) );
		if ( empty( $ids ) ) {
			return 0;
		}
		$placeholders = implode( ',', array_fill( 0, count( $ids ), '%d' ) );
		$params       = array_merge( [ current_time( 'mysql', true ), $user_id ], $ids );
		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		return (int) $wpdb->query( $wpdb->prepare(
			"UPDATE {$this->table} SET is_read = 1, read_at = %s WHERE user_id = %d AND id IN ($placeholders)",
			...$params
		) );
	}

	/**
	 * Permanently delete a set of the user's notifications (scoped to the user).
	 *
	 * @param int[] $ids     Notification IDs.
	 * @param int   $user_id Owner user ID.
	 * @return int Number of rows deleted.
	 */
	public function delete_for_user( array $ids, int $user_id ): int {
		global $wpdb;
		$ids = array_values( array_filter( array_map( 'intval', $ids ) ) );
		if ( empty( $ids ) ) {
			return 0;
		}
		$placeholders = implode( ',', array_fill( 0, count( $ids ), '%d' ) );
		$params       = array_merge( [ $user_id ], $ids );
		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		return (int) $wpdb->query( $wpdb->prepare(
			"DELETE FROM {$this->table} WHERE user_id = %d AND id IN ($placeholders)",
			...$params
		) );
	}

	public function mark_all_read( int $user_id ): void {
		global $wpdb;
		$wpdb->update(
			$this->table,
			[ 'is_read' => 1, 'read_at' => current_time( 'mysql', true ) ],
			[ 'user_id' => $user_id, 'is_read' => 0 ],
			[ '%d', '%s' ],
			[ '%d', '%d' ]
		);
	}

	public function get_unread_count( int $user_id ): int {
		return $this->count( [ 'user_id' => $user_id, 'is_read' => 0 ] );
	}

	/**
	 * Total notification count per type for a user (read + unread), used to
	 * populate the per-tab count pills on the notifications page.
	 *
	 * @return array<string,int> Map of type => total count.
	 */
	public function get_counts_by_type( int $user_id ): array {
		global $wpdb;

		$rows = $wpdb->get_results( $wpdb->prepare(
			"SELECT type, COUNT(*) AS cnt FROM {$this->table}
			 WHERE user_id = %d
			 GROUP BY type",
			$user_id
		) );

		$counts = [];
		foreach ( (array) $rows as $row ) {
			$counts[ $row->type ] = (int) $row->cnt;
		}

		return $counts;
	}

	/**
	 * Get users who have unread notifications for digest emails.
	 *
	 * @return int[]
	 */
	public function get_users_with_unread(): array {
		global $wpdb;

		$rows = $wpdb->get_col(
			"SELECT DISTINCT user_id FROM {$this->table} WHERE is_read = 0"
		);

		return array_map( 'intval', (array) $rows );
	}

	/**
	 * Get unread notifications for a user, grouped by type (for digest email).
	 *
	 * @return array<string,int>
	 */
	public function get_unread_summary( int $user_id ): array {
		global $wpdb;

		$rows = $wpdb->get_results( $wpdb->prepare(
			"SELECT type, COUNT(*) AS cnt FROM {$this->table}
			 WHERE user_id = %d AND is_read = 0
			 GROUP BY type",
			$user_id
		) );

		$summary = [];
		foreach ( (array) $rows as $row ) {
			$summary[ $row->type ] = (int) $row->cnt;
		}

		return $summary;
	}
}
