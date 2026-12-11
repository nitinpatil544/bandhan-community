<?php
/**
 * BuddyBossAdapter — BuddyBoss Platform.
 *
 * BuddyBoss is a BuddyPress fork. It keeps BuddyPress's table names *and* the
 * meaning of their columns, which is why this extends the BuddyPress adapter
 * rather than reimplementing it: the existing importers already read these
 * tables correctly, and a parallel set would be duplicated code carrying
 * duplicated bugs.
 *
 * What differs is what BuddyBoss *adds* — media, documents and video — and,
 * more importantly, the fact that it is indistinguishable from BuddyPress by
 * table name alone. Without the detection below, a BuddyBoss site reports
 * itself as BuddyPress and everything BuddyBoss added is silently skipped.
 *
 * @package BandhanCommunity\Import
 * @since   1.0.0
 */

declare( strict_types=1 );

namespace BandhanCommunity\Import\Sources;

defined( 'ABSPATH' ) || exit;

use BandhanCommunity\Import\Canonical;
use BandhanCommunity\Import\SourceInfo;

class BuddyBossAdapter extends BuddyPressAdapter {

	/**
	 * Tables only BuddyBoss creates.
	 *
	 * Any one of these present means the site is, or has been, BuddyBoss.
	 */
	private const MARKER_TABLES = [ 'bp_document', 'bp_media', 'bp_video' ];

	public function id(): string {
		return 'buddyboss';
	}

	public function label(): string {
		return __( 'BuddyBoss Platform', 'bandhan-community' );
	}

	/**
	 * Ahead of BuddyPress. See the class docblock — this is the whole reason
	 * detection is ordered at all.
	 */
	public function detect_priority(): int {
		return 100;
	}

	public function detect(): ?SourceInfo {
		$prefix = $this->prefix();

		if ( null === $prefix ) {
			return null;
		}

		// A shared table name proves nothing here; only BuddyBoss's own tables
		// or its own constant do.
		if ( ! defined( 'BP_PLATFORM_VERSION' ) && ! $this->has_marker_table( $prefix ) ) {
			return null;
		}

		return new SourceInfo(
			$this->id(),
			$this->label(),
			$prefix,
			defined( 'BP_PLATFORM_VERSION' ) ? BP_PLATFORM_VERSION : null,
			[
				'components' => get_option( 'bp-active-components', [] ),
				'media'      => $this->has_marker_table( $prefix ),
			]
		);
	}

	private function has_marker_table( string $prefix ): bool {
		global $wpdb;

		foreach ( self::MARKER_TABLES as $name ) {
			$table = $prefix . $name;
			$found = $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( $table ) ) );

			if ( $found === $table ) {
				return true;
			}
		}

		return false;
	}

	public function table( string $logical ): ?string {
		// BuddyBoss's own tables, added to the inherited BuddyPress map.
		$extra = [
			'media'     => 'bp_media',
			'documents' => 'bp_document',
			'video'     => 'bp_video',
		];

		if ( isset( $extra[ $logical ] ) ) {
			$prefix = $this->prefix();

			return null === $prefix ? null : $prefix . $extra[ $logical ];
		}

		return parent::table( $logical );
	}

	public function required_columns( string $logical ): array {
		// Confirmed against a live BuddyBoss Platform 3.4.4 install, not taken
		// from documentation. Both tables also carry description, group_id,
		// message_id, menu_order and status, and bp_media additionally has
		// type; those are deliberately not required here, because naming a
		// column makes it mandatory and can block the whole step on a version
		// that happens to lack it.
		//
		// 3.4.4 is an old release. A newer BuddyBoss may add columns — which is
		// fine, extras never block — but if one ever *removes* any of these the
		// probe reports the step as not ready with the missing column named,
		// rather than importing something wrong.
		$extra = [
			'media'     => [ 'id', 'blog_id', 'attachment_id', 'user_id', 'title', 'album_id', 'activity_id', 'privacy', 'date_created' ],
			'documents' => [ 'id', 'blog_id', 'attachment_id', 'user_id', 'title', 'folder_id', 'activity_id', 'privacy', 'date_created' ],
		];

		return $extra[ $logical ] ?? parent::required_columns( $logical );
	}

	public function supports(): array {
		// Media is offered only when the table is actually there; a BuddyBoss
		// site with the media component switched off has no such table, and
		// offering a step that can only fail is worse than not offering it.
		$steps  = parent::supports();
		$prefix = $this->prefix();

		if ( null !== $prefix && $this->has_marker_table( $prefix ) ) {
			$steps[] = Canonical::MEDIA;
		}

		return $steps;
	}

	public function step_tables( string $step ): array {
		return Canonical::MEDIA === $step ? [ 'media' ] : parent::step_tables( $step );
	}
}
