<?php
/**
 * Footer Module — an admin-editable footer + copyright bar for the community.
 *
 * Renders at the bottom of the dashboard shell on every community page
 * (feed, groups, members, messages, profile, single group — standalone and
 * embedded modes alike) by hooking `bndc_dashboard_after`, which
 * dashboard.php fires inside the shell right after the 3-column grid
 * closes. That single hook is why no per-page or per-template work is
 * needed, and why the footer can never leak onto non-community pages.
 *
 * Everything is edited from Settings → Footer (Admin::register_settings()):
 *  - bndc_footer_enabled          master switch (default OFF — existing sites
 *                               look exactly the same until an admin opts in)
 *  - bndc_footer_copyright        copyright line; supports a {year} placeholder,
 *                               empty = auto "© {year} {site name}"
 *  - bndc_footer_links            JSON array of {label, url} custom links
 *  - bndc_footer_social           JSON array of {platform, url} social links
 *  - bndc_footer_contact_email / _phone / _address
 *
 * The two JSON options are only ever written through their sanitize
 * callbacks (Admin::sanitize_footer_links()/sanitize_footer_social()), so
 * every row this module reads back has already been validated — but
 * decode() below still defends against manual DB edits by treating any
 * malformed value as an empty list rather than erroring.
 *
 * @package BandhanCommunity\Modules\Footer
 */

declare( strict_types=1 );

namespace BandhanCommunity\Modules\Footer;

defined( 'ABSPATH' ) || exit;

use BandhanCommunity\Core\Loader;
use BandhanCommunity\Core\Module;
use BandhanCommunity\Core\Plugin;

class FooterModule implements Module {

	/**
	 * Social platforms an admin can pick, mapped to their sprite icon slug.
	 * Also the whitelist Admin::sanitize_footer_social() validates against —
	 * keep the two in sync via get_platforms().
	 *
	 * @var array<string, array{label:string, icon:string}>
	 */
	private const PLATFORMS = [
		'facebook'  => [ 'label' => 'Facebook',  'icon' => 'brand-facebook' ],
		'x'         => [ 'label' => 'X',         'icon' => 'brand-x' ],
		'instagram' => [ 'label' => 'Instagram', 'icon' => 'brand-instagram' ],
		'linkedin'  => [ 'label' => 'LinkedIn',  'icon' => 'brand-linkedin' ],
		'youtube'   => [ 'label' => 'YouTube',   'icon' => 'brand-youtube' ],
		'github'    => [ 'label' => 'GitHub',    'icon' => 'brand-github' ],
		'website'   => [ 'label' => 'Website',   'icon' => 'globe' ],
	];

	public function __construct( private readonly Plugin $plugin ) {}

	public function get_id(): string {
		return 'footer';
	}

	public function register( Loader $loader ): void {
		// Priority 20: after any content other modules append at default 10,
		// so the footer always sits last inside the shell.
		$loader->add_action( 'bndc_dashboard_after', $this, 'render_footer', 20 );
	}

	public function register_rest_routes(): void {
		// Intentionally empty — footer content is plain options managed via
		// the standard Settings API form (options.php), no REST needed.
	}

	/**
	 * The platform catalogue, shared with the admin UI (dropdown options)
	 * and the sanitizer (whitelist).
	 *
	 * @return array<string, array{label:string, icon:string}>
	 */
	public static function get_platforms(): array {
		return self::PLATFORMS;
	}

	// -------------------------------------------------------------------------
	// Rendering
	// -------------------------------------------------------------------------

