<?php
/**
 * Activity Stream Module — turns real community events into feed activities.
 *
 * Listens to events fired by other modules (joining a group, becoming friends,
 * updating a profile/cover photo, creating a group) and records a feed activity
 * so the timeline reflects what people are doing — not just manual posts.
 *
 * Each auto-activity is stored in bndc_activities with a descriptive HTML body.
 * Recording is throttled per user+type (transient) so repeated photo changes
 * don't spam the feed, and can be disabled via the bndc_activity_stream_enabled
 * filter.
 *
 * @package BandhanCommunity\Modules\ActivityStream
 */

declare( strict_types=1 );

namespace BandhanCommunity\Modules\ActivityStream;

defined( 'ABSPATH' ) || exit;

use BandhanCommunity\Core\Loader;
use BandhanCommunity\Core\Module;
use BandhanCommunity\Core\Plugin;
use BandhanCommunity\Modules\Feed\FeedRepository;
use BandhanCommunity\Modules\Groups\GroupRepository;

class ActivityStreamModule implements Module {

	/** Separates the phrase from an optional image URL inside the stored content. */
	private const IMG_SEP = '::bcimg::';

	/** Activity types produced by this module. */
	private const STREAM_TYPES = [ 'profile_photo', 'cover_photo', 'group_join', 'group_create', 'friendship' ];

	private FeedRepository $feed;

	public function __construct( private readonly Plugin $plugin ) {
		$this->feed = new FeedRepository();
	}

	public function get_id(): string {
		return 'activity_stream';
	}

	public function register( Loader $loader ): void {
		$loader->add_action( 'bndc_profile_avatar_updated',  $this, 'on_avatar_updated', 10, 2 );
		$loader->add_action( 'bndc_profile_cover_updated',   $this, 'on_cover_updated', 10, 2 );
		$loader->add_action( 'bndc_member_joined_group',     $this, 'on_joined_group', 10, 2 );
		$loader->add_action( 'bndc_group_created',           $this, 'on_group_created', 10, 2 );
		$loader->add_action( 'bndc_friend_request_accepted', $this, 'on_friendship', 10, 2 );

		// When a group is deleted, remove its related "joined / created" activities.
		$loader->add_action( 'bndc_group_deleted', $this, 'on_group_deleted', 10, 1 );

		// Expose structured fields (inline phrase + image) to the feed.
		$loader->add_filter( 'bndc_activity_formatted', $this, 'format_stream_activity', 10, 2 );

		// Diagnostic: `wp bandhan-community activity-test` creates one of each
		// activity type for the current/first admin (bypassing the throttle).
		if ( defined( 'WP_CLI' ) && \WP_CLI ) {
			\WP_CLI::add_command( 'bandhan-community activity-test', [ $this, 'cli_test' ] );
		}
	}

	/**
	 * WP-CLI: generate one sample activity of each type to verify the pipeline.
	 *
	 * @param array<int,string>    $args
	 * @param array<string,string> $assoc_args
	 */
	public function cli_test( array $args, array $assoc_args ): void {
		$user_id = (int) ( $assoc_args['user'] ?? 0 );
		if ( ! $user_id ) {
			$admins  = get_users( [ 'role' => 'administrator', 'number' => 1, 'fields' => 'ID' ] );
			$user_id = $admins ? (int) $admins[0] : 1;
		}

		$samples = [
			'profile_photo' => __( 'updated their profile photo.', 'bandhan-community' ),
			'cover_photo'   => __( 'updated their cover photo.', 'bandhan-community' ),
			'group_join'    => __( 'joined a group.', 'bandhan-community' ),
			'group_create'  => __( 'created a new group.', 'bandhan-community' ),
			'friendship'    => __( 'made a new friend.', 'bandhan-community' ),
		];

		$count = 0;
		foreach ( $samples as $type => $content ) {
			$id = $this->feed->create_activity( [
				'user_id' => $user_id,
				'type'    => $type,
				'content' => $content,
				'privacy' => 'public',
			] );
			if ( $id ) {
				++$count;
			}
		}

		\WP_CLI::success( sprintf( 'Created %d test activities for user #%d.', $count, $user_id ) );
	}

