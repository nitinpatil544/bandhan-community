<?php
/**
 * MessageRepository — database access for conversations and messages.
 *
 * @package BandhanCommunity\Modules\Messaging
 */

declare( strict_types=1 );

namespace BandhanCommunity\Modules\Messaging;

defined( 'ABSPATH' ) || exit;

use BandhanCommunity\Database\Repository;

class MessageRepository extends Repository {

	protected function get_table_name(): string {
		return 'bndc_messages';
	}

	// -------------------------------------------------------------------------
	// Archive support
	// -------------------------------------------------------------------------

	/** @var bool|null Cached result of the archived_at column check. */
	private ?bool $archive_ready = null;

	/**
	 * Whether the per-member archive column exists (migration 0036 has run).
	 *
	 * Every archive-aware query is gated on this, so if new code is ever live
	 * before the migration has run, the inbox keeps working exactly as before
	 * instead of failing on an unknown column.
	 */
	public function supports_archive(): bool {
		if ( null !== $this->archive_ready ) {
			return $this->archive_ready;
		}

		global $wpdb;
		$table = $wpdb->prefix . 'bndc_conversation_participants';

		// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
		$found = $wpdb->get_results( $wpdb->prepare( "SHOW COLUMNS FROM {$table} LIKE %s", 'archived_at' ) );

		$this->archive_ready = ! empty( $found );
		return $this->archive_ready;
	}

	// -------------------------------------------------------------------------
	// Conversations
	// -------------------------------------------------------------------------

	/**
	 * Find an existing direct conversation between two users.
	 *
	 * @return int Conversation ID, or 0 when none exists.
	 */
	public function find_conversation( int $user_a, int $user_b ): int {
		global $wpdb;

		$conv_table = $wpdb->prefix . 'bndc_conversations';
		$part_table = $wpdb->prefix . 'bndc_conversation_participants';

		return (int) $wpdb->get_var( $wpdb->prepare(
			"SELECT p1.conversation_id
			 FROM %i p1
			 JOIN %i p2 ON p2.conversation_id = p1.conversation_id AND p2.user_id = %d
			 JOIN %i c  ON c.id = p1.conversation_id AND c.type = 'direct'
			 WHERE p1.user_id = %d
			 LIMIT 1",
			$part_table,
			$part_table,
			$user_b,
			$conv_table,
			$user_a
		) );
	}

	/**
	 * Find an existing direct conversation between two users, or create one.
	 */
	public function find_or_create_conversation( int $user_a, int $user_b ): int|false {
		global $wpdb;

		$conv_table = $wpdb->prefix . 'bndc_conversations';
		$part_table = $wpdb->prefix . 'bndc_conversation_participants';

		// Look for an existing direct conversation with exactly these two users.
		$existing = $this->find_conversation( $user_a, $user_b );

		if ( $existing ) {
			return $existing;
		}

		// Create new conversation.
		// Use NOW() (DB server clock) — same timezone as messages.created_at
		// (CURRENT_TIMESTAMP). current_time('mysql', true) returns UTC which JS
		// then misreads as local time, producing a timezone-offset "5h" bug.
		// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
		$wpdb->query( "INSERT INTO {$conv_table} (type, last_activity_at) VALUES ('direct', NOW())" );

		$conv_id = (int) $wpdb->insert_id;
		if ( ! $conv_id ) return false;

		// Add both participants.
		foreach ( [ $user_a, $user_b ] as $uid ) {
			$wpdb->insert( $part_table, [
				'conversation_id' => $conv_id,
				'user_id'         => $uid,
				'joined_at'       => current_time( 'mysql', true ),
			], [ '%d', '%d', '%s' ] );
		}

		/**
		 * Fires when a new conversation is created.
		 *
		 * @since 1.0.0
		 * @param int   $conv_id      Conversation ID.
		 * @param int[] $participants Array of participant user IDs.
		 */
		do_action( 'bndc_conversation_created', $conv_id, [ $user_a, $user_b ] );

		return $conv_id;
	}

	/** Update last_activity_at and last_message_id. */
	public function touch_conversation( int $conversation_id, int $message_id ): void {
		global $wpdb;
		$table = $wpdb->prefix . 'bndc_conversations';

		// Use NOW() (DB server clock) to match messages.created_at timezone.
		// See mark_conversation_read() for a detailed explanation of why
		// current_time('mysql', true) causes a timezone-offset display bug.
		$wpdb->query( $wpdb->prepare(
			"UPDATE {$table} SET last_message_id = %d, last_activity_at = NOW() WHERE id = %d",
			$message_id,
			$conversation_id
		) );
	}

