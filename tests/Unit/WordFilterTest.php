<?php
/**
 * WordFilterTest — detection, evasion, and above all false positives.
 *
 * The false-positive cases matter more than the detection cases. Missing a
 * swear word is a moderator's problem; wrongly rejecting "I'd like to assess
 * the class analysis" tells an ordinary member their perfectly normal sentence
 * is unacceptable, gives them no way to find out why, and is the fastest way to
 * make a community stop trusting the feature. Those tests are first.
 *
 * @package BandhanCommunity\Tests\Unit
 */

declare( strict_types=1 );

namespace BandhanCommunity\Tests\Unit;

use Brain\Monkey;
use Mockery;
use Mockery\Adapter\Phpunit\MockeryPHPUnitIntegration;
use PHPUnit\Framework\TestCase;

class WordFilterTest extends TestCase {

	use MockeryPHPUnitIntegration;

	public static function setUpBeforeClass(): void {
		parent::setUpBeforeClass();

		foreach ( [ '/WordFilter.php', '/TermRepository.php' ] as $file ) {
			$path = dirname( __DIR__, 2 ) . '/includes/Modules/Moderation' . $file;

			if ( is_readable( $path ) ) {
				require_once $path;
			}
		}
	}

	protected function setUp(): void {
		parent::setUp();
		Monkey\setUp();

		Monkey\Functions\when( '__' )->returnArg( 1 );
		Monkey\Functions\when( 'apply_filters' )->alias(
			static fn( $hook, $value = null ) => $value
		);
		// remove_accents is a WordPress function; the real one is not loaded
		// here, so approximate the part the filter depends on.
		Monkey\Functions\when( 'remove_accents' )->alias(
			static fn( string $s ): string => (string) ( iconv( 'UTF-8', 'ASCII//TRANSLIT', $s ) ?: $s )
		);
	}

	protected function tearDown(): void {
		Monkey\tearDown();
		parent::tearDown();
	}

	/**
	 * A filter loaded with a fixed rule set, no database.
	 *
	 * @param array<int,array{id:int,term:string,severity:string,match_type:string}> $terms
	 * @param string[] $allow
	 */
	private function filter( array $terms, array $allow = [] ): object {
		$repo = Mockery::mock( 'BandhanCommunity\Modules\Moderation\TermRepository' );
		$repo->shouldReceive( 'active_terms' )->andReturn( $terms );
		$repo->shouldReceive( 'allow_list' )->andReturn( $allow );

		return new \BandhanCommunity\Modules\Moderation\WordFilter( $repo );
	}

	/** @return array<int,array{id:int,term:string,severity:string,match_type:string}> */
	private function rule( string $term, string $severity = 'block' ): array {
		return [ [ 'id' => 1, 'term' => $term, 'severity' => $severity, 'match_type' => 'word' ] ];
	}

	// -------------------------------------------------------------------------
	// False positives — the ones that matter most
	// -------------------------------------------------------------------------

	/**
	 * @dataProvider innocentPhrases
	 */
	public function test_legitimate_words_are_not_blocked( string $text, string $term ): void {
		$allow = [
			'class', 'classic', 'assess', 'assessment', 'assassin', 'assist',
			'analysis', 'analyse', 'cockpit', 'shuttlecock', 'therapist',
			'grape', 'bass', 'mass', 'pass', 'scunthorpe', 'mishit',
		];

		$result = $this->filter( $this->rule( $term ), $allow )->inspect( $text );

		$this->assertFalse(
			$result['matched'],
			"\"{$text}\" was blocked by the rule \"{$term}\". A member writing an ordinary sentence would be refused with no way to know why."
		);
	}

	/** @return array<string,string[]> */
	public static function innocentPhrases(): array {
		return [
			'class'        => [ 'The class starts at nine.', 'ass' ],
			'assessment'   => [ 'We need an assessment of the risk.', 'ass' ],
			'assassin'     => [ 'He played an assassin in the film.', 'ass' ],
			'assist'       => [ 'Can you assist with this?', 'ass' ],
			'analysis'     => [ 'The analysis is finished.', 'anal' ],
			'cockpit'      => [ 'The pilot returned to the cockpit.', 'cock' ],
			'shuttlecock'  => [ 'Pass me the shuttlecock.', 'cock' ],
			'therapist'    => [ 'She is a therapist.', 'rapist' ],
			'grape'        => [ 'I bought some grapes.', 'rape' ],
			'bass'         => [ 'Turn up the bass.', 'ass' ],
			'Scunthorpe'   => [ 'He lives in Scunthorpe.', 'cunt' ],
			'mishit'       => [ 'That was a mishit.', 'shit' ],
		];
	}

