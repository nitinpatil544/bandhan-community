<?php
/**
 * ImportModule — admin screen and REST endpoints for the BuddyPress importer.
 *
 * The menu entry only appears when source tables are actually present, so a
 * site that has never run BuddyPress is not offered a migration it cannot use.
 *
 * @package BandhanCommunity\Import
 */

declare( strict_types=1 );

namespace BandhanCommunity\Import;

defined( 'ABSPATH' ) || exit;

use BandhanCommunity\Core\Loader;
use BandhanCommunity\Core\Module;
use BandhanCommunity\Core\Plugin;

class ImportModule implements Module {

	public function __construct( private readonly Plugin $plugin ) {}

	public function get_id(): string {
		return 'import';
	}

	public function register( Loader $loader ): void {
		$loader->add_action( 'admin_menu', $this, 'register_menu', 20 );

		// Built-in source adapters go through the same public filter a third
		// party would use, so nothing here gets a private path into the
		// registry that an external adapter could not also take.
		$loader->add_filter( 'bndc_migration_sources', $this, 'register_sources' );
	}

	/**
	 * @param array<int|string,\BandhanCommunity\Import\SourceAdapter> $sources
	 * @return array<int|string,\BandhanCommunity\Import\SourceAdapter>
	 */
	public function register_sources( array $sources ): array {
		// Order here is irrelevant — the registry sorts by detect_priority(),
		// which is what keeps a BuddyBoss site from being claimed by the
		// BuddyPress adapter it is a fork of.
		$sources[] = new \BandhanCommunity\Import\Sources\BuddyPressAdapter();
		$sources[] = new \BandhanCommunity\Import\Sources\BuddyBossAdapter();

		return $sources;
	}

	public function register_menu(): void {
		// Probing runs a SHOW TABLES on every admin page load, so keep it cheap
		// and cached for the request. It is skipped entirely for users who
		// could not act on it anyway.
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}

		$probe = new SchemaProbe();
		if ( ! $probe->is_available() ) {
			return;
		}

		add_submenu_page(
			'bandhan-community',
			__( 'Import', 'bandhan-community' ),
			__( 'Import', 'bandhan-community' ),
			'manage_options',
			'bndc-import',
			[ $this, 'render' ]
		);
	}

	public function render(): void {
		require BNDC_PLUGIN_DIR . 'admin/views/import.php';
	}

	// -------------------------------------------------------------------------
	// REST
	// -------------------------------------------------------------------------

	public function register_rest_routes(): void {
		register_rest_route( BNDC_REST_NS, '/import/status', [
			[
				'methods'             => \WP_REST_Server::READABLE,
				'callback'            => [ $this, 'rest_status' ],
				'permission_callback' => [ $this, 'can_import' ],
			],
		] );

		register_rest_route( BNDC_REST_NS, '/import/start', [
			[
				'methods'             => \WP_REST_Server::CREATABLE,
				'callback'            => [ $this, 'rest_start' ],
				'permission_callback' => [ $this, 'can_import' ],
			],
		] );

		register_rest_route( BNDC_REST_NS, '/import/batch', [
			[
				'methods'             => \WP_REST_Server::CREATABLE,
				'callback'            => [ $this, 'rest_batch' ],
				'permission_callback' => [ $this, 'can_import' ],
			],
		] );

		register_rest_route( BNDC_REST_NS, '/import/stop', [
			[
				'methods'             => \WP_REST_Server::CREATABLE,
				'callback'            => [ $this, 'rest_stop' ],
				'permission_callback' => [ $this, 'can_import' ],
			],
		] );

		register_rest_route( BNDC_REST_NS, '/import/rollback', [
			[
				'methods'             => \WP_REST_Server::CREATABLE,
				'callback'            => [ $this, 'rest_rollback' ],
				'permission_callback' => [ $this, 'can_import' ],
			],
		] );
	}

	/**
	 * Importing writes to every content table and can delete on rollback, so it
	 * is restricted to full administrators rather than anyone who can moderate.
	 */
	public function can_import(): bool|\WP_Error {
		if ( ! current_user_can( 'manage_options' ) ) {
			return new \WP_Error(
				'bndc_forbidden',
				__( 'You do not have permission to run an import.', 'bandhan-community' ),
				[ 'status' => 403 ]
			);
		}

		return true;
	}

	public function rest_status( \WP_REST_Request $request ): \WP_REST_Response {
		$runner = new ImportRunner();

		return rest_ensure_response( [
			'success' => true,
			'data'    => [
				'dry_run' => $runner->dry_run(),
				'state'   => $runner->state(),
				'summary' => $runner->map()->summary(),
			],
		] );
	}

	public function rest_start( \WP_REST_Request $request ): \WP_REST_Response {
		$runner = new ImportRunner();
		$runner->start();

		return rest_ensure_response( [ 'success' => true, 'data' => $runner->run_batch() ] );
	}

	public function rest_batch( \WP_REST_Request $request ): \WP_REST_Response {
		$runner = new ImportRunner();

		return rest_ensure_response( [ 'success' => true, 'data' => $runner->run_batch() ] );
	}

	public function rest_stop( \WP_REST_Request $request ): \WP_REST_Response {
		$runner = new ImportRunner();
		$runner->stop();

		return rest_ensure_response( [ 'success' => true ] );
	}

	public function rest_rollback( \WP_REST_Request $request ): \WP_REST_Response {
		$runner = new ImportRunner();
		$runner->stop();

		return rest_ensure_response( [ 'success' => true, 'data' => $runner->rollback_batch() ] );
	}
}
