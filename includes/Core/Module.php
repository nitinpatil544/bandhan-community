<?php
/**
 * Module contract — every Bandhan Community module must implement this interface.
 *
 * @package BandhanCommunity\Core
 */

declare( strict_types=1 );

namespace BandhanCommunity\Core;

defined( 'ABSPATH' ) || exit;

/**
 * Interface Module
 *
 * A module encapsulates one feature area (Profile, Feed, Groups, etc.).
 * It self-registers hooks via the Loader and optionally exposes REST routes.
 */
interface Module {

	/**
	 * Return the unique module identifier (e.g. "profile", "feed").
	 */
	public function get_id(): string;

	/**
	 * Register all WordPress hooks for this module.
	 *
	 * Called by Plugin::setup_hooks() during boot. Use the $loader to
	 * add actions and filters; do NOT call add_action()/add_filter() directly.
	 *
	 * @param Loader $loader The hook loader instance.
	 */
	public function register( Loader $loader ): void;

	/**
	 * Register REST API routes for this module.
	 *
	 * Called on the rest_api_init hook. Register routes using
	 * register_rest_route() inside this method.
	 */
	public function register_rest_routes(): void;
}
