<?php
/**
 * Integration test: Groups REST API
 *
 * @package BandhanCommunity\Tests\Integration
 */

declare( strict_types=1 );

namespace BandhanCommunity\Tests\Integration;

use WP_REST_Request;
use WP_UnitTestCase;

class GroupsRestApiTest extends WP_UnitTestCase {

	private \WP_REST_Server $server;
	private int             $user_id;

	protected function setUp(): void {
		parent::setUp();

		global $wp_rest_server;
		$this->server = $wp_rest_server = new \WP_REST_Server();
		do_action( 'rest_api_init' );

		$this->user_id = $this->factory->user->create( [
			'user_login' => 'testuser_groups',
			'role'       => 'subscriber',
		] );
	}

	protected function tearDown(): void {
		global $wp_rest_server;
		$wp_rest_server = null;
		wp_delete_user( $this->user_id );
		parent::tearDown();
	}

	// -------------------------------------------------------------------------
	// GET /groups
	// -------------------------------------------------------------------------

	public function test_list_groups_is_publicly_accessible(): void {
		$request  = new WP_REST_Request( 'GET', '/bandhan-community/v1/groups' );
		$response = $this->server->dispatch( $request );

		$this->assertSame( 200, $response->get_status() );
	}

	public function test_list_groups_returns_array(): void {
		$request  = new WP_REST_Request( 'GET', '/bandhan-community/v1/groups' );
		$response = $this->server->dispatch( $request );
		$data     = $response->get_data();

		$this->assertArrayHasKey( 'data', $data );
		$this->assertIsArray( $data['data'] );
	}

	// -------------------------------------------------------------------------
	// POST /groups — create
	// -------------------------------------------------------------------------

	public function test_create_group_returns_401_for_guests(): void {
		$request = new WP_REST_Request( 'POST', '/bandhan-community/v1/groups' );
		$request->set_header( 'Content-Type', 'application/json' );
		$request->set_body( wp_json_encode( [ 'name' => 'Test Group' ] ) );

		$response = $this->server->dispatch( $request );

		$this->assertSame( 401, $response->get_status() );
	}

	public function test_create_group_succeeds_for_logged_in_user(): void {
		wp_set_current_user( $this->user_id );
		$name = 'Test Group ' . uniqid();

		$request = new WP_REST_Request( 'POST', '/bandhan-community/v1/groups' );
		$request->set_header( 'Content-Type', 'application/json' );
		$request->set_body( wp_json_encode( [
			'name'        => $name,
			'description' => 'A test group.',
			'visibility'  => 'public',
		] ) );

		$response = $this->server->dispatch( $request );

		$this->assertSame( 200, $response->get_status() );
		$data = $response->get_data();
		$this->assertTrue( $data['success'] );
		$this->assertSame( $name, $data['data']['name'] );
		$this->assertGreaterThan( 0, $data['data']['id'] );
	}

	public function test_create_group_returns_400_without_name(): void {
		wp_set_current_user( $this->user_id );

		$request = new WP_REST_Request( 'POST', '/bandhan-community/v1/groups' );
		$request->set_header( 'Content-Type', 'application/json' );
		$request->set_body( wp_json_encode( [ 'description' => 'No name provided' ] ) );

		$response = $this->server->dispatch( $request );

		$this->assertSame( 400, $response->get_status() );
	}

	// -------------------------------------------------------------------------
	// Free tier limit: max 3 groups
	// -------------------------------------------------------------------------

	public function test_create_group_enforces_free_tier_limit(): void {
		wp_set_current_user( $this->user_id );

		// Override option to set limit to 2 for this test.
		update_option( 'bndc_group_limit_per_member', 2 );

		// Create 2 groups (should succeed).
		for ( $i = 0; $i < 2; $i++ ) {
			$req = new WP_REST_Request( 'POST', '/bandhan-community/v1/groups' );
			$req->set_header( 'Content-Type', 'application/json' );
			$req->set_body( wp_json_encode( [ 'name' => 'Group ' . $i ] ) );
			$this->server->dispatch( $req );
		}

		// Third group should be rejected (if Pro is not active).
		// We skip this assertion when Pro is active, since limit doesn't apply.
		if ( ! bndc_is_pro() ) {
			$req = new WP_REST_Request( 'POST', '/bandhan-community/v1/groups' );
			$req->set_header( 'Content-Type', 'application/json' );
			$req->set_body( wp_json_encode( [ 'name' => 'Group Over Limit' ] ) );
			$response = $this->server->dispatch( $req );

			$this->assertSame( 403, $response->get_status(),
				'Creating more groups than the free limit should return 403.' );
		} else {
			$this->markTestSkipped( 'Pro is active — free group limit is lifted.' );
		}

		update_option( 'bndc_group_limit_per_member', 3 ); // Restore.
	}

	// -------------------------------------------------------------------------
	// Group members
	// -------------------------------------------------------------------------

	public function test_creator_is_auto_added_as_admin_member(): void {
		wp_set_current_user( $this->user_id );

		$req = new WP_REST_Request( 'POST', '/bandhan-community/v1/groups' );
		$req->set_header( 'Content-Type', 'application/json' );
		$req->set_body( wp_json_encode( [ 'name' => 'Member Test Group ' . uniqid() ] ) );
		$create_response = $this->server->dispatch( $req );
		$group_id        = $create_response->get_data()['data']['id'];

		// Get members.
		$members_req = new WP_REST_Request( 'GET', "/bandhan-community/v1/groups/{$group_id}/members" );
		$members_res = $this->server->dispatch( $members_req );
		$members     = $members_res->get_data()['data'];

		$creator = array_filter( $members, fn( $m ) => $m['user_id'] === $this->user_id );
		$this->assertNotEmpty( $creator, 'Creator should be in the members list.' );

		$creator = array_values( $creator )[0];
		$this->assertSame( 'admin', $creator['role'],
			'Creator should have the admin role.' );
	}

	// -------------------------------------------------------------------------
	// GET /groups/{id}
	// -------------------------------------------------------------------------

	public function test_get_single_group_returns_correct_data(): void {
		wp_set_current_user( $this->user_id );
		$name = 'Single Group Test ' . uniqid();

		// Create.
		$req = new WP_REST_Request( 'POST', '/bandhan-community/v1/groups' );
		$req->set_header( 'Content-Type', 'application/json' );
		$req->set_body( wp_json_encode( [ 'name' => $name ] ) );
		$create_response = $this->server->dispatch( $req );
		$group_id        = $create_response->get_data()['data']['id'];

		// Get.
		wp_set_current_user( 0 );
		$get_req  = new WP_REST_Request( 'GET', "/bandhan-community/v1/groups/{$group_id}" );
		$response = $this->server->dispatch( $get_req );

		$this->assertSame( 200, $response->get_status() );
		$this->assertSame( $name, $response->get_data()['data']['name'] );
	}

	public function test_get_nonexistent_group_returns_404(): void {
		$request  = new WP_REST_Request( 'GET', '/bandhan-community/v1/groups/999999' );
		$response = $this->server->dispatch( $request );

		$this->assertSame( 404, $response->get_status() );
	}
}
