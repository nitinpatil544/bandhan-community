<?php
/**
 * Main plugin bootstrap — registers all modules and boots the application.
 *
 * @package BandhanCommunity\Core
 */

declare( strict_types=1 );

namespace BandhanCommunity\Core;

defined( 'ABSPATH' ) || exit;

use BandhanCommunity\Modules\Profile\ProfileModule;
use BandhanCommunity\Modules\Feed\FeedModule;
use BandhanCommunity\Modules\Groups\GroupsModule;
use BandhanCommunity\Modules\Forum\ForumModule;
use BandhanCommunity\Modules\Friends\FriendsModule;
use BandhanCommunity\Modules\Follow\FollowModule;
use BandhanCommunity\Modules\Messaging\MessagingModule;
use BandhanCommunity\Modules\Notifications\NotificationsModule;
use BandhanCommunity\Modules\Moderation\ModerationModule;
use BandhanCommunity\Modules\Search\SearchModule;
use BandhanCommunity\Modules\Auth\AuthModule;
use BandhanCommunity\Modules\MemberSettings\MemberSettingsModule;
use BandhanCommunity\Modules\ActivityStream\ActivityStreamModule;
use BandhanCommunity\Modules\Hashtags\HashtagsModule;
use BandhanCommunity\Modules\Media\MediaModule;
use BandhanCommunity\Modules\Birthdays\BirthdaysModule;
use BandhanCommunity\Modules\WordPressPosts\WordPressPostsModule;
use BandhanCommunity\Modules\Blocks\BlocksModule;
use BandhanCommunity\Modules\Footer\FooterModule;
use BandhanCommunity\Import\ImportModule;
use BandhanCommunity\Setup\SetupWizard;
use BandhanCommunity\Modules\Privacy\PrivacyModule;
use BandhanCommunity\Modules\TwoFactor\TwoFactorModule;
use BandhanCommunity\Admin\Admin;

/**
 * Class Plugin
 *
 * Singleton bootstrap. Holds a lightweight service container and
 * coordinates module registration + WordPress hook setup.
 */
final class Plugin {

	/**
	 * Singleton instance.
	 *
	 * @var Plugin|null
	 */
	private static ?Plugin $instance = null;

	/**
	 * Service container — keyed by service ID, value is a closure or object.
	 *
	 * @var array<string, callable|object>
	 */
	private array $bindings = [];

	/**
	 * Resolved singleton services.
	 *
	 * @var array<string, object>
	 */
	private array $resolved = [];

	/**
	 * Registered modules.
	 *
	 * @var array<string, Module>
	 */
	private array $modules = [];

	/**
	 * Private constructor — use get_instance().
	 */
	private function __construct() {}

	/**
	 * Return the singleton instance.
	 */
	public static function get_instance(): self {
		if ( null === self::$instance ) {
			self::$instance = new self();
		}
		return self::$instance;
	}

	/**
	 * Boot the plugin: bind core services, register modules, set up hooks.
	 */
	public function boot(): void {
		if ( ! $this->maybe_upgrade_db() ) {
			$this->boot_while_migrating();
			return;
		}

		$this->bind_core_services();
		$this->register_modules();
		$this->setup_hooks();

		/**
		 * Fires after Bandhan Community has fully booted.
		 *
		 * @since 1.0.0
		 * @param Plugin $plugin The plugin instance.
		 */
		do_action( 'bndc_booted', $this );
	}

	/**
	 * Run any pending database migrations when the stored DB version is older
	 * than the code's BNDC_DB_VERSION.
	 *
	 * Activator runs migrations on activation; this handles upgrades of an
	 * already-active plugin (e.g. a new table shipped in an update) without
	 * requiring a manual deactivate/reactivate. The MigrationRunner is
	 * idempotent — it only runs migrations not already recorded.
	 */
	public function maybe_upgrade_db(): bool {
		$installed = (string) get_option( 'bndc_db_version', '0.0.0' );

		if ( version_compare( $installed ?: '0.0.0', BNDC_DB_VERSION, '>=' ) ) {
			return true;
		}

		// One runner at a time: another request is already migrating, or the
		// last attempt failed and we wait a few minutes before trying again.
		if ( get_transient( 'bndc_migrating' ) || get_transient( 'bndc_migration_retry' ) ) {
			return false;
		}
		set_transient( 'bndc_migrating', 1, MINUTE_IN_SECONDS );

		if ( ! class_exists( \BandhanCommunity\Database\MigrationRunner::class ) ) {
			require_once BNDC_PLUGIN_DIR . 'includes/Database/MigrationRunner.php';
		}

		// Time-boxed so one request never runs into the PHP time limit; a slow
		// database simply needs a few requests to finish.
		$done = ( new \BandhanCommunity\Database\MigrationRunner() )->run( ( defined( 'WP_CLI' ) && WP_CLI ) ? 0.0 : 15.0 );

		delete_transient( 'bndc_migrating' );

		if ( $done ) {
			update_option( 'bndc_db_version', BNDC_DB_VERSION );
		} elseif ( get_option( \BandhanCommunity\Database\MigrationRunner::ERROR_OPTION ) ) {
			set_transient( 'bndc_migration_retry', 1, 5 * MINUTE_IN_SECONDS );
		}

		return $done;
	}

