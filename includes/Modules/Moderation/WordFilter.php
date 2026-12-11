<?php
/**
 * WordFilter — restricted-word detection.
 *
 * Two passes, deliberately different. The first is a literal whole-word match
 * on the text as typed: cheap, exact, and the only one that runs for most
 * content. The second normalises the text to defeat casual evasion — spacing,
 * repeated letters, digit and symbol look-alikes — and matches again.
 *
 * The normalising pass is where a naive filter starts blocking innocent people,
 * so the allow-list is checked first and wins. "class" must never be caught by
 * a rule about a shorter word inside it, and the failure mode of getting that
 * wrong is worse than missing a swear word: a member is told their perfectly
 * ordinary sentence is unacceptable, with no way to tell why.
 *
 * What this cannot do: read intent. A word list has no way to tell a slur from
 * a quotation of one, or "this talk killed me" from a threat. Pro's AI screening
 * exists for that. This is the cheap, deterministic layer underneath it.
 *
 * @package BandhanCommunity\Modules\Moderation
 */

declare( strict_types=1 );

namespace BandhanCommunity\Modules\Moderation;

defined( 'ABSPATH' ) || exit;

class WordFilter {

	public const BLOCK = 'block';
	public const WARN  = 'warn';
	public const FLAG  = 'flag';

	/** Most severe first. Used to resolve a text that matches several rules. */
	private const SEVERITY_ORDER = [ self::BLOCK, self::WARN, self::FLAG ];

	/**
	 * Look-alike characters, mapped to the letter they imitate.
	 *
	 * Only substitutions people actually use to slip words past a filter. A
	 * broader table (every Unicode confusable) would fold real words into each
	 * other and manufacture matches nobody typed.
	 */
	private const LOOKALIKES = [
		'0' => 'o', '1' => 'i', '3' => 'e', '4' => 'a', '5' => 's',
		'7' => 't', '8' => 'b', '@' => 'a', '$' => 's', '!' => 'i',
		'|' => 'i', '+' => 't', '(' => 'c', '<' => 'c',
	];

	/** @var array{terms:array<int,array{id:int,term:string,severity:string,match_type:string}>,allow:string[]}|null */
	private ?array $rules = null;

	public function __construct( private readonly ?TermRepository $terms = null ) {}

	/**
	 * Inspect a piece of text.
	 *
	 * @return array{matched:bool,severity:string,term_id:int,excerpt:string}
	 */
	public function inspect( string $text ): array {
		$clean = [ 'matched' => false, 'severity' => '', 'term_id' => 0, 'excerpt' => '' ];

		if ( '' === trim( $text ) ) {
			return $clean;
		}

		$rules = $this->rules();

		if ( ! $rules['terms'] ) {
			return $clean;
		}

		$hits = array_merge(
			$this->match( $text, $rules ),
			// The normalised pass normalises the rules too. Reducing only the
			// haystack cannot work: "baaaadword" collapses to a different shape
			// than the stored "badword" unless both sides get identical
			// treatment, and testing caught exactly that — every other evasion
			// was detected while repeated letters slipped through.
			$this->match( $this->normalise( $text ), $this->normalise_rules( $rules ) ),
			$this->match_runs( $text, $rules )
		);

		if ( ! $hits ) {
			return $clean;
		}

		// Most severe wins. A text containing both a flagged word and a blocked
		// one is a blocked text — taking the first match instead would make the
		// outcome depend on word order, which is impossible to explain to an
		// administrator looking at the log.
		usort(
			$hits,
			static fn( array $a, array $b ): int =>
				array_search( $a['severity'], self::SEVERITY_ORDER, true )
				<=> array_search( $b['severity'], self::SEVERITY_ORDER, true )
		);

		$hit = $hits[0];

		return [
			'matched'  => true,
			'severity' => $hit['severity'],
			'term_id'  => $hit['id'],
			'excerpt'  => $this->redact( $text, $hit['term'] ),
		];
	}

