<?php
/**
 * CommentsImporter — bp_activity rows of type 'activity_comment' into bndc_comments.
 *
 * BuddyPress stores replies in the activity table alongside posts. The linkage
 * is:
 *
 *   item_id           the root activity the thread hangs off
 *   secondary_item_id the immediate parent — either that same root activity
 *                     (a first-level reply) or another comment (a nested one)
 *
 * bndc_comments caps nesting at two levels, matching the free plugin's threading,
 * so anything deeper is flattened onto its nearest imported ancestor rather
 * than dropped. Losing a reply would be worse than moving it up a level.
 *
 * @package BandhanCommunity\Import\Importers
 */

declare( strict_types=1 );

namespace BandhanCommunity\Import\Importers;

defined( 'ABSPATH' ) || exit;

use BandhanCommunity\Import\AbstractImporter;

class CommentsImporter extends AbstractImporter {

	public function step_id(): string {
		return 'comments';
	}

	public function label(): string {
		return __( 'Comments', 'bandhan-community' );
	}

	public function depends_on(): array {
		return [ 'activities' ];
	}

	private function where(): string {
		return "type = 'activity_comment' AND content <> ''";
	}

	public function total(): int {
		$table = $this->src( 'bp_activity' );
		if ( null === $table ) {
			return 0;
		}

		global $wpdb;
		// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
		return (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$table} WHERE type = 'activity_comment' AND content <> ''" );
	}

	public function run_batch( int $after, int $size ): array {
		$table = $this->src( 'bp_activity' );
		if ( null === $table ) {
			return $this->nothing( $after );
		}

		global $wpdb;

		// Ascending ID order matters: a parent comment always has a lower ID
		// than its replies, so parents are imported before the children that
		// reference them and the parent lookup resolves within the same run.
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

		$users      = $this->existing_users( array_map( static fn( $r ) => (int) $r->user_id, $rows ) );
		$activities = $this->map->targets( 'activities', array_map( static fn( $r ) => (int) $r->item_id, $rows ) );
		$parents    = $this->map->targets( 'comments', array_map( static fn( $r ) => (int) $r->secondary_item_id, $rows ) );

		$dest     = $this->dest( 'bndc_comments' );
		$imported = 0;

		foreach ( $rows as $row ) {
			$source_id = (int) $row->id;

			if ( null !== $this->map->target( 'comments', $source_id ) ) {
				continue;
			}

			$user_id = (int) $row->user_id;
			if ( ! isset( $users[ $user_id ] ) || ! empty( $row->is_spam ) ) {
				continue;
			}

			// Without its activity a comment has nothing to attach to. The
			// activity may have been skipped as spam or as a deleted author's,
			// in which case the reply should go too.
			$activity_id = $activities[ (int) $row->item_id ] ?? 0;
			if ( ! $activity_id ) {
				continue;
			}

			// secondary_item_id pointing at the root activity means a
			// first-level reply; pointing at another comment means nested.
			$parent_id = null;
			$depth     = 0;

			if ( (int) $row->secondary_item_id !== (int) $row->item_id ) {
				$parent_id = $parents[ (int) $row->secondary_item_id ] ?? null;

				if ( $parent_id ) {
					// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
					$parent_depth = (int) $wpdb->get_var( $wpdb->prepare(
						// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
						"SELECT depth FROM {$dest} WHERE id = %d LIMIT 1",
						$parent_id
					) );

					if ( $parent_depth >= 1 ) {
						// Deeper than we support — reattach to the grandparent
						// so the reply survives at the deepest allowed level.
						// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
						$grandparent = $wpdb->get_var( $wpdb->prepare(
							// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
							"SELECT parent_id FROM {$dest} WHERE id = %d LIMIT 1",
							$parent_id
						) );

						$parent_id = $grandparent ? (int) $grandparent : $parent_id;
					}

					$depth = 1;
				}
			}

			$content = (string) $row->content;

			$inserted = $wpdb->insert( $dest, [
				'activity_id'  => $activity_id,
				'user_id'      => $user_id,
				'parent_id'    => $parent_id,
				'depth'        => $depth,
				'content'      => wp_strip_all_tags( $content ),
				'content_html' => wp_kses_post( $content ),
				'status'       => 'approved',
				'created_at'   => $this->date( $row->date_recorded ?? null ),
			], [ '%d', '%d', '%d', '%d', '%s', '%s', '%s', '%s' ] );

			if ( $inserted ) {
				$comment_id = (int) $wpdb->insert_id;
				$this->map->record( 'comments', $source_id, $comment_id );
				$imported++;

				// Keep the denormalised counter on the activity honest.
				$activities_table = $this->dest( 'bndc_activities' );
				// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
				$wpdb->query( $wpdb->prepare(
					// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
					"UPDATE {$activities_table} SET comment_count = comment_count + 1 WHERE id = %d",
					$activity_id
				) );
			}
		}

		return [
			'processed' => count( $rows ),
			'imported'  => $imported,
			'cursor'    => (int) end( $rows )->id,
		];
	}
}
