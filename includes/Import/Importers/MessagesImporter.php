<?php
/**
 * MessagesImporter — bp_messages_messages into conversations and messages.
 *
 * BuddyPress groups private messages by thread_id, with participants listed
 * separately in bp_messages_recipients. Bandhan Community models the same shape as
 * a conversation with participants, so a thread becomes a conversation the
 * first time one of its messages is seen.
 *
 * Paging is by message ID rather than by thread, because a thread can be
 * arbitrarily long and batching must stay bounded. Conversations are therefore
 * created lazily and reused across batches through the map.
 *
 * @package BandhanCommunity\Import\Importers
 */

declare( strict_types=1 );

namespace BandhanCommunity\Import\Importers;

defined( 'ABSPATH' ) || exit;

use BandhanCommunity\Import\AbstractImporter;

class MessagesImporter extends AbstractImporter {

	public function step_id(): string {
		return 'messages';
	}

	public function label(): string {
		return __( 'Private messages', 'bandhan-community' );
	}

	public function total(): int {
		$table = $this->src( 'bp_messages_messages' );
		if ( null === $table ) {
			return 0;
		}

		global $wpdb;
		// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
		return (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$table}" );
	}

	public function run_batch( int $after, int $size ): array {
		$table = $this->src( 'bp_messages_messages' );
		if ( null === $table ) {
			return $this->nothing( $after );
		}

		global $wpdb;

		// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
		$rows = $wpdb->get_results( $wpdb->prepare(
			// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			"SELECT * FROM {$table} WHERE id > %d ORDER BY id ASC LIMIT %d",
			$after,
			$size
		) );

		if ( empty( $rows ) ) {
			return $this->nothing( $after );
		}

		$users = $this->existing_users( array_map( static fn( $r ) => (int) $r->sender_id, $rows ) );

		$messages_dest      = $this->dest( 'bndc_messages' );
		$conversations_dest = $this->dest( 'bndc_conversations' );
		$imported           = 0;

		foreach ( $rows as $row ) {
			$source_id = (int) $row->id;

			if ( null !== $this->map->target( 'messages', $source_id ) ) {
				continue;
			}

			$sender_id = (int) $row->sender_id;
			if ( ! isset( $users[ $sender_id ] ) ) {
				continue;
			}

			$conversation_id = $this->conversation_for_thread( (int) $row->thread_id );
			if ( ! $conversation_id ) {
				continue;
			}

			// BuddyPress carries a subject per message; Bandhan Community keeps a
			// title on the conversation instead. Prepending the subject to the
			// body would repeat it on every message in the thread, so it is kept
			// only where it belongs — on the conversation, set at creation.
			$content = (string) $row->message;
			if ( '' === trim( wp_strip_all_tags( $content ) ) ) {
				continue;
			}

			$sent_at = $this->date( $row->date_sent ?? null );

			$inserted = $wpdb->insert( $messages_dest, [
				'conversation_id' => $conversation_id,
				'sender_id'       => $sender_id,
				'content'         => $content,
				'type'            => 'text',
				'created_at'      => $sent_at,
			], [ '%d', '%d', '%s', '%s', '%s' ] );

			if ( $inserted ) {
				$message_id = (int) $wpdb->insert_id;
				$this->map->record( 'messages', $source_id, $message_id );
				$imported++;

				// Keep the conversation's last-activity pointers current so the
				// inbox orders imported threads correctly.
				$wpdb->update(
					$conversations_dest,
					[ 'last_message_id' => $message_id, 'last_activity_at' => $sent_at ],
					[ 'id' => $conversation_id ],
					[ '%d', '%s' ],
					[ '%d' ]
				);
			}
		}

		return [
			'processed' => count( $rows ),
			'imported'  => $imported,
			'cursor'    => (int) end( $rows )->id,
		];
	}

	/**
	 * Find or create the conversation for a BuddyPress thread.
	 *
	 * Returns 0 when the thread has fewer than two surviving participants —
	 * a conversation with one member is not reachable in the UI and would sit
	 * in the database as an orphan.
	 */
	private function conversation_for_thread( int $thread_id ): int {
		$existing = $this->map->target( 'conversations', $thread_id );
		if ( null !== $existing ) {
			return $existing;
		}

		$recipients_table = $this->src( 'bp_messages_recipients' );
		$messages_table   = $this->src( 'bp_messages_messages' );
		if ( null === $recipients_table || null === $messages_table ) {
			return 0;
		}

		global $wpdb;

		// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
		$participant_ids = $wpdb->get_col( $wpdb->prepare(
			// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			"SELECT DISTINCT user_id FROM {$recipients_table} WHERE thread_id = %d",
			$thread_id
		) );

		$participant_ids = array_map( 'intval', is_array( $participant_ids ) ? $participant_ids : [] );
		$existing_users  = $this->existing_users( $participant_ids );
		$participant_ids = array_values( array_filter(
			$participant_ids,
			static fn( int $id ): bool => isset( $existing_users[ $id ] )
		) );

		if ( count( $participant_ids ) < 2 ) {
			return 0;
		}

		// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
		$first = $wpdb->get_row( $wpdb->prepare(
			// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			"SELECT subject, date_sent FROM {$messages_table} WHERE thread_id = %d ORDER BY id ASC LIMIT 1",
			$thread_id
		) );

		$is_group = count( $participant_ids ) > 2;
		$subject  = $first ? trim( (string) $first->subject ) : '';

		$conversations_dest = $this->dest( 'bndc_conversations' );

		$inserted = $wpdb->insert( $conversations_dest, [
			'type'             => $is_group ? 'group' : 'direct',
			// A one-to-one conversation shows the other person's name in the UI,
			// so a stored title would only get in the way.
			'title'            => ( $is_group && '' !== $subject ) ? $subject : null,
			'last_activity_at' => $this->date( $first->date_sent ?? null ),
			'created_at'       => $this->date( $first->date_sent ?? null ),
		], [ '%s', '%s', '%s', '%s' ] );

		if ( ! $inserted ) {
			return 0;
		}

		$conversation_id = (int) $wpdb->insert_id;
		$this->map->record( 'conversations', $thread_id, $conversation_id );

		$participants_dest = $this->dest( 'bndc_conversation_participants' );

		foreach ( $participant_ids as $user_id ) {
			$wpdb->insert( $participants_dest, [
				'conversation_id' => $conversation_id,
				'user_id'         => $user_id,
				'joined_at'       => $this->date( $first->date_sent ?? null ),
			], [ '%d', '%d', '%s' ] );
		}

		return $conversation_id;
	}
}
