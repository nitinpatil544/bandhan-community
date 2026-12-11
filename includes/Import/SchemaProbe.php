<?php
/**
 * SchemaProbe — inspects the source installation before anything is imported.
 *
 * BuddyPress and BuddyBoss share a table prefix and most of a schema, but they
 * are not identical, and both have changed shape across releases. Rather than
 * assume the columns are what we expect and write subtly wrong rows, the
 * importer asks the database what is actually there and refuses to run any
 * step whose source table is missing a column it needs.
 *
 * Extra columns are fine and expected — BuddyBoss adds several. Only missing
 * required columns block a step, and each step is judged on its own, so a site
 * with an unusual xprofile setup can still import its groups and activity.
 *
 * @package BandhanCommunity\Import
 */

declare( strict_types=1 );

namespace BandhanCommunity\Import;

defined( 'ABSPATH' ) || exit;

class SchemaProbe {

	/**
	 * Source tables and the columns each importer actually reads.
	 *
	 * Deliberately minimal: listing a column here makes it mandatory, so only
	 * the ones genuinely used appear. Anything optional is read defensively at
	 * import time instead.
	 *
	 * @var array<string,string[]>
	 */
	public const REQUIRED = [
		'bp_activity'           => [ 'id', 'user_id', 'component', 'type', 'content', 'item_id', 'secondary_item_id', 'date_recorded', 'hide_sitewide' ],
		'bp_groups'             => [ 'id', 'creator_id', 'name', 'slug', 'description', 'status', 'date_created' ],
		'bp_groups_members'     => [ 'id', 'group_id', 'user_id', 'is_admin', 'is_mod', 'is_confirmed', 'is_banned', 'date_modified' ],
		'bp_friends'            => [ 'id', 'initiator_user_id', 'friend_user_id', 'is_confirmed', 'date_created' ],
		'bp_messages_messages'  => [ 'id', 'thread_id', 'sender_id', 'subject', 'message', 'date_sent' ],
		'bp_messages_recipients'=> [ 'id', 'user_id', 'thread_id', 'is_deleted' ],
		'bp_xprofile_fields'    => [ 'id', 'group_id', 'parent_id', 'type', 'name', 'description', 'is_required', 'field_order' ],
		'bp_xprofile_data'      => [ 'id', 'field_id', 'user_id', 'value' ],
		// Confirmed against live BuddyPress 14.5.2 and BuddyBoss 3.4.4.
		'bp_notifications'      => [ 'id', 'user_id', 'item_id', 'secondary_item_id', 'component_name', 'component_action', 'date_notified', 'is_new' ],
		// BuddyBoss only; BuddyPress has no equivalent table.
		'bp_media'              => [ 'id', 'blog_id', 'attachment_id', 'user_id', 'title', 'album_id', 'activity_id', 'privacy', 'date_created' ],
	];

	/**
	 * Which source tables each import step depends on.
	 *
	 * @var array<string,string[]>
	 */
	public const STEP_TABLES = [
		'profile_fields' => [ 'bp_xprofile_fields' ],
		'profile_values' => [ 'bp_xprofile_fields', 'bp_xprofile_data' ],
		'groups'         => [ 'bp_groups' ],
		'group_members'  => [ 'bp_groups', 'bp_groups_members' ],
		'friendships'    => [ 'bp_friends' ],
		'activities'     => [ 'bp_activity' ],
		'comments'       => [ 'bp_activity' ],
		'messages'       => [ 'bp_messages_messages', 'bp_messages_recipients' ],
		'notifications'  => [ 'bp_notifications' ],
		'media'          => [ 'bp_media' ],
	];

	/** Resolved prefix for the source tables, e.g. "wp_". */
	private ?string $prefix = null;

	/** @var array<string,string[]> table => actual column names */
	private array $columns = [];

	/** @var array<string,bool> fully-qualified table => present */
	private array $table_exists = [];

