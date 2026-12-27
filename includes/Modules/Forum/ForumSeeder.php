<?php
/**
 * ForumSeeder — inserts realistic sample data for testing the forum.
 *
 * Creates a handful of forums, each with several topics and replies, and
 * exercises the Pro features (tags, sticky, locked, best answer, subscriptions)
 * so the UI can be tested end to end. All writes go through ForumRepository so
 * denormalised counts, slugs and last-reply pointers stay correct.
 *
 * Safe to run more than once: pass $force = false (default) to skip seeding
 * when sample forums already exist.
 *
 * @package BandhanCommunity\Modules\Forum
 */

declare( strict_types=1 );

namespace BandhanCommunity\Modules\Forum;

defined( 'ABSPATH' ) || exit;

class ForumSeeder {

	private const SEEDED_IDS_OPTION = 'bndc_forum_seeded_ids';

	private ForumRepository $repository;

	/**
	 * Candidate author IDs (real WordPress users), resolved in run().
	 *
	 * @var int[]
	 */
	private array $user_ids = [];

	public function __construct( ?ForumRepository $repository = null ) {
		$this->repository = $repository ?? new ForumRepository();
	}

	/**
	 * Run the seeder.
	 *
	 * @param bool $force               Re-seed even if sample forums already exist.
	 * @param bool $include_pro_extras  Whether to also seed the Pro-only touches
	 *                                  (tags, sticky/locked, best answer, subscriptions).
	 *                                  Defaults to true so existing callers (the Forum
	 *                                  settings "Seed sample data" button, the WP-CLI
	 *                                  command, and the standalone tools/seed-forum.php
	 *                                  script) keep their current behaviour unchanged.
	 * @return array{forums:int,topics:int,replies:int,skipped:bool}
	 */
	public function run( bool $force = false, bool $include_pro_extras = true ): array {
		$this->user_ids = $this->resolve_users();

		// Idempotency guard: bail if our marker option is set (unless forced).
		if ( ! $force && get_option( 'bndc_forum_seeded' ) ) {
			return [ 'forums' => 0, 'topics' => 0, 'replies' => 0, 'skipped' => true ];
		}

		$counts = [ 'forums' => 0, 'topics' => 0, 'replies' => 0, 'skipped' => false ];
		$seeded = self::get_seeded_ids();

		foreach ( $this->blueprint() as $forum_def ) {
			$forum_id = $this->repository->create_forum( [
				'creator_id'  => $this->user_ids[0],
				'name'        => $forum_def['name'],
				'slug'        => $this->repository->unique_slug( sanitize_title( $forum_def['name'] ) ),
				'description' => $forum_def['description'],
				'sort_order'  => $counts['forums'],
			] );

			if ( ! $forum_id ) {
				continue;
			}
			++$counts['forums'];
			$seeded['forums'][] = (int) $forum_id;

			foreach ( $forum_def['topics'] as $topic_def ) {
				$topic_id = $this->seed_topic( (int) $forum_id, $topic_def, $counts, $seeded, $include_pro_extras );
				if ( $topic_id ) {
					++$counts['topics'];
				}
			}
		}

		update_option( self::SEEDED_IDS_OPTION, [
			'forums'  => array_values( array_unique( $seeded['forums'] ) ),
			'topics'  => array_values( array_unique( $seeded['topics'] ) ),
			'replies' => array_values( array_unique( $seeded['replies'] ) ),
		], false );
		update_option( 'bndc_forum_seeded', time(), false );

		return $counts;
	}

