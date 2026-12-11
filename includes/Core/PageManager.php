<?php
/**
 * Page Manager — the WordPress pages Bandhan Community owns.
 *
 * @package Bandhan Community
 */

declare( strict_types=1 );

namespace BandhanCommunity\Core;

defined( 'ABSPATH' ) || exit;

/**
 * Keeps track of Bandhan Community's pages and shares them with any other plugin
 * that speaks the same Page Manager contract (other plugins can ship the same module
 * under its own prefix).
 *
 * WHAT STAYS THE SAME
 * -------------------
 * Every page ID still lives in its own `bndc_page_*` option, and the list of
 * pages still comes from bndc_community_pages() — including the pages Pro
 * modules add through its filter. No data moves. Existing code that reads
 * get_option( 'bndc_page_feed' ) keeps working untouched.
 *
 * WHAT THIS CLASS ADDS
 * --------------------
 * - One validated write path: set_page_id() accepts 0 (no page) or a page
 *   that is not in the trash, and nothing else.
 * - One create path: create_page() restores a trashed page instead of
 *   creating a duplicate, and is what Admin::create_community_page() calls.
 * - A warning on the Dashboard, Plugins, Pages and Bandhan Community screens
 *   when an assigned page has been trashed or deleted, with a one-click,
 *   nonce-protected fix.
 * - "Bandhan Community: Members"-style labels in the Pages list.
 * - WPML / Polylang resolution through get_page_id() / bndc_get_page_url().
 * - The shared contract below.
 *
 * THE SHARED CONTRACT — filter `bndc_page_manager_pages`
 * -------------------------------------------------------
 * Each plugin adds its pages to one filter, keyed "{plugin}/{key}":
 *
 *     'contract'        => 1,
 *     'id'              => 'bandhan-community/members',
 *     'key'             => 'members',
 *     'plugin'          => 'bandhan-community',
 *     'plugin_label'    => 'Bandhan Community',
 *     'label'           => 'Members',
 *     'description'     => '',
 *     'shortcode'       => 'bndc_members',
 *     'required'        => true,
 *     'capability'      => 'manage_options',
 *     'get_callback'    => callable(): int,
 *     'set_callback'    => callable( int $page_id ): bool,
 *     'create_callback' => callable(): int|WP_Error,
 *
 * Optional: 'layouts', 'get_layout_callback', 'set_layout_callback'.
 * Bandhan Community does not offer layouts yet — its pages always render
 * standalone (see Dashboard).
 *
 * Writes always go through the owner's callbacks, after the owner's
 * capability check. Each plugin warns only about its own pages.
 *
 * @since 1.0.0
 */
final class PageManager {

	public const PLUGIN           = 'bandhan-community';
	public const CAPABILITY       = 'manage_options';
	public const CONTRACT_FILTER  = 'bndc_page_manager_pages';
	public const CONTRACT_VERSION = 1;
	public const OPTION_PREFIX    = 'bndc_page_';
	public const FIX_ACTION       = 'bndc_fix_pages';

	/**
	 * Register hooks.
	 *
	 * @param Loader $loader The hook loader.
	 */
	public function register( Loader $loader ): void {
		$loader->add_filter( self::CONTRACT_FILTER, $this, 'add_to_contract' );
		$loader->add_filter( 'display_post_states', $this, 'post_states', 10, 2 );
		$loader->add_action( 'admin_notices', $this, 'problem_notice' );
		$loader->add_action( 'admin_post_' . self::FIX_ACTION, $this, 'handle_fix' );
	}

	// -------------------------------------------------------------------------
	// Registry
	// -------------------------------------------------------------------------

	/**
	 * Bandhan Community's pages, keyed by option name.
	 *
	 * @return array<string,array{title:string,shortcode:string,slug?:string}>
	 */
	public static function definitions(): array {
		return function_exists( 'bndc_community_pages' ) ? bndc_community_pages() : [];
	}

	/**
	 * Normalise 'members' or 'bndc_page_members' to the option name.
	 */
	public static function option_name( string $key ): string {
		$key = sanitize_key( $key );

		return str_starts_with( $key, self::OPTION_PREFIX ) ? $key : self::OPTION_PREFIX . $key;
	}

	/**
	 * The shortcode tag of a definition, without brackets: '[bndc_feed]' → 'bndc_feed'.
	 *
	 * @param array<string,mixed> $definition Page definition.
	 */
	private static function shortcode_tag( array $definition ): string {
		$shortcode = trim( (string) ( $definition['shortcode'] ?? '' ) );

		return preg_match( '/^\[\s*([a-z0-9_-]+)/i', $shortcode, $m ) ? strtolower( $m[1] ) : '';
	}

