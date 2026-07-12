<?php
/**
 * DemoDataManager — install/uninstall realistic sample data for testing.
 *
 * Creates demo members, friendships, groups (with memberships), activity
 * feed posts (with reactions and comments), and reuses ForumSeeder for
 * sample forum content. Every record it creates is tracked in a single
 * option (self::OPTION_STATE) so uninstall() can remove exactly what was
 * created — nothing more — without touching real member data.
 *
 * Intended for local/staging sites only. Safe to run repeatedly: install()
 * refuses to run twice unless $force is passed (in which case it uninstalls
 * the previous run first).
 *
 * @package BuddyCommunity\Core\DemoData
 */

declare( strict_types=1 );

namespace BuddyCommunity\Core\DemoData;

use BuddyCommunity\Modules\Feed\FeedRepository;
use BuddyCommunity\Modules\Groups\GroupRepository;
use BuddyCommunity\Modules\Friends\FriendRepository;
use BuddyCommunity\Modules\Forum\ForumSeeder;

class DemoDataManager {

	/**
	 * Option that stores every ID this manager has created, so uninstall()
	 * can precisely reverse an install() without guessing.
	 */
	public const OPTION_STATE = 'bc_demo_data_state';

	/**
	 * User meta flag set on every demo user, used as a defensive fallback
	 * when locating demo accounts (in case the state option was lost).
	 */
	public const USER_META_FLAG = 'bc_demo_user';

	private FeedRepository $feed;
	private GroupRepository $groups;
	private FriendRepository $friends;

	public function __construct() {
		$this->feed    = new FeedRepository();
		$this->groups  = new GroupRepository();
		$this->friends = new FriendRepository();
	}

	// -------------------------------------------------------------------------
	// Public API
	// -------------------------------------------------------------------------

	public function is_installed(): bool {
		return ! empty( $this->get_state() );
	}

	/**
	 * @return array<string,mixed>
	 */
	public function get_state(): array {
		return (array) get_option( self::OPTION_STATE, [] );
	}

	/**
	 * Summary used by the admin UI (counts + timestamps), never raw ID lists.
	 *
	 * @return array<string,mixed>
	 */
	public function get_summary(): array {
		$state = $this->get_state();

		return [
			'installed'        => $this->is_installed(),
			'categories'       => array_map( 'strval', (array) ( $state['categories'] ?? [] ) ),
			'users'            => count( (array) ( $state['users'] ?? [] ) ),
			'groups'           => count( (array) ( $state['groups'] ?? [] ) ),
			'activities'       => count( (array) ( $state['activities'] ?? [] ) ),
			'comments'         => count( (array) ( $state['comments'] ?? [] ) ),
			'forum_seeded'     => ! empty( $state['forum_seeded'] ),
			'forum_pro_seeded' => ! empty( $state['forum_pro_seeded'] ),
			'conversations'    => count( (array) ( $state['conversations'] ?? [] ) ),
			'messages'         => count( (array) ( $state['messages'] ?? [] ) ),
			'polls'            => count( (array) ( $state['polls'] ?? [] ) ),
			'stories'          => count( (array) ( $state['stories'] ?? [] ) ),
			'events'           => count( (array) ( $state['events'] ?? [] ) ),
			'bookmarks'        => count( (array) ( $state['bookmarks'] ?? [] ) ),
			'feelings_seeded'  => ! empty( $state['feelings_seeded'] ),
			'reshares'         => count( (array) ( $state['reshares'] ?? [] ) ),
			'pinned'           => ! empty( $state['pinned_activity'] ),
			'scheduled_posts'  => count( (array) ( $state['scheduled_activities'] ?? [] ) ),
			'gamification_seeded' => ! empty( $state['gamification_seeded'] ),
			'installed_at'     => (int) ( $state['installed_at'] ?? 0 ),
		];
	}

	/**
	 * Install demo data for the given categories. Refuses to run if already
	 * installed unless $force. Every category is validated server-side against
	 * {@see bc_demo_data_categories()} and Pro categories are silently dropped
	 * unless {@see bc_is_pro()} — the client-side UI hides/disables them too,
	 * but that is only a convenience; this is the actual enforcement point.
	 *
	 * @param string[] $categories Category ids to install (see bc_demo_data_categories()).
	 * @param bool     $force      Reinstall (removing any previous demo data first).
	 * @return array{users:int,groups:int,activities:int,comments:int,forum_seeded:bool}|\WP_Error
	 */
	public function install( array $categories, bool $force = false ): array|\WP_Error {
		$categories = $this->sanitize_categories( $categories );

		if ( empty( $categories ) ) {
			return new \WP_Error(
				'bc_demo_no_categories',
				__( 'Select at least one data category to import.', 'buddycommunity' )
			);
		}

		if ( $this->is_installed() ) {
			if ( ! $force ) {
				return new \WP_Error(
					'bc_demo_already_installed',
					__( 'Demo data is already installed. Remove it first, or reinstall to refresh it.', 'buddycommunity' )
				);
			}
			$this->uninstall();
		}

		$state = [
			'categories'           => $categories,
			'users'                => [],
			'friendships'          => [],
			'groups'               => [],
			'activities'           => [],
			'comments'             => [],
			'forum_seeded'         => false,
			'forum_pro_seeded'     => false,
			'conversations'        => [],
			'messages'             => [],
			'polls'                => [],
			'stories'              => [],
			'events'               => [],
			'bookmarks'            => [],
			'feelings_seeded'      => false,
			'reshares'             => [],
			'pinned_activity'      => 0,
			'scheduled_activities' => [],
			'gamification_seeded'  => false,
			'installed_at'         => time(),
		];

		// Members are the foundation every other category attributes content
		// to, and sanitize_categories() guarantees they're always present here.
		$state['users'] = $this->create_demo_users();

		if ( count( $state['users'] ) < 2 ) {
			return new \WP_Error(
				'bc_demo_users_failed',
				__( 'Could not create demo member accounts. Check that user registration is not blocked at the WordPress level.', 'buddycommunity' )
			);
		}

		$state['friendships'] = $this->create_demo_friendships( $state['users'] );

		if ( in_array( 'groups', $categories, true ) ) {
			$state['groups'] = $this->create_demo_groups( $state['users'] );
		}

		if ( in_array( 'activities', $categories, true ) ) {
			$activity_result     = $this->create_demo_activities( $state['users'], $state['groups'] );
			$state['activities'] = $activity_result['activities'];
			$state['comments']   = $activity_result['comments'];
		}

		// Forum sample content — reuse the existing ForumSeeder rather than
		// duplicating its logic. Only run when the Forum module is enabled,
		// matching the site's own feature configuration.
		if ( in_array( 'forum', $categories, true )
			&& function_exists( 'bc_is_module_enabled' ) && bc_is_module_enabled( 'forum' )
		) {
			$include_pro_extras = in_array( 'forum_pro', $categories, true );
			( new ForumSeeder() )->run( true, $include_pro_extras );
			$state['forum_seeded']     = true;
			$state['forum_pro_seeded'] = $include_pro_extras;
		}

		// Messages — free module, doesn't depend on any other category.
		if ( in_array( 'messages', $categories, true )
			&& function_exists( 'bc_is_module_enabled' ) && bc_is_module_enabled( 'messaging' )
		) {
			$messaging_result       = $this->create_demo_messages( $state['users'] );
			$state['conversations'] = $messaging_result['conversations'];
			$state['messages']      = $messaging_result['messages'];
		}

		// Everything below attaches to seeded feed posts, so it silently no-ops
		// when the 'activities' category wasn't selected (nothing to attach to).
		$activity_ids = $state['activities'];

		if ( in_array( 'reactions_pro', $categories, true ) ) {
			$this->apply_pro_reactions( $activity_ids, $state['users'] );
		}

		if ( in_array( 'polls', $categories, true ) ) {
			$poll_result       = $this->create_demo_poll( $state['users'], $state['groups'] );
			$state['polls']    = $poll_result['polls'];
			if ( $poll_result['activity_id'] ) {
				$state['activities'][] = $poll_result['activity_id'];
			}
		}

		if ( in_array( 'stories', $categories, true ) ) {
			$state['stories'] = $this->create_demo_stories( $state['users'] );
		}

		if ( in_array( 'events', $categories, true ) ) {
			$event_result    = $this->create_demo_events( $state['users'], $state['groups'] );
			$state['events'] = $event_result['events'];
			foreach ( $event_result['activity_ids'] as $announcement_id ) {
				$state['activities'][] = $announcement_id;
			}
		}

		if ( in_array( 'feelings', $categories, true ) ) {
			$state['feelings_seeded'] = $this->apply_demo_feelings( $activity_ids );
		}

		if ( in_array( 'bookmarks', $categories, true ) ) {
			$state['bookmarks'] = $this->create_demo_bookmarks( $activity_ids, $state['users'] );
		}

		if ( in_array( 'reshare', $categories, true ) ) {
			$state['reshares'] = $this->create_demo_reshares( $activity_ids, $state['users'] );
			foreach ( $state['reshares'] as $reshare_id ) {
				$state['activities'][] = $reshare_id;
			}
		}

		if ( in_array( 'pin_post', $categories, true ) ) {
			$state['pinned_activity'] = $this->pin_demo_post( $activity_ids );
		}

		if ( in_array( 'scheduled_posts', $categories, true ) ) {
			$state['scheduled_activities'] = $this->create_demo_scheduled_posts( $state['users'] );
			foreach ( $state['scheduled_activities'] as $scheduled_id ) {
				$state['activities'][] = $scheduled_id;
			}
		}

		if ( in_array( 'gamification', $categories, true ) ) {
			$state['gamification_seeded'] = $this->apply_demo_gamification( $state['users'] );
		}

		if ( in_array( 'follows', $categories, true ) ) {
			$state['follows_seeded'] = $this->create_demo_follows( $state['users'] );
		}

		if ( in_array( 'birthdays', $categories, true ) ) {
			$state['birthday_users'] = $this->create_demo_birthdays( $state['users'] );
		}

		if ( in_array( 'hashtags', $categories, true ) ) {
			foreach ( $this->create_demo_hashtag_posts( $state['users'] ) as $hashtag_activity_id ) {
				$state['activities'][] = $hashtag_activity_id;
			}
		}

		if ( in_array( 'media', $categories, true ) ) {
			$media_result               = $this->create_demo_media_posts( $state['users'] );
			$state['media_attachments'] = $media_result['attachments'];
			foreach ( $media_result['activities'] as $media_activity_id ) {
				$state['activities'][] = $media_activity_id;
			}
		}

		if ( in_array( 'profile_fields', $categories, true ) ) {
			$state['profile_fields'] = $this->create_demo_profile_fields( $state['users'] );
		}

		update_option( self::OPTION_STATE, $state, false );

		/**
		 * Fires after demo data has been installed.
		 *
		 * @since 1.12.0
		 * @param array $state The full tracked state (user/group/activity IDs, etc.).
		 */
		do_action( 'bc_demo_data_installed', $state );

		return $this->get_summary();
	}

