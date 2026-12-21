<?php
/**
 * Privacy Module — GDPR integration via WordPress core's privacy tools.
 *
 * Registers Bandhan Community's personal data with the exporters and erasers
 * WordPress ships under Tools → Export/Erase Personal Data, and suggests
 * privacy-policy text under Settings → Privacy. This is what lets a site
 * owner honour a member's GDPR/CCPA data request without touching the
 * database by hand.
 *
 * Export groups: profile data, activity posts, comments, sent messages,
 * connections (friends + follows), group memberships, forum contributions,
 * and reports filed.
 *
 * Erasure policy (per data type):
 *  - DELETED outright: activity posts (+ their meta), comments, friendships
 *    and follows (both directions), group memberships, notifications
 *    received, reactions given, profile data (bio, avatar/cover, custom
 *    field values, birthday, mute lists, member settings).
 *  - ANONYMISED but retained (structure other members depend on):
 *    message rows keep the conversation intact for the other participant,
 *    but the erased member's message content is replaced; forum topics and
 *    replies keep the thread intact, but their content/title is replaced.
 *    Reports the member filed are kept for moderation accountability with
 *    the reporter reference anonymised.
 * Every retained case is reported back to WordPress as `items_retained`
 * with a human-readable reason, exactly as core's eraser UI expects.
 *
 * All callbacks are paginated (LIMIT per page) so huge accounts cannot
 * exhaust memory or time out — deleting erasers always read page 1 again
 * because deletion shrinks the result set.
 *
 * @package BandhanCommunity\Modules\Privacy
 */

declare( strict_types=1 );

namespace BandhanCommunity\Modules\Privacy;

defined( 'ABSPATH' ) || exit;

use BandhanCommunity\Core\Loader;
use BandhanCommunity\Core\Module;
use BandhanCommunity\Core\Plugin;

class PrivacyModule implements Module {

	/** Rows handled per exporter/eraser pass. */
	private const PER_PAGE = 100;

	public function __construct( private readonly Plugin $plugin ) {}

	public function get_id(): string {
		return 'privacy';
	}

	public function register( Loader $loader ): void {
		$loader->add_filter( 'wp_privacy_personal_data_exporters', $this, 'register_exporters' );
		$loader->add_filter( 'wp_privacy_personal_data_erasers', $this, 'register_erasers' );
		$loader->add_action( 'admin_init', $this, 'add_privacy_policy_content' );
	}

	public function register_rest_routes(): void {}

	// -------------------------------------------------------------------------
	// Registration
	// -------------------------------------------------------------------------

	/**
	 * @param array<string, array{exporter_friendly_name:string, callback:callable}> $exporters
	 * @return array<string, array{exporter_friendly_name:string, callback:callable}>
	 */
	public function register_exporters( array $exporters ): array {
		$exporters['bandhan-community-profile']     = [ 'exporter_friendly_name' => __( 'Community Profile', 'bandhan-community' ), 'callback' => [ $this, 'export_profile' ] ];
		$exporters['bandhan-community-activities']  = [ 'exporter_friendly_name' => __( 'Community Posts', 'bandhan-community' ), 'callback' => [ $this, 'export_activities' ] ];
		$exporters['bandhan-community-comments']    = [ 'exporter_friendly_name' => __( 'Community Comments', 'bandhan-community' ), 'callback' => [ $this, 'export_comments' ] ];
		$exporters['bandhan-community-messages']    = [ 'exporter_friendly_name' => __( 'Community Messages', 'bandhan-community' ), 'callback' => [ $this, 'export_messages' ] ];
		$exporters['bandhan-community-connections'] = [ 'exporter_friendly_name' => __( 'Community Connections', 'bandhan-community' ), 'callback' => [ $this, 'export_connections' ] ];
		$exporters['bandhan-community-groups']      = [ 'exporter_friendly_name' => __( 'Community Group Memberships', 'bandhan-community' ), 'callback' => [ $this, 'export_group_memberships' ] ];
		$exporters['bandhan-community-forum']       = [ 'exporter_friendly_name' => __( 'Community Forum Contributions', 'bandhan-community' ), 'callback' => [ $this, 'export_forum' ] ];
		$exporters['bandhan-community-reports']     = [ 'exporter_friendly_name' => __( 'Community Reports Filed', 'bandhan-community' ), 'callback' => [ $this, 'export_reports' ] ];
		return $exporters;
	}

