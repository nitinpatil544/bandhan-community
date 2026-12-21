<?php
/**
 * Search Module — member and group search with REST API.
 *
 * @package BandhanCommunity\Modules\Search
 */
declare( strict_types=1 );
namespace BandhanCommunity\Modules\Search;

defined( 'ABSPATH' ) || exit;
use BandhanCommunity\Core\Dashboard;
use BandhanCommunity\Core\Loader;
use BandhanCommunity\Core\Module;
use BandhanCommunity\Core\Plugin;
use BandhanCommunity\Modules\Auth\AuthModule;
use BandhanCommunity\Modules\Feed\FeedRepository;

class SearchModule implements Module {

	public function __construct( private readonly Plugin $plugin ) {}
	public function get_id(): string { return 'search'; }

	public function register( Loader $loader ): void {
		add_shortcode( 'bndc_search', [ $this, 'render_shortcode' ] );
	}

	public function register_rest_routes(): void {
		register_rest_route( BNDC_REST_NS, '/search', [
			[
				'methods'             => \WP_REST_Server::READABLE,
				'callback'            => [ $this, 'rest_search' ],
				'permission_callback' => 'bndc_rest_public_permission',
				'args'                => [
					'q'        => [ 'required' => true, 'sanitize_callback' => 'sanitize_text_field' ],
					'type'     => [ 'default' => 'all',  'sanitize_callback' => 'sanitize_key' ],
					'per_page' => [ 'default' => (int) get_option( 'bndc_search_results_per_type', 10 ), 'sanitize_callback' => 'absint' ],
				],
			],
		] );

		register_rest_route( BNDC_REST_NS, '/search/members', [
			[
				'methods'             => \WP_REST_Server::READABLE,
				'callback'            => [ $this, 'rest_search_members' ],
				'permission_callback' => 'bndc_rest_public_permission',
				'args'                => [
					'q'        => [ 'default' => '',        'sanitize_callback' => 'sanitize_text_field' ],
					'per_page' => [ 'default' => 20,        'sanitize_callback' => 'absint' ],
					'page'     => [ 'default' => 1,         'sanitize_callback' => 'absint' ],
					'orderby'  => [ 'default' => 'newest',  'sanitize_callback' => 'sanitize_key' ],
					'type_id'  => [ 'default' => 0,         'sanitize_callback' => 'absint' ],
				],
			],
		] );
	}

	public function rest_search( \WP_REST_Request $request ): \WP_REST_Response|\WP_Error {
		if ( ! $this->can_search( get_current_user_id() ) ) {
			return new \WP_Error( 'bndc_forbidden', __( 'Your plan does not include search.', 'bandhan-community' ), [ 'status' => 403 ] );
		}

		$limited = bndc_rate_limit( 'search', 60, MINUTE_IN_SECONDS );
		if ( is_wp_error( $limited ) ) {
			return $limited;
		}

		$q        = $request->get_param( 'q' );
		$type     = $request->get_param( 'type' );
		$per_page = max( 1, min( 50, (int) $request->get_param( 'per_page' ) ) );
		$results  = [];

		if ( in_array( $type, [ 'all', 'members' ], true ) && $this->type_enabled( 'members' ) ) {
			// search_members() returns [ 'members' => [...], 'total' => N ];
			// the front-end expects results.members to be a flat array.
			$member_results     = $this->search_members( $q, $per_page, 1, 'newest', get_current_user_id() );
			$results['members'] = $member_results['members'] ?? [];
		}
		if ( in_array( $type, [ 'all', 'groups' ], true ) && $this->type_enabled( 'groups' ) ) {
			$results['groups'] = $this->search_groups( $q, $per_page );
		}
		if ( in_array( $type, [ 'all', 'forum' ], true ) && $this->type_enabled( 'forum' ) ) {
			$results['forum'] = $this->search_forum_topics( $q, $per_page );
		}
		if ( in_array( $type, [ 'all', 'feed' ], true ) && $this->type_enabled( 'feed' ) ) {
			$results['feed'] = $this->search_activity_posts( $q, $per_page );
		}
		/**
		 * Filter the aggregated global-search results before they're returned.
		 * Lets Pro (or any other extension) add its own `$results['<key>']`
		 * array without the free plugin needing to know about it.
		 *
		 * @since 1.9.0
		 * @param array  $results  Results keyed by content type.
		 * @param string $q        The raw search query.
		 * @param string $type     Requested type filter ('all' or a single key).
		 * @param int    $per_page Requested page size.
		 */
		$results = (array) apply_filters( 'bndc_search_results', $results, $q, $type, $per_page );

		return rest_ensure_response( [ 'success' => true, 'data' => $results, 'query' => $q ] );
	}

