<?php
/**
 * TermRepository — the restricted-word list and its allow-list.
 *
 * @package BuddyCommunity\Modules\Moderation
 */

declare( strict_types=1 );

namespace BuddyCommunity\Modules\Moderation;

use BuddyCommunity\Database\Repository;

class TermRepository extends Repository {

	private const CACHE_KEY   = 'bc_moderation_rules';
	private const CACHE_GROUP = 'buddycommunity';

	protected function get_table_name(): string {
		return 'bc_moderation_terms';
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

	private function valid_severity( string $severity ): string {
		return in_array( $severity, [ WordFilter::BLOCK, WordFilter::WARN, WordFilter::FLAG ], true )
			? $severity
			: WordFilter::BLOCK;
	}
}
