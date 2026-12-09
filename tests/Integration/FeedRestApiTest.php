<?php
/**
 * Integration test: Feed REST API
 *
 * Runs against a real WordPress + database environment.
 * Requires the WP test suite (set up via tests/bin/install-wp-tests.sh).
 *
 * @package BandhanCommunity\Tests\Integration
 */

declare( strict_types=1 );

namespace BandhanCommunity\Tests\Integration;

use WP_REST_Request;
use WP_UnitTestCase;

class FeedRestApiTest extends WP_UnitTestCase {

	private \WP_REST_Server $server;
	private int             $user_id;

	protected function setUp(): void {
		parent::setUp();

		// Boot REST server.
		global $wp_rest_server;
		$this->server = $wp_rest_server = new \WP_REST_Server();
		do_action( 'rest_api_init' );

		// Create a test user.
		$this->user_id = $this->factory->user->create( [
			'user_login' => 'testuser_feed',
			'role'       => 'subscriber',
		] );
	}

	protected function tearDown(): void {
		global $wp_rest_server;
		$wp_rest_server = null;

		// Clean up test data.
		wp_delete_user( $this->user_id );

		parent::tearDown();
	}

	// -------------------------------------------------------------------------
	// GET /feed
	// -------------------------------------------------------------------------

	public function test_get_feed_returns_200_for_guests(): void {
		$request  = new WP_REST_Request( 'GET', '/bandhan-community/v1/feed' );
		$response = $this->server->dispatch( $request );

		$this->assertSame( 200, $response->get_status(),
			'Feed endpoint should be publicly readable.' );
	}

	public function test_get_feed_response_has_success_key(): void {
		$request  = new WP_REST_Request( 'GET', '/bandhan-community/v1/feed' );
		$response = $this->server->dispatch( $request );
		$data     = $response->get_data();

		$this->assertArrayHasKey( 'success', $data );
		$this->assertTrue( $data['success'] );
	}

	public function test_get_feed_response_has_data_and_meta(): void {
		$request  = new WP_REST_Request( 'GET', '/bandhan-community/v1/feed' );
		$response = $this->server->dispatch( $request );
		$data     = $response->get_data();

		$this->assertArrayHasKey( 'data', $data );
		$this->assertArrayHasKey( 'meta', $data );
		$this->assertIsArray( $data['data'] );
	}

	public function test_get_feed_returns_empty_array_when_no_posts(): void {
		$request  = new WP_REST_Request( 'GET', '/bandhan-community/v1/feed' );
		$response = $this->server->dispatch( $request );
		$data     = $response->get_data();

		$this->assertSame( [], $data['data'],
			'Feed should be empty when no activities exist.' );
	}

	// -------------------------------------------------------------------------
	// POST /feed — authentication
	// -------------------------------------------------------------------------

	public function test_create_post_returns_401_for_guests(): void {
		$request = new WP_REST_Request( 'POST', '/bandhan-community/v1/feed' );
		$request->set_header( 'Content-Type', 'application/json' );
		$request->set_body( wp_json_encode( [ 'content' => 'Hello world' ] ) );

		$response = $this->server->dispatch( $request );

		$this->assertSame( 401, $response->get_status(),
			'Unauthenticated post creation should return 401.' );
	}

	public function test_create_post_succeeds_for_authenticated_user(): void {
		wp_set_current_user( $this->user_id );

		$request = new WP_REST_Request( 'POST', '/bandhan-community/v1/feed' );
		$request->set_header( 'Content-Type', 'application/json' );
		$request->set_body( wp_json_encode( [
			'content' => 'Integration test post',
			'privacy' => 'public',
		] ) );

		$response = $this->server->dispatch( $request );

		$this->assertSame( 200, $response->get_status() );
		$data = $response->get_data();
		$this->assertTrue( $data['success'] );
		$this->assertArrayHasKey( 'data', $data );
		$this->assertArrayHasKey( 'id', $data['data'] );
		$this->assertGreaterThan( 0, $data['data']['id'] );
	}

