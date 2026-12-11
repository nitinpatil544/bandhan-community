<?php
/**
 * ModerationRepository — database access for content reports.
 *
 * @package BandhanCommunity\Modules\Moderation
 */

declare( strict_types=1 );

namespace BandhanCommunity\Modules\Moderation;

defined( 'ABSPATH' ) || exit;

use BandhanCommunity\Database\Repository;

class ModerationRepository extends Repository {

	protected function get_table_name(): string {
		return 'bndc_reports';
	}

	/**
	 * @param array{reporter_id:int,object_type:string,object_id:int,reason:string,details:string} $data
	 */
	public function create_report( array $data ): int|false {
		return $this->insert( [
			'reporter_id' => (int) $data['reporter_id'],
			'object_type' => $data['object_type'],
			'object_id'   => (int) $data['object_id'],
			'reason'      => $data['reason'],
			'details'     => $data['details'] ?? '',
			'status'      => 'pending',
		], [ '%d', '%s', '%d', '%s', '%s', '%s' ] );
	}

	public function get_report( int $id ): ?object {
		global $wpdb;
		return $wpdb->get_row( $wpdb->prepare(
			"SELECT * FROM {$this->table} WHERE id = %d LIMIT 1",
			$id
		) );
	}

	public function has_existing_report( int $reporter_id, string $object_type, int $object_id ): bool {
		global $wpdb;
		return (bool) $wpdb->get_var( $wpdb->prepare(
			"SELECT id FROM {$this->table}
			 WHERE reporter_id = %d AND object_type = %s AND object_id = %d AND status = 'pending'
			 LIMIT 1",
			$reporter_id,
			$object_type,
			$object_id
		) );
	}

	/**
	 * @param array{status:string,per_page:int} $args
	 * @return object[]
	 */
	public function get_reports( array $args ): array {
		global $wpdb;

		$status   = in_array( $args['status'] ?? 'pending', [ 'pending', 'resolved', 'dismissed' ], true )
			? $args['status'] : 'pending';
		$per_page = min( (int) ( $args['per_page'] ?? 20 ), 100 );

		return $wpdb->get_results( $wpdb->prepare(
			"SELECT * FROM {$this->table} WHERE status = %s ORDER BY id DESC LIMIT %d",
			$status,
			$per_page
		) ) ?? [];
	}

	public function resolve_report( int $id, int $moderator_id, string $action ): void {
		// Map the action to a stored status. The admin UI sends 'resolve' or
		// 'dismiss' (and 'delete_content' deletes then resolves).
		if ( 'pending' === $action ) {
			$status = 'pending';
		} elseif ( in_array( $action, [ 'dismiss', 'dismissed' ], true ) ) {
			$status = 'dismissed';
		} else {
			$status = 'resolved';
		}

		$this->update(
			[
				'status'      => $status,
				'resolved_by' => $moderator_id,
				'resolved_at' => current_time( 'mysql', true ),
			],
			[ 'id' => $id ],
			[ '%s', '%d', '%s' ],
			[ '%d' ]
		);
	}

	public function count_pending_reports(): int {
		return $this->count( [ 'status' => 'pending' ] );
	}
}
