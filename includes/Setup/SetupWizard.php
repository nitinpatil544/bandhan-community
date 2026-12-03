<?php
/**
 * SetupWizard — the guided first run.
 *
 * Activation already creates the pages and sets sane defaults, so the wizard
 * is not doing work the plugin could not do alone. Its job is to show an admin
 * what was created, let them turn off what they do not want before members
 * ever see it, and point out the importer when there is a community to bring
 * across. Everything it sets is reachable from Settings afterwards.
 *
 * @package BuddyCommunity\Setup
 */

declare( strict_types=1 );

namespace BuddyCommunity\Setup;

use BuddyCommunity\Core\Loader;
use BuddyCommunity\Core\Module;
use BuddyCommunity\Core\Plugin;
use BuddyCommunity\Import\SchemaProbe;

class SetupWizard implements Module {

	public const STATE_OPTION       = 'bc_setup_state';
	public const REDIRECT_TRANSIENT = 'bc_activation_redirect';
	public const PAGE               = 'bc-setup';

	public function __construct( private readonly Plugin $plugin ) {}

	public function get_id(): string {
		return 'setup';
	}

	public function register( Loader $loader ): void {
		$loader->add_action( 'admin_menu', $this, 'register_page' );
		$loader->add_action( 'admin_init', $this, 'maybe_redirect' );
		$loader->add_action( 'admin_init', $this, 'handle_submit' );
	}

	public function register_rest_routes(): void {}

	// -------------------------------------------------------------------------
	// Steps
	// -------------------------------------------------------------------------

	/**
	 * Ordered steps. The import step only exists when there is something to
	 * import, so nobody is walked past a screen they cannot use.
	 *
	 * @return array<string,string> id => label
	 */
	public function steps(): array {
		$steps = [
			'welcome' => __( 'Welcome', 'buddycommunity' ),
			'modules' => __( 'Features', 'buddycommunity' ),
			'pages'   => __( 'Pages', 'buddycommunity' ),
			'privacy' => __( 'Privacy', 'buddycommunity' ),
		];

		if ( $this->has_importable_data() ) {
			$steps['import'] = __( 'Import', 'buddycommunity' );
		}

		$steps['done'] = __( 'Finish', 'buddycommunity' );

		return $steps;
	}

	public function has_importable_data(): bool {
		static $available = null;

		if ( null === $available ) {
			$available = class_exists( SchemaProbe::class ) && ( new SchemaProbe() )->is_available();
		}

		return (bool) $available;
	}

	public function current_step(): string {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only step routing.
		$requested = isset( $_GET['step'] ) ? sanitize_key( wp_unslash( $_GET['step'] ) ) : '';
		$steps     = $this->steps();

		if ( '' !== $requested && isset( $steps[ $requested ] ) ) {
			return $requested;
		}

		// Returning without a step resumes where they left off.
		$saved = (string) ( $this->state()['step'] ?? '' );

		return isset( $steps[ $saved ] ) ? $saved : 'welcome';
	}

	public function next_step( string $from ): string {
		$ids   = array_keys( $this->steps() );
		$index = array_search( $from, $ids, true );

		if ( false === $index || $index + 1 >= count( $ids ) ) {
			return 'done';
		}

		return $ids[ $index + 1 ];
	}

	public function step_url( string $step ): string {
		return add_query_arg(
			[ 'page' => self::PAGE, 'step' => $step ],
			admin_url( 'admin.php' )
		);
	}

	// -------------------------------------------------------------------------
	// State
	// -------------------------------------------------------------------------

	/** @return array{step:string,completed:bool,completed_at:string} */
	public function state(): array {
		$state = get_option( self::STATE_OPTION, [] );
		$state = is_array( $state ) ? $state : [];

		return array_merge( [ 'step' => 'welcome', 'completed' => false, 'completed_at' => '' ], $state );
	}

	private function save_state( array $state ): void {
		update_option( self::STATE_OPTION, $state, false );
	}

	public function is_complete(): bool {
		return (bool) $this->state()['completed'];
	}

	public function mark_complete(): void {
		$state                 = $this->state();
		$state['completed']    = true;
		$state['completed_at'] = current_time( 'mysql', true );
		$state['step']         = 'done';
		$this->save_state( $state );
	}

	// -------------------------------------------------------------------------
	// Page + redirect
	// -------------------------------------------------------------------------

	/**
	 * Registered with a null parent so it has a URL but no menu entry — the
	 * wizard is reached from the welcome notice, from Settings, or from the
	 * activation redirect, and does not belong in the sidebar forever.
	 */
	public function register_page(): void {
		add_submenu_page(
			'',
			__( 'Set up BuddyCommunity', 'buddycommunity' ),
			__( 'Setup', 'buddycommunity' ),
			'manage_options',
			self::PAGE,
			[ $this, 'render' ]
		);
	}

	public function render(): void {
		require BC_PLUGIN_DIR . 'admin/views/setup-wizard.php';
	}

