<?php
/**
 * ProfileFieldsEngine — the facade that wires the Profile Fields system into
 * registration, the profile Edit tab, the About tab, the member directory and
 * member privacy. All integrations are additive; with zero custom fields
 * defined every hook is a no-op and existing behaviour is byte-identical.
 *
 * Architecture: docs/profile-fields-plan.md.
 *
 * @package BandhanCommunity\Modules\Profile\Fields
 */

declare( strict_types=1 );

namespace BandhanCommunity\Modules\Profile\Fields;

defined( 'ABSPATH' ) || exit;

class ProfileFieldsEngine {

	private static ?self $instance = null;

	public readonly FieldRepository $fields;
	public readonly FieldValueRepository $values;
	public readonly FieldValidator $validator;
	public readonly FieldPrivacy $privacy;
	public readonly FieldRenderer $renderer;

	public static function instance(): self {
		return self::$instance ??= new self();
	}

	private function __construct() {
		$this->fields    = new FieldRepository();
		$this->values    = new FieldValueRepository( $this->fields );
		$this->validator = new FieldValidator( $this->values );
		$this->privacy   = new FieldPrivacy();
		$this->renderer  = new FieldRenderer();
	}

	/**
	 * Hook the engine into the rest of the plugin. Called once from
	 * ProfileModule::register().
	 */
	public function register(): void {
		// Registration popup: render → validate → save.
		add_action( 'bndc_auth_register_fields',      [ $this, 'render_registration_fields' ] );
		add_filter( 'bndc_register_pre_insert_error', [ $this, 'validate_registration' ] );
		add_action( 'bndc_auth_user_registered',      [ $this, 'save_registration_values' ] );

		// Member directory: append "directory" fields to search results (batched).
		add_filter( 'bndc_search_members_results', [ $this, 'append_directory_fields' ] );

		// REST: member sets their own per-field privacy (when allowed).
		add_action( 'rest_api_init', function (): void {
			register_rest_route( BNDC_REST_NS, '/profile-fields/privacy', [
				[
					'methods'             => \WP_REST_Server::CREATABLE,
					'callback'            => [ $this, 'rest_set_privacy' ],
					'permission_callback' => static fn(): bool => is_user_logged_in(),
					'args'                => [
						'field_id' => [ 'required' => true, 'sanitize_callback' => 'absint' ],
						'privacy'  => [ 'required' => true, 'sanitize_callback' => 'sanitize_key' ],
					],
				],
			] );
		} );
	}

	// -------------------------------------------------------------------------
	// Registration
	// -------------------------------------------------------------------------

	/**
	 * Print the custom-field inputs into the auth popup's register form
	 * (bc-auth.js serialises the #bc-auth-register-fields container into the
	 * bndc_register payload).
	 */
	public function render_registration_fields(): void {
		$fields = $this->fields->for_context( 'register' );
		if ( ! $fields ) {
			return;
		}
		echo '<div id="bc-auth-register-fields" class="bc-pf-register">';
		foreach ( $fields as $field ) {
			// Auth-styled markup (bc-auth__field/__control) so custom fields
			// look exactly like the built-in Username/Email/Password rows.
			// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- renderer escapes.
			echo $this->renderer->input_register( $field, (string) ( $field->settings['default'] ?? '' ) );
		}
		echo '</div>';
	}

	/**
	 * Validate submitted registration fields BEFORE the user is created
	 * (bndc_register_pre_insert_error filter in AuthModule::ajax_register).
	 *
	 * @param \WP_Error|null $error Existing error from an earlier hook.
	 */
	public function validate_registration( $error ) {
		if ( is_wp_error( $error ) ) {
			return $error;
		}
		$fields = $this->fields->for_context( 'register' );
		if ( ! $fields ) {
			return $error;
		}

		$result = $this->validator->validate_all( $this->read_post_fields(), $fields, 'register', 0 );
		return is_wp_error( $result ) ? $result : $error;
	}

