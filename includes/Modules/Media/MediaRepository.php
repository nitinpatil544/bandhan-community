<?php
/**
 * MediaRepository — database access for media attachments.
 *
 * @package BandhanCommunity\Modules\Media
 */

declare( strict_types=1 );

namespace BandhanCommunity\Modules\Media;

defined( 'ABSPATH' ) || exit;

use BandhanCommunity\Database\Repository;

class MediaRepository extends Repository {

	protected function get_table_name(): string {
		return 'bndc_media';
	}

	/**
	 * @param array<string,mixed> $data Accepts exactly one context id —
	 *                                  activity_id, comment_id, topic_id,
	 *                                  reply_id, or message_id — the rest
	 *                                  default to null.
	 */
	public function create( array $data ): int|false {
		return $this->insert( [
			'user_id'       => (int) $data['user_id'],
			'activity_id'   => $data['activity_id'] ?? null,
			'comment_id'    => $data['comment_id']   ?? null,
			'topic_id'      => $data['topic_id']     ?? null,
			'reply_id'      => $data['reply_id']     ?? null,
			'message_id'    => $data['message_id']   ?? null,
			'attachment_id' => (int) $data['attachment_id'],
			'type'          => $data['type'],
			'url'           => $data['url'],
			'thumbnail_url' => $data['thumbnail_url'] ?? $data['url'],
			'mime_type'     => $data['mime_type']     ?? null,
			'file_size'     => $data['file_size']     ?? null,
			'width'         => $data['width']         ?? null,
			'height'        => $data['height']        ?? null,
			'alt_text'      => $data['alt_text']      ?? null,
		], [ '%d', '%d', '%d', '%d', '%d', '%d', '%d', '%s', '%s', '%s', '%s', '%d', '%d', '%d', '%s' ] );
	}

	/**
	 * @param int $activity_id
	 * @return array<int, array<string,mixed>>
	 */
	public function get_by_activity( int $activity_id ): array {
		return $this->get_by_context( 'activity_id', $activity_id );
	}

	/**
	 * @param int $comment_id
	 * @return array<int, array<string,mixed>>
	 */
	public function get_by_comment( int $comment_id ): array {
		return $this->get_by_context( 'comment_id', $comment_id );
	}

	/**
	 * @param int $topic_id
	 * @return array<int, array<string,mixed>>
	 */
	public function get_by_topic( int $topic_id ): array {
		return $this->get_by_context( 'topic_id', $topic_id );
	}

	/**
	 * @param int $reply_id
	 * @return array<int, array<string,mixed>>
	 */
	public function get_by_reply( int $reply_id ): array {
		return $this->get_by_context( 'reply_id', $reply_id );
	}

	/**
	 * @param int $message_id
	 * @return array<int, array<string,mixed>>
	 */
	public function get_by_message( int $message_id ): array {
		return $this->get_by_context( 'message_id', $message_id );
	}

	/**
	 * Shared lookup for any of the single-value context columns
	 * (activity_id, comment_id, topic_id, reply_id, message_id).
	 *
	 * @param string $column      Context column name (never user input).
	 * @param int    $context_id  Context row id.
	 * @return array<int, array<string,mixed>>
	 */
	private function get_by_context( string $column, int $context_id ): array {
		global $wpdb;

		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$rows = $wpdb->get_results( $wpdb->prepare(
			"SELECT * FROM {$this->table} WHERE {$column} = %d ORDER BY sort_order ASC, id ASC",
			$context_id
		) ) ?? [];

		return array_map( static function ( object $row ): array {
			return [
				'id'            => (int) $row->id,
				'type'          => $row->type,
				'url'           => $row->url,
				'thumbnail_url' => $row->thumbnail_url,
				'mime_type'     => $row->mime_type,
				'width'         => $row->width ? (int) $row->width : null,
				'height'        => $row->height ? (int) $row->height : null,
				'alt_text'      => $row->alt_text ?? '',
				'file_size'     => $row->file_size ? (int) $row->file_size : null,
				'attachment_id' => (int) $row->attachment_id,
				'user_id'       => (int) $row->user_id,
			];
		}, $rows );
	}