	/**
	 * Get all conversations for a user, newest first.
	 *
	 * @return array{items:object[],next_cursor:int|null}
	 */
	public function get_user_conversations( int $user_id, int $per_page = 20, int $cursor = 0, string $status = 'all' ): array {
		global $wpdb;

		$conv_table = $wpdb->prefix . 'bndc_conversations';
		$part_table = $wpdb->prefix . 'bndc_conversation_participants';
		$msg_table  = $wpdb->prefix . 'bndc_messages';

		$cursor_clause = $cursor > 0 ? $wpdb->prepare( 'AND c.id < %d', $cursor ) : '';
		$limit         = $per_page + 1;

		// $status: 'inbox' (not archived), 'archived', or 'all' (old behaviour,
		// the default so any other caller is unaffected).
		$archive_ready = $this->supports_archive();
		if ( 'archived' === $status && ! $archive_ready ) {
			return [ 'items' => [], 'next_cursor' => null ];
		}
		$archive_select = $archive_ready ? ', p.archived_at AS archived_at' : '';
		$archive_clause = '';
		if ( $archive_ready && 'inbox' === $status ) {
			$archive_clause = 'AND p.archived_at IS NULL';
		} elseif ( $archive_ready && 'archived' === $status ) {
			$archive_clause = 'AND p.archived_at IS NOT NULL';
		}

		// Join the conversation's last message so the list can show a preview
		// without an extra query per conversation.
		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$rows = $wpdb->get_results( $wpdb->prepare(
			"SELECT c.*,
			        m.content   AS last_message_content,
			        m.sender_id AS last_message_sender_id,
			        m.type      AS last_message_type{$archive_select}
			 FROM {$conv_table} c
			 JOIN {$part_table} p ON p.conversation_id = c.id AND p.user_id = %d
			 LEFT JOIN {$msg_table} m ON m.id = c.last_message_id AND m.deleted_at IS NULL
			 WHERE 1=1 {$cursor_clause} {$archive_clause}
			 ORDER BY c.last_activity_at DESC
			 LIMIT %d",
			$user_id,
			$limit
		) ) ?? [];

		$has_more    = count( $rows ) > $per_page;
		$items       = array_slice( $rows, 0, $per_page );
		$next_cursor = $has_more && $items ? (int) end( $items )->id : null;

		return [ 'items' => $items, 'next_cursor' => $next_cursor ];
	}

	public function is_participant( int $conversation_id, int $user_id ): bool {
		global $wpdb;
		$table = $wpdb->prefix . 'bndc_conversation_participants';

		return (bool) $wpdb->get_var( $wpdb->prepare(
			"SELECT 1 FROM {$table} WHERE conversation_id = %d AND user_id = %d LIMIT 1",
			$conversation_id,
			$user_id
		) );
	}

	/**
	 * Archive a conversation for ONE member (their participants row only).
	 *
	 * Idempotent: archiving an already-archived conversation changes nothing.
	 * Uses the database clock (NOW()) like the rest of this repository so all
	 * timestamps share one timezone.
	 *
	 * @return int|false Rows changed (0 or 1), or false when unsupported / on a DB error.
	 */
	public function archive_conversation( int $conversation_id, int $user_id ): int|false {
		if ( ! $this->supports_archive() ) {
			return false;
		}

		global $wpdb;
		$table = $wpdb->prefix . 'bndc_conversation_participants';

		return $wpdb->query( $wpdb->prepare(
			"UPDATE {$table} SET archived_at = NOW()
			 WHERE conversation_id = %d AND user_id = %d AND archived_at IS NULL",
			$conversation_id,
			$user_id
		) );
	}

	/**
	 * Move a conversation back to ONE member's inbox.
	 *
	 * @return int|false Rows changed (0 or 1), or false when unsupported / on a DB error.
	 */
	public function unarchive_conversation( int $conversation_id, int $user_id ): int|false {
		if ( ! $this->supports_archive() ) {
			return false;
		}

		global $wpdb;
		$table = $wpdb->prefix . 'bndc_conversation_participants';

		return $wpdb->query( $wpdb->prepare(
			"UPDATE {$table} SET archived_at = NULL
			 WHERE conversation_id = %d AND user_id = %d AND archived_at IS NOT NULL",
			$conversation_id,
			$user_id
		) );
	}

