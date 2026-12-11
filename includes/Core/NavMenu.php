<?php
/**
 * NavMenu — the community's header and sidebar menus, editable by an admin.
 *
 * Two menus, both stored in one option:
 *
 *   header   the centre bar (Feed / Members / Groups by default)
 *   sidebar  the left column (every section by default)
 *
 * Each is an ordered list of entries. An entry is either a *built-in* section
 * (type "section", keyed to Dashboard::sections()) or a *custom link*
 * (type "custom"). Built-ins can be reordered and hidden but not deleted, since
 * their pages exist whether or not a link points at them; custom links can be
 * added, edited, reordered, hidden and deleted.
 *
 * DEFAULTS ARE THE CURRENT BEHAVIOUR
 * ----------------------------------
 * With nothing saved, items() returns exactly what the templates used to build
 * by hand, so installing this changes nothing on a site until an admin opens the
 * Menus tab and saves.
 *
 * STORED LISTS ARE RECONCILED, NOT TRUSTED
 * ----------------------------------------
 * The sections that exist change underneath a saved list: a module is switched
 * off, a Pro module adds one, a section is removed by a filter. So every read
 * merges the saved list against the live sections — a saved section that no
 * longer exists is dropped, and a live one the list has never seen is appended
 * (to the sidebar; the header stays curated, because it has room for only a few
 * and an admin who trimmed it did so deliberately).
 *
 * @package BandhanCommunity\Core
 * @since   1.0.0
 */

declare( strict_types=1 );

namespace BandhanCommunity\Core;

defined( 'ABSPATH' ) || exit;

class NavMenu {

	public const OPTION = 'bndc_nav_menu';

	/** Sections shown in the header when nothing has been saved. */
	public const DEFAULT_HEADER = [ 'feed', 'members', 'groups' ];

	/**
	 * Hard limits. The header is a single centred row with no overflow handling,
	 * and an unbounded option is an unbounded autoloaded blob.
	 */
	public const MAX_HEADER = 6;
	public const MAX_SIDEBAR = 20;
	public const MAX_CUSTOM  = 20;
	public const MAX_LABEL   = 40;

	public const LOCATIONS = [ 'header', 'sidebar' ];

	/** Who sees a custom link — the keys; see visibility_labels() for the text. */
	public const VISIBILITY = [ 'everyone' => true, 'logged_in' => true, 'logged_out' => true, 'admins' => true ];

	/**
	 * Translated labels for the visibility choices. A method rather than a
	 * constant because __() cannot run in a constant expression, and an
	 * untranslated constant would never reach a translator.
	 *
	 * @return array<string,string>
	 */
	public static function visibility_labels(): array {
		return [
			'everyone'   => __( 'Everyone', 'bandhan-community' ),
			'logged_in'  => __( 'Logged-in members', 'bandhan-community' ),
			'logged_out' => __( 'Visitors (logged out)', 'bandhan-community' ),
			'admins'     => __( 'Administrators', 'bandhan-community' ),
		];
	}

	/** Memoised per request: the templates ask for two menus on every page. */
	private static ?array $stored = null;

	// -------------------------------------------------------------------------
	// Reading
	// -------------------------------------------------------------------------

	/**
	 * The menu for one location, ready to render.
	 *
	 * @param string $location 'header' or 'sidebar'.
	 * @param array  $sections Dashboard::sections() — passed in so a template that
	 *                         was handed its own section map stays authoritative.
	 * @return array<int,array{key:string,label:string,icon:string,custom:bool,url:string,new_tab:bool}>
	 *         For built-in sections 'url' is '' and the caller builds it with
	 *         Dashboard::url(), which owns the dedicated-page logic.
	 */
	public static function items( string $location, array $sections ): array {
		if ( ! in_array( $location, self::LOCATIONS, true ) ) {
			return [];
		}

		$out = [];

		foreach ( self::entries( $location, $sections ) as $entry ) {
			if ( ! empty( $entry['hidden'] ) ) {
				continue;
			}

			if ( 'section' === $entry['type'] ) {
				$section = $sections[ $entry['key'] ] ?? null;

				if ( ! $section ) {
					continue;
				}

				$out[] = [
					'key'     => (string) $entry['key'],
					'label'   => (string) $section['label'],
					'icon'    => (string) $section['icon'],
					'custom'  => false,
					'url'     => '',
					'new_tab' => false,
				];

				continue;
			}

			if ( ! self::can_see( (string) ( $entry['visibility'] ?? 'everyone' ) ) ) {
				continue;
			}

			$out[] = [
				'key'     => (string) $entry['id'],
				'label'   => (string) $entry['label'],
				'icon'    => (string) $entry['icon'],
				'custom'  => true,
				'url'     => (string) $entry['url'],
				'new_tab' => ! empty( $entry['new_tab'] ),
			];
		}

		/**
		 * Filters a resolved community menu.
		 *
		 * Runs after the admin's choices are applied, so code can still add or
		 * remove an item. Entries need the keys shown above; a custom entry needs
		 * a valid 'url'.
		 *
		 * @since 1.0.0
		 * @param array  $out      Resolved items.
		 * @param string $location 'header' or 'sidebar'.
		 */
		$filtered = apply_filters( 'bndc_nav_menu_items', $out, $location );

		return is_array( $filtered ) ? $filtered : $out;
	}

