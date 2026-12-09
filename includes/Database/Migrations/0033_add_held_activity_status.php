<?php
/**
 * Migration 0033 — add 'held' to bndc_activities.status.
 *
 * AI moderation needs a way to hide a post pending human review. The first
 * attempt used an activity meta flag, which would have been an orphan: meta is
 * invisible to the feed query, so every read path would have needed its own
 * exclusion and any path that forgot would have displayed the held post as
 * though nothing had happened.
 *
 * FeedRepository already filters `a.status = 'published'` as a hard WHERE
 * clause on an indexed column, so one more enum value hides held content from
 * the main feed, group feeds, profile timelines and search at once — no new
 * query, no new filter to keep in sync, and nothing destroyed: 'held' is
 * reversible by setting the row back to 'published'.
 *
 * Why this is a separate migration rather than part of 0032, where it started:
 * 0032 had already run on the development install by the time the ALTER was
 * added to it, and the runner does not re-run a migration it has recorded. The
 * edit was therefore a silent no-op — the tables existed, the enum did not, and
 * nothing anywhere reported a problem. It was caught only because the AI status
 * endpoint reports `held_supported`. A migration that has run is immutable; a
 * new change needs a new file.
 *
 * @package BandhanCommunity\Database\Migrations
 */

declare( strict_types=1 );

use BandhanCommunity\Database\MigrationContract;

defined( 'ABSPATH' ) || exit;

return new class() implements MigrationContract {

	private const VALUES = "'published','draft','scheduled','deleted','held'";

	public function up(): void {
		global $wpdb;

		$activities = $wpdb->prefix . 'bndc_activities';

		// dbDelta cannot alter an ENUM, so this is an explicit ALTER. Guarded on
		// the current definition so it is safe to run repeatedly and cheap when
		// there is nothing to do.
		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$column = $wpdb->get_row( "SHOW COLUMNS FROM {$activities} LIKE 'status'" );

		if ( ! $column || str_contains( (string) $column->Type, "'held'" ) ) {
			return;
		}

		// Table name and ENUM list are plugin constants, never user input.
		$sql = "ALTER TABLE {$activities} MODIFY status ENUM(" . self::VALUES . ") NOT NULL DEFAULT 'published'";
		$wpdb->query( $sql ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared,WordPress.DB.PreparedSQL.InterpolatedNotPrepared
	}

	public function down(): void {
		global $wpdb;

		$activities = $wpdb->prefix . 'bndc_activities';

		// Release anything currently held before narrowing the column back.
		// Without this, MySQL would coerce those rows to an empty string and the
		// posts would vanish from every feed permanently — a rollback that
		// destroys members' content is worse than no rollback.
		// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
		$wpdb->query( "UPDATE {$activities} SET status = 'published' WHERE status = 'held'" );

		// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
		$wpdb->query(
			"ALTER TABLE {$activities}
			 MODIFY status ENUM('published','draft','scheduled','deleted')
			 NOT NULL DEFAULT 'published'"
		);
	}
};