	public function register_rest_routes(): void {}

	// -------------------------------------------------------------------------
	// Event handlers
	// -------------------------------------------------------------------------

	public function on_avatar_updated( int $user_id, int $attachment_id = 0 ): void {
		$img = $attachment_id ? (string) wp_get_attachment_image_url( $attachment_id, 'medium' ) : '';

		// Record the attachment id alongside the URL. The activity should keep
		// showing the photo uploaded on that day, so it needs a handle on that
		// specific attachment rather than a URL that may be regenerated, and a
		// way to tell "this image was deleted" from "this image moved".
		if ( $attachment_id ) {
			$img = (string) wp_json_encode( [
				'card'       => 'photo',
				'attachment' => $attachment_id,
				'url'        => $img,
			] );
		}

		$this->record( $user_id, 'profile_photo', __( 'updated their profile photo.', 'bandhan-community' ), $img );
	}

	public function on_cover_updated( int $user_id, int $attachment_id = 0 ): void {
		$img = $attachment_id ? (string) wp_get_attachment_image_url( $attachment_id, 'large' ) : '';
		$this->record( $user_id, 'cover_photo', __( 'updated their cover photo.', 'bandhan-community' ), $img );
	}

	public function on_joined_group( int $user_id, int $group_id ): void {
		$group = ( new GroupRepository() )->get_group( $group_id );
		// Private and hidden groups must not announce themselves (name, link,
		// cover) in the public stream: these items are stored as public posts.
		if ( ! $group || 'public' !== ( $group->visibility ?? 'public' ) ) {
			return;
		}
		$content = sprintf(
			/* translators: %s = group link */
			__( 'joined the group %s.', 'bandhan-community' ),
			$this->group_link( $group )
		);
		$this->record( $user_id, 'group_join', $content, $this->group_card( $group ), [ 'bndc_stream_group' => $group_id ] );
	}

	public function on_group_created( int $group_id, int $user_id ): void {
		$group = ( new GroupRepository() )->get_group( $group_id );
		// Private and hidden groups must not announce themselves (name, link,
		// cover) in the public stream: these items are stored as public posts.
		if ( ! $group || 'public' !== ( $group->visibility ?? 'public' ) ) {
			return;
		}
		$content = sprintf(
			/* translators: %s = group link */
			__( 'created a new group %s.', 'bandhan-community' ),
			$this->group_link( $group )
		);
		$this->record( $user_id, 'group_create', $content, $this->group_card( $group ), [ 'bndc_stream_group' => $group_id ] );
	}

	/**
	 * Build a JSON group card (name, url, cover, avatar) for stream display.
	 */
	private function group_card( object $group ): string {
		return (string) wp_json_encode( [
			'card'    => 'group',
			// Stored so the card can generate the same colour the groups
			// directory generates, which seeds covers from the id rather than
			// the name (two groups may share a name — ids 1 and 5 here both
			// being "WordPress Developers"). Rows written before this existed
			// are handled by card_group_id().
			'id'      => (int) $group->id,
			'name'    => (string) $group->name,
			'url'     => bndc_group_url( $group->slug ),
			'cover'   => (string) ( $group->cover_url ?? '' ),
			'avatar'  => (string) ( $group->avatar_url ?? '' ),
			'members' => (int) ( $group->member_count ?? 0 ),
		] );
	}

	/**
	 * Group id behind a stored card, for generating its colour.
	 *
	 * New cards carry the id outright. Cards written before that was stored
	 * only have the group URL, and those rows are the ones already sitting in
	 * people's feeds — leaving them out would have meant the fix appeared to
	 * do nothing until every group was joined again. So the slug is read back
	 * out of the URL and resolved once.
	 *
	 * Memoised per request rather than queried per activity: a page of
	 * activities usually references only one or two distinct groups, and
	 * without this a feed of twenty group joins would issue twenty queries.
	 *
	 * @param array<string,mixed> $card Decoded card payload.
	 * @return int Group id, or 0 when it cannot be resolved.
	 * @since 1.0.0
	 */
	private function card_group_id( array $card ): int {
		if ( ! empty( $card['id'] ) ) {
			return (int) $card['id'];
		}

		$path = wp_parse_url( (string) ( $card['url'] ?? '' ), PHP_URL_PATH );
		$slug = is_string( $path ) ? basename( untrailingslashit( $path ) ) : '';

		if ( '' === $slug ) {
			return 0;
		}

		static $resolved = [];

		if ( ! array_key_exists( $slug, $resolved ) ) {
			$group             = ( new GroupRepository() )->get_group_by_slug( $slug );
			$resolved[ $slug ] = $group ? (int) $group->id : 0;
		}

		return $resolved[ $slug ];
	}

