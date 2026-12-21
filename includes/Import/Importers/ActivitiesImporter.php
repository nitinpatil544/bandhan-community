<?php
/**
 * ActivitiesImporter — bp_activity into bndc_activities.
 *
 * Two things about bp_activity trip up naive importers:
 *
 *   1. It is not only posts. BuddyPress stores a 'last_activity' heartbeat row
 *      per user in the same table, plus records for joining a group, becoming
 *      friends and so on. Importing them wholesale fills the feed with noise
 *      and, in the case of last_activity, with rows whose content is empty.
 *
 *   2. Comments live here too, as type 'activity_comment'. They belong in
 *      bndc_comments and are handled by CommentsImporter, so they are excluded
 *      here — otherwise every reply would appear as a top-level post.
 *
 * @package BandhanCommunity\Import\Importers
 */

declare( strict_types=1 );

namespace BandhanCommunity\Import\Importers;

defined( 'ABSPATH' ) || exit;

use BandhanCommunity\Import\AbstractImporter;

class ActivitiesImporter extends AbstractImporter {

	/**
	 * Activity types that carry a member-written post.
	 *
	 * Anything outside this list is skipped by default: system records like
	 * joined_group or friendship_created are already represented natively in
	 * Bandhan Community by the membership and friendship rows themselves, so
	 * importing them would duplicate the same fact in two places.
	 *
	 * @var string[]
	 */
	private const CONTENT_TYPES = [ 'activity_update', 'activity_comment' ];

	public function step_id(): string {
		return 'activities';
	}

	public function label(): string {
		return __( 'Activity posts', 'bandhan-community' );
	}

	public function depends_on(): array {
		return [ 'groups' ];
	}

	/** WHERE clause shared by total() and run_batch() so they cannot drift. */
	private function where(): string {
		return "type = 'activity_update' AND content <> ''";
	}

	public function total(): int {
		$table = $this->src( 'bp_activity' );
		if ( null === $table ) {
			return 0;
		}

		global $wpdb;
		// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
		return (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$table} WHERE type = 'activity_update' AND content <> ''" );
	}

	public function run_batch( int $after, int $size ): array {
		$table = $this->src( 'bp_activity' );
		if ( null === $table ) {
			return $this->nothing( $after );
		}

		global $wpdb;

		// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
		$rows = $wpdb->get_results( $wpdb->prepare(
			// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			"SELECT * FROM {$table} WHERE id > %d AND {$this->where()} ORDER BY id ASC LIMIT %d",
			$after,
			$size
		) );

		if ( empty( $rows ) ) {
			return $this->nothing( $after );
		}

		$users = $this->existing_users( array_map( static fn( $r ) => (int) $r->user_id, $rows ) );

		// Group activity carries the group in item_id when component = 'groups'.
		$group_source_ids = [];
		foreach ( $rows as $row ) {
			if ( 'groups' === (string) $row->component ) {
				$group_source_ids[] = (int) $row->item_id;
			}
		}
		$groups = $this->map->targets( 'groups', $group_source_ids );

		$dest     = $this->dest( 'bndc_activities' );
		$imported = 0;

		foreach ( $rows as $row ) {
			$source_id = (int) $row->id;

			if ( null !== $this->map->target( 'activities', $source_id ) ) {
				continue;
			}

			$user_id = (int) $row->user_id;
			if ( ! isset( $users[ $user_id ] ) ) {
				continue;
			}

			// Spam stays out. BuddyPress only marks it; it does not delete it.
			if ( ! empty( $row->is_spam ) ) {
				continue;
			}

			$group_id = null;
			if ( 'groups' === (string) $row->component ) {
				$group_id = $groups[ (int) $row->item_id ] ?? null;

				// A group post whose group did not import would otherwise
				// become a public site-wide post, which leaks content that was
				// posted somewhere restricted. Skip it instead.
				if ( ! $group_id ) {
					continue;
				}
			}

			// hide_sitewide is BuddyPress's flag for "not for the public
			// stream". Group posts take their audience from the group itself,
			// so the flag is only meaningful outside a group.
			$privacy = 'public';
			if ( ! $group_id && ! empty( $row->hide_sitewide ) ) {
				$privacy = 'friends';
			}

			$content = (string) $row->content;

			$inserted = $wpdb->insert( $dest, [
				'user_id'      => $user_id,
				'type'         => 'status',
				'content'      => wp_strip_all_tags( $content ),
				'content_html' => wp_kses_post( $content ),
				'privacy'      => $privacy,
				'status'       => 'published',
				'group_id'     => $group_id,
				'created_at'   => $this->date( $row->date_recorded ?? null ),
			], [ '%d', '%s', '%s', '%s', '%s', '%s', '%d', '%s' ] );

			if ( $inserted ) {
				$this->map->record( 'activities', $source_id, (int) $wpdb->insert_id );
				$imported++;
			}
		}

		return [
			'processed' => count( $rows ),
			'imported'  => $imported,
			'cursor'    => (int) end( $rows )->id,
		];
	}
}
