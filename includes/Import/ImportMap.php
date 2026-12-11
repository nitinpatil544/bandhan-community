<?php
/**
 * ImportMap — records which source row produced which Bandhan Community row.
 *
 * See migration 0029 for why this exists. In short: it is what makes the
 * import idempotent, resumable, referential and reversible.
 *
 * @package BandhanCommunity\Import
 */

declare( strict_types=1 );

namespace BandhanCommunity\Import;

defined( 'ABSPATH' ) || exit;

class ImportMap {

	/**
	 * Fallback source id.
	 *
	 * Every row imported before the adapter layer existed was written with this
	 * value, so it must keep resolving to BuddyPress or those sites lose the
	 * ledger their migration can be rolled back with.
	 */
	public const SOURCE = 'buddypress';

	private string $table;

	/** Which source's rows this instance reads and writes. */
	private string $source;

	/**
	 * @param string $source Source id; defaults to whichever source is active,
	 *                       falling back to BuddyPress so existing rows and
	 *                       existing callers behave exactly as before.
	 */
	public function __construct( string $source = '' ) {
		global $wpdb;

		$this->table = $wpdb->prefix . 'bndc_import_map';

		if ( '' === $source ) {
			$active = SourceRegistry::active();
			$source = $active ? $active->id() : self::SOURCE;
		}

		$this->source = $source;
	}

	/** The source id this map is scoped to. */
	public function source(): string {
		return $this->source;
	}

	/**
	 * Record a mapping.
	 *
	 * Uses INSERT IGNORE against the UNIQUE key rather than checking first,
	 * because two overlapping batches (a retried request, say) would both pass
	 * a check-then-insert and create duplicates. Returns false when the row was
	 * already mapped, which callers treat as "someone else did this".
	 */
	public function record( string $object_type, int $source_id, int $target_id ): bool {
		global $wpdb;

		// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
		$affected = $wpdb->query( $wpdb->prepare(
			"INSERT IGNORE INTO {$this->table} (source, object_type, source_id, target_id, imported_at)
			 VALUES (%s, %s, %d, %d, %s)",
			$this->source,
			$object_type,
			$source_id,
			$target_id,
			current_time( 'mysql', true )
		) );

		return (int) $affected > 0;
	}

	/** Resolve a source ID to the row it created, or null when unmapped. */
	public function target( string $object_type, int $source_id ): ?int {
		global $wpdb;

		$id = $wpdb->get_var( $wpdb->prepare(
			"SELECT target_id FROM {$this->table}
			 WHERE source = %s AND object_type = %s AND source_id = %d LIMIT 1",
			$this->source,
			$object_type,
			$source_id
		) );

		return null === $id ? null : (int) $id;
	}

	/**
	 * Resolve many source IDs at once.
	 *
	 * Importers work in batches and would otherwise issue one query per row —
	 * the classic N+1 that makes a large import crawl.
	 *
	 * @param int[] $source_ids
	 * @return array<int,int> source_id => target_id
	 */
	public function targets( string $object_type, array $source_ids ): array {
		$source_ids = array_values( array_unique( array_map( 'intval', $source_ids ) ) );
		if ( ! $source_ids ) {
			return [];
		}

		global $wpdb;

		$placeholders = implode( ',', array_fill( 0, count( $source_ids ), '%d' ) );
		$sql = $wpdb->prepare(
			// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			"SELECT source_id, target_id FROM {$this->table}
			 WHERE source = %s AND object_type = %s AND source_id IN ({$placeholders})",
			array_merge( [ $this->source, $object_type ], $source_ids )
		);

		// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
		$rows = $wpdb->get_results( $sql );

		$map = [];
		foreach ( is_array( $rows ) ? $rows : [] as $row ) {
			$map[ (int) $row->source_id ] = (int) $row->target_id;
		}

		return $map;
	}

	/** How many rows of a given type have been imported. */
	public function count( string $object_type ): int {
		global $wpdb;

		return (int) $wpdb->get_var( $wpdb->prepare(
			"SELECT COUNT(*) FROM {$this->table} WHERE source = %s AND object_type = %s",
			$this->source,
			$object_type
		) );
	}

	/**
	 * Highest source ID imported for a type.
	 *
	 * Batches page by source ID rather than by OFFSET. Offset pagination
	 * re-reads and re-skips everything before it on each batch, which turns a
	 * large import into an O(n^2) crawl, and shifts underneath you if rows are
	 * added to the source mid-import.
	 */
	public function high_water( string $object_type ): int {
		global $wpdb;

		return (int) $wpdb->get_var( $wpdb->prepare(
			"SELECT COALESCE(MAX(source_id), 0) FROM {$this->table} WHERE source = %s AND object_type = %s",
			$this->source,
			$object_type
		) );
	}

	/**
	 * All target IDs for a type, for rollback.
	 *
	 * @return int[]
	 */
	public function target_ids( string $object_type, int $limit = 1000 ): array {
		global $wpdb;

		$rows = $wpdb->get_col( $wpdb->prepare(
			"SELECT target_id FROM {$this->table}
			 WHERE source = %s AND object_type = %s ORDER BY id ASC LIMIT %d",
			$this->source,
			$object_type,
			$limit
		) );

		return array_map( 'intval', is_array( $rows ) ? $rows : [] );
	}

	/** Forget mappings for a type — used after rollback has deleted the rows. */
	public function forget( string $object_type, array $target_ids = [] ): void {
		global $wpdb;

		if ( ! $target_ids ) {
			$wpdb->delete( $this->table, [ 'source' => $this->source, 'object_type' => $object_type ], [ '%s', '%s' ] );
			return;
		}

		$ids = array_map( 'intval', $target_ids );
		$placeholders = implode( ',', array_fill( 0, count( $ids ), '%d' ) );

		// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
		$wpdb->query( $wpdb->prepare(
			// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			"DELETE FROM {$this->table}
			 WHERE source = %s AND object_type = %s AND target_id IN ({$placeholders})",
			array_merge( [ $this->source, $object_type ], $ids )
		) );
	}

	/** Whether anything at all has been imported. */
	public function has_any(): bool {
		global $wpdb;

		return (int) $wpdb->get_var( $wpdb->prepare(
			"SELECT COUNT(*) FROM {$this->table} WHERE source = %s LIMIT 1",
			$this->source
		) ) > 0;
	}

	/**
	 * Per-type totals, for the progress UI.
	 *
	 * @return array<string,int>
	 */
	public function summary(): array {
		global $wpdb;

		$rows = $wpdb->get_results( $wpdb->prepare(
			"SELECT object_type, COUNT(*) AS total FROM {$this->table}
			 WHERE source = %s GROUP BY object_type",
			$this->source
		) );

		$out = [];
		foreach ( is_array( $rows ) ? $rows : [] as $row ) {
			$out[ (string) $row->object_type ] = (int) $row->total;
		}

		return $out;
	}
}
