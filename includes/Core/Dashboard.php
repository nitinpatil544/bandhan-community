<?php
/**
 * Dashboard — a standalone, theme-independent front-end "app shell".
 *
 * Renders the whole community inside one self-contained dashboard layout (its
 * own top bar + sidebar menu) that looks the same on any WordPress theme.
 *
 * Implemented as the [bndc_dashboard] shortcode so it works reliably regardless
 * of the site's permalink settings — no custom rewrite rules, no 404 risk.
 * Sections are switched with a ?section= query argument on the same page:
 *
 *   /community/                 → Feed (default)
 *   /community/?section=groups  → Groups
 *   /community/?section=messages→ Messages
 *
 * On top of that, any section can have its own dedicated WordPress page
 * (Settings → Pages, e.g. bndc_page_members holding [bndc_members]) — a page that
 * already renders through this exact same dashboard shell, just addressed by
 * its own permalink instead of a query arg. `Dashboard::url()` prefers that
 * dedicated page's clean URL whenever one is assigned and published:
 *
 *   /members/                   → Members (dedicated page, if assigned)
 *   /community/?section=members → Members (fallback, no dedicated page)
 *
 * This is still not a new rewrite-rule system — a "dedicated page" is just an
 * ordinary WordPress page the admin already creates/assigns via
 * Settings → Pages, so there is no additional 404 risk. Legacy ?section=
 * links to a section that now has a dedicated page are 301-redirected to the
 * clean URL (see `maybe_redirect_legacy_section_url()`), preserving any other
 * query args (bndc_post, bndc_topic, q, event, …), so bookmarks/search engines
 * converge on one canonical URL without breaking existing links.
 *
 * The dashboard body is visually isolated from the theme via scoped CSS
 * (public/assets/css/dashboard.css), and colours come from the shared design
 * tokens so light/dark mode work automatically.
 *
 * @package BandhanCommunity\Core
 */

declare( strict_types=1 );

namespace BandhanCommunity\Core;

defined( 'ABSPATH' ) || exit;

/**
 * Class Dashboard
 */
class Dashboard {

	/**
	 * The shortcode tag that renders the dashboard.
	 */
	public const SHORTCODE = 'bndc_dashboard';

	/**
	 * Option used to run one-time setup (clear stale rewrites + wire the page).
	 */
	private const SETUP_OPTION = 'bndc_dashboard_setup_version';

	/**
	 * Bump this when the setup routine below should run again.
	 */
	private const SETUP_VERSION = '2';

	/**
	 * Register WordPress hooks.
	 *
	 * @param Loader $loader The hook loader.
	 */
	public function register( Loader $loader ): void {
		add_shortcode( self::SHORTCODE, [ $this, 'render_shortcode' ] );
		$loader->add_action( 'init', $this, 'maybe_setup', 11 );

		// Standalone, theme-independent rendering of the dashboard page.
		$loader->add_filter( 'template_include', $this, 'maybe_standalone_template', 99 );
		$loader->add_action( 'wp_enqueue_scripts', $this, 'dequeue_theme_styles', 9999 );
		$loader->add_filter( 'body_class', $this, 'filter_body_class' );

		// Themes also reach a standalone page through wp_head and wp_footer,
		// which this template must still fire for plugin assets. PHP_INT_MIN so
		// theme callbacks are removed before any of them run.
		$loader->add_action( 'wp_head', $this, 'unhook_theme_head', PHP_INT_MIN );
		$loader->add_action( 'wp_footer', $this, 'unhook_theme_footer', PHP_INT_MIN );

		// Canonicalise legacy ?section= deep links to a dedicated page's clean
		// URL, when one exists (see class docblock).
		$loader->add_action( 'template_redirect', $this, 'maybe_redirect_legacy_section_url' );
	}

