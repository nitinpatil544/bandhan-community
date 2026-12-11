<?php
/**
 * GroupsImporter — bp_groups into bndc_groups.
 *
 * @package BandhanCommunity\Import\Importers
 */

declare( strict_types=1 );

namespace BandhanCommunity\Import\Importers;

defined( 'ABSPATH' ) || exit;

use BandhanCommunity\Import\AbstractImporter;

class GroupsImporter extends AbstractImporter {

	public function step_id(): string {
		return 'groups';
	}

	public function label(): string {
		return __( 'Groups', 'bandhan-community' );
	}

	public function total(): int {
		$table = $this->src( 'bp_groups' );
		if ( null === $table ) {
			return 0;
		}

		global $wpdb;
		// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
		return (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$table}" );
	}

	public function run_batch( int $after, int $size ): array {
		$table = $this->src( 'bp_groups' );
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

		$dest    = $this->dest( 'bndc_groups' );
		$members = $this->src( 'bp_groups_members' );
		$users   = $this->existing_users( array_map( static fn( $r ) => (int) $r->creator_id, $rows ) );

		$imported = 0;

		foreach ( $rows as $row ) {
			$source_id = (int) $row->id;

			// Skip-duplicates policy: anything already mapped stays as it is.
			if ( null !== $this->map->target( 'groups', $source_id ) ) {
				continue;
			}

			// A group whose creator no longer exists is reassigned rather than
			// skipped — the members and their conversations still matter, and a
			// group is not really "authored" the way a post is.
			$creator = isset( $users[ (int) $row->creator_id ] ) ? (int) $row->creator_id : 0;

			// Counting members up front is cheaper and more accurate than
			// incrementing as the member step runs, which would be wrong for
			// anyone who imports groups but skips members.
			$member_count = 0;
			if ( null !== $members ) {
				// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
				$member_count = (int) $wpdb->get_var( $wpdb->prepare(
					// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
					"SELECT COUNT(*) FROM {$members} WHERE group_id = %d AND is_confirmed = 1 AND is_banned = 0",
					$source_id
				) );
			}

			$visibility = in_array( (string) $row->status, [ 'public', 'private', 'hidden' ], true )
				? (string) $row->status
				: 'public';

			$inserted = $wpdb->insert( $dest, [
				'creator_id'   => $creator,
				'name'         => (string) $row->name,
				'slug'         => $this->unique_slug( $dest, (string) $row->slug ),
				'description'  => (string) ( $row->description ?? '' ),
				'visibility'   => $visibility,
				'status'       => 'active',
				'member_count' => $member_count,
				'created_at'   => $this->date( $row->date_created ?? null ),
			], [ '%d', '%s', '%s', '%s', '%s', '%s', '%d', '%s' ] );

			if ( $inserted ) {
				$this->map->record( 'groups', $source_id, (int) $wpdb->insert_id );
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
