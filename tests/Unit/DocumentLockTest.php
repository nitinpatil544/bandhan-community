<?php
/**
 * Unit test: the document soft lock and the version diff.
 *
 * The lock is the riskiest logic in the Workspaces feature — it is what stops
 * two people silently overwriting each other, and every failure mode is a lost
 * edit rather than a visible error. So the cases here are the awkward ones:
 * contention, a heartbeat renewing rather than colliding, a lapsed lock being
 * taken over, and a release that must not free somebody else's lock.
 *
 * The lock takes its repository by constructor injection, so an in-memory fake
 * stands in for the database and the clock is moved by hand.
 *
 * @package BandhanCommunity\Tests\Unit
 */

declare( strict_types=1 );

namespace BandhanCommunity\Tests\Unit;

use BandhanCommunity\Modules\Workspaces\Documents\DocumentDiff;
use BandhanCommunity\Modules\Workspaces\Documents\DocumentLock;
use BandhanCommunity\Modules\Workspaces\Documents\DocumentRepository;
use PHPUnit\Framework\TestCase;
use Brain\Monkey;

class DocumentLockTest extends TestCase {

	/** Test clock, moved by the tests rather than waiting in real time. */
	private string $now = '2026-08-02 12:00:00';

	protected function setUp(): void {
		parent::setUp();
		Monkey\setUp();

		Monkey\Functions\when( 'get_option' )->alias(
			fn( $name, $default = false ) => $this->options[ $name ] ?? $default
		);
		Monkey\Functions\when( 'current_time' )->alias( fn() => $this->now );
		Monkey\Functions\when( 'do_action' )->justReturn( null );
		Monkey\Functions\when( 'get_userdata' )->alias(
			static fn( $id ) => (object) [ 'ID' => $id, 'display_name' => 'User' . $id ]
		);
	}

	protected function tearDown(): void {
		Monkey\tearDown();
		parent::tearDown();
	}

	/** @var array<string,mixed> */
	private array $options = [];

	private function lock( DocumentRepository $repository = null ): DocumentLock {
		return new DocumentLock( $repository ?? $this->repository() );
	}

	/**
	 * An in-memory stand-in for the documents table, honouring the same
	 * expiry rules the real conditional UPDATE enforces.
	 */
	private function repository(): DocumentRepository {
		return new class( $this ) extends DocumentRepository {
			/** @var array<int,array{locked_by:?int,expires:?string}> */
			public array $rows = [];

			public function __construct( private object $test ) {}

			public function acquire_lock( int $id, int $user_id, int $seconds ): bool {
				$row  = $this->rows[ $id ] ?? [ 'locked_by' => null, 'expires' => null ];
				$now  = $this->test->now();
				$free = ! $row['locked_by']
					|| $row['locked_by'] === $user_id
					|| ! $row['expires']
					|| strtotime( $row['expires'] ) < strtotime( $now );

				if ( ! $free ) {
					return false;
				}

				$this->rows[ $id ] = [
					'locked_by' => $user_id,
					'expires'   => gmdate( 'Y-m-d H:i:s', strtotime( $now ) + $seconds ),
				];

				return true;
			}

			public function lock_holder( int $id ): ?int {
				$row = $this->rows[ $id ] ?? null;

				if ( ! $row || ! $row['locked_by'] ) {
					return null;
				}

				if ( $row['expires'] && strtotime( $row['expires'] ) < strtotime( $this->test->now() ) ) {
					return null;
				}

				return (int) $row['locked_by'];
			}

			public function release_lock( int $id, int $user_id ): bool {
				if ( ( $this->rows[ $id ]['locked_by'] ?? null ) !== $user_id ) {
					return false;
				}

				$this->rows[ $id ] = [ 'locked_by' => null, 'expires' => null ];

				return true;
			}

			public function force_release_lock( int $id ): bool {
				$this->rows[ $id ] = [ 'locked_by' => null, 'expires' => null ];

				return true;
			}
		};
	}

	public function now(): string {
		return $this->now;
	}

	// -------------------------------------------------------------------------
	// Taking and holding
	// -------------------------------------------------------------------------

	public function test_a_free_document_can_be_taken(): void {
		$lock = $this->lock();

		$this->assertTrue( $lock->acquire( 1, 10 )['acquired'] );
		$this->assertSame( 10, $lock->holder( 1 ) );
		$this->assertTrue( $lock->holds( 1, 10 ) );
		$this->assertFalse( $lock->holds( 1, 20 ) );
	}

	public function test_a_second_person_is_refused_and_told_who_has_it(): void {
		$lock = $this->lock();
		$lock->acquire( 1, 10 );

		$result = $lock->acquire( 1, 20 );

		$this->assertFalse( $result['acquired'] );
		$this->assertSame( 10, $result['holder'], 'The UI needs the holder to say who is editing.' );
		$this->assertSame( 10, $lock->holder( 1 ), 'A failed attempt must not disturb the existing lock.' );
	}

	public function test_the_holder_renewing_is_a_heartbeat_not_a_collision(): void {
		$lock = $this->lock();
		$lock->acquire( 1, 10 );

		$this->now = '2026-08-02 12:00:40';

		$this->assertTrue( $lock->acquire( 1, 10 )['acquired'] );
	}