	// -------------------------------------------------------------------------
	// Reading
	// -------------------------------------------------------------------------

	/**
	 * The page ID for a page, or 0.
	 *
	 * @param string $key       'members' or 'bndc_page_members'.
	 * @param bool   $translate Resolve to the current language with WPML/Polylang.
	 */
	public static function get_page_id( string $key, bool $translate = true ): int {
		$option  = self::option_name( $key );
		$page_id = (int) get_option( $option, 0 );

		if ( $page_id && $translate ) {
			$page_id = self::translate( $page_id );
		}

		/**
		 * Filter the page ID Bandhan Community uses for one of its pages.
		 *
		 * @since 1.0.0
		 * @param int    $page_id   Page ID, or 0.
		 * @param string $option    Option name, e.g. 'bndc_page_members'.
		 * @param bool   $translate Whether the ID was resolved for the current language.
		 */
		return (int) apply_filters( 'bndc_page_id', $page_id, $option, $translate );
	}

	/**
	 * The URL of a page, or '' when it cannot be visited.
	 *
	 * @param string $key 'members' or 'bndc_page_members'.
	 */
	public static function get_url( string $key ): string {
		$page_id = self::get_page_id( $key );

		if ( ! $page_id ) {
			return '';
		}

		$status  = get_post_status( $page_id );
		$visible = 'publish' === $status || ( 'private' === $status && current_user_can( 'read_post', $page_id ) );

		return $visible ? (string) get_permalink( $page_id ) : '';
	}

	/**
	 * Resolve a page ID into the current language.
	 *
	 * WPML and Polylang (through its WPML compatibility layer) both answer
	 * 'wpml_object_id'; pll_get_post() covers Polylang without that layer.
	 */
	public static function translate( int $page_id ): int {
		if ( has_filter( 'wpml_object_id' ) ) {
			$translated = (int) apply_filters( 'wpml_object_id', $page_id, 'page', true );

			return $translated ?: $page_id;
		}

		if ( function_exists( 'pll_get_post' ) ) {
			$translated = (int) pll_get_post( $page_id );

			return $translated ?: $page_id;
		}

		return $page_id;
	}

	/**
	 * State of an assigned page: 'unassigned', 'missing', 'trash', or its post status.
	 */
	public static function page_state( int $page_id ): string {
		if ( ! $page_id ) {
			return 'unassigned';
		}

		$post = get_post( $page_id );

		if ( ! $post instanceof \WP_Post || 'page' !== $post->post_type ) {
			return 'missing';
		}

		return (string) $post->post_status;
	}

	/**
	 * Whether a state means "there is no page to visit and it should be fixed".
	 */
	public static function needs_page( string $state ): bool {
		return in_array( $state, [ 'unassigned', 'missing', 'trash' ], true );
	}

	/**
	 * Pages that are assigned but trashed or deleted, option => state.
	 *
	 * "Not set" is deliberately excluded: a new install, or an owner who
	 * chose "— Not assigned —", already sees that on the Pages tab.
	 *
	 * @return array<string,string>
	 */
	public static function problem_pages(): array {
		$problems = [];

		foreach ( array_keys( self::definitions() ) as $option ) {
			$state = self::page_state( (int) get_option( $option, 0 ) );

			if ( 'missing' === $state || 'trash' === $state ) {
				$problems[ $option ] = $state;
			}
		}

		return $problems;
	}

	// -------------------------------------------------------------------------
	// Writing — the caller checks the capability, these check the data.
	// -------------------------------------------------------------------------

	/**
	 * Store a page ID for a page: 0, or a page that is not in the trash.
	 *
	 * @param string $key     'members' or 'bndc_page_members'.
	 * @param int    $page_id Page ID, or 0 to unassign.
	 */
	public static function set_page_id( string $key, int $page_id ): bool {
		$option      = self::option_name( $key );
		$definitions = self::definitions();

		if ( ! isset( $definitions[ $option ] ) || $page_id < 0 ) {
			return false;
		}

		if ( $page_id && in_array( self::page_state( $page_id ), [ 'missing', 'trash', 'auto-draft', 'inherit' ], true ) ) {
			return false;
		}

		$previous = (int) get_option( $option, 0 );

		update_option( $option, $page_id );

		if ( $previous !== $page_id ) {
			/**
			 * Fires after a Bandhan Community page is reassigned.
			 *
			 * @since 1.0.0
			 * @param string $option   Option name, e.g. 'bndc_page_members'.
			 * @param int    $page_id  New page ID, or 0.
			 * @param int    $previous Previous page ID, or 0.
			 */
			do_action( 'bndc_page_assigned', $option, $page_id, $previous );
		}

		return true;
	}