	/**
	 * Validate requested categories against the catalogue and enforce Pro
	 * gating. Always includes the 'members' category (or any other category
	 * flagged `required`) since every other category needs demo member
	 * accounts to attribute content to.
	 *
	 * @param string[] $requested Raw category ids from the request.
	 * @return string[] Sanitized, de-duplicated category ids.
	 */
	private function sanitize_categories( array $requested ): array {
		$catalog = function_exists( 'bc_demo_data_categories' ) ? bc_demo_data_categories() : [];
		$is_pro  = function_exists( 'bc_is_pro' ) && bc_is_pro();

		$valid = [];
		foreach ( $requested as $id ) {
			$id = sanitize_key( (string) $id );
			if ( ! isset( $catalog[ $id ] ) ) {
				continue;
			}
			// Pro categories are only ever honoured when Pro is actually active —
			// never trust the submitted list alone for gating.
			if ( ! empty( $catalog[ $id ]['pro'] ) && ! $is_pro ) {
				continue;
			}
			$valid[] = $id;
		}

		// Required categories (currently just 'members') are always included,
		// since every other category attributes content to demo members.
		foreach ( $catalog as $id => $meta ) {
			if ( ! empty( $meta['required'] ) && ! in_array( $id, $valid, true ) ) {
				$valid[] = $id;
			}
		}

		return array_values( array_unique( $valid ) );
	}

