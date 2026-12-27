<?php
/**
 * Abstract base Repository — provides safe, reusable database helpers.
 *
 * All module repositories extend this class. Direct $wpdb usage lives here
 * only — business logic classes never touch $wpdb directly.
 *
 * @package BandhanCommunity\Database
 */

declare( strict_types=1 );

namespace BandhanCommunity\Database;

defined( 'ABSPATH' ) || exit;

/**
 * Abstract class Repository
 */
abstract class Repository {

	/**
	 * Full table name including WordPress prefix.
	 */
	protected string $table;

	public function __construct() {
		global $wpdb;
		$this->table = $wpdb->prefix . $this->get_table_name();
	}

	/**
	 * Return the table name without WordPress prefix (e.g. 'bndc_activities').
	 */
	abstract protected function get_table_name(): string;

	/**
	 * Strip anything that is not a column-name character.
	 *
	 * Identifiers are passed to $wpdb->prepare() via the %i placeholder; this
	 * strips unexpected characters as defence in depth before they reach it.
	 *
	 * @since 1.0.0
	 */
	protected static function safe_column( string $column ): string {
		return (string) preg_replace( '/[^a-zA-Z0-9_]/', '', $column );
	}

	// -------------------------------------------------------------------------
	// Core CRUD
	// -------------------------------------------------------------------------

	/**
	 * Insert a row and return the new ID.
	 *
	 * @param array<string, mixed>        $data    Column → value map.
	 * @param array<int, string>|string[] $formats printf-style format strings.
	 * @return int|false New row ID, or false on failure.
	 */
	protected function insert( array $data, array $formats = [] ): int|false {
		global $wpdb;

		$result = $wpdb->insert( $this->table, $data, $formats ?: null );

		if ( false === $result ) {
			return false;
		}

		return (int) $wpdb->insert_id;
	}

	/**
	 * Update rows matching $where.
	 *
	 * @param array<string, mixed> $data         New values.
	 * @param array<string, mixed> $where        Conditions.
	 * @param array<int, string>   $data_formats Format strings for $data.
	 * @param array<int, string>   $where_formats Format strings for $where.
	 * @return int|false Number of rows updated, or false on failure.
	 */
	protected function update(
		array $data,
		array $where,
		array $data_formats = [],
		array $where_formats = []
	): int|false {
		global $wpdb;

		return $wpdb->update(
			$this->table,
			$data,
			$where,
			$data_formats ?: null,
			$where_formats ?: null
		);
	}

	/**
	 * Soft-delete a row by setting deleted_at.
	 *
	 * @param int $id Row ID.
	 */
	protected function soft_delete( int $id ): bool {
		return false !== $this->update(
			[ 'deleted_at' => current_time( 'mysql', true ) ],
			[ 'id' => $id ],
			[ '%s' ],
			[ '%d' ]
		);
	}

	/**
	 * Hard-delete rows matching $where.
	 *
	 * @param array<string, mixed> $where Conditions.
	 */
	protected function delete( array $where ): int|false {
		global $wpdb;
		return $wpdb->delete( $this->table, $where );
	}

	/**
	 * Find a single row by ID.
	 *
	 * @param int $id Row ID.
	 * @return object|null Row as stdClass, or null if not found.
	 */
	protected function find( int $id ): ?object {
		global $wpdb;

		return $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM %i WHERE id = %d LIMIT 1', $this->table, $id ) );
	}

