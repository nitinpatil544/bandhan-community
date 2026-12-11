<?php
/**
 * FieldTypes — the extensible registry of profile field types.
 *
 * Each type is a plain definition array, so adding a new type (from core or a
 * third-party plugin via the `bndc_profile_field_types` filter) never requires
 * touching the engine:
 *
 *   'label'       string  Admin-facing name.
 *   'has_options' bool    Needs a list of choices (select/radio/…).
 *   'multi'       bool    Value is an array of choices.
 *   'input'       string  Renderer template key (text|textarea|select|choices|toggle).
 *   'input_type'  string  HTML type attribute for 'text' inputs.
 *   'sanitize'    callable( mixed $value, object $field ): string|array
 *   'validate'    callable( mixed $value, object $field ): true|\WP_Error
 *                 Type-level format validation only — generic rules
 *                 (required/length/regex/unique) live in FieldValidator.
 *
 * The 'file' type is intentionally NOT registered yet (future-ready): the
 * registry, renderer and storage are shaped so it can be added as one entry
 * plus one renderer template without schema changes.
 *
 * @package BandhanCommunity\Modules\Profile\Fields
 */

declare( strict_types=1 );

namespace BandhanCommunity\Modules\Profile\Fields;

defined( 'ABSPATH' ) || exit;

class FieldTypes {

	/** @var array<string,array<string,mixed>>|null Memoised registry. */
	private static ?array $types = null;