	/**
	 * Remove exactly the records tracked by a previous install(). Falls back
	 * to locating users by the USER_META_FLAG if the state option is gone.
	 *
	 * @return array{removed_users:int,removed_groups:int,removed_activities:int}
	 */
	public function uninstall(): array {
		$state = $this->get_state();

		$user_ids   = array_map( 'intval', (array) ( $state['users'] ?? [] ) );
		$group_ids  = array_map( 'intval', (array) ( $state['groups'] ?? [] ) );
		$activity_ids = array_map( 'intval', (array) ( $state['activities'] ?? [] ) );

		// Defensive fallback: pick up any demo users the state option lost
		// track of (e.g. an interrupted previous run).
		if ( empty( $user_ids ) ) {
			$user_ids = array_map( 'intval', get_users( [
				'meta_key' => self::USER_META_FLAG,
				'meta_value' => '1',
				'fields'   => 'ID',
			] ) );
		}

		global $wpdb;

		// Comments authored on demo activities (and by demo users on any post).
		$comments_table = $wpdb->prefix . 'bc_comments';
		if ( $activity_ids ) {
			$in = implode( ',', $activity_ids );
			// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQL.NotPrepared
			$wpdb->query( "DELETE FROM {$comments_table} WHERE activity_id IN ({$in})" );
		}
		if ( $user_ids ) {
			$in = implode( ',', $user_ids );
			// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQL.NotPrepared
			$wpdb->query( "DELETE FROM {$comments_table} WHERE user_id IN ({$in})" );
		}

		// Reactions left by demo users (on activities, forum replies, etc.).
		$reactions_table = $wpdb->prefix . 'bc_reactions';
		if ( $user_ids ) {
			$in = implode( ',', $user_ids );
			// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQL.NotPrepared
			$wpdb->query( "DELETE FROM {$reactions_table} WHERE user_id IN ({$in})" );
		}

		// Activities created for the demo (hard delete — this is sample data).
		$activities_table = $wpdb->prefix . 'bc_activities';
		$activity_meta_table = $wpdb->prefix . 'bc_activity_meta';
		if ( $activity_ids ) {
			$in = implode( ',', $activity_ids );
			// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQL.NotPrepared
			$wpdb->query( "DELETE FROM {$activity_meta_table} WHERE activity_id IN ({$in})" );
			// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQL.NotPrepared
			$wpdb->query( "DELETE FROM {$activities_table} WHERE id IN ({$in})" );
		}
		// Also remove any leftover activities authored by demo users (in case
		// a demo user posted outside the tracked seed, e.g. via a filter).
		if ( $user_ids ) {
			$in = implode( ',', $user_ids );
			// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQL.NotPrepared
			$wpdb->query( "DELETE FROM {$activities_table} WHERE user_id IN ({$in})" );
		}

		// Groups + memberships.
		$group_members_table = $wpdb->prefix . 'bc_group_members';
		if ( $group_ids ) {
			$in = implode( ',', $group_ids );
			// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQL.NotPrepared
			$wpdb->query( "DELETE FROM {$group_members_table} WHERE group_id IN ({$in})" );
			$groups_table = $wpdb->prefix . 'bc_groups';
			// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQL.NotPrepared
			$wpdb->query( "DELETE FROM {$groups_table} WHERE id IN ({$in})" );
		}
		if ( $user_ids ) {
			$in = implode( ',', $user_ids );
			// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQL.NotPrepared
			$wpdb->query( "DELETE FROM {$group_members_table} WHERE user_id IN ({$in})" );
		}

		// Friendships between demo users.
		if ( $user_ids ) {
			$in = implode( ',', $user_ids );
			$friendships_table = $wpdb->prefix . 'bc_friendships';
			// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQL.NotPrepared
			$wpdb->query( "DELETE FROM {$friendships_table} WHERE initiator_id IN ({$in}) OR friend_id IN ({$in})" );
		}

		// Messages: demo conversations, participants and messages. Reshares,
		// scheduled posts and the event-announcement/poll activities are all
		// plain bc_activities rows already folded into $activity_ids above and
		// removed by the generic activity cleanup; feelings (activity_meta) and
		// custom reaction types (bc_reactions.reaction_type) are cleaned up by
		// the activity-meta and reactions blocks above too — only the tables
		// below need their own explicit cleanup.
		$conversation_ids = array_map( 'intval', (array) ( $state['conversations'] ?? [] ) );
		if ( $conversation_ids ) {
			$in                   = implode( ',', $conversation_ids );
			$messages_table       = $wpdb->prefix . 'bc_messages';
			$participants_table   = $wpdb->prefix . 'bc_conversation_participants';
			$conversations_table  = $wpdb->prefix . 'bc_conversations';
			// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQL.NotPrepared
			$wpdb->query( "DELETE FROM {$messages_table} WHERE conversation_id IN ({$in})" );
			// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQL.NotPrepared
			$wpdb->query( "DELETE FROM {$participants_table} WHERE conversation_id IN ({$in})" );
			// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQL.NotPrepared
			$wpdb->query( "DELETE FROM {$conversations_table} WHERE id IN ({$in})" );
		}

		// Polls: votes + options + the poll row itself.
		$poll_ids = array_map( 'intval', (array) ( $state['polls'] ?? [] ) );
		if ( $poll_ids ) {
			$in            = implode( ',', $poll_ids );
			$votes_table   = $wpdb->prefix . 'bc_poll_votes';
			$options_table = $wpdb->prefix . 'bc_poll_options';
			$polls_table   = $wpdb->prefix . 'bc_polls';
			// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQL.NotPrepared
			$wpdb->query( "DELETE FROM {$votes_table} WHERE poll_id IN ({$in})" );
			// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQL.NotPrepared
			$wpdb->query( "DELETE FROM {$options_table} WHERE poll_id IN ({$in})" );
			// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQL.NotPrepared
			$wpdb->query( "DELETE FROM {$polls_table} WHERE id IN ({$in})" );
		}

		// Stories + views.
		$story_ids = array_map( 'intval', (array) ( $state['stories'] ?? [] ) );
		if ( $story_ids ) {
			$in           = implode( ',', $story_ids );
			$views_table  = $wpdb->prefix . 'bc_story_views';
			$stories_table = $wpdb->prefix . 'bc_stories';
			// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQL.NotPrepared
			$wpdb->query( "DELETE FROM {$views_table} WHERE story_id IN ({$in})" );
			// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQL.NotPrepared
			$wpdb->query( "DELETE FROM {$stories_table} WHERE id IN ({$in})" );
		}

		// Events + RSVPs (the feed-announcement activity itself is already
		// covered by the generic activity cleanup above).
		$event_ids = array_map( 'intval', (array) ( $state['events'] ?? [] ) );
		if ( $event_ids ) {
			$in          = implode( ',', $event_ids );
			$rsvps_table = $wpdb->prefix . 'bc_event_rsvps';
			$events_table = $wpdb->prefix . 'bc_events';
			// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQL.NotPrepared
			$wpdb->query( "DELETE FROM {$rsvps_table} WHERE event_id IN ({$in})" );
			// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQL.NotPrepared
			$wpdb->query( "DELETE FROM {$events_table} WHERE id IN ({$in})" );
		}

		// Bookmarks — by tracked ID, plus a user_id fallback for completeness.
		$bookmark_ids   = array_map( 'intval', (array) ( $state['bookmarks'] ?? [] ) );
		$bookmarks_table = $wpdb->prefix . 'bc_bookmarks';
		if ( $bookmark_ids ) {
			$in = implode( ',', $bookmark_ids );
			// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQL.NotPrepared
			$wpdb->query( "DELETE FROM {$bookmarks_table} WHERE id IN ({$in})" );
		}
		if ( $user_ids ) {
			$in = implode( ',', $user_ids );
			// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQL.NotPrepared
			$wpdb->query( "DELETE FROM {$bookmarks_table} WHERE user_id IN ({$in})" );
		}

		// Gamification — points ledger, denormalised totals and badge awards
		// for the demo users. Scoped strictly to $user_ids (our own demo
		// accounts, about to be deleted below), so this never touches a real
		// member's points or badges.
		if ( $user_ids ) {
			$in            = implode( ',', $user_ids );
			$points_table  = $wpdb->prefix . 'bc_points';
			$totals_table  = $wpdb->prefix . 'bc_point_totals';
			$awards_table  = $wpdb->prefix . 'bc_badge_awards';
			// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQL.NotPrepared
			$wpdb->query( "DELETE FROM {$points_table} WHERE user_id IN ({$in})" );
			// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQL.NotPrepared
			$wpdb->query( "DELETE FROM {$totals_table} WHERE user_id IN ({$in})" );
			// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQL.NotPrepared
			$wpdb->query( "DELETE FROM {$awards_table} WHERE user_id IN ({$in})" );
		}

		// Forum sample content (uses ForumSeeder's own reset, which is a full
		// truncate of the forum tables — only safe because those tables exist
		// solely to hold this kind of sample/testing content).
		if ( ! empty( $state['forum_seeded'] ) ) {
			( new ForumSeeder() )->reset();
		}

		if ( $user_ids ) {
			$in = implode( ',', $user_ids );

			// Follow relationships involving demo members (either direction).
			// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQL.NotPrepared
			$wpdb->query( "DELETE FROM {$wpdb->prefix}bc_follows WHERE follower_id IN ({$in}) OR following_id IN ({$in})" );

			// Demo member birthdays.
			// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQL.NotPrepared
			$wpdb->query( "DELETE FROM {$wpdb->prefix}bc_member_birthdays WHERE user_id IN ({$in})" );

			// Media rows for demo uploads (attachments themselves below).
			// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQL.NotPrepared
			$wpdb->query( "DELETE FROM {$wpdb->prefix}bc_media WHERE user_id IN ({$in})" );

			// Profile field values stored for demo members (any field).
			// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQL.NotPrepared
			$wpdb->query( "DELETE FROM {$wpdb->prefix}bc_profile_field_values WHERE user_id IN ({$in})" );
		}

		// Hashtag index rows for the deleted demo activities (the hashtags
		// module's cleanup cron prunes any tag left with no activity).
		if ( $activity_ids ) {
			$in = implode( ',', $activity_ids );
			// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQL.NotPrepared
			$wpdb->query( "DELETE FROM {$wpdb->prefix}bc_hashtag_activity WHERE activity_id IN ({$in})" );
		}

		// Media-library attachments generated for demo photo posts.
		foreach ( array_map( 'intval', (array) ( $state['media_attachments'] ?? [] ) ) as $attachment_id ) {
			if ( $attachment_id > 0 ) {
				wp_delete_attachment( $attachment_id, true );
			}
		}

		// Profile field definitions this tool created (never an admin's own
		// fields — only slugs that were free at install time are tracked).
		if ( ! empty( $state['profile_fields'] ) && class_exists( \BuddyCommunity\Modules\Profile\Fields\FieldRepository::class ) ) {
			$field_repository = new \BuddyCommunity\Modules\Profile\Fields\FieldRepository();
			foreach ( array_map( 'intval', (array) $state['profile_fields'] ) as $field_id ) {
				if ( $field_id > 0 ) {
					$field_repository->delete( $field_id );
				}
			}
		}

		// Finally, remove the demo user accounts themselves.
		if ( ! function_exists( 'wp_delete_user' ) ) {
			require_once ABSPATH . 'wp-admin/includes/user.php';
		}
		$removed_users = 0;
		foreach ( $user_ids as $uid ) {
			if ( $uid > 0 && wp_delete_user( $uid ) ) {
				++$removed_users;
			}
		}

		delete_option( self::OPTION_STATE );

		$result = [
			'removed_users'      => $removed_users,
			'removed_groups'     => count( $group_ids ),
			'removed_activities' => count( $activity_ids ),
		];

		/**
		 * Fires after demo data has been removed.
		 *
		 * @since 1.12.0
		 * @param array $result Counts of removed records.
		 */
		do_action( 'bc_demo_data_uninstalled', $result );

		return $result;
	}

	// -------------------------------------------------------------------------
	// Seed builders
	// -------------------------------------------------------------------------

