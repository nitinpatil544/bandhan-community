<?php
/**
 * ProfileValuesImporter — bp_xprofile_data into bndc_profile_field_values.
 *
 * @package BandhanCommunity\Import\Importers
 */

declare( strict_types=1 );

namespace BandhanCommunity\Import\Importers;

defined( 'ABSPATH' ) || exit;

use BandhanCommunity\Import\AbstractImporter;

class ProfileValuesImporter extends AbstractImporter {

	public function step_id(): string {
		return 'profile_values';
	}

	public function label(): string {
		return __( 'Profile field values', 'bandhan-community' );
	}

	public function depends_on(): array {
		return [ 'profile_fields' ];
	}

	public function total(): int {
		$table = $this->src( 'bp_xprofile_data' );
		if ( null === $table ) {
			return 0;
		}

		global $wpdb;
		// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
		return (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$table}" );
	}

	public function run_batch( int $after, int $size ): array {
		$table = $this->src( 'bp_xprofile_data' );
		if ( null === $table ) {
			return $this->nothing( $after );
		}

		global $wpdb;

		// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
		$rows = $wpdb->get_results( $wpdb->prepare(
			// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			"SELECT * FROM {$table} WHERE id > %d ORDER BY id ASC LIMIT %d",
			$after,
			$size
		) );

		if ( empty( $rows ) ) {
			return $this->nothing( $after );
		}

		$fields = $this->map->targets( 'profile_fields', array_map( static fn( $r ) => (int) $r->field_id, $rows ) );
		$users  = $this->existing_users( array_map( static fn( $r ) => (int) $r->user_id, $rows ) );

		$dest     = $this->dest( 'bndc_profile_field_values' );
		$imported = 0;

		foreach ( $rows as $row ) {
			$source_id = (int) $row->id;

			if ( null !== $this->map->target( 'profile_values', $source_id ) ) {
				continue;
			}

			$field_id = $fields[ (int) $row->field_id ] ?? 0;
			$user_id  = (int) $row->user_id;

			if ( ! $field_id || ! isset( $users[ $user_id ] ) ) {
				continue;
			}

			// BuddyPress serialises multi-value answers. Storing the raw PHP
			// serialisation would render as 'a:2:{i:0;s:3:"..."}' on the
			// profile, so it is unpacked into a comma-separated list, which is
			// what Bandhan Community's multi-value fields expect.
			$value = (string) $row->value;
			if ( is_serialized( $value ) ) {
				$unpacked = maybe_unserialize( $value );
				$value    = is_array( $unpacked )
					? implode( ', ', array_map( 'strval', $unpacked ) )
					: (string) $unpacked;
			}

			if ( '' === trim( $value ) ) {
				continue;
			}

			// An answer the member has already given in Bandhan Community wins.
			// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
			$existing = (int) $wpdb->get_var( $wpdb->prepare(
				// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
				"SELECT id FROM {$dest} WHERE user_id = %d AND field_id = %d LIMIT 1",
				$user_id,
				$field_id
			) );

			if ( $existing ) {
				$this->map->record( 'profile_values', $source_id, $existing );
				continue;
			}

			$inserted = $wpdb->insert( $dest, [
				'user_id'  => $user_id,
				'field_id' => $field_id,
				'value'    => $value,
			], [ '%d', '%d', '%s' ] );

			if ( $inserted ) {
				$this->map->record( 'profile_values', $source_id, (int) $wpdb->insert_id );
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