	/**
	 * Move a conversation back to the inbox of every member who had archived it
	 * (used when a new message arrives). Works for any number of participants.
	 *
	 * @return int[] User IDs whose conversation was restored (empty when none).
	 */
	public function unarchive_all_participants( int $conversation_id ): array {
		if ( ! $this->supports_archive() ) {
			return [];
		}

		global $wpdb;
		$table = $wpdb->prefix . 'bndc_conversation_participants';

		$user_ids = array_map( 'intval', (array) $wpdb->get_col( $wpdb->prepare(
			"SELECT user_id FROM {$table} WHERE conversation_id = %d AND archived_at IS NOT NULL",
			$conversation_id
		) ) );

		if ( ! $user_ids ) {
			return [];
		}

		$wpdb->query( $wpdb->prepare(
			"UPDATE {$table} SET archived_at = NULL WHERE conversation_id = %d AND archived_at IS NOT NULL",
			$conversation_id
		) );

		return $user_ids;
	}

	/** Number of conversations a member has archived. */
	public function count_archived( int $user_id ): int {
		if ( ! $this->supports_archive() ) {
			return 0;
		}

		global $wpdb;
		$table = $wpdb->prefix . 'bndc_conversation_participants';

		return (int) $wpdb->get_var( $wpdb->prepare(
			"SELECT COUNT(*) FROM {$table} WHERE user_id = %d AND archived_at IS NOT NULL",
			$user_id
		) );
	}

	/** Return the other participant's user_id for a direct conversation. */
	public function get_other_participant( int $conversation_id, int $current_user_id ): ?int {
		global $wpdb;
		$table = $wpdb->prefix . 'bndc_conversation_participants';

		$uid = $wpdb->get_var( $wpdb->prepare(
			"SELECT user_id FROM {$table} WHERE conversation_id = %d AND user_id != %d LIMIT 1",
			$conversation_id,
			$current_user_id
		) );

		return $uid ? (int) $uid : null;
	}

	public function mark_conversation_read( int $conversation_id, int $user_id ): void {
		global $wpdb;
		$table = $wpdb->prefix . 'bndc_conversation_participants';

		// Use the database clock (NOW()) so last_read_at is written in the SAME
		// timezone as messages.created_at, which defaults to CURRENT_TIMESTAMP.
		// Writing UTC here (current_time mysql gmt) while created_at is in the DB
		// server's timezone left last_read_at "behind" every message, so the
		// unread count never cleared after reading on non-UTC database servers.
		// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
		$wpdb->query(
			$wpdb->prepare(
				"UPDATE {$table} SET last_read_at = NOW() WHERE conversation_id = %d AND user_id = %d",
				$conversation_id,
				$user_id
			)
		);
	}

	/**
	 * Number of conversations with unread messages for a user.
	 *
	 * A conversation only counts as unread when it has a message from SOMEONE
	 * ELSE that is newer than the user's last_read_at. Messages the user sent
	 * themselves must not inflate their own unread count (which previously
	 * happened because last_activity_at is bumped on every sent message, so a
	 * conversation stayed "unread" to its own sender forever).
	 */
	public function get_unread_count( int $user_id, bool $include_archived = false ): int {
		global $wpdb;
		$part_table = $wpdb->prefix . 'bndc_conversation_participants';
		$msg_table  = $wpdb->prefix . 'bndc_messages';

		// Archived conversations are hidden by choice, so they do not count
		// towards the badge (unless a caller asks for them explicitly).
		$archive_clause = ( ! $include_archived && $this->supports_archive() ) ? 'AND p.archived_at IS NULL' : '';

		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		return (int) $wpdb->get_var( $wpdb->prepare(
			"SELECT COUNT(DISTINCT p.conversation_id)
			 FROM {$part_table} p
			 JOIN {$msg_table} m ON m.conversation_id = p.conversation_id
			 WHERE p.user_id = %d {$archive_clause}
			   AND m.sender_id != %d
			   AND m.deleted_at IS NULL
			   AND ( p.last_read_at IS NULL OR m.created_at > p.last_read_at )",
			$user_id,
			$user_id
		) );
	}

	/** Unread count for a specific conversation. */
	public function get_conversation_unread( int $conversation_id, int $user_id ): int {
		global $wpdb;
		$part_table = $wpdb->prefix . 'bndc_conversation_participants';
		$msg_table  = $wpdb->prefix . 'bndc_messages';

		$last_read = $wpdb->get_var( $wpdb->prepare(
			"SELECT last_read_at FROM {$part_table} WHERE conversation_id = %d AND user_id = %d",
			$conversation_id,
			$user_id
		) );

		if ( ! $last_read ) {
			return (int) $wpdb->get_var( $wpdb->prepare(
				"SELECT COUNT(*) FROM {$msg_table} WHERE conversation_id = %d AND sender_id != %d AND deleted_at IS NULL",
				$conversation_id,
				$user_id
			) );
		}

		return (int) $wpdb->get_var( $wpdb->prepare(
			"SELECT COUNT(*) FROM {$msg_table}
			 WHERE conversation_id = %d AND sender_id != %d AND created_at > %s AND deleted_at IS NULL",
			$conversation_id,
			$user_id,
			$last_read
		) );
	}