	public function test_allow_list_does_not_hide_a_real_match_elsewhere(): void {
		// "assess" is allowed, but the standalone term later in the sentence is
		// still a match. An allow-list that exempted the whole text would be a
		// trivial bypass: write one innocent word and say anything.
		$result = $this->filter( $this->rule( 'badword' ), [ 'assess' ] )
			->inspect( 'Let us assess this badword situation.' );

		$this->assertTrue( $result['matched'] );
		$this->assertSame( 'block', $result['severity'] );
	}

	// -------------------------------------------------------------------------
	// Detection
	// -------------------------------------------------------------------------

	public function test_matches_exact_word(): void {
		$this->assertTrue( $this->filter( $this->rule( 'badword' ) )->inspect( 'this is a badword here' )['matched'] );
	}

	public function test_is_case_insensitive(): void {
		$this->assertTrue( $this->filter( $this->rule( 'badword' ) )->inspect( 'BADWORD' )['matched'] );
		$this->assertTrue( $this->filter( $this->rule( 'badword' ) )->inspect( 'BadWord' )['matched'] );
	}

	public function test_matches_a_phrase(): void {
		$this->assertTrue( $this->filter( $this->rule( 'very bad phrase' ) )->inspect( 'a very bad phrase indeed' )['matched'] );
	}

	public function test_does_not_match_inside_a_longer_word_by_default(): void {
		// Without this, every short term becomes a substring rule and the
		// allow-list has to enumerate the entire dictionary.
		$this->assertFalse( $this->filter( $this->rule( 'bad' ) )->inspect( 'badger' )['matched'] );
	}

	public function test_substring_rule_matches_inside_words_when_asked(): void {
		$terms = [ [ 'id' => 1, 'term' => 'bad', 'severity' => 'block', 'match_type' => 'substring' ] ];

		$this->assertTrue( $this->filter( $terms )->inspect( 'badger' )['matched'] );
	}

	// -------------------------------------------------------------------------
	// Evasion
	// -------------------------------------------------------------------------

	/**
	 * @dataProvider evasions
	 */
	public function test_catches_common_evasions( string $written ): void {
		$result = $this->filter( $this->rule( 'badword' ) )->inspect( $written );

		$this->assertTrue( $result['matched'], "\"{$written}\" slipped through." );
	}

	/** @return array<string,string[]> */
	public static function evasions(): array {
		return [
			'repeated letters' => [ 'baaaadword' ],
			'spaced letters'   => [ 'b a d w o r d' ],
			'dots between'     => [ 'b.a.d.w.o.r.d' ],
			'asterisk'         => [ 'bad*word' ],
			'zero for o'       => [ 'badw0rd' ],
			'at for a'         => [ 'b@dword' ],
			'mixed digits'     => [ 'b4dw0rd' ],
			'trailing shout'   => [ 'BADWORD!!!' ],
		];
	}

	/**
	 * @dataProvider spacedWithAdjacentWord
	 */
	public function test_spaced_letters_next_to_a_short_word_are_caught( string $text ): void {
		// Regression, found in live testing: joining a spaced-out run also
		// swallows an adjacent single-letter word, so "you are a r e t a r d"
		// collapsed to "aretard" and stopped matching on a word boundary. Any
		// sentence containing "a" or "i" beside the evasion did the same, which
		// is most of them.
		$this->assertTrue(
			$this->filter( $this->rule( 'retard' ) )->inspect( $text )['matched'],
			"\"{$text}\" slipped through."
		);
	}

