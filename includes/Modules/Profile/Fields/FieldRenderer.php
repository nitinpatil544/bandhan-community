<?php
/**
 * FieldRenderer — HTML for profile field inputs (registration + edit tab) and
 * safe display formatting (About tab / directory).
 *
 * Two input binding modes:
 *  - 'plain'  → name="bndc_pf[{id}]" inputs for the registration form (posted
 *               through admin-ajax with the rest of the register payload).
 *  - 'alpine' → x-model="form.fields[{id}]" bindings for the Edit Profile
 *               tab, which saves through the existing profile REST endpoint.
 *
 * @package BandhanCommunity\Modules\Profile\Fields
 */

declare( strict_types=1 );

namespace BandhanCommunity\Modules\Profile\Fields;

defined( 'ABSPATH' ) || exit;

class FieldRenderer {

	/**
	 * Render one field's input row.
	 *
	 * @param object $field Definition.
	 * @param string $mode  'plain' | 'alpine'.
	 * @param mixed  $value Current value ('plain' mode only — alpine binds).
	 */
	public function input( object $field, string $mode = 'plain', mixed $value = '' ): string {
		$type = FieldTypes::get( $field->type );
		if ( ! $type ) {
			return ''; // Type no longer registered — degrade silently.
		}

		$id          = 'bc-pf-field-' . $field->id;
		$placeholder = (string) ( $field->settings['placeholder'] ?? '' );
		$required    = $field->is_required && 'always' === ( $field->settings['required_scope'] ?? 'always' );

		$bind = 'alpine' === $mode
			? sprintf( 'x-model%s="form.fields[%d]"', 'number' === $field->type ? '' : '', $field->id )
			: sprintf( 'name="bndc_pf[%d]%s"', $field->id, ! empty( $type['multi'] ) ? '[]' : '' );

		$control = match ( $type['input'] ) {
			'textarea' => sprintf(
				'<textarea id="%s" class="bc-textarea" rows="3" %s placeholder="%s" %s></textarea>',
				esc_attr( $id ),
				$bind, // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
				esc_attr( $placeholder ),
				'plain' === $mode ? '' : ''
			),
			'select' => $this->select_control( $field, $type, $id, $bind ),
			'choices' => $this->choices_control( $field, $type, $mode ),
			'toggle' => sprintf(
				'<label class="bc-pf-toggle"><input type="checkbox" value="1" %s> <span>%s</span></label>',
				$bind, // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
				esc_html( $placeholder ?: __( 'Yes', 'bandhan-community' ) )
			),
			default => sprintf(
				'<input id="%s" type="%s" class="bc-input" %s placeholder="%s"%s%s>',
				esc_attr( $id ),
				esc_attr( (string) $type['input_type'] ),
				$bind, // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
				esc_attr( $placeholder ),
				'' !== (string) ( $field->settings['max_length'] ?? '' ) && (int) $field->settings['max_length'] > 0
					? ' maxlength="' . (int) $field->settings['max_length'] . '"' : '',
				'number' === $field->type ? $this->number_attrs( $field ) : ''
			),
		};

		// 'plain' mode pre-fills via the value attribute where possible.
		if ( 'plain' === $mode && '' !== (string) ( is_array( $value ) ? '' : $value ) && str_starts_with( $control, '<input' ) ) {
			$control = str_replace( '<input ', '<input value="' . esc_attr( (string) $value ) . '" ', $control );
		}

		$label = sprintf(
			'<label class="bc-label" for="%s">%s%s</label>',
			esc_attr( $id ),
			esc_html( $field->name ),
			$required ? ' <span class="bc-pf-required" aria-hidden="true">*</span>' : ''
		);

		$description = '' !== $field->description
			? '<p class="bc-pf-desc">' . esc_html( $field->description ) . '</p>'
			: '';

		return sprintf(
			'<div class="bc-form-group bc-pf-group" data-field-id="%d">%s%s%s<p class="bc-pf-error" data-pf-error="%d" hidden></p></div>',
			$field->id,
			$label,
			$control,
			$description,
			$field->id
		);
	}

