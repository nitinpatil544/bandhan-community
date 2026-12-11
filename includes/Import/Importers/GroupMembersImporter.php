<?php
/**
 * GroupMembersImporter — bp_groups_members into bndc_group_members.
 *
 * @package BandhanCommunity\Import\Importers
 */

declare( strict_types=1 );

namespace BandhanCommunity\Import\Importers;

defined( 'ABSPATH' ) || exit;

use BandhanCommunity\Import\AbstractImporter;

class GroupMembersImporter extends AbstractImporter {

	public function step_id(): string {
		return 'group_members';
	}

	public function label(): string {
		return __( 'Group memberships', 'bandhan-community' );
	}

	public function depends_on(): array {
		return [ 'groups' ];
	}

	public function total(): int {
		$table = $this->src( 'bp_groups_members' );
		if ( null === $table ) {
			return 0;
		}

		global $wpdb;
		// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
		return (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$table}" );
	}

	public function run_batch( int $after, int $size ): array {
		$table = $this->src( 'bp_groups_members' );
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

		// Resolve every group and user for the batch in two queries rather than
		// two per row.
		$groups = $this->map->targets( 'groups', array_map( static fn( $r ) => (int) $r->group_id, $rows ) );
		$users  = $this->existing_users( array_map( static fn( $r ) => (int) $r->user_id, $rows ) );

		$dest = $this->dest( 'bndc_group_members' );

		$imported = 0;

		foreach ( $rows as $row ) {
			$source_id = (int) $row->id;

			if ( null !== $this->map->target( 'group_members', $source_id ) ) {
				continue;
			}

			$group_id = $groups[ (int) $row->group_id ] ?? 0;
			$user_id  = (int) $row->user_id;

			// A membership is meaningless without both ends. The group may be
			// unmapped because the groups step has not reached it yet, so the
			// row is left for a later pass rather than recorded as done.
			if ( ! $group_id || ! isset( $users[ $user_id ] ) ) {
				continue;
			}

			// An existing membership wins — someone may have joined in
			// Bandhan Community already, possibly with a role we should not
			// downgrade.
			// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
			$existing = (int) $wpdb->get_var( $wpdb->prepare(
				// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
				"SELECT id FROM {$dest} WHERE group_id = %d AND user_id = %d LIMIT 1",
				$group_id,
				$user_id
			) );

			if ( $existing ) {
				$this->map->record( 'group_members', $source_id, $existing );
				continue;
			}

			$role = 'member';
			if ( ! empty( $row->is_admin ) ) {
				$role = 'admin';
			} elseif ( ! empty( $row->is_mod ) ) {
				$role = 'moderator';
			}

			$status = 'active';
			if ( ! empty( $row->is_banned ) ) {
				$status = 'banned';
			} elseif ( empty( $row->is_confirmed ) ) {
				// BuddyPress uses is_confirmed for both invitations and join
				// requests; invite_sent tells them apart when it is present.
				$status = ! empty( $row->invite_sent ) ? 'invited' : 'pending';
			}

			$inserted = $wpdb->insert( $dest, [
				'group_id'  => $group_id,
				'user_id'   => $user_id,
				'role'      => $role,
				'status'    => $status,
				'joined_at' => $this->date( $row->date_modified ?? null ),
			], [ '%d', '%d', '%s', '%s', '%s' ] );

			if ( $inserted ) {
				$this->map->record( 'group_members', $source_id, (int) $wpdb->insert_id );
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
