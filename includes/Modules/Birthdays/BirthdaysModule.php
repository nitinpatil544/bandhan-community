<?php
/**
 * Birthdays Module (Free) — a "Birthdays" sidebar widget for every member.
 *
 * Members set their birthday (month/day, year optional) from Edit Profile.
 * A card in the dashboard's right column shows whose birthday is today and
 * whose is coming up in the next few days, respecting each member's own
 * privacy choice (Everyone / Friends only / Only me). Also available as a
 * classic WP_Widget and the [bndc_birthdays] shortcode — same three-surface
 * pattern as the Pro "Upcoming events" widget.
 *
 * No new REST routes: the birthday fields ride along on the existing
 * PUT /users/{id}/profile request (see the Edit Profile form in
 * public/views/profile/profile.php) and are persisted here via the
 * `bndc_after_profile_update` action, so this module only ever writes the
 * current user's own row. The widget itself is server-rendered (no
 * additional REST round-trip), same as the Events widget.
 *
 * @package BandhanCommunity\Modules\Birthdays
 */

declare( strict_types=1 );

namespace BandhanCommunity\Modules\Birthdays;

defined( 'ABSPATH' ) || exit;

use BandhanCommunity\Core\Loader;
use BandhanCommunity\Core\Module;
use BandhanCommunity\Core\Plugin;

/**
 * Class BirthdaysModule
 */
class BirthdaysModule implements Module {

	private BirthdayRepository $repository;

	public function __construct( private readonly Plugin $plugin ) {
		$this->repository = new BirthdayRepository();
	}

	public function get_id(): string {
		return 'birthdays';
	}

	public function register( Loader $loader ): void {
		// Persist birthday_* fields whenever the Edit Profile form saves —
		// see ProfileModule::rest_update_profile(). Runs after the main save
		// so it never blocks or interferes with the rest of the profile update.
		$loader->add_action( 'bndc_after_profile_update', $this, 'persist_from_profile_update', 10, 2 );

		// Sidebar card in the dashboard's right column. Explicit priority 30
		// (after Trending's 20) — keeps a real tier below it for Pro widgets
		// to slot between — see AdsModule::sidebar_priority().
		$loader->add_action( 'bndc_dashboard_widgets', $this, 'render_dashboard_widget', 30 );

		// Classic widget + shortcode (theme sidebars, manual placement).
		$loader->add_action( 'widgets_init', $this, 'register_widget' );
		add_shortcode( 'bndc_birthdays', [ $this, 'render_shortcode' ] );
	}

	public function register_rest_routes(): void {
		// Intentionally empty — birthday data is written via the existing
		// PUT /users/{id}/profile route (ProfileModule) and read only for
		// the server-rendered widget/shortcode, so no dedicated routes are
		// needed for this module.
	}

	// -------------------------------------------------------------------------
	// Persisting from the Edit Profile save
	// -------------------------------------------------------------------------

	/**
	 * @param array<string,mixed> $data Raw PUT body from the profile save.
	 */
	public function persist_from_profile_update( int $user_id, array $data ): void {
		$this->repository->save_own( $user_id, $data );
	}

	// -------------------------------------------------------------------------
	// Dashboard widget / classic widget / shortcode
	// -------------------------------------------------------------------------

	public function register_widget(): void {
		register_widget( BirthdayWidget::class );
	}

	/**
	 * Render the "Birthdays" card in the dashboard's right column. Hidden
	 * entirely when there is nothing to show for the current viewer — same
	 * behaviour as the "Upcoming events" widget.
	 */
	public function render_dashboard_widget( string $section = '' ): void {
		$html = $this->build_list_html();
		if ( '' === $html ) {
			return;
		}

		echo '<div class="bc-dash-card bc-dash-card--pad">';
		echo '<p class="bc-dash-eyebrow">' . esc_html__( 'Birthdays', 'bandhan-community' ) . '</p>';
		// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped within build_list_html().
		echo $html;
		echo '</div>';
	}

	/**
	 * @param array<string,mixed>|string $atts
	 */
	public function render_shortcode( $atts ): string {
		return $this->build_list_html();
	}

