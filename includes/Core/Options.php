<?php
/**
 * Options — typed wrapper around WordPress get_option / update_option.
 *
 * @package BandhanCommunity\Core
 */

declare( strict_types=1 );

namespace BandhanCommunity\Core;

defined( 'ABSPATH' ) || exit;

/**
 * Class Options
 *
 * Centralises all plugin option reads and writes so keys are never
 * scattered across the codebase as raw strings.
 */
class Options {

	/**
	 * Get a plugin option with an optional default.
	 *
	 * @param string $key     Option key (without 'bndc_' prefix — it is added automatically).
	 * @param mixed  $default Default value if option does not exist.
	 * @return mixed
	 */
	public function get( string $key, mixed $default = false ): mixed {
		return get_option( 'bndc_' . $key, $default );
	}

	/**
	 * Update a plugin option.
	 *
	 * @param string $key   Option key (without 'bndc_' prefix).
	 * @param mixed  $value Value to store.
	 */
	public function set( string $key, mixed $value ): bool {
		return update_option( 'bndc_' . $key, $value );
	}

	/**
	 * Delete a plugin option.
	 *
	 * @param string $key Option key (without 'bndc_' prefix).
	 */
	public function delete( string $key ): bool {
		return delete_option( 'bndc_' . $key );
	}

	// -------------------------------------------------------------------------
	// Typed convenience getters.
	// -------------------------------------------------------------------------

	public function get_string( string $key, string $default = '' ): string {
		return (string) $this->get( $key, $default );
	}

	public function get_int( string $key, int $default = 0 ): int {
		return (int) $this->get( $key, $default );
	}

	public function get_bool( string $key, bool $default = false ): bool {
		return (bool) $this->get( $key, $default );
	}

	/**
	 * @return array<mixed>
	 */
	public function get_array( string $key, array $default = [] ): array {
		$value = $this->get( $key, $default );
		return is_array( $value ) ? $value : $default;
	}

	// -------------------------------------------------------------------------
	// Commonly accessed options as named methods.
	// -------------------------------------------------------------------------

	public function feed_posts_per_page(): int {
		return $this->get_int( 'feed_posts_per_page', 20 );
	}

	public function max_post_length(): int {
		return $this->get_int( 'max_post_length', 5000 );
	}

	public function allow_registration(): bool {
		return $this->get_bool( 'allow_registration', true );
	}

	public function profile_bio_limit(): int {
		return $this->get_int( 'profile_bio_limit', 200 );
	}

	public function avatar_max_size_kb(): int {
		return $this->get_int( 'avatar_max_size_kb', 2048 );
	}

	public function default_privacy(): string {
		return $this->get_string( 'default_privacy', 'public' );
	}

	public function group_limit_per_member(): int {
		return $this->get_int( 'group_limit_per_member', 0 );
	}

	public function group_max_members(): int {
		return $this->get_int( 'group_max_members', 0 );
	}

	public function allow_private_groups(): bool {
		return $this->get_bool( 'allow_private_groups', true );
	}

	public function email_notifications_enabled(): bool {
		return $this->get_bool( 'email_notifications', true );
	}

	public function profanity_filter_enabled(): bool {
		return $this->get_bool( 'profanity_filter_enabled', true );
	}

	/**
	 * @return string[]
	 */
	public function profanity_list(): array {
		return $this->get_array( 'profanity_list', [] );
	}

	public function page_id( string $page_slug ): int {
		return $this->get_int( 'page_' . $page_slug, 0 );
	}
}