	// -------------------------------------------------------------------------
	// Messages
	// -------------------------------------------------------------------------

	/** @param array{conversation_id:int,sender_id:int,content:string,type:string} $data */
	public function create_message( array $data ): int|false {
		return $this->insert( [
			'conversation_id' => (int) $data['conversation_id'],
			'sender_id'       => (int) $data['sender_id'],
			'content'         => $data['content'],
			'type'            => $data['type'] ?? 'text',
			'status'          => 'sent',
		], [ '%d', '%d', '%s', '%s', '%s' ] );
	}

	/**
	 * Update a message's `type` column — used once its first media attachment
	 * is uploaded, so a media-only message (empty content) shows the right
	 * icon/label in the conversation list preview instead of falling back to
	 * "No messages yet".
	 */
	public function update_message_type( int $message_id, string $type ): void {
		global $wpdb;
		$wpdb->update( $this->table, [ 'type' => $type ], [ 'id' => $message_id ], [ '%s' ], [ '%d' ] );
	}

	public function get_message( int $id ): ?object {
		global $wpdb;
		return $wpdb->get_row( $wpdb->prepare(
			"SELECT * FROM {$this->table} WHERE id = %d AND deleted_at IS NULL LIMIT 1",
			$id
		) );
	}

	/** @return array{items:object[],next_cursor:int|null} */
	public function get_conversation_messages( int $conversation_id, int $per_page = 30, int $cursor = 0 ): array {
		global $wpdb;

		$cursor_clause = $cursor > 0 ? $wpdb->prepare( 'AND id < %d', $cursor ) : '';
		$limit         = $per_page + 1;

		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$rows = $wpdb->get_results( $wpdb->prepare(
			"SELECT * FROM {$this->table}
			 WHERE conversation_id = %d AND deleted_at IS NULL {$cursor_clause}
			 ORDER BY id DESC LIMIT %d",
			$conversation_id,
			$limit
		) ) ?? [];

		// Return in chronological order for display.
		$rows        = array_reverse( $rows );
		$has_more    = count( $rows ) > $per_page;
		$items       = array_slice( $rows, 0, $per_page );
		$next_cursor = $has_more && $items ? (int) $items[0]->id : null;

		return [ 'items' => $items, 'next_cursor' => $next_cursor ];
	}

	public function soft_delete_message( int $message_id, int $user_id ): bool {
		global $wpdb;

		$msg = $this->get_message( $message_id );
		if ( ! $msg || (int) $msg->sender_id !== $user_id ) return false;

		return false !== $wpdb->update(
			$this->table,
			[ 'deleted_at' => current_time( 'mysql', true ) ],
			[ 'id' => $message_id ],
			[ '%s' ],
			[ '%d' ]
		);
	}

	/**
	 * Delete a conversation for the current user only.
	 *
	 * Removes the user's participant row so the conversation no longer
	 * appears in their inbox. If no participants remain after removal,
	 * the conversation record and all its messages are also purged.
	 *
	 * @param int $conversation_id Conversation to delete.
	 * @param int $user_id         User performing the deletion.
	 * @return bool True on success, false if the user is not a participant.
	 */
	public function delete_conversation_for_user( int $conversation_id, int $user_id ): bool {
		global $wpdb;

		$part_table = $wpdb->prefix . 'bndc_conversation_participants';
		$conv_table = $wpdb->prefix . 'bndc_conversations';

		if ( ! $this->is_participant( $conversation_id, $user_id ) ) {
			return false;
		}

		// Remove this user from the conversation.
		$wpdb->delete(
			$part_table,
			[ 'conversation_id' => $conversation_id, 'user_id' => $user_id ],
			[ '%d', '%d' ]
		);

		// If no participants remain, prune the conversation and all messages.
		$remaining = (int) $wpdb->get_var( $wpdb->prepare(
			"SELECT COUNT(*) FROM {$part_table} WHERE conversation_id = %d",
			$conversation_id
		) );

		if ( 0 === $remaining ) {
			$wpdb->delete( $this->table, [ 'conversation_id' => $conversation_id ], [ '%d' ] );
			$wpdb->delete( $conv_table,  [ 'id' => $conversation_id ],              [ '%d' ] );
		}

		return true;
	}
}
