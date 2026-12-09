<?php
/**
 * Integration test: Workspaces REST API.
 *
 * Runs against a real WordPress + database environment, so unlike the unit
 * tests this actually executes the schema from migration 0030 and every query
 * in the ten workspace repositories. That matters more here than usual: the
 * whole feature was built without a database available, so this file is the
 * first thing that proves the SQL is valid at all.
 *
 * Requires the WP test suite (tests/bin/install-wp-tests.sh) and an active Pro
 * licence — the module registers no routes without one, so every test skips
 * rather than failing if Pro is not loaded.
 *
 * @package BandhanCommunity\Tests\Integration
 */

declare( strict_types=1 );

namespace BandhanCommunity\Tests\Integration;

use WP_REST_Request;
use WP_UnitTestCase;

class WorkspacesRestApiTest extends WP_UnitTestCase {

	private \WP_REST_Server $server;
	private int $owner_id;
	private int $editor_id;
	private int $outsider_id;

	protected function setUp(): void {
		parent::setUp();

		global $wp_rest_server;
		$this->server = $wp_rest_server = new \WP_REST_Server();
		do_action( 'rest_api_init' );

		$this->owner_id    = $this->factory->user->create( [ 'user_login' => 'ws_owner', 'role' => 'subscriber' ] );
		$this->editor_id   = $this->factory->user->create( [ 'user_login' => 'ws_editor', 'role' => 'subscriber' ] );
		$this->outsider_id = $this->factory->user->create( [ 'user_login' => 'ws_outsider', 'role' => 'subscriber' ] );

		if ( ! $this->routes_registered() ) {
			$this->markTestSkipped( 'Workspaces module is not loaded (Pro licence inactive).' );
		}
	}

	protected function tearDown(): void {
		global $wp_rest_server;
		$wp_rest_server = null;
		wp_set_current_user( 0 );
		parent::tearDown();
	}

	private function routes_registered(): bool {
		return array_key_exists( '/' . BNDC_REST_NS . '/workspaces', $this->server->get_routes() );
	}

	/**
	 * @param array<string,mixed> $body
	 */
	private function request( string $method, string $path, array $body = [], int $as = 0 ): \WP_REST_Response {
		wp_set_current_user( $as ?: $this->owner_id );

		$request = new WP_REST_Request( $method, '/' . BNDC_REST_NS . $path );

		foreach ( $body as $key => $value ) {
			$request->set_param( $key, $value );
		}

		return $this->server->dispatch( $request );
	}

	private function create_workspace( string $name = 'Test workspace' ): int {
		$response = $this->request( 'POST', '/workspaces', [ 'name' => $name ] );

		$this->assertSame( 200, $response->get_status(), 'Creating a workspace should succeed.' );

		return (int) $response->get_data()['data']['id'];
	}

	// -------------------------------------------------------------------------
	// Workspaces
	// -------------------------------------------------------------------------

	public function test_create_and_read_a_workspace(): void {
		$id   = $this->create_workspace( 'Website redesign' );
		$show = $this->request( 'GET', '/workspaces/' . $id );

		$this->assertSame( 200, $show->get_status() );

		$data = $show->get_data()['data'];
		$this->assertSame( 'Website redesign', $data['name'] );
		$this->assertSame( 'owner', $data['role'], 'The creator is an owner.' );
		$this->assertTrue( $data['can_manage'] );
		// Created up front so the Tasks tab is never an error state.
		$this->assertNotNull( $data['board_id'] );
	}

	public function test_slugs_stay_unique(): void {
		$first  = $this->request( 'POST', '/workspaces', [ 'name' => 'Same name' ] );
		$second = $this->request( 'POST', '/workspaces', [ 'name' => 'Same name' ] );

		$this->assertNotSame(
			$first->get_data()['data']['slug'],
			$second->get_data()['data']['slug'],
			'Two workspaces with the same name must not collide on the unique slug key.'
		);
	}

	public function test_a_workspace_needs_a_name(): void {
		$response = $this->request( 'POST', '/workspaces', [ 'name' => '   ' ] );

		$this->assertSame( 400, $response->get_status() );
	}