	/**
	 * Persist the (already validated) registration values once the account
	 * exists (bndc_auth_user_registered action).
	 */
	public function save_registration_values( int $user_id ): void {
		$fields = $this->fields->for_context( 'register' );
		if ( ! $fields ) {
			return;
		}
		$input = $this->read_post_fields();
		foreach ( $fields as $field ) {
			if ( array_key_exists( $field->id, $input ) ) {
				$this->values->save( $user_id, $field, $input[ $field->id ] );
			}
		}

		/**
		 * Fires after registration profile-field values are stored.
		 *
		 * @since 1.9.0
		 * @param int $user_id New user id.
		 */
		do_action( 'bndc_profile_fields_registered_values_saved', $user_id );
	}

	/** @return array<int,mixed> field_id => raw value from $_POST['bndc_pf']. */
	private function read_post_fields(): array {
		// Nonce is verified by AuthModule::ajax_register before these hooks run.
		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- see above; values are sanitized right below.
		$raw = isset( $_POST['bndc_pf'] ) && is_array( $_POST['bndc_pf'] ) ? map_deep( wp_unslash( $_POST['bndc_pf'] ), 'sanitize_textarea_field' ) : []; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
		$out = [];
		foreach ( $raw as $id => $value ) {
			$out[ (int) $id ] = $value;
		}
		return $out;
	}

	// -------------------------------------------------------------------------
	// Profile edit (called from ProfileModule::rest_update_profile)
	// -------------------------------------------------------------------------

	/**
	 * Validate + save the `fields` map from the profile update payload.
	 * Unknown / disabled / non-editable field ids are ignored, matching the
	 * old behaviour for stray input.
	 *
	 * @param array<int|string,mixed> $input        field_id => value.
	 * @param array<int|string,mixed> $privacy_map  field_id => privacy override ('' clears).
	 * @return true|\WP_Error
	 */
	public function save_profile_fields( int $user_id, array $input, array $privacy_map = [] ): bool|\WP_Error {
		$editable = $this->fields->for_context( 'edit' );

		// Only validate the fields actually present in the payload — the Edit
		// tab always posts all of them, but third-party callers may not.
		$present = array_filter( $editable, static fn( object $f ): bool => array_key_exists( $f->id, $input ) || array_key_exists( (string) $f->id, $input ) );

		$normalised = [];
		foreach ( $input as $id => $value ) {
			$normalised[ (int) $id ] = $value;
		}

		$result = $this->validator->validate_all( $normalised, $present, 'edit', $user_id );
		if ( is_wp_error( $result ) ) {
			return $result;
		}

		/**
		 * Filter the max number of *optional* custom profile fields a member
		 * may fill in (required fields are always allowed — they're not
		 * optional by definition). Unlimited (PHP_INT_MAX) unless something
		 * hooks in — Membership (Pro) overrides this per-plan via the
		 * `max_profile_fields` capability, mirroring bndc_group_limit_per_member.
		 *
		 * @since 1.12.0
		 * @param int $limit   Max optional fields with a non-empty value.
		 * @param int $user_id The member saving their profile.
		 */
		$field_limit = (int) apply_filters( 'bndc_profile_fields_limit_per_member', PHP_INT_MAX, $user_id );
		if ( $field_limit < PHP_INT_MAX ) {
			$filled = 0;
			foreach ( $present as $field ) {
				if ( $field->is_required ) {
					continue; // Required fields don't count against the optional-fields cap.
				}
				$value = $normalised[ $field->id ] ?? '';
				$is_filled = is_array( $value ) ? ( [] !== array_filter( $value, static fn( $v ) => '' !== (string) $v ) ) : ( '' !== trim( (string) $value ) );
				if ( $is_filled ) {
					++$filled;
				}
			}
			if ( $filled > $field_limit ) {
				return new \WP_Error(
					'bndc_forbidden',
					sprintf(
						/* translators: %d = field limit */
						__( 'Your plan allows filling in up to %d optional profile fields.', 'bandhan-community' ),
						$field_limit
					),
					[ 'status' => 403 ]
				);
			}
		}

		foreach ( $present as $field ) {
			$this->values->save( $user_id, $field, $normalised[ $field->id ] ?? '' );
		}

		// Member privacy overrides (only for fields that allow them).
		if ( $privacy_map && (bool) get_option( 'bndc_pf_member_privacy_enabled', true ) ) {
			foreach ( $privacy_map as $id => $level ) {
				$field = $this->fields->find( (int) $id );
				if ( $field && $field->member_privacy ) {
					$this->values->set_privacy( $user_id, (int) $id, sanitize_key( (string) $level ) );
				}
			}
		}

		return true;
	}

