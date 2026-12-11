<?php
/**
 * FieldValueRepository — typed reads/writes for members' profile field VALUES
 * (the bndc_profile_field_values table).
 *
 * Multi-value types (multiselect/checkbox) are stored as a JSON array in the
 * existing LONGTEXT value column — no schema change, and single-value rows
 * stay plain strings, so anything reading old rows keeps working.
 *
 * @package BandhanCommunity\Modules\Profile\Fields
 */

declare( strict_types=1 );

namespace BandhanCommunity\Modules\Profile\Fields;

defined( 'ABSPATH' ) || exit;

class FieldValueRepository {

	public function __construct( private readonly FieldRepository $fields = new FieldRepository() ) {}

	/**
	 * All stored values for one user in a single query.
	 *
	 * @return array<int,array{value:string|array,privacy:?string}> field_id => row.
	 */
	public function for_user( int $user_id ): array {
		global $wpdb;
		$table = $wpdb->prefix . 'bndc_profile_field_values';

		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$rows = (array) $wpdb->get_results( $wpdb->prepare(
			"SELECT field_id, value, privacy FROM {$table} WHERE user_id = %d",
			$user_id
		) );

		$out = [];
		foreach ( $rows as $row ) {
			$field_id = (int) $row->field_id;
			$field    = $this->fields->find( $field_id );
			$out[ $field_id ] = [
				'value'   => $this->decode( (string) ( $row->value ?? '' ), $field ? $field->type : 'text' ),
				'privacy' => $row->privacy ?: null,
			];
		}
		return $out;
	}

	/**
	 * Values for many users at once (directory cards) for a set of fields.
	 * One IN query instead of one per member.
	 *
	 * @param int[] $user_ids
	 * @param int[] $field_ids
	 * @return array<int,array<int,array{value:string|array,privacy:?string}>> user_id => field_id => row.
	 */
	public function for_users( array $user_ids, array $field_ids ): array {
		$user_ids  = array_values( array_filter( array_map( 'intval', $user_ids ) ) );
		$field_ids = array_values( array_filter( array_map( 'intval', $field_ids ) ) );
		if ( ! $user_ids || ! $field_ids ) {
			return [];
		}

		global $wpdb;
		$table = $wpdb->prefix . 'bndc_profile_field_values';

		$placeholders_u = implode( ',', array_fill( 0, count( $user_ids ), '%d' ) );
		$placeholders_f = implode( ',', array_fill( 0, count( $field_ids ), '%d' ) );

		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$rows = (array) $wpdb->get_results( $wpdb->prepare(
			"SELECT user_id, field_id, value, privacy FROM {$table}
			 WHERE user_id IN ({$placeholders_u}) AND field_id IN ({$placeholders_f})",
			...array_merge( $user_ids, $field_ids )
		) );

		$out = [];
		foreach ( $rows as $row ) {
			$field = $this->fields->find( (int) $row->field_id );
			$out[ (int) $row->user_id ][ (int) $row->field_id ] = [
				'value'   => $this->decode( (string) ( $row->value ?? '' ), $field ? $field->type : 'text' ),
				'privacy' => $row->privacy ?: null,
			];
		}
		return $out;
	}

	/**
	 * Save one already-VALIDATED value (see FieldValidator). Sanitises with
	 * the type's sanitizer. Empty values delete the row (keeps the table
	 * lean and makes "unique" checks intuitive).
	 */
	public function save( int $user_id, object $field, mixed $value ): void {
		global $wpdb;
		$table = $wpdb->prefix . 'bndc_profile_field_values';

		$type      = FieldTypes::get( $field->type );
		$sanitized = $type ? call_user_func( $type['sanitize'], $value, $field ) : sanitize_text_field( (string) $value );
		$stored    = is_array( $sanitized ) ? (string) wp_json_encode( array_values( $sanitized ) ) : (string) $sanitized;

		if ( '' === $stored || '[]' === $stored ) {
			$wpdb->delete( $table, [ 'user_id' => $user_id, 'field_id' => $field->id ], [ '%d', '%d' ] );
			return;
		}

		// Preserve an existing member privacy override across value updates.
		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$existing_privacy = $wpdb->get_var( $wpdb->prepare(
			"SELECT privacy FROM {$table} WHERE user_id = %d AND field_id = %d",
			$user_id,
			$field->id
		) );

		$wpdb->replace(
			$table,
			[
				'user_id'  => $user_id,
				'field_id' => $field->id,
				'value'    => $stored,
				'privacy'  => $existing_privacy ?: null,
			],
			[ '%d', '%d', '%s', '%s' ]
		);
	}

	/**
	 * Set (or clear, with '') a member's per-field privacy override.
	 * Only meaningful when the field allows member overrides.
	 */
	public function set_privacy( int $user_id, int $field_id, string $privacy ): void {
		global $wpdb;
		$table = $wpdb->prefix . 'bndc_profile_field_values';

		if ( '' !== $privacy && ! in_array( $privacy, FieldRepository::PRIVACY_LEVELS, true ) ) {
			return;
		}

		// Only update an existing row — privacy without a value is meaningless.
		$wpdb->update(
			$table,
			[ 'privacy' => '' === $privacy ? null : $privacy ],
			[ 'user_id' => $user_id, 'field_id' => $field_id ],
			[ '%s' ],
			[ '%d', '%d' ]
		);
	}

	/**
	 * Whether another user already stores this exact value (for the "unique"
	 * validation rule).
	 */
	public function value_taken( object $field, string $stored_value, int $exclude_user_id ): bool {
		global $wpdb;
		$table = $wpdb->prefix . 'bndc_profile_field_values';

		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		return (bool) $wpdb->get_var( $wpdb->prepare(
			"SELECT 1 FROM {$table} WHERE field_id = %d AND value = %s AND user_id != %d LIMIT 1",
			$field->id,
			$stored_value,
			$exclude_user_id
		) );
	}

	/**
	 * How many members have a stored value for a field (delete warnings).
	 */
	public function count_values( int $field_id ): int {
		global $wpdb;
		$table = $wpdb->prefix . 'bndc_profile_field_values';

		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		return (int) $wpdb->get_var( $wpdb->prepare(
			"SELECT COUNT(*) FROM {$table} WHERE field_id = %d",
			$field_id
		) );
	}

	/**
	 * Decode a stored value into its runtime shape (array for multi types).
	 */
	private function decode( string $stored, string $type ): string|array {
		if ( ! FieldTypes::is_multi( $type ) ) {
			return $stored;
		}
		$decoded = json_decode( $stored, true );
		if ( is_array( $decoded ) ) {
			return array_values( array_map( 'strval', $decoded ) );
		}
		// A plain string in a multi field (e.g. type changed later) degrades
		// to a one-item list rather than data loss.
		return '' === $stored ? [] : [ $stored ];
	}
}