	/**
	 * Whether the current request is a Bandhan Community front-end page that should
	 * be rendered standalone (its own HTML document, no theme header/footer).
	 *
	 * Covers every plugin page — the dashboard, any page containing a section
	 * shortcode ([bndc_feed], [bndc_members], [bndc_groups], …), and the member /
	 * single-group rewrite URLs. No custom rewrite rules, so it works with any
	 * permalink setting.
	 */
	public static function is_standalone_request(): bool {
		if ( is_admin() ) {
			return false;
		}

		$is_app = false;

		// Member profile or single group rewrite URLs.
		if ( get_query_var( 'bndc_member' ) || get_query_var( 'bndc_group' ) ) {
			$is_app = true;
		} elseif ( is_singular() ) {
			$post = get_post();
			if ( $post instanceof \WP_Post && self::post_has_app_shortcode( $post ) ) {
				$is_app = true;
			}
		}

		if ( ! $is_app ) {
			return false;
		}

		/**
		 * Toggle the standalone (theme-independent) renderer for plugin pages.
		 *
		 * Return false to render inside the active theme instead.
		 *
		 * @since 1.1.0
		 * @param bool          $standalone Default true.
		 * @param \WP_Post|null $post       The queried page (null on rewrite URLs).
		 */
		return (bool) apply_filters( 'bndc_dashboard_standalone', true, get_post() );
	}