	/**
	 * Match a prepared string against the rule set.
	 *
	 * @param array{terms:array<int,array<string,mixed>>,allow:string[]} $rules
	 * @return array<int,array{id:int,term:string,severity:string}>
	 */
	private function match( string $haystack, array $rules ): array {
		$haystack = mb_strtolower( $haystack, 'UTF-8' );
		$hits     = [];

		foreach ( $rules['terms'] as $rule ) {
			$term = (string) $rule['term'];

			if ( '' === $term ) {
				continue;
			}

			$pattern = 'substring' === $rule['match_type']
				? '/' . preg_quote( $term, '/' ) . '/iu'
				// \b is unreliable next to non-ASCII, so the boundary is
				// expressed as "not preceded or followed by a word character",
				// which behaves the same for ASCII and does not break on
				// accented text.
				: '/(?<!\w)' . preg_quote( $term, '/' ) . '(?!\w)/iu';

			if ( ! preg_match( $pattern, $haystack, $m, PREG_OFFSET_CAPTURE ) ) {
				continue;
			}

			if ( $this->allowed( $haystack, (int) $m[0][1], strlen( $m[0][0] ), $rules['allow'] ) ) {
				continue;
			}

			$hits[] = [
				'id'       => (int) $rule['id'],
				'term'     => $term,
				'severity' => (string) $rule['severity'],
			];
		}

		return $hits;
	}

	/**
	 * Whether an allow-listed word covers the span where a term matched.
	 *
	 * This is what stops "class" being rejected because of a rule about a
	 * shorter word inside it. Checked per match rather than per text, so a
	 * sentence containing both an innocent "assess" and a real slur still trips
	 * on the slur.
	 *
	 * @param string[] $allow
	 */
	private function allowed( string $haystack, int $offset, int $length, array $allow ): bool {
		foreach ( $allow as $word ) {
			if ( '' === $word ) {
				continue;
			}

			$from = 0;

			while ( false !== ( $at = mb_strpos( $haystack, $word, $from, 'UTF-8' ) ) ) {
				$start = strlen( mb_substr( $haystack, 0, $at, 'UTF-8' ) );
				$end   = $start + strlen( $word );

				if ( $offset >= $start && ( $offset + $length ) <= $end ) {
					return true;
				}

				$from = $at + 1;
			}
		}

		return false;
	}

	/**
	 * Reduce text so common evasions collapse onto the plain spelling.
	 */
	public function normalise( string $text ): string {
		$out = mb_strtolower( $text, 'UTF-8' );

		// Strip accents so "fùck" reaches the same form as "fuck". Falls back to
		// leaving them alone rather than mangling the string when the transliterator
		// is unavailable.
		if ( function_exists( 'remove_accents' ) ) {
			$out = remove_accents( $out );
		}

		$out = strtr( $out, self::LOOKALIKES );

		// Join single letters separated by spaces, dots or dashes: "f u c k".
		// Deliberately limited to single-letter runs — collapsing every space
		// would fuse ordinary words into new ones and invent matches nobody
		// typed.
		$out = (string) preg_replace_callback(
			'/\b(?:\w[\s._\-*]+){2,}\w\b/u',
			static fn( array $m ): string => (string) preg_replace( '/[\s._\-*]+/u', '', $m[0] ),
			$out
		);

		// Collapse every run of a repeated character to one. Deliberately to
		// one, not two: the rules go through this same function, so "pass"
		// becomes "pas" on both sides and still matches, while "baaaadword"
		// and "badword" finally meet. Collapsing to two left them one letter
		// apart and repeated-letter evasion was the single case that got
		// through the test set.
		$out = (string) preg_replace( '/(.)\1+/u', '$1', $out );

		// Drop punctuation used as filler inside a word: "f*ck", "f.u.c.k".
		$out = (string) preg_replace( '/(?<=\w)[*._\-]+(?=\w)/u', '', $out );

		return $out;
	}

