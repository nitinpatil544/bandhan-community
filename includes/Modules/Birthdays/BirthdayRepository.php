<?php
/**
 * BirthdayRepository — persist and query member birthdays.
 *
 * Table (created in migration 0023, this plugin):
 *  - bndc_member_birthdays : user_id (PK), birth_month, birth_day, birth_year,
 *                          show_year, privacy, updated_at
 *
 * One row per user. "Today" and "upcoming" lists are computed from a single
 * cached candidate set (every row that isn't privacy=only_me) rather than
 * with month/day range SQL — this sidesteps the Dec→Jan wraparound problem
 * entirely: for each candidate we just ask "when is this user's NEXT
 * birthday from today?" via DateTimeImmutable, which naturally rolls into
 * next year when this year's date has already passed.
 *
 * @package BandhanCommunity\Modules\Birthdays
 */

declare( strict_types=1 );

namespace BandhanCommunity\Modules\Birthdays;

defined( 'ABSPATH' ) || exit;

use BandhanCommunity\Database\Repository;
use BandhanCommunity\Modules\Friends\FriendRepository;

/**
 * Class BirthdayRepository
 */
class BirthdayRepository extends Repository {

	private const CACHE_KEY = 'bndc_birthdays_candidates';

	protected function get_table_name(): string {
		return 'bndc_member_birthdays';
	}

	// -------------------------------------------------------------------------
	// Own birthday (Edit Profile)
	// -------------------------------------------------------------------------

	/**
	 * Get the current stored birthday for one user (used to prefill the Edit
	 * Profile form). Returns null when the user has never set one.
	 *
	 * @return array{birth_month:int,birth_day:int,birth_year:int|null,show_year:bool,privacy:string}|null
	 */
	public function get_own( int $user_id ): ?array {
		global $wpdb;

		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$row = $wpdb->get_row(
			$wpdb->prepare( "SELECT * FROM {$this->table} WHERE user_id = %d", $user_id ),
			ARRAY_A
		);

		if ( ! $row ) {
			return null;
		}

		return [
			'birth_month' => (int) $row['birth_month'],
			'birth_day'   => (int) $row['birth_day'],
			'birth_year'  => null !== $row['birth_year'] ? (int) $row['birth_year'] : null,
			'show_year'   => (bool) $row['show_year'],
			'privacy'     => (string) $row['privacy'],
		];
	}

	/**
	 * Save (upsert) the current user's own birthday, or clear it when both
	 * month and day are empty/zero.
	 *
	 * Intentionally tolerant rather than returning WP_Error: this is called
	 * from the `bndc_after_profile_update` action (after the main profile save
	 * has already succeeded and responded), so there is no request left to
	 * attach an error to — invalid input is simply ignored, and the client
	 * already constrains month/day to valid ranges via the <select> inputs.
	 *
	 * @param array<string,mixed> $data Raw profile-update payload; only the
	 *                                   birthday_* keys are read.
	 */
	public function save_own( int $user_id, array $data ): void {
		if ( $user_id <= 0 ) {
			return;
		}

		// Only act when the client actually sent birthday fields — a plain
		// bio/headline save shouldn't touch (or clear) an existing birthday.
		if ( ! array_key_exists( 'birthday_month', $data ) && ! array_key_exists( 'birthday_day', $data ) ) {
			return;
		}

		$month = (int) ( $data['birthday_month'] ?? 0 );
		$day   = (int) ( $data['birthday_day'] ?? 0 );

		// Both empty → user cleared their birthday.
		if ( 0 === $month && 0 === $day ) {
			$this->delete( [ 'user_id' => $user_id ] );
			$this->flush_cache();
			return;
		}

		if ( $month < 1 || $month > 12 ) {
			return;
		}

		$year = null;
		if ( isset( $data['birthday_year'] ) && '' !== trim( (string) $data['birthday_year'] ) ) {
			$candidate_year = (int) $data['birthday_year'];
			$this_year      = (int) current_time( 'Y' );
			if ( $candidate_year >= 1900 && $candidate_year <= $this_year ) {
				$year = $candidate_year;
			}
		}

		// Validate day-of-month; use a leap year (2000) as the reference when
		// no birth year was given, so "Feb 29" remains selectable without one.
		if ( ! checkdate( $month, $day, $year ?: 2000 ) ) {
			return;
		}

		$show_year = ! empty( $data['birthday_show_year'] );

		$privacy = (string) ( $data['birthday_privacy'] ?? 'friends' );
		if ( ! in_array( $privacy, [ 'everyone', 'friends', 'only_me' ], true ) ) {
			$privacy = 'friends';
		}

		/**
		 * Filter whether tracking (i.e. persisting) a birthday should proceed
		 * for this user. Lets other code veto storage without touching this
		 * repository, mirroring the bndc_profile_view_should_track pattern.
		 *
		 * @since 1.8.0
		 * @param bool  $should_save
		 * @param int   $user_id
		 * @param array $data Raw payload (birthday_* keys).
		 */
		if ( ! apply_filters( 'bndc_birthday_should_save', true, $user_id, $data ) ) {
			return;
		}

		global $wpdb;

		$wpdb->replace(
			$this->table,
			[
				'user_id'    => $user_id,
				'birth_month' => $month,
				'birth_day'   => $day,
				'birth_year'  => $year,
				'show_year'   => $show_year ? 1 : 0,
				'privacy'     => $privacy,
				'updated_at'  => current_time( 'mysql', true ),
			],
			// A null $year value is written as SQL NULL by wpdb regardless of
			// the format string here (wpdb special-cases is_null() values
			// before formats are applied), so '%d' is safe either way.
			[ '%d', '%d', '%d', '%d', '%d', '%s', '%s' ]
		);

		$this->flush_cache();

		/**
		 * Fires after a member saves (or clears) their birthday.
		 *
		 * @since 1.8.0
		 * @param int $user_id
		 */
		do_action( 'bndc_birthday_saved', $user_id );
	}

