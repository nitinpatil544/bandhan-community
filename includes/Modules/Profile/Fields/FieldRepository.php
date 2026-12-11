<?php
/**
 * FieldRepository — CRUD, ordering, caching and import/export for profile
 * field DEFINITIONS (the bndc_profile_fields table).
 *
 * The whole definition list is loaded with one query and memoised per request
 * plus stored in the object cache; every write bumps a version option so
 * external caches invalidate deterministically even without a persistent
 * object cache.
 *
 * @package BandhanCommunity\Modules\Profile\Fields
 */

declare( strict_types=1 );

namespace BandhanCommunity\Modules\Profile\Fields;

defined( 'ABSPATH' ) || exit;

class FieldRepository {

	private const CACHE_GROUP  = 'bndc_profile_fields';
	private const CACHE_KEY    = 'definitions';
	private const VERSION_OPT  = 'bndc_pf_definitions_version';

	/** Known placement keys (anything else is discarded on save). */
	public const PLACEMENTS = [ 'register', 'edit', 'public', 'directory' ];

	/** Known privacy levels, most→least visible. */
	public const PRIVACY_LEVELS = [ 'public', 'members', 'friends', 'private', 'admin' ];

	/** @var array<int,object>|null Per-request memo. */
	private static ?array $memo = null;

	// -------------------------------------------------------------------------
	// Reads
	// -------------------------------------------------------------------------

	/**
	 * All field definitions (enabled AND disabled), ordered, with decoded
	 * JSON columns. Cached; one query on a small table otherwise.
	 *
	 * @return array<int,object> keyed by field id.
	 */
	public function all(): array {
		if ( null !== self::$memo ) {
			return self::$memo;
		}

		$version = (int) get_option( self::VERSION_OPT, 1 );
		$cached  = wp_cache_get( self::CACHE_KEY . '_' . $version, self::CACHE_GROUP );
		if ( is_array( $cached ) ) {
			self::$memo = $cached;
			return $cached;
		}

		global $wpdb;
		$table = $wpdb->prefix . 'bndc_profile_fields';

		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$rows = (array) $wpdb->get_results( "SELECT * FROM {$table} ORDER BY sort_order ASC, id ASC" );

		$fields = [];
		foreach ( $rows as $row ) {
			$fields[ (int) $row->id ] = $this->hydrate( $row );
		}

		/**
		 * Filter the loaded profile field definitions.
		 *
		 * @since 1.9.0
		 * @param array<int,object> $fields id => definition.
		 */
		$fields = (array) apply_filters( 'bndc_profile_fields', $fields );

		wp_cache_set( self::CACHE_KEY . '_' . $version, $fields, self::CACHE_GROUP, HOUR_IN_SECONDS );
		self::$memo = $fields;

		return $fields;
	}

	/**
	 * Enabled fields for one placement context ('register', 'edit', 'public',
	 * 'directory'), or 'admin' for every enabled field.
	 *
	 * @return array<int,object>
	 */
	public function for_context( string $context ): array {
		return array_filter( $this->all(), static function ( object $f ) use ( $context ): bool {
			if ( ! $f->is_enabled ) {
				return false;
			}
			return 'admin' === $context || in_array( $context, $f->placements, true );
		} );
	}

	public function find( int $id ): ?object {
		return $this->all()[ $id ] ?? null;
	}

	/**
	 * Distinct group keys in display order (fields keep their group ordering).
	 *
	 * @return string[]
	 */
	public function groups(): array {
		$groups = [];
		foreach ( $this->all() as $f ) {
			$groups[ $f->field_group ] = true;
		}
		return array_keys( $groups );
	}

	// -------------------------------------------------------------------------
	// Writes
	// -------------------------------------------------------------------------