	// -------------------------------------------------------------------------
	// Rendering helpers for the profile view (called from profile.php)
	// -------------------------------------------------------------------------

	/**
	 * Initial Alpine form state for the Edit tab.
	 *
	 * @return array{fields:array<int,mixed>,privacy:array<int,string>}
	 */
	public function edit_form_state( int $user_id ): array {
		$stored = $this->values->for_user( $user_id );
		$state  = [ 'fields' => (object) [], 'privacy' => (object) [] ];

		$fields  = [];
		$privacy = [];
		foreach ( $this->fields->for_context( 'edit' ) as $field ) {
			$row                   = $stored[ $field->id ] ?? null;
			$default               = FieldTypes::is_multi( $field->type ) ? [] : '';
			$fields[ $field->id ]  = $row ? $row['value'] : $default;
			$privacy[ $field->id ] = $row && $row['privacy'] ? $row['privacy'] : '';
		}

		return [ 'fields' => $fields, 'privacy' => $privacy ];
	}

	/**
	 * Render the Edit-tab section (inputs + optional privacy selects), bound
	 * to form.fields / form.fields_privacy in the existing Alpine form.
	 */
	public function render_edit_section( int $user_id ): void {
		$fields = $this->fields->for_context( 'edit' );
		if ( ! $fields ) {
			return;
		}

		$member_privacy_on = (bool) get_option( 'bndc_pf_member_privacy_enabled', true );
		$groups            = $this->group_fields( $fields );

		foreach ( $groups as $group => $group_fields ) {
			printf(
				'<h4 class="bc-profile-edit__subtitle">%s</h4><div class="bc-profile-edit__grid">',
				esc_html( $this->group_label( $group ) )
			);
			foreach ( $group_fields as $field ) {
				echo '<div class="bc-form-row' . ( 'textarea' === $field->type ? ' bc-profile-edit__full' : '' ) . '">';
				// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- renderer escapes.
				echo $this->renderer->input( $field, 'alpine' );
				if ( $member_privacy_on && $field->member_privacy ) {
					printf(
						'<label class="bc-pf-privacy"><span>%s</span><select class="bc-input bc-input--sm" x-model="form.fields_privacy[%d]">%s</select></label>',
						esc_html__( 'Who can see this', 'bandhan-community' ),
						(int) $field->id,
						$this->privacy_options_html( $field->privacy ) // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
					);
				}
				echo '</div>';
			}
			echo '</div>';
		}
	}

	/**
	 * Render the About-tab rows the viewer is allowed to see.
	 */
	public function render_about_section( int $owner_id, int $viewer_id ): void {
		$fields = $this->fields->for_context( 'public' );
		if ( ! $fields ) {
			return;
		}

		$stored = $this->values->for_user( $owner_id );
		$rows   = '';
		foreach ( $fields as $field ) {
			$row = $stored[ $field->id ] ?? null;
			if ( ! $row ) {
				continue;
			}
			if ( ! $this->privacy->can_view( $field, $row['privacy'], $owner_id, $viewer_id ) ) {
				continue;
			}
			$display = $this->renderer->display( $field, $row['value'] );
			if ( '' === $display ) {
				continue;
			}
			$rows .= sprintf(
				'<div class="bc-pf-about-row"><span class="bc-pf-about-row__label">%s</span><span class="bc-pf-about-row__value">%s</span></div>',
				esc_html( $field->name ),
				$display // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped by display().
			);
		}

		if ( '' === $rows ) {
			return;
		}
		// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
		echo '<div class="bc-pf-about">' . $rows . '</div>';
	}

	// -------------------------------------------------------------------------
	// Directory
	// -------------------------------------------------------------------------

