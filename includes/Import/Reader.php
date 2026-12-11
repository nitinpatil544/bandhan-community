<?php
/**
 * Reader — reads one step's rows from one source, as canonical records.
 *
 * The paging contract is the important part, and it is not negotiable:
 * read() takes the highest source id already seen and returns the rows *above*
 * it. Never OFFSET.
 *
 * Offset paging re-reads and re-skips every earlier row on each batch, turning
 * a large migration into an O(n²) crawl, and it shifts underneath you if the
 * source gains rows mid-run — a live site being migrated does exactly that.
 * Paging by id is stable and lets an import that timed out resume precisely
 * where it stopped. The existing BuddyPress importer already works this way and
 * every new adapter must too.
 *
 * @package BandhanCommunity\Import
 * @since   1.0.0
 */

declare( strict_types=1 );

namespace BandhanCommunity\Import;

defined( 'ABSPATH' ) || exit;

interface Reader {

	/**
	 * Total source rows available for this step.
	 *
	 * Shown in the dry run so an operator sees the size before committing.
	 * Approximate is acceptable when exact would be expensive; the progress
	 * display tolerates it, the correctness of the import does not depend on it.
	 */
	public function total(): int;

	/**
	 * Read up to $size rows whose source id is greater than $after.
	 *
	 * Returns canonical records — plain arrays whose shape is documented in
	 * {@see Canonical}. Anything platform-specific must be resolved here, not
	 * passed through for a writer to interpret; the writers deliberately know
	 * nothing about where a record came from.
	 *
	 * The returned cursor is the highest source id *examined*, not the highest
	 * imported. Those differ whenever a row is skipped — a deleted author, an
	 * unresolved parent — and returning the imported one would step straight
	 * over the skipped rows on the next batch and lose them silently.
	 *
	 * @return array{records:array<int,array<string,mixed>>,cursor:int,examined:int}
	 */
	public function read( int $after, int $size ): array;
}