	/**
	 * Whether the given viewer may use search/discovery at all — a blanket
	 * capability check shared by both REST endpoints. Guests (0) and
	 * members on a plan with no opinion on this capability are unaffected;
	 * only an explicit `false` on a logged-in member's plan blocks it.
	 * Membership (Pro) hooks in here to gate on a plan's `can_search`
	 * capability.
	 *
	 * @since 1.12.0
	 */
	private function can_search( int $user_id ): bool {
		return (bool) apply_filters( 'bndc_user_can_search', true, $user_id );
	}

	/**
	 * Whether a given search content type is enabled in Settings → Search.
	 * Defaults to on so existing installs keep working after this update.
	 *
	 * Also respects Settings → Modules: if the whole Forum or Groups feature
	 * is switched off there, its search section disappears too rather than
	 * linking to a feature that isn't loaded. Members/Feed are core and are
	 * never module-gated (see bndc_toggleable_modules()).
	 */
	private function type_enabled( string $key ): bool {
		if ( ! (bool) get_option( "bndc_search_enable_{$key}", true ) ) {
			return false;
		}

		$module_map = [ 'forum' => 'forum', 'groups' => 'groups' ];
		if ( isset( $module_map[ $key ] ) && function_exists( 'bndc_is_module_enabled' ) ) {
			return bndc_is_module_enabled( $module_map[ $key ] );
		}

		return true;
	}

	public function rest_search_members( \WP_REST_Request $request ): \WP_REST_Response|\WP_Error {
		$current_user_id = get_current_user_id();

		if ( ! $this->can_search( $current_user_id ) ) {
			return new \WP_Error( 'bndc_forbidden', __( 'Your plan does not include member search.', 'bandhan-community' ), [ 'status' => 403 ] );
		}

		$limited = bndc_rate_limit( 'search', 60, MINUTE_IN_SECONDS );
		if ( is_wp_error( $limited ) ) {
			return $limited;
		}

		$q        = (string) $request->get_param( 'q' );
		$per_page = max( 1, min( 50, (int) $request->get_param( 'per_page' ) ) );
		$page     = max( 1, min( 100, (int) $request->get_param( 'page' ) ) );
		$orderby  = sanitize_key( $request->get_param( 'orderby' ) ?? 'newest' );
		$type_id  = absint( $request->get_param( 'type_id' ) ?? 0 );

		[ 'members' => $members, 'total' => $total ] = $this->search_members( $q, $per_page, $page, $orderby, $current_user_id, $type_id );

		/**
		 * Filter the formatted member rows returned by the directory search.
		 * The Profile Fields engine appends 'profile_fields' (label/value
		 * pairs of directory-placed fields, privacy-filtered) per member.
		 *
		 * @since 1.9.0
		 * @param array $members Formatted member rows.
		 */
		$members = (array) apply_filters( 'bndc_search_members_results', $members );

		return rest_ensure_response( [
			'success' => true,
			'data'    => $members,
			'meta'    => [ 'total' => $total ],
		] );
	}