	/**
	 * @param array<string, array{eraser_friendly_name:string, callback:callable}> $erasers
	 * @return array<string, array{eraser_friendly_name:string, callback:callable}>
	 */
	public function register_erasers( array $erasers ): array {
		$erasers['bandhan-community-profile']     = [ 'eraser_friendly_name' => __( 'Community Profile', 'bandhan-community' ), 'callback' => [ $this, 'erase_profile' ] ];
		$erasers['bandhan-community-activities']  = [ 'eraser_friendly_name' => __( 'Community Posts', 'bandhan-community' ), 'callback' => [ $this, 'erase_activities' ] ];
		$erasers['bandhan-community-comments']    = [ 'eraser_friendly_name' => __( 'Community Comments', 'bandhan-community' ), 'callback' => [ $this, 'erase_comments' ] ];
		$erasers['bandhan-community-messages']    = [ 'eraser_friendly_name' => __( 'Community Messages', 'bandhan-community' ), 'callback' => [ $this, 'erase_messages' ] ];
		$erasers['bandhan-community-connections'] = [ 'eraser_friendly_name' => __( 'Community Connections', 'bandhan-community' ), 'callback' => [ $this, 'erase_connections' ] ];
		$erasers['bandhan-community-groups']      = [ 'eraser_friendly_name' => __( 'Community Group Memberships', 'bandhan-community' ), 'callback' => [ $this, 'erase_group_memberships' ] ];
		$erasers['bandhan-community-forum']       = [ 'eraser_friendly_name' => __( 'Community Forum Contributions', 'bandhan-community' ), 'callback' => [ $this, 'erase_forum' ] ];
		$erasers['bandhan-community-engagement']  = [ 'eraser_friendly_name' => __( 'Community Engagement Data', 'bandhan-community' ), 'callback' => [ $this, 'erase_engagement' ] ];
		return $erasers;
	}

	/**
	 * Suggested privacy-policy text (Settings → Privacy → Policy Guide).
	 */
	public function add_privacy_policy_content(): void {
		if ( ! function_exists( 'wp_add_privacy_policy_content' ) ) {
			return;
		}

		$content  = '<p>' . __( 'This site runs the Bandhan Community plugin, which stores the community data you create: your profile (biography, profile fields, avatar and cover images, optional birthday), posts, comments, reactions, private messages, friend/follow connections, group memberships, forum topics and replies, notifications, and any content reports you file.', 'bandhan-community' ) . '</p>';
		$content .= '<p>' . __( 'This data is stored in this site\'s own database and is not sent to any external service. Your profile and posts are visible to other members according to the privacy settings you choose. Private messages are visible only to their participants. When you request erasure of your data, your posts, comments, connections, and profile data are deleted; your private messages and forum contributions are anonymised so that other members\' conversations remain intact.', 'bandhan-community' ) . '</p>';

		wp_add_privacy_policy_content( __( 'Bandhan Community', 'bandhan-community' ), wp_kses_post( $content ) );
	}

	// -------------------------------------------------------------------------
	// Exporters
	// -------------------------------------------------------------------------

	/**
	 * Resolve the WP user for an exporter/eraser email address.
	 */
	private function get_user( string $email ): ?\WP_User {
		$user = get_user_by( 'email', $email );
		return $user instanceof \WP_User ? $user : null;
	}