	// -------------------------------------------------------------------------
	// Today / upcoming (widget, shortcode)
	// -------------------------------------------------------------------------

	/**
	 * Birthdays that fall today, visible to $viewer_id.
	 *
	 * @return array<int,array<string,mixed>>
	 */
	public function get_today( int $viewer_id, int $limit = 6 ): array {
		$rows = array_filter( $this->collect( $viewer_id ), static fn( array $r ): bool => 0 === $r['days_until'] );
		return array_slice( array_values( $rows ), 0, max( 1, $limit ) );
	}

	/**
	 * Upcoming birthdays (1..$days days from now), visible to $viewer_id,
	 * soonest first.
	 *
	 * @return array<int,array<string,mixed>>
	 */
	public function get_upcoming( int $viewer_id, int $days = 7, int $limit = 6 ): array {
		$days = max( 1, $days );
		$rows = array_filter(
			$this->collect( $viewer_id ),
			static fn( array $r ): bool => $r['days_until'] >= 1 && $r['days_until'] <= $days
		);
		return array_slice( array_values( $rows ), 0, max( 1, $limit ) );
	}

	/**
	 * Build the full, viewer-filtered, sorted candidate list backing both
	 * get_today() and get_upcoming().
	 *
	 * @return array<int,array{user_id:int,name:string,avatar_url:string,month:int,day:int,days_until:int,turning_age:int|null}>
	 */
	private function collect( int $viewer_id ): array {
		$today      = new \DateTimeImmutable( current_time( 'mysql' ) );
		$candidates = $this->get_candidates();
		$friends    = new FriendRepository();

		$out = [];
		foreach ( $candidates as $row ) {
			$user_id = (int) $row['user_id'];

			// A user always sees their own upcoming birthday regardless of
			// their privacy setting (it only restricts OTHER people's view).
			if ( 'friends' === $row['privacy'] && $viewer_id !== $user_id ) {
				if ( $viewer_id <= 0 || ! $friends->are_friends( $viewer_id, $user_id ) ) {
					continue;
				}
			}
			// 'everyone' always visible (including to guests); 'only_me' rows
			// are never even written to $candidates — see get_candidates().

			$user = get_userdata( $user_id );
			if ( ! $user ) {
				continue; // Deleted user with a stale row.
			}

			$month = (int) $row['birth_month'];
			$day   = (int) $row['birth_day'];
			$occ   = $this->next_occurrence( $month, $day, $today );

			$turning_age = null;
			if ( ! empty( $row['show_year'] ) && ! empty( $row['birth_year'] ) ) {
				$turning_age = (int) $occ['date']->format( 'Y' ) - (int) $row['birth_year'];
			}

			$out[] = [
				'user_id'     => $user_id,
				'name'        => $user->display_name,
				'username'    => $user->user_login,
				'avatar_url'  => get_avatar_url( $user_id, [ 'size' => 40 ] ),
				'month'       => $month,
				'day'         => $day,
				'days_until'  => $occ['days_until'],
				'turning_age' => $turning_age,
			];
		}

		usort( $out, static fn( array $a, array $b ): int => $a['days_until'] <=> $b['days_until'] );

		return $out;
	}

	/**
	 * The next occurrence of a (month, day) birthday from $today — this
	 * year's date if it hasn't passed yet, otherwise next year's. Handles
	 * the Dec→Jan wraparound for free (no special-casing needed) and treats
	 * Feb 29 as Feb 28 in non-leap years.
	 *
	 * @return array{date:\DateTimeImmutable, days_until:int}
	 */
	private function next_occurrence( int $month, int $day, \DateTimeImmutable $today ): array {
		$year = (int) $today->format( 'Y' );
		$date = $this->safe_date( $year, $month, $day );

		if ( $date < $today->setTime( 0, 0 ) ) {
			$date = $this->safe_date( $year + 1, $month, $day );
		}

		$days_until = (int) $today->setTime( 0, 0 )->diff( $date )->days;

		return [ 'date' => $date, 'days_until' => $days_until ];
	}

	private function safe_date( int $year, int $month, int $day ): \DateTimeImmutable {
		if ( 2 === $month && 29 === $day && ! checkdate( 2, 29, $year ) ) {
			$day = 28;
		}
		return new \DateTimeImmutable( sprintf( '%04d-%02d-%02d', $year, $month, $day ) );
	}

	/**
	 * All birthday rows except privacy=only_me, cached for 15 minutes.
	 * "only_me" is excluded at the query itself so a cache-inspection bug can
	 * never leak a hidden birthday to another viewer.
	 *
	 * @return array<int,array<string,mixed>>
	 */
	private function get_candidates(): array {
		$cached = get_transient( self::CACHE_KEY );
		if ( is_array( $cached ) ) {
			return $cached;
		}

		global $wpdb;

		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$rows = $wpdb->get_results(
			"SELECT user_id, birth_month, birth_day, birth_year, show_year, privacy
			 FROM {$this->table} WHERE privacy != 'only_me'",
			ARRAY_A
		) ?: [];

		set_transient( self::CACHE_KEY, $rows, 15 * MINUTE_IN_SECONDS );

		return $rows;
	}

	private function flush_cache(): void {
		delete_transient( self::CACHE_KEY );
	}
}
