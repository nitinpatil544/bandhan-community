<?php
/**
 * TermRepository — the restricted-word list and its allow-list.
 *
 * @package BandhanCommunity\Modules\Moderation
 */

declare( strict_types=1 );

namespace BandhanCommunity\Modules\Moderation;

defined( 'ABSPATH' ) || exit;

use BandhanCommunity\Database\Repository;

class TermRepository extends Repository {

	private const CACHE_KEY   = 'bndc_moderation_rules';
	private const CACHE_GROUP = 'bandhan-community';

	protected function get_table_name(): string {
		return 'bndc_moderation_terms';
	}

	/**
	 * Restricted terms, cached for the whole request and across requests.
	 *
	 * Read on every write that carries text, so it must not be a query each
	 * time. The cache is busted explicitly on edit rather than given a TTL: a
	 * stale word list is a moderation hole, and an administrator who removes a
	 * term expects it gone now, not within five minutes.
	 *
	 * @return array<int,array{id:int,term:string,severity:string,match_type:string}>
	 */
	public function active_terms(): array {
		$cached = wp_cache_get( self::CACHE_KEY, self::CACHE_GROUP );

		if ( is_array( $cached ) ) {
			return $cached['terms'];
		}

		$rules = $this->load();

		wp_cache_set( self::CACHE_KEY, $rules, self::CACHE_GROUP );

		return $rules['terms'];
	}

	/**
	 * @return string[]
	 */
	public function allow_list(): array {
		$cached = wp_cache_get( self::CACHE_KEY, self::CACHE_GROUP );

		if ( is_array( $cached ) ) {
			return $cached['allow'];
		}

		$rules = $this->load();

		wp_cache_set( self::CACHE_KEY, $rules, self::CACHE_GROUP );

		return $rules['allow'];
	}

	/**
	 * One query for both lists.
	 *
	 * @return array{terms:array<int,array<string,mixed>>,allow:string[]}
	 */
	private function load(): array {
		global $wpdb;

		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$rows = $wpdb->get_results( "SELECT id, term, severity, match_type, is_allow FROM {$this->table}" );

		$terms = [];
		$allow = [];

		foreach ( (array) $rows as $row ) {
			if ( (int) $row->is_allow ) {
				$allow[] = (string) $row->term;
				continue;
			}

			$terms[] = [
				'id'         => (int) $row->id,
				'term'       => (string) $row->term,
				'severity'   => (string) $row->severity,
				'match_type' => (string) $row->match_type,
			];
		}

		// Longest allow-list entries first, so "assessment" is considered before
		// "assess" and the widest legitimate word wins the containment check.
		usort( $allow, static fn( string $a, string $b ): int => strlen( $b ) <=> strlen( $a ) );

		return [ 'terms' => $terms, 'allow' => $allow ];
	}

	public function flush_cache(): void {
		wp_cache_delete( self::CACHE_KEY, self::CACHE_GROUP );
	}

	/**
	 * Add a term. Returns the new id, or 0 when it already exists.
	 */
	public function add( string $term, string $severity = WordFilter::BLOCK, bool $is_allow = false, string $match_type = 'word' ): int {
		$term = trim( mb_strtolower( $term, 'UTF-8' ) );

		if ( '' === $term || mb_strlen( $term, 'UTF-8' ) > 190 ) {
			return 0;
		}

		$id = $this->insert(
			[
				'term'       => $term,
				'severity'   => $is_allow ? '' : $this->valid_severity( $severity ),
				'match_type' => 'substring' === $match_type ? 'substring' : 'word',
				'is_allow'   => $is_allow ? 1 : 0,
				'created_by' => get_current_user_id(),
				'created_at' => gmdate( 'Y-m-d H:i:s' ),
			],
			[ '%s', '%s', '%s', '%d', '%d', '%s' ]
		);

		$this->flush_cache();

		return (int) $id;
	}

	public function update_term( int $id, string $severity, string $match_type = 'word' ): void {
		$this->update(
			[
				'severity'   => $this->valid_severity( $severity ),
				'match_type' => 'substring' === $match_type ? 'substring' : 'word',
			],
			[ 'id' => $id ],
			[ '%s', '%s' ],
			[ '%d' ]
		);

		$this->flush_cache();
	}

	public function remove( int $id ): void {
		$this->delete( [ 'id' => $id ] );
		$this->flush_cache();
	}

	/**
	 * @return object[]
	 */
	public function all( bool $is_allow = false ): array {
		return $this->find_where( [ 'is_allow' => $is_allow ? 1 : 0 ], 'term', 'ASC' );
	}

	/**
	 * A starter list, loaded on request rather than shipped active.
	 *
	 * Nothing here is installed automatically. What a community treats as
	 * unacceptable differs enormously — a gaming clan and a bereavement support
	 * forum need different lists, and a plugin that arrives with opinions about
	 * which words are allowed would be wrong for most of them.
	 *
	 * But an empty list means the feature does nothing until an administrator
	 * types a hundred words in one at a time, which reads as broken. One click
	 * to a sensible baseline, then edit, is the honest middle: the choice is
	 * still theirs, it is just no longer a chore.
	 *
	 * Split by severity because the two groups are not comparable. Slurs are
	 * aimed at people and default to blocking; general swearing is often
	 * ordinary register in a casual community and defaults to flagging, so a
	 * moderator sees it without the member being stopped.
	 *
	 * @return array{block:string[],flag:string[]}
	 */
	public static function starter_list(): array {
		return (array) apply_filters( 'bndc_moderation_starter_list', [
			// Slurs and targeted abuse.
			'block' => [
				'nigger', 'nigga', 'faggot', 'fag', 'tranny', 'kike', 'spic',
				'chink', 'gook', 'wetback', 'paki', 'coon', 'raghead',
				'retard', 'retarded', 'mongoloid', 'cripple',
				'whore', 'slut', 'cunt', 'bitch',
				'kill yourself', 'kys', 'go die',
			],
			// General profanity — published, but a moderator sees it.
			'flag' => [
				'fuck', 'fucking', 'fucked', 'motherfucker', 'shit', 'bullshit',
				'asshole', 'arsehole', 'bastard', 'dick', 'prick', 'twat',
				'wanker', 'bollocks', 'piss', 'crap', 'douchebag',
			],
		] );
	}

	/**
	 * Install the starter list. Existing entries are left alone.
	 *
	 * @return int How many were added.
	 */
	public function seed_starter(): int {
		$added = 0;

		foreach ( self::starter_list() as $severity => $words ) {
			foreach ( $words as $word ) {
				if ( $this->add( $word, $severity ) ) {
					++$added;
				}
			}
		}

		$this->flush_cache();

		return $added;
	}

	private function valid_severity( string $severity ): string {
		return in_array( $severity, [ WordFilter::BLOCK, WordFilter::WARN, WordFilter::FLAG ], true )
			? $severity
			: WordFilter::BLOCK;
	}
}
