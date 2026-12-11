<?php
/**
 * ProfileRepository — database access for user profiles and custom fields.
 *
 * @package BandhanCommunity\Modules\Profile
 */

declare( strict_types=1 );

namespace BandhanCommunity\Modules\Profile;

defined( 'ABSPATH' ) || exit;

use BandhanCommunity\Database\Repository;

/**
 * Class ProfileRepository
 */
class ProfileRepository extends Repository {

	protected function get_table_name(): string {
		return 'bndc_profile_field_values';
	}

	/**
	 * Get all profile data for a user.
	 *
	 * @param int $user_id
	 * @return array{bio: string, fields: array<int, array{name: string, value: string}>}
	 */
	public function get_profile( int $user_id ): array {
		return [
			'bio'    => (string) get_user_meta( $user_id, 'bndc_bio', true ),
			'fields' => $this->get_custom_fields( $user_id ),
		];
	}

	/**
	 * Update a user's bio.
	 */
	public function update_bio( int $user_id, string $bio ): void {
		update_user_meta( $user_id, 'bndc_bio', sanitize_textarea_field( $bio ) );
	}

	/**
	 * Get custom field values for a user.
	 *
	 * @param int $user_id
	 * @return array<int, array{field_id: int, name: string, value: string}>
	 */
	public function get_custom_fields( int $user_id ): array {
		global $wpdb;

		$fields_table = $wpdb->prefix . 'bndc_profile_fields';
		$values_table = $wpdb->prefix . 'bndc_profile_field_values';

		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$results = $wpdb->get_results( $wpdb->prepare(
			"SELECT f.id AS field_id, f.name, f.slug, f.type, v.value
			 FROM {$fields_table} f
			 LEFT JOIN {$values_table} v ON v.field_id = f.id AND v.user_id = %d
			 ORDER BY f.sort_order ASC",
			$user_id
		) );

		if ( ! $results ) {
			return [];
		}

		return array_map( static function ( object $row ): array {
			return [
				'field_id' => (int) $row->field_id,
				'name'     => $row->name,
				'slug'     => $row->slug,
				'type'     => $row->type,
				'value'    => $row->value ?? '',
			];
		}, $results );
	}

	/**
	 * Batch-update custom field values for a user.
	 *
	 * @param int                       $user_id
	 * @param array<string, mixed> $fields field_id => value map
	 */
	public function update_custom_fields( int $user_id, array $fields ): void {
		global $wpdb;

		$table = $wpdb->prefix . 'bndc_profile_field_values';

		foreach ( $fields as $field_id => $value ) {
			$field_id = (int) $field_id;
			if ( $field_id < 1 ) {
				continue;
			}

			$value = sanitize_text_field( (string) $value );

			$wpdb->replace(
				$table,
				[
					'user_id'  => $user_id,
					'field_id' => $field_id,
					'value'    => $value,
				],
				[ '%d', '%d', '%s' ]
			);
		}
	}

	/**
	 * Count friends for a user.
	 */
	public function get_friend_count( int $user_id ): int {
		global $wpdb;

		$table = $wpdb->prefix . 'bndc_friendships';

		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		return (int) $wpdb->get_var( $wpdb->prepare(
			"SELECT COUNT(*) FROM {$table}
			 WHERE (initiator_id = %d OR friend_id = %d) AND status = 'accepted'",
			$user_id,
			$user_id
		) );
	}

	/**
	 * Count groups a user is a member of.
	 */
	public function get_group_count( int $user_id ): int {
		global $wpdb;

		$table = $wpdb->prefix . 'bndc_group_members';

		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		return (int) $wpdb->get_var( $wpdb->prepare(
			"SELECT COUNT(*) FROM {$table} WHERE user_id = %d AND status = 'active'",
			$user_id
		) );
	}

	/**
	 * Count published posts by a user.
	 */
	public function get_post_count( int $user_id ): int {
		global $wpdb;

		$table = $wpdb->prefix . 'bndc_activities';

		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		return (int) $wpdb->get_var( $wpdb->prepare(
			"SELECT COUNT(*) FROM {$table}
			 WHERE user_id = %d AND status = 'published' AND deleted_at IS NULL",
			$user_id
		) );
	}

	/**
	 * Get a user's accepted friends.
	 *
	 * @param int $user_id
	 * @return array<int, array{user_id: int, name: string, avatar_url: string}>
	 */
	public function get_friends( int $user_id ): array {
		global $wpdb;

		$table = $wpdb->prefix . 'bndc_friendships';

		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$rows = $wpdb->get_results( $wpdb->prepare(
			"SELECT
				CASE WHEN initiator_id = %d THEN friend_id ELSE initiator_id END AS friend_id
			FROM {$table}
			WHERE (initiator_id = %d OR friend_id = %d) AND status = 'accepted'
			LIMIT 100",
			$user_id,
			$user_id,
			$user_id
		) );

		if ( ! $rows ) {
			return [];
		}

		return array_map( static function ( object $row ) use ( $user_id ): array {
			$friend = get_userdata( (int) $row->friend_id );
			return [
				'user_id'    => (int) $row->friend_id,
				'name'       => $friend ? $friend->display_name : '',
				'username'   => $friend ? $friend->user_login : '',
				'avatar_url' => get_avatar_url( (int) $row->friend_id, [ 'size' => 80 ] ),
			];
		}, $rows );
	}
}