	/**
	 * @return int[] Newly created demo user IDs.
	 */
	private function create_demo_users(): array {
		if ( ! function_exists( 'wp_insert_user' ) ) {
			require_once ABSPATH . 'wp-includes/registration.php';
		}

		$profiles = [
			[ 'first' => 'Ava',    'last' => 'Bennett',  'bio' => 'Product designer who loves clean UI and strong coffee.' ],
			[ 'first' => 'Liam',   'last' => 'Carter',   'bio' => 'Full-stack developer, WordPress enthusiast, weekend hiker.' ],
			[ 'first' => 'Maya',   'last' => 'Chen',     'bio' => 'Community manager building spaces where people feel at home.' ],
			[ 'first' => 'Noah',   'last' => 'Alvarez',  'bio' => 'Photographer documenting everyday life around the city.' ],
			[ 'first' => 'Zoe',    'last' => 'Robinson', 'bio' => 'Marketing lead, plant parent, aspiring home cook.' ],
			[ 'first' => 'Ethan',  'last' => 'Walker',   'bio' => 'Fitness coach helping people build sustainable habits.' ],
			[ 'first' => 'Priya',  'last' => 'Nair',     'bio' => 'Data analyst who finds patterns in everything, including small talk.' ],
			[ 'first' => 'Owen',   'last' => 'Murphy',   'bio' => 'Small business owner, part-time musician, full-time optimist.' ],
			[ 'first' => 'Grace',  'last' => 'Kim',      'bio' => 'Student, book club regular, always up for a discussion.' ],
			[ 'first' => 'Daniel', 'last' => 'Osei',     'bio' => 'Freelance writer covering tech, culture, and everything between.' ],
		];

		$default_role = (string) apply_filters( 'bc_auth_default_role', get_option( 'default_role', 'subscriber' ) );
		$user_ids     = [];

		foreach ( $profiles as $i => $profile ) {
			$base_login = 'bc_demo_' . sanitize_user( strtolower( $profile['first'] . '_' . $profile['last'] ), true );
			$login      = $base_login;
			$suffix     = 1;
			while ( username_exists( $login ) ) {
				$login = $base_login . '_' . ( ++$suffix );
			}

			$email = 'bc-demo-' . ( $i + 1 ) . '@example.test';
			if ( email_exists( $email ) ) {
				$email = 'bc-demo-' . ( $i + 1 ) . '-' . wp_generate_password( 6, false ) . '@example.test';
			}

			$user_id = wp_insert_user( [
				'user_login'   => $login,
				'user_email'   => $email,
				'user_pass'    => wp_generate_password( 20 ),
				'display_name' => $profile['first'] . ' ' . $profile['last'],
				'first_name'   => $profile['first'],
				'last_name'    => $profile['last'],
				'role'         => $default_role,
			] );

			if ( is_wp_error( $user_id ) || ! $user_id ) {
				continue;
			}

			update_user_meta( $user_id, self::USER_META_FLAG, '1' );
			update_user_meta( $user_id, 'bc_bio', $profile['bio'] );

			$user_ids[] = (int) $user_id;
		}

		return $user_ids;
	}

	/**
	 * Connect demo users as friends with each other so profiles/feeds look
	 * populated. Every user ends up with 2-4 accepted friendships.
	 *
	 * @param int[] $user_ids
	 * @return array<int,array{initiator:int,friend:int}>
	 */
	private function create_demo_friendships( array $user_ids ): array {
		$created = [];
		$count   = count( $user_ids );

		for ( $i = 0; $i < $count; $i++ ) {
			$connections = array_rand( range( 0, $count - 1 ), min( 3, max( 1, $count - 1 ) ) );
			$connections = is_array( $connections ) ? $connections : [ $connections ];

			foreach ( $connections as $j ) {
				if ( $i === $j ) {
					continue;
				}
				$a = $user_ids[ $i ];
				$b = $user_ids[ $j ];

				$request_id = $this->friends->send_request( $a, $b );
				if ( $request_id ) {
					$this->friends->accept_request( $b, $a );
					$created[] = [ 'initiator' => $a, 'friend' => $b ];
				}
			}
		}

		return $created;
	}

	/**
	 * @param int[] $user_ids
	 * @return int[] Newly created demo group IDs.
	 */
	private function create_demo_groups( array $user_ids ): array {
		$blueprints = [
			[ 'name' => 'Web Design Enthusiasts', 'description' => 'A place to share layouts, critique work, and talk shop about frontend trends.' ],
			[ 'name' => 'Morning Runners Club',    'description' => 'Early risers keeping each other motivated one run at a time.' ],
			[ 'name' => 'Book Lovers Corner',      'description' => 'Monthly picks, spoiler-free discussions, and recommendations.' ],
			[ 'name' => 'Home Cooking Collective',  'description' => 'Recipes, kitchen wins, and the occasional cooking disaster.' ],
		];

		$group_ids = [];

		foreach ( $blueprints as $i => $def ) {
			$creator_id = $user_ids[ $i % count( $user_ids ) ];
			$slug       = $this->groups->unique_slug( sanitize_title( $def['name'] ) );

			$group_id = $this->groups->create_group( [
				'creator_id'  => $creator_id,
				'name'        => $def['name'],
				'slug'        => $slug,
				'description' => $def['description'],
				'visibility'  => 'public',
			] );

			if ( ! $group_id ) {
				continue;
			}

			// Creator becomes admin — mirrors GroupsModule::rest_create_group().
			$this->groups->add_member( (int) $group_id, $creator_id, 'admin' );

			// A handful of the other demo users join as members.
			foreach ( $user_ids as $user_id ) {
				if ( $user_id === $creator_id ) {
					continue;
				}
				if ( wp_rand( 0, 100 ) < 60 ) {
					$this->groups->add_member( (int) $group_id, $user_id, 'member' );
				}
			}

			$group_ids[] = (int) $group_id;
		}

		return $group_ids;
	}

	/**
	 * @param int[] $user_ids
	 * @param int[] $group_ids
	 * @return array{activities:int[],comments:int[]}
	 */
	private function create_demo_activities( array $user_ids, array $group_ids ): array {
		$posts = [
			'Just redesigned my portfolio site — spent way too long picking a font, but happy with how it turned out! #webdesign',
			'Morning run done before the city even woke up. Best way to start the day.',
			'Finished this month\'s book pick last night. What a twist at the end — no spoilers here!',
			'Tried a new recipe for dinner and it actually worked out. Small wins.',
			'Does anyone else feel more productive with a messy desk, or is that just me?',
			'Coffee shop with good wifi and better pastries — working from here all week.',
			'Finally fixed that CSS bug that had been bugging me for three days. Turned out to be a typo.',
			'Weekend project: organizing my bookshelf by color instead of genre. No regrets.',
			'Reminder to drink water and stretch if you have been staring at a screen all day.',
			'Group hike this Saturday if anyone wants to join — beginner friendly trail.',
			'Learned a new keyboard shortcut today and it changed my whole workflow.',
			'Sharing a quick tip: batching your errands really does save you an afternoon.',
			'Started a new sketchbook. First page is always the hardest.',
			'Anyone have podcast recommendations for long commutes?',
			'Grateful for this community — always something interesting in the feed.',
		];

		$activity_ids = [];
		$comment_ids  = [];

		foreach ( $posts as $i => $content ) {
			$author_id = $user_ids[ $i % count( $user_ids ) ];

			$data = [
				'user_id' => $author_id,
				'type'    => 'status',
				'content' => $content,
				'privacy' => 'public',
			];

			// Roughly a third of posts go into a demo group feed instead of the
			// personal timeline, so group pages have content too.
			if ( $group_ids && 0 === $i % 3 ) {
				$data['group_id'] = $group_ids[ $i % count( $group_ids ) ];
			}

			$activity_id = $this->feed->create_activity( $data );
			if ( ! $activity_id ) {
				continue;
			}
			$activity_id = (int) $activity_id;
			$activity_ids[] = $activity_id;

			// Reactions from a few other demo users.
			foreach ( $user_ids as $user_id ) {
				if ( $user_id === $author_id ) {
					continue;
				}
				if ( wp_rand( 0, 100 ) < 45 ) {
					$this->feed->add_reaction( $user_id, 'activity', $activity_id, 'like' );
				}
			}

			// A couple of comments per post.
			$comment_pool = [
				'Love this!',
				'So true.',
				'Great point, thanks for sharing.',
				'This made my day.',
				'Following your lead on this one.',
			];
			$num_comments = wp_rand( 0, 3 );
			for ( $c = 0; $c < $num_comments; $c++ ) {
				$commenter = $user_ids[ array_rand( $user_ids ) ];
				if ( $commenter === $author_id && count( $user_ids ) > 1 ) {
					continue;
				}
				$comment_id = $this->feed->create_comment(
					$activity_id,
					$commenter,
					$comment_pool[ array_rand( $comment_pool ) ]
				);
				if ( $comment_id ) {
					$comment_ids[] = (int) $comment_id;
				}
			}
		}

		return [ 'activities' => $activity_ids, 'comments' => $comment_ids ];
	}

	// -------------------------------------------------------------------------
	// Additional seed builders (Free: Messages. Pro: everything else below).
	//
	// These tables have no repository class available in the free plugin (the
	// Pro module code that owns them lives in the separate Pro plugin — see
	// buddycommunity-pro-plugin-split), so writes go through $wpdb directly
	// against the schema defined in includes/Database/Migrations/, the same
	// way uninstall() already does for cleanup. Every method is defensive: it
	// no-ops on missing prerequisites rather than erroring, since these are
	// optional, best-effort sample-data touches.
	// -------------------------------------------------------------------------

