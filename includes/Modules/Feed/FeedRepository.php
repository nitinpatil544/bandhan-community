<?php
/**
 * FeedRepository — database access for activities, reactions, and comments.
 *
 * @package BandhanCommunity\Modules\Feed
 */

declare( strict_types=1 );

namespace BandhanCommunity\Modules\Feed;

defined( 'ABSPATH' ) || exit;

use BandhanCommunity\Database\Repository;

/**
 * Class FeedRepository
 */
class FeedRepository extends Repository {

	protected function get_table_name(): string {
		return 'bndc_activities';
	}

	/**
	 * Fetch a paginated activity feed.
	 *
	 * @param array{per_page: int, cursor: int, user_id: int, group_id: int, type: string} $args
	 * @return array{items: object[], next_cursor: int|null}
	 */
	public function get_feed( array $args ): array {
		global $wpdb;

		$per_page   = max( 1, min( (int) ( $args['per_page'] ?? 20 ), 50 ) );
		$cursor     = (int) ( $args['cursor'] ?? 0 );
		$current_uid = (int) ( $args['current_user_id'] ?? get_current_user_id() );

		$where_parts = [
			"a.status = 'published'",
			'a.deleted_at IS NULL',
			// Exclude posts authored by pending or rejected users.
			// Users with no bndc_auth_status meta (admins, legacy accounts) are
			// not in the subquery result and remain visible as expected.
			"a.user_id NOT IN (
				SELECT user_id FROM {$wpdb->usermeta}
				WHERE meta_key = 'bndc_auth_status'
				AND meta_value IN ('pending', 'rejected')
			)",
		];
		$values      = [];

		// Blocked (either direction) + muted authors are invisible to this
		// viewer — see bndc_excluded_author_ids(). One %d placeholder per id; the
		// ids are passed to $wpdb->prepare() together with the other values.
		$excluded_authors = bndc_excluded_author_ids( $current_uid );
		if ( $excluded_authors ) {
			$where_parts[] = 'a.user_id NOT IN (' . implode( ',', array_fill( 0, count( $excluded_authors ), '%d' ) ) . ')';
			foreach ( $excluded_authors as $excluded_id ) {
				$values[] = (int) $excluded_id;
			}
		}

		// Muted GROUPS are hidden from the main feed only — never when the
		// viewer explicitly opens that group's page (group_id arg set), where
		// they've chosen to look at it. Ungrouped posts (group_id NULL) are
		// always unaffected.
		if ( empty( $args['group_id'] ) ) {
			$muted_groups = bndc_get_muted_group_ids( $current_uid );
			if ( $muted_groups ) {
				$where_parts[] = '(a.group_id IS NULL OR a.group_id NOT IN (' . implode( ',', array_fill( 0, count( $muted_groups ), '%d' ) ) . '))';
				foreach ( $muted_groups as $muted_id ) {
					$values[] = (int) $muted_id;
				}
			}
		}

		// Always LEFT JOIN bndc_groups so that g.visibility is available in WHERE
		// conditions without repeating the join for each code path below.
		$join = "LEFT JOIN {$wpdb->prefix}bndc_groups g ON g.id = a.group_id";

		// Hashtag filter — only posts linked to the given tag slug.
		if ( ! empty( $args['hashtag'] ) ) {
			$join         .= " INNER JOIN {$wpdb->prefix}bndc_hashtag_activity ha ON ha.activity_id = a.id"
				. " INNER JOIN {$wpdb->prefix}bndc_hashtags h ON h.id = ha.hashtag_id";
			$where_parts[] = 'h.slug = %s';
			$values[]      = (string) $args['hashtag'];
		}

		// Bookmarks filter — only posts the given user has saved (Pro "Saved" view).
		// The user id is cast to int and inlined to avoid disturbing the ordered
		// placeholder/value pairing used by the prepared statement below.
		if ( ! empty( $args['bookmarked_by'] ) ) {
			$bookmark_uid  = (int) $args['bookmarked_by'];
			$join         .= " INNER JOIN {$wpdb->prefix}bndc_bookmarks bm ON bm.activity_id = a.id AND bm.user_id = {$bookmark_uid}";
		}

		// Feed filter tabs: following | trending | media ('' = All).
		$filter      = (string) ( $args['filter'] ?? '' );
		$is_trending = ( 'trending' === $filter );