	/**
	 * @return array{members:array<int,array<string,mixed>>,total:int}
	 */
	private function search_members( string $q, int $limit = 20, int $page = 1, string $orderby = 'newest', int $current_user_id = 0, int $type_id = 0 ): array {
		$offset = ( $page - 1 ) * $limit;

		// Map tab keys to WP_User_Query orderby.
		$orderby_map = [
			'newest'       => 'registered',
			'active'       => 'post_count',
			'online'       => 'registered',
			'alphabetical' => 'display_name',
		];
		$wp_orderby = $orderby_map[ $orderby ] ?? 'registered';
		$order      = 'alphabetical' === $orderby ? 'ASC' : 'DESC';

		$args = [
			'number'  => $limit,
			'offset'  => $offset,
			'orderby' => $wp_orderby,
			'order'   => $order,
			'count_total' => true,
		];

		if ( $q !== '' ) {
			$args['search']         = '*' . sanitize_text_field( $q ) . '*';
			$args['search_columns'] = [ 'user_login', 'display_name', 'user_nicename' ];
		}

		// Blocked users (either direction) are hidden from the directory and
		// member search entirely — mutual invisibility. Muted users stay
		// listed on purpose: mute only silences their content in feeds.
		$blocked_pair_ids = bndc_get_blocked_pair_ids( get_current_user_id() );
		if ( $blocked_pair_ids ) {
			$args['exclude'] = $blocked_pair_ids;
		}

		// Always exclude pending and rejected members from public listings.
		// Users with no bndc_auth_status meta are treated as approved (admins, legacy users).
		$status_clause = [
			'relation' => 'OR',
			[
				'key'     => AuthModule::STATUS_META,
				'compare' => 'NOT EXISTS',
			],
			[
				'key'     => AuthModule::STATUS_META,
				'value'   => [ AuthModule::STATUS_PENDING, AuthModule::STATUS_REJECTED ],
				'compare' => 'NOT IN',
			],
		];

		// 'online' tab: users active in last 15 minutes.
		if ( 'online' === $orderby ) {
			// Presence is stored in the `bndc_last_active_ts` user meta as a Unix
			// timestamp (see Plugin::track_user_presence()), and the same window
			// is used by bndc_is_user_online(). Query that key numerically so the
			// "Online Now" tab matches the green dots shown elsewhere.
			$window    = (int) apply_filters( 'bndc_online_window_seconds', 5 * MINUTE_IN_SECONDS );
			$threshold = time() - $window;
			$args['meta_query'] = [
				'relation' => 'AND',
				$status_clause,
				[
					'key'     => 'bndc_last_active_ts',
					'value'   => $threshold,
					'compare' => '>=',
					'type'    => 'NUMERIC',
				],
			];
		} else {
			$args['meta_query'] = $status_clause;
		}

		/**
		 * Filter the args passed to the directory's WP_User_Query.
		 *
		 * The counterpart to `bndc_groups_query_args`. Used by Pro's
		 * MemberTypes module to narrow the directory to one member type.
		 *
		 * Applied after the built-in blocked-user and account-status rules
		 * are in place, so a listener sees the final args — extend them
		 * rather than replacing `exclude` or `meta_query` outright, or
		 * those protections are lost.
		 *
		 * @since 1.9.2
		 * @param array $args    WP_User_Query args.
		 * @param array $context Read-only request context: type_id, orderby, q.
		 */
		$args = (array) apply_filters( 'bndc_members_query_args', $args, [
			'type_id' => $type_id,
			'orderby' => $orderby,
			'q'       => $q,
		] );

		$user_query = new \WP_User_Query( $args );
		$users      = $user_query->get_results();
		$total      = (int) $user_query->get_total();

		// Build friendship lookup for current user.
		$friend_statuses = [];
		if ( $current_user_id && $users ) {
			global $wpdb;
			$ft   = $wpdb->prefix . 'bndc_friendships';
			$uids = array_map( fn( \WP_User $u ) => (int) $u->ID, $users );
			$in   = implode( ',', array_fill( 0, count( $uids ), '%d' ) );
			// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared,WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			$prepare_args = array_merge( [ $current_user_id ], $uids, [ $current_user_id ], $uids );
			$rows = $wpdb->get_results( $wpdb->prepare(
				"SELECT initiator_id, friend_id, status FROM {$ft}
				 WHERE ((initiator_id = %d AND friend_id IN ({$in}))
				     OR (friend_id = %d AND initiator_id IN ({$in})))
				   AND status IN ('pending','accepted')",
				...$prepare_args
			) ) ?? [];

			foreach ( $rows as $row ) {
				$other_id = (int) $row->initiator_id === $current_user_id
					? (int) $row->friend_id
					: (int) $row->initiator_id;

				if ( 'accepted' === $row->status ) {
					$friend_statuses[ $other_id ] = 'friends';
				} elseif ( 'pending' === $row->status ) {
					$friend_statuses[ $other_id ] = (int) $row->initiator_id === $current_user_id
						? 'pending'
						: 'pending_received';
				}
			}
		}

		// 15 min ago for online check.
		$fifteen_ago_ts = time() - 900;

		$members = array_map( function ( \WP_User $user ) use ( $friend_statuses, $current_user_id, $fifteen_ago_ts ): array {
			$uid        = (int) $user->ID;
			$custom_av  = (string) get_user_meta( $uid, 'bndc_avatar_url', true );
			$last_active = (int) get_user_meta( $uid, 'bndc_last_active_ts', true );

			$member_data = [
				'user_id'           => $uid,
				'name'              => $user->display_name,
				'username'          => $user->user_login,
				'bio'               => (string) get_user_meta( $uid, 'bndc_bio', true ),
				'avatar_url'        => $custom_av ?: get_avatar_url( $uid, [ 'size' => 80 ] ),
				'cover_url'         => (string) get_user_meta( $uid, 'bndc_cover_url', true ),
				'post_count'        => (int) count_user_posts( $uid ),
				'friend_count'      => (int) get_user_meta( $uid, 'bndc_friend_count', true ),
				'mutual_friends'    => 0, // Heavy to compute per-row; could add later.
				'is_online'         => $last_active >= $fifteen_ago_ts,
				'friendship_status' => $friend_statuses[ $uid ] ?? 'none',
				'profile_url'       => bndc_member_url( $user->user_login ),
				// Blocked users never appear in results (excluded above), so
				// only the mute state is needed for the card's "..." menu.
				'is_muted'          => $current_user_id ? bndc_is_muted( $current_user_id, $uid ) : false,
			];

			/**
			 * Filter a single member result before it is sent to the client.
			 * Pro modules (e.g. MemberTypesModule) use this hook to append
			 * extra fields such as `member_types`.
			 *
			 * @since 1.8.0
			 * @param array $member_data Formatted member data.
			 * @param int   $uid         WordPress user ID.
			 */
			return (array) apply_filters( 'bndc_format_member', $member_data, $uid );
		}, $users );

		return compact( 'members', 'total' );
	}

