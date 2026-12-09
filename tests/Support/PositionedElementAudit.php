<?php
/**
 * Static audit: does any ancestor break a positioned descendant?
 *
 * Why this exists
 * ---------------
 * A rounded-panel tweak put `overflow: hidden` on .bc-dashboard--boxed. Any
 * overflow value other than `visible` turns an element into a scroll container,
 * and `position: sticky` resolves its offsets against the nearest scroll
 * container rather than the viewport — so the dashboard's sticky topbar and
 * both sticky sidebar columns silently stopped sticking. Boxed is the default
 * layout, so every dashboard page was affected.
 *
 * Nothing in the markup was wrong and nothing threw. The defect lived in the
 * relationship between a declaration on an ancestor and a declaration on a
 * descendant, in different files. This audit encodes that relationship so the
 * next one fails a test instead of shipping.
 *
 * It takes file CONTENTS rather than reading the disk, so the same code path
 * can be pointed at a synthetic fixture. PositionedElementTest uses that to
 * prove the audit still detects the original bug — without it, a refactor could
 * quietly turn this into a check that always passes.
 *
 * @package BandhanCommunity\Tests\Support
 */

declare( strict_types=1 );

namespace BandhanCommunity\Tests\Support;

final class PositionedElementAudit {

	/** Placeholder standing in for a PHP region inside markup. */
	private const PHP_MARK = "\x00php\x00";

	/** Values of `overflow` that do NOT create a scroll container. */
	private const OVERFLOW_SAFE = [ 'visible', 'clip', 'initial', 'unset', 'revert' ];

	/** Properties that make an element the containing block for fixed children. */
	private const FIXED_CONTAINING_BLOCK = [
		'transform',
		'translate',
		'rotate',
		'scale',
		'perspective',
		'filter',
		'backdrop-filter',
		'container-type',
	];

	/** Values that leave a property inert. */
	private const NEUTRAL = [ '', 'none', 'initial', 'unset', 'revert', 'normal', 'auto' ];

	/**
	 * @param array<string,string> $css       Path => stylesheet source.
	 * @param array<string,string> $templates Path => PHP template source.
	 */
	public function __construct(
		private array $css,
		private array $templates
	) {}

	/**
	 * Build an audit from a plugin directory on disk.
	 *
	 * @param string $dir Plugin root, with trailing slash.
	 */
	public static function fromPlugin( string $dir ): self {
		$css = [];
		foreach ( [ 'public/assets/css/*.css', 'admin/assets/css/*.css' ] as $pattern ) {
			foreach ( glob( $dir . $pattern ) ?: [] as $file ) {
				$css[ str_replace( $dir, '', $file ) ] = (string) file_get_contents( $file );
			}
		}

		$templates = [];
		foreach ( [ 'public/views', 'admin/views' ] as $base ) {
			$templates += self::readTemplates( $dir, $base );
		}

		return new self( $css, $templates );
	}

	/**
	 * @return array<string,string>
	 */
	private static function readTemplates( string $dir, string $base ): array {
		$out  = [];
		$path = $dir . $base;
		if ( ! is_dir( $path ) ) {
			return $out;
		}

		$it = new \RecursiveIteratorIterator( new \RecursiveDirectoryIterator( $path ) );
		foreach ( $it as $file ) {
			if ( $file->isFile() && 'php' === $file->getExtension() ) {
				$rel         = str_replace( $dir, '', $file->getPathname() );
				$out[ $rel ] = (string) file_get_contents( $file->getPathname() );
			}
		}

		return $out;
	}

	// ---------------------------------------------------------------- CSS side

	/**
	 * Classes on the SUBJECT of a selector — the last compound only.
	 *
	 * `.a .b { overflow: hidden }` styles .b, not .a. Crediting every class in
	 * the selector makes an ancestor appear to carry its descendant's
	 * declarations, which is a prolific source of false positives.
	 *
	 * @return string[]
	 */
	public static function subjectClasses( string $selector ): array {
		$out = [];
		foreach ( explode( ',', $selector ) as $part ) {
			$part = trim( $part );
			if ( '' === $part ) {
				continue;
			}

			$compounds = preg_split( '/\s*[>+~]\s*|\s+/', $part ) ?: [];
			$last      = (string) end( $compounds );

			if ( preg_match_all( '/\.([A-Za-z0-9_-]+)/', $last, $m ) ) {
				$out = array_merge( $out, $m[1] );
			}
		}

		return array_values( array_unique( $out ) );
	}