		// Following — only posts authored by users the current user follows.
		// The user id is cast to int and inlined (same reasoning as bookmarks above).
		if ( 'following' === $filter && $current_uid > 0 ) {
			$join .= " INNER JOIN {$wpdb->prefix}bndc_follows fl ON fl.following_id = a.user_id AND fl.follower_id = {$current_uid}";
		}

		// Media — only posts with at least one visual attachment.
		if ( 'media' === $filter ) {
			$where_parts[] = "EXISTS ( SELECT 1 FROM {$wpdb->prefix}bndc_media md
				WHERE md.activity_id = a.id AND md.type IN ('photo','gif','video') )";
		}

		// Trending — posts from the last 7 days, ordered by engagement below.
		if ( $is_trending ) {
			$where_parts[] = 'a.created_at >= %s';
			$values[]      = gmdate( 'Y-m-d H:i:s', time() - 7 * DAY_IN_SECONDS );
		}

		// Privacy filter: public always visible; friends/private only for author or friends.
		if ( $current_uid > 0 ) {
			$friend_ids = $this->get_friend_ids( $current_uid );
			if ( $friend_ids ) {
				$placeholders  = implode( ',', array_fill( 0, count( $friend_ids ), '%d' ) );
				$where_parts[] = "(a.privacy = 'public' OR a.user_id = %d OR (a.privacy = 'friends' AND a.user_id IN ({$placeholders})))";
				$values[]      = $current_uid;
				$values        = array_merge( $values, $friend_ids );
			} else {
				$where_parts[] = "(a.privacy = 'public' OR a.user_id = %d)";
				$values[]      = $current_uid;
			}
		} else {
			// Guests see only public posts.
			$where_parts[] = "a.privacy = 'public'";
		}

		// Trending uses engagement ordering, so id-based cursors don't apply;
		// the `cursor` value is reused as a row OFFSET there (capped below).
		if ( $cursor > 0 && ! $is_trending ) {
			$where_parts[] = 'a.id < %d';
			$values[]      = $cursor;
		}

		if ( ! empty( $args['user_id'] ) ) {
			$where_parts[] = 'a.user_id = %d';
			$values[]      = $args['user_id'];
		}

		if ( ! empty( $args['group_id'] ) ) {
			// Group-specific feed: show only this group's posts.
			//
			// The group's own visibility has to be checked here as well. This
			// branch skips the membership filtering in the elseif below, so
			// before this check /feed?group_id={private group} returned that
			// group's posts to an anonymous guest — the one place where asking
			// for a narrower feed granted a wider audience. Confirmed live.
			if ( ! bndc_user_can_view_group( (int) $args['group_id'], $current_uid ) ) {
				return [ 'items' => [], 'next_cursor' => null ];
			}

			$where_parts[] = 'a.group_id = %d';
			$values[]      = $args['group_id'];
		} elseif ( empty( $args['bookmarked_by'] ) ) {
			// Global feed / profile timeline — Facebook-style visibility rules:
			//   • Personal posts (no group)       → always included.
			//   • Public group posts               → visible to everyone.
			//   • Private/hidden group posts       → visible only to group members.
			//   • Bookmarks view is exempt entirely (handled by the if-branch above).
			$member_group_ids = $current_uid > 0 ? $this->get_member_group_ids( $current_uid ) : [];

			if ( $member_group_ids ) {
				$gp            = implode( ',', array_fill( 0, count( $member_group_ids ), '%d' ) );
				$where_parts[] = "(a.group_id IS NULL OR g.visibility = 'public' OR a.group_id IN ({$gp}))";
				$values        = array_merge( $values, $member_group_ids );
			} else {
				// Guest or user with no group memberships: only personal + public group posts.
				$where_parts[] = "(a.group_id IS NULL OR g.visibility = 'public')";
			}
		}

		if ( ! empty( $args['type'] ) ) {
			$where_parts[] = 'a.type = %s';
			$values[]      = $args['type'];
		}

		// Free-text search (used by the global Search feature) — matches the
		// plain-text `content` column. Reuses this method's existing privacy /
		// group visibility filtering above so search results never leak
		// private or friends-only posts to users who shouldn't see them.
		if ( ! empty( $args['search'] ) ) {
			$where_parts[] = 'a.content LIKE %s';
			$values[]      = '%' . $wpdb->esc_like( (string) $args['search'] ) . '%';
		}

		$where    = implode( ' AND ', $where_parts );
		$limit    = $per_page + 1;
		$offset   = $is_trending ? min( max( 0, $cursor ), 200 ) : 0;
		$values[] = $limit;
		$values[] = $offset;

		$order = $is_trending
			? 'ORDER BY (a.reaction_count + a.comment_count + a.share_count) DESC, a.id DESC'
			: 'ORDER BY a.id DESC';

		$sql = "SELECT a.* FROM {$this->table} a {$join} WHERE {$where} {$order} LIMIT %d OFFSET %d";

		// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
		$sql  = $wpdb->prepare( $sql, ...$values );
		// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
		$rows = $wpdb->get_results( $sql );
		$rows = is_array( $rows ) ? $rows : [];

		$has_more = count( $rows ) > $per_page;
		$items    = array_slice( $rows, 0, $per_page );

		// Trending paginates by offset; everything else by id cursor.
		if ( $is_trending ) {
			$next_cursor = ( $has_more && $offset + $per_page <= 200 ) ? $offset + $per_page : null;
		} else {
			$next_cursor = $has_more && $items ? (int) end( $items )->id : null;
		}

		return [ 'items' => $items, 'next_cursor' => $next_cursor ];
	}

	/**
	 * Return the group IDs the given user is an accepted member of.
	 *
	 * Used to determine whether private/hidden group posts should be
	 * visible to this user in the global feed.
	 *
	 * @param int $user_id
	 * @return int[]
	 */
	private function get_member_group_ids( int $user_id ): array {
		global $wpdb;
		$table = $wpdb->prefix . 'bndc_group_members';
		// 'active', not 'accepted'. bndc_group_members.status is
		// ENUM('active','banned','invited','pending') — 'accepted' belongs to
		// bndc_friendships and can never match here, so this returned an empty
		// list for everybody and the private-group branch below was dead code.
		// It failed closed, which is why nobody noticed: members simply never
		// saw their private groups' posts in the main feed.
		$rows  = $wpdb->get_results( $wpdb->prepare(
			"SELECT group_id FROM {$table} WHERE user_id = %d AND status = 'active'",
			$user_id
		) );
		return array_map( static fn( $r ) => (int) $r->group_id, $rows ?: [] );
	}

	/**
	 * Return accepted friend user IDs for the given user.
	 *
	 * @param int $user_id
	 * @return int[]
	 */
	private function get_friend_ids( int $user_id ): array {
		global $wpdb;
		$table = $wpdb->prefix . 'bndc_friendships';
		$rows  = $wpdb->get_results( $wpdb->prepare(
			"SELECT CASE WHEN initiator_id = %d THEN friend_id ELSE initiator_id END AS fid
			 FROM {$table} WHERE (initiator_id = %d OR friend_id = %d) AND status = 'accepted'",
			$user_id, $user_id, $user_id
		) );
		return array_map( static fn( $r ) => (int) $r->fid, $rows ?: [] );
	}

	/**
	 * Get a single activity by ID.
	 */
	public function get_activity( int $id ): ?object {
		global $wpdb;

		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		return $wpdb->get_row( $wpdb->prepare(
			"SELECT * FROM {$this->table} WHERE id = %d AND deleted_at IS NULL LIMIT 1",
			$id
		) );
	}

	/**
	 * Insert a new activity post.
	 *
	 * @param array{user_id: int, type: string, content: string, privacy: string, status?: string, publish_at?: string, group_id?: int, parent_id?: int} $data
	 * @return int|false New activity ID, or false on failure.
	 */
	public function create_activity( array $data ): int|false {
		$allowed_status = [ 'published', 'draft', 'scheduled' ];
		$status         = $data['status'] ?? 'published';
		if ( ! in_array( $status, $allowed_status, true ) ) {
			$status = 'published';
		}

		$row = [
			'user_id'  => (int) $data['user_id'],
			'type'     => $data['type'] ?? 'status',
			'content'  => $data['content'],
			'privacy'  => $data['privacy'] ?? 'public',
			'status'   => $status,
		];
		$formats = [ '%d', '%s', '%s', '%s', '%s' ];

		// Reshares reference the original activity via parent_id.
		if ( ! empty( $data['parent_id'] ) ) {
			$row['parent_id'] = (int) $data['parent_id'];
			$formats[]        = '%d';
		}

		// Scheduled posts carry the UTC datetime at which they should go live.
		if ( 'scheduled' === $status && ! empty( $data['publish_at'] ) ) {
			$row['publish_at'] = (string) $data['publish_at'];
			$formats[]         = '%s';
		}

		// Associate with a group when posting from a group feed. Non-group
		// posts leave group_id at its NULL default.
		if ( ! empty( $data['group_id'] ) ) {
			$row['group_id'] = (int) $data['group_id'];
			$formats[]       = '%d';
		}

		return $this->insert( $row, $formats );
	}

	/**
	 * Update an activity.
	 *
	 * @param int                  $activity_id
	 * @param array<string, mixed> $data
	 */
	public function update_activity( int $activity_id, array $data ): void {
		$this->update( $data, [ 'id' => $activity_id ] );
	}

	/**
	 * Soft-delete an activity.
	 */
	public function delete_activity( int $activity_id ): void {
		$this->soft_delete( $activity_id );
	}

	// -------------------------------------------------------------------------
	// Reshares
	// -------------------------------------------------------------------------

	/**
	 * Increment the denormalised share counter on the original activity.
	 */
	public function increment_share_count( int $activity_id ): void {
		global $wpdb;
		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$wpdb->query( $wpdb->prepare(
			"UPDATE {$this->table} SET share_count = share_count + 1 WHERE id = %d",
			$activity_id
		) );
	}

	/**
	 * Decrement the denormalised share counter on the original activity.
	 */
	public function decrement_share_count( int $activity_id ): void {
		global $wpdb;
		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$wpdb->query( $wpdb->prepare(
			"UPDATE {$this->table} SET share_count = GREATEST(share_count - 1, 0) WHERE id = %d",
			$activity_id
		) );
	}

	/**
	 * Whether the given user has already reshared the given original activity.
	 */
	public function user_has_shared( int $user_id, int $parent_id ): bool {
		global $wpdb;
		if ( $user_id <= 0 || $parent_id <= 0 ) {
			return false;
		}
		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		return (bool) $wpdb->get_var( $wpdb->prepare(
			"SELECT 1 FROM {$this->table}
			 WHERE type = 'share' AND parent_id = %d AND user_id = %d AND deleted_at IS NULL
			 LIMIT 1",
			$parent_id,
			$user_id
		) );
	}

	/**
	 * Add or update a reaction (upsert).
	 */
	public function add_reaction(
		int $user_id,
		string $object_type,
		int $object_id,
		string $reaction_type = 'like'
	): bool {
		global $wpdb;

		$table = $wpdb->prefix . 'bndc_reactions';

		// A repeat reaction only changes the type; it must not bump the counter.
		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
		$already = (bool) $wpdb->get_var( $wpdb->prepare( "SELECT 1 FROM {$table} WHERE user_id = %d AND object_type = %s AND object_id = %d LIMIT 1", $user_id, $object_type, $object_id ) );

		$wpdb->replace(
			$table,
			[
				'user_id'       => $user_id,
				'object_type'   => $object_type,
				'object_id'     => $object_id,
				'reaction_type' => $reaction_type,
			],
			[ '%d', '%s', '%d', '%s' ]
		);

		// Increment denormalized counter on the activity.
		if ( 'activity' === $object_type && ! $already ) {
			// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			$wpdb->query( $wpdb->prepare(
				"UPDATE {$this->table} SET reaction_count = reaction_count + 1 WHERE id = %d",
				$object_id
			) );
		}

		return ! $already;
	}

	/**
	 * Return the users who reacted to an object (newest first).
	 *
	 * @return object[] Rows of { user_id, reaction_type, created_at }.
	 */
	public function get_reactors( int $object_id, string $object_type = 'activity', int $limit = 100 ): array {
		global $wpdb;
		$table = $wpdb->prefix . 'bndc_reactions';
		return $wpdb->get_results( $wpdb->prepare(
			"SELECT user_id, reaction_type, created_at
			 FROM {$table}
			 WHERE object_type = %s AND object_id = %d
			 ORDER BY created_at DESC
			 LIMIT %d",
			$object_type,
			$object_id,
			$limit
		) ) ?: [];
	}

	// -------------------------------------------------------------------------
	// Comments
	// -------------------------------------------------------------------------

	/**
	 * Return approved comments for an activity, ordered oldest-first.
	 *
	 * @return object[]
	 */
	public function get_comments( int $activity_id, int $limit = 50 ): array {
		global $wpdb;
		$table = $wpdb->prefix . 'bndc_comments';

		// Same blocked/muted exclusion the feed applies (bndc_excluded_author_ids)
		// so a blocked/muted user's comments disappear along with their posts.
		$excluded_authors = array_map( 'intval', bndc_excluded_author_ids( get_current_user_id() ) );
		$exclude_sql      = '';
		$values           = [ $activity_id ];
		if ( $excluded_authors ) {
			$exclude_sql = ' AND user_id NOT IN (' . implode( ',', array_fill( 0, count( $excluded_authors ), '%d' ) ) . ')';
			$values      = array_merge( $values, $excluded_authors );
		}
		$values[] = $limit;

		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- $exclude_sql only contains %d placeholders; every id is passed to prepare().
		return $wpdb->get_results( $wpdb->prepare(
			"SELECT * FROM {$table}
			 WHERE activity_id = %d AND status = 'approved' AND deleted_at IS NULL{$exclude_sql}
			 ORDER BY created_at ASC LIMIT %d",
			$values
		) ) ?: [];
	}

	public function get_comment( int $id ): ?object {
		global $wpdb;
		$table = $wpdb->prefix . 'bndc_comments';
		return $wpdb->get_row( $wpdb->prepare(
			"SELECT * FROM {$table} WHERE id = %d AND deleted_at IS NULL LIMIT 1",
			$id
		) );
	}

	/**
	 * Insert a new comment and increment the activity's comment_count.
	 */
	public function create_comment( int $activity_id, int $user_id, string $content, ?int $parent_id = null ): int|false {
		global $wpdb;
		$table = $wpdb->prefix . 'bndc_comments';

		$ok = $wpdb->insert( $table, [
			'activity_id'  => $activity_id,
			'user_id'      => $user_id,
			'parent_id'    => $parent_id,
			'depth'        => $parent_id ? 1 : 0,
			'content'      => $content,
			'content_html' => $content,
			'status'       => 'approved',
		], [ '%d', '%d', '%d', '%d', '%s', '%s', '%s' ] );

		if ( ! $ok ) return false;

		$comment_id = (int) $wpdb->insert_id;

		// Update denormalised count on the activity.
		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$wpdb->query( $wpdb->prepare(
			"UPDATE {$this->table} SET comment_count = comment_count + 1 WHERE id = %d",
			$activity_id
		) );

		return $comment_id;
	}

	/**
	 * Soft-delete a comment and decrement the activity's comment_count.
	 */
	public function delete_comment( int $comment_id ): void {
		global $wpdb;
		$table   = $wpdb->prefix . 'bndc_comments';
		$comment = $this->get_comment( $comment_id );
		if ( ! $comment ) return;

		$wpdb->update( $table,
			[ 'deleted_at' => current_time( 'mysql', true ), 'status' => 'deleted' ],
			[ 'id' => $comment_id ],
			[ '%s', '%s' ], [ '%d' ]
		);

		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$wpdb->query( $wpdb->prepare(
			"UPDATE {$this->table} SET comment_count = GREATEST(comment_count - 1, 0) WHERE id = %d",
			(int) $comment->activity_id
		) );
	}

	// -------------------------------------------------------------------------

	/**
	 * Remove a reaction by its ID (only if it belongs to the user).
	 */
	public function remove_reaction( int $reaction_id, int $user_id ): void {
		global $wpdb;

		$table = $wpdb->prefix . 'bndc_reactions';

		$reaction = $wpdb->get_row( $wpdb->prepare(
			"SELECT * FROM {$table} WHERE id = %d AND user_id = %d LIMIT 1",
			$reaction_id,
			$user_id
		) );

		if ( ! $reaction ) {
			return;
		}

		$wpdb->delete( $table, [ 'id' => $reaction_id, 'user_id' => $user_id ], [ '%d', '%d' ] );

		// Decrement counter.
		if ( 'activity' === $reaction->object_type ) {
			// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			$wpdb->query( $wpdb->prepare(
				"UPDATE {$this->table} SET reaction_count = GREATEST(reaction_count - 1, 0) WHERE id = %d",
				(int) $reaction->object_id
			) );
		}
	}
}