	/**
	 * Create a page, or restore it from the trash.
	 *
	 * A trashed page is restored rather than replaced, so the owner's edits
	 * survive and the slug comes back without a "-2".
	 *
	 * @param string $key 'members' or 'bndc_page_members'.
	 * @return int|\WP_Error New or restored page ID.
	 */
	public static function create_page( string $key ) {
		$option      = self::option_name( $key );
		$definitions = self::definitions();

		if ( ! isset( $definitions[ $option ] ) ) {
			return new \WP_Error( 'bndc_unknown_page', __( 'This page is not registered.', 'bandhan-community' ) );
		}

		$definition = $definitions[ $option ];
		$current    = (int) get_option( $option, 0 );
		$page_id    = 0;
		$restored   = false;

		if ( $current && 'trash' === self::page_state( $current ) && wp_untrash_post( $current ) ) {
			// wp_untrash_post() restores the original slug but leaves a draft.
			wp_update_post( [ 'ID' => $current, 'post_status' => 'publish' ] );
			$page_id  = $current;
			$restored = true;
		}

		if ( ! $page_id ) {
			$page_id = wp_insert_post(
				[
					'post_title'     => (string) ( $definition['title'] ?? '' ),
					'post_name'      => (string) ( $definition['slug'] ?? '' ),
					'post_content'   => (string) ( $definition['shortcode'] ?? '' ),
					'post_status'    => 'publish',
					'post_type'      => 'page',
					'post_author'    => get_current_user_id(),
					'comment_status' => 'closed',
					'ping_status'    => 'closed',
				],
				true
			);
		}

		if ( is_wp_error( $page_id ) ) {
			return $page_id;
		}

		if ( ! $page_id ) {
			return new \WP_Error( 'bndc_page_not_created', __( 'The page could not be created.', 'bandhan-community' ) );
		}

		self::set_page_id( $option, (int) $page_id );

		/**
		 * Fires after Bandhan Community creates or restores one of its pages.
		 *
		 * @since 1.0.0
		 * @param string $option   Option name, e.g. 'bndc_page_members'.
		 * @param int    $page_id  Page ID.
		 * @param bool   $restored True when the page came back from the trash.
		 */
		do_action( 'bndc_page_created', $option, (int) $page_id, $restored );

		return (int) $page_id;
	}

	// -------------------------------------------------------------------------
	// Shared contract
	// -------------------------------------------------------------------------

	/**
	 * Add Bandhan Community's pages to the shared contract.
	 *
	 * @param mixed $pages Pages registered so far.
	 * @return array<string,array<string,mixed>>
	 */
	public function add_to_contract( $pages ): array {
		$pages = is_array( $pages ) ? $pages : [];

		foreach ( self::definitions() as $option => $definition ) {
			$key = substr( $option, strlen( self::OPTION_PREFIX ) );
			$id  = self::PLUGIN . '/' . $key;

			$pages[ $id ] = [
				'contract'        => self::CONTRACT_VERSION,
				'id'              => $id,
				'key'             => $key,
				'plugin'          => self::PLUGIN,
				'plugin_label'    => __( 'Bandhan Community', 'bandhan-community' ),
				'label'           => (string) ( $definition['title'] ?? $key ),
				'description'     => '',
				'shortcode'       => self::shortcode_tag( $definition ),
				'required'        => true,
				'capability'      => self::CAPABILITY,
				'get_callback'    => static fn() => self::get_page_id( $option, false ),
				'set_callback'    => static fn( $page_id ) => self::set_page_id( $option, (int) $page_id ),
				'create_callback' => static fn() => self::create_page( $option ),
			];
		}

		return $pages;
	}

	/**
	 * Every page in the shared contract that belongs to another plugin, validated.
	 *
	 * Entries without the expected shape are dropped, so a broken copy of
	 * the module elsewhere can never break Bandhan Community's Pages tab.
	 *
	 * @return array<string,array<string,mixed>>
	 */
	public static function foreign_pages(): array {
		$pages = [];

		foreach ( (array) apply_filters( self::CONTRACT_FILTER, [] ) as $id => $entry ) {
			if (
				! is_array( $entry )
				|| ( $entry['id'] ?? null ) !== $id
				|| empty( $entry['plugin'] )
				|| self::PLUGIN === $entry['plugin']
				|| empty( $entry['capability'] )
				|| ! is_callable( $entry['get_callback'] ?? null )
				|| ! is_callable( $entry['set_callback'] ?? null )
				|| ! is_callable( $entry['create_callback'] ?? null )
			) {
				continue;
			}

			if (
				empty( $entry['layouts'] ) || ! is_array( $entry['layouts'] ) || count( $entry['layouts'] ) < 2
				|| ! is_callable( $entry['get_layout_callback'] ?? null )
				|| ! is_callable( $entry['set_layout_callback'] ?? null )
			) {
				unset( $entry['layouts'], $entry['get_layout_callback'], $entry['set_layout_callback'] );
			}

			$pages[ (string) $id ] = $entry;
		}

		return $pages;
	}