	/**
	 * Remove only the rows created by this seeder (hard delete) and clear its markers.
	 *
	 * Tracked IDs are recorded in run(), so real forum content is never removed.
	 */
	public function reset(): void {
		global $wpdb;

		$seeded    = self::get_seeded_ids();
		$forum_ids = $seeded['forums'];
		$topic_ids = $seeded['topics'];
		$reply_ids = $seeded['replies'];

		// phpcs:disable WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber -- $in contains only generated %d placeholders; table names are passed via %i.
		if ( $topic_ids ) {
			$in = implode( ', ', array_fill( 0, count( $topic_ids ), '%d' ) );
			$wpdb->query( $wpdb->prepare(
				'DELETE FROM %i WHERE topic_id IN (' . $in . ')',
				$wpdb->prefix . 'bndc_topic_tags',
				...$topic_ids
			) );
			$wpdb->query( $wpdb->prepare(
				'DELETE FROM %i WHERE topic_id IN (' . $in . ')',
				$wpdb->prefix . 'bndc_topic_subscriptions',
				...$topic_ids
			) );
		}

		if ( $reply_ids ) {
			$in = implode( ', ', array_fill( 0, count( $reply_ids ), '%d' ) );
			$wpdb->query( $wpdb->prepare(
				"DELETE FROM %i WHERE object_type = 'forum_reply' AND object_id IN (" . $in . ')',
				$wpdb->prefix . 'bndc_reactions',
				...$reply_ids
			) );
			$wpdb->query( $wpdb->prepare(
				'DELETE FROM %i WHERE id IN (' . $in . ')',
				$wpdb->prefix . 'bndc_replies',
				...$reply_ids
			) );
		}

		if ( $topic_ids ) {
			$in = implode( ', ', array_fill( 0, count( $topic_ids ), '%d' ) );
			$wpdb->query( $wpdb->prepare(
				'DELETE FROM %i WHERE id IN (' . $in . ')',
				$wpdb->prefix . 'bndc_topics',
				...$topic_ids
			) );
		}

		if ( $forum_ids ) {
			$in = implode( ', ', array_fill( 0, count( $forum_ids ), '%d' ) );
			$wpdb->query( $wpdb->prepare(
				'DELETE FROM %i WHERE id IN (' . $in . ')',
				$wpdb->prefix . 'bndc_forums',
				...$forum_ids
			) );
		}
		// phpcs:enable WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber

		delete_option( self::SEEDED_IDS_OPTION );
		delete_option( 'bndc_forum_seeded' );
	}

	/**
	 * @return array{forums:int[],topics:int[],replies:int[]}
	 */
	private static function get_seeded_ids(): array {
		$raw = get_option( self::SEEDED_IDS_OPTION, [] );
		if ( ! is_array( $raw ) ) {
			$raw = [];
		}

		$normalize = static function ( $ids ): array {
			return is_array( $ids ) ? array_values( array_unique( array_map( 'intval', $ids ) ) ) : [];
		};

		return [
			'forums'  => $normalize( $raw['forums'] ?? [] ),
			'topics'  => $normalize( $raw['topics'] ?? [] ),
			'replies' => $normalize( $raw['replies'] ?? [] ),
		];
	}

	/**
	 * Seed a single topic plus its replies and (optionally) Pro flags.
	 *
	 * @param array<string,mixed> $def
	 * @param array<string,int>   $counts              Passed by reference to tally replies.
	 * @param array<string,int[]> $seeded              Passed by reference to record seeded IDs.
	 * @param bool                $include_pro_extras  Whether to seed tags, sticky/locked,
	 *                                                  best answer and subscriptions.
	 */
	private function seed_topic( int $forum_id, array $def, array &$counts, array &$seeded, bool $include_pro_extras = true ): int {
		$author  = $this->pick_user();
		$content = (string) $def['content'];

		$topic_id = $this->repository->create_topic( [
			'forum_id'     => $forum_id,
			'user_id'      => $author,
			'title'        => (string) $def['title'],
			'slug'         => $this->repository->unique_slug( sanitize_title( (string) $def['title'] ), 'topics' ),
			'content'      => $content,
			'content_html' => wpautop( $content ),
		] );

		if ( ! $topic_id ) {
			return 0;
		}
		$seeded['topics'][] = (int) $topic_id;

		// Tags (Pro).
		if ( $include_pro_extras && ! empty( $def['tags'] ) ) {
			$this->repository->set_topic_tags( $topic_id, (array) $def['tags'] );
		}

		// Replies.
		$best_reply_id = 0;
		foreach ( (array) ( $def['replies'] ?? [] ) as $i => $reply_text ) {
			$reply_author = $this->pick_user();
			$reply_id     = $this->repository->create_reply( [
				'topic_id'     => $topic_id,
				'user_id'      => $reply_author,
				'content'      => (string) $reply_text,
				'content_html' => wpautop( (string) $reply_text ),
			] );
			if ( $reply_id ) {
				++$counts['replies'];
				$seeded['replies'][] = (int) $reply_id;
				if ( 0 === $i ) {
					$best_reply_id = (int) $reply_id;
				}
				// Subscribe the replier (Pro — mirrors auto-subscribe behaviour).
				if ( $include_pro_extras ) {
					$this->repository->subscribe( $topic_id, $reply_author );
				}
			}
		}

		// Pro flags.
		if ( $include_pro_extras ) {
			if ( ! empty( $def['sticky'] ) ) {
				$this->repository->set_sticky( $topic_id, true );
			}
			if ( ! empty( $def['locked'] ) ) {
				$this->repository->set_locked( $topic_id, true );
			}
			if ( ! empty( $def['solved'] ) && $best_reply_id ) {
				$this->repository->mark_best_answer( $topic_id, $best_reply_id );
			}

			// Subscribe the topic author too (Pro).
			$this->repository->subscribe( $topic_id, $author );
		}

		return (int) $topic_id;
	}