	/**
	 * List all media uploaded by a user, newest first.
	 *
	 * @param int   $user_id User ID.
	 * @param array{per_page?:int, cursor?:int, type?:string} $args
	 * @return array{items: array<int, array<string,mixed>>, next_cursor: int|null}
	 */
	public function get_by_user( int $user_id, array $args = [] ): array {
		global $wpdb;

		$per_page = max( 1, min( 50, (int) ( $args['per_page'] ?? 24 ) ) );
		$cursor   = (int) ( $args['cursor'] ?? 0 );
		$type     = isset( $args['type'] ) ? (string) $args['type'] : '';

		$where  = 'user_id = %d';
		$values = [ $user_id ];

		if ( '' !== $type && array_key_exists( $type, [ 'photo' => 1, 'video' => 1, 'gif' => 1 ] ) ) {
			$where   .= ' AND type = %s';
			$values[] = $type;
		}
		// Cursor = last seen id; rows are ordered by id DESC.
		if ( $cursor > 0 ) {
			$where   .= ' AND id < %d';
			$values[] = $cursor;
		}

		$values[] = $per_page + 1; // Fetch one extra to detect "has more".

		$rows = $wpdb->get_results( $wpdb->prepare(
			"SELECT * FROM {$this->table} WHERE {$where} ORDER BY id DESC LIMIT %d",
			$values
		) ) ?: [];

		return $this->paginate_rows( $rows, $per_page );
	}

	/**
	 * List all media posted within a group (via its activities), newest first.
	 *
	 * @param int   $group_id Group ID.
	 * @param array{per_page?:int, cursor?:int, type?:string} $args
	 * @return array{items: array<int, array<string,mixed>>, next_cursor: int|null}
	 */
	public function get_by_group( int $group_id, array $args = [] ): array {
		global $wpdb;

		$per_page   = max( 1, min( 50, (int) ( $args['per_page'] ?? 24 ) ) );
		$cursor     = (int) ( $args['cursor'] ?? 0 );
		$type       = isset( $args['type'] ) ? (string) $args['type'] : '';
		$activities = $wpdb->prefix . 'bndc_activities';

		$where  = 'a.group_id = %d';
		$values = [ $group_id ];

		if ( '' !== $type && array_key_exists( $type, [ 'photo' => 1, 'video' => 1, 'gif' => 1 ] ) ) {
			$where   .= ' AND m.type = %s';
			$values[] = $type;
		}
		if ( $cursor > 0 ) {
			$where   .= ' AND m.id < %d';
			$values[] = $cursor;
		}

		$values[] = $per_page + 1;

		$rows = $wpdb->get_results( $wpdb->prepare(
			"SELECT m.* FROM {$this->table} m
			 INNER JOIN {$activities} a ON a.id = m.activity_id
			 WHERE {$where} ORDER BY m.id DESC LIMIT %d",
			$values
		) ) ?: [];

		return $this->paginate_rows( $rows, $per_page );
	}

	/**
	 * Map raw rows to the public media shape and compute the next cursor.
	 *
	 * @param array<int, object> $rows
	 * @param int                $per_page
	 * @return array{items: array<int, array<string,mixed>>, next_cursor: int|null}
	 */
	private function paginate_rows( array $rows, int $per_page ): array {
		$has_more = count( $rows ) > $per_page;
		if ( $has_more ) {
			array_pop( $rows );
		}

		$items = array_map( static function ( object $row ): array {
			return [
				'id'            => (int) $row->id,
				'type'          => $row->type,
				'url'           => $row->url,
				'thumbnail_url' => $row->thumbnail_url ?: $row->url,
				'mime_type'     => $row->mime_type,
				'width'         => $row->width ? (int) $row->width : null,
				'height'        => $row->height ? (int) $row->height : null,
				'alt_text'      => $row->alt_text ?? '',
				'file_size'     => $row->file_size ? (int) $row->file_size : null,
				'user_id'       => (int) $row->user_id,
				'activity_id'   => $row->activity_id ? (int) $row->activity_id : null,
			];
		}, $rows );

		$next_cursor = $has_more && ! empty( $items )
			? (int) $items[ count( $items ) - 1 ]['id']
			: null;

		return [ 'items' => $items, 'next_cursor' => $next_cursor ];
	}