	/**
	 * Render the footer partial at the bottom of the dashboard shell.
	 * No-op when disabled or when every section is empty.
	 */
	public function render_footer(): void {
		if ( ! (bool) get_option( 'bndc_footer_enabled', false ) ) {
			return;
		}

		$data = $this->get_footer_data();

		// All-empty guard: copyright always has the auto-fallback, so the
		// footer is only "empty" if an admin blanked it AND set nothing else.
		if ( '' === $data['copyright'] && ! $data['links'] && ! $data['social'] && ! $data['contact'] ) {
			return;
		}

		/**
		 * Short-circuit or replace the footer HTML entirely.
		 *
		 * Return a non-null string to output it instead of the template.
		 *
		 * @since 1.9.0
		 * @param string|null          $html Null to render the default template.
		 * @param array<string,mixed>  $data The assembled footer data.
		 */
		$html = apply_filters( 'bndc_footer_html', null, $data );
		if ( is_string( $html ) ) {
			echo $html; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- developer-supplied override.
			return;
		}

		/**
		 * Fires just before the footer template renders.
		 *
		 * @since 1.9.0
		 * @param array<string,mixed> $data The assembled footer data.
		 */
		do_action( 'bndc_footer_before', $data );

		bndc_get_template( 'partials/footer.php', [ 'bndc_footer' => $data ] );

		/**
		 * Fires just after the footer template renders.
		 *
		 * @since 1.9.0
		 * @param array<string,mixed> $data The assembled footer data.
		 */
		do_action( 'bndc_footer_after', $data );
	}

	/**
	 * Assemble everything the template needs from the stored options.
	 *
	 * @return array{
	 *   copyright: string,
	 *   links: array<int, array{label:string, url:string}>,
	 *   social: array<int, array{platform:string, url:string, icon:string, label:string}>,
	 *   contact: array<string, string>
	 * }
	 */
	public function get_footer_data(): array {
		$copyright = trim( (string) get_option( 'bndc_footer_copyright', '' ) );
		if ( '' === $copyright ) {
			/* translators: 1: current year, 2: site name */
			$copyright = sprintf( __( '© %1$s %2$s. All rights reserved.', 'bandhan-community' ), gmdate( 'Y' ), get_bloginfo( 'name' ) );
		} else {
			// {year} placeholder → always-current year, so the line never goes
			// stale in January. Case-insensitive to forgive {Year}/{YEAR}.
			$copyright = str_ireplace( '{year}', gmdate( 'Y' ), $copyright );
		}

		$links  = $this->decode_list( (string) get_option( 'bndc_footer_links', '' ), [ 'label', 'url' ] );
		$social = [];
		foreach ( $this->decode_list( (string) get_option( 'bndc_footer_social', '' ), [ 'platform', 'url' ] ) as $row ) {
			$platform = (string) $row['platform'];
			if ( ! isset( self::PLATFORMS[ $platform ] ) ) {
				continue; // Unknown platform (stale row after a whitelist change) — skip, never fatal.
			}
			$social[] = [
				'platform' => $platform,
				'url'      => (string) $row['url'],
				'icon'     => self::PLATFORMS[ $platform ]['icon'],
				'label'    => self::PLATFORMS[ $platform ]['label'],
			];
		}

		$contact = array_filter( [
			'email'   => sanitize_email( (string) get_option( 'bndc_footer_contact_email', '' ) ),
			'phone'   => trim( (string) get_option( 'bndc_footer_contact_phone', '' ) ),
			'address' => trim( (string) get_option( 'bndc_footer_contact_address', '' ) ),
		] );

		return [
			'copyright' => $copyright,
			'links'     => $links,
			'social'    => $social,
			'contact'   => $contact,
		];
	}

	/**
	 * Decode a JSON list option into a clean array of rows, tolerating any
	 * malformed/manually-edited value (returns [] instead of erroring).
	 *
	 * @param string   $json          The raw option value.
	 * @param string[] $required_keys Keys every row must have non-empty.
	 * @return array<int, array<string, string>>
	 */
	private function decode_list( string $json, array $required_keys ): array {
		if ( '' === trim( $json ) ) {
			return [];
		}

		$decoded = json_decode( $json, true );
		if ( ! is_array( $decoded ) ) {
			return [];
		}

		$rows = [];
		foreach ( $decoded as $row ) {
			if ( ! is_array( $row ) ) {
				continue;
			}
			$clean = [];
			foreach ( $required_keys as $key ) {
				$value = isset( $row[ $key ] ) && is_scalar( $row[ $key ] ) ? trim( (string) $row[ $key ] ) : '';
				if ( '' === $value ) {
					continue 2; // Row is incomplete — drop it.
				}
				$clean[ $key ] = $value;
			}
			$rows[] = $clean;
		}

		return $rows;
	}
}