	/**
	 * Seed a few direct-message conversations between demo members.
	 *
	 * @param int[] $user_ids
	 * @return array{conversations:int[],messages:int[]}
	 */
	private function create_demo_messages( array $user_ids ): array {
		if ( count( $user_ids ) < 2 ) {
			return [ 'conversations' => [], 'messages' => [] ];
		}

		global $wpdb;
		$conversations_table = $wpdb->prefix . 'bc_conversations';
		$participants_table  = $wpdb->prefix . 'bc_conversation_participants';
		$messages_table       = $wpdb->prefix . 'bc_messages';

		$exchanges = [
			[ 'Hey! Are you coming to the meetup this week?', 'Wouldn\'t miss it — see you there!' ],
			[ 'Thanks for the feedback on my post earlier.', 'Of course, happy to help any time.' ],
			[ 'Did you see the new group I created?', 'Yep, just joined — looks great.' ],
			[ 'Quick question about the forum guidelines.', 'Sure, what do you want to know?' ],
		];

		$conversation_ids = [];
		$message_ids       = [];
		$pairs             = min( count( $exchanges ), (int) floor( count( $user_ids ) / 2 ) );

		for ( $i = 0; $i < $pairs; $i++ ) {
			$user_a = $user_ids[ $i * 2 ];
			$user_b = $user_ids[ $i * 2 + 1 ];

			$wpdb->insert( $conversations_table, [
				'type'              => 'direct',
				'last_activity_at'  => current_time( 'mysql', true ),
				'created_at'        => current_time( 'mysql', true ),
			], [ '%s', '%s', '%s' ] );
			$conversation_id = (int) $wpdb->insert_id;
			if ( ! $conversation_id ) {
				continue;
			}
			$conversation_ids[] = $conversation_id;

			foreach ( [ $user_a, $user_b ] as $participant ) {
				$wpdb->insert( $participants_table, [
					'conversation_id' => $conversation_id,
					'user_id'         => $participant,
					'joined_at'       => current_time( 'mysql', true ),
				], [ '%d', '%d', '%s' ] );
			}

			$last_message_id = 0;
			foreach ( $exchanges[ $i ] as $j => $content ) {
				$sender = 0 === $j ? $user_a : $user_b;
				$wpdb->insert( $messages_table, [
					'conversation_id' => $conversation_id,
					'sender_id'       => $sender,
					'content'         => $content,
					'type'            => 'text',
					'status'          => 'sent',
					'created_at'      => current_time( 'mysql', true ),
				], [ '%d', '%d', '%s', '%s', '%s', '%s' ] );
				$message_id = (int) $wpdb->insert_id;
				if ( $message_id ) {
					$message_ids[]   = $message_id;
					$last_message_id = $message_id;
				}
			}

			if ( $last_message_id ) {
				$wpdb->update( $conversations_table, [ 'last_message_id' => $last_message_id ], [ 'id' => $conversation_id ], [ '%d' ], [ '%d' ] );
			}
		}

		return [ 'conversations' => $conversation_ids, 'messages' => $message_ids ];
	}

	/**
	 * Vary a subset of the demo posts' existing "like" reactions across the
	 * full reaction-type catalogue (bc_reaction_types), so Pro's reaction
	 * picker has something other than plain likes to show. No-ops if there
	 * are no demo activities/reactions to touch.
	 *
	 * @param int[] $activity_ids
	 * @param int[] $user_ids
	 */
	private function apply_pro_reactions( array $activity_ids, array $user_ids ): void {
		if ( empty( $activity_ids ) ) {
			return;
		}

		global $wpdb;
		$types_table     = $wpdb->prefix . 'bc_reaction_types';
		$reactions_table = $wpdb->prefix . 'bc_reactions';

		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$slugs = $wpdb->get_col( "SELECT slug FROM {$types_table} WHERE slug != 'like' AND is_active = 1" );
		if ( empty( $slugs ) ) {
			return;
		}

		$user_ids_in = implode( ',', array_map( 'intval', $user_ids ) );
		if ( '' === $user_ids_in ) {
			return;
		}

		foreach ( $activity_ids as $activity_id ) {
			// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQL.NotPrepared
			$reaction_ids = $wpdb->get_col( $wpdb->prepare(
				"SELECT id FROM {$reactions_table} WHERE object_type = %s AND object_id = %d AND user_id IN ({$user_ids_in})",
				'activity',
				$activity_id
			) );

			foreach ( $reaction_ids as $reaction_id ) {
				// Leave roughly a third as plain likes for variety.
				if ( wp_rand( 0, 100 ) < 33 ) {
					continue;
				}
				$slug = $slugs[ array_rand( $slugs ) ];
				$wpdb->update( $reactions_table, [ 'reaction_type' => $slug ], [ 'id' => (int) $reaction_id ], [ '%s' ], [ '%d' ] );
			}
		}
	}

	/**
	 * Seed one demo poll post with a few options and votes.
	 *
	 * @param int[] $user_ids
	 * @param int[] $group_ids
	 * @return array{polls:int[],activity_id:int}
	 */
	private function create_demo_poll( array $user_ids, array $group_ids ): array {
		if ( count( $user_ids ) < 2 ) {
			return [ 'polls' => [], 'activity_id' => 0 ];
		}

		$author_id = $user_ids[0];
		$data      = [
			'user_id' => $author_id,
			'type'    => 'status',
			'content' => 'Quick poll — what should we focus on next?',
			'privacy' => 'public',
		];
		if ( $group_ids ) {
			$data['group_id'] = $group_ids[0];
		}

		$activity_id = $this->feed->create_activity( $data );
		if ( ! $activity_id ) {
			return [ 'polls' => [], 'activity_id' => 0 ];
		}
		$activity_id = (int) $activity_id;

		global $wpdb;
		$polls_table   = $wpdb->prefix . 'bc_polls';
		$options_table = $wpdb->prefix . 'bc_poll_options';
		$votes_table   = $wpdb->prefix . 'bc_poll_votes';

		$wpdb->insert( $polls_table, [
			'activity_id' => $activity_id,
			'question'    => 'What should we focus on next?',
			'ends_at'     => gmdate( 'Y-m-d H:i:s', time() + 7 * DAY_IN_SECONDS ),
			'is_multiple' => 0,
			'created_at'  => current_time( 'mysql', true ),
		], [ '%d', '%s', '%s', '%d', '%s' ] );
		$poll_id = (int) $wpdb->insert_id;
		if ( ! $poll_id ) {
			return [ 'polls' => [], 'activity_id' => $activity_id ];
		}

		$option_labels = [ 'More events', 'More forum topics', 'A mobile app', 'Weekly newsletter' ];
		$option_ids    = [];
		foreach ( $option_labels as $i => $label ) {
			$wpdb->insert( $options_table, [
				'poll_id'    => $poll_id,
				'text'       => $label,
				'sort_order' => $i,
			], [ '%d', '%s', '%d' ] );
			$option_ids[] = (int) $wpdb->insert_id;
		}

		$total_votes = 0;
		foreach ( $user_ids as $i => $voter_id ) {
			if ( $voter_id === $author_id || wp_rand( 0, 100 ) < 30 ) {
				continue;
			}
			$option_id = $option_ids[ $i % count( $option_ids ) ];
			$inserted  = $wpdb->insert( $votes_table, [
				'poll_id'   => $poll_id,
				'option_id' => $option_id,
				'user_id'   => $voter_id,
				'voted_at'  => current_time( 'mysql', true ),
			], [ '%d', '%d', '%d', '%s' ] );
			if ( $inserted ) {
				++$total_votes;
				$wpdb->query( $wpdb->prepare( "UPDATE {$options_table} SET votes = votes + 1 WHERE id = %d", $option_id ) );
			}
		}
		if ( $total_votes ) {
			$wpdb->query( $wpdb->prepare( "UPDATE {$polls_table} SET total_votes = %d WHERE id = %d", $total_votes, $poll_id ) );
		}

		return [ 'polls' => [ $poll_id ], 'activity_id' => $activity_id ];
	}

	/**
	 * Seed a few text-only demo stories (no real media required) plus a
	 * couple of views for realism.
	 *
	 * @param int[] $user_ids
	 * @return int[] Newly created story IDs.
	 */
	private function create_demo_stories( array $user_ids ): array {
		if ( empty( $user_ids ) ) {
			return [];
		}

		global $wpdb;
		$stories_table = $wpdb->prefix . 'bc_stories';
		$views_table   = $wpdb->prefix . 'bc_story_views';

		$blueprints = [
			[ 'content' => 'Coffee first, code second. ☕', 'bg_color' => '#5B6AF0' ],
			[ 'content' => 'Weekend hike — best view in a while.', 'bg_color' => '#34C98A' ],
			[ 'content' => 'New blog post is live, link in bio!', 'bg_color' => '#F59E0B' ],
			[ 'content' => 'Thanks for 100 members this month 🎉', 'bg_color' => '#F06B6B' ],
		];

		$story_ids = [];
		foreach ( $blueprints as $i => $def ) {
			$author = $user_ids[ $i % count( $user_ids ) ];
			$wpdb->insert( $stories_table, [
				'user_id'    => $author,
				'type'       => 'text',
				'content'    => $def['content'],
				'bg_color'   => $def['bg_color'],
				'privacy'    => 'public',
				'expires_at' => gmdate( 'Y-m-d H:i:s', time() + DAY_IN_SECONDS ),
				'created_at' => current_time( 'mysql', true ),
			], [ '%d', '%s', '%s', '%s', '%s', '%s', '%s' ] );
			$story_id = (int) $wpdb->insert_id;
			if ( ! $story_id ) {
				continue;
			}
			$story_ids[] = $story_id;

			$views = 0;
			foreach ( $user_ids as $viewer ) {
				if ( $viewer === $author || wp_rand( 0, 100 ) < 50 ) {
					continue;
				}
				$wpdb->insert( $views_table, [
					'story_id'  => $story_id,
					'user_id'   => $viewer,
					'viewed_at' => current_time( 'mysql', true ),
				], [ '%d', '%d', '%s' ] );
				++$views;
			}
			if ( $views ) {
				$wpdb->query( $wpdb->prepare( "UPDATE {$stories_table} SET view_count = %d WHERE id = %d", $views, $story_id ) );
			}
		}

		return $story_ids;
	}

