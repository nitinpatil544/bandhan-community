<?php
/**
 * ForumRepository — database access for forums, topics, replies, and the
 * Pro-only subscription, tag and "best answer" features.
 *
 * All $wpdb access for the forum feature lives here. The free ForumModule uses
 * the forum/topic/reply methods; the Pro ForumProModule uses the subscription,
 * tag, sticky/locked and solved methods.
 *
 * @package BandhanCommunity\Modules\Forum
 */

declare( strict_types=1 );

namespace BandhanCommunity\Modules\Forum;

defined( 'ABSPATH' ) || exit;

use BandhanCommunity\Database\Repository;

class ForumRepository extends Repository {

	/**
	 * The base table for this repository is bndc_forums; topic/reply tables are
	 * referenced explicitly where needed.
	 */
	protected function get_table_name(): string {
		return 'bndc_forums';
	}

	private function topics_table(): string {
		global $wpdb;
		return $wpdb->prefix . 'bndc_topics';
	}

	private function replies_table(): string {
		global $wpdb;
		return $wpdb->prefix . 'bndc_replies';
	}

	private function subs_table(): string {
		global $wpdb;
		return $wpdb->prefix . 'bndc_topic_subscriptions';
	}

	private function tags_table(): string {
		global $wpdb;
		return $wpdb->prefix . 'bndc_topic_tags';
	}

	// -------------------------------------------------------------------------
	// Forums
	// -------------------------------------------------------------------------

	/**
	 * @param array{creator_id:int,name:string,slug:string,description?:string,parent_id?:int|null,group_id?:int|null,visibility?:string,sort_order?:int} $data
	 */
	public function create_forum( array $data ): int|false {
		return $this->insert( [
			'parent_id'   => isset( $data['parent_id'] ) ? (int) $data['parent_id'] : null,
			'group_id'    => isset( $data['group_id'] ) ? (int) $data['group_id'] : null,
			'creator_id'  => (int) $data['creator_id'],
			'name'        => $data['name'],
			'slug'        => $data['slug'],
			'description' => $data['description'] ?? '',
			'visibility'  => $data['visibility'] ?? 'public',
			'status'      => 'active',
			'sort_order'  => (int) ( $data['sort_order'] ?? 0 ),
		], [ '%d', '%d', '%d', '%s', '%s', '%s', '%s', '%s', '%d' ] );
	}

	/**
	 * Get the forum that belongs to a group (active or inactive), if any.
	 */
	public function get_group_forum( int $group_id ): ?object {
		global $wpdb;
		return $wpdb->get_row( $wpdb->prepare(
			"SELECT * FROM {$this->table} WHERE group_id = %d AND deleted_at IS NULL LIMIT 1",
			$group_id
		) );
	}

	/**
	 * Update a forum's status (e.g. 'active' / 'inactive') — used by the
	 * per-group enable/disable toggle.
	 */
	public function set_forum_status( int $forum_id, string $status ): void {
		$this->update_forum( $forum_id, [ 'status' => $status ] );
	}

	public function get_forum( int $id ): ?object {
		global $wpdb;
		return $wpdb->get_row( $wpdb->prepare(
			"SELECT * FROM {$this->table} WHERE id = %d AND deleted_at IS NULL LIMIT 1",
			$id
		) );
	}

	public function get_forum_by_slug( string $slug ): ?object {
		global $wpdb;
		return $wpdb->get_row( $wpdb->prepare(
			"SELECT * FROM {$this->table} WHERE slug = %s AND deleted_at IS NULL LIMIT 1",
			$slug
		) );
	}

	/** @param array<string,mixed> $data */
	public function update_forum( int $id, array $data ): void {
		$this->update( $data, [ 'id' => $id ] );
	}

	public function delete_forum( int $id ): void {
		$this->soft_delete( $id );
	}

	/**
	 * List active forums ordered by sort_order then name.
	 *
	 * @return object[]
	 */
	public function get_forums(): array {
		global $wpdb;
		// Group-scoped forums (group_id set) are excluded from the site-wide
		// directory — they are reached through their group instead.
		return $wpdb->get_results(
			"SELECT * FROM {$this->table}
			 WHERE status = 'active' AND deleted_at IS NULL AND group_id IS NULL
			 ORDER BY sort_order ASC, name ASC"
		) ?: [];
	}

	// -------------------------------------------------------------------------
	// Topics
	// -------------------------------------------------------------------------