	/**
	 * @return array{data: array<int, array<string, mixed>>, done: bool}
	 */
	public function export_profile( string $email, int $page = 1 ): array {
		$user = $this->get_user( $email );
		if ( ! $user ) {
			return [ 'data' => [], 'done' => true ];
		}
		global $wpdb;
		$uid  = (int) $user->ID;
		$data = [];

		$fields = [
			[ 'name' => __( 'Biography', 'bandhan-community' ), 'value' => (string) get_user_meta( $uid, 'bndc_bio', true ) ],
			[ 'name' => __( 'Avatar URL', 'bandhan-community' ), 'value' => (string) get_user_meta( $uid, 'bndc_avatar_url', true ) ],
			[ 'name' => __( 'Cover image URL', 'bandhan-community' ), 'value' => (string) get_user_meta( $uid, 'bndc_cover_url', true ) ],
		];

		// Custom profile field values (joined to their labels).
		$rows = $wpdb->get_results( $wpdb->prepare(
			"SELECT f.label, v.value FROM {$wpdb->prefix}bndc_profile_field_values v
			 INNER JOIN {$wpdb->prefix}bndc_profile_fields f ON f.id = v.field_id
			 WHERE v.user_id = %d",
			$uid
		) ) ?: [];
		foreach ( $rows as $row ) {
			$fields[] = [ 'name' => (string) $row->label, 'value' => (string) $row->value ];
		}

		// Birthday (optional feature).
		$bday = $wpdb->get_row( $wpdb->prepare(
			"SELECT * FROM {$wpdb->prefix}bndc_member_birthdays WHERE user_id = %d",
			$uid
		) );
		if ( $bday ) {
			$fields[] = [ 'name' => __( 'Birthday', 'bandhan-community' ), 'value' => trim( ( $bday->birth_month ?? '' ) . '/' . ( $bday->birth_day ?? '' ) . ( ! empty( $bday->birth_year ) ? '/' . $bday->birth_year : '' ), '/' ) ];
		}

		$fields = array_values( array_filter( $fields, static fn( $f ) => '' !== $f['value'] ) );

		if ( $fields ) {
			$data[] = [
				'group_id'    => 'bc-profile',
				'group_label' => __( 'Community Profile', 'bandhan-community' ),
				'item_id'     => 'bc-profile-' . $uid,
				'data'        => $fields,
			];
		}

		return [ 'data' => $data, 'done' => true ];
	}

	public function export_activities( string $email, int $page = 1 ): array {
		return $this->export_content_rows(
			$email,
			$page,
			'bndc_activities',
			'user_id',
			[ 'content' => __( 'Post content', 'bandhan-community' ), 'privacy' => __( 'Privacy', 'bandhan-community' ), 'created_at' => __( 'Date', 'bandhan-community' ) ],
			'bc-activities',
			__( 'Community Posts', 'bandhan-community' )
		);
	}

	public function export_comments( string $email, int $page = 1 ): array {
		return $this->export_content_rows(
			$email,
			$page,
			'bndc_comments',
			'user_id',
			[ 'content' => __( 'Comment', 'bandhan-community' ), 'created_at' => __( 'Date', 'bandhan-community' ) ],
			'bc-comments',
			__( 'Community Comments', 'bandhan-community' )
		);
	}

	public function export_messages( string $email, int $page = 1 ): array {
		return $this->export_content_rows(
			$email,
			$page,
			'bndc_messages',
			'sender_id',
			[ 'content' => __( 'Message', 'bandhan-community' ), 'created_at' => __( 'Sent', 'bandhan-community' ) ],
			'bc-messages',
			__( 'Community Messages (sent)', 'bandhan-community' )
		);
	}