	/**
	 * Seed a couple of demo events with RSVPs and a feed announcement each.
	 *
	 * @param int[] $user_ids
	 * @param int[] $group_ids
	 * @return array{events:int[],activity_ids:int[]}
	 */
	private function create_demo_events( array $user_ids, array $group_ids ): array {
		if ( empty( $user_ids ) ) {
			return [ 'events' => [], 'activity_ids' => [] ];
		}

		global $wpdb;
		$events_table = $wpdb->prefix . 'bc_events';
		$rsvps_table  = $wpdb->prefix . 'bc_event_rsvps';

		$blueprints = [
			[
				'title'         => 'Community Meetup',
				'description'   => 'An informal get-together for members to meet, swap ideas, and hang out.',
				'location_type' => 'in_person',
				'location'      => 'Downtown Community Hall',
				'group_id'      => null,
				'start_offset'  => 5 * DAY_IN_SECONDS,
			],
			[
				'title'         => 'Live Q&A Session',
				'description'   => 'Bring your questions — open discussion, all welcome.',
				'location_type' => 'online',
				'location'      => 'https://example.test/live',
				'group_id'      => $group_ids[0] ?? null,
				'start_offset'  => 10 * DAY_IN_SECONDS,
			],
		];

		$event_ids    = [];
		$activity_ids = [];

		foreach ( $blueprints as $i => $def ) {
			$organizer_id = $user_ids[ $i % count( $user_ids ) ];
			$start_at     = gmdate( 'Y-m-d H:i:s', time() + $def['start_offset'] );
			$end_at       = gmdate( 'Y-m-d H:i:s', time() + $def['start_offset'] + 2 * HOUR_IN_SECONDS );

			$wpdb->insert( $events_table, [
				'organizer_id'   => $organizer_id,
				'group_id'       => $def['group_id'],
				'title'          => $def['title'],
				'description'    => $def['description'],
				'location_type'  => $def['location_type'],
				'location'       => $def['location'],
				'start_at'       => $start_at,
				'end_at'         => $end_at,
				'privacy'        => 'public',
				'status'         => 'published',
				'created_at'     => current_time( 'mysql', true ),
			], [ '%d', '%d', '%s', '%s', '%s', '%s', '%s', '%s', '%s', '%s', '%s' ] );
			$event_id = (int) $wpdb->insert_id;
			if ( ! $event_id ) {
				continue;
			}
			$event_ids[] = $event_id;

			// Feed announcement (mirrors the Pro module's own behaviour).
			$activity_id = $this->feed->create_activity( [
				'user_id' => $organizer_id,
				'type'    => 'event',
				'content' => 'created an event: ' . $def['title'],
				'privacy' => 'public',
			] + ( $def['group_id'] ? [ 'group_id' => (int) $def['group_id'] ] : [] ) );
			if ( $activity_id ) {
				$activity_id    = (int) $activity_id;
				$activity_ids[] = $activity_id;
				$wpdb->update( $events_table, [ 'activity_id' => $activity_id ], [ 'id' => $event_id ], [ '%d' ], [ '%d' ] );

				$meta_table = $wpdb->prefix . 'bc_activity_meta';
				$wpdb->insert( $meta_table, [
					'activity_id' => $activity_id,
					'meta_key'    => 'bc_event_id',
					'meta_value'  => (string) $event_id,
				], [ '%d', '%s', '%s' ] );
			}

			// RSVPs from the other demo members.
			$going = 0;
			$interested = 0;
			foreach ( $user_ids as $user_id ) {
				if ( $user_id === $organizer_id ) {
					continue;
				}
				$roll = wp_rand( 0, 100 );
				if ( $roll < 40 ) {
					$status = 'going';
				} elseif ( $roll < 65 ) {
					$status = 'interested';
				} else {
					continue;
				}
				$wpdb->insert( $rsvps_table, [
					'event_id'  => $event_id,
					'user_id'   => $user_id,
					'status'    => $status,
					'created_at'=> current_time( 'mysql', true ),
				], [ '%d', '%d', '%s', '%s' ] );
				'going' === $status ? ++$going : ++$interested;
			}
			$wpdb->update( $events_table, [ 'going_count' => $going, 'interested_count' => $interested ], [ 'id' => $event_id ], [ '%d', '%d' ], [ '%d' ] );
		}

		return [ 'events' => $event_ids, 'activity_ids' => $activity_ids ];
	}

	/**
	 * Attach a feeling/activity to a couple of the seeded feed posts.
	 *
	 * @param int[] $activity_ids
	 * @return bool Whether anything was applied.
	 */
	private function apply_demo_feelings( array $activity_ids ): bool {
		if ( empty( $activity_ids ) ) {
			return false;
		}

		global $wpdb;
		$meta_table = $wpdb->prefix . 'bc_activity_meta';

		$feelings = [
			[ 'type' => 'feeling',  'key' => 'happy',    'emoji' => '😊', 'label' => 'happy',    'detail' => '' ],
			[ 'type' => 'feeling',  'key' => 'grateful',  'emoji' => '🙏', 'label' => 'grateful', 'detail' => '' ],
			[ 'type' => 'activity', 'key' => 'watching',  'emoji' => '🎬', 'label' => 'watching', 'detail' => 'a documentary' ],
		];

		$targets = array_slice( $activity_ids, 0, count( $feelings ) );
		$applied = false;

		foreach ( $targets as $i => $activity_id ) {
			$ok = $wpdb->insert( $meta_table, [
				'activity_id' => $activity_id,
				'meta_key'    => 'bc_feeling',
				'meta_value'  => wp_json_encode( $feelings[ $i ] ),
			], [ '%d', '%s', '%s' ] );
			$applied = $applied || (bool) $ok;
		}

		return $applied;
	}

	/**
	 * Seed a few bookmarks — demo members saving demo posts.
	 *
	 * @param int[] $activity_ids
	 * @param int[] $user_ids
	 * @return int[] Newly created bookmark IDs.
	 */
	private function create_demo_bookmarks( array $activity_ids, array $user_ids ): array {
		if ( empty( $activity_ids ) || empty( $user_ids ) ) {
			return [];
		}

		global $wpdb;
		$table = $wpdb->prefix . 'bc_bookmarks';

		$bookmark_ids = [];
		$pairs        = min( 5, count( $activity_ids ) );
		for ( $i = 0; $i < $pairs; $i++ ) {
			$user_id     = $user_ids[ $i % count( $user_ids ) ];
			$activity_id = $activity_ids[ $i ];
			$wpdb->insert( $table, [
				'user_id'     => $user_id,
				'activity_id' => $activity_id,
				'created_at'  => current_time( 'mysql', true ),
			], [ '%d', '%d', '%s' ] );
			$id = (int) $wpdb->insert_id;
			if ( $id ) {
				$bookmark_ids[] = $id;
			}
		}

		return $bookmark_ids;
	}

	/**
	 * Reshare a couple of demo posts from other demo members.
	 *
	 * @param int[] $activity_ids Public post IDs eligible to reshare.
	 * @param int[] $user_ids
	 * @return int[] The new "share" activity IDs (these are regular bc_activities rows).
	 */
	private function create_demo_reshares( array $activity_ids, array $user_ids ): array {
		if ( empty( $activity_ids ) || count( $user_ids ) < 2 ) {
			return [];
		}

		$targets  = array_slice( $activity_ids, 0, 2 );
		$share_ids = [];

		foreach ( $targets as $i => $original_id ) {
			$resharer = $user_ids[ ( $i + 1 ) % count( $user_ids ) ];
			$share_id = $this->feed->create_activity( [
				'user_id'   => $resharer,
				'type'      => 'share',
				'content'   => 0 === $i ? 'Worth a read — sharing this here.' : '',
				'privacy'   => 'public',
				'parent_id' => $original_id,
			] );
			if ( $share_id ) {
				$share_id    = (int) $share_id;
				$share_ids[] = $share_id;
				$this->feed->increment_share_count( $original_id );
			}
		}

		return $share_ids;
	}