	/**
	 * Insert or update a definition from a normalised data array (see
	 * normalise()). Returns the field id or WP_Error.
	 */
	public function save( array $data, int $id = 0 ): int|\WP_Error {
		global $wpdb;
		$table = $wpdb->prefix . 'bndc_profile_fields';

		$data = $this->normalise( $data );
		if ( is_wp_error( $data ) ) {
			return $data;
		}

		// Slug must be unique (it's the stable external identifier).
		$existing = $this->find_by_slug( $data['slug'] );
		if ( $existing && (int) $existing->id !== $id ) {
			return new \WP_Error( 'bndc_pf_slug_taken', __( 'A field with that slug already exists.', 'bandhan-community' ) );
		}

		$row = [
			'field_group'    => $data['field_group'],
			'name'           => $data['name'],
			'slug'           => $data['slug'],
			'type'           => $data['type'],
			'description'    => $data['description'],
			'options'        => wp_json_encode( $data['options'] ),
			'settings'       => wp_json_encode( $data['settings'] ),
			'placements'     => wp_json_encode( $data['placements'] ),
			'privacy'        => $data['privacy'],
			'member_privacy' => (int) $data['member_privacy'],
			'is_required'    => (int) $data['is_required'],
			'is_enabled'     => (int) $data['is_enabled'],
			'updated_at'     => current_time( 'mysql', true ),
		];
		$formats = [ '%s', '%s', '%s', '%s', '%s', '%s', '%s', '%s', '%s', '%d', '%d', '%d', '%s' ];

		if ( $id > 0 ) {
			$updated = $wpdb->update( $table, $row, [ 'id' => $id ], $formats, [ '%d' ] );
			if ( false === $updated ) {
				return new \WP_Error( 'bndc_pf_save_failed', __( 'Could not save the field.', 'bandhan-community' ) );
			}
		} else {
			$row['sort_order'] = $this->next_sort_order( $data['field_group'] );
			$formats[]         = '%d';
			if ( ! $wpdb->insert( $table, $row, $formats ) ) {
				return new \WP_Error( 'bndc_pf_save_failed', __( 'Could not create the field.', 'bandhan-community' ) );
			}
			$id = (int) $wpdb->insert_id;
		}

		$this->bust_cache();

		/**
		 * Fires after a profile field definition is created or updated.
		 *
		 * @since 1.9.0
		 * @param int   $id   Field id.
		 * @param array $data Normalised definition data.
		 */
		do_action( 'bndc_profile_field_saved', $id, $data );

		return $id;
	}

	public function set_enabled( int $id, bool $enabled ): void {
		global $wpdb;
		$wpdb->update(
			$wpdb->prefix . 'bndc_profile_fields',
			[ 'is_enabled' => $enabled ? 1 : 0, 'updated_at' => current_time( 'mysql', true ) ],
			[ 'id' => $id ],
			[ '%d', '%s' ],
			[ '%d' ]
		);
		$this->bust_cache();
	}

	/**
	 * Delete a definition AND its stored values.
	 */
	public function delete( int $id ): void {
		global $wpdb;
		$wpdb->delete( $wpdb->prefix . 'bndc_profile_fields', [ 'id' => $id ], [ '%d' ] );
		$wpdb->delete( $wpdb->prefix . 'bndc_profile_field_values', [ 'field_id' => $id ], [ '%d' ] );
		$this->bust_cache();

		/**
		 * Fires after a profile field definition (and its values) is deleted.
		 *
		 * @since 1.9.0
		 * @param int $id Field id.
		 */
		do_action( 'bndc_profile_field_deleted', $id );
	}

	/**
	 * Persist a full ordering: array of field ids in the desired order.
	 * Group membership is not changed here — order is global (groups render
	 * in the order their first field appears).
	 *
	 * @param int[] $ordered_ids
	 */
	public function reorder( array $ordered_ids ): void {
		global $wpdb;
		$table = $wpdb->prefix . 'bndc_profile_fields';

		$position = 0;
		foreach ( $ordered_ids as $field_id ) {
			$field_id = (int) $field_id;
			if ( $field_id < 1 ) {
				continue;
			}
			$wpdb->update( $table, [ 'sort_order' => $position ], [ 'id' => $field_id ], [ '%d' ], [ '%d' ] );
			$position++;
		}
		$this->bust_cache();
	}

	// -------------------------------------------------------------------------
	// Import / export
	// -------------------------------------------------------------------------

