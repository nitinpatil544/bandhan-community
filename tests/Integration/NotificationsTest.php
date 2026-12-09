<?php
/**
 * Integration test: Notifications system.
 *
 * Verifies that notifications are created automatically when
 * community events fire (like, comment, friend request).
 *
 * @package BandhanCommunity\Tests\Integration
 */

declare( strict_types=1 );

namespace BandhanCommunity\Tests\Integration;

use BandhanCommunity\Modules\Notifications\NotificationRepository;
use WP_REST_Request;
use WP_UnitTestCase;

class NotificationsTest extends WP_UnitTestCase {

	private \WP_REST_Server    $server;
	private NotificationRepository $repository;
	private int $user_a;
	private int $user_b;

	protected function setUp(): void {
		parent::setUp();

		global $wp_rest_server;
		$this->server     = $wp_rest_server = new \WP_REST_Server();
		do_action( 'rest_api_init' );
		$this->repository = new NotificationRepository();

		$this->user_a = $this->factory->user->create( [ 'user_login' => 'notif_user_a', 'role' => 'subscriber' ] );
		$this->user_b = $this->factory->user->create( [ 'user_login' => 'notif_user_b', 'role' => 'subscriber' ] );
	}

	protected function tearDown(): void {
		global $wp_rest_server;
		$wp_rest_server = null;
		wp_delete_user( $this->user_a );
		wp_delete_user( $this->user_b );
		parent::tearDown();
	}

	// -------------------------------------------------------------------------
	// Notification creation on events
	// -------------------------------------------------------------------------

	public function test_notification_created_on_friend_request(): void {
		do_action( 'bndc_friend_request_sent', $this->user_a, $this->user_b );

		$count = $this->repository->get_unread_count( $this->user_b );
		$this->assertGreaterThan( 0, $count,
			'User B should have an unread notification after receiving a friend request.' );

		$notifications = $this->repository->get_notifications( $this->user_b, 1 )['items'];
		$this->assertNotEmpty( $notifications );
		$this->assertSame( 'friend_request', $notifications[0]->type );
	}

	public function test_notification_created_on_friend_accepted(): void {
		do_action( 'bndc_friend_request_accepted', $this->user_b, $this->user_a );

		$notifs = $this->repository->get_notifications( $this->user_a, 5 )['items'];
		$types  = array_column( $notifs, 'type' );

		$this->assertContains( 'friend_accepted', $types );
	}

	public function test_notification_not_created_when_user_reacts_to_own_post(): void {
		// Simulate user_a liking their own activity.
		$initial_count = $this->repository->get_unread_count( $this->user_a );

		do_action( 'bndc_activity_liked', 999, $this->user_a, 'like' );

		// No new notification should be added for self-interaction.
		$new_count = $this->repository->get_unread_count( $this->user_a );
		$this->assertSame( $initial_count, $new_count,
			'Self-reactions should not create notifications.' );
	}

	public function test_duplicate_notification_is_not_created(): void {
		// Send two identical friend requests.
		do_action( 'bndc_friend_request_sent', $this->user_a, $this->user_b );
		do_action( 'bndc_friend_request_sent', $this->user_a, $this->user_b );

		$count = $this->repository->get_unread_count( $this->user_b );
		$this->assertSame( 1, $count,
			'Duplicate notifications should be deduplicated.' );
	}

	// -------------------------------------------------------------------------
	// REST: GET /notifications
	// -------------------------------------------------------------------------

	public function test_notifications_endpoint_returns_401_for_guests(): void {
		$request  = new WP_REST_Request( 'GET', '/bandhan-community/v1/notifications' );
		$response = $this->server->dispatch( $request );
		$this->assertSame( 401, $response->get_status() );
	}

	public function test_notifications_endpoint_returns_correct_data(): void {
		do_action( 'bndc_friend_request_sent', $this->user_a, $this->user_b );
		wp_set_current_user( $this->user_b );

		$request  = new WP_REST_Request( 'GET', '/bandhan-community/v1/notifications' );
		$response = $this->server->dispatch( $request );
		$data     = $response->get_data();

		$this->assertSame( 200, $response->get_status() );
		$this->assertTrue( $data['success'] );
		$this->assertNotEmpty( $data['data'] );
		$this->assertSame( 'friend_request', $data['data'][0]['type'] );
	}

	// -------------------------------------------------------------------------
	// REST: GET /notifications/unread-count
	// -------------------------------------------------------------------------

	public function test_unread_count_returns_correct_count(): void {
		do_action( 'bndc_friend_request_sent', $this->user_a, $this->user_b );
		wp_set_current_user( $this->user_b );

		$request  = new WP_REST_Request( 'GET', '/bandhan-community/v1/notifications/unread-count' );
		$response = $this->server->dispatch( $request );
		$data     = $response->get_data();

		$this->assertSame( 200, $response->get_status() );
		$this->assertSame( 1, $data['data']['count'] );
	}

	// -------------------------------------------------------------------------
	// REST: PUT /notifications/{id}/read
	// -------------------------------------------------------------------------

	public function test_mark_notification_as_read(): void {
		do_action( 'bndc_friend_request_sent', $this->user_a, $this->user_b );
		wp_set_current_user( $this->user_b );

		// Get notification ID.
		$notifs = $this->repository->get_notifications( $this->user_b, 1 )['items'];
		$notif_id = (int) $notifs[0]->id;

		// Mark as read.
		$request  = new WP_REST_Request( 'PUT', "/bandhan-community/v1/notifications/{$notif_id}/read" );
		$response = $this->server->dispatch( $request );

		$this->assertSame( 200, $response->get_status() );
		$this->assertSame( 0, $this->repository->get_unread_count( $this->user_b ) );
	}

	// -------------------------------------------------------------------------
	// REST: PUT /notifications/read-all
	// -------------------------------------------------------------------------

	public function test_mark_all_notifications_as_read(): void {
		// Create multiple notifications.
		do_action( 'bndc_friend_request_sent', $this->user_a, $this->user_b );
		do_action( 'bndc_friend_request_accepted', $this->user_a, $this->user_b );

		wp_set_current_user( $this->user_b );

		$request  = new WP_REST_Request( 'PUT', '/bandhan-community/v1/notifications/read-all' );
		$response = $this->server->dispatch( $request );

		$this->assertSame( 200, $response->get_status() );
		$this->assertSame( 0, $this->repository->get_unread_count( $this->user_b ),
			'All notifications should be marked as read.' );
	}
}
