<?php
/**
 * MediaRepository — database access for media attachments.
 *
 * @package BuddyCommunity\Modules\Media
 */

declare( strict_types=1 );

namespace BuddyCommunity\Modules\Media;

use BuddyCommunity\Database\Repository;

class MediaRepository extends Repository {

	protected function get_table_name(): string {
		return 'bc_media';
	}

	/** @param array<string,mixed> $data */
	public function create( array $data ): int|false {
		return $this->insert( [
			'user_id'       => (int) $data['user_id'],
			'activity_id'   => $data['activity_id'] ?? null,
			'attachment_id' => (int) $data['attachment_id'],
			'type'          => $data['type'],
			'url'           => $data['url'],
			'thumbnail_url' => $data['thumbnail_url'] ?? $data['url'],
			'mime_type'     => $data['mime_type']     ?? null,
			'file_size'     => $data['file_size']     ?? null,
			'width'         => $data['width']         ?? null,
			'height'        => $data['height']        ?? null,
			'alt_text'      => $data['alt_text']      ?? null,
		], [ '%d', '%d', '%d', '%s', '%s', '%s', '%s', '%d', '%d', '%d', '%s' ] );
	}

	/**
	 * @param int $activity_id
	 * @return array<int, array<string,mixed>>
	 */
	public function get_by_activity( int $activity_id ): array {
		global $wpdb;

		$rows = $wpdb->get_results( $wpdb->prepare(
			"SELECT * FROM {$this->table} WHERE activity_id = %d ORDER BY sort_order ASC, id ASC",
			$activity_id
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
		$activities = $wpdb->prefix . 'bc_activities';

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
		global $wpdb;
		$wpdb->update( $this->table, [ 'activity_id' => $activity_id ], [ 'id' => $media_id ], [ '%d' ], [ '%d' ] );
	}
}
