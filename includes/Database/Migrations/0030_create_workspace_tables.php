<?php
/**
 * Workspaces (Pro) — collaborative workspaces with documents and task boards.
 *
 * Ten tables landing together because they are one feature: a workspace holds
 * documents (with versions) and a board (with columns, tasks and comments),
 * plus its own membership, activity log and templates.
 *
 * These live in the free plugin's migration directory on purpose. There is one
 * migration system, one BC_DB_VERSION and one bc_migrations table shared by
 * both plugins — existing Pro tables (bc_points, bc_polls, bc_stories) are all
 * defined here too. The schema is created for every install; only the module's
 * UI and REST routes are licence-gated, so a lapsed licence hides the feature
 * without destroying the data behind it.
 *
 * @package BuddyCommunity\Database\Migrations
 */

declare( strict_types=1 );

use BuddyCommunity\Database\MigrationContract;

defined( 'ABSPATH' ) || exit;

return new class() implements MigrationContract {

	/**
	 * Table names without the WordPress prefix, in dependency order.
	 *
	 * @return string[]
	 */
	private function tables(): array {
		return [
			'bc_workspaces',
			'bc_workspace_members',
			'bc_workspace_documents',
			'bc_workspace_document_versions',
			'bc_workspace_boards',
			'bc_workspace_board_columns',
			'bc_workspace_tasks',
			'bc_workspace_task_comments',
			'bc_workspace_activity',
			'bc_workspace_templates',
		];
	}

	public function up(): void {
		global $wpdb;

		$charset = $wpdb->get_charset_collate();
		$p       = $wpdb->prefix;

		require_once ABSPATH . 'wp-admin/includes/upgrade.php';

		// ---------------------------------------------------------------------
		// Workspaces
		// ---------------------------------------------------------------------
		// group_id NULL = ad-hoc workspace (invite only). Set = attached to a
		// group, where visibility decides whether group members get implicit
		// viewer access. That access is computed live against bc_group_members
		// rather than materialised here, so leaving a group revokes it at once.
		dbDelta( "CREATE TABLE IF NOT EXISTS {$p}bc_workspaces (
			id          BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
			name        VARCHAR(190) NOT NULL,
			slug        VARCHAR(190) NOT NULL,
			description TEXT NULL,
			owner_id    BIGINT UNSIGNED NOT NULL,
			group_id    BIGINT UNSIGNED NULL DEFAULT NULL,
			visibility  ENUM('group_members','invite_only') NOT NULL DEFAULT 'invite_only',
			template_id BIGINT UNSIGNED NULL DEFAULT NULL,
			color       VARCHAR(20) NULL DEFAULT NULL,
			status      ENUM('active','archived','deleted') NOT NULL DEFAULT 'active',
			created_at  DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
			updated_at  DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
			deleted_at  DATETIME NULL DEFAULT NULL,
			PRIMARY KEY (id),
			UNIQUE KEY slug (slug),
			KEY owner_id (owner_id),
			KEY group_id (group_id),
			KEY status (status),
			KEY created_at (created_at)
		) {$charset};" );

		// ---------------------------------------------------------------------
		// Workspace members
		// ---------------------------------------------------------------------
		// A deliberately different ladder from the group triad
		// (admin/moderator/member): group roles govern community moderation and
		// do not map onto "may edit this document". Multiple owners are allowed
		// so a two-person workspace is not stranded when one owner leaves.
		dbDelta( "CREATE TABLE IF NOT EXISTS {$p}bc_workspace_members (
			id           BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
			workspace_id BIGINT UNSIGNED NOT NULL,
			user_id      BIGINT UNSIGNED NOT NULL,
			role         ENUM('owner','editor','commenter','viewer') NOT NULL DEFAULT 'editor',
			status       ENUM('active','invited','removed') NOT NULL DEFAULT 'invited',
			invited_by   BIGINT UNSIGNED NULL DEFAULT NULL,
			joined_at    DATETIME NULL DEFAULT NULL,
			created_at   DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
			PRIMARY KEY (id),
			UNIQUE KEY workspace_user (workspace_id, user_id),
			KEY user_id (user_id),
			KEY role (role),
			KEY status (status)
		) {$charset};" );

		// ---------------------------------------------------------------------
		// Documents
		// ---------------------------------------------------------------------
		// content is plain text with the same markdown-style markers the post
		// composer uses; content_html is the rendered cache, regenerated on
		// save — the same pairing bc_activities uses.
		//
		// The lock columns implement turn-based editing: one holder, refreshed
		// by a heartbeat, expiring on its own so a closed laptop cannot block
		// the document forever.
		dbDelta( "CREATE TABLE IF NOT EXISTS {$p}bc_workspace_documents (
			id              BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
			workspace_id    BIGINT UNSIGNED NOT NULL,
			title           VARCHAR(255) NOT NULL,
			content         LONGTEXT NULL,
			content_html    LONGTEXT NULL,
			order_index     INT UNSIGNED NOT NULL DEFAULT 0,
			locked_by       BIGINT UNSIGNED NULL DEFAULT NULL,
			locked_at       DATETIME NULL DEFAULT NULL,
			lock_expires_at DATETIME NULL DEFAULT NULL,
			current_version INT UNSIGNED NOT NULL DEFAULT 1,
			status          ENUM('active','archived','deleted') NOT NULL DEFAULT 'active',
			created_by      BIGINT UNSIGNED NOT NULL,
			created_at      DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
			updated_at      DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
			deleted_at      DATETIME NULL DEFAULT NULL,
			PRIMARY KEY (id),
			KEY workspace_id (workspace_id),
			KEY locked_by (locked_by),
			KEY status (status),
			KEY order_index (order_index)
		) {$charset};" );

		// ---------------------------------------------------------------------
		// Document versions
		// ---------------------------------------------------------------------
		// Full snapshots rather than diffs. There is no diff/patch library in
		// this codebase, and restore-by-replaying-patches is real complexity for
		// a turn-based editor whose saves are already throttled by the autosave
		// debounce. Diffs for display are computed on read instead.
		dbDelta( "CREATE TABLE IF NOT EXISTS {$p}bc_workspace_document_versions (
			id           BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
			document_id  BIGINT UNSIGNED NOT NULL,
			version      INT UNSIGNED NOT NULL,
			content      LONGTEXT NULL,
			edited_by    BIGINT UNSIGNED NOT NULL,
			edit_summary VARCHAR(255) NULL DEFAULT NULL,
			created_at   DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
			PRIMARY KEY (id),
			UNIQUE KEY document_version (document_id, version),
			KEY document_id (document_id),
			KEY edited_by (edited_by),
			KEY created_at (created_at)
		) {$charset};" );

		// ---------------------------------------------------------------------
		// Boards and columns
		// ---------------------------------------------------------------------
		// The schema allows several boards per workspace; the v1 UI creates and
		// shows exactly one, which keeps the interface small without closing
		// the door on more later.
		dbDelta( "CREATE TABLE IF NOT EXISTS {$p}bc_workspace_boards (
			id           BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
			workspace_id BIGINT UNSIGNED NOT NULL,
			name         VARCHAR(190) NOT NULL,
			order_index  INT UNSIGNED NOT NULL DEFAULT 0,
			status       ENUM('active','archived','deleted') NOT NULL DEFAULT 'active',
			created_at   DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
			updated_at   DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
			deleted_at   DATETIME NULL DEFAULT NULL,
			PRIMARY KEY (id),
			KEY workspace_id (workspace_id),
			KEY status (status)
		) {$charset};" );

		// is_done_column drives bc_workspace_tasks.completed_at, so "completed"
		// is one timestamp rather than something inferred from a column name.
		dbDelta( "CREATE TABLE IF NOT EXISTS {$p}bc_workspace_board_columns (
			id             BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
			board_id       BIGINT UNSIGNED NOT NULL,
			name           VARCHAR(100) NOT NULL,
			order_index    INT UNSIGNED NOT NULL DEFAULT 0,
			is_done_column TINYINT(1) NOT NULL DEFAULT 0,
			created_at     DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
			updated_at     DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
			PRIMARY KEY (id),
			KEY board_id (board_id),
			KEY order_index (order_index)
		) {$charset};" );

		// ---------------------------------------------------------------------
		// Tasks and task comments
		// ---------------------------------------------------------------------
		dbDelta( "CREATE TABLE IF NOT EXISTS {$p}bc_workspace_tasks (
			id           BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
			board_id     BIGINT UNSIGNED NOT NULL,
			column_id    BIGINT UNSIGNED NOT NULL,
			title        VARCHAR(255) NOT NULL,
			description  TEXT NULL,
			assignee_id  BIGINT UNSIGNED NULL DEFAULT NULL,
			due_at       DATETIME NULL DEFAULT NULL,
			priority     ENUM('low','normal','high') NOT NULL DEFAULT 'normal',
			order_index  INT UNSIGNED NOT NULL DEFAULT 0,
			status       ENUM('active','deleted') NOT NULL DEFAULT 'active',
			completed_at DATETIME NULL DEFAULT NULL,
			created_by   BIGINT UNSIGNED NOT NULL,
			created_at   DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
			updated_at   DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
			deleted_at   DATETIME NULL DEFAULT NULL,
			PRIMARY KEY (id),
			KEY board_id (board_id),
			KEY column_id (column_id),
			KEY assignee_id (assignee_id),
			KEY status (status),
			KEY due_at (due_at),
			KEY completed_at (completed_at)
		) {$charset};" );

		dbDelta( "CREATE TABLE IF NOT EXISTS {$p}bc_workspace_task_comments (
			id         BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
			task_id    BIGINT UNSIGNED NOT NULL,
			user_id    BIGINT UNSIGNED NOT NULL,
			content    TEXT NOT NULL,
			created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
			deleted_at DATETIME NULL DEFAULT NULL,
			PRIMARY KEY (id),
			KEY task_id (task_id),
			KEY user_id (user_id)
		) {$charset};" );

		// ---------------------------------------------------------------------
		// Workspace activity
		// ---------------------------------------------------------------------
		// The in-workspace audit trail ("who changed what"), deliberately
		// separate from the global bc_activities feed — nobody wants a kanban
		// play-by-play in their timeline. Doubles as the analytics source.
		dbDelta( "CREATE TABLE IF NOT EXISTS {$p}bc_workspace_activity (
			id           BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
			workspace_id BIGINT UNSIGNED NOT NULL,
			user_id      BIGINT UNSIGNED NOT NULL,
			type         VARCHAR(60) NOT NULL,
			object_type  VARCHAR(30) NULL DEFAULT NULL,
			object_id    BIGINT UNSIGNED NULL DEFAULT NULL,
			meta         LONGTEXT NULL,
			created_at   DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
			PRIMARY KEY (id),
			KEY workspace_id (workspace_id),
			KEY user_id (user_id),
			KEY type (type),
			KEY created_at (created_at)
		) {$charset};" );

		// ---------------------------------------------------------------------
		// Templates
		// ---------------------------------------------------------------------
		// definition is a JSON blueprint copied into real rows at creation
		// time; a workspace never reads its template again afterwards, so
		// editing a template cannot retroactively change existing workspaces.
		dbDelta( "CREATE TABLE IF NOT EXISTS {$p}bc_workspace_templates (
			id          BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
			name        VARCHAR(190) NOT NULL,
			description TEXT NULL,
			scope       ENUM('system','custom') NOT NULL DEFAULT 'custom',
			created_by  BIGINT UNSIGNED NULL DEFAULT NULL,
			definition  LONGTEXT NOT NULL,
			created_at  DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
			updated_at  DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
			deleted_at  DATETIME NULL DEFAULT NULL,
			PRIMARY KEY (id),
			KEY scope (scope),
			KEY created_by (created_by)
		) {$charset};" );
	}

	public function down(): void {
		global $wpdb;

		// Reverse order so a future foreign-key pass would drop children first.
		foreach ( array_reverse( $this->tables() ) as $table ) {
			// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- table names are literals from tables().
			$wpdb->query( "DROP TABLE IF EXISTS {$wpdb->prefix}{$table}" );
		}
	}
};