	public function test_an_outsider_cannot_see_a_workspace(): void {
		$id       = $this->create_workspace();
		$response = $this->request( 'GET', '/workspaces/' . $id, [], $this->outsider_id );

		// 403 rather than 404 on purpose: distinguishing "does not exist" from
		// "you cannot see it" would confirm which private workspaces are real.
		$this->assertSame( 403, $response->get_status() );
	}

	public function test_listing_only_returns_workspaces_you_can_reach(): void {
		$this->create_workspace( 'Mine' );

		$mine = $this->request( 'GET', '/workspaces' )->get_data()['data'];
		$this->assertCount( 1, $mine );

		$theirs = $this->request( 'GET', '/workspaces', [], $this->outsider_id )->get_data()['data'];
		$this->assertCount( 0, $theirs );
	}

	// -------------------------------------------------------------------------
	// Members
	// -------------------------------------------------------------------------

	public function test_invite_accept_and_role_change(): void {
		$id = $this->create_workspace();

		$invite = $this->request( 'POST', '/workspaces/' . $id . '/members', [
			'username' => 'ws_editor',
			'role'     => 'editor',
		] );
		$this->assertSame( 200, $invite->get_status() );
		$this->assertSame( 'invited', $invite->get_data()['data']['status'] );

		// An invitee has no access until they accept, so the accept route must
		// not require it.
		$accept = $this->request( 'POST', '/workspaces/' . $id . '/accept', [], $this->editor_id );
		$this->assertSame( 200, $accept->get_status() );

		$show = $this->request( 'GET', '/workspaces/' . $id, [], $this->editor_id );
		$this->assertSame( 'editor', $show->get_data()['data']['role'] );
		$this->assertTrue( $show->get_data()['data']['can_edit'] );
		$this->assertFalse( $show->get_data()['data']['can_manage'] );
	}

	public function test_the_last_owner_cannot_be_demoted_or_removed(): void {
		$id = $this->create_workspace();

		$demote = $this->request( 'PUT', '/workspaces/' . $id . '/members/' . $this->owner_id, [
			'role' => 'viewer',
		] );
		$this->assertSame( 400, $demote->get_status(), 'A workspace must keep at least one owner.' );

		$remove = $this->request( 'DELETE', '/workspaces/' . $id . '/members/' . $this->owner_id );
		$this->assertSame( 400, $remove->get_status() );
	}

	public function test_an_editor_cannot_invite_an_editor(): void {
		$id = $this->create_workspace();
		$this->request( 'POST', '/workspaces/' . $id . '/members', [ 'username' => 'ws_editor', 'role' => 'editor' ] );
		$this->request( 'POST', '/workspaces/' . $id . '/accept', [], $this->editor_id );

		$response = $this->request( 'POST', '/workspaces/' . $id . '/members', [
			'username' => 'ws_outsider',
			'role'     => 'editor',
		], $this->editor_id );

		// Otherwise an editor could grant someone the power to remove them.
		$this->assertSame( 403, $response->get_status() );
	}

	// -------------------------------------------------------------------------
	// Documents and the lock
	// -------------------------------------------------------------------------

	public function test_document_lifecycle_with_versions(): void {
		$id = $this->create_workspace();

		$create = $this->request( 'POST', '/workspaces/' . $id . '/documents', [
			'title'   => 'Launch checklist',
			'content' => "one\ntwo",
		] );
		$this->assertSame( 200, $create->get_status() );

		$doc_id = (int) $create->get_data()['data']['id'];
		$this->assertSame( 1, $create->get_data()['data']['version'] );

		// Saving requires the lock.
		$this->assertSame(
			200,
			$this->request( 'POST', "/workspaces/{$id}/documents/{$doc_id}/lock" )->get_status()
		);

		$save = $this->request( 'PUT', "/workspaces/{$id}/documents/{$doc_id}", [
			'content' => "one\ntwo\nthree",
		] );
		$this->assertSame( 200, $save->get_status() );
		$this->assertSame( 2, $save->get_data()['data']['version'] );

		// Identical content must not manufacture a version — autosave fires on
		// a timer as well as on edit.
		$again = $this->request( 'PUT', "/workspaces/{$id}/documents/{$doc_id}", [
			'content' => "one\ntwo\nthree",
		] );
		$this->assertSame( 2, $again->get_data()['data']['version'] );

		$versions = $this->request( 'GET', "/workspaces/{$id}/documents/{$doc_id}/versions" )->get_data()['data'];
		$this->assertCount( 2, $versions );

		$diff = $this->request( 'GET', "/workspaces/{$id}/documents/{$doc_id}/versions/2/diff" )->get_data()['data'];
		$this->assertSame( 1, $diff['summary']['added'] );
		$this->assertSame( 0, $diff['summary']['removed'] );

		// Restoring writes a NEW version rather than rewinding.
		$restore = $this->request( 'POST', "/workspaces/{$id}/documents/{$doc_id}/versions/1/restore" );
		$this->assertSame( 200, $restore->get_status() );
		$this->assertSame( 3, $restore->get_data()['data']['version'] );
		$this->assertSame( "one\ntwo", $restore->get_data()['data']['content'] );
	}

