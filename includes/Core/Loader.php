<?php
/**
 * Loader — collects actions and filters, then registers them all at once.
 *
 * Inspired by the loader pattern from the WordPress Plugin Boilerplate.
 * This keeps hook registration centralised and testable.
 *
 * @package BandhanCommunity\Core
 */

declare( strict_types=1 );

namespace BandhanCommunity\Core;

defined( 'ABSPATH' ) || exit;

/**
 * Class Loader
 *
 * Usage:
 *   $loader->add_action( 'init', $my_object, 'my_method' );
 *   $loader->add_filter( 'the_content', $my_object, 'filter_content', 20, 1 );
 *   $loader->run(); // registers everything with WordPress
 */
class Loader {

	/**
	 * Queued actions.
	 *
	 * @var array<int, array{hook: string, component: object, callback: string, priority: int, args: int}>
	 */
	private array $actions = [];

	/**
	 * Queued filters.
	 *
	 * @var array<int, array{hook: string, component: object, callback: string, priority: int, args: int}>
	 */
	private array $filters = [];

	/**
	 * Queue an action hook.
	 *
	 * @param string $hook      WordPress action name.
	 * @param object $component Object that owns the callback method.
	 * @param string $callback  Name of the method on $component.
	 * @param int    $priority  Hook priority (default 10).
	 * @param int    $args      Number of accepted arguments (default 1).
	 */
	public function add_action(
		string $hook,
		object $component,
		string $callback,
		int $priority = 10,
		int $args = 1
	): void {
		$this->actions[] = compact( 'hook', 'component', 'callback', 'priority', 'args' );
	}

	/**
	 * Queue a filter hook.
	 *
	 * @param string $hook      WordPress filter name.
	 * @param object $component Object that owns the callback method.
	 * @param string $callback  Name of the method on $component.
	 * @param int    $priority  Hook priority (default 10).
	 * @param int    $args      Number of accepted arguments (default 1).
	 */
	public function add_filter(
		string $hook,
		object $component,
		string $callback,
		int $priority = 10,
		int $args = 1
	): void {
		$this->filters[] = compact( 'hook', 'component', 'callback', 'priority', 'args' );
	}

	/**
	 * Register all queued hooks with WordPress.
	 *
	 * Call this once during plugin boot, after all modules have been
	 * registered via add_action() / add_filter().
	 */
	public function run(): void {
		foreach ( $this->filters as $hook ) {
			add_filter(
				$hook['hook'],
				[ $hook['component'], $hook['callback'] ],
				$hook['priority'],
				$hook['args']
			);
		}

		foreach ( $this->actions as $hook ) {
			add_action(
				$hook['hook'],
				[ $hook['component'], $hook['callback'] ],
				$hook['priority'],
				$hook['args']
			);
		}
	}

	/**
	 * Return all queued actions (useful for testing).
	 *
	 * @return array<int, array<string, mixed>>
	 */
	public function get_actions(): array {
		return $this->actions;
	}

	/**
	 * Return all queued filters (useful for testing).
	 *
	 * @return array<int, array<string, mixed>>
	 */
	public function get_filters(): array {
		return $this->filters;
	}
}