	/**
	 * Soft-delete the stream activities tied to a group when it is deleted.
	 */
	public function on_group_deleted( int $group_id ): void {
		global $wpdb;
		$meta_table = $wpdb->prefix . 'bndc_activity_meta';

		$activity_ids = $wpdb->get_col( $wpdb->prepare(
			"SELECT activity_id FROM {$meta_table} WHERE meta_key = 'bndc_stream_group' AND meta_value = %s",
			(string) $group_id
		) ) ?: [];

		if ( empty( $activity_ids ) ) {
			return;
		}

		$activity_ids = array_map( 'intval', $activity_ids );
		$placeholders = implode( ',', array_fill( 0, count( $activity_ids ), '%d' ) );
		$activities   = $wpdb->prefix . 'bndc_activities';

		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$wpdb->query( $wpdb->prepare(
			"UPDATE {$activities} SET deleted_at = %s, status = 'deleted' WHERE id IN ({$placeholders})",
			current_time( 'mysql', true ),
			...$activity_ids
		) );

		// Clean up the meta rows.
		$wpdb->query( $wpdb->prepare(
			"DELETE FROM {$meta_table} WHERE meta_key = 'bndc_stream_group' AND meta_value = %s",
			(string) $group_id
		) );
	}

	/**
	 * Friend request accepted: $accepter became friends with $sender.
	 */
	public function on_friendship( int $accepter_id, int $sender_id ): void {
		$content = sprintf(
			/* translators: %s = member link */
			__( 'is now friends with %s.', 'bandhan-community' ),
			$this->member_link( $sender_id )
		);
		$this->record( $accepter_id, 'friendship', $content, $this->user_card( $sender_id ) );
	}

	/**
	 * Build a JSON user card (name, url, username) for stream display.
	 *
	 * Deliberately does NOT store an avatar URL. This card is written into the
	 * activity row once, when the friendship is recorded, and read back forever
	 * after — so a URL captured here is frozen. Rows written before avatars were
	 * generated locally still held Gravatar URLs, which rendered as the Gravatar
	 * logo or, when the request failed, as the browser painting the alt text
	 * across the card. A stored URL would also never follow a later avatar
	 * change. The id is enough; the URL is resolved on read instead.
	 */
	private function user_card( int $user_id ): string {
		$user = get_userdata( $user_id );
		if ( ! $user ) {
			return '';
		}
		return (string) wp_json_encode( [
			'card'     => 'user',
			'user_id'  => $user_id,
			'name'     => (string) $user->display_name,
			'username' => (string) $user->user_login,
			'url'      => bndc_member_url( $user->user_login ),
		] );
	}

	/**
	 * Does the attachment behind an image URL still exist?
	 *
	 * Legacy photo activities stored a sized URL such as `photo-300x300.jpg`.
	 * attachment_url_to_postid() only resolves the ORIGINAL file, so passing a
	 * sized URL straight in returns 0 and makes a perfectly good image look
	 * deleted. Try the URL as given, then again with the size suffix stripped.
	 */
	private static function attachment_exists( string $url ): bool {
		if ( '' === $url ) {
			return false;
		}

		if ( attachment_url_to_postid( $url ) ) {
			return true;
		}

		$original = (string) preg_replace( '/-\d+x\d+(\.[A-Za-z0-9]+)$/', '$1', $url );

		return $original !== $url && (bool) attachment_url_to_postid( $original );
	}