	/**
	 * Locate the BuddyPress tables.
	 *
	 * BuddyPress installs its tables on the network's base prefix by default,
	 * but a single-site install and some configurations use the blog prefix.
	 * Both are checked, base prefix first, and the probe works purely from
	 * table presence — the plugin does not need to still be active, which
	 * matters because people commonly deactivate it before migrating.
	 */
	public function prefix(): ?string {
		if ( null !== $this->prefix ) {
			return '' === $this->prefix ? null : $this->prefix;
		}

		// The detected adapter is the authority when there is one. Its own
		// probing is broader than the fallback below — BuddyPress's adapter also
		// looks for xprofile tables — and the two disagreeing would be the worst
		// kind of bug: the step list would come from the adapter's prefix while
		// the importers read from this one, so a site could be told a step was
		// ready and then import nothing from it.
		$info = SourceRegistry::active_info();

		if ( $info && '' !== $info->prefix ) {
			$this->prefix = $info->prefix;

			return $this->prefix;
		}

		global $wpdb;

		foreach ( array_unique( [ $wpdb->base_prefix, $wpdb->prefix ] ) as $candidate ) {
			$table = $candidate . 'bp_activity';
			$found = $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $table ) );

			if ( $found === $table ) {
				$this->prefix = (string) $candidate;
				return $this->prefix;
			}
		}

		// Activity is BuddyPress's core component; if it is absent, fall back to
		// looking for groups, in case activity was disabled and dropped.
		foreach ( array_unique( [ $wpdb->base_prefix, $wpdb->prefix ] ) as $candidate ) {
			$table = $candidate . 'bp_groups';
			$found = $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $table ) );

			if ( $found === $table ) {
				$this->prefix = (string) $candidate;
				return $this->prefix;
			}
		}

		$this->prefix = '';
		return null;
	}

	/** Whether a source installation was found at all. */
	public function is_available(): bool {
		return null !== $this->prefix();
	}

	/**
	 * Which product the tables belong to.
	 *
	 * Delegates to the source registry, which asks each adapter to identify
	 * itself in priority order so a fork claims the site before the platform it
	 * forked from.
	 *
	 * The previous implementation listed `bp_invitations` as a BuddyBoss marker.
	 * It is not: BuddyPress has shipped that table since 10.0, and a schema
	 * capture from a live BuddyPress 14.5.2 install confirms it. Every modern
	 * BuddyPress site was therefore announcing itself as "BuddyBoss" on the
	 * import screen — harmless to the import itself, since both read
	 * identically, but the first thing an operator reads before trusting the
	 * tool with their data, and it was wrong.
	 */
	public function source_label(): string {
		if ( ! $this->is_available() ) {
			return '';
		}

		$info = SourceRegistry::active_info();

		if ( $info ) {
			return $info->display();
		}

		// The registry is empty only if no adapter registered, which would mean
		// something failed at boot. Falling back to the safer of the two labels
		// is better than asserting a fork we have not detected.
		return 'BuddyPress';
	}

	/** Full table name for a source table, or null when it does not exist. */
	public function table( string $name ): ?string {
		$prefix = $this->prefix();
		if ( null === $prefix ) {
			return null;
		}

		return $this->exists( $prefix . $name ) ? $prefix . $name : null;
	}

	/**
	 * Whether a fully-qualified table is present.
	 *
	 * Memoised for the request. The import screen inspects every step, each
	 * step names one or two tables, and several steps name the same table — so
	 * without this a single page load issues the same SHOW TABLES a dozen
	 * times. Tables do not appear or vanish mid-request.
	 */
	private function exists( string $full ): bool {
		if ( isset( $this->table_exists[ $full ] ) ) {
			return $this->table_exists[ $full ];
		}

		global $wpdb;

		$this->table_exists[ $full ] = $wpdb->get_var(
			$wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( $full ) )
		) === $full;

		return $this->table_exists[ $full ];
	}

	/**
	 * Actual column names on a source table.
	 *
	 * @return string[]
	 */
	public function columns( string $name ): array {
		$prefix = $this->prefix();

		return null === $prefix ? [] : $this->columns_of( $prefix . $name );
	}

	/**
	 * Actual column names on a fully-qualified table.
	 *
	 * @return string[]
	 */
	private function columns_of( string $full ): array {
		if ( isset( $this->columns[ $full ] ) ) {
			return $this->columns[ $full ];
		}

		if ( ! $this->exists( $full ) ) {
			$this->columns[ $full ] = [];
			return [];
		}

		global $wpdb;
		// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
		$rows = $wpdb->get_results( "SHOW COLUMNS FROM {$full}" );

		$this->columns[ $full ] = array_map(
			static fn( object $r ): string => (string) $r->Field,
			is_array( $rows ) ? $rows : []
		);

		return $this->columns[ $full ];
	}

	/**
	 * What a step needs: fully-qualified table name => required columns.
	 *
	 * Sourced from the detected adapter when there is one, so a fork that keeps
	 * its media in tables BuddyPress never had is judged against its own schema
	 * rather than against BuddyPress's. The constants above remain the fallback
	 * for the case where no adapter registered at all, which keeps the probe
	 * working exactly as it did before the adapter layer existed.
	 *
	 * @return array<string,string[]>
	 */
	private function step_requirements( string $step ): array {
		$adapter = SourceRegistry::active();

		if ( $adapter ) {
			$needs = [];

			foreach ( $adapter->step_tables( $step ) as $logical ) {
				// A logical table the adapter does not map has no real table to
				// check; naming it as absent is the honest report.
				$full = $adapter->table( $logical );

				$needs[ $full ?? $logical ] = $adapter->required_columns( $logical );
			}

			return $needs;
		}

		$prefix = $this->prefix() ?? '';
		$needs  = [];

		foreach ( self::STEP_TABLES[ $step ] ?? [] as $name ) {
			$needs[ $prefix . $name ] = self::REQUIRED[ $name ] ?? [];
		}

		return $needs;
	}

	/**
	 * Report on a single import step.
	 *
	 * @return array{step:string,ready:bool,reason:string,missing:array<string,string[]>}
	 */
	public function inspect_step( string $step ): array {
		$missing = [];
		$absent  = [];

		foreach ( $this->step_requirements( $step ) as $name => $need ) {
			if ( ! $this->exists( (string) $name ) ) {
				$absent[] = $name;
				continue;
			}

			$have = $this->columns_of( (string) $name );
			$gap  = array_values( array_diff( $need, $have ) );

			if ( $gap ) {
				$missing[ $name ] = $gap;
			}
		}

		if ( $absent ) {
			return [
				'step'    => $step,
				'ready'   => false,
				'reason'  => sprintf(
					/* translators: %s: comma-separated list of table names */
					__( 'Source table not found: %s. This usually means the component was never enabled.', 'bandhan-community' ),
					implode( ', ', $absent )
				),
				'missing' => [],
			];
		}

		if ( $missing ) {
			$parts = [];
			foreach ( $missing as $table => $gap ) {
				$parts[] = $table . ' (' . implode( ', ', $gap ) . ')';
			}

			return [
				'step'    => $step,
				'ready'   => false,
				'reason'  => sprintf(
					/* translators: %s: table name followed by missing column names */
					__( 'Unexpected schema — missing columns in %s. Skipping this step rather than risk importing incorrect data.', 'bandhan-community' ),
					implode( '; ', $parts )
				),
				'missing' => $missing,
			];
		}

		return [ 'step' => $step, 'ready' => true, 'reason' => '', 'missing' => [] ];
	}

	/**
	 * Report on every step.
	 *
	 * @return array<string,array{step:string,ready:bool,reason:string,missing:array<string,string[]>}>
	 */
	public function inspect_all(): array {
		$adapter = SourceRegistry::active();
		$steps   = $adapter ? $adapter->supports() : array_keys( self::STEP_TABLES );
		$report  = [];

		foreach ( $steps as $step ) {
			$report[ $step ] = $this->inspect_step( $step );
		}

		return $report;
	}

	/**
	 * Columns present on a source table that this importer does not read.
	 *
	 * Surfaced in the UI so an admin can see what will not be carried across —
	 * BuddyBoss's extra columns, custom fields added by other plugins, and so
	 * on. Nothing here blocks an import.
	 *
	 * @return string[]
	 */
	public function unmapped_columns( string $name ): array {
		$have = $this->columns( $name );
		$need = self::REQUIRED[ $name ] ?? [];

		return array_values( array_diff( $have, $need ) );
	}
}