	/**
	 * Send an admin to the wizard once, immediately after activation.
	 *
	 * Every guard here matters. Redirecting out of a bulk activation steals the
	 * other plugins' activation and is an explicit WordPress.org guideline
	 * violation, and redirecting during AJAX, cron or a REST call breaks the
	 * request. The transient is consumed before any of those checks so a
	 * suppressed redirect cannot fire later on an unrelated page load.
	 */
	public function maybe_redirect(): void {
		if ( ! get_transient( self::REDIRECT_TRANSIENT ) ) {
			return;
		}

		delete_transient( self::REDIRECT_TRANSIENT );

		// Bulk activation: several plugins were just activated together.
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
		if ( isset( $_GET['activate-multi'] ) ) {
			return;
		}

		if ( is_network_admin() || wp_doing_ajax() || wp_doing_cron() ) {
			return;
		}

		if ( defined( 'REST_REQUEST' ) && REST_REQUEST ) {
			return;
		}

		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}

		// Already been through it — do not hijack a reactivation.
		if ( $this->is_complete() ) {
			return;
		}

		wp_safe_redirect( $this->step_url( 'welcome' ) );
		exit;
	}

	// -------------------------------------------------------------------------
	// Submissions
	// -------------------------------------------------------------------------

	public function handle_submit(): void {
		// phpcs:ignore WordPress.Security.NonceVerification.Missing
		if ( ! isset( $_POST['bc_setup_step'] ) ) {
			return;
		}

		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}

		$step = sanitize_key( wp_unslash( $_POST['bc_setup_step'] ) );
		check_admin_referer( 'bc_setup_' . $step );

		switch ( $step ) {
			case 'modules':
				$this->save_modules();
				break;
			case 'pages':
				$this->save_pages();
				break;
			case 'privacy':
				$this->save_privacy();
				break;
		}

		$next          = $this->next_step( $step );
		$state         = $this->state();
		$state['step'] = $next;
		$this->save_state( $state );

		if ( 'done' === $next ) {
			$this->mark_complete();
		}

		wp_safe_redirect( $this->step_url( $next ) );
		exit;
	}

	/**
	 * Modules are opt-out: bc_disabled_modules lists what is off.
	 *
	 * Only ids present in the catalogue are considered, so a stale checkbox
	 * cannot disable something that no longer exists, and Pro ids are left
	 * untouched when Pro is not installed.
	 */
	private function save_modules(): void {
		$catalogue = function_exists( 'bc_toggleable_modules' ) ? bc_toggleable_modules() : [];

		// phpcs:disable WordPress.Security.NonceVerification.Missing,WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- nonce verified by check_admin_referer() before this runs; every id is passed through sanitize_key().
		$enabled = isset( $_POST['bc_modules'] ) && is_array( $_POST['bc_modules'] )
			? array_map( 'sanitize_key', wp_unslash( $_POST['bc_modules'] ) )
			: [];
		// phpcs:enable WordPress.Security.NonceVerification.Missing,WordPress.Security.ValidatedSanitizedInput.InputNotSanitized

		$disabled = [];
		foreach ( array_keys( $catalogue ) as $id ) {
			if ( ! in_array( $id, $enabled, true ) ) {
				$disabled[] = $id;
			}
		}

		update_option( 'bc_disabled_modules', $disabled );
	}

	private function save_pages(): void {
		foreach ( array_keys( self::page_slots() ) as $option ) {
			// phpcs:disable WordPress.Security.NonceVerification.Missing,WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- nonce verified by check_admin_referer() before this runs; the value is cast to int.
			if ( ! isset( $_POST[ $option ] ) ) {
				continue;
			}

			$page_id = absint( wp_unslash( $_POST[ $option ] ) );
			// phpcs:enable WordPress.Security.NonceVerification.Missing,WordPress.Security.ValidatedSanitizedInput.InputNotSanitized

			// 0 means "not assigned"; anything else must be a real page, or a
			// tampered form could point a community page at arbitrary content.
			if ( $page_id > 0 && 'page' !== get_post_type( $page_id ) ) {
				continue;
			}

			update_option( $option, $page_id );
		}
	}

	private function save_privacy(): void {
		$bools = [ 'bc_allow_registration', 'bc_auth_require_approval', 'bc_auth_login_wall' ];

		foreach ( $bools as $option ) {
			// phpcs:ignore WordPress.Security.NonceVerification.Missing
			update_option( $option, ! empty( $_POST[ $option ] ) );
		}

		// phpcs:ignore WordPress.Security.NonceVerification.Missing
		$privacy = isset( $_POST['bc_default_privacy'] ) ? sanitize_key( wp_unslash( $_POST['bc_default_privacy'] ) ) : 'public';
		update_option( 'bc_default_privacy', in_array( $privacy, [ 'public', 'friends', 'private' ], true ) ? $privacy : 'public' );
	}

	/**
	 * Community page slots.
	 *
	 * @return array<string,string> option name => label
	 */
	public static function page_slots(): array {
		return [
			'bc_page_feed'     => __( 'Community feed', 'buddycommunity' ),
			'bc_page_members'  => __( 'Members directory', 'buddycommunity' ),
			'bc_page_groups'   => __( 'Groups', 'buddycommunity' ),
			'bc_page_messages' => __( 'Messages', 'buddycommunity' ),
		];
	}
}
