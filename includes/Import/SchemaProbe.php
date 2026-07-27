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
 * @package BuddyCommunity\Import
 */

declare( strict_types=1 );

namespace BuddyCommunity\Import;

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
	];

	/** Resolved prefix for the source tables, e.g. "wp_". */
	private ?string $prefix = null;

	/** @var array<string,string[]> table => actual column names */
	private array $columns = [];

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
	 * Best guess at which product the tables belong to.
	 *
	 * Only used for wording in the UI — both import identically.
	 */
	public function source_label(): string {
		if ( ! $this->is_available() ) {
			return '';
		}

		global $wpdb;

		// BuddyBoss ships tables BuddyPress has no equivalent for.
		foreach ( [ 'bp_document', 'bp_media', 'bp_invitations' ] as $marker ) {
			$table = $this->prefix() . $marker;
			if ( $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $table ) ) === $table ) {
				return 'BuddyBoss';
			}
		}

		return 'BuddyPress';
	}

	/** Full table name for a source table, or null when it does not exist. */
	public function table( string $name ): ?string {
		$prefix = $this->prefix();
		if ( null === $prefix ) {
			return null;
		}

		$table = $prefix . $name;

		global $wpdb;
		return $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $table ) ) === $table ? $table : null;
	}

	/**
	 * Actual column names on a source table.
	 *
	 * @return string[]
	 */
	public function columns( string $name ): array {
		if ( isset( $this->columns[ $name ] ) ) {
			return $this->columns[ $name ];
		}

		$table = $this->table( $name );
		if ( null === $table ) {
			$this->columns[ $name ] = [];
			return [];
		}

		global $wpdb;
		// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
		$rows = $wpdb->get_results( "SHOW COLUMNS FROM {$table}" );

		$this->columns[ $name ] = array_map(
			static fn( object $r ): string => (string) $r->Field,
			is_array( $rows ) ? $rows : []
		);

		return $this->columns[ $name ];
	}

	/**
	 * Report on a single import step.
	 *
	 * @return array{step:string,ready:bool,reason:string,missing:array<string,string[]>}
	 */
	public function inspect_step( string $step ): array {
		$tables  = self::STEP_TABLES[ $step ] ?? [];
		$missing = [];
		$absent  = [];

		foreach ( $tables as $name ) {
			if ( null === $this->table( $name ) ) {
				$absent[] = $name;
				continue;
			}

			$have = $this->columns( $name );
			$need = self::REQUIRED[ $name ] ?? [];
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
					__( 'Source table not found: %s. This usually means the component was never enabled.', 'buddycommunity' ),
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
					__( 'Unexpected schema — missing columns in %s. Skipping this step rather than risk importing incorrect data.', 'buddycommunity' ),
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
		$report = [];

		foreach ( array_keys( self::STEP_TABLES ) as $step ) {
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