	/**
	 * Build the reusable inner list markup (used by the dashboard card, the
	 * classic widget, and the shortcode). Returns '' when there is nothing
	 * to show for the current viewer.
	 */
	private function build_list_html(): string {
		$viewer_id = get_current_user_id();
		// Defaults come from Settings → Modules → Birthdays ⚙; the existing
		// filters still run last so code-level overrides keep working.
		$days      = max( 1, (int) apply_filters( 'bndc_birthday_upcoming_days', (int) get_option( 'bndc_birthdays_upcoming_days', 7 ) ) );
		$limit     = max( 1, (int) apply_filters( 'bndc_birthday_widget_limit', (int) get_option( 'bndc_birthdays_widget_limit', 6 ) ) );

		$today    = $this->repository->get_today( $viewer_id, $limit );
		$upcoming = $this->repository->get_upcoming( $viewer_id, $days, $limit );

		if ( empty( $today ) && empty( $upcoming ) ) {
			return '';
		}

		ob_start();
		echo $this->css(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
		echo '<div class="bc-bday-wrap">';

		if ( ! empty( $today ) ) {
			echo '<ul class="bc-bday">';
			foreach ( $today as $entry ) {
				$this->render_item( $entry, true );
			}
			echo '</ul>';
		}

		if ( ! empty( $upcoming ) ) {
			if ( ! empty( $today ) ) {
				echo '<div class="bc-bday__divider"></div>';
			}
			echo '<ul class="bc-bday">';
			foreach ( $upcoming as $entry ) {
				$this->render_item( $entry, false );
			}
			echo '</ul>';
		}

		echo '</div>';

		return (string) ob_get_clean();
	}

	/**
	 * @param array<string,mixed> $entry
	 */
	private function render_item( array $entry, bool $is_today ): void {
		$url   = bndc_member_url( (string) $entry['username'] );
		$when  = $is_today ? $this->today_label( $entry ) : $this->upcoming_label( $entry );
		$class = 'bc-bday__item' . ( $is_today ? ' bc-bday__item--today' : '' );

		printf(
			'<li class="%1$s"><a class="bc-bday__link" href="%2$s"><img class="bc-bday__avatar" src="%3$s" alt="" width="36" height="36" loading="lazy"><span class="bc-bday__body"><span class="bc-bday__name">%4$s</span><span class="bc-bday__when">%5$s</span></span>%6$s</a></li>',
			esc_attr( $class ),
			esc_url( $url ),
			bndc_esc_avatar_url( (string) $entry['avatar_url'] ), // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped by bndc_esc_avatar_url().
			esc_html( (string) $entry['name'] ),
			esc_html( $when ),
			$is_today ? '<span class="bc-bday__cake" aria-hidden="true">🎂</span>' : ''
		);
	}

	/**
	 * @param array<string,mixed> $entry
	 */
	private function today_label( array $entry ): string {
		if ( null !== $entry['turning_age'] ) {
			/* translators: %d: age turning today */
			return sprintf( __( 'Turning %d today', 'bandhan-community' ), (int) $entry['turning_age'] );
		}
		return __( 'Today', 'bandhan-community' );
	}

	/**
	 * @param array<string,mixed> $entry
	 */
	private function upcoming_label( array $entry ): string {
		$days = (int) $entry['days_until'];

		if ( 1 === $days ) {
			return null !== $entry['turning_age']
				/* translators: %d: age turning tomorrow */
				? sprintf( __( 'Tomorrow · turning %d', 'bandhan-community' ), (int) $entry['turning_age'] )
				: __( 'Tomorrow', 'bandhan-community' );
		}

		/* translators: %d: number of days from now */
		$in_days = sprintf( _n( 'In %d day', 'In %d days', $days, 'bandhan-community' ), $days );

		return null !== $entry['turning_age']
			/* translators: 1: "In X days", 2: age they'll turn */
			? sprintf( __( '%1$s · turning %2$d', 'bandhan-community' ), $in_days, (int) $entry['turning_age'] )
			: $in_days;
	}

	/**
	 * One-time inline styles for the birthdays list — mirrors the Events
	 * widget's upcoming_css() approach (small, self-contained, uses the
	 * plugin's shared design tokens so it matches the surrounding UI).
	 */
	private function css(): string {
		static $printed = false;
		if ( $printed ) {
			return '';
		}
		$printed = true;

		$css = ''
			. '.bc-bday-wrap{font-size:var(--bc-text-sm,14px)}'
			. '.bc-bday{list-style:none;margin:0;padding:0;display:flex;flex-direction:column;gap:var(--bc-space-2,8px)}'
			. '.bc-bday__divider{height:1px;background:var(--bc-border,#e5e7eb);margin:var(--bc-space-3,12px) 0}'
			. '.bc-bday__link{display:flex;gap:var(--bc-space-3,10px);align-items:center;text-decoration:none;color:inherit;border-radius:var(--bc-radius-sm,8px);padding:var(--bc-space-1,4px);transition:background var(--bc-duration-fast,120ms) var(--bc-ease,ease)}'
			. '.bc-bday__link:hover{background:var(--bc-surface-alt,#f3f4f6)}'
			. '.bc-bday__avatar{border-radius:50%;flex:0 0 auto;object-fit:cover}'
			. '.bc-bday__body{display:flex;flex-direction:column;min-width:0}'
			. '.bc-bday__name{font-weight:600;color:var(--bc-text,#111);white-space:nowrap;overflow:hidden;text-overflow:ellipsis}'
			. '.bc-bday__when{font-size:var(--bc-text-xs,12px);color:var(--bc-text-muted,#6b7280)}'
			. '.bc-bday__item--today .bc-bday__when{color:var(--bc-primary,#2563eb);font-weight:600}'
			. '.bc-bday__cake{margin-left:auto;font-size:16px;flex:0 0 auto}'
			
			. '';
		bndc_inline_add( $css, 'style' );
		return '';
	}
}