	/**
	 * The full field-type registry.
	 *
	 * @return array<string,array<string,mixed>>
	 */
	public static function all(): array {
		if ( null !== self::$types ) {
			return self::$types;
		}

		$text_sanitize = static fn( $v ): string => sanitize_text_field( (string) $v );

		$types = [
			'text' => [
				'label'       => __( 'Text', 'bandhan-community' ),
				'has_options' => false,
				'multi'       => false,
				'input'       => 'text',
				'input_type'  => 'text',
				'sanitize'    => $text_sanitize,
				'validate'    => '__return_true',
			],
			'textarea' => [
				'label'       => __( 'Textarea', 'bandhan-community' ),
				'has_options' => false,
				'multi'       => false,
				'input'       => 'textarea',
				'input_type'  => 'text',
				'sanitize'    => static fn( $v ): string => sanitize_textarea_field( (string) $v ),
				'validate'    => '__return_true',
			],
			'number' => [
				'label'       => __( 'Number', 'bandhan-community' ),
				'has_options' => false,
				'multi'       => false,
				'input'       => 'text',
				'input_type'  => 'number',
				'sanitize'    => static fn( $v ): string => '' === trim( (string) $v ) ? '' : (string) ( 0 + (float) $v ),
				'validate'    => static function ( $v ): bool|\WP_Error {
					if ( '' === trim( (string) $v ) || is_numeric( $v ) ) {
						return true;
					}
					return new \WP_Error( 'bndc_pf_number', __( 'Please enter a number.', 'bandhan-community' ) );
				},
			],
			'email' => [
				'label'       => __( 'Email', 'bandhan-community' ),
				'has_options' => false,
				'multi'       => false,
				'input'       => 'text',
				'input_type'  => 'email',
				'sanitize'    => static fn( $v ): string => sanitize_email( (string) $v ),
				'validate'    => static function ( $v ): bool|\WP_Error {
					if ( '' === trim( (string) $v ) || is_email( (string) $v ) ) {
						return true;
					}
					return new \WP_Error( 'bndc_pf_email', __( 'Please enter a valid email address.', 'bandhan-community' ) );
				},
			],
			'url' => [
				'label'       => __( 'URL', 'bandhan-community' ),
				'has_options' => false,
				'multi'       => false,
				'input'       => 'text',
				'input_type'  => 'url',
				'sanitize'    => static fn( $v ): string => esc_url_raw( trim( (string) $v ) ),
				'validate'    => static function ( $v ): bool|\WP_Error {
					$v = trim( (string) $v );
					if ( '' === $v || false !== filter_var( $v, FILTER_VALIDATE_URL ) ) {
						return true;
					}
					return new \WP_Error( 'bndc_pf_url', __( 'Please enter a valid URL (including https://).', 'bandhan-community' ) );
				},
			],
			'phone' => [
				'label'       => __( 'Phone', 'bandhan-community' ),
				'has_options' => false,
				'multi'       => false,
				'input'       => 'text',
				'input_type'  => 'tel',
				'sanitize'    => static fn( $v ): string => preg_replace( '/[^0-9+\-().\s]/', '', (string) $v ) ?? '',
				'validate'    => static function ( $v ): bool|\WP_Error {
					$v = trim( (string) $v );
					if ( '' === $v || preg_match( '/^[0-9+\-().\s]{5,30}$/', $v ) ) {
						return true;
					}
					return new \WP_Error( 'bndc_pf_phone', __( 'Please enter a valid phone number.', 'bandhan-community' ) );
				},
			],
			'date' => [
				'label'       => __( 'Date', 'bandhan-community' ),
				'has_options' => false,
				'multi'       => false,
				'input'       => 'text',
				'input_type'  => 'date',
				'sanitize'    => $text_sanitize,
				'validate'    => static function ( $v ): bool|\WP_Error {
					$v = trim( (string) $v );
					if ( '' === $v ) {
						return true;
					}
					$dt = \DateTime::createFromFormat( 'Y-m-d', $v );
					if ( $dt && $dt->format( 'Y-m-d' ) === $v ) {
						return true;
					}
					return new \WP_Error( 'bndc_pf_date', __( 'Please enter a valid date.', 'bandhan-community' ) );
				},
			],
			'select' => [
				'label'       => __( 'Select (dropdown)', 'bandhan-community' ),
				'has_options' => true,
				'multi'       => false,
				'input'       => 'select',
				'input_type'  => 'text',
				'sanitize'    => $text_sanitize,
				'validate'    => '__return_true', // Choice whitelist enforced by FieldValidator.
			],
			'multiselect' => [
				'label'       => __( 'Multi-select', 'bandhan-community' ),
				'has_options' => true,
				'multi'       => true,
				'input'       => 'select',
				'input_type'  => 'text',
				'sanitize'    => static fn( $v ): array => array_values( array_filter( array_map( 'sanitize_text_field', (array) $v ), 'strlen' ) ),
				'validate'    => '__return_true',
			],
			'radio' => [
				'label'       => __( 'Radio buttons', 'bandhan-community' ),
				'has_options' => true,
				'multi'       => false,
				'input'       => 'choices',
				'input_type'  => 'radio',
				'sanitize'    => $text_sanitize,
				'validate'    => '__return_true',
			],
			'checkbox' => [
				'label'       => __( 'Checkboxes', 'bandhan-community' ),
				'has_options' => true,
				'multi'       => true,
				'input'       => 'choices',
				'input_type'  => 'checkbox',
				'sanitize'    => static fn( $v ): array => array_values( array_filter( array_map( 'sanitize_text_field', (array) $v ), 'strlen' ) ),
				'validate'    => '__return_true',
			],
			'toggle' => [
				'label'       => __( 'Toggle (yes/no)', 'bandhan-community' ),
				'has_options' => false,
				'multi'       => false,
				'input'       => 'toggle',
				'input_type'  => 'checkbox',
				'sanitize'    => static fn( $v ): string => ( $v && '0' !== (string) $v ) ? '1' : '',
				'validate'    => '__return_true',
			],
		];

		/**
		 * Filter the profile field-type registry. Add a new entry to register
		 * a custom field type (see the class doc block for the shape).
		 *
		 * @since 1.9.0
		 * @param array $types type id => definition.
		 */
		self::$types = (array) apply_filters( 'bndc_profile_field_types', $types );

		return self::$types;
	}

	/**
	 * A single type definition, or null when unknown (e.g. a type registered
	 * by a plugin that was since deactivated — callers must degrade safely).
	 *
	 * @return array<string,mixed>|null
	 */
	public static function get( string $type ): ?array {
		return self::all()[ $type ] ?? null;
	}

	/**
	 * Whether the given type stores an array of choices.
	 */
	public static function is_multi( string $type ): bool {
		return ! empty( self::get( $type )['multi'] );
	}
}