	/**
	 * @param array{forum_id:int,user_id:int,title:string,slug:string,content:string,content_html:string} $data
	 */
	public function create_topic( array $data ): int|false {
		global $wpdb;

		$result = $wpdb->insert( $this->topics_table(), [
			'forum_id'         => (int) $data['forum_id'],
			'user_id'          => (int) $data['user_id'],
			'title'            => $data['title'],
			'slug'             => $data['slug'],
			'content'          => $data['content'],
			'content_html'     => $data['content_html'],
			'status'           => 'open',
			'last_activity_at' => current_time( 'mysql', true ),
		], [ '%d', '%d', '%s', '%s', '%s', '%s', '%s', '%s' ] );

		if ( false === $result ) {
			return false;
		}

		$topic_id = (int) $wpdb->insert_id;
		$this->recount_forum( (int) $data['forum_id'] );

		return $topic_id;
	}

	public function get_topic( int $id ): ?object {
		global $wpdb;
		return $wpdb->get_row( $wpdb->prepare(
			"SELECT * FROM {$this->topics_table()} WHERE id = %d AND deleted_at IS NULL LIMIT 1",
			$id
		) );
	}

	public function get_topic_by_slug( string $slug ): ?object {
		global $wpdb;
		return $wpdb->get_row( $wpdb->prepare(
			"SELECT * FROM {$this->topics_table()} WHERE slug = %s AND deleted_at IS NULL LIMIT 1",
			$slug
		) );
	}

	/** @param array<string,mixed> $data */
	public function update_topic( int $id, array $data ): void {
		global $wpdb;
		$wpdb->update( $this->topics_table(), $data, [ 'id' => $id ] );
	}

	public function delete_topic( int $id ): void {
		global $wpdb;
		$topic = $this->get_topic( $id );
		$wpdb->update(
			$this->topics_table(),
			[ 'deleted_at' => current_time( 'mysql', true ), 'status' => 'deleted' ],
			[ 'id' => $id ],
			[ '%s', '%s' ],
			[ '%d' ]
		);
		if ( $topic ) {
			$this->recount_forum( (int) $topic->forum_id );
		}
	}

	public function increment_topic_views( int $id ): void {
		global $wpdb;
		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$wpdb->query( $wpdb->prepare(
			"UPDATE {$this->topics_table()} SET view_count = view_count + 1 WHERE id = %d",
			$id
		) );
	}

	/**
	 * List topics in a forum with cursor pagination. Sticky topics float to the
	 * top of the first page (cursor = 0); subsequent pages are by recency.
	 *
	 * @param array{forum_id:int,per_page?:int,cursor?:int,search?:string} $args
	 * @return array{items:object[],next_cursor:int|null}
	 */
	public function get_topics( array $args ): array {
		global $wpdb;

		$forum_id = (int) $args['forum_id'];
		$per_page = max( 1, min( (int) ( $args['per_page'] ?? 20 ), 50 ) );
		$cursor   = (int) ( $args['cursor'] ?? 0 );
		$search   = (string) ( $args['search'] ?? '' );

		$where  = [ 't.forum_id = %d', "t.deleted_at IS NULL" ];
		$values = [ $forum_id ];

		if ( $cursor > 0 ) {
			$where[]  = 't.id < %d';
			$values[] = $cursor;
		}

		if ( '' !== $search ) {
			$where[]  = '(t.title LIKE %s OR t.content LIKE %s)';
			$like     = '%' . $wpdb->esc_like( $search ) . '%';
			$values[] = $like;
			$values[] = $like;
		}

		$where_sql = implode( ' AND ', $where );
		$values[]  = $per_page + 1;

		// On the first page, sticky topics come first.
		$order = $cursor > 0
			? 't.id DESC'
			: 't.is_sticky DESC, t.last_activity_at DESC, t.id DESC';

		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$sql = "SELECT t.* FROM {$this->topics_table()} t WHERE {$where_sql} ORDER BY {$order} LIMIT %d";

		// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
		$rows        = $wpdb->get_results( $wpdb->prepare( $sql, ...$values ) ) ?: [];
		$has_more    = count( $rows ) > $per_page;
		$items       = array_slice( $rows, 0, $per_page );
		$next_cursor = $has_more && $items ? (int) end( $items )->id : null;

		return [ 'items' => $items, 'next_cursor' => $next_cursor ];
	}

	// -------------------------------------------------------------------------
	// Replies
	// -------------------------------------------------------------------------