	/** @return array<string,string[]> */
	public static function spacedWithAdjacentWord(): array {
		return [
			'article before' => [ 'you are a r e t a r d' ],
			'i before'       => [ 'i am a r e t a r d' ],
			'run alone'      => [ 'r e t a r d' ],
			'uppercase'      => [ 'R E T A R D' ],
			'dotted'         => [ 'r.e.t.a.r.d' ],
		];
	}

	public function test_a_run_of_unrelated_letters_does_not_match(): void {
		// The collapsed-run pass matches without word boundaries, so this is
		// the check that it has not become a substring free-for-all.
		$this->assertFalse( $this->filter( $this->rule( 'retard' ) )->inspect( 'a b c d e f' )['matched'] );
	}

	public function test_repeated_letters_are_caught(): void {
		// Regression: the normalised pass originally reduced only the text and
		// not the rules, so "baaaadword" collapsed to a different shape than the
		// stored term and was the one evasion that got through.
		$this->assertTrue( $this->filter( $this->rule( 'badword' ) )->inspect( 'baaaadword' )['matched'] );
	}

	public function test_doubled_letters_in_real_terms_still_match(): void {
		// Collapsing repeats to one is only safe because the rules go through
		// the same reduction. If that ever regresses, this fails first.
		$this->assertTrue( $this->filter( $this->rule( 'pass' ) )->inspect( 'paaass' )['matched'] );
		$this->assertTrue( $this->filter( $this->rule( 'pass' ) )->inspect( 'pass' )['matched'] );
	}

	public function test_normalisation_does_not_fuse_separate_words(): void {
		// Collapsing every space would turn "bad word choice" into "badword..."
		// and invent a match nobody typed. Separator stripping is limited to
		// runs of single letters for exactly this reason.
		$result = $this->filter( $this->rule( 'badword' ) )->inspect( 'that was a bad word choice' );

		$this->assertFalse( $result['matched'] );
	}

	// -------------------------------------------------------------------------
	// Severity
	// -------------------------------------------------------------------------

	public function test_most_severe_rule_wins(): void {
		$terms = [
			[ 'id' => 1, 'term' => 'mild',  'severity' => 'flag',  'match_type' => 'word' ],
			[ 'id' => 2, 'term' => 'nasty', 'severity' => 'block', 'match_type' => 'word' ],
		];

		// Order in the text is deliberately flag-first: taking the first hit
		// instead of the most severe would make the outcome depend on where the
		// words happen to appear.
		$result = $this->filter( $terms )->inspect( 'something mild then something nasty' );

		$this->assertSame( 'block', $result['severity'] );
		$this->assertSame( 2, $result['term_id'] );
	}

	public function test_reports_the_configured_severity(): void {
		foreach ( [ 'block', 'warn', 'flag' ] as $severity ) {
			$result = $this->filter( $this->rule( 'badword', $severity ) )->inspect( 'a badword' );

			$this->assertSame( $severity, $result['severity'] );
		}
	}

	// -------------------------------------------------------------------------
	// Not leaking the term
	// -------------------------------------------------------------------------

	public function test_excerpt_does_not_contain_the_matched_term(): void {
		$result = $this->filter( $this->rule( 'badword' ) )->inspect( 'you are a badword and worse' );

		$this->assertTrue( $result['matched'] );
		$this->assertStringNotContainsStringIgnoringCase( 'badword', $result['excerpt'] );
		$this->assertStringContainsString( '[…]', $result['excerpt'] );
	}

	// -------------------------------------------------------------------------
	// Empty and edge input
	// -------------------------------------------------------------------------

	public function test_empty_text_never_matches(): void {
		$this->assertFalse( $this->filter( $this->rule( 'badword' ) )->inspect( '' )['matched'] );
		$this->assertFalse( $this->filter( $this->rule( 'badword' ) )->inspect( '    ' )['matched'] );
	}

	public function test_empty_rule_set_allows_everything(): void {
		$this->assertFalse( $this->filter( [] )->inspect( 'anything at all' )['matched'] );
	}

	public function test_non_latin_text_is_handled_without_error(): void {
		$result = $this->filter( $this->rule( 'badword' ) )->inspect( 'यशाची सुरुवात स्वतःवर विश्वास ठेवण्यापासून होते' );

		$this->assertFalse( $result['matched'] );
	}
}
