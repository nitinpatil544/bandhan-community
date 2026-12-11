<?php
/**
 * NotificationRepository — database access for user notifications.
 *
 * @package BandhanCommunity\Modules\Notifications
 */

declare( strict_types=1 );

namespace BandhanCommunity\Modules\Notifications;

defined( 'ABSPATH' ) || exit;

use BandhanCommunity\Database\Repository;

class NotificationRepository extends Repository {

	/**
	 * User meta holding the per-user notification version counter.
	 * Meta rather than a table: this is a throwaway signal, not a record, and
	 * it inherits object-cache invalidation from update_user_meta() for free.
	 */
	public const VERSION_META = 'bndc_notif_version';

	protected function get_table_name(): string {
		return 'bndc_notifications';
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

		// An identical unread notification already exists. Refresh it rather
		// than dropping the event on the floor: previously this returned false,
		// so a second comment from the same person on the same post produced
		// no bell change, no sound and no pop-up until the first was read —
		// repeat activity went silent exactly when it was most active.
		//
		// Updating in place keeps the original intent (one row per person per
		// post, instead of ten near-identical entries) while making the row
		// resurface at the top with a current timestamp.
		if ( $exists ) {
			$this->update(
				[
					'created_at' => current_time( 'mysql', true ),
					'data'       => isset( $args['data'] ) ? wp_json_encode( $args['data'] ) : null,
				],
				[ 'id' => (int) $exists ],
				[ '%s', '%s' ],
				[ '%d' ]
			);

			// Still bump, so the client learns something changed and can toast.
			$this->bump_version( (int) $args['user_id'] );

			/**
			 * Fires when a repeat notification refreshed an existing unread row
			 * rather than creating a new one.
			 *
			 * @since 1.0.0
			 * @param int   $notification_id Existing row that was refreshed.
			 * @param array $args            Incoming notification arguments.
			 */
			do_action( 'bndc_notification_refreshed', (int) $exists, $args );

			// Deliberately still falsy. Callers treat a truthy return as "a new
			// notification was created" and go on to send an email and fire
			// bndc_notification_sent — and maybe_send_email() has no re-send
			// guard, so returning the id here would email the member again for
			// every repeat comment. The row has been refreshed and the version
			// bumped, which is all the bell and the pop-up need.
			return false;
		}

		$id = $this->insert( [
			'user_id'     => (int) $args['user_id'],
			'type'        => $args['type'],
			'actor_id'    => $args['actor_id']    ?? null,
			'object_type' => $args['object_type'] ?? null,
			'object_id'   => $args['object_id']   ?? null,
			'data'        => isset( $args['data'] ) ? wp_json_encode( $args['data'] ) : null,
			'is_read'     => 0,
		], [ '%d', '%s', '%d', '%s', '%d', '%s', '%d' ] );

		// Bump here rather than on the bndc_notification_sent action: not every
		// creation path fires that action, and a missed bump would leave the
		// recipient's bell stale until its slow fallback poll. One choke point
		// cannot be forgotten by a future module.
		if ( $id ) {
			$this->bump_version( (int) $args['user_id'] );
		}

		return $id;
	}

	/**
	 * Per-user counter that changes whenever their notifications change.
	 *
	 * Exists so the bell can ask "is there anything new?" with a single user
	 * meta read instead of running the unread-count query on every poll. Only
	 * the *change* is meaningful — the absolute value is never compared against
	 * anything, so drift, a reset, or a missing row are all harmless: the
	 * client simply falls back to its slow interval.
	 *
	 * Deliberately best-effort. A failure here must never prevent a
	 * notification from being created, which is why it is not wrapped in any
	 * error handling that could surface to the caller.
	 *
	 * @since 1.0.0
	 */
	public function bump_version( int $user_id ): void {
		if ( $user_id <= 0 ) {
			return;
		}

		update_user_meta( $user_id, self::VERSION_META, $this->get_version( $user_id ) + 1 );
	}

	/**
	 * Current notification version for a member. Zero when they have none.
	 *
	 * @since 1.0.0
	 */
	public function get_version( int $user_id ): int {
		if ( $user_id <= 0 ) {
			return 0;
		}

		return (int) get_user_meta( $user_id, self::VERSION_META, true );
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
		// Read the owner before updating: this signature takes only an id, and
		// the version counter is per user. One extra indexed lookup on a
		// primary key, and only on an explicit read action — not on any hot
		// listing path.
		$owner = $this->get_notification( $id );

		$this->update(
			[ 'is_read' => 1, 'read_at' => current_time( 'mysql', true ) ],
			[ 'id' => $id ],
			[ '%d', '%s' ],
			[ '%d' ]
		);

		if ( $owner ) {
			$this->bump_version( (int) $owner->user_id );
		}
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
		$affected = (int) $wpdb->query( $wpdb->prepare(
			"UPDATE {$this->table} SET is_read = 1, read_at = %s WHERE user_id = %d AND id IN ($placeholders)",
			...$params
		) );

		// Read-state is part of what the bell shows, so another tab must learn
		// about it the same way it learns about new arrivals.
		$this->bump_version( $user_id );

		return $affected;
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
		$deleted = (int) $wpdb->query( $wpdb->prepare(
			"DELETE FROM {$this->table} WHERE user_id = %d AND id IN ($placeholders)",
			...$params
		) );

		$this->bump_version( $user_id );

		return $deleted;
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

		$this->bump_version( $user_id );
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