	/**
	 * Match against runs of single letters spaced out by hand.
	 *
	 * "you are a r e t a r d" defeated the ordinary normalised pass, and the
	 * reason is worth recording: joining the run also swallows the article, so
	 * the text collapses to "aretard", and that no longer matches "retard" on a
	 * word boundary. Any single-letter word next to an evasion does the same —
	 * "i", "a", "o" — so it is not an edge case, it is most sentences.
	 *
	 * Inside a collapsed run the match is a substring test with no boundary.
	 * That is safe precisely here and nowhere else: nobody writes ordinary
	 * prose as "c l a s s", so the Scunthorpe problem that word boundaries
	 * exist to prevent cannot arise in a string that only exists because
	 * someone spaced their letters out.
	 *
	 * @param array{terms:array<int,array<string,mixed>>,allow:string[]} $rules
	 * @return array<int,array{id:int,term:string,severity:string}>
	 */
	private function match_runs( string $text, array $rules ): array {
		$prepared = strtr(
			function_exists( 'remove_accents' )
				? remove_accents( mb_strtolower( $text, 'UTF-8' ) )
				: mb_strtolower( $text, 'UTF-8' ),
			self::LOOKALIKES
		);

		if ( ! preg_match_all( '/\b(?:\w[\s._\-*]+){2,}\w\b/u', $prepared, $matches ) ) {
			return [];
		}

		$hits = [];

		foreach ( $matches[0] as $run ) {
			$run = (string) preg_replace( '/[\s._\-*]+/u', '', $run );
			$run = (string) preg_replace( '/(.)\1+/u', '$1', $run );

			foreach ( $rules['terms'] as $rule ) {
				$term = $this->normalise( (string) $rule['term'] );

				if ( '' === $term || ! str_contains( $run, $term ) ) {
					continue;
				}

				$hits[] = [
					'id'       => (int) $rule['id'],
					'term'     => (string) $rule['term'],
					'severity' => (string) $rule['severity'],
				];
			}
		}

		return $hits;
	}

	/**
	 * Mask every restricted term found in a string, however disguised.
	 *
	 * Used when rendering the moderation log. Redaction already happens when
	 * the entry is written, but that cannot heal rows stored before a fix — and
	 * this screen had exactly that problem: entries written while redaction only
	 * handled the literal spelling still print the abuse in full.
	 *
	 * Doing it again at display costs one pass over thirty short strings and
	 * means the log is safe regardless of what is in the column.
	 */
	public function redact_all( string $text ): string {
		if ( '' === trim( $text ) ) {
			return $text;
		}

		foreach ( $this->rules()['terms'] as $rule ) {
			$term = (string) $rule['term'];

			if ( '' === $term ) {
				continue;
			}

			$text = (string) preg_replace( $this->fuzzy_pattern( $term ), '[…]', $text );
		}

		// Collapse the runs of adjacent placeholders that a spaced-out evasion
		// can produce, so the excerpt still reads as a sentence.
		return (string) preg_replace( '/(?:\[…\][\s.]*){2,}/u', '[…] ', $text );
	}

	/**
	 * A pattern matching a term however it was disguised.
	 *
	 * Built from the term itself: each character becomes "that character or a
	 * look-alike, repeated", with optional separators between. So "retard"
	 * also covers "r e t a r d", "r.e.t.a.r.d", "r3t4rd" and "reeetard".
	 *
	 * Used only for redaction, never for detection. Detection has to be
	 * conservative because a false positive refuses a member's post; redaction
	 * can afford to be greedy, because the cost of over-masking a log excerpt is
	 * nothing and the cost of under-masking is reprinting abuse.
	 */
	private function fuzzy_pattern( string $term ): string {
		// Reverse of LOOKALIKES: letter => the characters used to imitate it.
		//
		// The cast is not cosmetic. PHP silently converts numeric string array
		// keys to integers, so '0' => 'o' arrives here as int 0, and
		// preg_quote() rejects an int outright — a fatal on the admin screen,
		// not a quiet miss.
		$imitators = [];

		foreach ( self::LOOKALIKES as $glyph => $letter ) {
			$imitators[ $letter ][] = (string) $glyph;
		}

		$sep   = '[\s._*\-]*';
		$parts = [];

		foreach ( preg_split( '//u', mb_strtolower( $term, 'UTF-8' ), -1, PREG_SPLIT_NO_EMPTY ) ?: [] as $char ) {
			if ( preg_match( '/\s/u', $char ) ) {
				$parts[] = $sep;
				continue;
			}

			$class = preg_quote( $char, '/' );

			foreach ( $imitators[ $char ] ?? [] as $glyph ) {
				$class .= preg_quote( $glyph, '/' );
			}

			$parts[] = '[' . $class . ']+';
		}

		return '/' . implode( $sep, $parts ) . '/iu';
	}

