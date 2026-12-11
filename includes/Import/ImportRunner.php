<?php
/**
 * ImportRunner — orchestrates the import steps.
 *
 * Holds the ordered list of steps, the persisted cursor for each, and the
 * dry-run and rollback entry points. Batches are driven from the browser one
 * request at a time rather than looping server-side, because a community large
 * enough to need this importer is large enough to exceed any PHP time limit.
 *
 * @package BandhanCommunity\Import
 */

declare( strict_types=1 );

namespace BandhanCommunity\Import;

defined( 'ABSPATH' ) || exit;

use BandhanCommunity\Import\Importers\ActivitiesImporter;
use BandhanCommunity\Import\Importers\CommentsImporter;
use BandhanCommunity\Import\Importers\FriendshipsImporter;
use BandhanCommunity\Import\Importers\GroupMembersImporter;
use BandhanCommunity\Import\Importers\GroupsImporter;
use BandhanCommunity\Import\Importers\MediaImporter;
use BandhanCommunity\Import\Importers\MessagesImporter;
use BandhanCommunity\Import\Importers\NotificationsImporter;
use BandhanCommunity\Import\Importers\ProfileFieldsImporter;
use BandhanCommunity\Import\Importers\ProfileValuesImporter;

class ImportRunner {

	public const STATE_OPTION = 'bndc_import_state';

	/** Rows per batch. Conservative: a batch must finish inside one request. */
	public const BATCH_SIZE = 100;

	private SchemaProbe $probe;
	private ImportMap $map;

	/** @var AbstractImporter[] keyed by step id, in dependency order */
	private array $steps;

	public function __construct( ?SchemaProbe $probe = null, ?ImportMap $map = null ) {
		$this->probe = $probe ?? new SchemaProbe();
		$this->map   = $map ?? new ImportMap();

		// Order is dependency order and is load-bearing: group posts need their
		// groups mapped, comments need their activities, values need fields.
		$classes = [
			ProfileFieldsImporter::class,
			ProfileValuesImporter::class,
			GroupsImporter::class,
			GroupMembersImporter::class,
			FriendshipsImporter::class,
			ActivitiesImporter::class,
			CommentsImporter::class,
			MessagesImporter::class,
			// Last, and in this order for a reason: both resolve references
			// through the map, so everything they can point at must already be
			// imported. A notification whose activity is not yet mapped loses
			// its link; media whose activity is not yet mapped loses its post.
			MediaImporter::class,
			NotificationsImporter::class,
		];

		$this->steps = [];

		foreach ( $classes as $class ) {
			$importer = new $class( $this->probe, $this->map );

			// A step whose source cannot supply it is not offered at all —
			// BuddyPress has no media tables, and listing a step that can only
			// ever report zero invites the question "why did nothing import?"
			if ( ! $this->source_supports( $importer->step_id() ) ) {
				continue;
			}

			$this->steps[ $importer->step_id() ] = $importer;
		}
	}

	/**
	 * Whether the detected source offers a step.
	 *
	 * Defaults to true when no adapter is registered, so the runner behaves
	 * exactly as it did before the adapter layer existed.
	 */
	private function source_supports( string $step ): bool {
		$adapter = SourceRegistry::active();

		return $adapter ? in_array( $step, $adapter->supports(), true ) : true;
	}

	public function probe(): SchemaProbe {
		return $this->probe;
	}

	public function map(): ImportMap {
		return $this->map;
	}

	/** @return AbstractImporter[] */
	public function steps(): array {
		return $this->steps;
	}

	public function step( string $id ): ?AbstractImporter {
		return $this->steps[ $id ] ?? null;
	}

	// -------------------------------------------------------------------------
	// Dry run
	// -------------------------------------------------------------------------

	/**
	 * Report what an import would do, without writing anything.
	 *
	 * @return array{available:bool,source:string,steps:array<int,array<string,mixed>>,total:int}
	 */
	public function dry_run(): array {
		if ( ! $this->probe->is_available() ) {
			return [ 'available' => false, 'source' => '', 'steps' => [], 'total' => 0 ];
		}

		$state     = $this->state();
		$processed = is_array( $state['processed'] ?? null ) ? $state['processed'] : [];

		$steps = [];
		$total = 0;

		foreach ( $this->steps as $id => $importer ) {
			$inspection = $this->probe->inspect_step( $id );
			$count      = $inspection['ready'] ? $importer->total() : 0;
			$total     += $count;

			$done = $importer->done();
			$seen = (int) ( $processed[ $id ] ?? 0 );

			$steps[] = [
				'id'        => $id,
				'label'     => $importer->label(),
				'ready'     => $inspection['ready'],
				'reason'    => $inspection['reason'],
				'total'     => $count,
				'imported'  => $done,
				// Source rows read, which is not the same as rows written.
				'processed' => $seen,
				// Read but deliberately not written: a deleted author, a
				// notification type this install does not have. Shown rather
				// than left as an unexplained shortfall, because a total that
				// does not add up reads as data loss.
				'skipped'   => max( 0, min( $seen, $count ) - $done ),
				'status'    => $this->step_status( $id, $inspection['ready'], $count, $seen, $state ),
			];
		}

		return [
			'available' => true,
			'source'    => $this->probe->source_label(),
			'steps'     => $steps,
			'total'     => $total,
		];
	}