	public function test_create_post_stores_correct_content(): void {
		wp_set_current_user( $this->user_id );
		$content = 'My integration test content ' . uniqid();

		$request = new WP_REST_Request( 'POST', '/bandhan-community/v1/feed' );
		$request->set_header( 'Content-Type', 'application/json' );
		$request->set_body( wp_json_encode( [ 'content' => $content, 'privacy' => 'public' ] ) );

		$response = $this->server->dispatch( $request );
		$data     = $response->get_data();

		$this->assertSame( $content, $data['data']['content'] );
		$this->assertSame( $this->user_id, $data['data']['user_id'] );
	}

	public function test_create_post_returns_400_for_empty_content(): void {
		wp_set_current_user( $this->user_id );

		$request = new WP_REST_Request( 'POST', '/bandhan-community/v1/feed' );
		$request->set_header( 'Content-Type', 'application/json' );
		$request->set_body( wp_json_encode( [ 'content' => '', 'privacy' => 'public' ] ) );

		$response = $this->server->dispatch( $request );

		$this->assertSame( 400, $response->get_status() );
	}

	public function test_create_post_rejects_content_exceeding_max_length(): void {
		wp_set_current_user( $this->user_id );
		update_option( 'bndc_max_post_length', 10 );

		$request = new WP_REST_Request( 'POST', '/bandhan-community/v1/feed' );
		$request->set_header( 'Content-Type', 'application/json' );
		$request->set_body( wp_json_encode( [
			'content' => str_repeat( 'a', 20 ),
			'privacy' => 'public',
		] ) );

		$response = $this->server->dispatch( $request );

		$this->assertSame( 400, $response->get_status() );
		update_option( 'bndc_max_post_length', 5000 ); // Restore default.
	}

	// -------------------------------------------------------------------------
	// Pagination
	// -------------------------------------------------------------------------

	public function test_feed_respects_per_page_parameter(): void {
		wp_set_current_user( $this->user_id );

		// Create 5 posts.
		for ( $i = 0; $i < 5; $i++ ) {
			$req = new WP_REST_Request( 'POST', '/bandhan-community/v1/feed' );
			$req->set_header( 'Content-Type', 'application/json' );
			$req->set_body( wp_json_encode( [ 'content' => "Post #{$i}", 'privacy' => 'public' ] ) );
			$this->server->dispatch( $req );
		}

		wp_set_current_user( 0 );
		$request = new WP_REST_Request( 'GET', '/bandhan-community/v1/feed' );
		$request->set_param( 'per_page', 3 );
		$response = $this->server->dispatch( $request );
		$data     = $response->get_data();

		$this->assertCount( 3, $data['data'],
			'Feed should return exactly per_page items.' );
	}

	// -------------------------------------------------------------------------
	// DELETE /feed/{id}
	// -------------------------------------------------------------------------

	public function test_delete_post_returns_403_for_other_user(): void {
		wp_set_current_user( $this->user_id );

		// Create a post as user 1.
		$req = new WP_REST_Request( 'POST', '/bandhan-community/v1/feed' );
		$req->set_header( 'Content-Type', 'application/json' );
		$req->set_body( wp_json_encode( [ 'content' => 'Will be protected', 'privacy' => 'public' ] ) );
		$create_response = $this->server->dispatch( $req );
		$activity_id     = $create_response->get_data()['data']['id'];

		// Try to delete as a different user.
		$other_user = $this->factory->user->create( [ 'role' => 'subscriber' ] );
		wp_set_current_user( $other_user );

		$delete_request = new WP_REST_Request( 'DELETE', "/bandhan-community/v1/feed/{$activity_id}" );
		$response       = $this->server->dispatch( $delete_request );

		$this->assertSame( 403, $response->get_status() );
		wp_delete_user( $other_user );
	}

	public function test_owner_can_delete_own_post(): void {
		wp_set_current_user( $this->user_id );

		// Create a post.
		$req = new WP_REST_Request( 'POST', '/bandhan-community/v1/feed' );
		$req->set_header( 'Content-Type', 'application/json' );
		$req->set_body( wp_json_encode( [ 'content' => 'Delete me', 'privacy' => 'public' ] ) );
		$create_response = $this->server->dispatch( $req );
		$activity_id     = $create_response->get_data()['data']['id'];

		// Delete it.
		$delete_request = new WP_REST_Request( 'DELETE', "/bandhan-community/v1/feed/{$activity_id}" );
		$response       = $this->server->dispatch( $delete_request );

		$this->assertSame( 200, $response->get_status() );
		$this->assertTrue( $response->get_data()['success'] );
	}
}