	/**
	 * Pin one demo post to the top of the global feed (group_id IS NULL,
	 * matching the Pro module's "site admins pin to the global feed" scope).
	 *
	 * @param int[] $activity_ids
	 * @return int The pinned activity ID, or 0 if none were eligible.
	 */
	private function pin_demo_post( array $activity_ids ): int {
		if ( empty( $activity_ids ) ) {
			return 0;
		}

		global $wpdb;
		$table = $wpdb->prefix . 'bc_activities';
		$in    = implode( ',', array_map( 'intval', $activity_ids ) );

		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQL.NotPrepared
		$candidate = (int) $wpdb->get_var( "SELECT id FROM {$table} WHERE id IN ({$in}) AND group_id IS NULL ORDER BY id ASC LIMIT 1" );
		if ( ! $candidate ) {
			return 0;
		}

		$wpdb->update( $table, [ 'is_pinned' => 1 ], [ 'id' => $candidate ], [ '%d' ], [ '%d' ] );

		return $candidate;
	}

	/**
	 * Seed a couple of posts scheduled to publish in the next few days.
	 * FeedRepository::create_activity() already supports status/publish_at
	 * (added for the free scheduling extension point), so this reuses it
	 * directly rather than writing raw SQL.
	 *
	 * @param int[] $user_ids
	 * @return int[] Newly created (scheduled) activity IDs.
	 */
	private function create_demo_scheduled_posts( array $user_ids ): array {
		if ( empty( $user_ids ) ) {
			return [];
		}

		$posts = [
			[ 'content' => 'Reminder: sign-ups for next week\'s event close soon!', 'offset' => 2 * DAY_IN_SECONDS ],
			[ 'content' => 'Looking forward to sharing some news later this week 👀', 'offset' => 4 * DAY_IN_SECONDS ],
		];

		$activity_ids = [];
		foreach ( $posts as $i => $def ) {
			$author_id   = $user_ids[ $i % count( $user_ids ) ];
			$activity_id = $this->feed->create_activity( [
				'user_id'    => $author_id,
				'type'       => 'status',
				'content'    => $def['content'],
				'privacy'    => 'public',
				'status'     => 'scheduled',
				'publish_at' => gmdate( 'Y-m-d H:i:s', time() + $def['offset'] ),
			] );
			if ( $activity_id ) {
				$activity_ids[] = (int) $activity_id;
			}
		}

		return $activity_ids;
	}

	/**
	 * Award demo members sample points (ledger + denormalised totals) and a
	 * couple of the site's existing default badges.
	 *
	 * @param int[] $user_ids
	 * @return bool Whether anything was applied.
	 */
	private function apply_demo_gamification( array $user_ids ): bool {
		if ( empty( $user_ids ) ) {
			return false;
		}

		global $wpdb;
		$points_table  = $wpdb->prefix . 'bc_points';
		$totals_table  = $wpdb->prefix . 'bc_point_totals';
		$badges_table  = $wpdb->prefix . 'bc_badges';
		$awards_table  = $wpdb->prefix . 'bc_badge_awards';

		$ledger_actions = [
			[ 'action' => 'post_created',   'points' => 10 ],
			[ 'action' => 'friend_added',   'points' => 5 ],
			[ 'action' => 'comment_posted', 'points' => 2 ],
		];

		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$badge_ids = $wpdb->get_col( "SELECT id FROM {$badges_table} ORDER BY id ASC" );

		$applied = false;

		foreach ( $user_ids as $i => $user_id ) {
			$total = 0;
			foreach ( $ledger_actions as $entry ) {
				// Vary how many ledger rows each user gets so totals differ.
				$count = wp_rand( 1, 3 );
				for ( $n = 0; $n < $count; $n++ ) {
					$wpdb->insert( $points_table, [
						'user_id'    => $user_id,
						'action'     => $entry['action'],
						'points'     => $entry['points'],
						'created_at' => current_time( 'mysql', true ),
					], [ '%d', '%s', '%d', '%s' ] );
					$total += $entry['points'];
					$applied = true;
				}
			}

			$level = max( 1, (int) floor( $total / 50 ) + 1 );
			$wpdb->replace( $totals_table, [
				'user_id'    => $user_id,
				'total'      => $total,
				'level'      => $level,
				'updated_at' => current_time( 'mysql', true ),
			], [ '%d', '%d', '%d', '%s' ] );

			// Award one badge per user, cycling through whatever badges exist.
			if ( $badge_ids ) {
				$badge_id = (int) $badge_ids[ $i % count( $badge_ids ) ];
				$wpdb->insert( $awards_table, [
					'user_id'    => $user_id,
					'badge_id'   => $badge_id,
					'awarded_at' => current_time( 'mysql', true ),
				], [ '%d', '%d', '%s' ] );
			}
		}

		return $applied;
	}

	/**
	 * Follows: each demo member follows roughly half the others (one-way,
	 * unlike friendships), so Follow buttons, follower/following counts and
	 * the feed's Following tab all have data.
	 */
	private function create_demo_follows( array $user_ids ): bool {
		if ( count( $user_ids ) < 2 ) {
			return false;
		}

		global $wpdb;
		$table = $wpdb->prefix . 'bc_follows';

		foreach ( $user_ids as $i => $follower_id ) {
			foreach ( $user_ids as $j => $following_id ) {
				if ( $follower_id === $following_id || 0 !== ( $i + $j ) % 2 ) {
					continue;
				}
				// Unique key (follower_id, following_id) makes re-runs safe.
				// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
				$wpdb->query( $wpdb->prepare(
					"INSERT IGNORE INTO {$table} (follower_id, following_id) VALUES (%d, %d)",
					$follower_id,
					$following_id
				) );
			}
		}

		return true;
	}

	/**
	 * Birthdays: today for the first two demo members (so the widget's
	 * "Today" section is never empty on demo day), the rest spread over the
	 * next two weeks. One member shows their birth year → age display.
	 *
	 * @return int[] User ids that received a birthday row.
	 */
	private function create_demo_birthdays( array $user_ids ): array {
		global $wpdb;
		$table   = $wpdb->prefix . 'bc_member_birthdays';
		$seeded  = [];
		$offsets = [ 0, 0, 2, 4, 7, 10, 13 ];

		foreach ( array_slice( $user_ids, 0, count( $offsets ) ) as $i => $user_id ) {
			$timestamp = strtotime( "+{$offsets[$i]} days", current_time( 'timestamp' ) );
			$show_year = 1 === $i; // Exactly one member advertises their age.

			$wpdb->replace( $table, [
				'user_id'     => $user_id,
				'birth_month' => (int) gmdate( 'n', $timestamp ),
				'birth_day'   => (int) gmdate( 'j', $timestamp ),
				'birth_year'  => $show_year ? 1992 : null,
				'show_year'   => $show_year ? 1 : 0,
				'privacy'     => 'everyone',
				'updated_at'  => current_time( 'mysql', true ),
			], [ '%d', '%d', '%d', '%d', '%d', '%s', '%s' ] );

			$seeded[] = (int) $user_id;
		}

		return $seeded;
	}

	/**
	 * Hashtags: a few tag-heavy posts, indexed through the Hashtags module's
	 * own repository so tag links, the ?hashtag= feed filter and the
	 * Trending widget work exactly as for organic posts.
	 *
	 * @return int[] Created activity ids.
	 */
	private function create_demo_hashtag_posts( array $user_ids ): array {
		$posts = [
			'Golden hour by the river tonight — could not stop taking pictures. #photography #sunset #nofilter',
			'Packing for a long weekend away. Travel light, they said. #travel #adventure #weekend',
			'New personal best on the trail this morning! #running #fitness #goals',
			'Cooked my way through half the market haul today. #foodie #homecooking #recipes',
		];

		$hashtags     = class_exists( \BuddyCommunity\Modules\Hashtags\HashtagRepository::class )
			? new \BuddyCommunity\Modules\Hashtags\HashtagRepository()
			: null;
		$activity_ids = [];

		foreach ( $posts as $i => $content ) {
			$author_id   = $user_ids[ $i % count( $user_ids ) ];
			$activity_id = $this->feed->create_activity( [
				'user_id' => $author_id,
				'type'    => 'status',
				'content' => $content,
				'privacy' => 'public',
			] );
			if ( ! $activity_id ) {
				continue;
			}
			$activity_ids[] = (int) $activity_id;

			if ( $hashtags ) {
				$hashtags->sync_for_activity( (int) $activity_id, $content );
			}
			foreach ( array_slice( $user_ids, 0, 3 ) as $reactor_id ) {
				if ( $reactor_id !== $author_id ) {
					$this->feed->add_reaction( $reactor_id, 'activity', (int) $activity_id, 'like' );
				}
			}
		}

		return $activity_ids;
	}