	/**
	 * Attach a media item to an activity (set activity_id after activity creation).
	 */
	public function attach_to_activity( int $media_id, int $activity_id ): void {
		$this->attach_to( 'activity_id', $media_id, $activity_id );
	}

	/** Attach a media item to a comment (set comment_id after comment creation). */
	public function attach_to_comment( int $media_id, int $comment_id ): void {
		$this->attach_to( 'comment_id', $media_id, $comment_id );
	}

	/** Attach a media item to a forum topic (set topic_id after topic creation). */
	public function attach_to_topic( int $media_id, int $topic_id ): void {
		$this->attach_to( 'topic_id', $media_id, $topic_id );
	}

	/** Attach a media item to a forum reply (set reply_id after reply creation). */
	public function attach_to_reply( int $media_id, int $reply_id ): void {
		$this->attach_to( 'reply_id', $media_id, $reply_id );
	}

	/** Attach a media item to a message (set message_id after message creation). */
	public function attach_to_message( int $media_id, int $message_id ): void {
		$this->attach_to( 'message_id', $media_id, $message_id );
	}

	private function attach_to( string $column, int $media_id, int $context_id ): void {
		global $wpdb;
		$wpdb->update( $this->table, [ $column => $context_id ], [ 'id' => $media_id ], [ '%d' ], [ '%d' ] );
	}

	/**
	 * Delete every media row (and its WP attachment) for a given context —
	 * used when a comment/topic/reply/message/activity is deleted.
	 *
	 * @param string $column     One of activity_id, comment_id, topic_id, reply_id, message_id.
	 * @param int    $context_id Context row id.
	 */
	public function delete_by_context( string $column, int $context_id ): void {
		global $wpdb;

		if ( ! in_array( $column, [ 'activity_id', 'comment_id', 'topic_id', 'reply_id', 'message_id' ], true ) ) {
			return;
		}

		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$rows = $wpdb->get_results( $wpdb->prepare(
			"SELECT id, attachment_id FROM {$this->table} WHERE {$column} = %d",
			$context_id
		) ) ?: [];

		foreach ( $rows as $row ) {
			wp_delete_attachment( (int) $row->attachment_id, true );
		}

		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$wpdb->query( $wpdb->prepare( "DELETE FROM {$this->table} WHERE {$column} = %d", $context_id ) );
	}

	/**
	 * Delete every media row (and its WP attachment) attached to any message
	 * in a conversation — used when a whole conversation is deleted, since
	 * individual messages aren't deleted one at a time.
	 */
	public function delete_by_conversation( int $conversation_id ): void {
		global $wpdb;
		$messages = $wpdb->prefix . 'bndc_messages';

		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$rows = $wpdb->get_results( $wpdb->prepare(
			"SELECT m.id, m.attachment_id FROM {$this->table} m
			 INNER JOIN {$messages} msg ON msg.id = m.message_id
			 WHERE msg.conversation_id = %d",
			$conversation_id
		) ) ?: [];

		if ( ! $rows ) {
			return;
		}

		foreach ( $rows as $row ) {
			wp_delete_attachment( (int) $row->attachment_id, true );
		}

		$ids = array_map( static fn( object $r ): int => (int) $r->id, $rows );
		$placeholders = implode( ',', array_fill( 0, count( $ids ), '%d' ) );
		// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
		$wpdb->query( $wpdb->prepare( "DELETE FROM {$this->table} WHERE id IN ({$placeholders})", ...$ids ) );
	}
}