	// -------------------------------------------------------------------------
	// Admin UI
	// -------------------------------------------------------------------------

	/**
	 * Label Bandhan Community's pages in the Pages list.
	 *
	 * @param mixed $states Post states.
	 * @param mixed $post   Post in the row.
	 * @return array<string,string>
	 */
	public function post_states( $states, $post ): array {
		$states = is_array( $states ) ? $states : [];

		if ( ! $post instanceof \WP_Post || 'page' !== $post->post_type ) {
			return $states;
		}

		foreach ( self::definitions() as $option => $definition ) {
			$page_id = (int) get_option( $option, 0 );

			if ( $page_id && ( (int) $post->ID === $page_id || (int) $post->ID === self::translate( $page_id ) ) ) {
				/* translators: %s: page name, e.g. "Members". */
				$states[ $option ] = sprintf( __( 'Bandhan Community: %s', 'bandhan-community' ), (string) ( $definition['title'] ?? '' ) );
			}
		}

		return $states;
	}

	/**
	 * Warn about Bandhan Community pages that are trashed or deleted.
	 *
	 * Shown on the Dashboard, Plugins and Pages screens and on
	 * Bandhan Community's own screens (Admin re-attaches it after removing other
	 * plugins' notices there), but not on the Pages tab, which shows the same
	 * thing row by row.
	 */
	public function problem_notice(): void {
		if ( ! current_user_can( self::CAPABILITY ) ) {
			return;
		}

		$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;

		if ( ! $screen instanceof \WP_Screen ) {
			return;
		}

		$is_bndc_screen = false !== strpos( $screen->id, 'bandhan-community' );
		$relevant     = $is_bndc_screen || in_array( $screen->id, [ 'dashboard', 'plugins', 'edit-page' ], true );

		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Display only.
		$on_pages_tab = $is_bndc_screen && isset( $_GET['tab'] ) && 'pages' === sanitize_key( wp_unslash( $_GET['tab'] ) );

		if ( ! $relevant || $on_pages_tab ) {
			return;
		}

		$problems = self::problem_pages();

		if ( ! $problems ) {
			return;
		}

		$definitions = self::definitions();
		$names       = [];

		foreach ( array_keys( $problems ) as $option ) {
			$names[] = (string) ( $definitions[ $option ]['title'] ?? $option );
		}
		?>
		<div class="notice notice-warning">
			<p>
				<strong><?php esc_html_e( 'Bandhan Community', 'bandhan-community' ); ?>:</strong>
				<?php
				echo esc_html(
					sprintf(
						/* translators: %s: comma-separated page names. */
						_n(
							'This page is missing or in the trash: %s. Links to it will not work until it is fixed.',
							'These pages are missing or in the trash: %s. Links to them will not work until they are fixed.',
							count( $names ),
							'bandhan-community'
						),
						implode( ', ', $names )
					)
				);
				?>
			</p>
			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
				<input type="hidden" name="action" value="<?php echo esc_attr( self::FIX_ACTION ); ?>">
				<?php wp_nonce_field( self::FIX_ACTION ); ?>
				<p>
					<button type="submit" class="button button-primary"><?php esc_html_e( 'Create or restore pages', 'bandhan-community' ); ?></button>
					<a class="button" href="<?php echo esc_url( add_query_arg( [ 'page' => 'bndc-settings', 'tab' => 'pages' ], admin_url( 'admin.php' ) ) ); ?>"><?php esc_html_e( 'Choose other pages', 'bandhan-community' ); ?></a>
				</p>
			</form>
		</div>
		<?php
	}

	/**
	 * Create or restore every trashed or deleted Bandhan Community page.
	 */
	public function handle_fix(): void {
		check_admin_referer( self::FIX_ACTION );

		if ( ! current_user_can( self::CAPABILITY ) ) {
			wp_die( esc_html__( 'You are not allowed to change these pages.', 'bandhan-community' ), '', [ 'response' => 403 ] );
		}

		foreach ( array_keys( self::problem_pages() ) as $option ) {
			self::create_page( $option );
		}

		wp_safe_redirect( add_query_arg( [ 'page' => 'bndc-settings', 'tab' => 'pages', 'pages-created' => '1' ], admin_url( 'admin.php' ) ) );
		exit;
	}
}