	/**
	 * @param array{topic_id:int,user_id:int,content:string,content_html:string,parent_id?:int|null} $data
	 */
	public function create_reply( array $data ): int|false {
		global $wpdb;

		$result = $wpdb->insert( $this->replies_table(), [
			'topic_id'     => (int) $data['topic_id'],
			'user_id'      => (int) $data['user_id'],
			'parent_id'    => isset( $data['parent_id'] ) ? (int) $data['parent_id'] : null,
			'content'      => $data['content'],
			'content_html' => $data['content_html'],
			'status'       => 'approved',
		], [ '%d', '%d', '%d', '%s', '%s', '%s' ] );

		if ( false === $result ) {
			return false;
		}

		$reply_id = (int) $wpdb->insert_id;
		$this->touch_topic_on_reply( (int) $data['topic_id'], $reply_id, (int) $data['user_id'] );

		return $reply_id;
	}

	public function get_reply( int $id ): ?object {
		global $wpdb;
		return $wpdb->get_row( $wpdb->prepare(
			"SELECT * FROM {$this->replies_table()} WHERE id = %d AND deleted_at IS NULL LIMIT 1",
			$id
		) );
	}

	/** @param array<string,mixed> $data */
	public function update_reply( int $id, array $data ): void {
		global $wpdb;
		$wpdb->update( $this->replies_table(), $data, [ 'id' => $id ] );
	}

	public function delete_reply( int $id ): void {
		global $wpdb;
		$reply = $this->get_reply( $id );
		$wpdb->update(
			$this->replies_table(),
			[ 'deleted_at' => current_time( 'mysql', true ), 'status' => 'deleted' ],
			[ 'id' => $id ],
			[ '%s', '%s' ],
			[ '%d' ]
		);
		if ( $reply ) {
			$this->recount_topic( (int) $reply->topic_id );
		}
	}

	/**
	 * Get all approved replies for a topic, oldest first.
	 *
	 * @return object[]
	 */
	public function get_replies( int $topic_id ): array {
		global $wpdb;
		return $wpdb->get_results( $wpdb->prepare(
			"SELECT * FROM {$this->replies_table()}
			 WHERE topic_id = %d AND status = 'approved' AND deleted_at IS NULL
			 ORDER BY created_at ASC, id ASC",
			$topic_id
		) ) ?: [];
	}

	/**
	 * Recipient user IDs to notify when a new reply is posted: the topic author
	 * plus everyone subscribed, excluding the replier.
	 *
	 * @return int[]
	 */
	public function get_reply_recipients( int $topic_id, int $exclude_user_id ): array {
		global $wpdb;
		$topic = $this->get_topic( $topic_id );
		if ( ! $topic ) {
			return [];
		}

		$subscribers = $wpdb->get_col( $wpdb->prepare(
			"SELECT user_id FROM {$this->subs_table()} WHERE topic_id = %d",
			$topic_id
		) ) ?: [];

		$ids = array_map( 'intval', $subscribers );
		$ids[] = (int) $topic->user_id;
		$ids = array_unique( array_filter( $ids, static fn( int $id ): bool => $id !== $exclude_user_id && $id > 0 ) );

		return array_values( $ids );
	}

	// -------------------------------------------------------------------------
	// Pro: subscriptions
	// -------------------------------------------------------------------------

	public function subscribe( int $topic_id, int $user_id ): void {
		global $wpdb;
		$wpdb->replace( $this->subs_table(), [
			'topic_id'   => $topic_id,
			'user_id'    => $user_id,
			'created_at' => current_time( 'mysql', true ),
		], [ '%d', '%d', '%s' ] );
	}

	public function unsubscribe( int $topic_id, int $user_id ): void {
		global $wpdb;
		$wpdb->delete( $this->subs_table(), [ 'topic_id' => $topic_id, 'user_id' => $user_id ], [ '%d', '%d' ] );
	}

	public function is_subscribed( int $topic_id, int $user_id ): bool {
		global $wpdb;
		return (bool) $wpdb->get_var( $wpdb->prepare(
			"SELECT 1 FROM {$this->subs_table()} WHERE topic_id = %d AND user_id = %d LIMIT 1",
			$topic_id,
			$user_id
		) );
	}

	// -------------------------------------------------------------------------
	// Pro: tags
	// -------------------------------------------------------------------------

