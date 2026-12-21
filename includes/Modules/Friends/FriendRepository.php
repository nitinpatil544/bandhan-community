<?php
/**
 * FriendRepository — database access for friendships and blocks.
 *
 * @package BandhanCommunity\Modules\Friends
 */

declare( strict_types=1 );

namespace BandhanCommunity\Modules\Friends;

defined( 'ABSPATH' ) || exit;

use BandhanCommunity\Database\Repository;

class FriendRepository extends Repository {

	protected function get_table_name(): string {
		return 'bndc_friendships';
	}

	// -------------------------------------------------------------------------
	// Friend requests
	// -------------------------------------------------------------------------

	public function send_request( int $sender_id, int $receiver_id ): int|false {
		// Check no existing relationship.
		if ( $this->get_friendship( $sender_id, $receiver_id ) ) return false;

		return $this->insert( [
			'initiator_id' => $sender_id,
			'friend_id'    => $receiver_id,
			'status'       => 'pending',
		], [ '%d', '%d', '%s' ] );
	}

	public function accept_request( int $receiver_id, int $sender_id ): bool {
		global $wpdb;

		// update() returns the number of rows changed, so 0 means there was no
		// pending request to accept (nothing must be announced in that case).
		return (int) $wpdb->update(
			$this->table,
			[ 'status' => 'accepted' ],
			[ 'initiator_id' => $sender_id, 'friend_id' => $receiver_id, 'status' => 'pending' ],
			[ '%s' ],
			[ '%d', '%d', '%s' ]
		) > 0;
	}

	public function reject_request( int $receiver_id, int $sender_id ): bool {
		global $wpdb;

		return false !== $wpdb->update(
			$this->table,
			[ 'status' => 'rejected' ],
			[ 'initiator_id' => $sender_id, 'friend_id' => $receiver_id, 'status' => 'pending' ],
			[ '%s' ],
			[ '%d', '%d', '%s' ]
		);
	}

	/**
	 * Delete the friendship / request rows between two users.
	 *
	 * @param bool $keep_blocks When true, 'blocked' rows are left alone so a
	 *                          blocked member cannot erase someone's block.
	 */
	public function remove_friendship( int $user_a, int $user_b, bool $keep_blocks = false ): void {
		global $wpdb;

		$status_sql = $keep_blocks ? " AND status <> 'blocked'" : '';

		// $status_sql is one of two fixed strings above, never user input.
		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
		$wpdb->query( $wpdb->prepare(
			"DELETE FROM {$this->table}
			 WHERE ((initiator_id = %d AND friend_id = %d)
			    OR (initiator_id = %d AND friend_id = %d)){$status_sql}",
			$user_a, $user_b,
			$user_b, $user_a
		) );
	}