	/**
	 * Render one field using the auth popup's own components (bc-auth__field /
	 * __label / __control + sprite icon), so registration fields look exactly
	 * like the built-in Username / Email / Password fields.
	 */
	public function input_register( object $field, mixed $value = '' ): string {
		$type = FieldTypes::get( $field->type );
		if ( ! $type ) {
			return '';
		}

		$id          = 'bc-pf-field-' . $field->id;
		$placeholder = (string) ( $field->settings['placeholder'] ?? '' );
		$required    = $field->is_required
			&& in_array( $field->settings['required_scope'] ?? 'always', [ 'always', 'register' ], true );
		$name        = sprintf( 'bndc_pf[%d]%s', $field->id, ! empty( $type['multi'] ) ? '[]' : '' );

		$label = sprintf(
			'<span class="bc-auth__label">%s%s</span>',
			esc_html( $field->name ),
			$required ? ' <span class="bc-pf-required" aria-hidden="true">*</span>' : ''
		);

		$description = '' !== $field->description
			? '<p class="bc-pf-desc">' . esc_html( $field->description ) . '</p>'
			: '';
		$error = sprintf( '<p class="bc-pf-error" data-pf-error="%d" hidden></p>', $field->id );

		// Choice groups + toggle don't get the boxed control — they render as
		// the pill/checkbox list under the same label style.
		if ( 'choices' === $type['input'] || 'toggle' === $type['input'] ) {
			$control = 'toggle' === $type['input']
				? sprintf(
					'<label class="bc-pf-toggle"><input type="checkbox" name="%s" value="1"> <span>%s</span></label>',
					esc_attr( $name ),
					esc_html( $placeholder ?: __( 'Yes', 'bandhan-community' ) )
				)
				: $this->plain_choices( $field, ! empty( $type['multi'] ) );

			return sprintf(
				'<div class="bc-auth__field bc-pf-group" data-field-id="%d">%s%s%s%s</div>',
				$field->id,
				$label,
				$control,
				$description,
				$error
			);
		}

		$icon = bndc_icon_html( $this->type_icon( $field->type ), 'bc-auth__icon', 18 );

		$control = match ( $type['input'] ) {
			'textarea' => sprintf(
				'<textarea id="%s" name="%s" rows="3" placeholder="%s">%s</textarea>',
				esc_attr( $id ),
				esc_attr( $name ),
				esc_attr( $placeholder ),
				esc_textarea( (string) ( is_array( $value ) ? '' : $value ) )
			),
			'select' => $this->plain_select( $field, $name, $id, ! empty( $type['multi'] ) ),
			default => sprintf(
				'<input id="%s" type="%s" name="%s" placeholder="%s" value="%s"%s%s>',
				esc_attr( $id ),
				esc_attr( (string) $type['input_type'] ),
				esc_attr( $name ),
				esc_attr( $placeholder ),
				esc_attr( (string) ( is_array( $value ) ? '' : $value ) ),
				(int) ( $field->settings['max_length'] ?? 0 ) > 0 ? ' maxlength="' . (int) $field->settings['max_length'] . '"' : '',
				'number' === $field->type ? $this->number_attrs( $field ) : ''
			),
		};

		return sprintf(
			'<label class="bc-auth__field bc-pf-group" data-field-id="%d" for="%s">%s<span class="bc-auth__control bc-auth__control--%s">%s%s</span>%s%s</label>',
			$field->id,
			esc_attr( $id ),
			$label,
			esc_attr( (string) $type['input'] ),
			$icon,
			$control,
			$description,
			$error
		);
	}

	/**
	 * Sprite icon per field type for the registration control box.
	 */
	private function type_icon( string $type ): string {
		return match ( $type ) {
			'email'    => 'mail',
			'url'      => 'globe',
			'phone'    => 'phone',
			'date'     => 'calendar',
			'number'   => 'poll',
			'textarea' => 'comment',
			'select', 'multiselect' => 'check-circle',
			default    => 'pencil',
		};
	}

