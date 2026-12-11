<?php
/**
 * ProfileFieldsImporter — bp_xprofile_fields into bndc_profile_fields.
 *
 * BuddyPress stores select/radio/checkbox choices as child rows in the same
 * table (parent_id pointing at the field). Bandhan Community keeps them in a JSON
 * options column, so the children are collapsed into their parent here and are
 * not imported as fields in their own right.
 *
 * @package BandhanCommunity\Import\Importers
 */

declare( strict_types=1 );

namespace BandhanCommunity\Import\Importers;

defined( 'ABSPATH' ) || exit;

use BandhanCommunity\Import\AbstractImporter;

class ProfileFieldsImporter extends AbstractImporter {

	/**
	 * BuddyPress field type => Bandhan Community field type.
	 *
	 * Anything unlisted falls back to text, which always renders and never
	 * loses the stored value.
	 *
	 * @var array<string,string>
	 */
	private const TYPES = [
		'textbox'          => 'text',
		'textarea'         => 'textarea',
		'selectbox'        => 'select',
		'radio'            => 'radio',
		'checkbox'         => 'checkbox',
		'multiselectbox'   => 'select',
		'datebox'          => 'date',
		'number'           => 'number',
		'url'              => 'url',
		'telephone'        => 'text',
	];

	public function step_id(): string {
		return 'profile_fields';
	}

	public function label(): string {
		return __( 'Profile fields', 'bandhan-community' );
	}

	public function total(): int {
		$table = $this->src( 'bp_xprofile_fields' );
		if ( null === $table ) {
			return 0;
		}

		global $wpdb;
		// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
		return (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$table} WHERE parent_id = 0" );
	}

	public function run_batch( int $after, int $size ): array {
		$table = $this->src( 'bp_xprofile_fields' );
		if ( null === $table ) {
			return $this->nothing( $after );
		}

		global $wpdb;

		// parent_id = 0 selects real fields; the children are option rows.
		// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
		$rows = $wpdb->get_results( $wpdb->prepare(
			// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			"SELECT * FROM {$table} WHERE id > %d AND parent_id = 0 ORDER BY id ASC LIMIT %d",
			$after,
			$size
		) );

		if ( empty( $rows ) ) {
			return $this->nothing( $after );
		}

		$dest     = $this->dest( 'bndc_profile_fields' );
		$imported = 0;

		foreach ( $rows as $row ) {
			$source_id = (int) $row->id;

			if ( null !== $this->map->target( 'profile_fields', $source_id ) ) {
				continue;
			}

			$bp_type = (string) $row->type;
			$type    = self::TYPES[ $bp_type ] ?? 'text';

			// Collect the choice rows for field types that have them.
			$options = null;
			if ( in_array( $type, [ 'select', 'radio', 'checkbox' ], true ) ) {
				// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
				$choices = $wpdb->get_col( $wpdb->prepare(
					// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
					"SELECT name FROM {$table} WHERE parent_id = %d ORDER BY option_order ASC, id ASC",
					$source_id
				) );

				if ( ! empty( $choices ) ) {
					$options = wp_json_encode( array_values( array_map( 'strval', $choices ) ) );
				}
			}

			$name = (string) $row->name;
			$slug = $this->unique_slug( $dest, $name );

			$inserted = $wpdb->insert( $dest, [
				'field_group' => $this->group_name( (int) ( $row->group_id ?? 0 ) ),
				'name'        => $name,
				'slug'        => $slug,
				'type'        => $type,
				'options'     => $options,
				'is_required' => ! empty( $row->is_required ) ? 1 : 0,
				'is_public'   => 1,
				'sort_order'  => (int) ( $row->field_order ?? 0 ),
			], [ '%s', '%s', '%s', '%s', '%s', '%d', '%d', '%d' ] );

			if ( $inserted ) {
				$this->map->record( 'profile_fields', $source_id, (int) $wpdb->insert_id );
				$imported++;
			}
		}

		return [
			'processed' => count( $rows ),
			'imported'  => $imported,
			'cursor'    => (int) end( $rows )->id,
		];
	}

	/** @var array<int,string> group_id => name, resolved once per run */
	private array $groups = [];

	/**
	 * The field's group name, used as our `field_group`.
	 *
	 * BuddyPress groups fields into tabs ("Base", "Work", and so on) and stores
	 * the grouping in a separate table; we keep it as a string on the field
	 * itself. Reading it is deliberately defensive rather than required: a site
	 * missing bp_xprofile_groups still imports every field, it just lands them
	 * all in one group. Losing the tab names is a cosmetic loss; refusing to
	 * import anyone's profile fields over it would not be.
	 */
	private function group_name( int $group_id ): string {
		if ( $group_id < 1 ) {
			return 'general';
		}

		if ( isset( $this->groups[ $group_id ] ) ) {
			return $this->groups[ $group_id ];
		}

		$table = $this->src( 'bp_xprofile_groups' );
		$name  = '';

		if ( null !== $table ) {
			global $wpdb;

			// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
			$name = (string) $wpdb->get_var( $wpdb->prepare(
				// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
				"SELECT name FROM {$table} WHERE id = %d",
				$group_id
			) );
		}

		// The column is VARCHAR(100); a longer name would be truncated by MySQL
		// anyway, so cut it here where the result is predictable.
		$name = trim( $name );
		$name = '' === $name ? 'general' : mb_substr( $name, 0, 100 );

		$this->groups[ $group_id ] = $name;

		return $name;
	}
}