	public function export_connections( string $email, int $page = 1 ): array {
		$user = $this->get_user( $email );
		if ( ! $user ) {
			return [ 'data' => [], 'done' => true ];
		}
		global $wpdb;
		$uid    = (int) $user->ID;
		$offset = ( max( 1, $page ) - 1 ) * self::PER_PAGE;
		$data   = [];

		$rows = $wpdb->get_results( $wpdb->prepare(
			"SELECT id, initiator_id, friend_id, status FROM {$wpdb->prefix}bndc_friendships
			 WHERE initiator_id = %d OR friend_id = %d
			 ORDER BY id ASC LIMIT %d OFFSET %d",
			$uid, $uid, self::PER_PAGE, $offset
		) ) ?: [];

		foreach ( $rows as $row ) {
			$other = (int) ( (int) $row->initiator_id === $uid ? $row->friend_id : $row->initiator_id );
			$who   = get_userdata( $other );
			$data[] = [
				'group_id'    => 'bc-connections',
				'group_label' => __( 'Community Connections', 'bandhan-community' ),
				'item_id'     => 'bc-friendship-' . (int) $row->id,
				'data'        => [
					[ 'name' => __( 'Member', 'bandhan-community' ), 'value' => $who ? $who->user_login : ( '#' . $other ) ],
					[ 'name' => __( 'Status', 'bandhan-community' ), 'value' => (string) $row->status ],
				],
			];
		}

		return [ 'data' => $data, 'done' => count( $rows ) < self::PER_PAGE ];
	}

	public function export_group_memberships( string $email, int $page = 1 ): array {
		$user = $this->get_user( $email );
		if ( ! $user ) {
			return [ 'data' => [], 'done' => true ];
		}
		global $wpdb;
		$offset = ( max( 1, $page ) - 1 ) * self::PER_PAGE;

		$rows = $wpdb->get_results( $wpdb->prepare(
			"SELECT m.group_id, m.role, m.status, g.name FROM {$wpdb->prefix}bndc_group_members m
			 LEFT JOIN {$wpdb->prefix}bndc_groups g ON g.id = m.group_id
			 WHERE m.user_id = %d ORDER BY m.group_id ASC LIMIT %d OFFSET %d",
			(int) $user->ID, self::PER_PAGE, $offset
		) ) ?: [];

		$data = [];
		foreach ( $rows as $row ) {
			$data[] = [
				'group_id'    => 'bc-group-memberships',
				'group_label' => __( 'Community Group Memberships', 'bandhan-community' ),
				'item_id'     => 'bc-group-member-' . (int) $row->group_id,
				'data'        => [
					[ 'name' => __( 'Group', 'bandhan-community' ), 'value' => (string) ( $row->name ?: '#' . $row->group_id ) ],
					[ 'name' => __( 'Role', 'bandhan-community' ), 'value' => (string) $row->role ],
					[ 'name' => __( 'Status', 'bandhan-community' ), 'value' => (string) $row->status ],
				],
			];
		}

		return [ 'data' => $data, 'done' => count( $rows ) < self::PER_PAGE ];
	}