	// -------------------------------------------------------------------------
	// Expiry
	// -------------------------------------------------------------------------

	public function test_a_lapsed_lock_frees_the_document(): void {
		$lock = $this->lock();
		$lock->acquire( 1, 10 );

		// The holder's tab went to sleep and stopped beating.
		$this->now = '2026-08-02 12:10:00';

		$this->assertNull( $lock->holder( 1 ) );
		$this->assertFalse( $lock->holds( 1, 10 ), 'A lapsed lock must not still authorise its old holder to save.' );
		$this->assertTrue( $lock->acquire( 1, 20 )['acquired'] );
		$this->assertSame( 20, $lock->holder( 1 ) );
	}

	// -------------------------------------------------------------------------
	// Releasing
	// -------------------------------------------------------------------------

	public function test_only_the_holder_can_release(): void {
		$lock = $this->lock();
		$lock->acquire( 1, 10 );

		// A stale tab from a previous holder closing must not hand the
		// document away from whoever legitimately has it now.
		$this->assertFalse( $lock->release( 1, 99 ) );
		$this->assertSame( 10, $lock->holder( 1 ) );

		$this->assertTrue( $lock->release( 1, 10 ) );
		$this->assertNull( $lock->holder( 1 ) );
	}

	public function test_force_release_reports_who_held_it(): void {
		$lock = $this->lock();
		$lock->acquire( 2, 30 );

		$this->assertSame( 30, $lock->force_release( 2, 40 ) );
		$this->assertNull( $lock->holder( 2 ) );
	}

	public function test_force_release_on_a_free_document_is_harmless(): void {
		$this->assertNull( $this->lock()->force_release( 2, 40 ) );
	}

	// -------------------------------------------------------------------------
	// Describing the lock for the UI
	// -------------------------------------------------------------------------

	public function test_describe_distinguishes_me_from_someone_else(): void {
		$lock = $this->lock();
		$lock->acquire( 3, 50 );

		$mine = $lock->describe( 3, 50 );
		$this->assertTrue( $mine['locked'] );
		$this->assertTrue( $mine['is_me'] );

		$theirs = $lock->describe( 3, 60 );
		$this->assertFalse( $theirs['is_me'] );
		$this->assertSame( 'User50', $theirs['name'], 'The banner says who is editing, not just that it is locked.' );
	}

	public function test_describe_of_a_free_document(): void {
		$this->assertFalse( $this->lock()->describe( 99, 1 )['locked'] );
	}

	// -------------------------------------------------------------------------
	// Duration
	// -------------------------------------------------------------------------

	public function test_duration_is_clamped_to_something_usable(): void {
		$this->options = [ 'bndc_workspaces_lock_seconds' => 5 ];
		$this->assertSame( 30, $this->lock()->duration(), 'Too short would make locks useless.' );

		$this->options = [ 'bndc_workspaces_lock_seconds' => 99999 ];
		$this->assertSame( 600, $this->lock()->duration(), 'Too long would block a document for hours.' );
	}

	public function test_heartbeat_is_half_the_duration(): void {
		$this->options = [];
		$lock          = $this->lock();

		$this->assertSame( 90, $lock->duration() );
		// Half, so one dropped request does not cost the lock.
		$this->assertSame( 45, $lock->heartbeat_interval() );
	}

	// -------------------------------------------------------------------------
	// Diff
	// -------------------------------------------------------------------------

	public function test_diff_reports_changed_lines(): void {
		$rows = DocumentDiff::lines( "a\nb\nc", "a\nB\nc" );

		$types = array_count_values( array_column( $rows, 'type' ) );

		$this->assertSame( 1, $types['removed'] ?? 0 );
		$this->assertSame( 1, $types['added'] ?? 0 );
		$this->assertSame( 2, $types['same'] ?? 0 );
	}

	public function test_identical_text_has_no_changes(): void {
		$this->assertSame(
			[ 'added' => 0, 'removed' => 0 ],
			DocumentDiff::summary( "x\ny", "x\ny" )
		);
	}

	/**
	 * A document written on Windows and one written elsewhere are the same
	 * document. Without normalising, every line would read as changed and the
	 * history panel would be useless.
	 */
	public function test_line_endings_do_not_count_as_changes(): void {
		$this->assertSame(
			[ 'added' => 0, 'removed' => 0 ],
			DocumentDiff::summary( "a\r\nb", "a\nb" )
		);
		$this->assertSame(
			[ 'added' => 0, 'removed' => 0 ],
			DocumentDiff::summary( "a\rb", "a\nb" )
		);
	}

	public function test_added_lines_carry_their_new_line_number(): void {
		$rows  = DocumentDiff::lines( "a\nc", "a\nb\nc" );
		$added = array_values( array_filter( $rows, static fn( $r ) => 'added' === $r['type'] ) );

		$this->assertSame( 'b', $added[0]['text'] );
		$this->assertSame( 2, $added[0]['line'] );
	}

	public function test_empty_in_both_directions(): void {
		$this->assertSame( 2, DocumentDiff::summary( '', "a\nb" )['added'] );
		$this->assertSame( 2, DocumentDiff::summary( "a\nb", '' )['removed'] );
	}
}