	/**
	 * The editable entries for a location, reconciled with the live sections.
	 * This is what the admin screen shows, hidden ones included.
	 *
	 * @return array<int,array<string,mixed>>
	 */
	public static function entries( string $location, array $sections ): array {
		$saved   = self::stored();
		$list    = isset( $saved[ $location ] ) && is_array( $saved[ $location ] ) ? $saved[ $location ] : null;
		$entries = [];
		$seen    = [];

		if ( null === $list ) {
			// Nothing saved: the defaults, which are today's hardcoded menus.
			$keys = 'header' === $location ? self::DEFAULT_HEADER : array_keys( $sections );

			foreach ( $keys as $key ) {
				if ( isset( $sections[ $key ] ) ) {
					$entries[] = [ 'type' => 'section', 'key' => $key, 'hidden' => false ];
				}
			}

			return $entries;
		}

		foreach ( $list as $entry ) {
			if ( ! is_array( $entry ) ) {
				continue;
			}

			if ( 'section' === ( $entry['type'] ?? '' ) ) {
				$key = (string) ( $entry['key'] ?? '' );

				// Gone from the live sections (module off, filtered out): drop it
				// rather than render a link to nothing. If the section returns,
				// it comes back through the append below.
				if ( '' === $key || ! isset( $sections[ $key ] ) || isset( $seen[ 'section:' . $key ] ) ) {
					continue;
				}

				$seen[ 'section:' . $key ] = true;
				$entries[]                 = [ 'type' => 'section', 'key' => $key, 'hidden' => ! empty( $entry['hidden'] ) ];
				continue;
			}

			if ( 'custom' === ( $entry['type'] ?? '' ) && ! empty( $entry['id'] ) && ! isset( $seen[ 'custom:' . $entry['id'] ] ) ) {
				$seen[ 'custom:' . $entry['id'] ] = true;
				$entries[]                        = $entry;
			}
		}

		// A live section the saved list has never mentioned: the sidebar picks it
		// up so a newly enabled module is reachable; the header does not.
		if ( 'sidebar' === $location ) {
			foreach ( array_keys( $sections ) as $key ) {
				if ( ! isset( $seen[ 'section:' . $key ] ) ) {
					$entries[] = [ 'type' => 'section', 'key' => $key, 'hidden' => false ];
				}
			}
		}

		return $entries;
	}

	/** The raw saved option, memoised. */
	private static function stored(): array {
		if ( null === self::$stored ) {
			$value        = get_option( self::OPTION, [] );
			self::$stored = is_array( $value ) ? $value : [];
		}

		return self::$stored;
	}

	/** Drop the memo — after a save, and for tests. */
	public static function flush(): void {
		self::$stored = null;
	}

	// -------------------------------------------------------------------------
	// Visibility
	// -------------------------------------------------------------------------

	/**
	 * Whether the current visitor may see a custom link.
	 *
	 * Display filtering, not access control: it decides whether a link is *shown*.
	 * The page the link points at still enforces its own permissions, which is
	 * where they belong — hiding a link has never protected a URL.
	 */
	public static function can_see( string $visibility ): bool {
		return match ( $visibility ) {
			'logged_in'  => is_user_logged_in(),
			'logged_out' => ! is_user_logged_in(),
			'admins'     => current_user_can( 'manage_options' ),
			default      => true,
		};
	}

	// -------------------------------------------------------------------------
	// Writing — everything here treats its input as hostile
	// -------------------------------------------------------------------------

