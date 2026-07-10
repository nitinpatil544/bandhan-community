<?php
/**
 * FieldRenderer — HTML for profile field inputs (registration + edit tab) and
 * safe display formatting (About tab / directory).
 *
 * Two input binding modes:
 *  - 'plain'  → name="bc_pf[{id}]" inputs for the registration form (posted
 *               through admin-ajax with the rest of the register payload).
 *  - 'alpine' → x-model="form.fields[{id}]" bindings for the Edit Profile
 *               tab, which saves through the existing profile REST endpoint.
 *
 * @package BuddyCommunity\Modules\Profile\Fields
 */

declare( strict_types=1 );

namespace BuddyCommunity\Modules\Profile\Fields;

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
			: sprintf( 'name="bc_pf[%d]%s"', $field->id, ! empty( $type['multi'] ) ? '[]' : '' );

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
				esc_html( $placeholder ?: __( 'Yes', 'buddycommunity' ) )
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
			'toggle' => $value ? esc_html__( 'Yes', 'buddycommunity' ) : esc_html__( 'No', 'buddycommunity' ),
			'date'   => esc_html( mysql2date( get_option( 'date_format', 'M j, Y' ), $value . ' 00:00:00' ) ?: $value ),
			default  => esc_html( $value ),
		};
	}

	// -------------------------------------------------------------------------
	// Controls
	// -------------------------------------------------------------------------

	private function select_control( object $field, array $type, string $id, string $bind ): string {
		$multi = ! empty( $type['multi'] );

		$options = '<option value="">' . esc_html__( '— Select —', 'buddycommunity' ) . '</option>';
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
				$bind = sprintf( 'name="bc_pf[%d]%s"', $field->id, $multi ? '[]' : '' );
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
