<?php
/**
 * WordPress Posts Module — surfaces native WP posts (post_type = 'post') in
 * the Activity feed, kept in sync with the post's publish/edit/delete
 * lifecycle.
 *
 * Modeled directly on two existing patterns in this codebase:
 *   - ActivityStreamModule: auto-creates a feed activity from a system event
 *     (rather than the composer), links back to the source object via
 *     bc_activity_meta, and cleans up when the source object is gone.
 *   - EventsModule::inject_event_card(): renders a server-side HTML card
 *     into the activity's content via the bc_activity_content filter, so no
 *     frontend/template changes are needed — the feed already treats
 *     activity.content as pre-rendered HTML.
 *
 * Only post_type 'post' is synced by default (filterable via
 * bc_wp_post_sync_post_types). Password-protected and private posts are
 * never synced. The whole feature can be disabled with the
 * bc_wp_post_activity_enabled filter, matching ActivityStreamModule's
 * bc_activity_stream_enabled convention — no settings-page UI, since that
 * class of auto-activity feature has none elsewhere in this codebase either.
 *
 * @package BuddyCommunity\Modules\WordPressPosts
 */

declare( strict_types=1 );

namespace BuddyCommunity\Modules\WordPressPosts;

use BuddyCommunity\Core\Loader;
use BuddyCommunity\Core\Module;
use BuddyCommunity\Core\Plugin;
use BuddyCommunity\Modules\Feed\FeedRepository;

class WordPressPostsModule implements Module {

	/** Activity type used for WP-post announcement activities. */
	private const TYPE = 'wp_post';

	/** bc_activity_meta key linking an activity back to its WP post ID. */
	private const META_KEY = 'bc_wp_post_id';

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

		// Inject the post card into the announcement activity's content.
		$loader->add_filter( 'bc_activity_content', $this, 'inject_post_card', 10, 3 );

		// Inline CSS for the card, scoped to this feature (same pattern as
		// EventsModule::print_feed_card_css()).
		$loader->add_action( 'wp_head', $this, 'print_feed_card_css', 20 );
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
		do_action( 'bc_wp_post_activity_deleted', $activity_id, $post_id );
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
		$allowed_types = (array) apply_filters( 'bc_wp_post_sync_post_types', [ 'post' ] );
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

		// Settings → Feed → "WordPress posts in feed" (bc_wp_post_activity_enabled
		// option) is the on/off switch most admins will actually use; the filter
		// below still lets a developer override it in code regardless of the
		// stored option.
		$enabled_by_default = (bool) get_option( 'bc_wp_post_activity_enabled', true );

		/**
		 * Filter whether WP-post activity syncing is enabled at all.
		 *
		 * @since 1.14.0
		 * @param bool     $enabled Whether to sync (default: the Settings → Feed
		 *                          toggle's value, itself defaulting to true).
		 * @param \WP_Post $post    The post being considered.
		 */
		return (bool) apply_filters( 'bc_wp_post_activity_enabled', $enabled_by_default, $post );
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
			$activities = $wpdb->prefix . 'bc_activities';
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