	public function test_a_second_person_cannot_take_a_held_lock(): void {
		$id = $this->create_workspace();
		$this->request( 'POST', '/workspaces/' . $id . '/members', [ 'username' => 'ws_editor', 'role' => 'editor' ] );
		$this->request( 'POST', '/workspaces/' . $id . '/accept', [], $this->editor_id );

		$doc_id = (int) $this->request( 'POST', '/workspaces/' . $id . '/documents', [ 'title' => 'Doc' ] )
			->get_data()['data']['id'];

		$this->request( 'POST', "/workspaces/{$id}/documents/{$doc_id}/lock" );

		$second = $this->request( 'POST', "/workspaces/{$id}/documents/{$doc_id}/lock", [], $this->editor_id );
		$this->assertSame( 409, $second->get_status(), 'Busy, not forbidden — the caller has permission.' );

		// And their save is refused rather than overwriting the holder.
		$save = $this->request( 'PUT', "/workspaces/{$id}/documents/{$doc_id}", [ 'content' => 'theirs' ], $this->editor_id );
		$this->assertSame( 409, $save->get_status() );
	}

	public function test_the_holder_can_renew_their_own_lock(): void {
		$id     = $this->create_workspace();
		$doc_id = (int) $this->request( 'POST', '/workspaces/' . $id . '/documents', [ 'title' => 'Doc' ] )
			->get_data()['data']['id'];

		$this->request( 'POST', "/workspaces/{$id}/documents/{$doc_id}/lock" );

		// The heartbeat is the same call, so this must succeed rather than
		// collide with itself.
		$this->assertSame(
			200,
			$this->request( 'POST', "/workspaces/{$id}/documents/{$doc_id}/lock" )->get_status()
		);
	}

	public function test_force_release_hands_the_document_over(): void {
		$id     = $this->create_workspace();
		$doc_id = (int) $this->request( 'POST', '/workspaces/' . $id . '/documents', [ 'title' => 'Doc' ] )
			->get_data()['data']['id'];

		$this->request( 'POST', '/workspaces/' . $id . '/members', [ 'username' => 'ws_editor', 'role' => 'editor' ] );
		$this->request( 'POST', '/workspaces/' . $id . '/accept', [], $this->editor_id );
		$this->request( 'POST', "/workspaces/{$id}/documents/{$doc_id}/lock", [], $this->editor_id );

		$force = $this->request( 'POST', "/workspaces/{$id}/documents/{$doc_id}/lock/force" );
		$this->assertSame( 200, $force->get_status() );
		$this->assertSame( $this->editor_id, $force->get_data()['data']['previous_holder'] );

		$this->assertSame(
			200,
			$this->request( 'POST', "/workspaces/{$id}/documents/{$doc_id}/lock" )->get_status()
		);
	}

	// -------------------------------------------------------------------------
	// Board
	// -------------------------------------------------------------------------

