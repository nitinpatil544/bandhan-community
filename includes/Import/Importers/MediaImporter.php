<?php
/**
 * MediaImporter — BuddyBoss bp_media / bp_document → bndc_media.
 *
 * Schema confirmed against a live BuddyBoss Platform 3.4.4 install.
 *
 * Only the *reference* moves. attachment_id already points at a row in
 * wp_posts, and a same-site migration leaves the file exactly where it is — so
 * nothing is copied, re-uploaded or re-encoded. That is why this step is fast
 * and why it cannot corrupt anyone's media library: the worst case is a row in
 * bndc_media pointing at an attachment that is still perfectly intact.
 *
 * BuddyPress has no equivalent tables, so this step only appears when a
 * BuddyBoss install is detected.
 *
 * @package BandhanCommunity\Import
 * @since   1.0.0
 */

declare( strict_types=1 );

namespace BandhanCommunity\Import\Importers;

defined( 'ABSPATH' ) || exit;

use BandhanCommunity\Import\AbstractImporter;
use BandhanCommunity\Import\Canonical;

class MediaImporter extends AbstractImporter {

	public function step_id(): string {
		return Canonical::MEDIA;
	}

	public function label(): string {
		return __( 'Media', 'bandhan-community' );
	}

	/**
	 * Media attaches to activity, so activity has to exist first for the
	 * attachment to land on the right post.
	 */
	public function depends_on(): array {
		return [ Canonical::ACTIVITIES ];
	}

	/**
	 * Also requires the destination table.
	 *
	 * bndc_media is created by migration 0004, which ships in the free plugin and
	 * so is normally present — but a site whose migrations were interrupted
	 * would otherwise offer this step, run it, and insert nothing while
	 * reporting success. Checking makes that case say so instead.
	 */
	public function is_ready(): bool {
		global $wpdb;

		$dest  = $this->dest( 'bndc_media' );
		$found = $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( $dest ) ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- one-off table existence check.

		return parent::is_ready() && $found === $dest;
	}

	public function not_ready_reason(): string {
		$reason = parent::not_ready_reason();

		if ( '' !== $reason ) {
			return $reason;
		}

		return $this->is_ready()
			? ''
			: __( 'The Bandhan Community media table is missing. Deactivate and reactivate Bandhan Community to finish its database setup, then try again.', 'bandhan-community' );
	}

	public function total(): int {
		$table = $this->src( 'bp_media' );

		if ( null === $table ) {
			return 0;
		}

		global $wpdb;

		// $table is a table name resolved by src() from the site's own prefix, never user input.
		$count = $wpdb->get_var( "SELECT COUNT(*) FROM {$table}" ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.PreparedSQL.NotPrepared

		return (int) $count;
	}

	public function run_batch( int $after, int $size ): array {
		$table = $this->src( 'bp_media' );

		if ( null === $table ) {
			return $this->nothing( $after );
		}

		global $wpdb;

		// $table is a table name resolved by src() from the site's own prefix, never user input; values are prepared.
		$sql  = $wpdb->prepare( "SELECT * FROM {$table} WHERE id > %d ORDER BY id ASC LIMIT %d", $after, $size ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$rows = $wpdb->get_results( $sql ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.NotPrepared

		if ( empty( $rows ) ) {
			return $this->nothing( $after );
		}

		$dest     = $this->dest( 'bndc_media' );
		$users    = $this->existing_users( array_map( static fn( $r ): int => (int) $r->user_id, $rows ) );
		$imported = 0;
		$cursor   = $after;

		foreach ( $rows as $row ) {
			$source_id = (int) $row->id;
			$cursor    = max( $cursor, $source_id );

			if ( null !== $this->map->target( $this->object_type(), $source_id ) ) {
				continue;
			}

			$user_id       = (int) $row->user_id;
			$attachment_id = (int) $row->attachment_id;

			if ( ! isset( $users[ $user_id ] ) || $attachment_id < 1 ) {
				continue;
			}

			// The attachment is the whole point of the row. If it has been
			// deleted from the media library there is no file to show, and a
			// media row with no file renders as a broken image.
			$url = (string) wp_get_attachment_url( $attachment_id );

			if ( '' === $url ) {
				continue;
			}

			$activity_id = null;

			if ( ! empty( $row->activity_id ) ) {
				$activity_id = $this->map->target( Canonical::ACTIVITIES, (int) $row->activity_id );
			}

			$inserted = $wpdb->insert(
				$dest,
				[
					'user_id'       => $user_id,
					'activity_id'   => $activity_id,
					'attachment_id' => $attachment_id,
					'type'          => $this->media_type( $attachment_id ),
					'url'           => $url,
					'thumbnail_url' => (string) wp_get_attachment_image_url( $attachment_id, 'medium' ) ?: null,
					'mime_type'     => (string) get_post_mime_type( $attachment_id ) ?: null,
					'alt_text'      => (string) get_post_meta( $attachment_id, '_wp_attachment_image_alt', true ) ?: null,
					'created_at'    => Canonical::date( $row->date_created ?? '' ),
				],
				[ '%d', '%d', '%d', '%s', '%s', '%s', '%s', '%s', '%s' ]
			);

			if ( $inserted ) {
				$this->map->record( $this->object_type(), $source_id, (int) $wpdb->insert_id );
				$imported++;
			}
		}

		return [ 'processed' => count( $rows ), 'imported' => $imported, 'cursor' => $cursor ];
	}

	/**
	 * Our media type, derived from the attachment's real MIME type.
	 *
	 * Taken from WordPress rather than from BuddyBoss's own `type` column,
	 * because the destination column is an ENUM and a value outside it is
	 * silently coerced to the first option — which would file every video as a
	 * photo without any error to notice.
	 */
	private function media_type( int $attachment_id ): string {
		$mime = (string) get_post_mime_type( $attachment_id );

		if ( str_starts_with( $mime, 'video/' ) ) {
			return 'video';
		}

		if ( str_starts_with( $mime, 'audio/' ) ) {
			return 'audio';
		}

		if ( 'image/gif' === $mime ) {
			return 'gif';
		}

		if ( str_starts_with( $mime, 'image/' ) ) {
			return 'photo';
		}

		return 'document';
	}
}
