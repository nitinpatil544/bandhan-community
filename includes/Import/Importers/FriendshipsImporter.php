<?php
/**
 * FriendshipsImporter — bp_friends into bndc_friendships.
 *
 * @package BandhanCommunity\Import\Importers
 */

declare( strict_types=1 );

namespace BandhanCommunity\Import\Importers;

defined( 'ABSPATH' ) || exit;

use BandhanCommunity\Import\AbstractImporter;

class FriendshipsImporter extends AbstractImporter {

	public function step_id(): string {
		return 'friendships';
	}

	public function label(): string {
		return __( 'Friend connections', 'bandhan-community' );
	}

	public function total(): int {
		$table = $this->src( 'bp_friends' );
		if ( null === $table ) {
			return 0;
		}

		global $wpdb;
		// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
		return (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$table}" );
	}

	public function run_batch( int $after, int $size ): array {
		$table = $this->src( 'bp_friends' );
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

		$ids = [];
		foreach ( $rows as $row ) {
			$ids[] = (int) $row->initiator_user_id;
			$ids[] = (int) $row->friend_user_id;
		}
		$users = $this->existing_users( $ids );

		$dest     = $this->dest( 'bndc_friendships' );
		$imported = 0;

		foreach ( $rows as $row ) {
			$source_id = (int) $row->id;

			if ( null !== $this->map->target( 'friendships', $source_id ) ) {
				continue;
			}

			$a = (int) $row->initiator_user_id;
			$b = (int) $row->friend_user_id;

			if ( ! isset( $users[ $a ], $users[ $b ] ) || $a === $b ) {
				continue;
			}

			// A friendship is undirected in meaning but stored directionally, so
			// check both orientations before inserting — otherwise importing
			// into a site where the pair already connected would create a
			// duplicate that shows as two entries in one member's friend list.
			// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
			$existing = (int) $wpdb->get_var( $wpdb->prepare(
				// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
				"SELECT id FROM {$dest}
				 WHERE (initiator_id = %d AND friend_id = %d)
				    OR (initiator_id = %d AND friend_id = %d)
				 LIMIT 1",
				$a, $b, $b, $a
			) );

			if ( $existing ) {
				$this->map->record( 'friendships', $source_id, $existing );
				continue;
			}

			$inserted = $wpdb->insert( $dest, [
				'initiator_id' => $a,
				'friend_id'    => $b,
				'status'       => ! empty( $row->is_confirmed ) ? 'accepted' : 'pending',
				'created_at'   => $this->date( $row->date_created ?? null ),
			], [ '%d', '%d', '%s', '%s' ] );

			if ( $inserted ) {
				$this->map->record( 'friendships', $source_id, (int) $wpdb->insert_id );
				$imported++;
			}
		}

		return [
			'processed' => count( $rows ),
			'imported'  => $imported,
			'cursor'    => (int) end( $rows )->id,
		];
	}
}
