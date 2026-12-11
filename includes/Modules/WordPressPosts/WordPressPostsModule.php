<?php
/**
 * WordPress Posts Module — surfaces native WP posts (post_type = 'post') in
 * the Activity feed, kept in sync with the post's publish/edit/delete
 * lifecycle.
 *
 * Modeled directly on ActivityStreamModule: auto-creates a feed activity
 * from a system event (rather than the composer), links back to the source
 * object via bndc_activity_meta, cleans up when the source object is gone,
 * and reuses its is_stream / stream_card rendering system
 * (bndc_activity_formatted filter) instead of raw HTML in content. That's
 * what makes the phrase render inline next to the author's name (e.g.
 * "admin published a new post.") rather than on its own line, and keeps
 * the post card visually consistent with the group/friend cards next to it
 * in the feed. Doing this required adding a 'post' stream_card kind to
 * feed.php and profile.php (both already had a 'user' and a 'group' kind).
 *
 * Only post_type 'post' is synced by default (filterable via
 * bndc_wp_post_sync_post_types). Password-protected and private posts are
 * never synced. The whole feature can be disabled with the
 * bndc_wp_post_activity_enabled filter, matching ActivityStreamModule's
 * bndc_activity_stream_enabled convention — no settings-page UI, since that
 * class of auto-activity feature has none elsewhere in this codebase either.
 *
 * @package BandhanCommunity\Modules\WordPressPosts
 */

declare( strict_types=1 );

namespace BandhanCommunity\Modules\WordPressPosts;

defined( 'ABSPATH' ) || exit;

use BandhanCommunity\Core\Loader;
use BandhanCommunity\Core\Module;
use BandhanCommunity\Core\Plugin;
use BandhanCommunity\Modules\Feed\FeedRepository;

class WordPressPostsModule implements Module {

	/** Activity type used for WP-post announcement activities. */
	private const TYPE = 'wp_post';

	/** bndc_activity_meta key linking an activity back to its WP post ID. */
	private const META_KEY = 'bndc_wp_post_id';

	private FeedRepository $feed;

	public function __construct( private readonly Plugin $plugin ) {
		$this->feed = new FeedRepository();
	}

	public function get_id(): string {
		return 'wp_posts_activity';
	}

	public function register( Loader $loader ): void {
		// Fires on every post save (including Gutenberg/REST, bulk edit, quick
		// edit) with both the old and new status, so we can tell "moving into
		// publish" apart from "already published, edited" apart from "moving
		// out of publish" in one place.
		$loader->add_action( 'transition_post_status', $this, 'on_status_transition', 10, 3 );

		// Permanent deletion (emptied trash, or a force-deleted REST request).
		// The post is gone for good here, unlike an unpublish/trash, which we
		// treat as reversible (see remove_activity()).
		$loader->add_action( 'before_delete_post', $this, 'on_before_delete_post', 10, 1 );

		// Expose is_stream + stream_card fields to the feed, same mechanism
		// ActivityStreamModule uses for its own group/friend cards.
		$loader->add_filter( 'bndc_activity_formatted', $this, 'format_wp_post_activity', 10, 2 );
	}

	public function register_rest_routes(): void {}

	// -------------------------------------------------------------------------
	// Post lifecycle
	// -------------------------------------------------------------------------

	public function on_status_transition( string $new_status, string $old_status, \WP_Post $post ): void {
		if ( ! $this->is_syncable_post( $post ) ) {
			return;
		}

		if ( 'publish' === $new_status ) {
			// Covers three cases in one place: brand-new publish, a normal
			// edit-and-update while already published, and a republish after
			// being unpublished/trashed (restores the same activity instead
			// of creating a duplicate).
			$this->upsert_activity( $post );
			return;
		}

		if ( 'publish' === $old_status ) {
			// Unpublished, moved to draft/pending, or trashed. Removed from
			// the feed, but the meta link is kept so a later republish
			// restores this same activity rather than creating a new one.
			$this->remove_activity( (int) $post->ID );
		}
	}