	/**
	 * Resolve a user card's avatar at read time.
	 *
	 * Old rows carry a stale `avatar` URL and no `user_id`, so fall back to the
	 * stored username to find the user. Either way the URL comes from the
	 * current avatar pipeline, which repairs existing activities without a
	 * migration. Returns '' when the user has since been deleted, and the
	 * template already handles an empty avatar.
	 *
	 * @param array<string,mixed> $card Decoded card payload.
	 */
	private function card_avatar( array $card ): string {
		$user_id = isset( $card['user_id'] ) ? (int) $card['user_id'] : 0;

		if ( ! $user_id && ! empty( $card['username'] ) ) {
			$user    = get_user_by( 'login', (string) $card['username'] );
			$user_id = $user ? (int) $user->ID : 0;
		}

		if ( ! $user_id ) {
			return '';
		}

		return (string) get_avatar_url( $user_id, [ 'size' => 96 ] );
	}

	// -------------------------------------------------------------------------
	// Recording
	// -------------------------------------------------------------------------

	/**
	 * Create an auto-activity, unless disabled or recently recorded.
	 *
	 * @param string              $image Optional image URL to display with the activity.
	 * @param array<string,scalar> $meta  Optional activity meta (e.g. group reference).
	 */
	private function record( int $user_id, string $type, string $content, string $image = '', array $meta = [] ): void {
		if ( $user_id <= 0 || '' === trim( $content ) ) {
			return;
		}

		// Stash the image URL alongside the phrase; the feed splits them apart.
		if ( '' !== $image ) {
			$content .= self::IMG_SEP . $image;
		}

		/**
		 * Filter whether auto-activities are recorded.
		 *
		 * @since 1.7.0
		 * @param bool   $enabled Whether to record (default true).
		 * @param string $type    The activity type.
		 * @param int    $user_id The acting user.
		 */
		if ( ! apply_filters( 'bndc_activity_stream_enabled', true, $type, $user_id ) ) {
			return;
		}

		// Throttle only the repetitive photo-update events (changing an avatar or
		// cover several times in a row). Distinct events like joining different
		// groups or making new friends are always recorded.
		if ( in_array( $type, [ 'profile_photo', 'cover_photo' ], true ) ) {
			$key = 'bndc_act_' . $type . '_' . $user_id;
			if ( get_transient( $key ) ) {
				return;
			}
			set_transient( $key, 1, (int) apply_filters( 'bndc_activity_stream_throttle', 2 * MINUTE_IN_SECONDS, $type ) );
		}

		$activity_id = $this->feed->create_activity( [
			'user_id' => $user_id,
			'type'    => $type,
			'content' => $content,
			'privacy' => 'public',
		] );

		/**
		 * Fires after the activity stream tried to record an activity.
		 *
		 * Hook here to log or debug (for example with your own logger).
		 *
		 * @param string   $type        Activity type.
		 * @param int      $user_id     Acting user ID.
		 * @param int|bool $activity_id New activity ID, or a falsy value if the insert failed.
		 */
		do_action( 'bndc_activity_stream_recorded', $type, $user_id, $activity_id );

		if ( $activity_id ) {
			// Persist any meta (e.g. the group this activity refers to) so the
			// activity can be cleaned up when the referenced object is deleted.
			if ( $meta ) {
				global $wpdb;
				$meta_table = $wpdb->prefix . 'bndc_activity_meta';
				foreach ( $meta as $meta_key => $meta_value ) {
					$wpdb->insert(
						$meta_table,
						[ 'activity_id' => (int) $activity_id, 'meta_key' => (string) $meta_key, 'meta_value' => (string) $meta_value ],
						[ '%d', '%s', '%s' ]
					);
				}
			}

			/**
			 * Fires after an auto-activity is recorded.
			 *
			 * @since 1.7.0
			 * @param int    $activity_id New activity ID.
			 * @param int    $user_id     The acting user.
			 * @param string $type        The activity type.
			 */
			do_action( 'bndc_activity_stream_recorded', (int) $activity_id, $user_id, $type );
		}
	}