	/**
	 * Export every definition as a portable array (no ids — slugs are the
	 * stable identifier, so an export can be imported on another site).
	 *
	 * @return array<int,array<string,mixed>>
	 */
	public function export(): array {
		$out = [];
		foreach ( $this->all() as $f ) {
			$out[] = [
				'name'           => $f->name,
				'slug'           => $f->slug,
				'type'           => $f->type,
				'field_group'    => $f->field_group,
				'description'    => $f->description,
				'options'        => $f->options,
				'settings'       => $f->settings,
				'placements'     => $f->placements,
				'privacy'        => $f->privacy,
				'member_privacy' => (bool) $f->member_privacy,
				'is_required'    => (bool) $f->is_required,
				'is_enabled'     => (bool) $f->is_enabled,
			];
		}
		return $out;
	}

	/**
	 * Import definitions exported by export(). Existing slugs are updated,
	 * new slugs created. Returns [created, updated] counts or WP_Error.
	 *
	 * @param array<int,array<string,mixed>> $definitions
	 * @return array{0:int,1:int}|\WP_Error
	 */
	public function import( array $definitions ): array|\WP_Error {
		$created = 0;
		$updated = 0;

		foreach ( $definitions as $i => $def ) {
			if ( ! is_array( $def ) || empty( $def['slug'] ) || empty( $def['name'] ) ) {
				return new \WP_Error(
					'bndc_pf_import_invalid',
					sprintf(
						/* translators: %d = index in the imported list */
						__( 'Import entry #%d is missing a name or slug.', 'bandhan-community' ),
						$i + 1
					)
				);
			}
			$existing = $this->find_by_slug( sanitize_key( (string) $def['slug'] ) );
			$result   = $this->save( $def, $existing ? (int) $existing->id : 0 );
			if ( is_wp_error( $result ) ) {
				return $result;
			}
			$existing ? $updated++ : $created++;
		}

		return [ $created, $updated ];
	}

	// -------------------------------------------------------------------------
	// Internals
	// -------------------------------------------------------------------------

	public function find_by_slug( string $slug ): ?object {
		foreach ( $this->all() as $f ) {
			if ( $f->slug === $slug ) {
				return $f;
			}
		}
		return null;
	}

	public function bust_cache(): void {
		self::$memo = null;
		update_option( self::VERSION_OPT, (int) get_option( self::VERSION_OPT, 1 ) + 1 );
	}

	private function next_sort_order( string $group ): int {
		$max = -1;
		foreach ( $this->all() as $f ) {
			$max = max( $max, (int) $f->sort_order );
		}
		return $max + 1;
	}

	/**
	 * Decode a raw DB row into the definition object the engine uses.
	 */
	private function hydrate( object $row ): object {
		$row->id             = (int) $row->id;
		$row->sort_order     = (int) $row->sort_order;
		$row->is_required    = (bool) $row->is_required;
		$row->is_enabled     = ! isset( $row->is_enabled ) || (bool) $row->is_enabled;
		$row->member_privacy = ! empty( $row->member_privacy );
		$row->description    = (string) ( $row->description ?? '' );
		$row->privacy        = in_array( (string) ( $row->privacy ?? '' ), self::PRIVACY_LEVELS, true ) ? (string) $row->privacy : 'public';
		$row->options        = $this->decode_json_list( $row->options ?? null );
		$row->placements     = array_values( array_intersect( $this->decode_json_list( $row->placements ?? null ), self::PLACEMENTS ) );
		$settings            = json_decode( (string) ( $row->settings ?? '' ), true );
		$row->settings       = is_array( $settings ) ? $settings : [];
		return $row;
	}

	/** @return array<int,string> */
	private function decode_json_list( ?string $json ): array {
		$decoded = json_decode( (string) $json, true );
		return is_array( $decoded ) ? array_values( array_map( 'strval', $decoded ) ) : [];
	}