	/**
	 * Turn submitted form data into a clean, bounded option value.
	 *
	 * Expects, per location, a list of rows in submitted (i.e. on-screen) order:
	 *
	 *   [ 'type' => 'section', 'key' => 'feed', 'hidden' => '1' ]
	 *   [ 'type' => 'custom', 'id' => '', 'label' => …, 'url' => …, 'icon' => …,
	 *     'visibility' => …, 'new_tab' => '1', 'hidden' => '1' ]
	 *
	 * Nothing from the request survives unvalidated: labels are stripped and
	 * length-capped, URLs go through a protocol allow-list, icons must exist in the
	 * sprite, visibility must be a known value, section keys must be real sections,
	 * and counts are capped. A row that fails validation is *dropped*, not repaired
	 * — a half-valid link is worse than a missing one — and reported in $errors.
	 *
	 * @param array<string,mixed> $input    The submitted rows, keyed by location.
	 * @param array               $sections Live sections.
	 * @param string[]            $errors   Filled with human-readable problems.
	 */
	public static function sanitize( array $input, array $sections, array &$errors = [] ): array {
		$clean = [];

		foreach ( self::LOCATIONS as $location ) {
			$rows  = isset( $input[ $location ] ) && is_array( $input[ $location ] ) ? array_values( $input[ $location ] ) : [];
			$limit = 'header' === $location ? self::MAX_HEADER : self::MAX_SIDEBAR;
			$list  = [];
			$seen  = [];

			foreach ( $rows as $row ) {
				if ( ! is_array( $row ) ) {
					continue;
				}

				$type   = isset( $row['type'] ) ? (string) $row['type'] : '';
				$hidden = ! empty( $row['hidden'] );

				if ( 'section' === $type ) {
					$key = sanitize_key( (string) ( $row['key'] ?? '' ) );

					if ( '' === $key || ! isset( $sections[ $key ] ) || isset( $seen[ 'section:' . $key ] ) ) {
						continue;
					}

					$seen[ 'section:' . $key ] = true;
					$list[]                    = [ 'type' => 'section', 'key' => $key, 'hidden' => $hidden ];
					continue;
				}

				if ( 'custom' !== $type ) {
					continue;
				}

				$label = self::clean_label( (string) ( $row['label'] ?? '' ) );
				$url   = self::clean_url( (string) ( $row['url'] ?? '' ) );

				// A completely blank row is the unused "add" template — not an error.
				if ( '' === $label && '' === trim( (string) ( $row['url'] ?? '' ) ) ) {
					continue;
				}

				if ( '' === $label ) {
					$errors[] = __( 'A link was skipped because it has no label.', 'bandhan-community' );
					continue;
				}

				if ( '' === $url ) {
					$errors[] = sprintf(
						/* translators: %s: link label */
						__( '"%s" was skipped: its link must start with https://, http://, mailto:, tel: or a single /.', 'bandhan-community' ),
						$label
					);
					continue;
				}

				$id = isset( $row['id'] ) ? sanitize_key( (string) $row['id'] ) : '';

				// Ids are generated here, never accepted blind: a client-chosen id
				// would let one row overwrite another.
				if ( '' === $id || isset( $seen[ 'custom:' . $id ] ) ) {
					$id = 'c_' . wp_generate_password( 8, false, false );
				}

				$visibility = isset( $row['visibility'] ) ? (string) $row['visibility'] : 'everyone';

				$seen[ 'custom:' . $id ] = true;
				$list[]                  = [
					'type'       => 'custom',
					'id'         => strtolower( $id ),
					'label'      => $label,
					'url'        => $url,
					'icon'       => self::clean_icon( (string) ( $row['icon'] ?? '' ) ),
					'visibility' => isset( self::VISIBILITY[ $visibility ] ) ? $visibility : 'everyone',
					'new_tab'    => ! empty( $row['new_tab'] ),
					'hidden'     => $hidden,
				];
			}

			if ( count( $list ) > $limit ) {
				$errors[] = sprintf(
					/* translators: 1: menu name, 2: maximum item count */
					__( 'The %1$s menu holds at most %2$d items; the extras were removed.', 'bandhan-community' ),
					'header' === $location ? __( 'header', 'bandhan-community' ) : __( 'sidebar', 'bandhan-community' ),
					$limit
				);
				$list = array_slice( $list, 0, $limit );
			}

			$clean[ $location ] = $list;
		}

		return $clean;
	}