	/**
	 * Whether a page's content contains the dashboard or any section shortcode.
	 *
	 * @param \WP_Post $post The page.
	 */
	private static function post_has_app_shortcode( \WP_Post $post ): bool {
		$content = (string) $post->post_content;
		if ( has_shortcode( $content, self::SHORTCODE ) ) {
			return true;
		}
		foreach ( self::sections() as $section ) {
			if ( ! empty( $section['shortcode'] ) && has_shortcode( $content, (string) $section['shortcode'] ) ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * Resolve which section to show: an explicit ?section wins; otherwise the
	 * section is inferred from the shortcode on the current page; default feed.
	 */
	public static function resolve_section(): string {
		$sections = self::sections();

		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only navigation.
		$raw = isset( $_GET['section'] ) ? sanitize_key( wp_unslash( (string) $_GET['section'] ) ) : '';
		if ( array_key_exists( $raw, $sections ) ) {
			return $raw;
		}

		if ( is_singular() ) {
			$post = get_post();
			if ( $post instanceof \WP_Post ) {
				$content = (string) $post->post_content;
				if ( has_shortcode( $content, self::SHORTCODE ) ) {
					return 'feed';
				}
				foreach ( $sections as $key => $section ) {
					if ( ! empty( $section['shortcode'] ) && has_shortcode( $content, (string) $section['shortcode'] ) ) {
						return $key;
					}
				}
			}
		}

		return 'feed';
	}

	/**
	 * The base URL the app should anchor its navigation links to: the current
	 * page when it is a real page, otherwise the community/feed page.
	 */
	public static function app_base_url(): string {
		if ( is_singular() ) {
			$id = get_queried_object_id();
			if ( $id ) {
				$link = get_permalink( $id );
				if ( $link ) {
					return (string) $link;
				}
			}
		}

		$feed = (int) get_option( 'bndc_page_feed' );
		if ( $feed ) {
			$link = get_permalink( $feed );
			if ( $link ) {
				return (string) $link;
			}
		}

		return home_url( '/' );
	}

	/**
	 * Swap in the standalone document template for the dashboard page.
	 *
	 * @param string $template The template WordPress resolved.
	 * @return string
	 */
	public function maybe_standalone_template( string $template ): string {
		if ( ! self::is_standalone_request() ) {
			return $template;
		}

		$override = locate_template( 'bandhan-community/dashboard/standalone.php' );
		if ( $override ) {
			return $override;
		}

		$standalone = BNDC_PLUGIN_DIR . 'public/views/dashboard/standalone.php';
		return file_exists( $standalone ) ? $standalone : $template;
	}

	/**
	 * Remove the active theme's stylesheets on the dashboard page so the theme
	 * cannot override the dashboard's fonts, colours, or layout. Plugin and
	 * block styles are kept.
	 */
	public function dequeue_theme_styles(): void {
		if ( ! self::is_standalone_request() ) {
			return;
		}

		$styles = wp_styles();
		if ( ! $styles instanceof \WP_Styles ) {
			return;
		}

		$theme_dirs = array_unique(
			[
				trailingslashit( get_template_directory_uri() ),
				trailingslashit( get_stylesheet_directory_uri() ),
			]
		);

		foreach ( $styles->registered as $handle => $dep ) {
			$src = is_string( $dep->src ?? null ) ? $dep->src : '';
			if ( '' === $src ) {
				continue;
			}
			foreach ( $theme_dirs as $dir ) {
				if ( false !== strpos( $src, $dir ) ) {
					wp_dequeue_style( $handle );
					break;
				}
			}
		}

		/**
		 * Fires after theme styles are dequeued on the standalone dashboard,
		 * so integrations can dequeue additional handles (e.g. theme fonts).
		 *
		 * @since 1.1.0
		 * @param \WP_Styles $styles The styles registry.
		 */
		do_action( 'bndc_dashboard_dequeue_styles', $styles );

		$this->dequeue_theme_scripts();
	}

	/**
	 * Remove the active theme's JavaScript on a standalone community page.
	 *
	 * The theme's stylesheets have been dropped since 1.1.0, but its scripts
	 * were left running — and on a plain theme that is harmless, which is why it
	 * went unnoticed. On a feature-rich theme it is not. Diagnosed on a live
	 * a theme install, where a standalone community page was still loading
	 * the theme's sticky-kit, more-menu, custom and colour-mode scripts. Those
	 * reposition sidebar elements and run a second, competing light/dark system,
	 * so the community layout was rearranged and the theme toggle fought the
	 * plugin's own — the page had two owners for the same DOM.
	 *
	 * A standalone page is meant to be "fully independent of the active theme"
	 * (see maybe_standalone_template). Dropping the CSS but keeping the JS made
	 * that only half true, and the half that was missing is the half that
	 * mutates the DOM.
	 *
	 * Matched by source directory, exactly as the stylesheet pass is, so parent
	 * and child themes are both covered and no other plugin is touched.
	 *
	 * @since 1.0.0
	 */
	private function dequeue_theme_scripts(): void {
		$scripts = wp_scripts();

		if ( ! $scripts instanceof \WP_Scripts ) {
			return;
		}

		/**
		 * Whether to drop the theme's scripts on standalone community pages.
		 *
		 * Return false for a theme whose JavaScript the community pages genuinely
		 * need. Note that leaving it on means the theme may lay out, restyle or
		 * re-parent the community app.
		 *
		 * @since 1.0.0
		 * @param bool $dequeue Default true.
		 */
		if ( ! (bool) apply_filters( 'bndc_dashboard_dequeue_theme_scripts', true ) ) {
			return;
		}

		$theme_dirs = array_unique(
			[
				trailingslashit( get_template_directory_uri() ),
				trailingslashit( get_stylesheet_directory_uri() ),
			]
		);

		foreach ( $scripts->registered as $handle => $dep ) {
			$src = is_string( $dep->src ?? null ) ? $dep->src : '';

			if ( '' === $src ) {
				continue;
			}

			foreach ( $theme_dirs as $dir ) {
				if ( false !== strpos( $src, $dir ) ) {
					wp_dequeue_script( $handle );
					break;
				}
			}
		}

		/**
		 * Fires after theme scripts are dequeued on the standalone dashboard.
		 *
		 * @since 1.0.0
		 * @param \WP_Scripts $scripts The scripts registry.
		 */
		do_action( 'bndc_dashboard_dequeue_scripts', $scripts );
	}

	public function unhook_theme_head(): void {
		$this->unhook_theme_output( 'wp_head' );
	}

	public function unhook_theme_footer(): void {
		$this->unhook_theme_output( 'wp_footer' );
	}

	/**
	 * Remove theme-owned callbacks from wp_head / wp_footer, when a site opts in
	 * with the `bndc_dashboard_unhook_theme_output` filter (off by default).
	 *
	 * Dequeuing the theme's stylesheets and scripts is not enough, because a
	 * theme's third route onto the page is these two actions — and a standalone
	 * document has to keep firing them, since that is how every *plugin* prints
	 * its assets.
	 *
	 * Found on a live site: the theme prints a floating
	 * light/dark switcher straight onto the body from wp_footer. Its stylesheet
	 * had been dequeued, so it rendered as two bare icons in the corner, and its
	 * script kept toggling `light-mode` on the body while the plugin was setting
	 * `data-theme` on the html element. Two systems owned dark mode and neither
	 * won.
	 *
	 * Ownership is decided by the file a callback is *defined in*, not by its
	 * name — reflection gives the true source even for closures and for classes
	 * whose names say nothing about where they live. Only callbacks defined
	 * inside the parent or child theme directory are removed, so plugins and
	 * core are untouched.
	 *
	 * @since 1.0.0
	 * @param string $hook 'wp_head' or 'wp_footer'.
	 */
	private function unhook_theme_output( string $hook ): void {
		if ( ! self::is_standalone_request() ) {
			return;
		}

		/**
		 * Whether to remove theme output from standalone community pages.
		 *
		 * Off by default: a theme's wp_head / wp_footer callbacks often carry
		 * things the site depends on (analytics, cookie consent, tag managers),
		 * and the plugin cannot tell those apart from decorative output. A site
		 * whose theme prints unwanted markup on the community pages (a floating
		 * switcher, say) can return true here to remove every callback that is
		 * defined inside the active theme.
		 *
		 * @since 1.0.0
		 * @param bool   $unhook Default false.
		 * @param string $hook   The hook being cleaned.
		 */
		if ( ! (bool) apply_filters( 'bndc_dashboard_unhook_theme_output', false, $hook ) ) {
			return;
		}

		global $wp_filter;

		if ( empty( $wp_filter[ $hook ] ) || ! $wp_filter[ $hook ] instanceof \WP_Hook ) {
			return;
		}

		$theme_dirs = array_unique(
			[
				trailingslashit( wp_normalize_path( get_template_directory() ) ),
				trailingslashit( wp_normalize_path( get_stylesheet_directory() ) ),
			]
		);

		// Snapshot before iterating: remove_action() mutates this structure.
		$callbacks = $wp_filter[ $hook ]->callbacks;

		foreach ( $callbacks as $priority => $entries ) {
			foreach ( $entries as $entry ) {
				$file = self::callback_file( $entry['function'] ?? null );

				if ( '' === $file ) {
					continue;
				}

				foreach ( $theme_dirs as $dir ) {
					if ( str_starts_with( $file, $dir ) ) {
						remove_action( $hook, $entry['function'], $priority );
						break;
					}
				}
			}
		}
	}

	/**
	 * The file a callable is defined in, or '' when it cannot be determined.
	 *
	 * Everything is guarded: this runs over every callback another site has
	 * registered, and a reflection failure on one badly-formed entry must not
	 * take down the page it was meant to protect.
	 *
	 * @param mixed $fn
	 */
	private static function callback_file( $fn ): string {
		try {
			if ( $fn instanceof \Closure ) {
				$ref = new \ReflectionFunction( $fn );
			} elseif ( is_string( $fn ) && function_exists( $fn ) ) {
				$ref = new \ReflectionFunction( $fn );
			} elseif ( is_array( $fn ) && count( $fn ) === 2 && method_exists( $fn[0], (string) $fn[1] ) ) {
				$ref = new \ReflectionMethod( $fn[0], (string) $fn[1] );
			} elseif ( is_object( $fn ) && method_exists( $fn, '__invoke' ) ) {
				$ref = new \ReflectionMethod( $fn, '__invoke' );
			} else {
				return '';
			}

			return wp_normalize_path( (string) $ref->getFileName() );
		} catch ( \Throwable $e ) {
			return '';
		}
	}

	/**
	 * Add a body class on the standalone dashboard page.
	 *
	 * @param string[] $classes Existing body classes.
	 * @return string[]
	 */
	public function filter_body_class( array $classes ): array {
		if ( self::is_standalone_request() ) {
			$classes[] = 'bc-standalone';
		}
		return $classes;
	}

	/**
	 * 301-redirect a legacy/non-canonical `?section=X` deep link to whatever
	 * `Dashboard::url()` says is canonical for that section — its own
	 * dedicated page when one is assigned, otherwise the single feed-anchored
	 * fallback URL (never the page the link happened to be clicked from) —
	 * so bookmarks/search-engine links always converge on ONE URL per section
	 * instead of a different `?section=` combination per source page (e.g.
	 * `/messages/?section=forum` vs. `/groups/?section=forum`).
	 *
	 * Deliberately conservative: only runs on requests the app already
	 * recognises as one of its own pages (`is_standalone_request()`), skips
	 * the member/group profile rewrite URLs (not section switches), only for
	 * a section key that's actually registered, and never when we're already
	 * on the canonical URL's page — so a fresh single-shared-page install
	 * (nothing dedicated yet, one page for everything) never redirects at
	 * all. Every other query arg (bndc_post, bndc_topic, q, event, …) is carried
	 * over to the new URL so deep links keep working.
	 */
	public function maybe_redirect_legacy_section_url(): void {
		if ( is_admin() || wp_doing_ajax() || ( defined( 'REST_REQUEST' ) && REST_REQUEST ) ) {
			return;
		}
		if ( 'GET' !== sanitize_text_field( wp_unslash( (string) ( $_SERVER['REQUEST_METHOD'] ?? 'GET' ) ) ) ) {
			return;
		}
		if ( ! self::is_standalone_request() ) {
			return;
		}
		// Member/group rewrite URLs (/members/user/, /groups/slug/) aren't
		// section switches — leave any stray ?section= on them alone.
		if ( get_query_var( 'bndc_member' ) || get_query_var( 'bndc_group' ) ) {
			return;
		}
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only navigation; value is validated against the section allowlist below before use.
		if ( ! isset( $_GET['section'] ) ) {
			return;
		}

		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only navigation; sanitized immediately below.
		$section = sanitize_key( wp_unslash( (string) $_GET['section'] ) );
		if ( ! array_key_exists( $section, self::sections() ) ) {
			return;
		}

		// Same resolver used to build every link in the app, so the redirect
		// target always matches what's actually rendered on the page.
		$target = self::url( $section, self::app_base_url() );

		// Already on the canonical URL's page — nothing to redirect. Covers a
		// dedicated page's own redundant explicit ?section=, and the
		// single-shared-page setup where the feed-anchored fallback IS the
		// current page.
		$target_id = url_to_postid( (string) strtok( $target, '?#' ) );
		if ( $target_id && $target_id === get_queried_object_id() ) {
			return;
		}

		// Carry every other query arg along so deep-link params aren't lost.
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- only used to build a redirect Location; each key and value is sanitized below.
		$remaining = [];
		foreach ( (array) wp_unslash( $_GET ) as $bndc_key => $bndc_val ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			$bndc_key = sanitize_key( (string) $bndc_key );
			if ( '' === $bndc_key || 'section' === $bndc_key || ! is_scalar( $bndc_val ) ) {
				continue;
			}
			$remaining[ $bndc_key ] = sanitize_text_field( (string) $bndc_val );
		}

		$redirect_url = $remaining ? add_query_arg( array_map( 'rawurlencode', $remaining ), $target ) : $target;

		wp_safe_redirect( esc_url_raw( $redirect_url ), 301 );
		exit;
	}

	// -------------------------------------------------------------------------
	// Public helpers
	// -------------------------------------------------------------------------

	/**
	 * The sidebar sections.
	 *
	 * @return array<string, array{label:string, icon:string, shortcode:string}>
	 */
	public static function sections(): array {
		$sections = [
			'feed'          => [
				'label'     => __( 'Feed', 'bandhan-community' ),
				'icon'      => 'home',
				'shortcode' => 'bndc_feed',
			],
			'members'       => [
				'label'     => __( 'Members', 'bandhan-community' ),
				'icon'      => 'user',
				'shortcode' => 'bndc_members',
			],
			'groups'        => [
				'label'     => __( 'Groups', 'bandhan-community' ),
				'icon'      => 'users',
				'shortcode' => 'bndc_groups',
			],
			'messages'      => [
				'label'     => __( 'Messages', 'bandhan-community' ),
				'icon'      => 'mail',
				'shortcode' => 'bndc_messages',
			],
			'notifications' => [
				'label'     => __( 'Notifications', 'bandhan-community' ),
				'icon'      => 'bell',
				'shortcode' => 'bndc_notifications',
			],
			'search'        => [
				'label'     => __( 'Search', 'bandhan-community' ),
				'icon'      => 'search',
				'shortcode' => 'bndc_search',
			],
		];

		// Drop sections whose feature module is switched off in Settings → Modules.
		if ( function_exists( 'bndc_is_module_enabled' ) ) {
			$section_module = [ 'groups' => 'groups', 'messages' => 'messaging' ];
			foreach ( $section_module as $section_key => $module_id ) {
				if ( isset( $sections[ $section_key ] ) && ! bndc_is_module_enabled( $module_id ) ) {
					unset( $sections[ $section_key ] );
				}
			}
		}

		/**
		 * Filter the dashboard sidebar sections.
		 *
		 * @since 1.1.0
		 * @param array $sections The default sections.
		 */
		$filtered = (array) apply_filters( 'bndc_dashboard_sections', $sections );

		// Never allow an empty menu — fall back to the defaults.
		return $filtered ?: $sections;
	}

	/**
	 * The section currently being viewed (validated; defaults to "feed").
	 */
	public static function current_section(): string {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only navigation, no state change.
		$raw = isset( $_GET['section'] ) ? sanitize_key( wp_unslash( (string) $_GET['section'] ) ) : '';
		return array_key_exists( $raw, self::sections() ) ? $raw : 'feed';
	}

	/**
	 * Build the URL for a section.
	 *
	 * Prefers that section's own dedicated page (Settings → Pages) when one is
	 * assigned and published — e.g. /members/ — so navigation converges on
	 * clean, canonical URLs wherever the admin has set them up. Falls back to
	 * a ?section= query arg anchored to $base when no dedicated page exists,
	 * exactly as before — so this is fully backward compatible for every
	 * section that doesn't have (or doesn't need) its own page.
	 *
	 * @param string $section Section key.
	 * @param string $base    Permalink of the dashboard page (used as the
	 *                        fallback anchor when there is no dedicated page).
	 */
	public static function url( string $section, string $base ): string {
		if ( '' === $section ) {
			$section = 'feed';
		}

		$dedicated = self::section_page_url( $section );
		if ( '' !== $dedicated ) {
			return $dedicated;
		}

		// No dedicated page for this section — anchor to the app's single
		// "home" (the feed page) instead of whichever page happens to be
		// current. Without this, a section with no page of its own resolves
		// to a DIFFERENT URL depending on where it's linked from — e.g.
		// /messages/?section=forum from the Messages page vs.
		// /groups/?section=forum from the Groups page — since dedicated pages
		// for other sections now exist and $base varies by page. Anchoring to
		// one fixed home keeps every non-dedicated section at one consistent
		// URL, exactly like before dedicated pages were introduced.
		$anchor = self::canonical_home_url( $base );

		if ( 'feed' === $section ) {
			// Feed is the default section, so the canonical dashboard page shows
			// it with a clean URL (no ?section). But on a dedicated section page
			// — e.g. a standalone [bndc_search] or [bndc_members] page — a clean URL
			// would make resolve_section() re-infer THAT page's own section, so
			// the feed would never load. There the feed link must be explicit.
			if ( self::base_is_feed_page( $anchor ) ) {
				return remove_query_arg( 'section', $anchor );
			}
			return add_query_arg( 'section', 'feed', $anchor );
		}
		return add_query_arg( 'section', $section, $anchor );
	}

	/**
	 * The app's single consistent "home" URL used to anchor sections that
	 * don't have their own dedicated page, so a section without a page of its
	 * own always resolves to the SAME URL no matter which page the link is
	 * rendered from. Resolved in two tiers so it works even on installs where
	 * Settings → Pages was never filled in for the feed page:
	 *
	 *   1. The configured, published `bndc_page_feed` — the normal case.
	 *   2. Whichever published page's content actually contains
	 *      [bndc_dashboard] — covers sites where the app's host page (however
	 *      it's named/slugged) was never explicitly assigned to bndc_page_feed.
	 *
	 * Only falls back to $fallback (the page currently rendering the link —
	 * the pre-refactor behaviour) when neither tier finds anything, so this
	 * never produces a dead link.
	 *
	 * @param string $fallback Anchor to use when no app host page is found.
	 */
	private static function canonical_home_url( string $fallback ): string {
		static $home = null; // null = not resolved yet; '' = nothing found.
		if ( null === $home ) {
			$home    = '';
			$feed_id = (int) get_option( 'bndc_page_feed' );
			if ( $feed_id ) {
				$page = get_post( $feed_id );
				if ( $page instanceof \WP_Post && 'publish' === $page->post_status ) {
					$link = get_permalink( $feed_id );
					if ( $link ) {
						$home = (string) $link;
					}
				}
			}

			if ( '' === $home ) {
				$dashboard_id = self::find_dashboard_page_id();
				if ( $dashboard_id ) {
					$link = get_permalink( $dashboard_id );
					if ( $link ) {
						$home = (string) $link;
					}
				}
			}
		}
		return '' !== $home ? $home : $fallback;
	}

	/**
	 * The ID of a published page whose content contains the [bndc_dashboard]
	 * shortcode — i.e. the page actually hosting the app shell, regardless of
	 * whether it was ever assigned to the bndc_page_feed option. Used only as a
	 * fallback when that option is missing/unpublished (see
	 * `canonical_home_url()`); a direct query rather than `WP_Query`/`s`
	 * search because it needs an exact substring match, not a tokenised
	 * fuzzy search.
	 */
	private static function find_dashboard_page_id(): int {
		static $id = null;
		if ( null === $id ) {
			global $wpdb;
			$id = (int) $wpdb->get_var(
				$wpdb->prepare(
					"SELECT ID FROM {$wpdb->posts} WHERE post_type = 'page' AND post_status = 'publish' AND post_content LIKE %s ORDER BY ID ASC LIMIT 1",
					'%' . $wpdb->esc_like( '[' . self::SHORTCODE . ']' ) . '%'
				)
			);
		}
		return $id;
	}

	/**
	 * The canonical URL for a section's own dedicated page, when the admin has
	 * created/assigned one via Settings → Pages (bndc_community_pages()) —
	 * matched to the section by comparing shortcodes, the single source of
	 * truth both registries already share. Returns '' when no page is
	 * assigned, isn't published, or the section has no matching entry at all
	 * (e.g. most Pro sections, which is fine — they simply keep using
	 * ?section= until/unless a module registers a dedicated page for them).
	 *
	 * That dedicated page renders through the exact same dashboard shell as
	 * ?section= does (is_standalone_request() + resolve_section() already
	 * recognise any page carrying a section's shortcode), so switching to it
	 * changes only the URL — never the UI.
	 *
	 * @param string $section Section key.
	 */
	private static function section_page_url( string $section ): string {
		static $cache = [];
		if ( array_key_exists( $section, $cache ) ) {
			return $cache[ $section ];
		}

		$shortcode = (string) ( self::sections()[ $section ]['shortcode'] ?? '' );
		if ( '' === $shortcode || ! function_exists( 'bndc_community_pages' ) ) {
			return $cache[ $section ] = '';
		}

		$url = '';
		foreach ( bndc_community_pages() as $option => $page_data ) {
			$page_shortcode = trim( (string) ( $page_data['shortcode'] ?? '' ), '[]' );
			if ( $page_shortcode !== $shortcode ) {
				continue;
			}

			$page_id = (int) get_option( $option );
			if ( $page_id ) {
				$page = get_post( $page_id );
				if ( $page instanceof \WP_Post && 'publish' === $page->post_status ) {
					$link = get_permalink( $page_id );
					if ( $link ) {
						$url = (string) $link;
					}
				}
			}
			break;
		}

		return $cache[ $section ] = $url;
	}

	/**
	 * Whether a base URL points at the registered feed/dashboard page.
	 *
	 * Used to decide if the "Feed" link can stay clean (no ?section) or must be
	 * explicit so the feed loads from a different host page.
	 *
	 * @param string $base The base URL the dashboard anchors its links to.
	 */
	private static function base_is_feed_page( string $base ): bool {
		static $cache = [];
		if ( array_key_exists( $base, $cache ) ) {
			return $cache[ $base ];
		}

		$feed_id = (int) get_option( 'bndc_page_feed' );
		if ( ! $feed_id ) {
			return $cache[ $base ] = false;
		}

		// Strip any query/fragment before resolving the page id.
		$clean   = (string) strtok( $base, '?#' );
		$base_id = (int) url_to_postid( $clean );

		return $cache[ $base ] = ( $base_id === $feed_id );
	}

	// -------------------------------------------------------------------------
	// Rendering
	// -------------------------------------------------------------------------

	/**
	 * Render the [bndc_dashboard] shortcode.
	 *
	 * @param array<string,mixed>|string $atts Shortcode attributes.
	 * @return string
	 */
	public function render_shortcode( $atts = [] ): string {
		$atts = shortcode_atts(
			[ 'section' => '' ],
			is_array( $atts ) ? $atts : [],
			self::SHORTCODE
		);

		$section = self::current_section();
		if ( '' !== $atts['section'] && array_key_exists( $atts['section'], self::sections() ) ) {
			$section = $atts['section'];
		}

		// Anchor links to the current page (falls back to the feed page).
		$base = get_permalink();
		if ( ! $base ) {
			$feed_page = (int) get_option( 'bndc_page_feed' );
			$base      = $feed_page ? (string) get_permalink( $feed_page ) : home_url( '/' );
		}

		ob_start();
		bndc_get_template(
			'dashboard/dashboard.php',
			[
				'bndc_sections' => self::sections(),
				'bndc_current'  => $section,
				'bndc_base'     => (string) $base,
			]
		);
		return (string) ob_get_clean();
	}

	// -------------------------------------------------------------------------
	// One-time setup / migration
	// -------------------------------------------------------------------------

	/**
	 * Run once after upgrade: drop the old conflicting /community rewrite rules
	 * (added by a previous version) and point the auto-created community page at
	 * the dashboard so it works out of the box — but only if the page content
	 * has not been customised by the site owner.
	 */
	public function maybe_setup(): void {
		if ( get_option( self::SETUP_OPTION ) === self::SETUP_VERSION ) {
			return;
		}

		// Regenerate rewrite rules so any stale custom rules are removed.
		flush_rewrite_rules( false );

		// Upgrade the plugin's own feed page to the full dashboard, only when
		// its content is still the default single shortcode (untouched).
		$feed_page_id = (int) get_option( 'bndc_page_feed' );
		if ( $feed_page_id ) {
			$page = get_post( $feed_page_id );
			if ( $page && 'trash' !== $page->post_status ) {
				$content = trim( (string) $page->post_content );
				if ( '[bndc_feed]' === $content ) {
					wp_update_post(
						[
							'ID'           => $feed_page_id,
							'post_content' => '[bndc_dashboard]',
						]
					);
				}
			}
		}

		update_option( self::SETUP_OPTION, self::SETUP_VERSION );
	}
}