	/**
	 * Validate + normalise raw (admin form / import) data into the canonical
	 * definition shape used by save().
	 *
	 * @return array<string,mixed>|\WP_Error
	 */
	private function normalise( array $data ): array|\WP_Error {
		$name = sanitize_text_field( (string) ( $data['name'] ?? '' ) );
		if ( '' === $name ) {
			return new \WP_Error( 'bndc_pf_name_required', __( 'The field needs a name.', 'bandhan-community' ) );
		}

		$type = sanitize_key( (string) ( $data['type'] ?? 'text' ) );
		if ( ! FieldTypes::get( $type ) ) {
			return new \WP_Error( 'bndc_pf_bad_type', __( 'Unknown field type.', 'bandhan-community' ) );
		}

		$slug = sanitize_key( (string) ( $data['slug'] ?? '' ) );
		if ( '' === $slug ) {
			$slug = sanitize_key( str_replace( '-', '_', sanitize_title( $name ) ) );
		}
		if ( '' === $slug ) {
			return new \WP_Error( 'bndc_pf_slug_required', __( 'Could not derive a slug — please provide one.', 'bandhan-community' ) );
		}

		$options = [];
		if ( ! empty( FieldTypes::get( $type )['has_options'] ) ) {
			$raw = $data['options'] ?? [];
			// The admin form posts options as a newline-separated textarea.
			if ( is_string( $raw ) ) {
				$raw = preg_split( '/\r\n|\r|\n/', $raw ) ?: [];
			}
			$options = array_values( array_filter( array_map( static fn( $o ) => sanitize_text_field( (string) $o ), (array) $raw ), 'strlen' ) );
			if ( count( $options ) < 1 ) {
				return new \WP_Error( 'bndc_pf_options_required', __( 'This field type needs at least one option.', 'bandhan-community' ) );
			}
		}

		$in_settings = is_array( $data['settings'] ?? null ) ? $data['settings'] : [];
		$settings    = [
			'placeholder'    => sanitize_text_field( (string) ( $in_settings['placeholder'] ?? '' ) ),
			'default'        => sanitize_text_field( (string) ( $in_settings['default'] ?? '' ) ),
			'min_length'     => max( 0, (int) ( $in_settings['min_length'] ?? 0 ) ),
			'max_length'     => max( 0, (int) ( $in_settings['max_length'] ?? 0 ) ),
			'min'            => '' === (string) ( $in_settings['min'] ?? '' ) ? '' : (string) (float) $in_settings['min'],
			'max'            => '' === (string) ( $in_settings['max'] ?? '' ) ? '' : (string) (float) $in_settings['max'],
			// Same cleaning as the admin form: plain text, capped length. It is
			// then checked below that the pattern compiles.
			'regex'          => substr( sanitize_text_field( (string) ( $in_settings['regex'] ?? '' ) ), 0, 200 ),
			'unique'         => ! empty( $in_settings['unique'] ),
			'required_scope' => in_array( (string) ( $in_settings['required_scope'] ?? 'always' ), [ 'always', 'register' ], true )
				? (string) $in_settings['required_scope'] : 'always',
		];

		// A broken regex must never fatal the front end — reject it here.
		if ( '' !== $settings['regex'] && false === @preg_match( '/' . str_replace( '/', '\/', $settings['regex'] ) . '/u', '' ) ) { // phpcs:ignore WordPress.PHP.NoSilencedErrors
			return new \WP_Error( 'bndc_pf_bad_regex', __( 'The validation pattern is not a valid regular expression.', 'bandhan-community' ) );
		}

		$placements = array_values( array_intersect( array_map( 'strval', (array) ( $data['placements'] ?? [] ) ), self::PLACEMENTS ) );

		$privacy = (string) ( $data['privacy'] ?? get_option( 'bndc_pf_default_privacy', 'public' ) );
		if ( ! in_array( $privacy, self::PRIVACY_LEVELS, true ) ) {
			$privacy = 'public';
		}

		return [
			'name'           => $name,
			'slug'           => $slug,
			'type'           => $type,
			'field_group'    => sanitize_key( (string) ( $data['field_group'] ?? 'general' ) ) ?: 'general',
			'description'    => sanitize_textarea_field( (string) ( $data['description'] ?? '' ) ),
			'options'        => $options,
			'settings'       => $settings,
			'placements'     => $placements,
			'privacy'        => $privacy,
			'member_privacy' => ! empty( $data['member_privacy'] ),
			'is_required'    => ! empty( $data['is_required'] ),
			'is_enabled'     => ! isset( $data['is_enabled'] ) || ! empty( $data['is_enabled'] ),
		];
	}
}