	/** @param array<int,string> $tags */
	public function set_topic_tags( int $topic_id, array $tags ): void {
		global $wpdb;
		$wpdb->delete( $this->tags_table(), [ 'topic_id' => $topic_id ], [ '%d' ] );

		foreach ( $tags as $tag ) {
			$tag  = trim( $tag );
			if ( '' === $tag ) {
				continue;
			}
			$slug = sanitize_title( $tag );
			$wpdb->replace( $this->tags_table(), [
				'topic_id'   => $topic_id,
				'tag'        => $tag,
				'slug'       => $slug,
				'created_at' => current_time( 'mysql', true ),
			], [ '%d', '%s', '%s', '%s' ] );
		}
	}

	/** @return array<int,array{tag:string,slug:string}> */
	public function get_topic_tags( int $topic_id ): array {
		global $wpdb;
		$rows = $wpdb->get_results( $wpdb->prepare(
			"SELECT tag, slug FROM {$this->tags_table()} WHERE topic_id = %d ORDER BY tag ASC",
			$topic_id
		) ) ?: [];

		return array_map( static fn( object $r ): array => [ 'tag' => $r->tag, 'slug' => $r->slug ], $rows );
	}

	// -------------------------------------------------------------------------
	// Pro: best answer / sticky / locked
	// -------------------------------------------------------------------------

	public function mark_best_answer( int $topic_id, int $reply_id ): void {
		global $wpdb;
		// Clear any previous best answer on this topic.
		$wpdb->update( $this->replies_table(), [ 'is_best_answer' => 0 ], [ 'topic_id' => $topic_id ], [ '%d' ], [ '%d' ] );
		$wpdb->update( $this->replies_table(), [ 'is_best_answer' => 1 ], [ 'id' => $reply_id ], [ '%d' ], [ '%d' ] );
		$this->update_topic( $topic_id, [ 'is_solved' => 1, 'solved_reply_id' => $reply_id ] );
	}

	public function clear_best_answer( int $topic_id ): void {
		global $wpdb;
		$wpdb->update( $this->replies_table(), [ 'is_best_answer' => 0 ], [ 'topic_id' => $topic_id ], [ '%d' ], [ '%d' ] );
		$this->update_topic( $topic_id, [ 'is_solved' => 0, 'solved_reply_id' => null ] );
	}

	public function set_sticky( int $topic_id, bool $sticky ): void {
		$this->update_topic( $topic_id, [ 'is_sticky' => $sticky ? 1 : 0 ] );
	}

	public function set_locked( int $topic_id, bool $locked ): void {
		$this->update_topic( $topic_id, [
			'is_locked' => $locked ? 1 : 0,
			'status'    => $locked ? 'closed' : 'open',
		] );
	}

	// -------------------------------------------------------------------------
	// Pro: reply reactions (reuses the shared bndc_reactions table)
	// -------------------------------------------------------------------------

	/**
	 * Toggle a reaction on a reply. Returns the new reaction count and whether
	 * the current user now has an active reaction.
	 *
	 * @return array{count:int,reacted:bool}
	 */
	public function toggle_reply_reaction( int $reply_id, int $user_id, string $type = 'like' ): array {
		global $wpdb;
		$reactions = $wpdb->prefix . 'bndc_reactions';

		$existing = $wpdb->get_var( $wpdb->prepare(
			"SELECT id FROM {$reactions} WHERE user_id = %d AND object_type = 'forum_reply' AND object_id = %d LIMIT 1",
			$user_id,
			$reply_id
		) );

		if ( $existing ) {
			$wpdb->delete( $reactions, [ 'id' => (int) $existing ], [ '%d' ] );
			$reacted = false;
		} else {
			$wpdb->insert( $reactions, [
				'user_id'       => $user_id,
				'object_type'   => 'forum_reply',
				'object_id'     => $reply_id,
				'reaction_type' => $type,
				'created_at'    => current_time( 'mysql', true ),
			], [ '%d', '%s', '%d', '%s', '%s' ] );
			$reacted = true;
		}

		$count = (int) $wpdb->get_var( $wpdb->prepare(
			"SELECT COUNT(*) FROM {$reactions} WHERE object_type = 'forum_reply' AND object_id = %d",
			$reply_id
		) );

		$wpdb->update( $this->replies_table(), [ 'reaction_count' => $count ], [ 'id' => $reply_id ], [ '%d' ], [ '%d' ] );

		return [ 'count' => $count, 'reacted' => $reacted ];
	}