	public function test_board_seeds_columns_and_completes_tasks(): void {
		$id    = $this->create_workspace();
		$board = $this->request( 'GET', '/workspaces/' . $id . '/board' )->get_data()['data'];

		$this->assertCount( 3, $board['columns'], 'A new board seeds To do / In progress / Done.' );

		$done = null;
		foreach ( $board['columns'] as $column ) {
			if ( $column['is_done'] ) {
				$done = $column;
			}
		}
		$this->assertNotNull( $done, 'One seeded column must be flagged as done.' );

		$task = $this->request( 'POST', '/workspaces/' . $id . '/board/tasks', [
			'title'     => 'Write the copy',
			'column_id' => $board['columns'][0]['id'],
		] )->get_data()['data'];

		$this->assertFalse( $task['completed'] );

		// completed_at is derived from the destination column, not set separately.
		$moved = $this->request( 'POST', '/workspaces/' . $id . '/board/tasks/' . $task['id'] . '/move', [
			'column_id' => $done['id'],
		] )->get_data()['data'];

		$this->assertTrue( $moved['completed'] );

		// Moving back out clears it again.
		$back = $this->request( 'POST', '/workspaces/' . $id . '/board/tasks/' . $task['id'] . '/move', [
			'column_id' => $board['columns'][0]['id'],
		] )->get_data()['data'];

		$this->assertFalse( $back['completed'] );
	}

	public function test_deleting_a_column_moves_its_cards_rather_than_orphaning_them(): void {
		$id    = $this->create_workspace();
		$board = $this->request( 'GET', '/workspaces/' . $id . '/board' )->get_data()['data'];
		$first = $board['columns'][0];

		$this->request( 'POST', '/workspaces/' . $id . '/board/tasks', [
			'title'     => 'Homeless task',
			'column_id' => $first['id'],
		] );

		$delete = $this->request( 'DELETE', '/workspaces/' . $id . '/board/columns/' . $first['id'] );
		$this->assertSame( 200, $delete->get_status() );

		$after = $this->request( 'GET', '/workspaces/' . $id . '/board' )->get_data()['data'];

		$total = 0;
		foreach ( $after['columns'] as $column ) {
			$total += count( $column['tasks'] );
		}

		$this->assertSame( 1, $total, 'The card should have moved, not vanished.' );
		$this->assertCount( 2, $after['columns'] );
	}

	public function test_a_board_keeps_at_least_one_column(): void {
		$id    = $this->create_workspace();
		$board = $this->request( 'GET', '/workspaces/' . $id . '/board' )->get_data()['data'];

		foreach ( $board['columns'] as $index => $column ) {
			$response = $this->request( 'DELETE', '/workspaces/' . $id . '/board/columns/' . $column['id'] );

			if ( $index < 2 ) {
				$this->assertSame( 200, $response->get_status() );
			} else {
				// An empty board could not accept new tasks at all.
				$this->assertSame( 400, $response->get_status() );
			}
		}
	}

	// -------------------------------------------------------------------------
	// Activity, export and sharing
	// -------------------------------------------------------------------------

	public function test_activity_records_what_happened(): void {
		$id = $this->create_workspace();
		$this->request( 'POST', '/workspaces/' . $id . '/documents', [ 'title' => 'Doc' ] );

		$activity = $this->request( 'GET', '/workspaces/' . $id . '/activity' )->get_data()['data'];
		$types    = array_column( $activity, 'type' );

		$this->assertContains( 'workspace_created', $types );
		$this->assertContains( 'document_created', $types );
		$this->assertNotEmpty( $activity[0]['text'], 'Every row needs a human sentence.' );
	}

	public function test_analytics_counts_tasks(): void {
		$id    = $this->create_workspace();
		$board = $this->request( 'GET', '/workspaces/' . $id . '/board' )->get_data()['data'];

		$this->request( 'POST', '/workspaces/' . $id . '/board/tasks', [
			'title'     => 'One',
			'column_id' => $board['columns'][0]['id'],
		] );

		$stats = $this->request( 'GET', '/workspaces/' . $id . '/analytics' )->get_data()['data'];

		$this->assertSame( 1, $stats['totals']['tasks_total'] );
		$this->assertSame( 1, $stats['totals']['tasks_open'] );
		$this->assertNotEmpty( $stats['people'] );
	}

	public function test_an_invite_only_workspace_cannot_be_shared_to_the_feed(): void {
		$id = $this->create_workspace();

		$response = $this->request( 'POST', '/workspaces/' . $id . '/share' );

		// The feed reaches people who cannot open the workspace, so only ones
		// inside a public group may be announced.
		$this->assertSame( 400, $response->get_status() );
	}

