<?php
/**
 * SourceAdapter — everything platform-specific about one migration source.
 *
 * The importer is split in two. An adapter knows how to *read* one platform and
 * hand back canonical records; the writers know how to turn a canonical record
 * into Bandhan Community rows and know nothing about where it came from. Before
 * this split, each importer did both, which meant a second source would have
 * meant duplicating eight classes and eight sets of bugs.
 *
 * The contract lives in the free plugin because the BuddyPress importer that
 * uses it is free, and because a migration path is how people arrive — putting
 * the interface behind a licence would stop third parties writing adapters for
 * platforms we will never get to.
 *
 * @package BandhanCommunity\Import
 * @since   1.0.0
 */

declare( strict_types=1 );

namespace BandhanCommunity\Import;

defined( 'ABSPATH' ) || exit;

interface SourceAdapter {

	/**
	 * Stable machine id, e.g. 'buddypress'.
	 *
	 * Written into bndc_import_map.source on every row this adapter imports, so
	 * changing it later orphans a site's entire migration ledger — and with it
	 * the ability to roll that migration back. Choose once.
	 */
	public function id(): string;

	/** Human name for the source-selection screen. */
	public function label(): string;

	/**
	 * Look for this platform's data, or return null.
	 *
	 * Detection must work from table presence rather than from an active
	 * plugin: people commonly deactivate the old plugin before migrating.
	 *
	 * Adapters for platforms that *share* another's table names — BuddyBoss is
	 * a BuddyPress fork and uses the same bp_* names — must look for something
	 * that distinguishes them, and are given a chance to run first via
	 * detect_priority().
	 */
	public function detect(): ?SourceInfo;

	/**
	 * Detection order. Higher runs first.
	 *
	 * Exists solely because of forks. A BuddyBoss site would otherwise be
	 * reported as BuddyPress, since every table BuddyPress looks for is
	 * present, and the migration would then silently skip everything BuddyBoss
	 * adds.
	 */
	public function detect_priority(): int;

	/**
	 * Step ids this source can supply, e.g. ['groups','activities',…].
	 *
	 * A step absent here is not offered at all, which is different from a step
	 * that is offered and then found unusable — the second reports a reason to
	 * the operator, the first would just be a silent gap.
	 *
	 * @return string[]
	 */
	public function supports(): array;

	/**
	 * Real table name for a logical name ('activity', 'groups', 'friends', …),
	 * or null when this platform has no equivalent.
	 *
	 * Logical names are the importer's vocabulary; the mapping to real tables
	 * is the adapter's entire job on the schema side.
	 */
	public function table( string $logical ): ?string;

	/**
	 * Columns a logical table must have for its step to be allowed to run.
	 *
	 * Deliberately minimal — listing a column here makes it mandatory, so only
	 * genuinely required ones belong. Extra columns are always fine; that is
	 * how one adapter copes with several versions of its platform.
	 *
	 * @return string[]
	 */
	public function required_columns( string $logical ): array;

	/**
	 * A custom reader for one step, or null to use the shared importers.
	 *
	 * Null is the normal answer for the BuddyPress family. BuddyBoss is a fork
	 * and keeps BuddyPress's table names and column meanings, so the existing
	 * table-driven importers read it correctly once table() has pointed them at
	 * the right names — a bespoke reader there would be duplicated code with
	 * duplicated bugs.
	 *
	 * A reader is for a source whose schema differs *structurally* rather than
	 * in naming: PeepSo keeps comments in their own table instead of as a row
	 * type inside activity, which no amount of table mapping can reconcile.
	 */
	public function reader( string $step ): ?Reader;
}