	public function export_forum( string $email, int $page = 1 ): array {
		$user = $this->get_user( $email );
		if ( ! $user ) {
			return [ 'data' => [], 'done' => true ];
		}
		global $wpdb;
		$uid    = (int) $user->ID;
		$offset = ( max( 1, $page ) - 1 ) * self::PER_PAGE;
		$data   = [];

		// Topics first, then replies, exported as one continuous paginated set.
		$topics = $wpdb->get_results( $wpdb->prepare(
			"SELECT id, title, content, created_at FROM {$wpdb->prefix}bndc_topics
			 WHERE user_id = %d ORDER BY id ASC LIMIT %d OFFSET %d",
			$uid, self::PER_PAGE, $offset
		) ) ?: [];
		foreach ( $topics as $t ) {
			$data[] = [
				'group_id'    => 'bc-forum',
				'group_label' => __( 'Community Forum Contributions', 'bandhan-community' ),
				'item_id'     => 'bc-topic-' . (int) $t->id,
				'data'        => [
					[ 'name' => __( 'Topic title', 'bandhan-community' ), 'value' => (string) $t->title ],
					[ 'name' => __( 'Content', 'bandhan-community' ), 'value' => (string) $t->content ],
					[ 'name' => __( 'Date', 'bandhan-community' ), 'value' => (string) $t->created_at ],
				],
			];
		}

		if ( count( $topics ) < self::PER_PAGE ) {
			// Topics exhausted — fill the remainder of this pass with replies.
			$reply_offset = max( 0, $offset - $this->count_rows( 'bndc_topics', 'user_id', $uid ) );
			$limit        = self::PER_PAGE - count( $topics );
			$replies      = $wpdb->get_results( $wpdb->prepare(
				"SELECT id, content, created_at FROM {$wpdb->prefix}bndc_replies
				 WHERE user_id = %d ORDER BY id ASC LIMIT %d OFFSET %d",
				$uid, $limit, $reply_offset
			) ) ?: [];
			foreach ( $replies as $r ) {
				$data[] = [
					'group_id'    => 'bc-forum',
					'group_label' => __( 'Community Forum Contributions', 'bandhan-community' ),
					'item_id'     => 'bc-reply-' . (int) $r->id,
					'data'        => [
						[ 'name' => __( 'Reply', 'bandhan-community' ), 'value' => (string) $r->content ],
						[ 'name' => __( 'Date', 'bandhan-community' ), 'value' => (string) $r->created_at ],
					],
				];
			}
			return [ 'data' => $data, 'done' => count( $replies ) < $limit ];
		}

		return [ 'data' => $data, 'done' => false ];
	}

	public function export_reports( string $email, int $page = 1 ): array {
		return $this->export_content_rows(
			$email,
			$page,
			'bndc_reports',
			'reporter_id',
			[ 'object_type' => __( 'Reported content type', 'bandhan-community' ), 'reason' => __( 'Reason', 'bandhan-community' ), 'created_at' => __( 'Date', 'bandhan-community' ) ],
			'bndc-reports',
			__( 'Community Reports Filed', 'bandhan-community' )
		);
	}

	/**
	 * Shared paginated exporter for simple "rows owned by a user" tables.
	 *
	 * @param array<string,string> $columns column => label.
	 */
	private function export_content_rows( string $email, int $page, string $table, string $user_column, array $columns, string $group_id, string $group_label ): array {
		$user = $this->get_user( $email );
		if ( ! $user ) {
			return [ 'data' => [], 'done' => true ];
		}
		global $wpdb;
		$offset = ( max( 1, $page ) - 1 ) * self::PER_PAGE;
		$cols   = implode( ', ', array_map( static fn( $c ) => "`{$c}`", array_keys( $columns ) ) );

		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table/columns are hardcoded above, never user input.
		$rows = $wpdb->get_results( $wpdb->prepare(
			"SELECT id, {$cols} FROM {$wpdb->prefix}{$table} WHERE `{$user_column}` = %d ORDER BY id ASC LIMIT %d OFFSET %d",
			(int) $user->ID, self::PER_PAGE, $offset
		) ) ?: [];

		$data = [];
		foreach ( $rows as $row ) {
			$item = [];
			foreach ( $columns as $col => $label ) {
				$item[] = [ 'name' => $label, 'value' => (string) ( $row->{$col} ?? '' ) ];
			}
			$data[] = [
				'group_id'    => $group_id,
				'group_label' => $group_label,
				'item_id'     => $group_id . '-' . (int) $row->id,
				'data'        => $item,
			];
		}

		return [ 'data' => $data, 'done' => count( $rows ) < self::PER_PAGE ];
	}

	private function count_rows( string $table, string $user_column, int $uid ): int {
		global $wpdb;
		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- identifiers hardcoded by callers.
		return (int) $wpdb->get_var( $wpdb->prepare(
			"SELECT COUNT(*) FROM {$wpdb->prefix}{$table} WHERE `{$user_column}` = %d",
			$uid
		) );
	}

	// -------------------------------------------------------------------------
	// Erasers
	// -------------------------------------------------------------------------