	public function test_archiving_is_a_toggle(): void {
		$id = $this->create_workspace();

		$this->assertSame( 'archived', $this->request( 'POST', '/workspaces/' . $id . '/archive' )->get_data()['data']['status'] );
		$this->assertSame( 'active', $this->request( 'POST', '/workspaces/' . $id . '/archive' )->get_data()['data']['status'] );
	}

	public function test_archived_workspaces_leave_the_default_list(): void {
		$id = $this->create_workspace();
		$this->request( 'POST', '/workspaces/' . $id . '/archive' );

		$this->assertCount( 0, $this->request( 'GET', '/workspaces' )->get_data()['data'] );
		$this->assertCount( 1, $this->request( 'GET', '/workspaces', [ 'filter' => 'archived' ] )->get_data()['data'] );
	}

	public function test_task_comments(): void {
		$id    = $this->create_workspace();
		$board = $this->request( 'GET', '/workspaces/' . $id . '/board' )->get_data()['data'];

		$task_id = (int) $this->request( 'POST', '/workspaces/' . $id . '/board/tasks', [
			'title'     => 'Needs discussion',
			'column_id' => $board['columns'][0]['id'],
		] )->get_data()['data']['id'];

		$added = $this->request( 'POST', '/workspaces/' . $id . '/board/tasks/' . $task_id . '/comments', [
			'content' => 'Started on this',
		] );
		$this->assertSame( 200, $added->get_status() );

		$comments = $this->request( 'GET', '/workspaces/' . $id . '/board/tasks/' . $task_id . '/comments' )
			->get_data()['data'];
		$this->assertCount( 1, $comments );
		$this->assertSame( 'Started on this', $comments[0]['content'] );

		// An empty comment is refused rather than stored.
		$this->assertSame(
			400,
			$this->request( 'POST', '/workspaces/' . $id . '/board/tasks/' . $task_id . '/comments', [
				'content' => '   ',
			] )->get_status()
		);
	}

	public function test_adding_and_reordering_columns(): void {
		$id     = $this->create_workspace();
		$before = $this->request( 'GET', '/workspaces/' . $id . '/board' )->get_data()['data'];

		$new = $this->request( 'POST', '/workspaces/' . $id . '/board/columns', [ 'name' => 'Blocked' ] );
		$this->assertSame( 200, $new->get_status() );

		$after = $this->request( 'GET', '/workspaces/' . $id . '/board' )->get_data()['data'];
		$this->assertCount( count( $before['columns'] ) + 1, $after['columns'] );

		$reversed = array_reverse( array_column( $after['columns'], 'id' ) );
		$this->assertSame(
			200,
			$this->request( 'PUT', '/workspaces/' . $id . '/board/columns/reorder', [ 'order' => $reversed ] )->get_status()
		);

		$final = $this->request( 'GET', '/workspaces/' . $id . '/board' )->get_data()['data'];
		$this->assertSame( $reversed, array_column( $final['columns'], 'id' ) );
	}

	public function test_templates_are_listed(): void {
		$templates = $this->request( 'GET', '/workspaces/templates' )->get_data()['data'];

		$this->assertIsArray( $templates );
	}

	public function test_saving_a_workspace_as_a_template_captures_its_shape(): void {
		$id = $this->create_workspace();
		$this->request( 'POST', '/workspaces/' . $id . '/documents', [ 'title' => 'Brief', 'content' => 'text' ] );

		$saved = $this->request( 'POST', '/workspaces/' . $id . '/template', [ 'name' => 'My template' ] );
		$this->assertSame( 200, $saved->get_status() );

		$template_id = (int) $saved->get_data()['data']['id'];

		// Creating from it copies the documents in.
		$from = $this->request( 'POST', '/workspaces', [
			'name'        => 'From template',
			'template_id' => $template_id,
		] );
		$this->assertSame( 200, $from->get_status() );

		$new_id    = (int) $from->get_data()['data']['id'];
		$documents = $this->request( 'GET', '/workspaces/' . $new_id . '/documents' )->get_data()['data'];

		$this->assertNotEmpty( $documents );
		$this->assertSame( 'Brief', $documents[0]['title'] );
	}
}
