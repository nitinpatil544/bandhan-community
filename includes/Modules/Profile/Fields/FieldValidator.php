<?php
/**
 * FieldValidator — validates submitted profile field values against their
 * definitions. Generic rules live here (required, length, numeric range,
 * regex, unique, choice whitelist); per-type FORMAT checks are delegated to
 * the type's own validator in the FieldTypes registry.
 *
 * @package BandhanCommunity\Modules\Profile\Fields
 */

declare( strict_types=1 );

namespace BandhanCommunity\Modules\Profile\Fields;

defined( 'ABSPATH' ) || exit;

class FieldValidator {

	public function __construct(
		private readonly FieldValueRepository $values = new FieldValueRepository()
	) {}

	/**
	 * Validate one value. $context is 'register' or 'edit' — a field whose
	 * required_scope is 'register' is only mandatory during registration.
	 *
	 * @param mixed  $value   Raw submitted value (string or array).
	 * @param object $field   Field definition (FieldRepository::hydrate shape).
	 * @param string $context 'register' | 'edit'.
	 * @param int    $user_id The user being saved (0 during registration).
	 * @return true|\WP_Error Error message is user-facing.
	 */
	public function validate( mixed $value, object $field, string $context, int $user_id ): bool|\WP_Error {
		$type     = FieldTypes::get( $field->type );
		$settings = $field->settings;
		$is_multi = $type ? ! empty( $type['multi'] ) : false;

		$string_value = $is_multi
			? implode( ', ', array_map( 'strval', (array) $value ) )
			: trim( (string) ( is_array( $value ) ? '' : $value ) );
		$is_empty     = $is_multi ? empty( array_filter( (array) $value, 'strlen' ) ) : '' === $string_value;

		// -- Required -------------------------------------------------------
		$required = $field->is_required
			&& ( 'always' === ( $settings['required_scope'] ?? 'always' ) || $context === ( $settings['required_scope'] ?? '' ) );
		if ( $required && $is_empty ) {
			return $this->err( $field, /* translators: %s: field label or limit value. */ __( '%s is required.', 'bandhan-community' ) );
		}
		if ( $is_empty ) {
			return true; // Nothing else to check on an empty optional value.
		}

		// -- Choice whitelist -------------------------------------------------
		if ( $type && ! empty( $type['has_options'] ) ) {
			foreach ( (array) ( $is_multi ? $value : [ $value ] ) as $choice ) {
				if ( ! in_array( (string) $choice, $field->options, true ) ) {
					return $this->err( $field, /* translators: %s: field label or limit value. */ __( '%s contains an invalid choice.', 'bandhan-community' ) );
				}
			}
		}

		// -- Type format ------------------------------------------------------
		if ( $type && is_callable( $type['validate'] ) ) {
			$format = call_user_func( $type['validate'], $value, $field );
			if ( is_wp_error( $format ) ) {
				return new \WP_Error(
					$format->get_error_code(),
					sprintf( '%s: %s', $field->name, $format->get_error_message() )
				);
			}
		}

		// -- Length -----------------------------------------------------------
		$len = mb_strlen( $string_value );
		if ( ! empty( $settings['min_length'] ) && $len < (int) $settings['min_length'] ) {
			return $this->err( $field, sprintf(
				/* translators: 1: field name placeholder handled by err(), 2: min length */
				__( '%%s must be at least %d characters.', 'bandhan-community' ),
				(int) $settings['min_length']
			) );
		}
		if ( ! empty( $settings['max_length'] ) && $len > (int) $settings['max_length'] ) {
			return $this->err( $field, sprintf(
				/* translators: %d = max length */
				__( '%%s must be no longer than %d characters.', 'bandhan-community' ),
				(int) $settings['max_length']
			) );
		}

		// -- Numeric range ------------------------------------------------------
		if ( 'number' === $field->type && is_numeric( $string_value ) ) {
			if ( '' !== (string) ( $settings['min'] ?? '' ) && (float) $string_value < (float) $settings['min'] ) {
				return $this->err( $field, sprintf( /* translators: %s: field label or limit value. */ __( '%%s must be at least %s.', 'bandhan-community' ), $settings['min'] ) );
			}
			if ( '' !== (string) ( $settings['max'] ?? '' ) && (float) $string_value > (float) $settings['max'] ) {
				return $this->err( $field, sprintf( /* translators: %s: field label or limit value. */ __( '%%s must be at most %s.', 'bandhan-community' ), $settings['max'] ) );
			}
		}

		// -- Regex --------------------------------------------------------------
		if ( ! empty( $settings['regex'] ) ) {
			$pattern = '/' . str_replace( '/', '\/', (string) $settings['regex'] ) . '/u';
			if ( ! @preg_match( $pattern, $string_value ) ) { // phpcs:ignore WordPress.PHP.NoSilencedErrors
				return $this->err( $field, /* translators: %s: field label or limit value. */ __( '%s has an invalid format.', 'bandhan-community' ) );
			}
		}

		// -- Unique ---------------------------------------------------------------
		if ( ! empty( $settings['unique'] ) && ! $is_multi ) {
			$sanitized = $type ? call_user_func( $type['sanitize'], $value, $field ) : sanitize_text_field( $string_value );
			if ( '' !== (string) $sanitized && $this->values->value_taken( $field, (string) $sanitized, $user_id ) ) {
				return $this->err( $field, /* translators: %s: field label or limit value. */ __( '%s is already used by another member.', 'bandhan-community' ) );
			}
		}

		return true;
	}

	/**
	 * Validate a whole submission map for a context. Returns true or a
	 * WP_Error whose data carries per-field messages for inline display.
	 *
	 * @param array<int|string,mixed> $input    field_id => value.
	 * @param object[]                $fields   Definitions eligible in this context.
	 * @param string                  $context  'register' | 'edit'.
	 * @param int                     $user_id
	 */
	public function validate_all( array $input, array $fields, string $context, int $user_id ): bool|\WP_Error {
		$errors = [];
		foreach ( $fields as $field ) {
			$result = $this->validate( $input[ $field->id ] ?? '', $field, $context, $user_id );
			if ( is_wp_error( $result ) ) {
				$errors[ $field->id ] = $result->get_error_message();
			}
		}

		if ( $errors ) {
			return new \WP_Error(
				'bndc_pf_validation',
				(string) reset( $errors ),
				[ 'status' => 400, 'fields' => $errors ]
			);
		}
		return true;
	}

	private function err( object $field, string $template ): \WP_Error {
		return new \WP_Error( 'bndc_pf_invalid', sprintf( $template, $field->name ) );
	}
}