	/**
	 * Find all rows matching simple $where conditions.
	 *
	 * @param array<string, mixed> $where   Conditions (column => value, AND-joined).
	 * @param string               $orderby Column to order by.
	 * @param string               $order   ASC or DESC.
	 * @param int                  $limit   Max rows (0 = no limit).
	 * @return object[] Array of stdClass rows.
	 */
	protected function find_where(
		array $where = [],
		string $orderby = 'id',
		string $order = 'DESC',
		int $limit = 0
	): array {
		global $wpdb;

		$values       = [ $this->table ];
		$placeholders = implode( ' AND ', array_fill( 0, count( $where ), '%i = %s' ) );
		foreach ( $where as $col => $val ) {
			$values[] = self::safe_column( (string) $col );
			$values[] = $val;
		}

		$values[] = preg_replace( '/[^a-z0-9_]/i', '', $orderby );
		if ( $limit > 0 ) {
			$values[] = $limit;
		}

		// phpcs:disable WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber -- Query contains only literal clauses and generated %i/%s/%d placeholders; all identifiers and values are passed to prepare().
		$results = $wpdb->get_results( $wpdb->prepare(
			'SELECT * FROM %i'
				. ( $where ? ' WHERE ' . $placeholders : '' )
				. ( 'ASC' === strtoupper( $order ) ? ' ORDER BY %i ASC' : ' ORDER BY %i DESC' )
				. ( $limit > 0 ? ' LIMIT %d' : '' ),
			...$values
		) );
		// phpcs:enable WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber

		return is_array( $results ) ? $results : [];
	}

	/**
	 * Count rows matching optional conditions.
	 *
	 * @param array<string, mixed> $where Conditions (column => value).
	 */
	protected function count( array $where = [] ): int {
		global $wpdb;

		$values       = [ $this->table ];
		$placeholders = implode( ' AND ', array_fill( 0, count( $where ), '%i = %s' ) );
		foreach ( $where as $col => $val ) {
			$values[] = self::safe_column( (string) $col );
			$values[] = $val;
		}

		// phpcs:disable WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber -- Query contains only literal clauses and generated %i/%s placeholders; all identifiers and values are passed to prepare().
		$total = $wpdb->get_var( $wpdb->prepare(
			'SELECT COUNT(*) FROM %i' . ( $where ? ' WHERE ' . $placeholders : '' ),
			...$values
		) );
		// phpcs:enable WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber

		return (int) $total;
	}

	/**
	 * Batch-load rows by an array of IDs — avoids N+1 queries.
	 *
	 * @param int[]  $ids    Array of row IDs.
	 * @param string $column Column to match against (default 'id').
	 * @return object[]
	 */
	protected function find_by_ids( array $ids, string $column = 'id' ): array {
		if ( empty( $ids ) ) {
			return [];
		}

		global $wpdb;

		$ids          = array_values( array_unique( array_map( 'intval', $ids ) ) );
		$placeholders = implode( ', ', array_fill( 0, count( $ids ), '%d' ) );
		$column       = self::safe_column( $column );

		// phpcs:disable WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber -- $placeholders contains only generated %d placeholders; identifiers are passed via %i.
		$results = $wpdb->get_results( $wpdb->prepare(
			'SELECT * FROM %i WHERE %i IN (' . $placeholders . ')',
			$this->table,
			$column,
			...$ids
		) );
		// phpcs:enable WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber

		return is_array( $results ) ? $results : [];
	}

	/**
	 * Cursor-based pagination helper.
	 *
	 * Returns $per_page rows where id < $cursor (descending), plus
	 * the next cursor value for the following page.
	 *
	 * @param int    $per_page Items per page.
	 * @param int    $cursor   Last seen ID (0 = start from latest).
	 * @return array{items: object[], next_cursor: int|null}
	 */
	protected function paginate_cursor(
		int $per_page = 20,
		int $cursor = 0
	): array {
		global $wpdb;

		$values     = [ $this->table ];
		$conditions = [ 'deleted_at IS NULL' ];
		if ( $cursor > 0 ) {
			array_unshift( $conditions, 'id < %d' );
			$values[] = $cursor;
		}
		$values[] = $per_page + 1;
		$where    = implode( ' AND ', $conditions );

		// phpcs:disable WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber -- $where contains only literal clauses and %d placeholders; all values are passed to prepare().
		$rows = $wpdb->get_results( $wpdb->prepare(
			'SELECT * FROM %i WHERE ' . $where . ' ORDER BY id DESC LIMIT %d',
			...$values
		) );
		// phpcs:enable WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber
		$rows = is_array( $rows ) ? $rows : [];

		$has_more    = count( $rows ) > $per_page;
		$items       = array_slice( $rows, 0, $per_page );
		$next_cursor = $has_more && $items ? (int) end( $items )->id : null;

		return [ 'items' => $items, 'next_cursor' => $next_cursor ];
	}
}