	/**
	 * Photos: GD-generated placeholder images (no network needed) uploaded to
	 * the media library, attached to a few feed posts through bc_media — the
	 * same rows real uploads produce, so the feed gallery, lightbox and the
	 * profile/group Media tabs all behave normally.
	 *
	 * @return array{activities:int[],attachments:int[]}
	 */
	private function create_demo_media_posts( array $user_ids ): array {
		$result = [ 'activities' => [], 'attachments' => [] ];

		if ( ! function_exists( 'imagecreatetruecolor' ) || ! function_exists( 'imagejpeg' ) ) {
			return $result; // GD unavailable — skip gracefully.
		}

		require_once ABSPATH . 'wp-admin/includes/file.php';
		require_once ABSPATH . 'wp-admin/includes/media.php';
		require_once ABSPATH . 'wp-admin/includes/image.php';

		global $wpdb;
		$media_table = $wpdb->prefix . 'bc_media';

		$posts = [
			[ 'text' => 'A few shots from this weekend — the light was unreal. 📷', 'colors' => [ [ 99, 102, 241 ], [ 16, 150, 129 ] ] ],
			[ 'text' => 'Work-in-progress from the studio today.', 'colors' => [ [ 245, 158, 11 ] ] ],
			[ 'text' => 'Throwback to that little street café. Would go back tomorrow.', 'colors' => [ [ 212, 83, 126 ], [ 55, 138, 221 ] ] ],
		];

		foreach ( $posts as $i => $post ) {
			$author_id   = $user_ids[ $i % count( $user_ids ) ];
			$activity_id = $this->feed->create_activity( [
				'user_id' => $author_id,
				'type'    => 'status',
				'content' => $post['text'],
				'privacy' => 'public',
			] );
			if ( ! $activity_id ) {
				continue;
			}
			$activity_id            = (int) $activity_id;
			$result['activities'][] = $activity_id;

			foreach ( $post['colors'] as $sort => $rgb ) {
				$attachment_id = $this->generate_demo_photo( $rgb, $i . '-' . $sort );
				if ( ! $attachment_id ) {
					continue;
				}
				$result['attachments'][] = $attachment_id;

				$url = (string) wp_get_attachment_url( $attachment_id );
				$wpdb->insert( $media_table, [
					'user_id'       => $author_id,
					'activity_id'   => $activity_id,
					'attachment_id' => $attachment_id,
					'type'          => 'photo',
					'url'           => $url,
					'thumbnail_url' => (string) ( wp_get_attachment_image_url( $attachment_id, 'large' ) ?: $url ),
					'mime_type'     => 'image/jpeg',
					'width'         => 900,
					'height'        => 600,
					'alt_text'      => __( 'Demo photo', 'buddycommunity' ),
					'sort_order'    => (int) $sort,
				], [ '%d', '%d', '%d', '%s', '%s', '%s', '%s', '%d', '%d', '%s', '%d' ] );
			}
		}

		return $result;
	}

	/**
	 * Render one 900×600 placeholder JPEG (flat colour + soft circles) and
	 * add it to the media library. Returns the attachment id or 0.
	 *
	 * @param array{0:int,1:int,2:int} $rgb Base colour.
	 */
	private function generate_demo_photo( array $rgb, string $suffix ): int {
		$image = imagecreatetruecolor( 900, 600 );
		if ( ! $image ) {
			return 0;
		}

		[ $r, $g, $b ] = $rgb;
		imagefilledrectangle( $image, 0, 0, 900, 600, (int) imagecolorallocate( $image, $r, $g, $b ) );
		// A few lighter translucent circles for a little visual interest.
		for ( $c = 0; $c < 5; $c++ ) {
			$shade = (int) imagecolorallocatealpha( $image, min( 255, $r + 40 ), min( 255, $g + 40 ), min( 255, $b + 40 ), 70 );
			imagefilledellipse( $image, wp_rand( 80, 820 ), wp_rand( 80, 520 ), wp_rand( 120, 380 ), wp_rand( 120, 380 ), $shade );
		}

		ob_start();
		imagejpeg( $image, null, 82 );
		$bytes = (string) ob_get_clean();
		imagedestroy( $image );

		$upload = wp_upload_bits( 'bc-demo-photo-' . $suffix . '.jpg', null, $bytes );
		if ( ! empty( $upload['error'] ) ) {
			return 0;
		}

		$attachment_id = wp_insert_attachment( [
			'post_mime_type' => 'image/jpeg',
			'post_title'     => 'BC demo photo ' . $suffix,
			'post_status'    => 'inherit',
		], $upload['file'] );
		if ( ! $attachment_id || is_wp_error( $attachment_id ) ) {
			return 0;
		}

		wp_update_attachment_metadata( (int) $attachment_id, wp_generate_attachment_metadata( (int) $attachment_id, $upload['file'] ) );

		return (int) $attachment_id;
	}

	/**
	 * Profile fields: sample custom field definitions (created only when
	 * their slug is free — never overwrites an admin's real fields) plus
	 * values for every demo member, so About tabs, directory cards and the
	 * Edit Profile form show the Profile Fields system in action.
	 *
	 * @return int[] Field ids CREATED by this run (existing fields are left
	 *               alone and not tracked, so uninstall never touches them).
	 */
	private function create_demo_profile_fields( array $user_ids ): array {
		if ( ! class_exists( \BuddyCommunity\Modules\Profile\Fields\FieldRepository::class ) ) {
			return [];
		}

		$fields = new \BuddyCommunity\Modules\Profile\Fields\FieldRepository();
		$values = new \BuddyCommunity\Modules\Profile\Fields\FieldValueRepository( $fields );

		$definitions = [
			[
				'name'        => 'City',
				'slug'        => 'demo_city',
				'type'        => 'text',
				'field_group' => 'personal',
				'placements'  => [ 'edit', 'public', 'directory' ],
				'privacy'     => 'public',
			],
			[
				'name'        => 'Skill',
				'slug'        => 'demo_skill',
				'type'        => 'select',
				'field_group' => 'professional',
				'options'     => [ 'Design', 'Development', 'Marketing', 'Writing', 'Photography' ],
				'placements'  => [ 'edit', 'public', 'directory' ],
				'privacy'     => 'public',
			],
			[
				'name'        => 'Interests',
				'slug'        => 'demo_interests',
				'type'        => 'multiselect',
				'field_group' => 'personal',
				'options'     => [ 'Hiking', 'Gaming', 'Cooking', 'Music', 'Travel', 'Reading' ],
				'placements'  => [ 'edit', 'public' ],
				'privacy'     => 'members',
			],
		];

		$created  = [];
		$resolved = [];
		foreach ( $definitions as $definition ) {
			$existing = $fields->find_by_slug( $definition['slug'] );
			if ( $existing ) {
				$resolved[ $definition['slug'] ] = $existing; // Reuse, don't touch.
				continue;
			}
			$field_id = $fields->save( $definition );
			if ( ! is_wp_error( $field_id ) ) {
				$created[]                       = (int) $field_id;
				$resolved[ $definition['slug'] ] = $fields->find( (int) $field_id );
			}
		}

		$cities    = [ 'Berlin', 'Pune', 'Lisbon', 'Austin', 'Osaka', 'Toronto', 'Nairobi', 'Oslo' ];
		$skills    = [ 'Design', 'Development', 'Marketing', 'Writing', 'Photography' ];
		$interests = [ [ 'Hiking', 'Music' ], [ 'Gaming', 'Cooking' ], [ 'Travel', 'Reading' ], [ 'Music', 'Travel', 'Cooking' ] ];

		foreach ( $user_ids as $i => $user_id ) {
			if ( isset( $resolved['demo_city'] ) && $resolved['demo_city'] ) {
				$values->save( $user_id, $resolved['demo_city'], $cities[ $i % count( $cities ) ] );
			}
			if ( isset( $resolved['demo_skill'] ) && $resolved['demo_skill'] ) {
				$values->save( $user_id, $resolved['demo_skill'], $skills[ $i % count( $skills ) ] );
			}
			if ( isset( $resolved['demo_interests'] ) && $resolved['demo_interests'] ) {
				$values->save( $user_id, $resolved['demo_interests'], $interests[ $i % count( $interests ) ] );
			}
		}

		return $created;
	}
}