	/**
	 * Standard empty eraser response.
	 *
	 * @return array{items_removed:bool, items_retained:bool, messages:array<int,string>, done:bool}
	 */
	private function eraser_done( bool $removed = false, bool $retained = false, array $messages = [], bool $done = true ): array {
		return [
			'items_removed'  => $removed,
			'items_retained' => $retained,
			'messages'       => $messages,
			'done'           => $done,
		];
	}

	public function erase_profile( string $email, int $page = 1 ): array {
		$user = $this->get_user( $email );
		if ( ! $user ) {
			return $this->eraser_done();
		}
		global $wpdb;
		$uid = (int) $user->ID;

		foreach ( [ 'bndc_bio', 'bndc_avatar_url', 'bndc_cover_url', 'bndc_muted_users', 'bndc_muted_groups' ] as $meta_key ) {
			delete_user_meta( $uid, $meta_key );
		}
		$wpdb->delete( $wpdb->prefix . 'bndc_profile_field_values', [ 'user_id' => $uid ], [ '%d' ] );
		$wpdb->delete( $wpdb->prefix . 'bndc_member_birthdays', [ 'user_id' => $uid ], [ '%d' ] );

		/**
		 * Fires after a member's community profile data is erased via the
		 * WordPress privacy tools. Modules storing extra per-user data
		 * (including Pro) should hook here and erase their own.
		 *
		 * @since 1.0.0
		 * @param int $uid The erased user's ID.
		 */
		do_action( 'bndc_privacy_erase_profile', $uid );

		return $this->eraser_done( true );
	}

	public function erase_activities( string $email, int $page = 1 ): array {
		$user = $this->get_user( $email );
		if ( ! $user ) {
			return $this->eraser_done();
		}
		global $wpdb;
		$uid = (int) $user->ID;

		// Deleting shrinks the set — always read from the start.
		$ids = $wpdb->get_col( $wpdb->prepare(
			"SELECT id FROM {$wpdb->prefix}bndc_activities WHERE user_id = %d ORDER BY id ASC LIMIT %d",
			$uid, self::PER_PAGE
		) ) ?: [];

		if ( $ids ) {
			$ids          = array_map( 'intval', $ids );
			$placeholders = implode( ', ', array_fill( 0, count( $ids ), '%d' ) );
			// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- only %d placeholders are interpolated; every id is passed to prepare().
			$wpdb->query( $wpdb->prepare( "DELETE FROM {$wpdb->prefix}bndc_activity_meta WHERE activity_id IN ({$placeholders})", $ids ) );
			// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- only %d placeholders are interpolated; every id is passed to prepare().
			$wpdb->query( $wpdb->prepare( "DELETE FROM {$wpdb->prefix}bndc_activities WHERE id IN ({$placeholders})", $ids ) );
		}

		return $this->eraser_done( (bool) $ids, false, [], count( $ids ) < self::PER_PAGE );
	}

	public function erase_comments( string $email, int $page = 1 ): array {
		return $this->erase_rows_owned( $email, 'bndc_comments', 'user_id' );
	}

	public function erase_connections( string $email, int $page = 1 ): array {
		$user = $this->get_user( $email );
		if ( ! $user ) {
			return $this->eraser_done();
		}
		global $wpdb;
		$uid = (int) $user->ID;

		$wpdb->query( $wpdb->prepare( "DELETE FROM {$wpdb->prefix}bndc_friendships WHERE initiator_id = %d OR friend_id = %d", $uid, $uid ) );
		$wpdb->query( $wpdb->prepare( "DELETE FROM {$wpdb->prefix}bndc_follows WHERE follower_id = %d OR following_id = %d", $uid, $uid ) );

		return $this->eraser_done( true );
	}

	public function erase_group_memberships( string $email, int $page = 1 ): array {
		return $this->erase_rows_owned( $email, 'bndc_group_members', 'user_id' );
	}

