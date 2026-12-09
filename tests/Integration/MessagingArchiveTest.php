<?php
/**
 * Integration test: archiving conversations (per-member, private).
 *
 * @package BandhanCommunity\Tests\Integration
 */

declare( strict_types=1 );

namespace BandhanCommunity\Tests\Integration;

use BandhanCommunity\Modules\Messaging\MessageRepository;
use WP_REST_Request;
use WP_UnitTestCase;

class MessagingArchiveTest extends WP_UnitTestCase {

	private \WP_REST_Server $server;
	private MessageRepository $repo;
	private int $user_a;
	private int $user_b;
	private int $cid;

	protected function setUp(): void {
		parent::setUp();

		global $wp_rest_server;
		$this->server = $wp_rest_server = new \WP_REST_Server();
		do_action( 'rest_api_init' );

		$this->repo   = new MessageRepository();
		$this->user_a = $this->factory->user->create( [ 'role' => 'subscriber' ] );
		$this->user_b = $this->factory->user->create( [ 'role' => 'subscriber' ] );
		$this->cid    = (int) $this->repo->find_or_create_conversation( $this->user_a, $this->user_b );
		$mid          = (int) $this->repo->create_message( [ 'conversation_id' => $this->cid, 'sender_id' => $this->user_b, 'content' => 'hello' ] );
		$this->repo->touch_conversation( $this->cid, $mid );
	}

	protected function tearDown(): void {
		global $wp_rest_server;
		$wp_rest_server = null;
		parent::tearDown();
	}

	private function call( string $method, string $route, int $user, array $params = [] ): \WP_REST_Response {
		wp_set_current_user( $user );
		$req = new WP_REST_Request( $method, '/' . BNDC_REST_NS . $route );
		foreach ( $params as $k => $v ) {
			$req->set_param( $k, $v );
		}
		return $this->server->dispatch( $req );
	}

	private function ids( int $user, string $status = 'inbox' ): array {
		$res = $this->call( 'GET', '/messages', $user, [ 'status' => $status ] );
		return array_map( static fn( $c ) => (int) ( is_array( $c ) ? $c['id'] : $c->id ), $res->get_data()['data'] );
	}

	public function test_archive_is_private_to_the_member(): void {
		$res = $this->call( 'PUT', "/messages/{$this->cid}/archive", $this->user_a );
		$this->assertSame( 200, $res->get_status() );
		$this->assertTrue( $res->get_data()['data']['is_archived'] );

		$this->assertNotContains( $this->cid, $this->ids( $this->user_a ) );
		$this->assertContains( $this->cid, $this->ids( $this->user_a, 'archived' ) );
		$this->assertContains( $this->cid, $this->ids( $this->user_b ), 'Other member keeps it in the inbox.' );
	}

	public function test_archive_and_unarchive_are_idempotent(): void {
		$this->call( 'PUT', "/messages/{$this->cid}/archive", $this->user_a );
		$again = $this->call( 'PUT', "/messages/{$this->cid}/archive", $this->user_a );
		$this->assertSame( 200, $again->get_status() );

		$this->call( 'PUT', "/messages/{$this->cid}/unarchive", $this->user_a );
		$res = $this->call( 'PUT', "/messages/{$this->cid}/unarchive", $this->user_a );
		$this->assertSame( 200, $res->get_status() );
		$this->assertContains( $this->cid, $this->ids( $this->user_a ) );
	}

	public function test_non_participant_cannot_archive(): void {
		$stranger = $this->factory->user->create( [ 'role' => 'subscriber' ] );
		$res      = $this->call( 'PUT', "/messages/{$this->cid}/archive", $stranger );
		$this->assertSame( 403, $res->get_status() );
	}

	public function test_archived_conversation_is_excluded_from_unread_count(): void {
		$this->assertSame( 1, $this->repo->get_unread_count( $this->user_a ) );
		$this->repo->archive_conversation( $this->cid, $this->user_a );
		$this->assertSame( 0, $this->repo->get_unread_count( $this->user_a ) );
		$this->assertSame( 1, $this->repo->get_unread_count( $this->user_a, true ) );
	}

	public function test_new_message_restores_archived_conversation(): void {
		$this->repo->archive_conversation( $this->cid, $this->user_a );

		wp_set_current_user( $this->user_b );
		$req = new WP_REST_Request( 'POST', '/' . BNDC_REST_NS . '/messages' );
		$req->set_header( 'content-type', 'application/json' );
		$req->set_body( wp_json_encode( [ 'recipient_id' => $this->user_a, 'content' => 'ping' ] ) );
		$this->assertLessThan( 300, $this->server->dispatch( $req )->get_status() );

		$this->assertContains( $this->cid, $this->ids( $this->user_a ) );
	}

	public function test_kill_switch_filter_restores_old_behaviour(): void {
		$this->repo->archive_conversation( $this->cid, $this->user_a );
		add_filter( 'bndc_messages_archive_enabled', '__return_false' );

		$this->assertContains( $this->cid, $this->ids( $this->user_a ), 'Everything is listed when archiving is off.' );
		$this->assertSame( 404, $this->call( 'PUT', "/messages/{$this->cid}/archive", $this->user_a )->get_status() );

		remove_filter( 'bndc_messages_archive_enabled', '__return_false' );
	}

	public function test_invalid_status_falls_back_to_inbox(): void {
		$this->repo->archive_conversation( $this->cid, $this->user_a );
		$this->assertNotContains( $this->cid, $this->ids( $this->user_a, 'zzz' ) );
	}
}
