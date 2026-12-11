<?php
/**
 * AbstractImporter — shared machinery for a single import step.
 *
 * Every step reads a slice of one BuddyPress table, writes the corresponding
 * Bandhan Community rows, and records the mapping. Steps are deliberately small
 * and independent so that a site missing a component, or with an unexpected
 * schema on one table, still imports everything else.
 *
 * BATCHING: batches page by source ID above a high-water mark, never by
 * OFFSET. Offset pagination re-reads and re-skips every earlier row on each
 * batch, turning a large import into an O(n^2) crawl, and it shifts underneath
 * you if the source gains rows mid-import. Paging by ID is stable and lets a
 * timed-out import resume exactly where it stopped.
 *
 * @package BandhanCommunity\Import
 */

declare( strict_types=1 );

namespace BandhanCommunity\Import;

defined( 'ABSPATH' ) || exit;

abstract class AbstractImporter {

	public function __construct(
		protected SchemaProbe $probe,
		protected ImportMap $map
	) {}

	/** Stable identifier used in the UI, progress state and REST payloads. */
	abstract public function step_id(): string;

	/** Human-readable name. */
	abstract public function label(): string;

	/** Object type recorded in the map — usually the same as step_id(). */
	public function object_type(): string {
		return $this->step_id();
	}

	/** Steps that must complete before this one can run. */
	public function depends_on(): array {
		return [];
	}

	/** Total rows available to import from the source. */
	abstract public function total(): int;

	/**
	 * Import up to $size rows whose source ID is greater than $after.
	 *
	 * The cursor is passed in and returned rather than being derived from the
	 * map, because not every source row produces a mapped row — one may be
	 * skipped for a deleted author or an unresolved parent. Deriving the cursor
	 * from MAX(source_id) in the map would step straight over those rows and
	 * lose them silently, since the next batch would start after the last row
	 * that happened to succeed.
	 *
	 * @return array{processed:int,imported:int,cursor:int}
	 *         processed — source rows examined (zero means the step is finished)
	 *         imported  — rows actually written
	 *         cursor    — highest source ID examined, for the next batch
	 */
	abstract public function run_batch( int $after, int $size ): array;

	/** Rows written so far. */
	public function done(): int {
		return $this->map->count( $this->object_type() );
	}

	/** Convenience for importers with nothing left to do. */
	protected function nothing( int $after ): array {
		return [ 'processed' => 0, 'imported' => 0, 'cursor' => $after ];
	}

	/** Whether the source schema supports this step. */
	public function is_ready(): bool {
		return (bool) $this->probe->inspect_step( $this->step_id() )['ready'];
	}

	public function not_ready_reason(): string {
		return (string) $this->probe->inspect_step( $this->step_id() )['reason'];
	}

	// -------------------------------------------------------------------------
	// Helpers
	// -------------------------------------------------------------------------

	/** Full source table name, or null when absent. */
	protected function src( string $name ): ?string {
		return $this->probe->table( $name );
	}

	/** Full Bandhan Community table name. */
	protected function dest( string $name ): string {
		global $wpdb;
		return $wpdb->prefix . $name;
	}

	/**
	 * Only import content whose author still exists.
	 *
	 * BuddyPress rows outlive deleted users, and writing a row owned by a
	 * missing user ID produces content that renders with a blank author and
	 * cannot be moderated. Skipping is the honest outcome.
	 *
	 * @param int[] $user_ids
	 * @return array<int,bool> user_id => true for users that exist
	 */
	protected function existing_users( array $user_ids ): array {
		$user_ids = array_values( array_unique( array_filter( array_map( 'intval', $user_ids ) ) ) );
		if ( ! $user_ids ) {
			return [];
		}

		global $wpdb;
		$placeholders = implode( ',', array_fill( 0, count( $user_ids ), '%d' ) );

		// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
		$found = $wpdb->get_col( $wpdb->prepare(
			// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			"SELECT ID FROM {$wpdb->users} WHERE ID IN ({$placeholders})",
			$user_ids
		) );

		$map = [];
		foreach ( is_array( $found ) ? $found : [] as $id ) {
			$map[ (int) $id ] = true;
		}

		return $map;
	}

	/**
	 * Normalise a BuddyPress datetime for our columns.
	 *
	 * BuddyPress stores '0000-00-00 00:00:00' for unset dates, which MySQL in
	 * strict mode refuses on insert.
	 */
	protected function date( ?string $value ): string {
		$value = (string) $value;

		if ( '' === $value || str_starts_with( $value, '0000-00-00' ) ) {
			return current_time( 'mysql', true );
		}

		return $value;
	}

	/**
	 * Make a slug unique within a destination table.
	 *
	 * Group slugs are unique in both systems, but a Bandhan Community group may
	 * already own the slug an imported group wants — the skip-duplicates policy
	 * protects existing content, so the newcomer is the one that gets suffixed.
	 */
	protected function unique_slug( string $table, string $slug, string $column = 'slug' ): string {
		global $wpdb;

		$slug = sanitize_title( $slug );
		if ( '' === $slug ) {
			$slug = 'group';
		}

		$base = $slug;
		$n    = 1;

		while ( true ) {
			// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
			$exists = $wpdb->get_var( $wpdb->prepare(
				// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
				"SELECT id FROM {$table} WHERE {$column} = %s LIMIT 1",
				$slug
			) );

			if ( ! $exists ) {
				return $slug;
			}

			$n++;
			$slug = $base . '-' . $n;

			// Pathological safety valve; a hundred collisions means something
			// else is wrong and we should not spin forever.
			if ( $n > 100 ) {
				return $base . '-' . wp_generate_password( 6, false, false );
			}
		}
	}
}
