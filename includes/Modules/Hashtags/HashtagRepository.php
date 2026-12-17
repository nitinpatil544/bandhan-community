<?php
/**
 * HashtagRepository — parse, store and query post hashtags.
 *
 * Tables (created in migration 0003):
 *  - bndc_hashtags          : id, name, slug, post_count, created_at
 *  - bndc_hashtag_activity  : hashtag_id, activity_id (composite PK)
 *
 * @package BandhanCommunity\Modules\Hashtags
 */

declare( strict_types=1 );

namespace BandhanCommunity\Modules\Hashtags;

defined( 'ABSPATH' ) || exit;

use BandhanCommunity\Database\Repository;

/**
 * Class HashtagRepository
 */
class HashtagRepository extends Repository {

	protected function get_table_name(): string {
		return 'bndc_hashtags';
	}

	private function link_table(): string {
		global $wpdb;
		return $wpdb->prefix . 'bndc_hashtag_activity';
	}

	/**
	 * Extract unique hashtag names from text (without the leading #).
	 * Matches letters, numbers and underscore (Unicode-aware); a tag must
	 * contain at least one letter so "#123" is ignored.
	 *
	 * @return string[] Lower-cased tag names, de-duplicated, max 30.
	 */
	public static function extract( string $text ): array {
		if ( '' === trim( $text ) ) {
			return [];
		}

		preg_match_all( '/(?:^|[^&\w])#([\p{L}0-9_]*\p{L}[\p{L}0-9_]*)/u', $text, $m );
		$tags = array_map( static fn( $t ) => mb_strtolower( $t ), $m[1] ?? [] );
		$tags = array_values( array_unique( array_filter( $tags ) ) );

		return array_slice( $tags, 0, 30 );
	}

	/**
	 * Sync the hashtags for an activity: (re)build its links and keep the
	 * per-tag post_count accurate. Safe to call on create and on edit.
	 */
	public function sync_for_activity( int $activity_id, string $content ): void {
		$tags = self::extract( $content );

		// Remove existing links first so edits don't leave stale counts.
		$this->remove_for_activity( $activity_id );

		if ( empty( $tags ) ) {
			return;
		}

		global $wpdb;
		$link = $this->link_table();

		foreach ( $tags as $name ) {
			$slug = $this->slugify( $name );
			if ( '' === $slug ) {
				continue;
			}

			$hashtag_id = $this->upsert( $name, $slug );
			if ( ! $hashtag_id ) {
				continue;
			}

			$inserted = $wpdb->query( $wpdb->prepare(
				"INSERT IGNORE INTO {$link} (hashtag_id, activity_id) VALUES (%d, %d)",
				$hashtag_id,
				$activity_id
			) );

			if ( $inserted ) {
				// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
				$wpdb->query( $wpdb->prepare(
					"UPDATE {$this->table} SET post_count = post_count + 1 WHERE id = %d",
					$hashtag_id
				) );
			}
		}
	}

	/**
	 * Remove all hashtag links for an activity and decrement counts.
	 */
	public function remove_for_activity( int $activity_id ): void {
		global $wpdb;
		$link = $this->link_table();

		$hashtag_ids = $wpdb->get_col( $wpdb->prepare(
			"SELECT hashtag_id FROM {$link} WHERE activity_id = %d",
			$activity_id
		) );

		if ( empty( $hashtag_ids ) ) {
			return;
		}

		$wpdb->query( $wpdb->prepare( "DELETE FROM {$link} WHERE activity_id = %d", $activity_id ) );

		foreach ( array_map( 'intval', $hashtag_ids ) as $hid ) {
			// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			$wpdb->query( $wpdb->prepare(
				"UPDATE {$this->table} SET post_count = GREATEST(post_count - 1, 0) WHERE id = %d",
				$hid
			) );
		}
	}

	/**
	 * Find or create a hashtag row, returning its ID.
	 */
	private function upsert( string $name, string $slug ): int {
		global $wpdb;

		$existing = (int) $wpdb->get_var( $wpdb->prepare(
			"SELECT id FROM {$this->table} WHERE slug = %s LIMIT 1",
			$slug
		) );
		if ( $existing ) {
			return $existing;
		}

		$ok = $wpdb->insert(
			$this->table,
			[ 'name' => $name, 'slug' => $slug ],
			[ '%s', '%s' ]
		);

		return $ok ? (int) $wpdb->insert_id : 0;
	}

	private function slugify( string $name ): string {
		$slug = sanitize_title( $name );
		return is_string( $slug ) ? substr( $slug, 0, 200 ) : '';
	}

	/**
	 * Top hashtags, counted from publicly visible posts only.
	 *
	 * The stored post_count also includes friends-only, private and group
	 * posts, so it must not be shown to everyone. The count here is rebuilt
	 * from posts that anybody may read: published, public and not in a group.
	 *
	 * @return object[] Rows of { id, name, slug, post_count }.
	 */
	public function get_trending( int $limit = 8 ): array {
		global $wpdb;
		$limit = max( 1, min( $limit, 50 ) );

		$cache_key = 'bndc_trending_' . $limit;
		$cached    = get_transient( $cache_key );
		if ( is_array( $cached ) ) {
			return $cached;
		}

		$link       = $this->link_table();
		$activities = $wpdb->prefix . 'bndc_activities';

		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$rows = $wpdb->get_results( $wpdb->prepare(
			"SELECT h.id, h.name, h.slug, COUNT(a.id) AS post_count
			 FROM {$this->table} h
			 INNER JOIN {$link} ha ON ha.hashtag_id = h.id
			 INNER JOIN {$activities} a ON a.id = ha.activity_id
			 WHERE a.privacy = 'public'
			   AND a.status = 'published'
			   AND a.deleted_at IS NULL
			   AND a.group_id IS NULL
			 GROUP BY h.id, h.name, h.slug
			 ORDER BY post_count DESC, h.id DESC
			 LIMIT %d",
			$limit
		) );

		$rows = is_array( $rows ) ? $rows : [];
		set_transient( $cache_key, $rows, 2 * MINUTE_IN_SECONDS );

		return $rows;
	}

	/**
	 * Look up a single hashtag by slug.
	 */
	public function get_by_slug( string $slug ): ?object {
		global $wpdb;
		return $wpdb->get_row( $wpdb->prepare(
			"SELECT id, name, slug, post_count FROM {$this->table} WHERE slug = %s LIMIT 1",
			$slug
		) );
	}

	/**
	 * Remove orphaned tags (post_count = 0) — run periodically via cron.
	 */
	public function prune_empty(): int {
		global $wpdb;
		return (int) $wpdb->query( "DELETE FROM {$this->table} WHERE post_count <= 0" );
	}
}
