<?php
/**
 * Migration 0007 — Reconcile denormalised activity counters.
 *
 * The activities table keeps denormalised `reaction_count` and `comment_count`
 * columns for performance. Externally-seeded/imported data (e.g. a dummy
 * content generator) can set these to values that don't match the actual rows
 * in bndc_reactions / bndc_comments, so the post badge and the real list disagree.
 *
 * This recomputes both counters from the source tables so they're accurate.
 *
 * @package BandhanCommunity\Database\Migrations
 */

declare( strict_types=1 );

use BandhanCommunity\Database\MigrationContract;

defined( 'ABSPATH' ) || exit;

return new class() implements MigrationContract {

	public function up(): void {
		global $wpdb;

		$activities = $wpdb->prefix . 'bndc_activities';
		$reactions  = $wpdb->prefix . 'bndc_reactions';
		$comments   = $wpdb->prefix . 'bndc_comments';

		// Reaction count = real rows in bndc_reactions for this activity.
		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table names only, no user input.
		$wpdb->query(
			"UPDATE {$activities} act
			 SET act.reaction_count = (
				SELECT COUNT(*) FROM {$reactions} rx
				WHERE rx.object_type = 'activity' AND rx.object_id = act.id
			 )"
		);

		// Comment count = approved, non-deleted comments for this activity.
		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table names only, no user input.
		$wpdb->query(
			"UPDATE {$activities} act
			 SET act.comment_count = (
				SELECT COUNT(*) FROM {$comments} cm
				WHERE cm.activity_id = act.id
				  AND cm.status = 'approved'
				  AND cm.deleted_at IS NULL
			 )"
		);
	}

	public function down(): void {
		// No-op: these counters are derived, nothing to roll back.
	}
};