	public function user_reacted_to_reply( int $reply_id, int $user_id ): bool {
		global $wpdb;
		$reactions = $wpdb->prefix . 'bndc_reactions';
		return (bool) $wpdb->get_var( $wpdb->prepare(
			"SELECT 1 FROM {$reactions} WHERE user_id = %d AND object_type = 'forum_reply' AND object_id = %d LIMIT 1",
			$user_id,
			$reply_id
		) );
	}

	// -------------------------------------------------------------------------
	// Counters
	// -------------------------------------------------------------------------

	/**
	 * Update a topic's last-reply pointer, reply count and activity timestamp,
	 * then roll the change up to the parent forum.
	 */
	private function touch_topic_on_reply( int $topic_id, int $reply_id, int $user_id ): void {
		global $wpdb;

		$count = (int) $wpdb->get_var( $wpdb->prepare(
			"SELECT COUNT(*) FROM {$this->replies_table()} WHERE topic_id = %d AND status = 'approved' AND deleted_at IS NULL",
			$topic_id
		) );

		$wpdb->update(
			$this->topics_table(),
			[
				'reply_count'        => $count,
				'last_reply_id'      => $reply_id,
				'last_reply_user_id' => $user_id,
				'last_activity_at'   => current_time( 'mysql', true ),
			],
			[ 'id' => $topic_id ],
			[ '%d', '%d', '%d', '%s' ],
			[ '%d' ]
		);

		$topic = $this->get_topic( $topic_id );
		if ( $topic ) {
			$this->recount_forum( (int) $topic->forum_id );
		}
	}

	/** Recompute a topic's reply_count after a delete. */
	private function recount_topic( int $topic_id ): void {
		global $wpdb;
		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$wpdb->query( $wpdb->prepare(
			"UPDATE {$this->topics_table()} SET reply_count = (
				SELECT COUNT(*) FROM {$this->replies_table()}
				WHERE topic_id = %d AND status = 'approved' AND deleted_at IS NULL
			) WHERE id = %d",
			$topic_id,
			$topic_id
		) );

		$topic = $this->get_topic( $topic_id );
		if ( $topic ) {
			$this->recount_forum( (int) $topic->forum_id );
		}
	}

	/** Recompute a forum's denormalised topic_count and reply_count. */
	private function recount_forum( int $forum_id ): void {
		global $wpdb;

		$topics = (int) $wpdb->get_var( $wpdb->prepare(
			"SELECT COUNT(*) FROM {$this->topics_table()} WHERE forum_id = %d AND deleted_at IS NULL",
			$forum_id
		) );

		$replies = (int) $wpdb->get_var( $wpdb->prepare(
			"SELECT COALESCE(SUM(reply_count),0) FROM {$this->topics_table()} WHERE forum_id = %d AND deleted_at IS NULL",
			$forum_id
		) );

		$this->update_forum( $forum_id, [ 'topic_count' => $topics, 'reply_count' => $replies ] );
	}

	// -------------------------------------------------------------------------
	// Utilities
	// -------------------------------------------------------------------------

	/**
	 * Generate a slug unique within the given table (bndc_forums or bndc_topics).
	 *
	 * @param string $base  Base slug.
	 * @param string $table 'forums' or 'topics'.
	 */
	public function unique_slug( string $base, string $table = 'forums' ): string {
		global $wpdb;
		$target = 'topics' === $table ? $this->topics_table() : $this->table;
		$base   = substr( $base, 0, 180 ); // Column is VARCHAR(191); leave room for a "-N" suffix.
		$slug   = $base ?: 'item';
		$i      = 1;

		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		while ( $wpdb->get_var( $wpdb->prepare( "SELECT id FROM {$target} WHERE slug = %s LIMIT 1", $slug ) ) ) {
			$slug = $base . '-' . $i++;
		}

		return $slug;
	}

	/**
	 * Current totals across all forums (used by the admin sample-data panel).
	 *
	 * @return array{forums:int,topics:int,replies:int}
	 */
	public function count_totals(): array {
		global $wpdb;
		return [
			'forums'  => (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$this->table} WHERE deleted_at IS NULL" ),
			'topics'  => (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$this->topics_table()} WHERE deleted_at IS NULL" ),
			'replies' => (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$this->replies_table()} WHERE deleted_at IS NULL AND status = 'approved'" ),
		];
	}

	public function count_user_topics( int $user_id ): int {
		global $wpdb;
		return (int) $wpdb->get_var( $wpdb->prepare(
			"SELECT COUNT(*) FROM {$this->topics_table()} WHERE user_id = %d AND deleted_at IS NULL",
			$user_id
		) );
	}
}