	/**
	 * Where a step stands.
	 *
	 * Completion is "every source row has been read", not "imported equals
	 * found". Those are different questions, and answering the second one was
	 * wrong in both directions: a step with nothing to import sat at Pending
	 * forever, and so did one that finished but legitimately skipped a few rows
	 * — 96 of 100 messages, say, where the other four belong to deleted members
	 * and will never import no matter how many times it runs. Both told the
	 * operator that work remained when none did, and the remedy the word
	 * "pending" implies — run it again — changes nothing.
	 *
	 * @return string One of: blocked, empty, running, done, partial, pending.
	 */
	private function step_status( string $id, bool $ready, int $total, int $processed, array $state ): string {
		// Readiness is passed in rather than re-derived: the caller has already
		// inspected the step, and inspecting it again means another round of
		// SHOW TABLES / SHOW COLUMNS per step on every admin page load.
		if ( ! $ready ) {
			return 'blocked';
		}

		if ( 0 === $total ) {
			return 'empty';
		}

		if ( ! empty( $state['running'] ) && ( $state['step'] ?? '' ) === $id ) {
			return 'running';
		}

		if ( $processed >= $total ) {
			return 'done';
		}

		return $processed > 0 ? 'partial' : 'pending';
	}

	// -------------------------------------------------------------------------
	// State
	// -------------------------------------------------------------------------

	/**
	 * Persisted progress.
	 *
	 * @return array{running:bool,step:string,cursors:array<string,int>,processed:array<string,int>,started_at:string,finished_at:string}
	 */
	public function state(): array {
		$state = get_option( self::STATE_OPTION, [] );
		$state = is_array( $state ) ? $state : [];

		return array_merge( [
			'running'     => false,
			'step'        => '',
			'cursors'     => [],
			'processed'   => [],
			'started_at'  => '',
			'finished_at' => '',
		], $state );
	}

	private function save_state( array $state ): void {
		// autoload 'no': this is only read on the import screen and during a
		// run, so it has no business being loaded on every front-end request.
		update_option( self::STATE_OPTION, $state, false );
	}

	/** Begin a run, clearing any previous cursors. */
	public function start(): array {
		$first = '';
		foreach ( $this->steps as $id => $importer ) {
			if ( $importer->is_ready() ) {
				$first = $id;
				break;
			}
		}

		$state = [
			'running'     => '' !== $first,
			'step'        => $first,
			'cursors'     => [],
			'processed'   => [],
			'started_at'  => current_time( 'mysql', true ),
			'finished_at' => '',
		];

		$this->save_state( $state );

		return $state;
	}

	/**
	 * Run one batch of the current step, advancing to the next when it ends.
	 *
	 * @return array<string,mixed> Progress snapshot for the UI.
	 */
	public function run_batch( int $size = self::BATCH_SIZE ): array {
		/**
		 * Filters how many source rows are read per batch.
		 *
		 * Exposed as a filter rather than a setting on purpose. It only matters
		 * on hosts with a tight time or memory limit, where 100 rows may not
		 * finish inside one request — and the symptom there is an import that
		 * stalls, which a site owner cannot reasonably be expected to diagnose
		 * by reaching for a number in Settings. Lower it in code when a host
		 * needs it; smaller batches are slower but always safe, because the
		 * cursor makes any number correct.
		 *
		 * @since 1.0.0
		 * @param int $size Rows per batch.
		 */
		$size = (int) apply_filters( 'bndc_import_batch_size', $size );
		$size = max( 1, min( 1000, $size ) );

		$state = $this->state();

		if ( ! $state['running'] || '' === $state['step'] ) {
			return $this->snapshot( $state, 0, 0 );
		}

		$id       = (string) $state['step'];
		$importer = $this->step( $id );

		if ( ! $importer || ! $importer->is_ready() ) {
			return $this->snapshot( $this->advance( $state ), 0, 0 );
		}

		$after  = (int) ( $state['cursors'][ $id ] ?? 0 );
		$result = $importer->run_batch( $after, $size );

		$processed = (int) $result['processed'];

		if ( 0 === $processed ) {
			// Step exhausted — move on.
			return $this->snapshot( $this->advance( $state ), 0, (int) $result['imported'] );
		}

		$state['cursors'][ $id ]   = (int) $result['cursor'];
		$state['processed'][ $id ] = (int) ( $state['processed'][ $id ] ?? 0 ) + $processed;
		$this->save_state( $state );

		return $this->snapshot( $state, $processed, (int) $result['imported'] );
	}