	/**
	 * Split a declaration into [ property, value ].
	 *
	 * Done by explicit split rather than a lookahead: a pattern like
	 * `^transform\s*:\s*(?!none\b)` happily matches "transform: none", because
	 * `\s*` gives the space back so the lookahead tests " none" instead.
	 *
	 * @return array{0:?string,1:?string}
	 */
	public static function splitDecl( string $decl ): array {
		if ( ! preg_match( '/^([-\w]+)\s*:\s*(.*)$/s', trim( $decl ), $m ) ) {
			return [ null, null ];
		}

		$value = strtolower( trim( str_replace( '!important', '', $m[2] ) ) );

		return [ strtolower( $m[1] ), $value ];
	}

	/** Does this declaration stop a descendant from sticking to the viewport? */
	public static function breaksSticky( string $decl ): bool {
		[ $prop, $value ] = self::splitDecl( $decl );

		if ( in_array( $prop, [ 'overflow', 'overflow-x', 'overflow-y' ], true ) ) {
			foreach ( preg_split( '/\s+/', (string) $value ) ?: [] as $token ) {
				if ( '' !== $token && ! in_array( $token, self::OVERFLOW_SAFE, true ) ) {
					return true;
				}
			}
			return false;
		}

		if ( 'contain' === $prop ) {
			return (bool) preg_match( '/\b(paint|strict|content)\b/', (string) $value );
		}

		return false;
	}

	/** Does this declaration become the containing block for a fixed descendant? */
	public static function breaksFixed( string $decl ): bool {
		[ $prop, $value ] = self::splitDecl( $decl );

		if ( in_array( $prop, self::FIXED_CONTAINING_BLOCK, true ) ) {
			return ! in_array( (string) $value, self::NEUTRAL, true );
		}

		if ( 'will-change' === $prop ) {
			return (bool) preg_match( '/\b(transform|filter|perspective)\b/', (string) $value );
		}

		if ( 'contain' === $prop ) {
			return (bool) preg_match( '/\b(layout|paint|strict|content)\b/', (string) $value );
		}

		return false;
	}

	/**
	 * class => list of [ decl, selector, file, media ] it actually receives.
	 *
	 * `media` is the enclosing at-rule prelude or null. It matters: a scroll
	 * container that only exists under `@media (max-width: 860px)` is a mobile
	 * drawer, and a sticky child scrolling within it is usually the intent.
	 *
	 * @return array<string,array<int,array{0:string,1:string,2:string,3:?string}>>
	 */
	public function declarations(): array {
		$out = [];

		foreach ( $this->css as $file => $source ) {
			$source = (string) preg_replace( '~/\*.*?\*/~s', '', $source );
			$offset = 0;
			$media  = [];
			$depth  = 0;

			while ( preg_match( '/([^{}]*)([{}])/s', $source, $m, PREG_OFFSET_CAPTURE, $offset ) ) {
				$chunk  = $m[1][0];
				$brace  = $m[2][0];
				$offset = $m[2][1] + 1;

				if ( '}' === $brace ) {
					--$depth;
					$media = array_filter( $media, static fn( $x ) => $x[1] < $depth );
					continue;
				}

				$selector = trim( $chunk );

				if ( '' !== $selector && '@' === $selector[0] ) {
					$media[] = [ $selector, $depth ];
					++$depth;
					continue;
				}

				++$depth;

				$end  = strpos( $source, '}', $offset );
				$body = substr( $source, $offset, false === $end ? null : $end - $offset );

				if ( '' === $selector || str_contains( (string) $body, '{' ) ) {
					continue;
				}

				$current = $media ? (string) end( $media )[0] : null;

				foreach ( self::subjectClasses( $selector ) as $class ) {
					foreach ( explode( ';', (string) $body ) as $decl ) {
						$decl = trim( (string) preg_replace( '/\s+/', ' ', $decl ) );
						if ( '' !== $decl ) {
							$out[ $class ][] = [ $decl, $selector, $file, $current ];
						}
					}
				}
			}
		}

		return $out;
	}

