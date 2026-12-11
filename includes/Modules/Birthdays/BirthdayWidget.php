<?php
/**
 * BirthdayWidget — a classic WP widget showing today's/upcoming birthdays.
 *
 * Renders by delegating to the [bndc_birthdays] shortcode (registered by
 * BirthdaysModule), so the markup/logic lives in one place. Works in any
 * widget area, and via the "Legacy Widget" block in the block-based widget
 * editor — same pattern as the Pro EventsWidget.
 *
 * @package BandhanCommunity\Modules\Birthdays
 */

declare( strict_types=1 );

namespace BandhanCommunity\Modules\Birthdays;

defined( 'ABSPATH' ) || exit;

/**
 * Class BirthdayWidget
 */
class BirthdayWidget extends \WP_Widget {

	public function __construct() {
		parent::__construct(
			'bndc_birthdays',
			__( 'Bandhan Community: Birthdays', 'bandhan-community' ),
			[
				'description' => __( "Today's and upcoming member birthdays.", 'bandhan-community' ),
				'classname'   => 'bc-birthdays-widget',
			]
		);
	}

	/**
	 * @param array<string,mixed> $args
	 * @param array<string,mixed> $instance
	 */
	public function widget( $args, $instance ): void {
		$title = (string) ( $instance['title'] ?? __( 'Birthdays', 'bandhan-community' ) );
		$title = (string) apply_filters( 'widget_title', $title, $instance, $this->id_base );

		$list = do_shortcode( '[bndc_birthdays]' );
		if ( '' === trim( $list ) ) {
			return; // Nothing to show — don't render an empty widget box.
		}

		// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
		echo $args['before_widget'];

		if ( '' !== $title ) {
			// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
			echo $args['before_title'] . esc_html( $title ) . $args['after_title'];
		}

		// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
		echo $list;

		// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
		echo $args['after_widget'];
	}

	/**
	 * @param array<string,mixed> $instance
	 */
	public function form( $instance ): void {
		$title = (string) ( $instance['title'] ?? __( 'Birthdays', 'bandhan-community' ) );
		?>
		<p>
			<label for="<?php echo esc_attr( $this->get_field_id( 'title' ) ); ?>">
				<?php esc_html_e( 'Title:', 'bandhan-community' ); ?>
			</label>
			<input class="widefat" type="text"
				id="<?php echo esc_attr( $this->get_field_id( 'title' ) ); ?>"
				name="<?php echo esc_attr( $this->get_field_name( 'title' ) ); ?>"
				value="<?php echo esc_attr( $title ); ?>">
		</p>
		<?php
	}

	/**
	 * @param array<string,mixed> $new_instance
	 * @param array<string,mixed> $old_instance
	 * @return array<string,mixed>
	 */
	public function update( $new_instance, $old_instance ): array {
		return [
			'title' => sanitize_text_field( (string) ( $new_instance['title'] ?? '' ) ),
		];
	}
}