	/**
	 * The same rule set with every term and allow entry normalised.
	 *
	 * @param array{terms:array<int,array<string,mixed>>,allow:string[]} $rules
	 * @return array{terms:array<int,array<string,mixed>>,allow:string[]}
	 */
	private function normalise_rules( array $rules ): array {
		foreach ( $rules['terms'] as $i => $rule ) {
			$rules['terms'][ $i ]['term'] = $this->normalise( (string) $rule['term'] );
		}

		$rules['allow'] = array_map( fn( string $w ): string => $this->normalise( $w ), $rules['allow'] );

		return $rules;
	}

	/**
	 * A short snippet with the match replaced.
	 *
	 * Written for the moderation log. Repeating a slur back into a screen that
	 * moderators read all day is unpleasant and unnecessary, and echoing the
	 * exact spelling that was caught tells an abuser which variant to change.
	 */
	private function redact( string $text, string $term ): string {
		$masked = (string) preg_replace(
			'/(?<!\w)' . preg_quote( $term, '/' ) . '(?!\w)/iu',
			'[…]',
			$text
		);

		// The literal pattern only catches the word as stored. When the match
		// came from the normalised or collapsed-run pass the original text does
		// not contain that spelling — so "you are a r e t a r d" survived
		// untouched and the log printed the abuse in full, which is precisely
		// what the redaction exists to prevent. Seen in the log screen, not in
		// a test: every row from an evasion was unredacted.
		if ( $masked === $text ) {
			$masked = (string) preg_replace( $this->fuzzy_pattern( $term ), '[…]', $text );
		}

		$masked = trim( (string) preg_replace( '/\s+/u', ' ', $masked ) );

		return mb_strlen( $masked, 'UTF-8' ) > 160
			? mb_substr( $masked, 0, 160, 'UTF-8' ) . '…'
			: $masked;
	}

	/**
	 * The rule set, loaded once per request.
	 *
	 * @return array{terms:array<int,array<string,mixed>>,allow:string[]}
	 */
	private function rules(): array {
		if ( null !== $this->rules ) {
			return $this->rules;
		}

		$repo = $this->terms ?? new TermRepository();

		$this->rules = [
			'terms' => $repo->active_terms(),
			'allow' => $repo->allow_list(),
		];

		/**
		 * Filter the loaded rule set.
		 *
		 * @since 1.0.0
		 * @param array $rules terms + allow.
		 */
		$this->rules = (array) apply_filters( 'bndc_moderation_rules', $this->rules );

		return $this->rules;
	}

	/** Forget the cached rule set — used after the admin edits the list. */
	public function flush(): void {
		$this->rules = null;
	}

	/**
	 * One alternation regex for the whole list, for the render-time mask.
	 *
	 * The legacy display filter ran one preg_replace per term per activity —
	 * 4,000 regex executions on a 20-item feed with a 200-word list, on every
	 * page view. One compiled pattern does the same job in one pass.
	 */
	public function mask_pattern(): string {
		$rules = $this->rules();
		$parts = [];

		foreach ( $rules['terms'] as $rule ) {
			$parts[] = preg_quote( (string) $rule['term'], '/' );
		}

		return $parts ? '/(?<!\w)(?:' . implode( '|', $parts ) . ')(?!\w)/iu' : '';
	}
}