	/**
	 * Is this class a fixed box that already covers the viewport?
	 *
	 * When such an element becomes the containing block for a fixed descendant
	 * the descendant's containing block is geometrically identical to the
	 * viewport, so nothing moves. That is the ordinary overlay + modal pattern,
	 * not a defect, and reporting it trains people to ignore the output.
	 *
	 * @param array<string,array<int,array{0:string,1:string,2:string,3:?string}>> $decls Parsed CSS.
	 */
	public static function fillsViewport( string $class, array $decls ): bool {
		$props = [];
		foreach ( $decls[ $class ] ?? [] as [ $decl ] ) {
			[ $prop, $value ] = self::splitDecl( $decl );
			if ( null !== $prop ) {
				$props[ $prop ] = (string) $value;
			}
		}

		if ( 'fixed' !== ( $props['position'] ?? '' ) ) {
			return false;
		}

		$inset = str_replace( [ '0px', ' ' ], [ '0', '' ], $props['inset'] ?? '' );
		if ( in_array( $inset, [ '0', '00', '0000' ], true ) ) {
			return true;
		}

		foreach ( [ 'top', 'right', 'bottom', 'left' ] as $side ) {
			if ( '0' !== str_replace( 'px', '', $props[ $side ] ?? '' ) ) {
				return false;
			}
		}

		return true;
	}

	// ----------------------------------------------------------- template side

	/**
	 * bc-* class names that PHP string literals in this source could inject.
	 *
	 * Uses the tokeniser rather than scanning quotes: an apostrophe in a comment
	 * ("the theme's column") desynchronises naive single-quote pairing for the
	 * rest of the file, which is enough to hide the very class that carried the
	 * original bug.
	 *
	 * @return string[]
	 */
	public static function phpClassLiterals( string $source ): array {
		$out = [];

		foreach ( @token_get_all( $source ) as $token ) {
			if ( ! is_array( $token ) || T_CONSTANT_ENCAPSED_STRING !== $token[0] ) {
				continue;
			}

			$text = trim( substr( $token[1], 1, -1 ) );
			if ( '' === $text || str_contains( $text, '/' ) || str_contains( $text, '_' ) ) {
				continue;
			}

			$tokens = preg_split( '/\s+/', $text ) ?: [];
			foreach ( $tokens as $candidate ) {
				if ( ! preg_match( '/^bc-[\w-]+$/', $candidate ) ) {
					continue 2;
				}
			}

			$out = array_merge( $out, $tokens );
		}

		return array_values( array_unique( $out ) );
	}

	/**
	 * Replace PHP regions with a marker, preserving line numbers.
	 *
	 * Each region contributes the same number of newlines it contained, so
	 * reported line numbers still match the real file — deleting the regions
	 * outright shifts every line after them and makes the locations fiction.
	 * Template includes leave a placeholder element so the ancestor chain can
	 * continue into the parent template.
	 */
	public static function markup( string $source ): string {
		$out = '';

		foreach ( @token_get_all( $source ) as $token ) {
			if ( is_array( $token ) && T_INLINE_HTML === $token[0] ) {
				$out .= $token[1];
				continue;
			}

			$text = is_array( $token ) ? $token[1] : $token;

			if ( preg_match_all( '/bndc_get_template\(\s*\'([^\']+)\'/', $text, $m ) ) {
				foreach ( $m[1] as $included ) {
					$out .= '<bc-include data-t="' . $included . '">';
				}
			}

			$out .= self::PHP_MARK . str_repeat( "\n", substr_count( $text, "\n" ) );
		}

		return $out;
	}