	/** Persist a value already returned by sanitize(). */
	public static function save( array $clean ): void {
		// autoload yes: both menus are read on every community page, so a second
		// query to fetch them lazily would cost more than keeping them hot.
		update_option( self::OPTION, $clean, true );
		self::flush();
	}

	/** Back to defaults. */
	public static function reset(): void {
		delete_option( self::OPTION );
		self::flush();
	}

	// -------------------------------------------------------------------------
	// Field validation
	// -------------------------------------------------------------------------

	public static function clean_label( string $label ): string {
		$label = trim( sanitize_text_field( $label ) );

		return mb_substr( $label, 0, self::MAX_LABEL );
	}

	/**
	 * Accept a web address, a site-relative path, mailto: or tel: — nothing else.
	 *
	 * esc_url_raw() with an explicit protocol list is what removes javascript:,
	 * data: and vbscript: — including the obfuscated forms (embedded whitespace,
	 * entity-encoded colons) that a naive prefix check misses. A bare path like
	 * "/forum/" is resolved against the site so it still works if the site moves.
	 */
	public static function clean_url( string $url ): string {
		$url = trim( $url );

		if ( '' === $url ) {
			return '';
		}

		// Site-relative: must be a single leading slash. "//evil.example" is a
		// protocol-relative URL that leaves the site, so it is not relative.
		if ( 0 === strpos( $url, '/' ) && 0 !== strpos( $url, '//' ) ) {
			$url = home_url( $url );
		}

		// Require the admin to say what they mean. esc_url_raw() "helpfully" turns
		// any scheme-less string into http://<string>, so a path typed without its
		// leading slash — "forum/" — would silently become a link to a host named
		// "forum". A link that goes somewhere unintended is worse than one that is
		// refused with a message, so refuse anything that is not clearly a full
		// address (after the relative-path rewrite above).
		if ( ! preg_match( '#^(https?://|mailto:|tel:)#i', $url ) ) {
			return '';
		}

		$clean = esc_url_raw( $url, [ 'http', 'https', 'mailto', 'tel' ] );

		if ( '' === $clean ) {
			return '';
		}

		$parts = wp_parse_url( $clean );

		if ( empty( $parts['scheme'] ) ) {
			return '';
		}

		if ( in_array( $parts['scheme'], [ 'http', 'https' ], true ) && empty( $parts['host'] ) ) {
			return '';
		}

		return $clean;
	}

	/** Only icons the sprite actually contains; anything else falls back. */
	public static function clean_icon( string $icon ): string {
		$icon = sanitize_key( $icon );

		return in_array( $icon, self::icons(), true ) ? $icon : 'external';
	}

	/**
	 * Icons offered in the picker: the neutral, general-purpose ones from the
	 * sprite. Brand and state icons (heart-filled, check-circle) are left out —
	 * they read wrongly as a menu entry.
	 *
	 * @return string[]
	 */
	public static function icons(): array {
		return [
			'home', 'user', 'users', 'mail', 'bell', 'search', 'calendar', 'star',
			'bookmark', 'globe', 'external', 'info', 'map-pin', 'image', 'camera',
			'sparkles', 'shield', 'flag', 'phone', 'settings', 'pencil', 'comment',
			'layout-board', 'poll', 'send', 'paperclip', 'smartphone', 'eye',
		];
	}

	// -------------------------------------------------------------------------
	// Rendering helper
	// -------------------------------------------------------------------------

	/**
	 * Whether a custom link points at the page being viewed, for the active style.
	 * Compares scheme-less host + path, ignoring query and fragment, so
	 * "/forum/" is active on "/forum/?page=2" but a link to "/" is not active
	 * everywhere.
	 */
	public static function is_current( string $url ): bool {
		$link = wp_parse_url( $url );

		if ( empty( $link['host'] ) || empty( $_SERVER['REQUEST_URI'] ) ) {
			return false;
		}

		$home = wp_parse_url( home_url() );

		if ( ( $home['host'] ?? '' ) !== $link['host'] ) {
			return false;
		}

		$here = wp_parse_url( esc_url_raw( wp_unslash( (string) $_SERVER['REQUEST_URI'] ) ) );

		return untrailingslashit( (string) ( $link['path'] ?? '' ) ) === untrailingslashit( (string) ( $here['path'] ?? '' ) )
			&& '' !== untrailingslashit( (string) ( $link['path'] ?? '' ) );
	}
}
