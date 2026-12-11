<?php
/**
 * SourceInfo — what a detection actually found.
 *
 * A source is identified by the *tables in the database*, not by an active
 * plugin. People routinely deactivate the old community plugin before
 * migrating, and an importer that then reported "nothing to import" would be
 * actively unhelpful at exactly the wrong moment. So the prefix is the primary
 * fact here; the version is best-effort and may be null.
 *
 * @package BandhanCommunity\Import
 * @since   1.0.0
 */

declare( strict_types=1 );

namespace BandhanCommunity\Import;

defined( 'ABSPATH' ) || exit;

final class SourceInfo {

	/**
	 * @param string      $id      Adapter id, e.g. 'buddypress'.
	 * @param string      $label   Human name, possibly including the version.
	 * @param string      $prefix  Table prefix the source's tables live on.
	 * @param string|null $version Detected version, or null when unknowable.
	 * @param array<string,mixed> $meta Anything the adapter wants to carry
	 *                                  forward, e.g. active components.
	 */
	public function __construct(
		public readonly string $id,
		public readonly string $label,
		public readonly string $prefix,
		public readonly ?string $version = null,
		public readonly array $meta = []
	) {}

	/**
	 * Label with the version appended when one was found.
	 *
	 * Shown in the admin so an operator can confirm the importer found what
	 * they expected before committing to a run — "BuddyPress 12.4" is a very
	 * different reassurance from "BuddyPress".
	 */
	public function display(): string {
		return null !== $this->version && '' !== $this->version
			? $this->label . ' ' . $this->version
			: $this->label;
	}

	/**
	 * @return array<string,mixed>
	 */
	public function to_array(): array {
		return [
			'id'      => $this->id,
			'label'   => $this->label,
			'display' => $this->display(),
			'prefix'  => $this->prefix,
			'version' => $this->version,
			'meta'    => $this->meta,
		];
	}
}