	/**
	 * Permanent deletion — the post is gone for good, so unlike a normal
	 * unpublish we also drop the meta link (there's nothing to restore to).
	 */
	public function on_before_delete_post( int $post_id ): void {
		$activity_id = $this->find_activity_id_for_post( $post_id );
		if ( ! $activity_id ) {
			return;
		}

		$this->feed->delete_activity( $activity_id );
		$this->unlink_activity_meta( $post_id );

		/**
		 * Fires after a WP-post activity is removed because its source post
		 * was permanently deleted.
		 *
		 * @since 1.14.0
		 * @param int $activity_id The removed activity's ID.
		 * @param int $post_id     The deleted post's ID.
		 */
		do_action( 'bndc_wp_post_activity_deleted', $activity_id, $post_id );
	}

	/**
	 * Whether a post should participate in feed syncing at all.
	 */
	private function is_syncable_post( \WP_Post $post ): bool {
		if ( wp_is_post_revision( $post ) || wp_is_post_autosave( $post ) ) {
			return false;
		}

		/**
		 * Filter which post types are synced to the Activity feed.
		 *
		 * @since 1.14.0
		 * @param string[] $post_types Allowed post types. Default ['post'].
		 */
		$allowed_types = (array) apply_filters( 'bndc_wp_post_sync_post_types', [ 'post' ] );
		if ( ! in_array( $post->post_type, $allowed_types, true ) ) {
			return false;
		}

		// Password-protected posts are, by definition, not meant for a public
		// audience — never announce them in a public social feed.
		if ( '' !== (string) $post->post_password ) {
			return false;
		}

		$author_id = (int) $post->post_author;
		if ( $author_id <= 0 ) {
			return false;
		}

		// Settings → Feed → "WordPress posts in feed" (bndc_wp_post_activity_enabled
		// option) is the on/off switch most admins will actually use; the filter
		// below still lets a developer override it in code regardless of the
		// stored option.
		$enabled_by_default = (bool) get_option( 'bndc_wp_post_activity_enabled', true );

		/**
		 * Filter whether WP-post activity syncing is enabled at all.
		 *
		 * @since 1.14.0
		 * @param bool     $enabled Whether to sync (default: the Settings → Feed
		 *                          toggle's value, itself defaulting to true).
		 * @param \WP_Post $post    The post being considered.
		 */
		return (bool) apply_filters( 'bndc_wp_post_activity_enabled', $enabled_by_default, $post );
	}

	/**
	 * Create the announcement activity, or refresh/restore an existing one
	 * linked to the same post.
	 */
	private function upsert_activity( \WP_Post $post ): void {
		$content     = $this->build_phrase( $post );
		$activity_id = $this->find_activity_id_for_post( (int) $post->ID );

		if ( $activity_id ) {
			global $wpdb;
			$activities = $wpdb->prefix . 'bndc_activities';
			// Raw query (matching ActivityStreamModule's own convention for
			// bulk/edge-case updates) so `deleted_at` can be explicitly reset
			// to NULL — $wpdb->update() does not reliably support that via
			// its $data array.
			// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			$wpdb->query( $wpdb->prepare(
				"UPDATE {$activities} SET content = %s, status = 'published', deleted_at = NULL WHERE id = %d",
				$content,
				$activity_id
			) );