	public function block_user( int $blocker_id, int $blocked_id ): void {
		// Remove an existing friendship / pending request first. Never touch
		// a block the other person placed on us.
		$this->remove_friendship( $blocker_id, $blocked_id, true );

		// Drop our own earlier block row so a repeat block does not duplicate it.
		global $wpdb;
		$wpdb->delete( $this->table, [ 'initiator_id' => $blocker_id, 'friend_id' => $blocked_id, 'status' => 'blocked' ], [ '%d', '%d', '%s' ] ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching

		$this->insert( [
			'initiator_id' => $blocker_id,
			'friend_id'    => $blocked_id,
			'status'       => 'blocked',
		], [ '%d', '%d', '%s' ] );
	}

	/**
	 * Users this person has blocked (initiator side ONLY — people who blocked
	 * *them* are deliberately not included: you manage your own block list,
	 * and never learn who blocked you). Formatted for the Settings screen.
	 *
	 * @return array<int, array{user_id:int, name:string, username:string, avatar_url:string}>
	 */
	public function get_blocked_users( int $blocker_id ): array {
		global $wpdb;

		$ids = $wpdb->get_col( $wpdb->prepare(
			"SELECT friend_id FROM {$this->table}
			 WHERE initiator_id = %d AND status = 'blocked'
			 ORDER BY id DESC",
			$blocker_id
		) );

		$out = [];
		foreach ( array_map( 'intval', (array) $ids ) as $uid ) {
			$user = get_userdata( $uid );
			if ( ! $user ) {
				continue; // Deleted account — skip, never fatal.
			}
			$custom_av = (string) get_user_meta( $uid, 'bndc_avatar_url', true );
			$out[]     = [
				'user_id'    => $uid,
				'name'       => $user->display_name,
				'username'   => $user->user_login,
				'avatar_url' => $custom_av ?: get_avatar_url( $uid, [ 'size' => 64 ] ),
			];
		}

		return $out;
	}

	public function unblock_user( int $blocker_id, int $blocked_id ): void {
		global $wpdb;

		$wpdb->delete(
			$this->table,
			[ 'initiator_id' => $blocker_id, 'friend_id' => $blocked_id, 'status' => 'blocked' ],
			[ '%d', '%d', '%s' ]
		);
	}

	// -------------------------------------------------------------------------
	// Queries
	// -------------------------------------------------------------------------

	public function get_friendship( int $user_a, int $user_b ): ?object {
		global $wpdb;

		return $wpdb->get_row( $wpdb->prepare(
			"SELECT * FROM {$this->table}
			 WHERE (initiator_id = %d AND friend_id = %d)
			    OR (initiator_id = %d AND friend_id = %d)
			 LIMIT 1",
			$user_a, $user_b,
			$user_b, $user_a
		) );
	}

	public function get_friendship_status( int $user_id, int $other_id ): string {
		$row = $this->get_friendship( $user_id, $other_id );
		if ( ! $row ) return 'none';

		// Distinguish who sent the request.
		if ( 'pending' === $row->status ) {
			return (int) $row->initiator_id === $user_id ? 'request_sent' : 'request_received';
		}

		return $row->status;
	}

	public function are_friends( int $user_a, int $user_b ): bool {
		global $wpdb;

		return (bool) $wpdb->get_var( $wpdb->prepare(
			"SELECT 1 FROM {$this->table}
			 WHERE ((initiator_id = %d AND friend_id = %d) OR (initiator_id = %d AND friend_id = %d))
			   AND status = 'accepted' LIMIT 1",
			$user_a, $user_b,
			$user_b, $user_a
		) );
	}

	public function is_blocked( int $blocker_id, int $blocked_id ): bool {
		global $wpdb;

		return (bool) $wpdb->get_var( $wpdb->prepare(
			"SELECT 1 FROM {$this->table}
			 WHERE initiator_id = %d AND friend_id = %d AND status = 'blocked' LIMIT 1",
			$blocker_id,
			$blocked_id
		) );
	}

	/**
	 * Get pending friend requests received by a user.
	 *
	 * @return array<int,array{user_id:int,name:string,avatar_url:string,requested_at:string}>
	 */
	public function get_pending_requests( int $user_id ): array {
		global $wpdb;

		$rows = $wpdb->get_results( $wpdb->prepare(
			"SELECT initiator_id AS user_id, created_at AS requested_at
			 FROM {$this->table}
			 WHERE friend_id = %d AND status = 'pending'
			 ORDER BY created_at DESC",
			$user_id
		) ) ?? [];

		return array_map( static function ( object $row ): array {
			$user = get_userdata( (int) $row->user_id );
			return [
				'user_id'      => (int) $row->user_id,
				'name'         => $user ? $user->display_name : '',
				'username'     => $user ? $user->user_login : '',
				'avatar_url'   => get_avatar_url( (int) $row->user_id, [ 'size' => 48 ] ),
				'requested_at' => $row->requested_at,
			];
		}, $rows );
	}

	/**
	 * Get accepted friends of a user.
	 *
	 * @return array<int,array{user_id:int,name:string,avatar_url:string}>
	 */
	public function get_friends( int $user_id, int $limit = 50 ): array {
		global $wpdb;

		$rows = $wpdb->get_results( $wpdb->prepare(
			"SELECT
				CASE WHEN initiator_id = %d THEN friend_id ELSE initiator_id END AS friend_user_id
			 FROM {$this->table}
			 WHERE (initiator_id = %d OR friend_id = %d) AND status = 'accepted'
			 LIMIT %d",
			$user_id,
			$user_id,
			$user_id,
			$limit
		) ) ?? [];

		return array_map( static function ( object $row ): array {
			$user = get_userdata( (int) $row->friend_user_id );
			return [
				'user_id'    => (int) $row->friend_user_id,
				'name'       => $user ? $user->display_name : '',
				'username'   => $user ? $user->user_login : '',
				'avatar_url' => get_avatar_url( (int) $row->friend_user_id, [ 'size' => 48 ] ),
			];
		}, $rows );
	}

	/**
	 * Get mutual friends between two users.
	 *
	 * @return int[] Array of mutual friend user IDs.
	 */
	public function get_mutual_friends( int $user_a, int $user_b ): array {
		global $wpdb;

		return array_map( 'intval', (array) $wpdb->get_col( $wpdb->prepare(
			"SELECT CASE WHEN f1.initiator_id = %d THEN f1.friend_id ELSE f1.initiator_id END AS fid
			 FROM {$this->table} f1
			 WHERE (f1.initiator_id = %d OR f1.friend_id = %d) AND f1.status = 'accepted'
			 AND EXISTS (
				SELECT 1 FROM {$this->table} f2
				WHERE ((f2.initiator_id = %d AND f2.friend_id = fid) OR (f2.initiator_id = fid AND f2.friend_id = %d))
				AND f2.status = 'accepted'
			 )",
			$user_a,
			$user_a,
			$user_a,
			$user_b,
			$user_b
		) ) );
	}

	public function count_friends( int $user_id ): int {
		global $wpdb;

		return (int) $wpdb->get_var( $wpdb->prepare(
			"SELECT COUNT(*) FROM {$this->table}
			 WHERE (initiator_id = %d OR friend_id = %d) AND status = 'accepted'",
			$user_id,
			$user_id
		) );
	}
}
