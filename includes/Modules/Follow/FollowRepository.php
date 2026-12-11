<?php
/**
 * FollowRepository — database access for the one-directional follow graph.
 *
 * A row (follower_id → following_id) means "follower_id follows following_id".
 * This is independent of the Friends graph (bndc_friendships).
 *
 * @package BandhanCommunity\Modules\Follow
 */

declare( strict_types=1 );

namespace BandhanCommunity\Modules\Follow;

defined( 'ABSPATH' ) || exit;

use BandhanCommunity\Database\Repository;

class FollowRepository extends Repository {

	protected function get_table_name(): string {
		return 'bndc_follows';
	}

	// -------------------------------------------------------------------------
	// Mutations
	// -------------------------------------------------------------------------

	/**
	 * Follow a user. Idempotent — does nothing if already following.
	 */
	public function follow( int $follower_id, int $following_id ): bool {
		if ( $follower_id <= 0 || $following_id <= 0 || $follower_id === $following_id ) {
			return false;
		}

		if ( $this->is_following( $follower_id, $following_id ) ) {
			return true;
		}

		return false !== $this->insert(
			[
				'follower_id'  => $follower_id,
				'following_id' => $following_id,
			],
			[ '%d', '%d' ]
		);
	}

	/**
	 * Unfollow a user.
	 */
	public function unfollow( int $follower_id, int $following_id ): void {
		$this->delete(
			[
				'follower_id'  => $follower_id,
				'following_id' => $following_id,
			]
		);
	}

	// -------------------------------------------------------------------------
	// Queries
	// -------------------------------------------------------------------------

	public function is_following( int $follower_id, int $following_id ): bool {
		global $wpdb;

		return (bool) $wpdb->get_var( $wpdb->prepare(
			"SELECT 1 FROM {$this->table} WHERE follower_id = %d AND following_id = %d LIMIT 1",
			$follower_id,
			$following_id
		) );
	}

	/**
	 * Number of users who follow $user_id.
	 */
	public function count_followers( int $user_id ): int {
		global $wpdb;

		return (int) $wpdb->get_var( $wpdb->prepare(
			"SELECT COUNT(*) FROM {$this->table} WHERE following_id = %d",
			$user_id
		) );
	}

	/**
	 * Number of users $user_id follows.
	 */
	public function count_following( int $user_id ): int {
		global $wpdb;

		return (int) $wpdb->get_var( $wpdb->prepare(
			"SELECT COUNT(*) FROM {$this->table} WHERE follower_id = %d",
			$user_id
		) );
	}

	/**
	 * Users who follow $user_id.
	 *
	 * @return array<int,array{user_id:int,name:string,username:string,avatar_url:string}>
	 */
	public function get_followers( int $user_id, int $limit = 50 ): array {
		global $wpdb;

		$ids = array_map( 'intval', (array) $wpdb->get_col( $wpdb->prepare(
			"SELECT follower_id FROM {$this->table} WHERE following_id = %d ORDER BY created_at DESC LIMIT %d",
			$user_id,
			$limit
		) ) );

		return $this->hydrate_users( $ids );
	}

	/**
	 * Users that $user_id follows.
	 *
	 * @return array<int,array{user_id:int,name:string,username:string,avatar_url:string}>
	 */
	public function get_following( int $user_id, int $limit = 50 ): array {
		global $wpdb;

		$ids = array_map( 'intval', (array) $wpdb->get_col( $wpdb->prepare(
			"SELECT following_id FROM {$this->table} WHERE follower_id = %d ORDER BY created_at DESC LIMIT %d",
			$user_id,
			$limit
		) ) );

		return $this->hydrate_users( $ids );
	}

	/**
	 * Map an array of user IDs to lightweight display rows.
	 *
	 * @param int[] $ids
	 * @return array<int,array{user_id:int,name:string,username:string,avatar_url:string}>
	 */
	private function hydrate_users( array $ids ): array {
		return array_values( array_filter( array_map( static function ( int $id ): ?array {
			$user = get_userdata( $id );
			if ( ! $user ) {
				return null;
			}
			return [
				'user_id'    => $id,
				'name'       => $user->display_name,
				'username'   => $user->user_login,
				'avatar_url' => get_avatar_url( $id, [ 'size' => 48 ] ),
			];
		}, $ids ) ) );
	}
}