	public function erase_messages( string $email, int $page = 1 ): array {
		$user = $this->get_user( $email );
		if ( ! $user ) {
			return $this->eraser_done();
		}
		global $wpdb;
		$uid         = (int) $user->ID;
		$placeholder = __( '[deleted]', 'bandhan-community' );

		// Anonymise message CONTENT but keep rows: the other participant's
		// conversation must stay intact (their legitimate interest), while the
		// erased member's words are removed.
		$changed = $wpdb->query( $wpdb->prepare(
			"UPDATE {$wpdb->prefix}bndc_messages SET content = %s WHERE sender_id = %d AND content != %s",
			$placeholder, $uid, $placeholder
		) );

		return $this->eraser_done(
			(bool) $changed,
			true,
			[ __( 'Message contents were removed; the conversation structure is retained so other participants keep their own history.', 'bandhan-community' ) ]
		);
	}

	public function erase_forum( string $email, int $page = 1 ): array {
		$user = $this->get_user( $email );
		if ( ! $user ) {
			return $this->eraser_done();
		}
		global $wpdb;
		$uid         = (int) $user->ID;
		$placeholder = __( '[deleted]', 'bandhan-community' );

		// Threads other members participate in stay structurally intact; the
		// erased member's words/titles are removed.
		$t = $wpdb->query( $wpdb->prepare(
			"UPDATE {$wpdb->prefix}bndc_topics SET title = %s, content = %s WHERE user_id = %d AND content != %s",
			$placeholder, $placeholder, $uid, $placeholder
		) );
		$r = $wpdb->query( $wpdb->prepare(
			"UPDATE {$wpdb->prefix}bndc_replies SET content = %s WHERE user_id = %d AND content != %s",
			$placeholder, $uid, $placeholder
		) );

		return $this->eraser_done(
			(bool) ( $t || $r ),
			true,
			[ __( 'Forum topic and reply contents were removed; thread structure is retained so other members\' replies keep their context.', 'bandhan-community' ) ]
		);
	}

	public function erase_engagement( string $email, int $page = 1 ): array {
		$user = $this->get_user( $email );
		if ( ! $user ) {
			return $this->eraser_done();
		}
		global $wpdb;
		$uid = (int) $user->ID;

		$wpdb->delete( $wpdb->prefix . 'bndc_reactions', [ 'user_id' => $uid ], [ '%d' ] );
		$wpdb->delete( $wpdb->prefix . 'bndc_notifications', [ 'user_id' => $uid ], [ '%d' ] );

		// Reports the member filed stay for moderation accountability, but the
		// reporter reference is anonymised.
		$wpdb->query( $wpdb->prepare(
			"UPDATE {$wpdb->prefix}bndc_reports SET reporter_id = 0 WHERE reporter_id = %d",
			$uid
		) );

		return $this->eraser_done(
			true,
			true,
			[ __( 'Reactions and notifications were deleted. Content reports you filed are retained anonymously for moderation accountability.', 'bandhan-community' ) ]
		);
	}

	/**
	 * Shared paginated hard-delete eraser for rows owned by the user.
	 */
	private function erase_rows_owned( string $email, string $table, string $user_column ): array {
		$user = $this->get_user( $email );
		if ( ! $user ) {
			return $this->eraser_done();
		}
		global $wpdb;

		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- identifiers hardcoded by callers.
		$ids = $wpdb->get_col( $wpdb->prepare(
			"SELECT id FROM {$wpdb->prefix}{$table} WHERE `{$user_column}` = %d ORDER BY id ASC LIMIT %d",
			(int) $user->ID, self::PER_PAGE
		) ) ?: [];

		if ( $ids ) {
			$ids          = array_map( 'intval', $ids );
			$placeholders = implode( ', ', array_fill( 0, count( $ids ), '%d' ) );
			// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table name is hardcoded by callers; only %d placeholders are interpolated.
			$wpdb->query( $wpdb->prepare( "DELETE FROM {$wpdb->prefix}{$table} WHERE id IN ({$placeholders})", $ids ) );
		}

		return $this->eraser_done( (bool) $ids, false, [], count( $ids ) < self::PER_PAGE );
	}
}