	/**
	 * Minimal boot while database setup is still running: no modules are
	 * loaded (their tables may not exist yet), the admin sees a short notice
	 * and WP-Cron keeps the setup going for visitors-only traffic.
	 */
	private function boot_while_migrating(): void {
		add_action( 'bndc_finish_setup', [ $this, 'maybe_upgrade_db' ] );

		if ( ! wp_next_scheduled( 'bndc_finish_setup' ) ) {
			wp_schedule_single_event( time() + 10, 'bndc_finish_setup' );
		}

		add_action( 'admin_notices', static function (): void {
			if ( ! current_user_can( 'manage_options' ) ) {
				return;
			}
			$failure = get_option( 'bndc_migration_error' );
			if ( is_array( $failure ) && ! empty( $failure['migration'] ) ) {
				echo '<div class="notice notice-error"><p>' . sprintf(
					/* translators: 1: migration name, 2: database error message. */
					esc_html__( 'Bandhan Community could not finish its database setup (step %1$s). %2$s', 'bandhan-community' ),
					esc_html( (string) $failure['migration'] ),
					esc_html( (string) ( $failure['error'] ?? '' ) )
				) . '</p></div>';
				return;
			}
			echo '<div class="notice notice-info"><p>' . esc_html__( 'Bandhan Community is finishing its database setup. Please reload this page in a few seconds.', 'bandhan-community' ) . '</p></div>';
		} );
	}

	// -------------------------------------------------------------------------
	// Service container
	// -------------------------------------------------------------------------

	/**
	 * Bind a service factory into the container.
	 *
	 * @param string   $id      Service identifier.
	 * @param callable $factory Factory closure — receives $this (Plugin) as arg.
	 */
	public function bind( string $id, callable $factory ): void {
		$this->bindings[ $id ] = $factory;
	}

	/**
	 * Resolve a service from the container (singleton — resolved once).
	 *
	 * @param string $id Service identifier.
	 * @return object
	 * @throws \RuntimeException When the service is not bound.
	 */
	public function make( string $id ): object {
		if ( isset( $this->resolved[ $id ] ) ) {
			return $this->resolved[ $id ];
		}

		if ( ! isset( $this->bindings[ $id ] ) ) {
			throw new \RuntimeException(
				sprintf( 'Bandhan Community: Service "%s" is not bound in the container.', esc_html( $id ) )
			);
		}

		$this->resolved[ $id ] = ( $this->bindings[ $id ] )( $this );

		return $this->resolved[ $id ];
	}

	/**
	 * Check if a service is bound.
	 *
	 * @param string $id Service identifier.
	 */
	public function has( string $id ): bool {
		return isset( $this->bindings[ $id ] );
	}

	// -------------------------------------------------------------------------
	// Module registry
	// -------------------------------------------------------------------------

	/**
	 * Register a module.
	 *
	 * @param Module $module Module instance.
	 */
	public function register_module( Module $module ): void {
		$this->modules[ $module->get_id() ] = $module;
	}

	/**
	 * Retrieve a registered module by ID.
	 *
	 * @param string $id Module ID.
	 * @return Module|null
	 */
	public function get_module( string $id ): ?Module {
		return $this->modules[ $id ] ?? null;
	}

	/**
	 * Return all registered modules.
	 *
	 * @return array<string, Module>
	 */
	public function get_modules(): array {
		return $this->modules;
	}

	// -------------------------------------------------------------------------
	// Internals
	// -------------------------------------------------------------------------

	/**
	 * Bind all core services into the container.
	 */
	private function bind_core_services(): void {
		$this->bind( 'loader',  fn() => new Loader() );
		$this->bind( 'db',      fn() => new \BandhanCommunity\Database\DatabaseManager() );
		$this->bind( 'options', fn() => new Options() );
		$this->bind( 'assets',  fn() => new Assets( BNDC_PLUGIN_URL, BNDC_VERSION ) );
		$this->bind( 'admin',   fn( $p ) => new Admin( $p->make( 'options' ) ) );
	}