	/** Move to the next ready step, or finish. */
	private function advance( array $state ): array {
		$ids     = array_keys( $this->steps );
		$current = array_search( (string) $state['step'], $ids, true );
		$next    = false === $current ? 0 : $current + 1;

		for ( $i = $next; $i < count( $ids ); $i++ ) {
			$candidate = $this->steps[ $ids[ $i ] ];
			if ( $candidate->is_ready() ) {
				$state['step'] = $ids[ $i ];
				$this->save_state( $state );
				return $state;
			}
		}

		$state['running']     = false;
		$state['step']        = '';
		$state['finished_at'] = current_time( 'mysql', true );
		$this->save_state( $state );

		return $state;
	}

	/** @return array<string,mixed> */
	private function snapshot( array $state, int $processed, int $imported ): array {
		$steps = [];

		foreach ( $this->steps as $id => $importer ) {
			$ready = $importer->is_ready();
			$steps[] = [
				'id'        => $id,
				'label'     => $importer->label(),
				'ready'     => $ready,
				'total'     => $ready ? $importer->total() : 0,
				'imported'  => $importer->done(),
				'processed' => (int) ( $state['processed'][ $id ] ?? 0 ),
				'current'   => $id === (string) $state['step'],
			];
		}

		return [
			'running'        => (bool) $state['running'],
			'step'           => (string) $state['step'],
			'batch_rows'     => $processed,
			'batch_imported' => $imported,
			'steps'          => $steps,
			'finished_at'    => (string) $state['finished_at'],
		];
	}

	/** Abandon a run without undoing what it wrote. */
	public function stop(): void {
		$state            = $this->state();
		$state['running'] = false;
		$this->save_state( $state );
	}

	// -------------------------------------------------------------------------
	// Rollback
	// -------------------------------------------------------------------------

	/**
	 * Which destination table holds each mapped object type.
	 *
	 * Rollback deletes by primary key from these, using only IDs recorded in
	 * the map, so content created in Bandhan Community outside the import is never
	 * touched.
	 *
	 * @var array<string,string>
	 */
	private const ROLLBACK_TABLES = [
		// Newest first: these reference the rows below them, so removing them
		// first means nothing is ever left pointing at something deleted.
		'notifications'  => 'bndc_notifications',
		'media'          => 'bndc_media',
		'comments'       => 'bndc_comments',
		'activities'     => 'bndc_activities',
		'messages'       => 'bndc_messages',
		'conversations'  => 'bndc_conversations',
		'friendships'    => 'bndc_friendships',
		'group_members'  => 'bndc_group_members',
		'groups'         => 'bndc_groups',
		'profile_values' => 'bndc_profile_field_values',
		'profile_fields' => 'bndc_profile_fields',
	];

	/**
	 * Delete imported rows in batches.
	 *
	 * Order matters and is the reverse of import: children before parents, so a
	 * partially completed rollback never leaves a comment pointing at a deleted
	 * activity.
	 *
	 * @return array{remaining:int,deleted:int}
	 */
	public function rollback_batch( int $size = 500 ): array {
		global $wpdb;

		$deleted = 0;

		foreach ( self::ROLLBACK_TABLES as $object_type => $table_name ) {
			$ids = $this->map->target_ids( $object_type, $size );
			if ( ! $ids ) {
				continue;
			}

			$table        = $wpdb->prefix . $table_name;
			$placeholders = implode( ',', array_fill( 0, count( $ids ), '%d' ) );

			// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
			$wpdb->query( $wpdb->prepare(
				// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
				"DELETE FROM {$table} WHERE id IN ({$placeholders})",
				$ids
			) );

			// Conversation participants have no map entries of their own; they
			// are removed with the conversation they belong to.
			if ( 'conversations' === $object_type ) {
				$participants = $wpdb->prefix . 'bndc_conversation_participants';
				// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
				$wpdb->query( $wpdb->prepare(
					// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
					"DELETE FROM {$participants} WHERE conversation_id IN ({$placeholders})",
					$ids
				) );
			}

			$this->map->forget( $object_type, $ids );
			$deleted += count( $ids );

			// One object type per batch keeps each request bounded.
			break;
		}

		$remaining = 0;
		foreach ( array_keys( self::ROLLBACK_TABLES ) as $object_type ) {
			$remaining += $this->map->count( $object_type );
		}

		if ( 0 === $remaining ) {
			delete_option( self::STATE_OPTION );
		}

		return [ 'remaining' => $remaining, 'deleted' => $deleted ];
	}
}
