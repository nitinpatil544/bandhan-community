<?php
/**
 * Hashtags Module — #tag parsing, linkifying, hashtag feeds and trending.
 *
 * Free / always-on. Hashtags typed in a post (e.g. #wordpress) are stored,
 * rendered as links, and surfaced in a "Trending" sidebar widget. Clicking a
 * tag opens the feed filtered to that tag (see FeedRepository::get_feed).
 *
 * @package BandhanCommunity\Modules\Hashtags
 */

declare( strict_types=1 );

namespace BandhanCommunity\Modules\Hashtags;

defined( 'ABSPATH' ) || exit;

use BandhanCommunity\Core\Dashboard;
use BandhanCommunity\Core\Loader;
use BandhanCommunity\Core\Module;
use BandhanCommunity\Core\Plugin;
use BandhanCommunity\Modules\Feed\FeedRepository;

/**
 * Class HashtagsModule
 */
class HashtagsModule implements Module {

	public const CRON_HOOK = 'bndc_refresh_trending_hashtags';

	private HashtagRepository $repository;

	public function __construct( private readonly Plugin $plugin ) {
		$this->repository = new HashtagRepository();
	}

	public function get_id(): string {
		return 'hashtags';
	}

	public function register( Loader $loader ): void {
		// Keep the hashtag index in sync with post lifecycle.
		$loader->add_action( 'bndc_after_activity_posted', $this, 'on_post_saved',    20, 2 );
		$loader->add_action( 'bndc_activity_updated',      $this, 'on_post_updated',  20, 2 );
		$loader->add_action( 'bndc_activity_deleted',      $this, 'on_post_deleted',  20, 2 );

		// Turn #tags into links in rendered post content. Priority 7 runs after
		// the profanity filter (5) but before the media/poll/event card HTML
		// (10/20/30), so only the text — never injected markup — is linkified.
		$loader->add_filter( 'bndc_activity_content', $this, 'linkify', 7, 3 );

		// Periodic cleanup of orphaned tags (event scheduled by the Activator;
		// re-ensured here for already-active installs).
		$loader->add_action( self::CRON_HOOK, $this, 'cron_cleanup' );
		$loader->add_action( 'init',          $this, 'maybe_schedule_cron' );

		// Trending sidebar widget + shortcode. Explicit priority 20 (after
		// the priority-10 profile completion widget) so Pro widgets have
		// real tiers to slot between — see AdsModule::sidebar_priority().
		$loader->add_action( 'bndc_dashboard_widgets', $this, 'render_dashboard_widget', 20 );
		add_shortcode( 'bndc_trending_hashtags', [ $this, 'render_trending_shortcode' ] );
	}

	public function register_rest_routes(): void {
		register_rest_route( BNDC_REST_NS, '/hashtags/trending', [
			[
				'methods'             => \WP_REST_Server::READABLE,
				'callback'            => [ $this, 'rest_trending' ],
				'permission_callback' => 'bndc_rest_public_permission',
			],
		] );
	}

	// -------------------------------------------------------------------------
	// Sync hooks
	// -------------------------------------------------------------------------

	/**
	 * @param array<string,mixed> $activity_data
	 */
	public function on_post_saved( int $activity_id, array $activity_data ): void {
		$this->repository->sync_for_activity( $activity_id, (string) ( $activity_data['content'] ?? '' ) );
	}

	public function on_post_updated( int $activity_id, int $user_id ): void {
		$activity = ( new FeedRepository() )->get_activity( $activity_id );
		if ( $activity ) {
			$this->repository->sync_for_activity( $activity_id, (string) $activity->content );
		}
	}

	public function on_post_deleted( int $activity_id, int $user_id ): void {
		$this->repository->remove_for_activity( $activity_id );
	}

	public function cron_cleanup(): void {
		$this->repository->prune_empty();
	}

	public function maybe_schedule_cron(): void {
		if ( ! wp_next_scheduled( self::CRON_HOOK ) ) {
			wp_schedule_event( time(), 'twicedaily', self::CRON_HOOK );
		}
	}

	// -------------------------------------------------------------------------
	// Linkify
	// -------------------------------------------------------------------------

	public function linkify( string $content, int $activity_id, int $user_id ): string {
		if ( '' === $content || false === strpos( $content, '#' ) ) {
			return $content;
		}

		// Never let hashtag rendering break the feed — fall back to plain content.
		try {
			$base = Dashboard::url( 'feed', Dashboard::app_base_url() );

			$out = preg_replace_callback(
				'/(^|[^&\w])#([\p{L}0-9_]*\p{L}[\p{L}0-9_]*)/u',
				static function ( array $m ) use ( $base ): string {
					$name = $m[2];
					$slug = sanitize_title( $name );
					if ( '' === $slug ) {
						return $m[0];
					}
					$url = esc_url( add_query_arg( 'hashtag', $slug, $base ) );
					return $m[1] . '<a class="bc-hashtag" href="' . $url . '">#' . esc_html( $name ) . '</a>';
				},
				$content
			);

			return is_string( $out ) ? $out : $content;
		} catch ( \Throwable $e ) {
			bndc_log( 'hashtag linkify error: ' . $e->getMessage() );
			return $content;
		}
	}