	private function search_groups( string $q, int $limit = 10 ): array {
		global $wpdb;
		$table = $wpdb->prefix . 'bndc_groups';
		$like  = '%' . $wpdb->esc_like( $q ) . '%';

		$rows = $wpdb->get_results( $wpdb->prepare(
			"SELECT id, name, slug, description, member_count, avatar_url FROM {$table}
			 WHERE (name LIKE %s OR description LIKE %s) AND visibility = 'public' AND deleted_at IS NULL
			 ORDER BY member_count DESC LIMIT %d",
			$like, $like, $limit
		) ) ?? [];

		return array_map( static function ( object $g ): array {
			return [
				'id'           => (int) $g->id,
				'name'         => $g->name,
				'slug'         => $g->slug,
				'description'  => $g->description,
				'member_count' => (int) $g->member_count,
				'avatar_url'   => $g->avatar_url ?? '',
				'group_url'    => bndc_group_url( $g->slug ),
			];
		}, $rows );
	}

	/**
	 * Search public, site-wide forum topics (title + body).
	 *
	 * Deliberately excludes group-scoped forums (bndc_forums.group_id) and
	 * private/hidden forums — those live inside a specific group's privacy
	 * boundary and must never surface in a global, site-wide search.
	 *
	 * @return array<int,array<string,mixed>>
	 */
	private function search_forum_topics( string $q, int $limit = 10 ): array {
		global $wpdb;
		$topics_table = $wpdb->prefix . 'bndc_topics';
		$forums_table = $wpdb->prefix . 'bndc_forums';
		$like         = '%' . $wpdb->esc_like( $q ) . '%';

		$rows = $wpdb->get_results( $wpdb->prepare(
			"SELECT t.id, t.title, t.content, t.user_id, t.reply_count, t.created_at, f.name AS forum_name
			 FROM %i t
			 INNER JOIN %i f ON f.id = t.forum_id
			 WHERE (t.title LIKE %s OR t.content LIKE %s)
			   AND t.status IN ('open','closed') AND t.deleted_at IS NULL
			   AND f.visibility = 'public' AND f.group_id IS NULL AND f.status = 'active'
			 ORDER BY t.last_activity_at DESC LIMIT %d",
			$topics_table, $forums_table, $like, $like, $limit
		) ) ?? [];

		$forum_url = Dashboard::url( 'forum', $this->dashboard_base_url() );

		return array_map( static function ( object $t ) use ( $forum_url ): array {
			$author = get_userdata( (int) $t->user_id );
			return [
				'id'          => (int) $t->id,
				'title'       => $t->title,
				'snippet'     => wp_trim_words( wp_strip_all_tags( $t->content ), 24 ),
				'forum_name'  => $t->forum_name,
				'author_name' => $author ? $author->display_name : '',
				'reply_count' => (int) $t->reply_count,
				'created_at'  => $t->created_at,
				'url'         => add_query_arg( 'bndc_topic', (int) $t->id, $forum_url ),
			];
		}, $rows );
	}