			do_action( 'bc_wp_post_activity_updated', $activity_id, (int) $post->ID );
			return;
		}

		$new_id = $this->feed->create_activity( [
			'user_id' => (int) $post->post_author,
			'type'    => self::TYPE,
			'content' => $content,
			'privacy' => 'public',
		] );

		if ( $new_id ) {
			bc_set_activity_meta( (int) $new_id, self::META_KEY, (string) $post->ID );

			/**
			 * Fires after a new WP-post activity is created.
			 *
			 * @since 1.14.0
			 * @param int $activity_id New activity ID.
			 * @param int $post_id    The WP post ID.
			 * @param int $author_id  The post author's user ID.
			 */
			do_action( 'bc_wp_post_activity_created', (int) $new_id, (int) $post->ID, (int) $post->post_author );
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
		do_action( 'bc_wp_post_activity_removed', $activity_id, $post_id );
	}

	/**
	 * Build the announcement phrase. The title is embedded at creation/update
	 * time; the injected card (inject_post_card()) re-reads the live post on
	 * every render, so it stays correct even between edits that don't call
	 * upsert_activity() again.
	 */
	private function build_phrase( \WP_Post $post ): string {
		$title = get_the_title( $post );
		if ( '' === $title ) {
			$title = __( '(untitled)', 'buddycommunity' );
		}

		return sprintf(
			/* translators: %s: linked post title */
			__( 'published a new post: %s', 'buddycommunity' ),
			'<a href="' . esc_url( (string) get_permalink( $post ) ) . '">' . esc_html( $title ) . '</a>'
		);
	}

	// -------------------------------------------------------------------------
	// Linking helpers
	// -------------------------------------------------------------------------

	/**
	 * Reverse-lookup: given a WP post ID, find the linked activity (if any).
	 * Mirrors ActivityStreamModule's own bc_activity_meta reverse lookups.
	 */
	private function find_activity_id_for_post( int $post_id ): int {
		global $wpdb;
		$meta_table = $wpdb->prefix . 'bc_activity_meta';

		$activity_id = $wpdb->get_var( $wpdb->prepare(
			"SELECT activity_id FROM {$meta_table} WHERE meta_key = %s AND meta_value = %s LIMIT 1",
			self::META_KEY,
			(string) $post_id
		) );

		return $activity_id ? (int) $activity_id : 0;
	}

	private function unlink_activity_meta( int $post_id ): void {
		global $wpdb;
		$meta_table = $wpdb->prefix . 'bc_activity_meta';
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
	 * Append a compact post card (cover image, title, excerpt) to the
	 * announcement activity's content. Reads the post fresh on every call, so
	 * title/excerpt/thumbnail edits are always reflected without needing to
	 * re-run upsert_activity().
	 */
	public function inject_post_card( string $content, int $activity_id, int $user_id ): string {
		global $wpdb;
		$meta_table = $wpdb->prefix . 'bc_activity_meta';

		$post_id = (int) $wpdb->get_var( $wpdb->prepare(
			"SELECT meta_value FROM {$meta_table} WHERE activity_id = %d AND meta_key = %s LIMIT 1",
			$activity_id,
			self::META_KEY
		) );

		if ( $post_id <= 0 ) {
			return $content;
		}

		$post = get_post( $post_id );
		if ( ! $post || 'publish' !== $post->post_status ) {
			return $content;
		}

		$url = (string) get_permalink( $post );

		$cover      = '';
		$thumb_url  = get_the_post_thumbnail_url( $post, 'medium' );
		if ( $thumb_url ) {
			$cover = sprintf(
				'<div class="bc-post-card__cover" style="background-image:url(%s)"></div>',
				esc_url( $thumb_url )
			);
		}

		// Built manually rather than via get_the_excerpt() — this filter can
		// run while rendering a feed page that has nothing to do with this
		// post, so we avoid depending on global $post / the main loop.
		$raw_excerpt = '' !== $post->post_excerpt ? $post->post_excerpt : $post->post_content;
		$excerpt     = wp_trim_words( wp_strip_all_tags( strip_shortcodes( $raw_excerpt ) ), 24 );

		$card = sprintf(
			'<a class="bc-post-card" href="%s">%s<div class="bc-post-card__body"><span class="bc-post-card__badge">%s %s</span><span class="bc-post-card__title">%s</span>%s</div></a>',
			esc_url( $url ),
			$cover,
			bc_icon_html( 'pencil', '', 12 ),
			esc_html__( 'Blog Post', 'buddycommunity' ),
			esc_html( get_the_title( $post ) ),
			$excerpt ? '<span class="bc-post-card__excerpt">' . esc_html( $excerpt ) . '</span>' : ''
		);

		return $content . $card;
	}

	/**
	 * Inline styles for the feed card (rendered inside an activity, which can
	 * appear on any page that shows the feed) — same approach as
	 * EventsModule::print_feed_card_css().
	 */
	public function print_feed_card_css(): void {
		echo '<style id="bc-post-card-css">'
			. '.bc-post-card{display:flex;gap:12px;text-decoration:none;border:1px solid var(--bc-border,#e5e7eb);border-radius:var(--bc-radius-md,12px);overflow:hidden;margin-top:10px;background:var(--bc-surface,#fff);transition:border-color .12s ease}'
			. '.bc-post-card:hover{border-color:var(--bc-primary,#2563eb)}'
			. '.bc-post-card__cover{flex:0 0 96px;background-size:cover;background-position:center;background-color:var(--bc-surface-alt,#f3f4f6)}'
			. '.bc-post-card__body{display:flex;flex-direction:column;gap:3px;padding:10px 12px;min-width:0}'
			. '.bc-post-card__badge{display:flex;align-items:center;gap:4px;font-size:10px;font-weight:700;text-transform:uppercase;letter-spacing:.04em;color:var(--bc-primary,#2563eb)}'
			. '.bc-post-card__title{font-weight:700;color:var(--bc-text,#111)}'
			. '.bc-post-card__excerpt{font-size:.78rem;color:var(--bc-text-muted,#6b7280);overflow:hidden;text-overflow:ellipsis;display:-webkit-box;-webkit-line-clamp:2;-webkit-box-orient:vertical}'
			. '</style>';
	}
}
