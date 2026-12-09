<?php
/**
 * Unit test: workspace permission matrix.
 *
 * Covers every role against every action, plus the two ways access is granted
 * — an explicit membership row, and the implicit viewer grant inherited from a
 * parent group. The interaction between those two is the part most likely to
 * be got wrong later: an explicit role must survive losing group membership,
 * and the implicit grant must disappear the moment it does.
 *
 * The class takes its repositories by constructor injection and exposes the
 * group lookup as a protected method, so the whole matrix runs here with no
 * database.
 *
 * @package BandhanCommunity\Tests\Unit
 */

declare( strict_types=1 );

namespace BandhanCommunity\Tests\Unit;

use BandhanCommunity\Modules\Workspaces\WorkspacePermissions;
use PHPUnit\Framework\TestCase;
use Brain\Monkey;
use Mockery;
use Mockery\Adapter\Phpunit\MockeryPHPUnitIntegration;

class WorkspacePermissionsTest extends TestCase {

	use MockeryPHPUnitIntegration;

	private const WS = 7;

	protected function setUp(): void {
		parent::setUp();
		Monkey\setUp();

		// Filters pass their value straight through unless a test says otherwise.
		Monkey\Functions\when( 'apply_filters' )->alias(
			static fn( $hook, $value ) => $value
		);
		Monkey\Functions\when( 'get_option' )->alias(
			static fn( $name, $default = false ) => $default
		);
	}

	protected function tearDown(): void {
		Monkey\tearDown();
		parent::tearDown();
	}

	/**
	 * A permissions object whose data sources are fixed for the test.
	 *
	 * @param ?string $explicit_role Role from a membership row, or null.
	 * @param ?object $workspace     Workspace row, or null.
	 * @param bool    $in_group      Whether the user is in the parent group.
	 */
	private function permissions( ?string $explicit_role, ?object $workspace = null, bool $in_group = false ): WorkspacePermissions {
		$workspaces = Mockery::mock( 'BandhanCommunity\Modules\Workspaces\WorkspaceRepository' );
		$workspaces->shouldReceive( 'get' )->andReturn( $workspace );

		$members = Mockery::mock( 'BandhanCommunity\Modules\Workspaces\WorkspaceMemberRepository' );
		$members->shouldReceive( 'role' )->andReturn( $explicit_role );

		return new class( $workspaces, $members, $in_group ) extends WorkspacePermissions {
			public function __construct( $workspaces, $members, private bool $member_of_group ) {
				parent::__construct( $workspaces, $members );
			}

			protected function in_group( int $group_id, int $user_id ): bool {
				return $this->member_of_group;
			}
		};
	}

	/** A workspace attached to a group, visible to that group's members. */
	private function group_workspace(): object {
		return (object) [ 'id' => self::WS, 'group_id' => 3, 'visibility' => 'group_members' ];
	}

	/** An ad-hoc workspace with no parent group. */
	private function adhoc_workspace(): object {
		return (object) [ 'id' => self::WS, 'group_id' => null, 'visibility' => 'invite_only' ];
	}

	// -------------------------------------------------------------------------
	// The matrix
	// -------------------------------------------------------------------------

	/**
	 * @dataProvider roleMatrix
	 */
	public function test_role_matrix( ?string $role, bool $view, bool $comment, bool $edit, bool $manage ): void {
		$p     = $this->permissions( $role, $this->adhoc_workspace() );
		$label = $role ?? 'no access';

		$this->assertSame( $view, $p->can_view( self::WS, 1 ), "view / {$label}" );
		$this->assertSame( $comment, $p->can_comment( self::WS, 1 ), "comment / {$label}" );
		$this->assertSame( $edit, $p->can_edit( self::WS, 1 ), "edit / {$label}" );
		$this->assertSame( $manage, $p->can_manage( self::WS, 1 ), "manage / {$label}" );
	}

	/**
	 * @return array<string,array{0:?string,1:bool,2:bool,3:bool,4:bool}>
	 */
	public static function roleMatrix(): array {
		return [
			//            role          view   comment edit   manage
			'owner'     => [ 'owner',     true,  true,  true,  true ],
			'editor'    => [ 'editor',    true,  true,  true,  false ],
			'commenter' => [ 'commenter', true,  true,  false, false ],
			'viewer'    => [ 'viewer',    true,  false, false, false ],
			'outsider'  => [ null,        false, false, false, false ],
		];
	}

	// -------------------------------------------------------------------------
	// Explicit vs implicit access
	// -------------------------------------------------------------------------

	public function test_group_member_gets_implicit_viewer_access(): void {
		$p = $this->permissions( null, $this->group_workspace(), true );

		$this->assertSame( 'viewer', $p->role_for( self::WS, 1 ) );
		$this->assertTrue( $p->can_view( self::WS, 1 ) );
		$this->assertFalse( $p->can_edit( self::WS, 1 ), 'Inherited access must not confer editing.' );
	}