	/**
	 * Search activity feed posts. Reuses FeedRepository::get_feed()'s existing
	 * privacy / group-visibility filtering (see its `search` argument) so
	 * friends-only and private posts never leak to users who can't see them.
	 *
	 * @return array<int,array<string,mixed>>
	 */
	private function search_activity_posts( string $q, int $limit = 10 ): array {
		$repo   = new FeedRepository();
		$result = $repo->get_feed( [
			'search'          => $q,
			'per_page'        => $limit,
			'current_user_id' => get_current_user_id(),
		] );

		$feed_base = remove_query_arg( 'bndc_post', $this->dashboard_base_url() );

		return array_map( function ( object $a ) use ( $feed_base ): array {
			$author    = get_userdata( (int) $a->user_id );
			$custom_av = $author ? (string) get_user_meta( $author->ID, 'bndc_avatar_url', true ) : '';
			return [
				'id'          => (int) $a->id,
				'snippet'     => wp_trim_words( wp_strip_all_tags( $a->content ), 28 ),
				'author_name' => $author ? $author->display_name : '',
				'avatar_url'  => $author ? ( $custom_av ?: get_avatar_url( $author->ID, [ 'size' => 80 ] ) ) : '',
				'created_at'  => $a->created_at,
				'url'         => add_query_arg( 'bndc_post', (int) $a->id, $feed_base ),
			];
		}, $result['items'] ?? [] );
	}

	/**
	 * Permalink of the page hosting the standalone dashboard ([bndc_dashboard]),
	 * used as the anchor for Dashboard::url() section links. Falls back to
	 * the site home if the community feed page was never created.
	 */
	private function dashboard_base_url(): string {
		$feed_page_id = (int) get_option( 'bndc_page_feed' );
		$permalink    = $feed_page_id ? get_permalink( $feed_page_id ) : false;
		return $permalink ?: home_url( '/' );
	}

	public function render_shortcode( array $atts ): string {
		ob_start();
		bndc_get_template( 'search/search.php', [ 'atts' => $atts ] );
		return (string) ob_get_clean();
	}
}