	/**
	 * Split the stored phrase/image and flag stream activities for the feed.
	 *
	 * @param array<string,mixed> $data
	 * @return array<string,mixed>
	 */
	public function format_stream_activity( array $data, object $activity ): array {
		if ( ! in_array( (string) $activity->type, self::STREAM_TYPES, true ) ) {
			return $data;
		}

		$parts = explode( self::IMG_SEP, (string) $activity->content, 2 );

		$data['is_stream'] = true;
		$data['content']   = $parts[0]; // phrase (may contain a link)

		$payload = isset( $parts[1] ) ? trim( $parts[1] ) : '';

		if ( '' !== $payload && str_starts_with( $payload, '{' ) ) {
			// Structured card (e.g. a group with cover + avatar).
			$card = json_decode( $payload, true );
			if ( is_array( $card ) && 'photo' === ( $card['card'] ?? '' ) ) {
				// Resolve the attachment recorded that day, so the activity keeps
				// showing that photo rather than the user's current one. If the
				// attachment has since been deleted the image is unrecoverable,
				// so render no image instead of a broken frame.
				$attachment = isset( $card['attachment'] ) ? (int) $card['attachment'] : 0;
				$url        = $attachment ? wp_get_attachment_image_url( $attachment, 'medium' ) : false;

				$data['stream_image'] = $url ? esc_url( (string) $url ) : '';
			} elseif ( is_array( $card ) ) {
				$kind = isset( $card['card'] ) ? sanitize_key( $card['card'] ) : 'group';

				// A user card's avatar is resolved now rather than trusted from
				// the row, so it reflects the current avatar and repairs rows
				// written before avatars were generated locally. Group cards keep
				// their stored image, which is the group's own artwork.
				$avatar = 'user' === $kind
					? $this->card_avatar( $card )
					: ( isset( $card['avatar'] ) ? (string) $card['avatar'] : '' );

				$data['stream_card'] = [
					'kind'     => $kind,
					'name'     => isset( $card['name'] ) ? sanitize_text_field( $card['name'] ) : '',
					'url'      => isset( $card['url'] ) ? esc_url( $card['url'] ) : '',
					'cover'    => isset( $card['cover'] ) ? esc_url( $card['cover'] ) : '',
					'avatar'   => esc_url( $avatar ),
					'username' => isset( $card['username'] ) ? sanitize_text_field( $card['username'] ) : '',
					'members'  => isset( $card['members'] ) ? (int) $card['members'] : 0,
				];

				// Generated colours for a group with no artwork of its own, so
				// the card in the feed matches that group's tile in the
				// directory and its own page instead of showing the one shared
				// gradient every group used to get here. Computed server-side
				// rather than in the feed script because bndc_group_color() is
				// already the single definition of this mapping.
				if ( 'group' === $kind ) {
					$card_name  = $data['stream_card']['name'];
					$card_group = $this->card_group_id( $card );

					$data['stream_card']['color'] = bndc_group_color(
						$card_group > 0 ? $card_group : (string) $card_name
					);
					$data['stream_card']['avatar_color'] = bndc_group_color( (string) $card_name );
				}
			}
		} elseif ( '' !== $payload ) {
			$data['stream_image'] = esc_url( $payload );
		}

		// A photo activity must keep showing the photo from THAT day, not the
		// user's current one. Older rows stored a bare URL pointing at an
		// attachment the plugin later deleted; suppress those rather than render
		// a broken frame, since the image is genuinely unrecoverable.
		if ( 'profile_photo' === (string) $activity->type
			&& ! empty( $data['stream_image'] )
			&& ! str_starts_with( $payload, '{' )
			&& ! self::attachment_exists( (string) $data['stream_image'] ) ) {
			$data['stream_image'] = '';
		}

		return $data;
	}

	// -------------------------------------------------------------------------
	// Link helpers (safe HTML)
	// -------------------------------------------------------------------------

	private function group_link( object $group ): string {
		$url = bndc_group_url( $group->slug );
		return '<a href="' . esc_url( $url ) . '">' . esc_html( $group->name ) . '</a>';
	}

	private function member_link( int $user_id ): string {
		$user = get_userdata( $user_id );
		if ( ! $user ) {
			return esc_html__( 'someone', 'bandhan-community' );
		}
		$url = bndc_member_url( $user->user_login );
		return '<a href="' . esc_url( $url ) . '">' . esc_html( $user->display_name ) . '</a>';
	}
}