	/**
	 * Append directory-placed field values to member-search results
	 * (bndc_search_members_results filter). One batched query for the page.
	 *
	 * @param array<int,array<string,mixed>> $members Formatted member rows (need user_id).
	 * @return array<int,array<string,mixed>>
	 */
	public function append_directory_fields( array $members ): array {
		$fields = $this->fields->for_context( 'directory' );
		if ( ! $fields || ! $members ) {
			return $members;
		}

		$user_ids  = array_map( static fn( array $m ): int => (int) ( $m['user_id'] ?? $m['id'] ?? 0 ), $members );
		$batch     = $this->values->for_users( $user_ids, array_keys( $fields ) );
		$viewer_id = get_current_user_id();

		foreach ( $members as &$member ) {
			$uid   = (int) ( $member['user_id'] ?? $member['id'] ?? 0 );
			$items = [];
			foreach ( $fields as $field ) {
				$row = $batch[ $uid ][ $field->id ] ?? null;
				if ( ! $row || ! $this->privacy->can_view( $field, $row['privacy'], $uid, $viewer_id ) ) {
					continue;
				}
				$display = $this->renderer->display( $field, $row['value'] );
				if ( '' !== $display ) {
					$items[] = [ 'label' => $field->name, 'value' => wp_strip_all_tags( $display ) ];
				}
			}
			$member['profile_fields'] = $items;
		}

		return $members;
	}

	// -------------------------------------------------------------------------
	// REST — member privacy override
	// -------------------------------------------------------------------------

	public function rest_set_privacy( \WP_REST_Request $request ): \WP_REST_Response|\WP_Error {
		if ( ! (bool) get_option( 'bndc_pf_member_privacy_enabled', true ) ) {
			return new \WP_Error( 'bndc_pf_privacy_disabled', __( 'Per-field privacy is not enabled on this site.', 'bandhan-community' ), [ 'status' => 403 ] );
		}

		$field = $this->fields->find( (int) $request->get_param( 'field_id' ) );
		if ( ! $field || ! $field->member_privacy ) {
			return new \WP_Error( 'bndc_pf_not_allowed', __( 'This field does not allow a personal privacy setting.', 'bandhan-community' ), [ 'status' => 403 ] );
		}

		$level = (string) $request->get_param( 'privacy' );
		if ( '' !== $level && ! in_array( $level, FieldRepository::PRIVACY_LEVELS, true ) ) {
			return new \WP_Error( 'bndc_pf_bad_privacy', __( 'Unknown privacy level.', 'bandhan-community' ), [ 'status' => 400 ] );
		}

		$this->values->set_privacy( get_current_user_id(), $field->id, $level );

		return rest_ensure_response( [ 'success' => true ] );
	}

	// -------------------------------------------------------------------------
	// Small shared helpers
	// -------------------------------------------------------------------------

	/**
	 * Group fields preserving global order.
	 *
	 * @param array<int,object> $fields
	 * @return array<string,array<int,object>>
	 */
	public function group_fields( array $fields ): array {
		$groups = [];
		foreach ( $fields as $field ) {
			$groups[ $field->field_group ][] = $field;
		}
		return $groups;
	}

	/**
	 * Human label for a group key ('social_links' → 'Social links').
	 */
	public function group_label( string $group ): string {
		$presets = [
			'general'      => __( 'More about you', 'bandhan-community' ),
			'personal'     => __( 'Personal', 'bandhan-community' ),
			'social'       => __( 'Social', 'bandhan-community' ),
			'professional' => __( 'Professional', 'bandhan-community' ),
			'gaming'       => __( 'Gaming', 'bandhan-community' ),
		];
		return $presets[ $group ] ?? ucwords( str_replace( [ '_', '-' ], ' ', $group ) );
	}

	private function privacy_options_html( string $field_default ): string {
		$labels = [
			''        => sprintf(
				/* translators: %s = the field's default privacy label */
				__( 'Default (%s)', 'bandhan-community' ),
				$this->privacy_label( $field_default )
			),
			'public'  => $this->privacy_label( 'public' ),
			'members' => $this->privacy_label( 'members' ),
			'friends' => $this->privacy_label( 'friends' ),
			'private' => $this->privacy_label( 'private' ),
		];
		$html = '';
		foreach ( $labels as $value => $label ) {
			$html .= sprintf( '<option value="%s">%s</option>', esc_attr( (string) $value ), esc_html( $label ) );
		}
		return $html;
	}

	public function privacy_label( string $level ): string {
		return match ( $level ) {
			'members' => __( 'Members only', 'bandhan-community' ),
			'friends' => __( 'Friends', 'bandhan-community' ),
			'private' => __( 'Only me', 'bandhan-community' ),
			'admin'   => __( 'Admins only', 'bandhan-community' ),
			default   => __( 'Everyone', 'bandhan-community' ),
		};
	}
}
