<?php
/**
 * SourceRegistry — which migration sources exist, and which one is present.
 *
 * @package BandhanCommunity\Import
 * @since   1.0.0
 */

declare( strict_types=1 );

namespace BandhanCommunity\Import;

defined( 'ABSPATH' ) || exit;

class SourceRegistry {

	/** Option holding the operator's explicit choice, when they made one. */
	public const CHOICE_OPTION = 'bndc_migration_source';

	/** @var array<string,SourceAdapter>|null */
	private static ?array $adapters = null;

	/** @var array<string,SourceInfo>|null */
	private static ?array $detected = null;

	/**
	 * Every registered adapter, in detection order.
	 *
	 * @return array<string,SourceAdapter>
	 */
	public static function all(): array {
		if ( null !== self::$adapters ) {
			return self::$adapters;
		}

		/**
		 * Register migration source adapters.
		 *
		 * @since 1.0.0
		 * @param array<int|string,SourceAdapter> $adapters
		 */
		$registered = (array) apply_filters( 'bndc_migration_sources', [] );

		$valid = [];

		foreach ( $registered as $adapter ) {
			// Anything not honouring the contract is dropped rather than
			// trusted; every later call assumes the interface holds, and a
			// migration is a bad place to discover otherwise.
			if ( $adapter instanceof SourceAdapter && '' !== $adapter->id() ) {
				$valid[ $adapter->id() ] = $adapter;
			}
		}

		// Forks first. BuddyBoss reuses BuddyPress's table names, so probing in
		// registration order would report a BuddyBoss site as BuddyPress and
		// silently skip everything BuddyBoss adds.
		uasort(
			$valid,
			static fn( SourceAdapter $a, SourceAdapter $b ): int => $b->detect_priority() <=> $a->detect_priority()
		);

		self::$adapters = $valid;

		return self::$adapters;
	}

	public static function get( string $id ): ?SourceAdapter {
		return self::all()[ $id ] ?? null;
	}

	/**
	 * Every source whose data is actually present, in detection order.
	 *
	 * More than one can match — a site that ran BuddyPress and later PeepSo has
	 * both sets of tables. That is reported rather than resolved, because
	 * choosing for the operator would be guessing about their history.
	 *
	 * @return array<string,SourceInfo>
	 */
	public static function detected(): array {
		if ( null !== self::$detected ) {
			return self::$detected;
		}

		$found = [];

		foreach ( self::all() as $id => $adapter ) {
			try {
				$info = $adapter->detect();
			} catch ( \Throwable $e ) {
				// One adapter's bad day must not hide every other source.
				bndc_log( 'migration source detect failed (' . $id . '): ' . $e->getMessage() );
				continue;
			}

			if ( $info instanceof SourceInfo ) {
				$found[ $id ] = $info;
			}
		}

		self::$detected = $found;

		return self::$detected;
	}

	/**
	 * The source to import from: the operator's explicit choice if it is still
	 * present, else the highest-priority detection.
	 *
	 * The choice is honoured only while its data is actually there. A stale
	 * option naming a source whose tables have since been dropped would
	 * otherwise leave the screen insisting on a source that cannot be read.
	 */
	public static function active(): ?SourceAdapter {
		$detected = self::detected();

		if ( ! $detected ) {
			return null;
		}

		$choice = (string) get_option( self::CHOICE_OPTION, '' );

		if ( '' !== $choice && isset( $detected[ $choice ] ) ) {
			return self::get( $choice );
		}

		return self::get( (string) array_key_first( $detected ) );
	}

	/** Info for the active source, or null. */
	public static function active_info(): ?SourceInfo {
		$adapter = self::active();

		return $adapter ? ( self::detected()[ $adapter->id() ] ?? null ) : null;
	}

	/**
	 * Whether more than one platform's data is present.
	 *
	 * The admin screen asks rather than assumes when this is true.
	 */
	public static function is_ambiguous(): bool {
		return count( self::detected() ) > 1;
	}

	/** Drop memoised state — for tests, and after a source is chosen. */
	public static function flush(): void {
		self::$adapters = null;
		self::$detected = null;
	}
}