	/**
	 * Parse a template into a node list carrying real parent links.
	 *
	 * @return array<int,array{tag:string,classes:string[],maybe:string[],parent:?int,include:?string,line:int}>
	 */
	public function nodes( string $source ): array {
		$dynamic = self::phpClassLiterals( $source );
		$markup  = self::markup( $source );

		$nodes = [
			[
				'tag'     => '#root',
				'classes' => [],
				'maybe'   => [],
				'parent'  => null,
				'include' => null,
				'line'    => 0,
			],
		];
		$stack = [ 0 ];

		$pattern = '/<(\/?)([A-Za-z][\w-]*)((?:"[^"]*"|\'[^\']*\'|[^>"\'])*?)(\/?)>/s';
		if ( ! preg_match_all( $pattern, $markup, $matches, PREG_SET_ORDER | PREG_OFFSET_CAPTURE ) ) {
			return $nodes;
		}

		$void = [ 'area', 'base', 'br', 'col', 'embed', 'hr', 'img', 'input', 'link', 'meta', 'param', 'source', 'track', 'wbr' ];

		foreach ( $matches as $match ) {
			$closing = '' !== $match[1][0];
			$tag     = strtolower( $match[2][0] );
			$attrs   = $match[3][0];
			$self    = '' !== $match[4][0];

			if ( $closing ) {
				for ( $i = count( $stack ) - 1; $i > 0; $i-- ) {
					if ( $nodes[ $stack[ $i ] ]['tag'] === $tag ) {
						$stack = array_slice( $stack, 0, $i );
						break;
					}
				}
				continue;
			}

			$classes = [];
			$maybe   = [];

			if ( preg_match( '/class\s*=\s*"([^"]*)"|class\s*=\s*\'([^\']*)\'/', $attrs, $cm ) ) {
				$value = '' !== ( $cm[1] ?? '' ) ? $cm[1] : ( $cm[2] ?? '' );

				preg_match_all( '/[A-Za-z0-9_-]+/', str_replace( self::PHP_MARK, ' ', $value ), $found );
				$classes = array_values(
					array_filter( $found[0], static fn( $c ) => str_starts_with( $c, 'bc' ) )
				);

				if ( str_contains( $value, self::PHP_MARK ) ) {
					// The attribute is partly built in PHP. Attaching every class
					// literal in the file is far too coarse — it makes buttons
					// look like ancestor containers. A PHP-injected class almost
					// always MODIFIES a class already present, so accept only
					// BEM modifiers of the static classes on this element. That
					// is the shape of a class attribute that echoes a variable
					// after `bc-dashboard bc-wrap`, injecting
					// `bc-dashboard--boxed`.
					//
					// Note: do not write a closing PHP tag inside a `//`
					// comment anywhere in this file — it ends PHP mode and
					// truncates the class.
					foreach ( array_diff( $dynamic, $classes ) as $candidate ) {
						foreach ( $classes as $base ) {
							if ( str_starts_with( $candidate, $base . '--' ) || str_starts_with( $candidate, $base . '__' ) ) {
								$maybe[] = $candidate;
								break;
							}
						}
					}
				}
			}

			$include = null;
			if ( 'bc-include' === $tag && preg_match( '/data-t="([^"]+)"/', $attrs, $im ) ) {
				$include = $im[1];
			}

			$nodes[] = [
				'tag'     => $tag,
				'classes' => $classes,
				'maybe'   => array_values( array_unique( $maybe ) ),
				'parent'  => (int) end( $stack ),
				'include' => $include,
				'line'    => substr_count( substr( $markup, 0, $match[0][1] ), "\n" ) + 1,
			];

			if ( ! $self && ! in_array( $tag, $void, true ) && 'bc-include' !== $tag ) {
				$stack[] = count( $nodes ) - 1;
			}
		}

		return $nodes;
	}

	// ------------------------------------------------------------------ report