	// -------------------------------------------------------------------------
	// REST
	// -------------------------------------------------------------------------

	public function rest_trending( \WP_REST_Request $request ): \WP_REST_Response|\WP_Error {
		/**
		 * Filter whether the current viewer can browse hashtag/trending
		 * feeds. Guests (user_id 0) and members on a plan with no opinion
		 * on this capability are unaffected — only an explicit `false` on
		 * a logged-in member's plan blocks this. Membership (Pro) hooks in
		 * here to gate on a plan's `can_browse_hashtags` capability.
		 *
		 * @since 1.12.0
		 * @param bool $can_browse Whether trending/hashtag feeds are visible.
		 * @param int  $user_id    The current viewer, 0 if logged out.
		 */
		if ( ! (bool) apply_filters( 'bndc_user_can_browse_hashtags', true, get_current_user_id() ) ) {
			return new \WP_Error( 'bndc_forbidden', __( 'Your plan does not include hashtag feeds.', 'bandhan-community' ), [ 'status' => 403 ] );
		}

		$limit = (int) ( $request->get_param( 'limit' ) ?: 8 );
		$rows  = $this->repository->get_trending( $limit );

		$data = array_map( static function ( object $r ): array {
			return [
				'name'       => $r->name,
				'slug'       => $r->slug,
				'post_count' => (int) $r->post_count,
			];
		}, $rows );

		return rest_ensure_response( [ 'success' => true, 'data' => $data ] );
	}

	// -------------------------------------------------------------------------
	// Trending widget + shortcode
	// -------------------------------------------------------------------------

	public function render_dashboard_widget( string $section = '' ): void {
		$count = (int) apply_filters( 'bndc_dashboard_trending_count', 8 );
		$tags  = $this->repository->get_trending( $count );
		if ( empty( $tags ) ) {
			return; // No empty card.
		}

		echo '<div class="bc-dash-card bc-dash-card--pad">';
		echo '<p class="bc-dash-eyebrow">' . esc_html__( 'Trending', 'bandhan-community' ) . '</p>';
		// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped within renderer.
		echo $this->render_tag_list( $tags );
		echo '</div>';
	}

	/**
	 * @param array<string,mixed>|string $atts
	 */
	public function render_trending_shortcode( $atts ): string {
		$atts = shortcode_atts( [ 'count' => 10 ], (array) $atts, 'bndc_trending_hashtags' );
		$tags = $this->repository->get_trending( (int) $atts['count'] );

		if ( empty( $tags ) ) {
			return '<p class="bc-ht-empty">' . esc_html__( 'No trending hashtags yet.', 'bandhan-community' ) . '</p>';
		}

		return $this->render_tag_list( $tags );
	}

	/**
	 * Render a tag chip list linking each tag to its feed.
	 *
	 * @param object[] $tags
	 */
	private function render_tag_list( array $tags ): string {
		$base = Dashboard::url( 'feed', Dashboard::app_base_url() );

		ob_start();
		echo $this->list_css(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
		echo '<div class="bc-ht-list">';
		foreach ( $tags as $tag ) {
			$url = esc_url( add_query_arg( 'hashtag', $tag->slug, $base ) );
			printf(
				'<a class="bc-ht-chip" href="%s"><span class="bc-ht-chip__tag">#%s</span><span class="bc-ht-chip__count">%s</span></a>',
				esc_url( $url ),
				esc_html( $tag->name ),
				esc_html( number_format_i18n( (int) $tag->post_count ) )
			);
		}
		echo '</div>';

		return (string) ob_get_clean();
	}

	private function list_css(): string {
		static $printed = false;
		if ( $printed ) {
			return '';
		}
		$printed = true;

		$css = ''
			. '.bc-ht-list{display:flex;flex-direction:column;gap:2px}'
			. '.bc-ht-chip{display:flex;align-items:center;justify-content:space-between;gap:10px;text-decoration:none;padding:7px 8px;border-radius:8px;color:inherit}'
			. '.bc-ht-chip:hover{background:var(--bc-surface-alt,#f3f4f6)}'
			. '.bc-ht-chip__tag{font-weight:600;color:var(--bc-primary,#2563eb);white-space:nowrap;overflow:hidden;text-overflow:ellipsis}'
			. '.bc-ht-chip__count{font-size:12px;color:var(--bc-text-muted,#6b7280);flex:0 0 auto}'
			. '.bc-ht-empty{color:var(--bc-text-muted,#6b7280);margin:0}'
			
			. '';
		bndc_inline_add( $css, 'style' );
		return '';
	}
}
