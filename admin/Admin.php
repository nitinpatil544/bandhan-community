<?php
/**
 * Admin — registers the Bandhan Community admin menus and settings pages.
 *
 * @package BuddyCommunity
 */

declare( strict_types=1 );

namespace BuddyCommunity\Admin;

use BuddyCommunity\Core\Options;
use BuddyCommunity\Core\DemoData\DemoDataManager;
use BuddyCommunity\Core\PageManager;

class Admin {

	public function __construct( private readonly Options $options ) {}

	public function register(): void {
		add_action( 'admin_menu',            [ $this, 'register_menus' ] );
		add_action( 'admin_init',            [ $this, 'register_settings' ] );
		// Process settings-page form posts on admin_init (before any output) so
		// the redirect doesn't trigger "headers already sent" warnings.
		add_action( 'admin_init',            [ $this, 'handle_settings_forms' ] );
		// Legacy per-module sidebar tabs (e.g. ?tab=forum, ?tab=pin-posts) now
		// live as module panels under the Modules tab — redirect old URLs.
		add_action( 'admin_init',            [ $this, 'maybe_redirect_legacy_tab' ] );
		add_action( 'admin_notices',         [ $this, 'show_welcome_notice' ] );
		add_action( 'wp_ajax_bc_dismiss_welcome', [ $this, 'ajax_dismiss_welcome' ] );
		// Keep Bandhan Community admin screens clean: hide notices that other
		// plugins and themes (e.g. theme "recommended plugins" prompts) inject.
		add_action( 'admin_head', [ $this, 'hide_foreign_admin_notices' ], 1 );

		// Plugins-page row links. This is also the only lasting way back to the
		// setup wizard: the welcome notice that points at it is a one-hour
		// transient, so without this the wizard becomes unreachable an hour
		// after activation.
		add_filter( 'plugin_action_links_' . plugin_basename( BC_PLUGIN_FILE ), [ $this, 'plugin_action_links' ] );
	}

	/**
	 * Add Settings and Setup links to the plugin's row on the Plugins screen.
	 *
	 * @param string[] $links Existing action links.
	 * @return string[]
	 */
	public function plugin_action_links( $links ): array {
		$links = is_array( $links ) ? $links : [];

		$mine = [
			sprintf(
				'<a href="%s">%s</a>',
				esc_url( admin_url( 'admin.php?page=bc-settings' ) ),
				esc_html__( 'Settings', 'bandhan-community' )
			),
			sprintf(
				'<a href="%s">%s</a>',
				esc_url( admin_url( 'admin.php?page=' . \BuddyCommunity\Setup\SetupWizard::PAGE ) ),
				esc_html__( 'Setup', 'bandhan-community' )
			),
		];

		return array_merge( $mine, $links );
	}

	// -------------------------------------------------------------------------
	// Settings-page form handling (runs on admin_init, before any output)
	// -------------------------------------------------------------------------