	/**
	 * Instantiate and register all free-tier modules.
	 * Pro modules are loaded separately by the Pro loader (if licensed).
	 */
	private function register_modules(): void {
		$free_modules = [
			new ProfileModule( $this ),
			new FeedModule( $this ),
			new GroupsModule( $this ),
			new ForumModule( $this ),
			new FriendsModule( $this ),
			new FollowModule( $this ),
			new MessagingModule( $this ),
			new NotificationsModule( $this ),
			new ModerationModule( $this ),
			new SearchModule( $this ),
			new AuthModule( $this ),
			new MemberSettingsModule( $this ),
			new ActivityStreamModule( $this ),
			new HashtagsModule( $this ),
			new MediaModule( $this ),
			new BirthdaysModule( $this ),
			new WordPressPostsModule( $this ),
			new BlocksModule( $this ),
			new FooterModule( $this ),
			new PrivacyModule( $this ),
			new TwoFactorModule( $this ),
			new ImportModule( $this ),
			new SetupWizard( $this ),
		];

		/**
		 * Filter the list of modules to register.
		 *
		 * Use this hook to add, remove, or replace modules.
		 *
		 * @since 1.0.0
		 * @param Module[] $free_modules Array of Module instances.
		 * @param Plugin   $plugin       The plugin instance.
		 */
		$free_modules = apply_filters( 'bndc_registered_modules', $free_modules, $this );

		foreach ( $free_modules as $module ) {
			if ( $module instanceof Module ) {
				$this->register_module( $module );
			}
		}

		// Allow Pro loader to hook in and register Pro modules.
		do_action( 'bndc_register_pro_modules', $this );
	}

	/**
	 * Set up core WordPress hooks (i18n, assets, REST API, modules).
	 */
	private function setup_hooks(): void {
		$loader = $this->make( 'loader' );

		// Load text domain.

		// Record presence for logged-in users (powers online indicators).
		$loader->add_action( 'init', $this, 'track_user_presence' );

		// Flush rewrite rules once after activation, after every module has
		// registered its rules on `init` (priority 10).
		$loader->add_action( 'init', $this, 'maybe_flush_rewrite_rules', 999 );

		// Enqueue assets.
		$assets = $this->make( 'assets' );
		$loader->add_action( 'wp_enqueue_scripts',    $assets, 'enqueue_public' );
		$loader->add_action( 'admin_enqueue_scripts', $assets, 'enqueue_admin' );

		// No-flash theme init — registered here (not inside enqueue_public) so it
		// is attached before wp_head runs and reliably fires on every load.
		$loader->add_action( 'wp_head', $assets, 'print_theme_init', 1 );

		// Admin menus and settings (WP admin only).
		if ( is_admin() ) {
			$admin = $this->make( 'admin' );
			$admin->register();
		}

		// REST API.
		$loader->add_action( 'rest_api_init', $this, 'register_rest_routes' );

		// Boot each module (modules register their own hooks here).
		foreach ( $this->modules as $module ) {
			$module->register( $loader );
		}

		// Standalone front-end dashboard (/community routes + app shell).
		( new Dashboard() )->register( $loader );

		// Page Manager: validated page assignments, missing-page warning,
		// Pages-list labels, and the shared page contract with another plugin.
		( new PageManager() )->register( $loader );

		// Run the loader (attaches all queued hooks to WordPress).
		$loader->run();
	}

	/**
	 * Flush rewrite rules once, when Activator asked for it.
	 *
	 * Activation runs before `init`, so the /members/ and /groups/ rules
	 * do not exist yet at that moment. Without this, re-activating the
	 * plugin left those URLs returning 404 until Settings → Permalinks was
	 * opened.
	 */
	public function maybe_flush_rewrite_rules(): void {
		if ( ! get_option( 'bndc_flush_rewrite_rules' ) ) {
			return;
		}

		delete_option( 'bndc_flush_rewrite_rules' );
		flush_rewrite_rules( false );
	}

	/**
	 * Record the current user's last-active timestamp.
	 *
	 * Throttled to one write per minute to avoid hammering user meta on
	 * every request. Read back via bndc_is_user_online().
	 */
	public function track_user_presence(): void {
		if ( ! is_user_logged_in() ) {
			return;
		}

		$uid  = get_current_user_id();
		$now  = time();
		$last = (int) get_user_meta( $uid, 'bndc_last_active_ts', true );

		if ( $now - $last >= MINUTE_IN_SECONDS ) {
			update_user_meta( $uid, 'bndc_last_active_ts', $now );
		}
	}

	/**
	 * Register REST API routes for all modules.
	 */
	public function register_rest_routes(): void {
		foreach ( $this->modules as $module ) {
			$module->register_rest_routes();
		}
	}

	/**
	 * Return the absolute path to the free plugin's main file.
	 *
	 * Used by modules (including Pro modules that live in the Pro plugin but
	 * receive the Plugin instance) to resolve asset URLs via plugins_url().
	 */
	public function get_file(): string {
		return BNDC_PLUGIN_FILE;
	}

	/**
	 * Return the absolute path to the free plugin's root directory (trailing slash).
	 *
	 * Used by modules to resolve asset file paths (e.g. for filemtime() cache-busting).
	 */
	public function get_path(): string {
		return BNDC_PLUGIN_DIR;
	}

	/**
	 * Prevent cloning of the singleton.
	 */
	private function __clone() {}

	/**
	 * Prevent unserialization of the singleton.
	 *
	 * @throws \RuntimeException Always.
	 */
	public function __wakeup(): void {
		throw new \RuntimeException( 'Bandhan Community Plugin instance cannot be unserialized.' );
	}
}