	/**
	 * Resolve a list of real user IDs to attribute content to. Falls back to a
	 * freshly created demo user if the site has no users (very unlikely).
	 *
	 * @return int[]
	 */
	private function resolve_users(): array {
		$ids = get_users( [ 'number' => 12, 'fields' => 'ID' ] );
		$ids = array_map( 'intval', $ids );

		if ( empty( $ids ) ) {
			$admin = (int) get_option( 'admin_user_id', 1 );
			$ids   = [ $admin > 0 ? $admin : 1 ];
		}

		return $ids;
	}

	/**
	 * Pick a pseudo-random author from the resolved user list.
	 */
	private function pick_user(): int {
		return $this->user_ids[ array_rand( $this->user_ids ) ];
	}

	/**
	 * The sample content blueprint.
	 *
	 * @return array<int,array<string,mixed>>
	 */
	private function blueprint(): array {
		return [
			[
				'name'        => 'Announcements',
				'description' => 'Official news and updates from the community team.',
				'topics'      => [
					[
						'title'  => 'Welcome to the community forum!',
						'content' => "Hi everyone, and welcome! This is the place to ask questions, share ideas, and help each other out.\n\nPlease read the guidelines before posting. Glad to have you here.",
						'tags'   => [ 'welcome', 'getting-started' ],
						'sticky' => true,
						'replies' => [
							'Thanks for setting this up — excited to be part of it!',
							'Great to see a dedicated space for discussions.',
						],
					],
					[
						'title'   => 'Community guidelines (please read)',
						'content' => "Keep it respectful, stay on topic, and no spam. Repeat offenders will be removed.\n\nThis topic is locked — reach out to a moderator if you have questions.",
						'tags'    => [ 'rules' ],
						'locked'  => true,
						'replies' => [],
					],
				],
			],
			[
				'name'        => 'General Discussion',
				'description' => 'Talk about anything related to the community.',
				'topics'      => [
					[
						'title'   => 'What brought you here?',
						'content' => "Curious to hear everyone's story. What made you join this community, and what are you hoping to get out of it?",
						'tags'    => [ 'introductions' ],
						'replies' => [
							'I joined to connect with people working on similar projects.',
							'Mostly here to learn — there is a lot of knowledge in this group.',
							'Found it through a friend and decided to stick around!',
						],
					],
					[
						'title'   => 'Share your weekend wins',
						'content' => 'Did something go well this week? Big or small, let us celebrate it together.',
						'replies' => [
							'Finally shipped a feature I have been working on for weeks.',
						],
					],
				],
			],
			[
				'name'        => 'Help & Support',
				'description' => 'Stuck on something? Ask the community for help.',
				'topics'      => [
					[
						'title'   => 'How do I reset my notification preferences?',
						'content' => "I am getting too many emails. Where can I change which notifications I receive?",
						'tags'    => [ 'notifications', 'question' ],
						'solved'  => true,
						'replies' => [
							'Go to your profile settings, then the Notifications tab — you can toggle each type there.',
							'That worked, thank you so much!',
						],
					],
					[
						'title'   => 'Images not loading in my posts',
						'content' => 'When I attach an image it shows a broken icon. Anyone else seeing this?',
						'tags'    => [ 'bug', 'media' ],
						'replies' => [
							'Try clearing your cache first — fixed it for me.',
							'Check the file size limit in the settings as well.',
						],
					],
				],
			],
			[
				'name'        => 'Feature Requests',
				'description' => 'Suggest and vote on new ideas for the community.',
				'topics'      => [
					[
						'title'   => 'Add a dark mode toggle',
						'content' => 'A proper dark theme would be easier on the eyes during late-night sessions. Who else wants this?',
						'tags'    => [ 'ui', 'enhancement' ],
						'replies' => [
							'Yes please — would use this every day.',
							'Bonus points if it follows the system setting automatically.',
						],
					],
				],
			],
		];
	}
}