	/**
	 * Process the Bandhan Community settings-page form submissions. Handled here on
	 * admin_init so the wp_redirect() runs before WordPress sends page output —
	 * otherwise "headers already sent" warnings appear.
	 */
	public function handle_settings_forms(): void {
		if ( empty( $_POST ) || ! current_user_can( 'manage_options' ) ) {
			return;
		}

		// Module enable/disable toggles.
		if ( isset( $_POST['bc_save_modules'] ) && check_admin_referer( 'bc_save_modules' ) ) {
			$enabled = array_map( 'sanitize_key', (array) wp_unslash( $_POST['bc_modules'] ?? [] ) ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- each id is passed through sanitize_key().
			update_option( 'bc_disabled_modules', bc_modules_disabled_from_request( $enabled ) );
			$this->redirect_settings( 'modules', 'settings-updated' );
		}

		// Community menus (Settings → Menus). Capability is already checked at
		// the top of this method; the nonce ties the request to this form.
		if ( isset( $_POST['bc_save_nav_menu'] ) && check_admin_referer( 'bc_save_nav_menu' ) ) {
			$errors = [];

			// wp_unslash once, then NavMenu::sanitize() treats every field as
			// untrusted — labels, URLs, icons, visibility and section keys are
			// each validated there, not here.
			$input = isset( $_POST['bc_nav'] ) && is_array( $_POST['bc_nav'] )
				? wp_unslash( $_POST['bc_nav'] ) // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- sanitized field-by-field in NavMenu::sanitize().
				: [];

			$clean = \BuddyCommunity\Core\NavMenu::sanitize( $input, \BuddyCommunity\Core\Dashboard::sections(), $errors );
			\BuddyCommunity\Core\NavMenu::save( $clean );

			// Problems are shown once on the next load. A transient keyed to
			// the user, not a query arg: messages in a URL are forgeable text
			// rendered on an admin page.
			if ( $errors ) {
				set_transient( 'bc_nav_menu_errors_' . get_current_user_id(), array_values( array_unique( $errors ) ), MINUTE_IN_SECONDS );
			}

			$this->redirect_settings( 'menus', 'settings-updated' );
		}

		if ( isset( $_POST['bc_reset_nav_menu'] ) && check_admin_referer( 'bc_save_nav_menu' ) ) {
			\BuddyCommunity\Core\NavMenu::reset();
			$this->redirect_settings( 'menus', 'settings-updated' );
		}

		// Auto-create community pages — catalogue (including any Pro modules'
		// own pages) comes from bc_community_pages(), the single source of
		// truth shared with the "Save page assignments" handler below and
		// the Pages tab view.
		if ( isset( $_POST['bc_create_pages'] ) && check_admin_referer( 'bc_create_pages' ) ) {
			foreach ( bc_community_pages() as $option => $page_data ) {
				// Not set, trashed or deleted — a page that exists is left alone.
				if ( ! PageManager::needs_page( PageManager::page_state( (int) get_option( $option ) ) ) ) {
					continue;
				}
				$this->create_community_page( $option, $page_data );
			}
			$this->redirect_settings( 'pages', 'pages-created' );
		}

		// Save page assignments. The same form also carries a per-row "Create"
		// button (name="bc_create_single_page") for a module whose page hasn't
		// been created yet, so that's checked first — it deliberately reuses
		// this form's own nonce ('bc_page_assignments') rather than a second
		// one, since a nested <form> per row isn't valid inside this table.
		if ( isset( $_POST['bc_create_single_page'] ) && check_admin_referer( 'bc_page_assignments' ) ) {
			$option = sanitize_key( wp_unslash( $_POST['bc_create_single_page'] ) );
			$pages  = bc_community_pages();
			if ( isset( $pages[ $option ] ) && PageManager::needs_page( PageManager::page_state( (int) get_option( $option ) ) ) ) {
				$this->create_community_page( $option, $pages[ $option ] );
			}
			$this->redirect_settings( 'pages', 'pages-created' );
		}

		if ( isset( $_POST['bc_save_page_assignments'] ) && check_admin_referer( 'bc_page_assignments' ) ) {
			$flag = 'settings-updated';

			// Bandhan Community's own pages. Only rows that were actually
			// submitted are touched, and every value goes through
			// PageManager::set_page_id(), which accepts 0 or a page that is
			// not in the trash — nothing else.
			foreach ( array_keys( bc_community_pages() ) as $opt ) {
				if ( ! isset( $_POST[ $opt ] ) ) {
					continue;
				}

				$new = absint( $_POST[ $opt ] );

				if ( $new !== (int) get_option( $opt ) && ! PageManager::set_page_id( $opt, $new ) ) {
					$flag = 'pages-invalid';
				}
			}

			// Other plugins' pages from the shared contract (BuddyLearn's
			// dashboard, …). Written only through the owner's own callbacks,
			// after the capability that page declared.
			$foreign_pages   = isset( $_POST['wbcom_pages'] ) && is_array( $_POST['wbcom_pages'] ) ? wp_unslash( $_POST['wbcom_pages'] ) : [];
			$foreign_layouts = isset( $_POST['wbcom_layouts'] ) && is_array( $_POST['wbcom_layouts'] ) ? wp_unslash( $_POST['wbcom_layouts'] ) : [];

			foreach ( PageManager::foreign_pages() as $id => $entry ) {
				$can = current_user_can( (string) $entry['capability'] );

				if ( ! empty( $entry['layouts'] ) && array_key_exists( $id, $foreign_layouts ) ) {
					$layout = sanitize_key( (string) $foreign_layouts[ $id ] );

					if ( (string) call_user_func( $entry['get_layout_callback'] ) !== $layout
						&& ( ! $can || ! call_user_func( $entry['set_layout_callback'], $layout ) ) ) {
						$flag = 'pages-invalid';
					}
				}

				if ( array_key_exists( $id, $foreign_pages ) ) {
					$new = absint( $foreign_pages[ $id ] );

					if ( absint( call_user_func( $entry['get_callback'] ) ) !== $new
						&& ( ! $can || ! call_user_func( $entry['set_callback'], $new ) ) ) {
						$flag = 'pages-invalid';
					}
				}
			}

			$this->redirect_settings( 'pages', $flag );
		}

		// Demo data — install / reinstall.
		if ( isset( $_POST['bc_install_demo_data'] ) && check_admin_referer( 'bc_install_demo_data' ) ) {
			$force      = ! empty( $_POST['bc_demo_force'] );
			$categories = array_map( 'sanitize_key', (array) ( $_POST['bc_demo_categories'] ?? [] ) );
			$result     = ( new DemoDataManager() )->install( $categories, $force );
			if ( is_wp_error( $result ) ) {
				set_transient( 'bc_demo_data_error', $result->get_error_message(), MINUTE_IN_SECONDS );
			}
			$this->redirect_settings( 'demo-data', is_wp_error( $result ) ? 'demo-data-error' : 'demo-data-installed' );
		}

		// Demo data — remove.
		if ( isset( $_POST['bc_uninstall_demo_data'] ) && check_admin_referer( 'bc_uninstall_demo_data' ) ) {
			( new DemoDataManager() )->uninstall();
			$this->redirect_settings( 'demo-data', 'demo-data-removed' );
		}
	}

	/**
	 * 302 old per-module settings-tab URLs (?tab=forum, ?tab=pin-posts, …) to
	 * their new module panel under the Modules tab, so bookmarks and deep
	 * links keep working after the settings reorganisation.
	 */
	public function maybe_redirect_legacy_tab(): void {
		if ( ! isset( $_GET['page'], $_GET['tab'] ) || 'bc-settings' !== $_GET['page'] ) {
			return;
		}

		/**
		 * Filter the legacy settings-tab → module-panel alias map. Modules that
		 * previously registered their own sidebar tab add their old tab key
		 * here (e.g. 'forum' => 'forum', 'pin-posts' => 'pin_posts').
		 *
		 * @since 1.15.0
		 * @param array<string,string> $aliases old tab key => module id.
		 */
		$aliases = (array) apply_filters( 'bc_settings_legacy_tab_aliases', [ 'forum' => 'forum' ] );

		$tab = sanitize_key( wp_unslash( $_GET['tab'] ) );
		if ( ! isset( $aliases[ $tab ] ) || ! isset( bc_module_settings_panels()[ $aliases[ $tab ] ] ) ) {
			return;
		}

		wp_safe_redirect( bc_module_settings_url( $aliases[ $tab ] ) );
		exit;
	}

	private function redirect_settings( string $tab, string $flag ): void {
		wp_safe_redirect( add_query_arg(
			[ 'page' => 'bc-settings', 'tab' => $tab, $flag => '1' ],
			admin_url( 'admin.php' )
		) );
		exit;
	}

	/**
	 * Create one community page and store its ID in the given option.
	 * Shared by the bulk "Create all pages automatically" action and the
	 * per-row "Create" button, so both stay in sync with a single insert.
	 *
	 * @param array{title:string,shortcode:string,slug?:string} $page_data
	 *        Optional 'slug' overrides the auto-generated-from-title slug —
	 *        e.g. Forum uses 'forums' so the page lands on /forums/ instead
	 *        of the title-derived /forum/.
	 * @return int The new page ID, or 0 on failure.
	 */
	private function create_community_page( string $option, array $page_data ): int {
		// One create path for the whole plugin: PageManager restores a
		// trashed page instead of making a duplicate. $page_data is kept in
		// the signature for callers; the definition is read from
		// bc_community_pages() by option name, which is where it came from.
		unset( $page_data );

		$page_id = PageManager::create_page( $option );

		return is_wp_error( $page_id ) ? 0 : (int) $page_id;
	}

	// -------------------------------------------------------------------------
	// Menu
	// -------------------------------------------------------------------------

	public function register_menus(): void {
		add_menu_page(
			__( 'Bandhan Community', 'bandhan-community' ),
			__( 'Bandhan Community', 'bandhan-community' ),
			'manage_options',
			'buddycommunity',
			[ $this, 'render_dashboard' ],
			'dashicons-groups',
			30
		);

		add_submenu_page(
			'buddycommunity',
			__( 'Dashboard', 'bandhan-community' ),
			__( 'Dashboard', 'bandhan-community' ),
			'manage_options',
			'buddycommunity',
			[ $this, 'render_dashboard' ]
		);

		add_submenu_page(
			'buddycommunity',
			__( 'Settings', 'bandhan-community' ),
			__( 'Settings', 'bandhan-community' ),
			'manage_options',
			'bc-settings',
			[ $this, 'render_settings' ]
		);

		add_submenu_page(
			'buddycommunity',
			__( 'Members', 'bandhan-community' ),
			__( 'Members', 'bandhan-community' ),
			'manage_options',
			'bc-members',
			[ $this, 'render_members' ]
		);

		// Pending-report count badge on the Moderation menu.
		$pending = ( new \BuddyCommunity\Modules\Moderation\ModerationRepository() )->count_pending_reports();
		$badge   = $pending > 0 ? sprintf( ' <span class="awaiting-mod">%d</span>', (int) $pending ) : '';

		add_submenu_page(
			'buddycommunity',
			__( 'Moderation', 'bandhan-community' ),
			__( 'Moderation', 'bandhan-community' ) . $badge,
			'manage_options',
			'bc-reports',
			[ $this, 'render_reports' ]
		);
	}

	// -------------------------------------------------------------------------
	// Settings registration — one group per tab so saving one tab never clears another
	// -------------------------------------------------------------------------

	public function register_settings(): void {

		// ── Feed ─────────────────────────────────────────────────────────────
		register_setting( 'bc_settings_feed', 'bc_feed_posts_per_page', [ 'type' => 'integer', 'default' => 20, 'sanitize_callback' => 'absint' ] );
		register_setting( 'bc_settings_feed', 'bc_max_post_length',     [ 'type' => 'integer', 'default' => 5000, 'sanitize_callback' => 'absint' ] );
		register_setting( 'bc_settings_feed', 'bc_feed_poll_interval',  [ 'type' => 'integer', 'default' => 20,        'sanitize_callback' => [ $this, 'sanitize_poll_interval' ] ] );
		register_setting( 'bc_settings_feed', 'bc_feed_pagination',     [ 'type' => 'string',  'default' => 'infinite', 'sanitize_callback' => [ $this, 'sanitize_feed_pagination' ] ] );
		register_setting( 'bc_settings_feed', 'bc_rich_text_enabled', [ 'type' => 'boolean', 'default' => true,       'sanitize_callback' => [ $this, 'sanitize_bool' ] ] );
		register_setting( 'bc_settings_feed', 'bc_feed_filter_tabs',   [ 'type' => 'boolean', 'default' => true,       'sanitize_callback' => [ $this, 'sanitize_bool' ] ] );
		register_setting( 'bc_settings_feed', 'bc_feed_tab_following', [ 'type' => 'boolean', 'default' => true,       'sanitize_callback' => [ $this, 'sanitize_bool' ] ] );
		register_setting( 'bc_settings_feed', 'bc_feed_tab_trending',  [ 'type' => 'boolean', 'default' => true,       'sanitize_callback' => [ $this, 'sanitize_bool' ] ] );
		register_setting( 'bc_settings_feed', 'bc_feed_tab_media',     [ 'type' => 'boolean', 'default' => true,       'sanitize_callback' => [ $this, 'sanitize_bool' ] ] );
		register_setting( 'bc_settings_feed', 'bc_composer_toolbar_style', [ 'type' => 'string', 'default' => 'icon', 'sanitize_callback' => [ $this, 'sanitize_toolbar_style' ] ] );
		register_setting( 'bc_settings_feed', 'bc_wp_post_activity_enabled', [ 'type' => 'boolean', 'default' => true, 'sanitize_callback' => [ $this, 'sanitize_bool' ] ] );

		add_settings_section( 'bc_section_feed', '', '__return_empty_string', 'bc-settings-feed' );
		add_settings_field( 'bc_feed_posts_per_page', __( 'Posts per page',          'bandhan-community' ), [ $this, 'field_posts_per_page' ],   'bc-settings-feed', 'bc_section_feed' );
		add_settings_field( 'bc_max_post_length',     __( 'Max post length',         'bandhan-community' ), [ $this, 'field_max_post_length' ],  'bc-settings-feed', 'bc_section_feed' );
		add_settings_field( 'bc_feed_poll_interval',  __( 'New-post check interval', 'bandhan-community' ), [ $this, 'field_poll_interval' ],    'bc-settings-feed', 'bc_section_feed' );
		add_settings_field( 'bc_feed_pagination',     __( 'Feed pagination',         'bandhan-community' ), [ $this, 'field_feed_pagination' ],  'bc-settings-feed', 'bc_section_feed' );
		add_settings_field( 'bc_rich_text_enabled',   __( 'Text formatting',         'bandhan-community' ), [ $this, 'field_rich_text' ],        'bc-settings-feed', 'bc_section_feed' );
		add_settings_field( 'bc_feed_filter_tabs',    __( 'Feed filter tabs',        'bandhan-community' ), [ $this, 'field_feed_filter_tabs' ], 'bc-settings-feed', 'bc_section_feed' );
		add_settings_field( 'bc_composer_toolbar_style', __( 'Composer toolbar buttons', 'bandhan-community' ), [ $this, 'field_composer_toolbar_style' ], 'bc-settings-feed', 'bc_section_feed' );
		add_settings_field( 'bc_wp_post_activity_enabled', __( 'WordPress posts in feed', 'bandhan-community' ), [ $this, 'field_wp_post_activity_enabled' ], 'bc-settings-feed', 'bc_section_feed' );

		// ── Users & Groups ────────────────────────────────────────────────────
		register_setting( 'bc_settings_users_groups', 'bc_allow_registration',   [ 'type' => 'boolean', 'default' => true,    'sanitize_callback' => [ $this, 'sanitize_bool' ] ] );
		register_setting( 'bc_settings_users_groups', 'bc_auth_login_wall',      [ 'type' => 'boolean', 'default' => true,    'sanitize_callback' => [ $this, 'sanitize_bool' ] ] );
		register_setting( 'bc_settings_users_groups', 'bc_auth_require_approval', [ 'type' => 'boolean', 'default' => true,    'sanitize_callback' => [ $this, 'sanitize_bool' ] ] );
		register_setting( 'bc_settings_users_groups', 'bc_auth_override_wp_login', [ 'type' => 'boolean', 'default' => false, 'sanitize_callback' => [ $this, 'sanitize_bool' ] ] );
		register_setting( 'bc_settings_users_groups', 'bc_2fa_enabled_feature', [ 'type' => 'boolean', 'default' => true,  'sanitize_callback' => [ $this, 'sanitize_bool' ] ] );
		register_setting( 'bc_settings_users_groups', 'bc_2fa_require',         [ 'type' => 'string',  'default' => 'off', 'sanitize_callback' => [ $this, 'sanitize_2fa_require' ] ] );
		register_setting( 'bc_settings_users_groups', 'bc_profile_bio_limit',    [ 'type' => 'integer', 'default' => 200, 'sanitize_callback' => 'absint' ] );
		register_setting( 'bc_settings_users_groups', 'bc_avatar_max_size_kb',   [ 'type' => 'integer', 'default' => 2048, 'sanitize_callback' => 'absint' ] );
		register_setting( 'bc_settings_users_groups', 'bc_avatar_fallback',     [ 'type' => 'string',  'default' => 'local', 'sanitize_callback' => [ $this, 'sanitize_avatar_fallback' ] ] );
		register_setting( 'bc_settings_users_groups', 'bc_default_privacy',      [ 'type' => 'string',  'default' => 'public', 'sanitize_callback' => [ $this, 'sanitize_default_privacy' ] ] );
		register_setting( 'bc_settings_users_groups', 'bc_enable_follow',        [ 'type' => 'boolean', 'default' => true,    'sanitize_callback' => [ $this, 'sanitize_bool' ] ] );
		register_setting( 'bc_settings_users_groups', 'bc_show_member_types',    [ 'type' => 'boolean', 'default' => true,    'sanitize_callback' => [ $this, 'sanitize_bool' ] ] );
		register_setting( 'bc_settings_users_groups', 'bc_member_type_filter',  [ 'type' => 'boolean', 'default' => true,    'sanitize_callback' => [ $this, 'sanitize_bool' ] ] );

		// Legal notice on the registration form. The form already told people
		// they were agreeing to "the site terms" but linked to nothing, so
		// these give that sentence a destination and, optionally, real consent.
		register_setting( 'bc_settings_users_groups', 'bc_legal_show',        [ 'type' => 'boolean', 'default' => true,  'sanitize_callback' => [ $this, 'sanitize_bool' ] ] );
		register_setting( 'bc_settings_users_groups', 'bc_legal_require',     [ 'type' => 'boolean', 'default' => false, 'sanitize_callback' => [ $this, 'sanitize_bool' ] ] );
		register_setting( 'bc_settings_users_groups', 'bc_legal_terms_page',  [ 'type' => 'integer', 'default' => 0,     'sanitize_callback' => 'absint' ] );
		register_setting( 'bc_settings_users_groups', 'bc_legal_terms_url',   [ 'type' => 'string',  'default' => '',    'sanitize_callback' => [ $this, 'sanitize_legal_url' ] ] );
		register_setting( 'bc_settings_users_groups', 'bc_legal_privacy_page', [ 'type' => 'integer', 'default' => 0,    'sanitize_callback' => 'absint' ] );

		add_settings_section( 'bc_section_users',  '', '__return_empty_string', 'bc-settings-users-groups' );

		add_settings_field( 'bc_allow_registration',   __( 'Allow registration',         'bandhan-community' ), [ $this, 'field_allow_registration' ],   'bc-settings-users-groups', 'bc_section_users' );
		add_settings_field( 'bc_auth_login_wall',      __( 'Login wall',                 'bandhan-community' ), [ $this, 'field_login_wall' ],          'bc-settings-users-groups', 'bc_section_users' );
		add_settings_field( 'bc_auth_require_approval', __( 'Approve new members',       'bandhan-community' ), [ $this, 'field_require_approval' ],     'bc-settings-users-groups', 'bc_section_users' );
		add_settings_field( 'bc_auth_override_wp_login', __( 'Community login pages',     'bandhan-community' ), [ $this, 'field_override_wp_login' ],    'bc-settings-users-groups', 'bc_section_users' );
		add_settings_field( 'bc_2fa_enabled_feature',    __( 'Two-factor authentication', 'bandhan-community' ), [ $this, 'field_2fa' ],                  'bc-settings-users-groups', 'bc_section_users' );
		add_settings_field( 'bc_profile_bio_limit',    __( 'Bio character limit',         'bandhan-community' ), [ $this, 'field_profile_bio_limit' ],    'bc-settings-users-groups', 'bc_section_users' );
		add_settings_field( 'bc_avatar_max_size_kb',   __( 'Avatar max size',             'bandhan-community' ), [ $this, 'field_avatar_max_size' ],       'bc-settings-users-groups', 'bc_section_users' );
		add_settings_field( 'bc_avatar_fallback',      __( 'Default profile photo',       'bandhan-community' ), [ $this, 'field_avatar_fallback' ],       'bc-settings-users-groups', 'bc_section_users' );
		add_settings_field( 'bc_default_privacy',      __( 'Default profile visibility',  'bandhan-community' ), [ $this, 'field_default_privacy' ],      'bc-settings-users-groups', 'bc_section_users' );
		add_settings_field( 'bc_enable_follow',        __( 'Follow / Following',          'bandhan-community' ), [ $this, 'field_enable_follow' ],       'bc-settings-users-groups', 'bc_section_users' );
		add_settings_field( 'bc_show_member_types',    __( 'Show member type badges',     'bandhan-community' ), [ $this, 'field_show_member_types' ],    'bc-settings-users-groups', 'bc_section_users' );
		add_settings_field( 'bc_member_type_filter',   __( 'Member type filter',          'bandhan-community' ), [ $this, 'field_member_type_filter' ],   'bc-settings-users-groups', 'bc_section_users' );
		add_settings_field( 'bc_legal_show',           __( 'Terms on registration',       'bandhan-community' ), [ $this, 'field_legal' ],                 'bc-settings-users-groups', 'bc_section_users' );

		// ── Module panel: Groups ──────────────────────────────────────────────
		// Relocated from the Users & Groups tab (option names unchanged, so
		// stored values carry over) — Settings → Modules → Groups ⚙.
		register_setting( 'bc_settings_module_groups', 'bc_free_group_limit',     [ 'type' => 'integer', 'default' => 0, 'sanitize_callback' => 'absint' ] );
		register_setting( 'bc_settings_module_groups', 'bc_group_max_members',    [ 'type' => 'integer', 'default' => 0, 'sanitize_callback' => 'absint' ] );
		register_setting( 'bc_settings_module_groups', 'bc_allow_private_groups', [ 'type' => 'boolean', 'default' => true, 'sanitize_callback' => [ $this, 'sanitize_bool' ] ] );
		register_setting( 'bc_settings_module_groups', 'bc_show_group_types',     [ 'type' => 'boolean', 'default' => true, 'sanitize_callback' => [ $this, 'sanitize_bool' ] ] );
		register_setting( 'bc_settings_module_groups', 'bc_group_type_filter',    [ 'type' => 'boolean', 'default' => true, 'sanitize_callback' => [ $this, 'sanitize_bool' ] ] );

		add_settings_section( 'bc_section_module_groups', '', '__return_empty_string', 'bc-settings-module-groups' );
		add_settings_field( 'bc_free_group_limit',     __( 'Group limit per member (0 = unlimited)',        'bandhan-community' ), [ $this, 'field_free_group_limit' ],     'bc-settings-module-groups', 'bc_section_module_groups' );
		add_settings_field( 'bc_group_max_members',    __( 'Max members per group',   'bandhan-community' ), [ $this, 'field_group_max_members' ],    'bc-settings-module-groups', 'bc_section_module_groups' );
		add_settings_field( 'bc_allow_private_groups', __( 'Private & hidden groups', 'bandhan-community' ), [ $this, 'field_allow_private_groups' ], 'bc-settings-module-groups', 'bc_section_module_groups' );
		add_settings_field( 'bc_show_group_types',     __( 'Show group type badges',  'bandhan-community' ), [ $this, 'field_show_group_types' ],     'bc-settings-module-groups', 'bc_section_module_groups' );
		add_settings_field( 'bc_group_type_filter',    __( 'Group type filter',       'bandhan-community' ), [ $this, 'field_group_type_filter' ],    'bc-settings-module-groups', 'bc_section_module_groups' );

		// ── Module panel: Forum (free options; Pro adds its own section) ─────
		register_setting( 'bc_settings_module_forum', 'bc_forum_topics_per_page', [ 'type' => 'integer', 'default' => 20, 'sanitize_callback' => [ $this, 'sanitize_topics_per_page' ] ] );

		add_settings_section( 'bc_section_module_forum', '', '__return_empty_string', 'bc-settings-module-forum' );
		add_settings_field( 'bc_forum_topics_per_page', __( 'Topics per page', 'bandhan-community' ), [ $this, 'field_forum_topics_per_page' ], 'bc-settings-module-forum', 'bc_section_module_forum' );

		// ── Module panel: Messages ────────────────────────────────────────────
		register_setting( 'bc_settings_module_messaging', 'bc_messages_who_can_message', [ 'type' => 'string', 'default' => 'everyone', 'sanitize_callback' => [ $this, 'sanitize_who_can_message' ] ] );

		add_settings_section( 'bc_section_module_messaging', '', '__return_empty_string', 'bc-settings-module-messaging' );
		add_settings_field( 'bc_messages_who_can_message', __( 'Who can start a conversation', 'bandhan-community' ), [ $this, 'field_who_can_message' ], 'bc-settings-module-messaging', 'bc_section_module_messaging' );

		// ── Module panel: Media ───────────────────────────────────────────────
		// Defaults mirror MediaModule::MAX_SIZES so behaviour is unchanged
		// until an admin explicitly lowers/raises a limit.
		register_setting( 'bc_settings_module_media', 'bc_media_max_image_mb',    [ 'type' => 'integer', 'default' => 8,   'sanitize_callback' => [ $this, 'sanitize_media_mb' ] ] );
		register_setting( 'bc_settings_module_media', 'bc_media_max_video_mb',    [ 'type' => 'integer', 'default' => 100, 'sanitize_callback' => [ $this, 'sanitize_media_mb' ] ] );
		register_setting( 'bc_settings_module_media', 'bc_media_max_document_mb', [ 'type' => 'integer', 'default' => 10,  'sanitize_callback' => [ $this, 'sanitize_media_mb' ] ] );

		add_settings_section( 'bc_section_module_media', '', '__return_empty_string', 'bc-settings-module-media' );
		add_settings_field( 'bc_media_max_image_mb',    __( 'Max image size',            'bandhan-community' ), [ $this, 'field_media_max_image' ],    'bc-settings-module-media', 'bc_section_module_media' );
		add_settings_field( 'bc_media_max_video_mb',    __( 'Max video size',            'bandhan-community' ), [ $this, 'field_media_max_video' ],    'bc-settings-module-media', 'bc_section_module_media' );
		add_settings_field( 'bc_media_max_document_mb', __( 'Max document size (Pro)',   'bandhan-community' ), [ $this, 'field_media_max_document' ], 'bc-settings-module-media', 'bc_section_module_media' );

		// ── Module panel: Birthdays ───────────────────────────────────────────
		register_setting( 'bc_settings_module_birthdays', 'bc_birthdays_upcoming_days', [ 'type' => 'integer', 'default' => 7, 'sanitize_callback' => [ $this, 'sanitize_birthday_days' ] ] );
		register_setting( 'bc_settings_module_birthdays', 'bc_birthdays_widget_limit',  [ 'type' => 'integer', 'default' => 6, 'sanitize_callback' => [ $this, 'sanitize_birthday_limit' ] ] );

		add_settings_section( 'bc_section_module_birthdays', '', '__return_empty_string', 'bc-settings-module-birthdays' );
		add_settings_field( 'bc_birthdays_upcoming_days', __( 'Upcoming window', 'bandhan-community' ), [ $this, 'field_birthdays_upcoming_days' ], 'bc-settings-module-birthdays', 'bc_section_module_birthdays' );
		add_settings_field( 'bc_birthdays_widget_limit',  __( 'Widget size',     'bandhan-community' ), [ $this, 'field_birthdays_widget_limit' ],  'bc-settings-module-birthdays', 'bc_section_module_birthdays' );

		// ── Module panel: Reshare ─────────────────────────────────────────────
		register_setting( 'bc_settings_module_reshare', 'bc_reshare_notify_author', [ 'type' => 'boolean', 'default' => true, 'sanitize_callback' => [ $this, 'sanitize_bool' ] ] );

		add_settings_section( 'bc_section_module_reshare', '', '__return_empty_string', 'bc-settings-module-reshare' );
		add_settings_field( 'bc_reshare_notify_author', __( 'Author notification', 'bandhan-community' ), [ $this, 'field_reshare_notify_author' ], 'bc-settings-module-reshare', 'bc_section_module_reshare' );

		// ── Search ───────────────────────────────────────────────────────────
		register_setting( 'bc_settings_search', 'bc_search_enable_members', [ 'type' => 'boolean', 'default' => true, 'sanitize_callback' => [ $this, 'sanitize_bool' ] ] );
		register_setting( 'bc_settings_search', 'bc_search_enable_groups',  [ 'type' => 'boolean', 'default' => true, 'sanitize_callback' => [ $this, 'sanitize_bool' ] ] );
		register_setting( 'bc_settings_search', 'bc_search_enable_forum',   [ 'type' => 'boolean', 'default' => true, 'sanitize_callback' => [ $this, 'sanitize_bool' ] ] );
		register_setting( 'bc_settings_search', 'bc_search_enable_feed',    [ 'type' => 'boolean', 'default' => true, 'sanitize_callback' => [ $this, 'sanitize_bool' ] ] );
		register_setting( 'bc_settings_search', 'bc_search_results_per_type', [ 'type' => 'integer', 'default' => 10, 'sanitize_callback' => 'absint' ] );

		add_settings_section( 'bc_section_search', '', '__return_empty_string', 'bc-settings-search' );
		add_settings_field( 'bc_search_enable_members',    __( 'Members',           'bandhan-community' ), [ $this, 'field_search_enable_members' ],    'bc-settings-search', 'bc_section_search' );
		add_settings_field( 'bc_search_enable_groups',     __( 'Groups',            'bandhan-community' ), [ $this, 'field_search_enable_groups' ],      'bc-settings-search', 'bc_section_search' );
		add_settings_field( 'bc_search_enable_forum',      __( 'Forum topics',      'bandhan-community' ), [ $this, 'field_search_enable_forum' ],       'bc-settings-search', 'bc_section_search' );
		add_settings_field( 'bc_search_enable_feed',       __( 'Feed posts',        'bandhan-community' ), [ $this, 'field_search_enable_feed' ],        'bc-settings-search', 'bc_section_search' );
		add_settings_field( 'bc_search_results_per_type',  __( 'Results per section', 'bandhan-community' ), [ $this, 'field_search_results_per_type' ], 'bc-settings-search', 'bc_section_search' );
		add_settings_field( 'bc_search_events_pro',        __( 'Events',            'bandhan-community' ), [ $this, 'field_search_events_pro' ],         'bc-settings-search', 'bc_section_search' );

		// ── Moderation ────────────────────────────────────────────────────────
		register_setting( 'bc_settings_moderation', 'bc_profanity_filter_enabled', [ 'type' => 'boolean', 'default' => true, 'sanitize_callback' => [ $this, 'sanitize_bool' ] ] );

		add_settings_section( 'bc_section_moderation', '', '__return_empty_string', 'bc-settings-moderation' );
		add_settings_field( 'bc_profanity_filter_enabled', __( 'Profanity filter', 'bandhan-community' ), [ $this, 'field_profanity_filter' ], 'bc-settings-moderation', 'bc_section_moderation' );

		// Notifications
		register_setting( 'bc_settings_notifications', 'bc_email_notifications',  [ 'type' => 'boolean', 'default' => true, 'sanitize_callback' => [ $this, 'sanitize_bool' ] ] );
		register_setting( 'bc_settings_notifications', 'bc_notification_sound',   [ 'type' => 'boolean', 'default' => true, 'sanitize_callback' => [ $this, 'sanitize_bool' ] ] );
		register_setting( 'bc_settings_notifications', 'bc_sound_member_control', [ 'type' => 'boolean', 'default' => true, 'sanitize_callback' => [ $this, 'sanitize_bool' ] ] );
		register_setting( 'bc_settings_notifications', 'bc_notif_live',          [ 'type' => 'boolean', 'default' => true, 'sanitize_callback' => [ $this, 'sanitize_bool' ] ] );
		register_setting( 'bc_settings_notifications', 'bc_notif_live_interval', [ 'type' => 'integer', 'default' => 10,   'sanitize_callback' => [ $this, 'sanitize_live_interval' ] ] );
		register_setting( 'bc_settings_notifications', 'bc_notif_toast_categories', [ 'type' => 'array', 'default' => null, 'sanitize_callback' => [ $this, 'sanitize_toast_categories' ] ] );

		add_settings_section( 'bc_section_notifications', '', '__return_empty_string', 'bc-settings-notifications' );
		add_settings_field( 'bc_email_notifications',  __( 'Email notifications', 'bandhan-community' ), [ $this, 'field_email_notifications' ],  'bc-settings-notifications', 'bc_section_notifications' );
		add_settings_field( 'bc_notification_sound',   __( 'Notification sound',  'bandhan-community' ), [ $this, 'field_notification_sound' ],    'bc-settings-notifications', 'bc_section_notifications' );
		add_settings_field( 'bc_notif_live',           __( 'Live updates',        'bandhan-community' ), [ $this, 'field_notif_live' ],           'bc-settings-notifications', 'bc_section_notifications' );
		add_settings_field( 'bc_notif_toast_categories', __( 'Pop-up notifications', 'bandhan-community' ), [ $this, 'field_toast_categories' ], 'bc-settings-notifications', 'bc_section_notifications' );
		add_settings_field( 'bc_sound_member_control', __( 'Member sound control','bandhan-community' ), [ $this, 'field_sound_member_control' ],  'bc-settings-notifications', 'bc_section_notifications' );

		// Email branding — shown on the same tab, in its own section. Applies to
		// every email the plugin sends, not only notification email.
		register_setting( 'bc_settings_notifications', 'bc_email_logo_url',    [ 'type' => 'string', 'default' => '',        'sanitize_callback' => 'esc_url_raw' ] );
		register_setting( 'bc_settings_notifications', 'bc_email_accent',      [ 'type' => 'string', 'default' => '#7C3AED', 'sanitize_callback' => [ $this, 'sanitize_hex' ] ] );
		register_setting( 'bc_settings_notifications', 'bc_email_footer_text', [ 'type' => 'string', 'default' => '',        'sanitize_callback' => 'sanitize_text_field' ] );

		add_settings_section( 'bc_section_email_branding', '', '__return_empty_string', 'bc-settings-notifications' );
		add_settings_field( 'bc_email_logo_url',    __( 'Logo',        'bandhan-community' ), [ $this, 'field_email_logo' ],        'bc-settings-notifications', 'bc_section_email_branding' );
		add_settings_field( 'bc_email_accent',      __( 'Accent colour','bandhan-community' ), [ $this, 'field_email_accent' ],      'bc-settings-notifications', 'bc_section_email_branding' );
		add_settings_field( 'bc_email_footer_text', __( 'Footer text', 'bandhan-community' ), [ $this, 'field_email_footer_text' ], 'bc-settings-notifications', 'bc_section_email_branding' );

		// ── Appearance ────────────────────────────────────────────────────────
		register_setting( 'bc_settings_appearance', 'bc_brand_color', [ 'type' => 'string', 'default' => '#4F46E5', 'sanitize_callback' => [ $this, 'sanitize_hex' ] ] );
		register_setting( 'bc_settings_appearance', 'bc_theme_mode',  [ 'type' => 'string', 'default' => 'device', 'sanitize_callback' => [ $this, 'sanitize_theme_mode' ] ] );
		register_setting( 'bc_settings_appearance', 'bc_show_theme_toggle', [ 'type' => 'boolean', 'default' => true, 'sanitize_callback' => [ $this, 'sanitize_bool' ] ] );
		register_setting( 'bc_settings_appearance', 'bc_dashboard_full_width', [ 'type' => 'boolean', 'default' => false, 'sanitize_callback' => [ $this, 'sanitize_bool' ] ] );
		register_setting( 'bc_settings_appearance', 'bc_enable_gamification', [ 'type' => 'boolean', 'default' => true, 'sanitize_callback' => [ $this, 'sanitize_bool' ] ] );
		register_setting( 'bc_settings_appearance', 'bc_dashboard_banner_enabled', [ 'type' => 'boolean', 'default' => true, 'sanitize_callback' => [ $this, 'sanitize_bool' ] ] );
		register_setting( 'bc_settings_appearance', 'bc_dashboard_banner_text',    [ 'type' => 'string',  'default' => '',   'sanitize_callback' => 'sanitize_text_field' ] );
		register_setting( 'bc_settings_appearance', 'bc_logo_light',  [ 'type' => 'integer', 'default' => 0, 'sanitize_callback' => [ $this, 'sanitize_logo_attachment' ] ] );
		register_setting( 'bc_settings_appearance', 'bc_logo_dark',   [ 'type' => 'integer', 'default' => 0, 'sanitize_callback' => [ $this, 'sanitize_logo_attachment' ] ] );
		register_setting( 'bc_settings_appearance', 'bc_logo_mobile', [ 'type' => 'integer', 'default' => 0, 'sanitize_callback' => [ $this, 'sanitize_logo_attachment' ] ] );

		add_settings_section( 'bc_section_appearance', '', '__return_empty_string', 'bc-settings-appearance' );
		add_settings_field( 'bc_brand_color', __( 'Brand color', 'bandhan-community' ), [ $this, 'field_brand_color' ], 'bc-settings-appearance', 'bc_section_appearance' );
		add_settings_field( 'bc_theme_mode',  __( 'Color mode',  'bandhan-community' ), [ $this, 'field_theme_mode' ],  'bc-settings-appearance', 'bc_section_appearance' );
		add_settings_field( 'bc_show_theme_toggle', __( 'Theme switcher', 'bandhan-community' ), [ $this, 'field_show_theme_toggle' ], 'bc-settings-appearance', 'bc_section_appearance' );
		add_settings_field( 'bc_dashboard_full_width', __( 'Container width', 'bandhan-community' ), [ $this, 'field_dashboard_full_width' ], 'bc-settings-appearance', 'bc_section_appearance' );
		add_settings_field( 'bc_logo_light',  __( 'Logo — Light mode', 'bandhan-community' ), [ $this, 'field_logo_light' ],  'bc-settings-appearance', 'bc_section_appearance' );
		add_settings_field( 'bc_logo_dark',   __( 'Logo — Dark mode',  'bandhan-community' ), [ $this, 'field_logo_dark' ],   'bc-settings-appearance', 'bc_section_appearance' );
		add_settings_field( 'bc_logo_mobile', __( 'Logo — Mobile',     'bandhan-community' ), [ $this, 'field_logo_mobile' ], 'bc-settings-appearance', 'bc_section_appearance' );
		add_settings_field( 'bc_enable_gamification', __( 'Gamification', 'bandhan-community' ), [ $this, 'field_enable_gamification' ], 'bc-settings-appearance', 'bc_section_appearance' );
		add_settings_field( 'bc_dashboard_banner_enabled', __( 'Welcome banner', 'bandhan-community' ), [ $this, 'field_dashboard_banner_enabled' ], 'bc-settings-appearance', 'bc_section_appearance' );
		add_settings_field( 'bc_dashboard_banner_text',    __( 'Banner text',    'bandhan-community' ), [ $this, 'field_dashboard_banner_text' ],    'bc-settings-appearance', 'bc_section_appearance' );

		// ── Footer ────────────────────────────────────────────────────────────
		// Community footer + copyright bar (FooterModule). The two JSON list
		// options (links/social) are only ever written through their dedicated
		// sanitizers below, which decode → validate each row → re-encode, so
		// nothing unvalidated is ever stored.
		register_setting( 'bc_settings_footer', 'bc_footer_enabled',         [ 'type' => 'boolean', 'default' => false, 'sanitize_callback' => [ $this, 'sanitize_bool' ] ] );
		register_setting( 'bc_settings_footer', 'bc_footer_copyright',       [ 'type' => 'string',  'default' => '',    'sanitize_callback' => 'sanitize_text_field' ] );
		register_setting( 'bc_settings_footer', 'bc_footer_links',           [ 'type' => 'string',  'default' => '',    'sanitize_callback' => [ $this, 'sanitize_footer_links' ] ] );
		register_setting( 'bc_settings_footer', 'bc_footer_social',          [ 'type' => 'string',  'default' => '',    'sanitize_callback' => [ $this, 'sanitize_footer_social' ] ] );
		register_setting( 'bc_settings_footer', 'bc_footer_contact_email',   [ 'type' => 'string',  'default' => '',    'sanitize_callback' => 'sanitize_email' ] );
		register_setting( 'bc_settings_footer', 'bc_footer_contact_phone',   [ 'type' => 'string',  'default' => '',    'sanitize_callback' => 'sanitize_text_field' ] );
		register_setting( 'bc_settings_footer', 'bc_footer_contact_address', [ 'type' => 'string',  'default' => '',    'sanitize_callback' => 'sanitize_text_field' ] );

		add_settings_section( 'bc_section_footer', '', '__return_empty_string', 'bc-settings-footer' );
		add_settings_field( 'bc_footer_enabled',         __( 'Community footer', 'bandhan-community' ), [ $this, 'field_footer_enabled' ],         'bc-settings-footer', 'bc_section_footer' );
		add_settings_field( 'bc_footer_copyright',       __( 'Copyright text',   'bandhan-community' ), [ $this, 'field_footer_copyright' ],       'bc-settings-footer', 'bc_section_footer' );
		add_settings_field( 'bc_footer_links',           __( 'Footer links',     'bandhan-community' ), [ $this, 'field_footer_links' ],           'bc-settings-footer', 'bc_section_footer' );
		add_settings_field( 'bc_footer_social',          __( 'Social links',     'bandhan-community' ), [ $this, 'field_footer_social' ],          'bc-settings-footer', 'bc_section_footer' );
		add_settings_field( 'bc_footer_contact_email',   __( 'Contact email',    'bandhan-community' ), [ $this, 'field_footer_contact_email' ],   'bc-settings-footer', 'bc_section_footer' );
		add_settings_field( 'bc_footer_contact_phone',   __( 'Contact phone',    'bandhan-community' ), [ $this, 'field_footer_contact_phone' ],   'bc-settings-footer', 'bc_section_footer' );
		add_settings_field( 'bc_footer_contact_address', __( 'Address',          'bandhan-community' ), [ $this, 'field_footer_contact_address' ], 'bc-settings-footer', 'bc_section_footer' );

		// ── Advanced ──────────────────────────────────────────────────────────
		register_setting( 'bc_settings_advanced', 'bc_remove_data_on_uninstall', [ 'type' => 'boolean', 'default' => false, 'sanitize_callback' => [ $this, 'sanitize_bool' ] ] );

		add_settings_section( 'bc_section_advanced', '', '__return_empty_string', 'bc-settings-advanced' );
		add_settings_field( 'bc_remove_data_on_uninstall', __( 'Remove data on uninstall', 'bandhan-community' ), [ $this, 'field_remove_data' ], 'bc-settings-advanced', 'bc_section_advanced' );
	}

	// -------------------------------------------------------------------------
	// Sanitize helpers
	// -------------------------------------------------------------------------

	/**
	 * Sanitize the default profile visibility option.
	 *
	 * @param mixed $value Raw value.
	 */
	public function sanitize_default_privacy( mixed $value ): string {
		$value = sanitize_key( (string) $value );
		return in_array( $value, [ 'public', 'members', 'friends', 'private' ], true ) ? $value : 'public';
	}

	/**
	 * Sanitize a boolean option coming from a checkbox (absent = false).
	 *
	 * @param mixed $value Raw value.
	 */
	public function sanitize_bool( mixed $value ): bool {
		return (bool) $value;
	}

	/**
	 * Sanitize a hex colour, falling back to the brand default.
	 */
	public function sanitize_hex( mixed $value ): string {
		$color = sanitize_hex_color( is_string( $value ) ? $value : '' );
		return $color ?: '#4F46E5';
	}

	/**
	 * Sanitize the colour-mode option (light | dark | device).
	 */
	public function sanitize_theme_mode( mixed $value ): string {
		$value = is_string( $value ) ? $value : '';
		return in_array( $value, [ 'light', 'dark', 'device' ], true ) ? $value : 'device';
	}

	/**
	 * Sanitize the footer custom-links JSON ({label, url} rows). Decodes,
	 * validates each row (non-empty label, valid http/https URL), re-encodes.
	 * Any malformed input collapses to '' (empty list) — never stored raw.
	 */
	public function sanitize_footer_links( mixed $value ): string {
		$decoded = json_decode( is_string( $value ) ? $value : '', true );
		if ( ! is_array( $decoded ) ) {
			return '';
		}

		$rows = [];
		foreach ( $decoded as $row ) {
			if ( ! is_array( $row ) ) {
				continue;
			}
			$label = sanitize_text_field( is_scalar( $row['label'] ?? null ) ? (string) $row['label'] : '' );
			$url   = esc_url_raw( is_scalar( $row['url'] ?? null ) ? (string) $row['url'] : '', [ 'http', 'https' ] );
			if ( '' === $label || '' === $url ) {
				continue;
			}
			$rows[] = [ 'label' => $label, 'url' => $url ];
		}

		return $rows ? (string) wp_json_encode( $rows ) : '';
	}

	/**
	 * Sanitize the footer social-links JSON ({platform, url} rows). Platform
	 * must be in FooterModule's whitelist; URL must be http/https. Same
	 * decode → validate → re-encode contract as sanitize_footer_links().
	 */
	public function sanitize_footer_social( mixed $value ): string {
		$decoded = json_decode( is_string( $value ) ? $value : '', true );
		if ( ! is_array( $decoded ) ) {
			return '';
		}

		$platforms = \BuddyCommunity\Modules\Footer\FooterModule::get_platforms();

		$rows = [];
		foreach ( $decoded as $row ) {
			if ( ! is_array( $row ) ) {
				continue;
			}
			$platform = is_scalar( $row['platform'] ?? null ) ? (string) $row['platform'] : '';
			$url      = esc_url_raw( is_scalar( $row['url'] ?? null ) ? (string) $row['url'] : '', [ 'http', 'https' ] );
			if ( '' === $url || ! isset( $platforms[ $platform ] ) ) {
				continue;
			}
			$rows[] = [ 'platform' => $platform, 'url' => $url ];
		}

		return $rows ? (string) wp_json_encode( $rows ) : '';
	}

	/**
	 * Sanitize a community-logo attachment ID (Light/Dark/Mobile). Anything
	 * that isn't a valid image attachment id is stored as 0 (not set), which
	 * makes the front end fall back to the WordPress custom logo / site title.
	 */
	public function sanitize_logo_attachment( mixed $value ): int {
		$id = absint( $value );
		return ( $id && wp_attachment_is_image( $id ) ) ? $id : 0;
	}

	/**
	 * Sanitize forum topics-per-page: 5–100.
	 */
	public function sanitize_topics_per_page( mixed $value ): int {
		return max( 5, min( 100, (int) $value ) );
	}

	/**
	 * Sanitize the messaging permission option (everyone | friends).
	 */
	public function sanitize_who_can_message( mixed $value ): string {
		$value = is_string( $value ) ? $value : '';
		return in_array( $value, [ 'everyone', 'friends' ], true ) ? $value : 'everyone';
	}

	/**
	 * Sanitize a media size limit in megabytes: 1–512 MB.
	 */
	public function sanitize_media_mb( mixed $value ): int {
		return max( 1, min( 512, (int) $value ) );
	}

	/**
	 * Sanitize the birthdays upcoming window: 1–30 days.
	 */
	public function sanitize_birthday_days( mixed $value ): int {
		return max( 1, min( 30, (int) $value ) );
	}

	/**
	 * Sanitize the birthdays widget entry limit: 1–20.
	 */
	public function sanitize_birthday_limit( mixed $value ): int {
		return max( 1, min( 20, (int) $value ) );
	}

	// -------------------------------------------------------------------------
	// Settings field renderers — module panels (free modules)
	// -------------------------------------------------------------------------

	public function field_forum_topics_per_page(): void {
		$value = (int) get_option( 'bc_forum_topics_per_page', 20 );
		echo '<input type="number" name="bc_forum_topics_per_page" value="' . esc_attr( $value ) . '" min="5" max="100" class="small-text"> ';
		echo '<p class="description">' . esc_html__( 'Number of topics shown per page in forum topic lists.', 'bandhan-community' ) . '</p>';
	}

	public function field_who_can_message(): void {
		$value = (string) get_option( 'bc_messages_who_can_message', 'everyone' );
		?>
		<select name="bc_messages_who_can_message">
			<option value="everyone" <?php selected( $value, 'everyone' ); ?>><?php esc_html_e( 'Any member', 'bandhan-community' ); ?></option>
			<option value="friends"  <?php selected( $value, 'friends' ); ?>><?php esc_html_e( 'Friends only', 'bandhan-community' ); ?></option>
		</select>
		<p class="description"><?php esc_html_e( 'Who a member is allowed to send a direct message to. "Friends only" requires the Friends module; replies inside an existing conversation are always allowed.', 'bandhan-community' ); ?></p>
		<?php
	}

	private function render_media_mb_field( string $option, int $default, string $description ): void {
		$value = (int) get_option( $option, $default );
		echo '<input type="number" name="' . esc_attr( $option ) . '" value="' . esc_attr( $value ) . '" min="1" max="512" class="small-text"> MB';
		echo '<p class="description">' . esc_html( $description ) . '</p>';
	}

	public function field_media_max_image(): void {
		$this->render_media_mb_field( 'bc_media_max_image_mb', 8, __( 'Maximum file size for photo uploads (GIF uploads are capped at the smaller of this and 5 MB).', 'bandhan-community' ) );
	}

	public function field_media_max_video(): void {
		$this->render_media_mb_field( 'bc_media_max_video_mb', 100, __( 'Maximum file size for video uploads. Your server upload limit still applies.', 'bandhan-community' ) );
	}

	public function field_media_max_document(): void {
		$this->render_media_mb_field( 'bc_media_max_document_mb', 10, __( 'Maximum file size for document attachments (PDF/Office). Document attachments themselves require Pro.', 'bandhan-community' ) );
	}

	public function field_birthdays_upcoming_days(): void {
		$value = (int) get_option( 'bc_birthdays_upcoming_days', 7 );
		echo '<input type="number" name="bc_birthdays_upcoming_days" value="' . esc_attr( $value ) . '" min="1" max="30" class="small-text"> ';
		echo esc_html__( 'days', 'bandhan-community' );
		echo '<p class="description">' . esc_html__( 'How far ahead the "Upcoming" list in the birthdays widget looks.', 'bandhan-community' ) . '</p>';
	}

	public function field_birthdays_widget_limit(): void {
		$value = (int) get_option( 'bc_birthdays_widget_limit', 6 );
		echo '<input type="number" name="bc_birthdays_widget_limit" value="' . esc_attr( $value ) . '" min="1" max="20" class="small-text"> ';
		echo '<p class="description">' . esc_html__( 'Maximum number of members listed in each of the "Today" and "Upcoming" sections.', 'bandhan-community' ) . '</p>';
	}

	public function field_reshare_notify_author(): void {
		$value = $this->options->get_bool( 'reshare_notify_author', true );
		echo '<fieldset><label>';
		echo '<input type="hidden" name="bc_reshare_notify_author" value="0">';
		echo '<input type="checkbox" name="bc_reshare_notify_author" value="1" ' . checked( $value, true, false ) . '> ';
		echo esc_html__( 'Notify the original author when someone reshares their post', 'bandhan-community' );
		echo '</label></fieldset>';
	}

	// -------------------------------------------------------------------------
	// Settings field renderers — Appearance
	// -------------------------------------------------------------------------

	public function field_brand_color(): void {
		$value = strtoupper( $this->options->get_string( 'brand_color', '#4F46E5' ) );
		?>
		<div style="display:flex;align-items:center;gap:8px">
			<input type="color"
			       id="bc_brand_color_swatch"
			       value="<?php echo esc_attr( $value ); ?>"
			       style="width:48px;height:34px;padding:2px;border:1px solid #ccc;border-radius:6px;cursor:pointer;flex-shrink:0"
			       oninput="var t=document.getElementById('bc_brand_color_text');t.value=this.value.toUpperCase();">
			<input type="text"
			       id="bc_brand_color_text"
			       name="bc_brand_color"
			       value="<?php echo esc_attr( $value ); ?>"
			       maxlength="7"
			       class="regular-text"
			       style="max-width:110px;font-family:monospace;text-transform:uppercase;letter-spacing:.04em"
			       placeholder="#4F46E5"
			       oninput="var v=this.value.trim();if(/^#[0-9A-Fa-f]{6}$/.test(v)){document.getElementById('bc_brand_color_swatch').value=v;this.style.borderColor='';}else{this.style.borderColor=v.length>1?'#d63638':'';}">
		</div>
		<p class="description" style="margin-top:6px"><?php esc_html_e( 'Primary accent colour used across the community (buttons, links, highlights). Light and dark shades are derived automatically.', 'bandhan-community' ); ?></p>
		<?php
	}

	public function field_theme_mode(): void {
		$value = $this->options->get_string( 'theme_mode', 'device' );
		?>
		<select name="bc_theme_mode">
			<option value="device" <?php selected( $value, 'device' ); ?>><?php esc_html_e( 'Device — follow the visitor’s browser/OS setting', 'bandhan-community' ); ?></option>
			<option value="light"  <?php selected( $value, 'light' ); ?>><?php esc_html_e( 'Light', 'bandhan-community' ); ?></option>
			<option value="dark"   <?php selected( $value, 'dark' ); ?>><?php esc_html_e( 'Dark', 'bandhan-community' ); ?></option>
		</select>
		<p class="description"><?php esc_html_e( 'Default colour mode. Visitors can still switch using the floating toggle; their choice is remembered.', 'bandhan-community' ); ?></p>
		<?php
	}

	public function field_show_theme_toggle(): void {
		$value = $this->options->get_bool( 'show_theme_toggle', true );
		echo '<fieldset><label>';
		echo '<input type="hidden" name="bc_show_theme_toggle" value="0">';
		echo '<input type="checkbox" name="bc_show_theme_toggle" value="1" ' . checked( $value, true, false ) . '> ';
		echo esc_html__( 'Let members switch between light and dark mode themselves', 'bandhan-community' );
		echo '</label></fieldset>';
		echo '<p class="description">' . esc_html__( 'Shown as an icon in the header on desktop, and as an "Appearance" row in the account menu on mobile. Turning this off still applies the default colour mode above — it just removes the switcher.', 'bandhan-community' ) . '</p>';
	}

	public function field_dashboard_full_width(): void {
		// Defaults off: a boxed layout sits inside the theme's own content
		// column, so the community looks like part of the site out of the box.
		// Breaking out full-width is the deliberate choice, not the assumed one.
		$value = $this->options->get_bool( 'dashboard_full_width', false );
		echo '<fieldset><label>';
		echo '<input type="hidden" name="bc_dashboard_full_width" value="0">';
		echo '<input type="checkbox" name="bc_dashboard_full_width" value="1" ' . checked( $value, true, false ) . '> ';
		echo esc_html__( 'Stretch the community app edge-to-edge across the browser window', 'bandhan-community' );
		echo '</label></fieldset>';
		echo '<p class="description">' . esc_html__( 'On: the app breaks out of your theme\'s normal content column and fills the full browser width. Off: it stays boxed within a maximum width, centred like a regular page (default).', 'bandhan-community' ) . '</p>';
	}

	public function field_logo_light(): void {
		$this->render_logo_field(
			'bc_logo_light',
			__( 'Shown in the dashboard header when the community is in light mode. Falls back to the WordPress custom logo (Appearance → Customize → Site Identity), then the site title, if not set.', 'bandhan-community' )
		);
	}

	public function field_logo_dark(): void {
		$this->render_logo_field(
			'bc_logo_dark',
			__( 'Shown in the dashboard header when the community is in dark mode. Falls back to the light-mode logo above, then the WordPress custom logo, then the site title, if not set.', 'bandhan-community' )
		);
	}

	public function field_logo_mobile(): void {
		$this->render_logo_field(
			'bc_logo_mobile',
			__( 'Shown instead of the logo above on narrow screens (e.g. a compact mark instead of a full wordmark). Optional — falls back to the light/dark logo if not set.', 'bandhan-community' )
		);
	}

	/**
	 * Render a single logo-upload field: preview + WP media-library picker.
	 * Shared by the Light/Dark/Mobile logo fields above.
	 *
	 * @param string $option_key  Option name, e.g. 'bc_logo_light'.
	 * @param string $description Help text printed under the field.
	 */
	private function render_logo_field( string $option_key, string $description ): void {
		$attachment_id = (int) get_option( $option_key, 0 );
		$image_url     = $attachment_id ? wp_get_attachment_image_url( $attachment_id, 'medium' ) : false;

		// The media picker script is shared by all three fields but only
		// needs printing once per page load.
		static $bc_logo_script_printed = false;
		if ( ! $bc_logo_script_printed ) {
			wp_enqueue_media();
			$bc_logo_script_printed = true;
			$this->print_logo_picker_script();
		}
		?>
		<div class="bc-logo-field" data-option="<?php echo esc_attr( $option_key ); ?>">
			<div class="bc-logo-field__preview" style="margin-bottom:8px;min-height:40px;display:flex;align-items:center">
				<?php if ( $image_url ) : ?>
					<img src="<?php echo esc_url( $image_url ); ?>" alt="" style="max-height:40px;max-width:200px;display:block;object-fit:contain">
				<?php else : ?>
					<span class="description"><?php esc_html_e( 'No logo set — falls back automatically.', 'bandhan-community' ); ?></span>
				<?php endif; ?>
			</div>
			<input type="hidden" name="<?php echo esc_attr( $option_key ); ?>" value="<?php echo esc_attr( $attachment_id ); ?>">
			<button type="button" class="button bc-logo-field__select"><?php esc_html_e( 'Select image', 'bandhan-community' ); ?></button>
			<button type="button" class="button bc-logo-field__remove" <?php echo $attachment_id ? '' : 'style="display:none"'; ?>><?php esc_html_e( 'Remove', 'bandhan-community' ); ?></button>
		</div>
		<p class="description" style="margin-top:6px"><?php echo esc_html( $description ); ?></p>
		<?php
	}

	/**
	 * Inline media-picker script for the logo fields above. Uses event
	 * delegation on .bc-logo-field so one listener handles Light/Dark/Mobile.
	 */
	private function print_logo_picker_script(): void {
		?>
		<?php bc_inline_start(); ?>
		(function () {
			var noLogoText = <?php echo wp_json_encode( __( 'No logo set — falls back automatically.', 'bandhan-community' ) ); ?>;
			document.addEventListener('click', function (e) {
				var selectBtn = e.target.closest('.bc-logo-field__select');
				var removeBtn = e.target.closest('.bc-logo-field__remove');

				if (selectBtn) {
					e.preventDefault();
					var field = selectBtn.closest('.bc-logo-field');
					var frame = wp.media({
						title: <?php echo wp_json_encode( __( 'Select logo image', 'bandhan-community' ) ); ?>,
						multiple: false,
						library: { type: 'image' }
					});
					frame.on('select', function () {
						var att = frame.state().get('selection').first().toJSON();
						field.querySelector('input[type=hidden]').value = att.id;
						field.querySelector('.bc-logo-field__preview').innerHTML =
							'<img src="' + att.url + '" alt="" style="max-height:40px;max-width:200px;display:block;object-fit:contain">';
						field.querySelector('.bc-logo-field__remove').style.display = '';
					});
					frame.open();
				} else if (removeBtn) {
					e.preventDefault();
					var field2 = removeBtn.closest('.bc-logo-field');
					field2.querySelector('input[type=hidden]').value = '0';
					field2.querySelector('.bc-logo-field__preview').innerHTML = '<span class="description"></span>';
					field2.querySelector('.bc-logo-field__preview span').textContent = noLogoText;
					removeBtn.style.display = 'none';
				}
			});
		})();
		<?php bc_inline_end( 'script' ); ?>
		<?php
	}

	/**
	 * Render the "Gamification" show/hide toggle.
	 */
	public function field_enable_gamification(): void {
		$value = $this->options->get_bool( 'enable_gamification', true );
		echo '<fieldset><label>';
		echo '<input type="hidden" name="bc_enable_gamification" value="0">';
		echo '<input type="checkbox" name="bc_enable_gamification" value="1" ' . checked( $value, true, false ) . '> ';
		echo esc_html__( 'Show gamification on the site (points, levels, badges, and the leaderboard). When off, the [bc_leaderboard], [bc_my_points], and [bc_my_badges] outputs and the profile badges are hidden.', 'bandhan-community' );
		echo '</label></fieldset>';
	}

	/**
	 * Render the "Welcome banner" show/hide toggle.
	 */
	public function field_dashboard_banner_enabled(): void {
		$value = $this->options->get_bool( 'dashboard_banner_enabled', true );
		echo '<fieldset><label>';
		echo '<input type="hidden" name="bc_dashboard_banner_enabled" value="0">';
		echo '<input type="checkbox" name="bc_dashboard_banner_enabled" value="1" ' . checked( $value, true, false ) . '> ';
		echo esc_html__( 'Show the welcome banner at the top of the community sidebar', 'bandhan-community' );
		echo '</label></fieldset>';
	}

	/**
	 * Render the dashboard welcome banner text field.
	 */
	public function field_dashboard_banner_text(): void {
		$value   = $this->options->get_string( 'dashboard_banner_text', '' );
		$default = sprintf(
			/* translators: %s: site name */
			__( 'Welcome to the %s community', 'bandhan-community' ),
			get_bloginfo( 'name' )
		);
		echo '<input type="text" name="bc_dashboard_banner_text" value="' . esc_attr( $value ) . '" class="regular-text" placeholder="' . esc_attr( $default ) . '">';
		echo '<p class="description">' . sprintf(
			/* translators: %s: the default banner text */
			esc_html__( 'Custom text for the welcome banner. Leave empty to use the default: “%s”.', 'bandhan-community' ),
			esc_html( $default )
		) . '</p>';
	}

	// -------------------------------------------------------------------------
	// Settings field renderers — Footer
	// -------------------------------------------------------------------------

	public function field_footer_enabled(): void {
		$value = $this->options->get_bool( 'footer_enabled', false );
		echo '<fieldset><label class="bc-check">';
		echo '<input type="hidden" name="bc_footer_enabled" value="0">';
		echo '<input type="checkbox" name="bc_footer_enabled" value="1" ' . checked( $value, true, false ) . '> ';
		echo '<span>' . esc_html__( 'Show a footer bar at the bottom of every community page', 'bandhan-community' ) . '</span></label>';
		echo '<p class="description">' . esc_html__( 'Appears on the feed, groups, members, messages, and profile pages — in both standalone and embedded modes.', 'bandhan-community' ) . '</p>';
		echo '</fieldset>';
	}

	public function field_footer_copyright(): void {
		$value   = $this->options->get_string( 'footer_copyright', '' );
		$default = sprintf(
			/* translators: 1: current year, 2: site name */
			__( '© %1$s %2$s. All rights reserved.', 'bandhan-community' ),
			gmdate( 'Y' ),
			get_bloginfo( 'name' )
		);
		echo '<input type="text" name="bc_footer_copyright" value="' . esc_attr( $value ) . '" class="regular-text" placeholder="' . esc_attr( $default ) . '">';
		echo '<p class="description">' . sprintf(
			/* translators: 1: the {year} placeholder literal, 2: the default copyright line */
			esc_html__( 'Use %1$s to always show the current year. Leave empty for the default: “%2$s”.', 'bandhan-community' ),
			'<code>{year}</code>',
			esc_html( $default )
		) . '</p>';
	}

	/**
	 * Repeater field for custom footer links ({label, url} rows). Rows are
	 * edited in plain inputs; a tiny inline script serialises them into the
	 * hidden bc_footer_links input as JSON on form submit. The JSON is then
	 * validated server-side by sanitize_footer_links() — the JS is a
	 * convenience, not a trust boundary.
	 */
	public function field_footer_links(): void {
		$rows = json_decode( $this->options->get_string( 'footer_links', '' ), true );
		$rows = is_array( $rows ) ? $rows : [];
		$this->render_footer_repeater( 'links', $rows );
		echo '<p class="description">' . esc_html__( 'Custom links shown in the footer, e.g. Privacy Policy, Terms, About.', 'bandhan-community' ) . '</p>';
	}

	/**
	 * Repeater field for social links ({platform, url} rows). Same
	 * serialise-to-hidden-JSON mechanism as field_footer_links().
	 */
	public function field_footer_social(): void {
		$rows = json_decode( $this->options->get_string( 'footer_social', '' ), true );
		$rows = is_array( $rows ) ? $rows : [];
		$this->render_footer_repeater( 'social', $rows );
		echo '<p class="description">' . esc_html__( 'Social profiles shown as icons in the footer.', 'bandhan-community' ) . '</p>';
	}

	public function field_footer_contact_email(): void {
		$value = $this->options->get_string( 'footer_contact_email', '' );
		echo '<input type="email" name="bc_footer_contact_email" value="' . esc_attr( $value ) . '" class="regular-text" placeholder="hello@example.com">';
	}

	public function field_footer_contact_phone(): void {
		$value = $this->options->get_string( 'footer_contact_phone', '' );
		echo '<input type="text" name="bc_footer_contact_phone" value="' . esc_attr( $value ) . '" class="regular-text" placeholder="+1 555 000 0000">';
	}

	public function field_footer_contact_address(): void {
		$value = $this->options->get_string( 'footer_contact_address', '' );
		echo '<input type="text" name="bc_footer_contact_address" value="' . esc_attr( $value ) . '" class="regular-text" placeholder="' . esc_attr__( 'City, Country', 'bandhan-community' ) . '">';
	}

	/**
	 * Shared renderer for the two footer repeaters. $kind is 'links'
	 * (label + url inputs) or 'social' (platform select + url input).
	 *
	 * @param string                          $kind 'links' | 'social'.
	 * @param array<int,array<string,string>> $rows Current rows.
	 */
	private function render_footer_repeater( string $kind, array $rows ): void {
		$is_social = ( 'social' === $kind );
		$platforms = \BuddyCommunity\Modules\Footer\FooterModule::get_platforms();

		echo '<div class="bc-footer-repeater" data-bc-repeater="' . esc_attr( $kind ) . '">';
		echo '<input type="hidden" name="bc_footer_' . esc_attr( $kind ) . '" value="' . esc_attr( $rows ? (string) wp_json_encode( $rows ) : '' ) . '">';
		echo '<div class="bc-footer-repeater__rows">';

		foreach ( $rows as $row ) {
			$this->render_footer_repeater_row( $kind, $row, $platforms );
		}

		echo '</div>';
		echo '<button type="button" class="button bc-footer-repeater__add">' . esc_html(
			$is_social ? __( '+ Add social link', 'bandhan-community' ) : __( '+ Add link', 'bandhan-community' )
		) . '</button>';

		// Row template for the "+ Add" button (cloned by JS).
		echo '<template class="bc-footer-repeater__tpl">';
		$this->render_footer_repeater_row( $kind, [], $platforms );
		echo '</template>';
		echo '</div>';
	}

	/**
	 * One repeater row: [platform select | label input] + url input + remove.
	 *
	 * @param string                              $kind      'links' | 'social'.
	 * @param array<string,string>                $row       Row values (empty for the template).
	 * @param array<string,array{label:string}>   $platforms Platform catalogue.
	 */
	private function render_footer_repeater_row( string $kind, array $row, array $platforms ): void {
		echo '<div class="bc-footer-repeater__row" style="display:flex;gap:8px;margin-bottom:8px;align-items:center;">';

		if ( 'social' === $kind ) {
			echo '<select data-bc-field="platform">';
			foreach ( $platforms as $key => $meta ) {
				echo '<option value="' . esc_attr( $key ) . '" ' . selected( $row['platform'] ?? '', $key, false ) . '>' . esc_html( $meta['label'] ) . '</option>';
			}
			echo '</select>';
		} else {
			echo '<input type="text" data-bc-field="label" value="' . esc_attr( $row['label'] ?? '' ) . '" placeholder="' . esc_attr__( 'Label', 'bandhan-community' ) . '" style="width:160px;">';
		}

		echo '<input type="url" data-bc-field="url" value="' . esc_attr( $row['url'] ?? '' ) . '" placeholder="https://" class="regular-text" style="flex:1;">';
		echo '<button type="button" class="button bc-footer-repeater__remove" aria-label="' . esc_attr__( 'Remove', 'bandhan-community' ) . '">&times;</button>';
		echo '</div>';
	}

	// -------------------------------------------------------------------------
	// Settings field renderers — Feed
	// -------------------------------------------------------------------------

	public function field_posts_per_page(): void {
		$value = $this->options->get_int( 'feed_posts_per_page', 20 );
		echo '<input type="number" name="bc_feed_posts_per_page" value="' . esc_attr( $value ) . '" min="5" max="100" class="small-text"> ';
		echo '<p class="description">' . esc_html__( 'Number of posts loaded per page in the community feed.', 'bandhan-community' ) . '</p>';
	}

	public function field_max_post_length(): void {
		$value = $this->options->get_int( 'max_post_length', 5000 );
		echo '<input type="number" name="bc_max_post_length" value="' . esc_attr( $value ) . '" min="100" max="50000" class="small-text"> ';
		echo '<p class="description">' . esc_html__( 'Maximum number of characters allowed in a post.', 'bandhan-community' ) . '</p>';
	}

	public function field_poll_interval(): void {
		$value = $this->options->get_int( 'feed_poll_interval', 20 );
		echo '<input type="number" name="bc_feed_poll_interval" value="' . esc_attr( $value ) . '" min="0" max="600" step="5" class="small-text"> ';
		echo esc_html__( 'seconds', 'bandhan-community' );
		echo '<p class="description">' . esc_html__( 'How often the feed checks for new posts and shows the "Show new posts" banner. Set to 0 to disable automatic checking.', 'bandhan-community' ) . '</p>';
	}

	public function field_feed_pagination(): void {
		$value = $this->options->get_string( 'feed_pagination', 'infinite' );
		?>
		<select name="bc_feed_pagination">
			<option value="infinite" <?php selected( $value, 'infinite' ); ?>><?php esc_html_e( 'Infinite scroll — load automatically while scrolling', 'bandhan-community' ); ?></option>
			<option value="button"   <?php selected( $value, 'button' ); ?>><?php esc_html_e( '"Load more" button — load only when clicked', 'bandhan-community' ); ?></option>
		</select>
		<p class="description"><?php esc_html_e( 'Applies to the community feed, member profiles, group feeds, and the Members and Groups directories.', 'bandhan-community' ); ?></p>
		<?php
	}

	public function field_rich_text(): void {
		$value = $this->options->get_bool( 'rich_text_enabled', true );
		echo '<fieldset><label class="bc-check">';
		echo '<input type="hidden" name="bc_rich_text_enabled" value="0">';
		echo '<input type="checkbox" name="bc_rich_text_enabled" value="1" ' . checked( $value, true, false ) . '> ';
		echo '<span>' . esc_html__( 'Allow bold, italic, code, and strikethrough in posts', 'bandhan-community' ) . '</span></label>';
		echo '<p class="description">' . esc_html__( 'Adds a formatting toolbar to the post composer. Members can also type markers directly: **bold**, *italic*, `code`, ~~strikethrough~~.', 'bandhan-community' ) . '</p>';
		echo '</fieldset>';
	}

	public function field_feed_filter_tabs(): void {
		$enabled = $this->options->get_bool( 'feed_filter_tabs', true );
		$tabs    = [
			'following' => [ 'label' => __( 'Following', 'bandhan-community' ), 'on' => $this->options->get_bool( 'feed_tab_following', true ) ],
			'trending'  => [ 'label' => __( 'Trending', 'bandhan-community' ),  'on' => $this->options->get_bool( 'feed_tab_trending', true ) ],
			'media'     => [ 'label' => __( 'Media', 'bandhan-community' ),     'on' => $this->options->get_bool( 'feed_tab_media', true ) ],
		];

		echo '<fieldset class="bc-check-stack">';
		echo '<label class="bc-check"><input type="hidden" name="bc_feed_filter_tabs" value="0">';
		echo '<input type="checkbox" name="bc_feed_filter_tabs" value="1" ' . checked( $enabled, true, false ) . '> ';
		echo '<span>' . esc_html__( 'Show filter tabs above the community feed', 'bandhan-community' ) . '</span></label>';

		echo '<p class="description">' . esc_html__( 'Tabs to show — "All" is always visible:', 'bandhan-community' ) . '</p>';
		echo '<div class="bc-check-group">';
		foreach ( $tabs as $key => $tab ) {
			echo '<label class="bc-check bc-check--pill"><input type="hidden" name="bc_feed_tab_' . esc_attr( $key ) . '" value="0">';
			echo '<input type="checkbox" name="bc_feed_tab_' . esc_attr( $key ) . '" value="1" ' . checked( $tab['on'], true, false ) . '> ';
			echo '<span>' . esc_html( $tab['label'] ) . '</span></label>';
		}
		echo '</div>';
		echo '</fieldset>';
	}

	public function field_wp_post_activity_enabled(): void {
		$value = $this->options->get_bool( 'wp_post_activity_enabled', true );
		echo '<fieldset><label class="bc-check">';
		echo '<input type="hidden" name="bc_wp_post_activity_enabled" value="0">';
		echo '<input type="checkbox" name="bc_wp_post_activity_enabled" value="1" ' . checked( $value, true, false ) . '> ';
		echo '<span>' . esc_html__( 'Announce new WordPress posts in the community feed', 'bandhan-community' ) . '</span></label>';
		echo '<p class="description">' . esc_html__( 'When a blog post (post_type "post") is published, add a card for it to everyone\'s feed. Password-protected posts are never included. Applies only to the default "post" type unless a developer extends it with the bc_wp_post_sync_post_types filter.', 'bandhan-community' ) . '</p>';
		echo '</fieldset>';
	}

	/**
	 * Sanitize the poll interval: 0 (disabled) to 600 seconds.
	 */
	public function sanitize_poll_interval( $value ): int {
		return max( 0, min( 600, (int) $value ) );
	}

	/**
	 * Sanitize the composer toolbar button style (icon | icon_text).
	 */
	public function sanitize_toolbar_style( mixed $value ): string {
		$value = is_string( $value ) ? $value : '';
		return in_array( $value, [ 'icon', 'icon_text' ], true ) ? $value : 'icon';
	}

	public function field_composer_toolbar_style(): void {
		$value = $this->sanitize_toolbar_style( get_option( 'bc_composer_toolbar_style', 'icon' ) );
		?>
		<select name="bc_composer_toolbar_style">
			<option value="icon"      <?php selected( $value, 'icon' ); ?>><?php esc_html_e( 'Icon only — label appears on hover (default)', 'bandhan-community' ); ?></option>
			<option value="icon_text" <?php selected( $value, 'icon_text' ); ?>><?php esc_html_e( 'Icon + text — labels always visible', 'bandhan-community' ); ?></option>
		</select>
		<p class="description"><?php esc_html_e( 'How the attachment buttons (Photo, Poll, GIF, Emoji, …) in the post composer are displayed. Applies to the feed, profile, and group composers.', 'bandhan-community' ); ?></p>
		<?php
	}

	/**
	 * Sanitize the pagination mode against the allowed list.
	 */
	public function sanitize_feed_pagination( $value ): string {
		return in_array( $value, [ 'infinite', 'button' ], true ) ? (string) $value : 'infinite';
	}

	// -------------------------------------------------------------------------
	// Settings field renderers — Users
	// -------------------------------------------------------------------------

	public function field_allow_registration(): void {
		$value = $this->options->get_bool( 'allow_registration', true );
		echo '<fieldset><label>';
		echo '<input type="hidden" name="bc_allow_registration" value="0">';
		echo '<input type="checkbox" name="bc_allow_registration" value="1" ' . checked( $value, true, false ) . '> ';
		echo esc_html__( 'Allow new users to register a community account', 'bandhan-community' );
		echo '</label></fieldset>';
	}

	/**
	 * Render the "Login wall" toggle.
	 */
	public function field_login_wall(): void {
		$value = $this->options->get_bool( 'auth_login_wall', true );
		echo '<fieldset><label>';
		echo '<input type="hidden" name="bc_auth_login_wall" value="0">';
		echo '<input type="checkbox" name="bc_auth_login_wall" value="1" ' . checked( $value, true, false ) . '> ';
		echo esc_html__( 'Require visitors to log in before viewing the community (shows the login/register popup instead)', 'bandhan-community' );
		echo '</label></fieldset>';
	}

	public function sanitize_2fa_require( mixed $value ): string {
		$value = is_string( $value ) ? $value : 'off';
		return in_array( $value, [ 'off', 'admins', 'all' ], true ) ? $value : 'off';
	}

	/**
	 * Render the two-factor authentication controls (enable + require mode).
	 */
	public function field_2fa(): void {
		$enabled = $this->options->get_bool( '2fa_enabled_feature', true );
		$require = $this->options->get_string( '2fa_require', 'off' );
		echo '<fieldset><label class="bc-check">';
		echo '<input type="hidden" name="bc_2fa_enabled_feature" value="0">';
		echo '<input type="checkbox" name="bc_2fa_enabled_feature" value="1" ' . checked( $enabled, true, false ) . '> ';
		echo '<span>' . esc_html__( 'Let members protect their account with an authenticator app (TOTP) and backup codes', 'bandhan-community' ) . '</span></label>';
		echo '<p style="margin:10px 0 4px"><label for="bc_2fa_require" style="font-weight:600">' . esc_html__( 'Require two-factor for:', 'bandhan-community' ) . '</label></p>';
		echo '<select id="bc_2fa_require" name="bc_2fa_require">';
		printf( '<option value="off" %s>%s</option>', selected( $require, 'off', false ), esc_html__( 'No one (optional)', 'bandhan-community' ) );
		printf( '<option value="admins" %s>%s</option>', selected( $require, 'admins', false ), esc_html__( 'Administrators', 'bandhan-community' ) );
		printf( '<option value="all" %s>%s</option>', selected( $require, 'all', false ), esc_html__( 'All members', 'bandhan-community' ) );
		echo '</select>';
		echo '<p class="description">' . esc_html__( 'Members are prompted to enrol under Settings → Security. Login is never blocked for members who have not enrolled yet, so turning this on cannot lock anyone out.', 'bandhan-community' ) . '</p>';
		echo '</fieldset>';
	}

	/**
	 * Render the "Community login pages" toggle — redirect WordPress + theme
	 * login/register links to the plugin's auth screen.
	 */
	public function field_override_wp_login(): void {
		$value       = $this->options->get_bool( 'auth_override_wp_login', false );
		$has_page    = (bool) \BuddyCommunity\Modules\Auth\AuthModule::auth_page_url( 'login' );
		echo '<fieldset><label class="bc-check">';
		echo '<input type="hidden" name="bc_auth_override_wp_login" value="0">';
		echo '<input type="checkbox" name="bc_auth_override_wp_login" value="1" ' . checked( $value, true, false ) . '> ';
		echo '<span>' . esc_html__( 'Send all login and register links to the community login pages', 'bandhan-community' ) . '</span></label>';
		echo '<p class="description">' . esc_html__( 'Theme login/register buttons and the default WordPress login page (wp-login.php) will open the community login/registration screen instead. Password reset, logout, and admin sign-in still use the WordPress defaults. You can always reach the WordPress login form at wp-login.php?bc_default=1.', 'bandhan-community' ) . '</p>';
		if ( ! $has_page ) {
			echo '<p class="description bc-field-warning">' . esc_html__( 'Assign a community page first (Settings → Pages) — otherwise there is nowhere to send these links, so the setting will have no effect.', 'bandhan-community' ) . '</p>';
		}
		echo '</fieldset>';
	}

	/**
	 * Render the "Approve new members" toggle.
	 */
	public function field_require_approval(): void {
		$value = $this->options->get_bool( 'auth_require_approval', true );
		echo '<fieldset><label>';
		echo '<input type="hidden" name="bc_auth_require_approval" value="0">';
		echo '<input type="checkbox" name="bc_auth_require_approval" value="1" ' . checked( $value, true, false ) . '> ';
		echo esc_html__( 'Hold new registrations for admin approval before they can log in. Review them under Members → Pending approval.', 'bandhan-community' );
		echo '</label></fieldset>';
	}

	public function field_profile_bio_limit(): void {
		$value = $this->options->get_int( 'profile_bio_limit', 200 );
		echo '<input type="number" name="bc_profile_bio_limit" value="' . esc_attr( $value ) . '" min="50" max="2000" class="small-text"> ';
		echo '<p class="description">' . esc_html__( 'Maximum characters allowed in a user bio.', 'bandhan-community' ) . '</p>';
	}

	public function field_avatar_max_size(): void {
		$value = $this->options->get_int( 'avatar_max_size_kb', 2048 );
		echo '<input type="number" name="bc_avatar_max_size_kb" value="' . esc_attr( $value ) . '" min="128" max="10240" class="small-text"> KB';
		echo '<p class="description">' . esc_html__( 'Maximum file size for uploaded avatars.', 'bandhan-community' ) . '</p>';
	}

	public function sanitize_avatar_fallback( mixed $value ): string {
		return 'gravatar' === $value ? 'gravatar' : 'local';
	}

	public function field_avatar_fallback(): void {
		$value = $this->options->get_string( 'avatar_fallback', 'local' );
		?>
		<fieldset>
			<label class="bc-radio-row">
				<input type="radio" name="bc_avatar_fallback" value="local" <?php checked( $value, 'local' ); ?>>
				<span><?php esc_html_e( 'Use a built-in placeholder', 'bandhan-community' ); ?></span>
			</label>
			<label class="bc-radio-row">
				<input type="radio" name="bc_avatar_fallback" value="gravatar" <?php checked( $value, 'gravatar' ); ?>>
				<span><?php esc_html_e( 'Use Gravatar', 'bandhan-community' ); ?></span>
			</label>
		</fieldset>
		<p class="description">
			<?php esc_html_e( 'What to show for a member who has not uploaded a photo. An uploaded photo is always used when there is one.', 'bandhan-community' ); ?>
		</p>
		<p class="description">
			<?php esc_html_e( 'The built-in placeholder is served by the plugin, so it looks the same everywhere and no request is made to Gravatar — which means no member email address is shared with a third party. Choosing Gravatar shows a member\'s existing Gravatar picture, and falls back to whatever is set in Settings → Discussion when they do not have one.', 'bandhan-community' ); ?>
		</p>
		<?php
	}

	public function field_default_privacy(): void {
		$value = $this->options->get_string( 'default_privacy', 'public' );
		?>
		<select name="bc_default_privacy">
			<option value="public"  <?php selected( $value, 'public' ); ?>><?php esc_html_e( 'Public — visible to everyone', 'bandhan-community' ); ?></option>
			<option value="friends" <?php selected( $value, 'friends' ); ?>><?php esc_html_e( 'Friends only', 'bandhan-community' ); ?></option>
		</select>
		<p class="description"><?php esc_html_e( 'Default visibility for new user profiles.', 'bandhan-community' ); ?></p>
		<?php
	}

	public function field_enable_follow(): void {
		$value = $this->options->get_bool( 'enable_follow', true );
		echo '<fieldset><label>';
		echo '<input type="hidden" name="bc_enable_follow" value="0">';
		echo '<input type="checkbox" name="bc_enable_follow" value="1" ' . checked( $value, true, false ) . '> ';
		echo esc_html__( 'Enable Facebook-style follow / following (a one-way connection, separate from Friends). Shows a Follow button on member profiles and follower/following counts.', 'bandhan-community' );
		echo '</label></fieldset>';
	}

	// -------------------------------------------------------------------------
	// Settings field renderers — Groups
	// -------------------------------------------------------------------------

	public function field_free_group_limit(): void {
		$value = $this->options->get_int( 'free_group_limit', 0 );
		echo '<input type="number" name="bc_free_group_limit" value="' . esc_attr( $value ) . '" min="0" max="100" class="small-text"> ';
		echo '<p class="description">' . esc_html__( 'Maximum groups a member can create (0 = no limit).', 'bandhan-community' ) . '</p>';
	}

	public function field_group_max_members(): void {
		$value = $this->options->get_int( 'group_max_members', 0 );
		echo '<input type="number" name="bc_group_max_members" value="' . esc_attr( $value ) . '" min="0" max="100000" class="small-text"> ';
		echo '<p class="description">' . esc_html__( 'Maximum members allowed per group (0 = unlimited).', 'bandhan-community' ) . '</p>';
	}

	public function field_allow_private_groups(): void {
		$value = $this->options->get_bool( 'allow_private_groups', true );
		echo '<fieldset><label>';
		echo '<input type="hidden" name="bc_allow_private_groups" value="0">';
		echo '<input type="checkbox" name="bc_allow_private_groups" value="1" ' . checked( $value, true, false ) . '> ';
		echo esc_html__( 'Allow group creators to set groups as private or hidden', 'bandhan-community' );
		echo '</label></fieldset>';
	}

	public function field_show_member_types(): void {
		$value = (bool) get_option( 'bc_show_member_types', true );
		echo '<fieldset><label>';
		echo '<input type="hidden" name="bc_show_member_types" value="0">';
		echo '<input type="checkbox" name="bc_show_member_types" value="1" ' . checked( $value, true, false ) . '> ';
		echo esc_html__( 'Display member type badges on member cards and single profile pages (Pro)', 'bandhan-community' );
		echo '</label></fieldset>';
	}

	/**
	 * Only http/https survive. A javascript: or data: URL here would be
	 * printed straight into an anchor on a page every visitor sees.
	 */
	public function sanitize_legal_url( mixed $value ): string {
		$url = esc_url_raw( trim( (string) $value ), [ 'http', 'https' ] );

		return $url ?: '';
	}

	/**
	 * All the registration legal-notice settings in one row: showing them
	 * separately would leave four fields whose meaning depends on each other
	 * scattered down the page.
	 */
	public function field_legal(): void {
		$show     = (bool) get_option( 'bc_legal_show', true );
		$require  = (bool) get_option( 'bc_legal_require', false );
		$terms    = (int) get_option( 'bc_legal_terms_page', 0 );
		$terms_url = (string) get_option( 'bc_legal_terms_url', '' );
		$privacy  = (int) get_option( 'bc_legal_privacy_page', 0 );

		echo '<fieldset>';

		echo '<label style="display:block;margin-bottom:8px">';
		echo '<input type="hidden" name="bc_legal_show" value="0">';
		echo '<input type="checkbox" name="bc_legal_show" value="1" ' . checked( $show, true, false ) . '> ';
		echo esc_html__( 'Show a terms notice on the registration form', 'bandhan-community' );
		echo '</label>';

		echo '<label style="display:block;margin-bottom:12px">';
		echo '<input type="hidden" name="bc_legal_require" value="0">';
		echo '<input type="checkbox" name="bc_legal_require" value="1" ' . checked( $require, true, false ) . '> ';
		echo esc_html__( 'Require members to tick a box before their account is created', 'bandhan-community' );
		echo '</label>';

		echo '<p style="margin:0 0 6px"><strong>' . esc_html__( 'Terms page', 'bandhan-community' ) . '</strong></p>';
		wp_dropdown_pages( [
			'name'              => 'bc_legal_terms_page',
			'selected'          => absint( $terms ),
			'show_option_none'  => esc_html__( '— Select a page —', 'bandhan-community' ),
			'option_none_value' => 0,
		] );

		echo '<p style="margin:10px 0 6px"><strong>' . esc_html__( 'Or an external Terms URL', 'bandhan-community' ) . '</strong></p>';
		printf(
			'<input type="url" name="bc_legal_terms_url" value="%s" class="regular-text" placeholder="https://example.com/terms">',
			esc_attr( $terms_url )
		);
		echo '<p class="description">' . esc_html__( 'Used only when no page is selected above.', 'bandhan-community' ) . '</p>';

		echo '<p style="margin:14px 0 6px"><strong>' . esc_html__( 'Privacy Policy page', 'bandhan-community' ) . '</strong></p>';
		wp_dropdown_pages( [
			'name'              => 'bc_legal_privacy_page',
			'selected'          => absint( $privacy ),
			'show_option_none'  => esc_html__( '— Use the WordPress privacy page —', 'bandhan-community' ),
			'option_none_value' => 0,
		] );

		$wp_privacy = (int) get_option( 'wp_page_for_privacy_policy', 0 );
		if ( $wp_privacy ) {
			printf(
				'<p class="description">%s <a href="%s">%s</a></p>',
				esc_html__( 'WordPress currently has this set to:', 'bandhan-community' ),
				esc_url( (string) get_permalink( $wp_privacy ) ),
				esc_html( (string) get_the_title( $wp_privacy ) )
			);
		} else {
			echo '<p class="description">' . esc_html__( 'No WordPress privacy page is set, so the privacy link is hidden unless you choose a page here.', 'bandhan-community' ) . '</p>';
		}

		echo '<p class="description" style="margin-top:12px">' . esc_html__( 'With the notice on but no page or URL set, the form shows the plain sentence it always has, rather than a broken link.', 'bandhan-community' ) . '</p>';

		echo '</fieldset>';
	}

	/** Clamped to the same 5–120 range the front end enforces. */
	public function sanitize_live_interval( mixed $value ): int {
		return max( 5, min( 120, (int) $value ) );
	}

	public function field_notif_live(): void {
		$on       = (bool) get_option( 'bc_notif_live', true );
		$interval = (int) get_option( 'bc_notif_live_interval', 10 );

		echo '<fieldset><label>';
		echo '<input type="hidden" name="bc_notif_live" value="0">';
		echo '<input type="checkbox" name="bc_notif_live" value="1" ' . checked( $on, true, false ) . '> ';
		echo esc_html__( 'Update the notification bell while members are on the site', 'bandhan-community' );
		echo '</label></fieldset>';

		printf(
			'<p style="margin-top:10px">%s <input type="number" name="bc_notif_live_interval" value="%s" min="5" max="120" class="small-text"> %s</p>',
			esc_html__( 'Check every', 'bandhan-community' ),
			esc_attr( (string) $interval ),
			esc_html__( 'seconds while the tab is in view', 'bandhan-community' )
		);

		echo '<p class="description">' . esc_html__( 'A backgrounded tab always falls back to once a minute. With Pro push enabled, notifications arrive instantly and this interval is only a safety net. Turning this off restores the previous fixed 60-second check.', 'bandhan-community' ) . '</p>';
	}

	/**
	 * Only known category slugs survive. An empty submission is stored as an
	 * empty array, not discarded — unticking everything is a deliberate
	 * "show no pop-ups" choice and must not silently fall back to all.
	 */
	public function sanitize_toast_categories( mixed $value ): array {
		$known = array_keys( bc_notif_category_map() );

		return array_values( array_intersect( $known, array_map( 'sanitize_key', (array) $value ) ) );
	}

	public function field_toast_categories(): void {
		$allowed = bc_notif_toast_categories();
		$labels  = [
			'comments'  => __( 'Comments and replies', 'bandhan-community' ),
			'reactions' => __( 'Likes and reshares', 'bandhan-community' ),
			'social'    => __( 'Friends and groups', 'bandhan-community' ),
			'events'    => __( 'Events', 'bandhan-community' ),
			'messages'  => __( 'Private messages', 'bandhan-community' ),
			'moderation' => __( 'Moderation and announcements', 'bandhan-community' ),
			'membership' => __( 'Membership', 'bandhan-community' ),
			'workspaces' => __( 'Workspaces', 'bandhan-community' ),
		];

		echo '<fieldset>';
		// Always submit the key, so unticking every box still posts a value
		// and is stored as "none" rather than looking like an absent field.
		echo '<input type="hidden" name="bc_notif_toast_categories[]" value="">';

		foreach ( array_keys( bc_notif_category_map() ) as $cat ) {
			printf(
				'<label style="display:block;margin-bottom:6px"><input type="checkbox" name="bc_notif_toast_categories[]" value="%s" %s> %s</label>',
				esc_attr( $cat ),
				checked( in_array( $cat, $allowed, true ), true, false ),
				esc_html( $labels[ $cat ] ?? ucfirst( str_replace( '_', ' ', $cat ) ) )
			);
		}
		echo '</fieldset>';

		echo '<p class="description">' . esc_html__( 'Which notifications slide in as a card while a member is browsing. Everything still reaches the bell and the notifications page regardless — this only controls the pop-up.', 'bandhan-community' ) . '</p>';
	}

	public function field_member_type_filter(): void {
		$value = (bool) get_option( 'bc_member_type_filter', true );
		echo '<fieldset><label>';
		echo '<input type="hidden" name="bc_member_type_filter" value="0">';
		echo '<input type="checkbox" name="bc_member_type_filter" value="1" ' . checked( $value, true, false ) . '> ';
		echo esc_html__( 'Show a row of member type filter chips on the members directory (Pro)', 'bandhan-community' );
		echo '</label></fieldset>';
		echo '<p class="description">' . esc_html__( 'Hidden automatically when no member types have been created.', 'bandhan-community' ) . '</p>';
	}

	public function field_show_group_types(): void {
		$value = (bool) get_option( 'bc_show_group_types', true );
		echo '<fieldset><label>';
		echo '<input type="hidden" name="bc_show_group_types" value="0">';
		echo '<input type="checkbox" name="bc_show_group_types" value="1" ' . checked( $value, true, false ) . '> ';
		echo esc_html__( 'Display group type badges on group cards and single group pages (Pro)', 'bandhan-community' );
		echo '</label></fieldset>';
	}

	public function field_group_type_filter(): void {
		$value = (bool) get_option( 'bc_group_type_filter', true );
		echo '<fieldset><label>';
		echo '<input type="hidden" name="bc_group_type_filter" value="0">';
		echo '<input type="checkbox" name="bc_group_type_filter" value="1" ' . checked( $value, true, false ) . '> ';
		echo esc_html__( 'Show a row of group type filter chips on the groups directory (Pro)', 'bandhan-community' );
		echo '</label></fieldset>';
		echo '<p class="description">' . esc_html__( 'Hidden automatically when no group types have been created.', 'bandhan-community' ) . '</p>';
	}

	// -------------------------------------------------------------------------
	// Settings field renderers — Moderation
	// -------------------------------------------------------------------------

	public function field_email_notifications(): void {
		$value = $this->options->get_bool( 'email_notifications', true );
		echo '<fieldset><label>';
		echo '<input type="hidden" name="bc_email_notifications" value="0">';
		echo '<input type="checkbox" name="bc_email_notifications" value="1" ' . checked( $value, true, false ) . '> ';
		echo esc_html__( 'Send email notifications to users when they have activity (likes, comments, friend requests)', 'bandhan-community' );
		echo '</label></fieldset>';
	}

	// -------------------------------------------------------------------------
	// Settings field renderers — Search
	// -------------------------------------------------------------------------

	public function field_search_enable_members(): void {
		$value = $this->options->get_bool( 'search_enable_members', true );
		echo '<fieldset><label>';
		echo '<input type="hidden" name="bc_search_enable_members" value="0">';
		echo '<input type="checkbox" name="bc_search_enable_members" value="1" ' . checked( $value, true, false ) . '> ';
		echo esc_html__( 'Include members in global search results', 'bandhan-community' );
		echo '</label></fieldset>';
	}

	public function field_search_enable_groups(): void {
		$value = $this->options->get_bool( 'search_enable_groups', true );
		echo '<fieldset><label>';
		echo '<input type="hidden" name="bc_search_enable_groups" value="0">';
		echo '<input type="checkbox" name="bc_search_enable_groups" value="1" ' . checked( $value, true, false ) . '> ';
		echo esc_html__( 'Include groups in global search results', 'bandhan-community' );
		echo '</label></fieldset>';
	}

	public function field_search_enable_forum(): void {
		$value = $this->options->get_bool( 'search_enable_forum', true );
		echo '<fieldset><label>';
		echo '<input type="hidden" name="bc_search_enable_forum" value="0">';
		echo '<input type="checkbox" name="bc_search_enable_forum" value="1" ' . checked( $value, true, false ) . '> ';
		echo esc_html__( 'Include public forum topics in global search results', 'bandhan-community' );
		echo '</label></fieldset>';
	}

	public function field_search_enable_feed(): void {
		$value = $this->options->get_bool( 'search_enable_feed', true );
		echo '<fieldset><label>';
		echo '<input type="hidden" name="bc_search_enable_feed" value="0">';
		echo '<input type="checkbox" name="bc_search_enable_feed" value="1" ' . checked( $value, true, false ) . '> ';
		echo esc_html__( 'Include activity feed posts in global search results', 'bandhan-community' );
		echo '</label></fieldset>';
	}

	public function field_search_results_per_type(): void {
		$value = $this->options->get_int( 'search_results_per_type', 10 );
		echo '<input type="number" name="bc_search_results_per_type" value="' . esc_attr( $value ) . '" min="3" max="50" class="small-text"> ';
		echo '<p class="description">' . esc_html__( 'Maximum number of results shown per section (Members, Groups, Forum, Feed, Events).', 'bandhan-community' ) . '</p>';
	}

	public function field_search_events_pro(): void {
		echo '<p class="description" style="margin:6px 0 0">';
		echo esc_html__( 'Add-ons can include public events in global search results.', 'bandhan-community' );
		echo '</p>';
	}

	public function field_profanity_filter(): void {
		$value = $this->options->get_bool( 'profanity_filter_enabled', true );
		echo '<fieldset><label>';
		echo '<input type="hidden" name="bc_profanity_filter_enabled" value="0">';
		echo '<input type="checkbox" name="bc_profanity_filter_enabled" value="1" ' . checked( $value, true, false ) . '> ';
		echo esc_html__( 'Automatically filter profanity in posts and comments', 'bandhan-community' );
		echo '</label></fieldset>';
	}

	public function field_email_logo(): void {
		$value = $this->options->get_string( 'email_logo_url', '' );
		echo '<input type="url" name="bc_email_logo_url" value="' . esc_attr( $value ) . '" class="regular-text bc-w-full bc-maxw-640" placeholder="https://">';
		echo '<p class="description">' . esc_html__( 'Shown above the message. Leave empty to use the site name as text. Use a hosted image around 200px wide — many mail clients block images by default, so the alt text falls back to your site name.', 'bandhan-community' ) . '</p>';
	}

	public function field_email_accent(): void {
		$value = strtoupper( $this->options->get_string( 'email_accent', '#7C3AED' ) );
		echo '<input type="color" name="bc_email_accent" value="' . esc_attr( $value ) . '" class="bc-field__color bc-w-110">';
		echo '<p class="description">' . esc_html__( 'Used for buttons and highlights in emails. Kept separate from the site accent colour because email needs a colour that stays readable on a white card.', 'bandhan-community' ) . '</p>';
	}

	public function field_email_footer_text(): void {
		$value = $this->options->get_string( 'email_footer_text', '' );
		echo '<input type="text" name="bc_email_footer_text" value="' . esc_attr( $value ) . '" class="regular-text bc-w-full bc-maxw-640" maxlength="200">';
		echo '<p class="description">' . esc_html__( 'Replaces the default footer line on every email. Leave empty to keep the per-email defaults, which explain why the recipient got that particular message.', 'bandhan-community' ) . '</p>';
	}

	public function field_notification_sound(): void {
		$value = $this->options->get_bool( 'notification_sound', true );
		echo '<fieldset><label>';
		echo '<input type="hidden" name="bc_notification_sound" value="0">';
		echo '<input type="checkbox" name="bc_notification_sound" value="1" ' . checked( $value, true, false ) . '> ';
		echo esc_html__( 'Play a sound when a member receives a new notification or message', 'bandhan-community' );
		echo '</label></fieldset>';
	}

	public function field_sound_member_control(): void {
		$value = $this->options->get_bool( 'sound_member_control', true );
		echo '<fieldset><label>';
		echo '<input type="hidden" name="bc_sound_member_control" value="0">';
		echo '<input type="checkbox" name="bc_sound_member_control" value="1" ' . checked( $value, true, false ) . '> ';
		echo esc_html__( 'Let members turn the sound on or off in their own settings', 'bandhan-community' );
		echo '</label>';
		echo '<p class="description">' . esc_html__( 'When off, the sound setting is hidden from members and the site-wide choice above always applies.', 'bandhan-community' ) . '</p>';
		echo '</fieldset>';
	}

	// -------------------------------------------------------------------------
	// Settings field renderers — Advanced
	// -------------------------------------------------------------------------

	public function field_remove_data(): void {
		$value = $this->options->get_bool( 'remove_data_on_uninstall', false );
		echo '<fieldset><label>';
		echo '<input type="hidden" name="bc_remove_data_on_uninstall" value="0">';
		echo '<input type="checkbox" name="bc_remove_data_on_uninstall" value="1" ' . checked( $value, true, false ) . '> ';
		echo '<strong>' . esc_html__( 'Delete ALL Bandhan Community data when the plugin is uninstalled.', 'bandhan-community' ) . '</strong>';
		echo '</label></fieldset>';
		echo '<p class="description" style="color:#d63638">' . esc_html__( 'Warning: This action cannot be undone. All community posts, groups, messages, and member data will be permanently deleted.', 'bandhan-community' ) . '</p>';
	}

	// -------------------------------------------------------------------------
	// Page renderers
	// -------------------------------------------------------------------------

	public function render_dashboard(): void {
		require_once BC_PLUGIN_DIR . 'admin/views/dashboard.php';
	}

	public function render_settings(): void {
		require_once BC_PLUGIN_DIR . 'admin/views/settings.php';
	}

	public function render_members(): void {
		require_once BC_PLUGIN_DIR . 'admin/views/members.php';
	}

	public function render_reports(): void {
		require_once BC_PLUGIN_DIR . 'admin/views/reports.php';
	}

	// -------------------------------------------------------------------------
	// Notices
	// -------------------------------------------------------------------------

	/**
	 * Remove admin notices queued by other plugins and themes on Bandhan Community
	 * screens, so the plugin's own pages stay free of unrelated clutter (such as
	 * theme "recommended plugins" prompts). Bandhan Community's own notices are kept.
	 *
	 * Runs on `admin_head` (before notices are printed in the page body) so the
	 * foreign callbacks are unhooked in time.
	 */
	public function hide_foreign_admin_notices(): void {
		if ( ! $this->is_bc_admin_screen() ) {
			return;
		}

		/**
		 * Allow disabling the notice cleanup on Bandhan Community admin screens.
		 *
		 * @since 1.1.0
		 * @param bool $hide Whether to strip foreign admin notices. Default true.
		 */
		if ( ! apply_filters( 'bc_hide_foreign_admin_notices', true ) ) {
			return;
		}

		remove_all_actions( 'admin_notices' );
		remove_all_actions( 'all_admin_notices' );
		remove_all_actions( 'user_admin_notices' );
		remove_all_actions( 'network_admin_notices' );

		// Re-attach Bandhan Community's own notices after the purge.
		add_action( 'admin_notices', [ $this, 'show_welcome_notice' ] );
		add_action( 'admin_notices', [ new PageManager(), 'problem_notice' ] );
	}

	/**
	 * Whether the current admin screen belongs to Bandhan Community (the top-level
	 * page or any of its submenus).
	 */
	private function is_bc_admin_screen(): bool {
		if ( ! function_exists( 'get_current_screen' ) ) {
			return false;
		}

		$screen = get_current_screen();
		if ( ! $screen instanceof \WP_Screen ) {
			return false;
		}

		// Top-level: "toplevel_page_buddycommunity"; submenus:
		// "buddycommunity_page_bc-settings", "…_bc-members", "…_bc-reports".
		return false !== strpos( $screen->id, 'bandhan-community' )
			|| false !== strpos( $screen->id, '_page_bc-' );
	}

	/** User meta set when someone dismisses the welcome notice. */
	private const WELCOME_DISMISSED_META = 'bc_welcome_dismissed';

	public function show_welcome_notice(): void {
		if ( ! current_user_can( 'manage_options' ) ) return;

		// Dismissal is permanent and per-user. Checked before the transient so
		// that reactivating the plugin — which sets the transient again — does
		// not bring the notice back for someone who already closed it.
		if ( get_user_meta( get_current_user_id(), self::WELCOME_DISMISSED_META, true ) ) return;

		if ( ! get_transient( 'bc_show_welcome_notice' ) ) return;

		// Pointless on the wizard itself — the notice's only job is to send you
		// there, and you have arrived.
		$screen = get_current_screen();
		if ( $screen instanceof \WP_Screen && str_contains( $screen->id, \BuddyCommunity\Setup\SetupWizard::PAGE ) ) {
			return;
		}

		// Point at the wizard while it is unfinished — that is the useful next
		// step on a fresh install. Once it has been completed the notice falls
		// back to the dashboard, so a reactivation does not send an established
		// site back through setup.
		$wizard_done = ! empty( ( (array) get_option( \BuddyCommunity\Setup\SetupWizard::STATE_OPTION, [] ) )['completed'] );

		$target_url   = $wizard_done
			? admin_url( 'admin.php?page=buddycommunity' )
			: admin_url( 'admin.php?page=' . \BuddyCommunity\Setup\SetupWizard::PAGE );
		$target_label = $wizard_done
			? __( 'dashboard', 'bandhan-community' )
			: __( 'quick setup', 'bandhan-community' );
		?>
		<div class="notice notice-success is-dismissible" id="bc-welcome-notice">
			<p>
				<strong><?php esc_html_e( 'Bandhan Community is now active!', 'bandhan-community' ); ?></strong>
				<?php printf(
					/* translators: link to the setup wizard or dashboard */
					esc_html__( 'Visit the %s to get started.', 'bandhan-community' ),
					'<a href="' . esc_url( $target_url ) . '">' . esc_html( $target_label ) . '</a>'
				); ?>
			</p>
		</div>
		<?php bc_inline_start(); ?>
		/*
		 * Delegated, because the dismiss button does not exist yet.
		 *
		 * This script runs the moment it is parsed, but WordPress injects the
		 * .notice-dismiss button from common.js on DOM ready — later. The
		 * previous version queried for the button directly and used optional
		 * chaining, so it silently found nothing, bound no handler, and the
		 * dismissal was never recorded: closing the notice hid it for that page
		 * view only, and it came straight back on the next load.
		 */
		document.addEventListener( 'click', function ( e ) {
			var btn = e.target.closest( '#bc-welcome-notice .notice-dismiss' );
			if ( ! btn ) { return; }

			fetch( '<?php echo esc_url( admin_url( 'admin-ajax.php' ) ); ?>', {
				method: 'POST',
				credentials: 'same-origin',
				headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
				body: 'action=bc_dismiss_welcome&nonce=<?php echo esc_js( wp_create_nonce( 'bc_dismiss_welcome' ) ); ?>'
			} );
		} );
		<?php bc_inline_end( 'script' ); ?>
		<?php
	}

	public function ajax_dismiss_welcome(): void {
		check_ajax_referer( 'bc_dismiss_welcome', 'nonce' );

		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( null, 403 );
		}

		// Remembered against the user so it stays dismissed across reactivation,
		// and the transient is cleared so other admins are not nagged either.
		update_user_meta( get_current_user_id(), self::WELCOME_DISMISSED_META, 1 );
		delete_transient( 'bc_show_welcome_notice' );
		wp_send_json_success();
	}
}