	public function test_leaving_the_group_removes_implicit_access(): void {
		$p = $this->permissions( null, $this->group_workspace(), false );

		$this->assertNull( $p->role_for( self::WS, 1 ) );
		$this->assertFalse( $p->can_view( self::WS, 1 ) );
	}

	public function test_explicit_role_survives_leaving_the_group(): void {
		// Promoted to editor, then removed from the parent group. Being made an
		// editor was a deliberate act about this workspace; group membership
		// was not, so the explicit row wins.
		$p = $this->permissions( 'editor', $this->group_workspace(), false );

		$this->assertSame( 'editor', $p->role_for( self::WS, 1 ) );
		$this->assertTrue( $p->can_edit( self::WS, 1 ) );
	}

	public function test_explicit_role_outranks_the_implicit_grant(): void {
		// In the group (implicit viewer) AND explicitly an editor — the
		// stronger explicit role must not be shadowed by the weaker grant.
		$p = $this->permissions( 'editor', $this->group_workspace(), true );

		$this->assertSame( 'editor', $p->role_for( self::WS, 1 ) );
	}

	public function test_invite_only_workspace_ignores_group_membership(): void {
		$workspace = (object) [ 'id' => self::WS, 'group_id' => 3, 'visibility' => 'invite_only' ];
		$p         = $this->permissions( null, $workspace, true );

		$this->assertNull( $p->role_for( self::WS, 1 ), 'invite_only must not inherit from the group.' );
	}

	public function test_missing_workspace_grants_nothing(): void {
		$p = $this->permissions( null, null, true );

		$this->assertNull( $p->role_for( self::WS, 1 ) );
	}

	public function test_logged_out_user_has_no_access(): void {
		$p = $this->permissions( 'owner', $this->adhoc_workspace() );

		$this->assertNull( $p->role_for( self::WS, 0 ) );
		$this->assertFalse( $p->can_view( self::WS, 0 ) );
	}

	// -------------------------------------------------------------------------
	// Inviting
	// -------------------------------------------------------------------------

	public function test_editors_may_only_invite_below_themselves(): void {
		$p = $this->permissions( 'editor', $this->adhoc_workspace() );

		$this->assertTrue( $p->can_invite( self::WS, 1, 'viewer' ) );
		$this->assertTrue( $p->can_invite( self::WS, 1, 'commenter' ) );
		// An editor granting editor or owner could hand someone the power to
		// remove them, so only owners may do it.
		$this->assertFalse( $p->can_invite( self::WS, 1, 'editor' ) );
		$this->assertFalse( $p->can_invite( self::WS, 1, 'owner' ) );
	}

	public function test_owners_may_invite_any_role(): void {
		$p = $this->permissions( 'owner', $this->adhoc_workspace() );

		foreach ( WorkspacePermissions::roles() as $role ) {
			$this->assertTrue( $p->can_invite( self::WS, 1, $role ), "owner inviting {$role}" );
		}
	}

	public function test_commenters_and_viewers_may_not_invite(): void {
		foreach ( [ 'commenter', 'viewer' ] as $role ) {
			$p = $this->permissions( $role, $this->adhoc_workspace() );
			$this->assertFalse( $p->can_invite( self::WS, 1, 'viewer' ), "{$role} inviting" );
		}
	}

	// -------------------------------------------------------------------------
	// Role vocabulary
	// -------------------------------------------------------------------------

	public function test_role_vocabulary_is_ordered_weakest_first(): void {
		$this->assertSame(
			[ 'viewer', 'commenter', 'editor', 'owner' ],
			WorkspacePermissions::roles()
		);
	}

	public function test_unknown_roles_are_rejected(): void {
		$this->assertTrue( WorkspacePermissions::is_role( 'owner' ) );
		$this->assertFalse( WorkspacePermissions::is_role( 'admin' ), 'Group roles are not workspace roles.' );
		$this->assertFalse( WorkspacePermissions::is_role( '' ) );
	}

	/**
	 * A role that is not in the vocabulary must never grant access, even if it
	 * somehow reaches the database — otherwise a stray value would be treated
	 * as an unknown-but-present role and slip past the rank comparison.
	 */
	public function test_a_bogus_stored_role_grants_nothing(): void {
		$p = $this->permissions( 'superuser', $this->adhoc_workspace() );

		$this->assertNull( $p->role_for( self::WS, 1 ) );
		$this->assertFalse( $p->can_view( self::WS, 1 ) );
	}

	// -------------------------------------------------------------------------
	// Creation
	// -------------------------------------------------------------------------

	public function test_ad_hoc_creation_can_be_switched_off(): void {
		Monkey\Functions\when( 'get_option' )->alias(
			static fn( $name, $default = false ) => 'bndc_workspaces_allow_adhoc' === $name ? false : $default
		);

		$this->assertFalse( WorkspacePermissions::can_create( 1, 0 ), 'ad-hoc disabled' );
		$this->assertTrue( WorkspacePermissions::can_create( 1, 5 ), 'group workspaces still allowed' );
	}

	public function test_logged_out_user_cannot_create(): void {
		$this->assertFalse( WorkspacePermissions::can_create( 0, 0 ) );
	}
}