	/**
	 * Run the audit.
	 *
	 * @return array{blockers:array<int,array<string,mixed>>,scoped:array<int,array<string,mixed>>,benign:array<int,array<string,mixed>>,checked:int,dead:array<string,string>}
	 */
	public function run(): array {
		$decls = $this->declarations();

		// Which classes are positioned, and how.
		$positioned = [];
		foreach ( $decls as $class => $entries ) {
			foreach ( $entries as [ $decl, $selector ] ) {
				if ( preg_match( '/^position\s*:\s*(sticky|fixed)$/', $decl, $m )
					&& preg_match( '/\.' . preg_quote( $class, '/' ) . '(?![\w-])/', $selector ) ) {
					$positioned[ $class ] = $m[1];
				}
			}
		}

		$trees    = [];
		$includes = [];
		foreach ( $this->templates as $path => $source ) {
			$trees[ $path ] = $this->nodes( $source );
			foreach ( $trees[ $path ] as $node ) {
				if ( null !== $node['include'] ) {
					$includes[ $node['include'] ][] = [ $path, $node['parent'] ];
				}
			}
		}

		$blockers = [];
		$scoped   = [];
		$benign   = [];
		$checked  = 0;
		$dead     = $positioned;

		foreach ( $positioned as $class => $kind ) {
			foreach ( $trees as $path => $nodes ) {
				foreach ( $nodes as $index => $node ) {
					if ( ! in_array( $class, $node['classes'], true ) ) {
						continue;
					}

					unset( $dead[ $class ] );
					++$checked;

					foreach ( $this->ancestors( $path, $index, $trees, $includes ) as $ancestor ) {
						$candidates = array_merge(
							array_map( static fn( $c ) => [ $c, false ], $ancestor['classes'] ),
							array_map( static fn( $c ) => [ $c, true ], $ancestor['maybe'] )
						);

						foreach ( $candidates as [ $ancestorClass, $isDynamic ] ) {
							foreach ( $decls[ $ancestorClass ] ?? [] as [ $decl, , $file, $media ] ) {
								$bad = 'sticky' === $kind
									? self::breaksSticky( $decl )
									: self::breaksFixed( $decl );

								if ( ! $bad ) {
									continue;
								}

								$row = [
									'class'    => $class,
									'kind'     => $kind,
									'template' => $path,
									'line'     => $node['line'],
									'ancestor' => $ancestorClass,
									'decl'     => $decl,
									'file'     => $file,
									'media'    => $media,
									'dynamic'  => $isDynamic,
								];

								if ( 'fixed' === $kind && self::fillsViewport( $ancestorClass, $decls ) ) {
									$benign[] = $row;
								} elseif ( null !== $media ) {
									$scoped[] = $row;
								} else {
									$blockers[] = $row;
								}
							}
						}
					}
				}
			}
		}

		return [
			'blockers' => $blockers,
			'scoped'   => $scoped,
			'benign'   => $benign,
			'checked'  => $checked,
			'dead'     => $dead,
		];
	}

	/**
	 * Walk real ancestors, continuing into any template that includes this one.
	 *
	 * @param array<string,array<int,array<string,mixed>>> $trees    Parsed templates.
	 * @param array<string,array<int,array{0:string,1:int}>> $includes Include graph.
	 * @param array<string,bool>                          $seen     Recursion guard.
	 * @return array<int,array{classes:string[],maybe:string[]}>
	 */
	private function ancestors( string $path, int $index, array $trees, array $includes, array $seen = [] ): array {
		$key = $path . '#' . $index;
		if ( isset( $seen[ $key ] ) ) {
			return [];
		}
		$seen[ $key ] = true;

		$out   = [];
		$nodes = $trees[ $path ];
		$cur   = $nodes[ $index ]['parent'];

		while ( null !== $cur ) {
			$out[] = [
				'classes' => $nodes[ $cur ]['classes'],
				'maybe'   => $nodes[ $cur ]['maybe'],
			];
			$cur = $nodes[ $cur ]['parent'];
		}

		$name = preg_replace( '#^(public|admin)/views/#', '', $path );
		foreach ( $includes[ $name ] ?? [] as [ $parentPath, $parentIndex ] ) {
			$out = array_merge( $out, $this->ancestors( $parentPath, $parentIndex, $trees, $includes, $seen ) );
		}

		return $out;
	}

	/**
	 * Human-readable summary, used in test failure messages.
	 *
	 * @param array<int,array<string,mixed>> $rows Blocker rows.
	 */
	public static function describe( array $rows ): string {
		$lines = [];
		foreach ( $rows as $row ) {
			$how     = $row['dynamic'] ? ' (class injected by PHP on that element)' : '';
			$where   = $row['media'] ? ' under ' . $row['media'] : '';
			$lines[] = sprintf(
				'.%s (%s) at %s:%d — broken by ancestor .%s { %s }%s%s [%s]',
				$row['class'],
				$row['kind'],
				$row['template'],
				$row['line'],
				$row['ancestor'],
				$row['decl'],
				$where,
				$how,
				$row['file']
			);
		}

		return implode( "\n", $lines );
	}
}
