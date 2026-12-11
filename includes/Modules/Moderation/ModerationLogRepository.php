<?php
/**
 * ModerationLogRepository — what was blocked, warned or flagged, and why.
 *
 * @package BandhanCommunity\Modules\Moderation
 */

declare( strict_types=1 );

namespace BandhanCommunity\Modules\Moderation;

defined( 'ABSPATH' ) || exit;

use BandhanCommunity\Database\Repository;

class ModerationLogRepository extends Repository {

	protected function get_table_name(): string {
		return 'bndc_moderation_log';
	}

	/**
	 * Record an enforcement decision.
	 *
	 * The excerpt is already redacted by WordFilter before it reaches here —
	 * the log is read by moderators, repeatedly, and there is no reason for a
	 * slur to be reprinted in a screen someone works in all day.
	 *
	 * @param array{action:string,severity:string,term_id:int,excerpt:string,context:string,object_type?:string,object_id?:int} $entry
	 */
	public function record( array $entry ): int|false {
		return $this->insert(
			[
				'user_id'     => get_current_user_id(),
				'object_type' => (string) ( $entry['object_type'] ?? '' ),
				'object_id'   => (int) ( $entry['object_id'] ?? 0 ),
				'context'     => mb_substr( (string) $entry['context'], 0, 190 ),
				'action'      => (string) $entry['action'],
				'term_id'     => (int) $entry['term_id'],
				'severity'    => (string) $entry['severity'],
				'excerpt'     => (string) $entry['excerpt'],
				'created_at'  => gmdate( 'Y-m-d H:i:s' ),
			],
			[ '%d', '%s', '%d', '%s', '%s', '%d', '%s', '%s', '%s' ]
		);
	}

	/**
	 * @return array{items:object[],total:int}
	 */
	public function page( string $action = '', int $per_page = 30, int $paged = 1 ): array {
		global $wpdb;

		$where  = '1=1';
		$values = [];

		if ( in_array( $action, [ 'blocked', 'warned', 'flagged' ], true ) ) {
			$where    = 'action = %s';
			$values[] = $action;
		}

		$offset = max( 0, ( $paged - 1 ) * $per_page );

		$sql    = "SELECT * FROM {$this->table} WHERE {$where} ORDER BY created_at DESC LIMIT %d OFFSET %d";
		$params = array_merge( $values, [ $per_page, $offset ] );

		// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
		$items = $wpdb->get_results( $wpdb->prepare( $sql, ...$params ) );

		$count_sql = "SELECT COUNT(*) FROM {$this->table} WHERE {$where}";
		// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
		$total = (int) ( $values ? $wpdb->get_var( $wpdb->prepare( $count_sql, ...$values ) ) : $wpdb->get_var( $count_sql ) );

		return [ 'items' => is_array( $items ) ? $items : [], 'total' => $total ];
	}

	/**
	 * @return array<string,int>
	 */
	public function counts(): array {
		global $wpdb;

		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$rows = $wpdb->get_results( "SELECT action, COUNT(*) AS n FROM {$this->table} GROUP BY action" );

		$out = [ 'blocked' => 0, 'warned' => 0, 'flagged' => 0 ];

		foreach ( (array) $rows as $row ) {
			$out[ (string) $row->action ] = (int) $row->n;
		}

		return $out;
	}

	/** Housekeeping — the log is evidence, not an archive. */
	public function prune( int $days = 180 ): int {
		global $wpdb;

		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		return (int) $wpdb->query(
			$wpdb->prepare(
				"DELETE FROM {$this->table} WHERE created_at < %s",
				gmdate( 'Y-m-d H:i:s', time() - $days * DAY_IN_SECONDS )
			)
		);
	}
}