			do_action( 'bndc_wp_post_activity_updated', $activity_id, (int) $post->ID );
			return;
		}

		$new_id = $this->feed->create_activity( [
			'user_id' => (int) $post->post_author,
			'type'    => self::TYPE,
			'content' => $content,
			'privacy' => 'public',
		] );

		if ( $new_id ) {
			bndc_set_activity_meta( (int) $new_id, self::META_KEY, (string) $post->ID );

			/**
			 * Fires after a new WP-post activity is created.
			 *
			 * @since 1.14.0
			 * @param int $activity_id New activity ID.
			 * @param int $post_id    The WP post ID.
			 * @param int $author_id  The post author's user ID.
			 */
			do_action( 'bndc_wp_post_activity_created', (int) $new_id, (int) $post->ID, (int) $post->post_author );
		}
	}

	/**
	 * Soft-delete the activity linked to a post (unpublish/trash). The meta
	 * link is intentionally left in place so a later republish restores this
	 * same activity instead of creating a duplicate.
	 */
	private function remove_activity( int $post_id ): void {
		$activity_id = $this->find_activity_id_for_post( $post_id );
		if ( ! $activity_id ) {
			return;
		}

		$this->feed->delete_activity( $activity_id );
		do_action( 'bndc_wp_post_activity_removed', $activity_id, $post_id );
	}

	/**
	 * Build the announcement phrase. Deliberately does NOT repeat the post
	 * title — format_wp_post_activity() renders the title (plus
	 * image/excerpt/link) in the stream_card right below this phrase, so
	 * embedding it here too would just duplicate it on screen. $post is
	 * unused for now but kept in the signature in case a future phrase
	 * variant needs it (e.g. distinguishing post formats).
	 */
	private function build_phrase( \WP_Post $post ): string {
		return __( 'published a new post.', 'bandhan-community' );
	}

	// -------------------------------------------------------------------------
	// Linking helpers
	// -------------------------------------------------------------------------

	/**
	 * Reverse-lookup: given a WP post ID, find the linked activity (if any).
	 * Mirrors ActivityStreamModule's own bndc_activity_meta reverse lookups.
	 */
	private function find_activity_id_for_post( int $post_id ): int {
		global $wpdb;
		$meta_table = $wpdb->prefix . 'bndc_activity_meta';

		$activity_id = $wpdb->get_var( $wpdb->prepare(
			"SELECT activity_id FROM {$meta_table} WHERE meta_key = %s AND meta_value = %s LIMIT 1",
			self::META_KEY,
			(string) $post_id
		) );

		return $activity_id ? (int) $activity_id : 0;
	}

	private function unlink_activity_meta( int $post_id ): void {
		global $wpdb;
		$meta_table = $wpdb->prefix . 'bndc_activity_meta';
		$wpdb->delete(
			$meta_table,
			[ 'meta_key' => self::META_KEY, 'meta_value' => (string) $post_id ],
			[ '%s', '%s' ]
		);
	}

	// -------------------------------------------------------------------------
	// Feed card rendering
	// -------------------------------------------------------------------------

	/**
	 * Expose is_stream + a 'post' stream_card so the feed renders the phrase
	 * inline next to the author's name (same as "joined the group X") with a
	 * dedicated card underneath, instead of raw HTML inside a block-level
	 * content div. Mirrors ActivityStreamModule::format_stream_activity().
	 *
	 * Reads the post fresh on every call, so title/excerpt/thumbnail edits
	 * are always reflected without needing to re-run upsert_activity().
	 *
	 * @param array<string,mixed> $data
	 * @return array<string,mixed>
	 */
	public function format_wp_post_activity( array $data, object $activity ): array {
		if ( self::TYPE !== (string) $activity->type ) {
			return $data;
		}

		$post_id = (int) bndc_get_activity_meta( (int) $activity->id, self::META_KEY );
		if ( $post_id <= 0 ) {
			return $data;
		}

		$post = get_post( $post_id );
		if ( ! $post || 'publish' !== $post->post_status ) {
			return $data;
		}

		// Built manually rather than via get_the_excerpt() — this filter can
		// run while rendering a feed page that has nothing to do with this
		// post, so we avoid depending on global $post / the main loop.
		$raw_excerpt = '' !== $post->post_excerpt ? $post->post_excerpt : $post->post_content;
		$excerpt     = wp_trim_words( wp_strip_all_tags( strip_shortcodes( $raw_excerpt ) ), 24 );

		$data['is_stream']   = true;
		$data['stream_card'] = [
			'kind'    => 'post',
			'name'    => get_the_title( $post ),
			'url'     => (string) get_permalink( $post ),
			'cover'   => (string) ( get_the_post_thumbnail_url( $post, 'medium' ) ?: '' ),
			'excerpt' => $excerpt,
		];

		return $data;
	}
}