	private function plain_select( object $field, string $name, string $id, bool $multi ): string {
		$options = $multi ? '' : '<option value="">' . esc_html__( '— Select —', 'bandhan-community' ) . '</option>';
		foreach ( $field->options as $option ) {
			$options .= sprintf( '<option value="%1$s">%1$s</option>', esc_attr( $option ) );
		}
		return sprintf(
			'<select id="%s" name="%s"%s>%s</select>',
			esc_attr( $id ),
			esc_attr( $name ),
			$multi ? ' multiple size="4"' : '',
			$options // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
		);
	}

	private function plain_choices( object $field, bool $multi ): string {
		$name = sprintf( 'bndc_pf[%d]%s', $field->id, $multi ? '[]' : '' );
		$html = '<div class="bc-pf-choices" role="group" aria-label="' . esc_attr( $field->name ) . '">';
		foreach ( $field->options as $option ) {
			$html .= sprintf(
				'<label class="bc-pf-choice"><input type="%s" name="%s" value="%s"> <span>%s</span></label>',
				$multi ? 'checkbox' : 'radio',
				esc_attr( $name ),
				esc_attr( $option ),
				esc_html( $option )
			);
		}
		return $html . '</div>';
	}

	/**
	 * Format a stored value for display (About tab, directory). Returns ''
	 * for empty values so callers can skip the row entirely.
	 */
	public function display( object $field, string|array $value ): string {
		if ( is_array( $value ) ) {
			$value = implode( ', ', array_map( 'strval', $value ) );
		}
		$value = trim( $value );
		if ( '' === $value ) {
			return '';
		}

		return match ( $field->type ) {
			'url'    => sprintf( '<a href="%1$s" target="_blank" rel="nofollow noopener">%1$s</a>', esc_url( $value ) ),
			'email'  => sprintf( '<a href="mailto:%1$s">%1$s</a>', esc_attr( sanitize_email( $value ) ) ),
			'toggle' => $value ? esc_html__( 'Yes', 'bandhan-community' ) : esc_html__( 'No', 'bandhan-community' ),
			'date'   => esc_html( mysql2date( get_option( 'date_format', 'M j, Y' ), $value . ' 00:00:00' ) ?: $value ),
			default  => esc_html( $value ),
		};
	}

	// -------------------------------------------------------------------------
	// Controls
	// -------------------------------------------------------------------------

	private function select_control( object $field, array $type, string $id, string $bind ): string {
		$multi = ! empty( $type['multi'] );

		$options = '<option value="">' . esc_html__( '— Select —', 'bandhan-community' ) . '</option>';
		if ( $multi ) {
			$options = '';
		}
		foreach ( $field->options as $option ) {
			$options .= sprintf( '<option value="%1$s">%1$s</option>', esc_attr( $option ) );
		}

		return sprintf(
			'<select id="%s" class="bc-input bc-pf-select" %s%s>%s</select>',
			esc_attr( $id ),
			$bind, // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
			$multi ? ' multiple size="4"' : '',
			$options // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
		);
	}

	private function choices_control( object $field, array $type, string $mode ): string {
		$multi = ! empty( $type['multi'] );
		$html  = '<div class="bc-pf-choices" role="group" aria-label="' . esc_attr( $field->name ) . '">';

		foreach ( $field->options as $i => $option ) {
			if ( 'alpine' === $mode ) {
				$bind = sprintf( 'x-model="form.fields[%d]"', $field->id );
			} else {
				$bind = sprintf( 'name="bndc_pf[%d]%s"', $field->id, $multi ? '[]' : '' );
			}
			$html .= sprintf(
				'<label class="bc-pf-choice"><input type="%s" value="%s" %s> <span>%s</span></label>',
				$multi ? 'checkbox' : 'radio',
				esc_attr( $option ),
				$bind, // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
				esc_html( $option )
			);
		}

		return $html . '</div>';
	}

	private function number_attrs( object $field ): string {
		$attrs = '';
		if ( '' !== (string) ( $field->settings['min'] ?? '' ) ) {
			$attrs .= ' min="' . esc_attr( (string) $field->settings['min'] ) . '"';
		}
		if ( '' !== (string) ( $field->settings['max'] ?? '' ) ) {
			$attrs .= ' max="' . esc_attr( (string) $field->settings['max'] ) . '"';
		}
		return $attrs;
	}
}
