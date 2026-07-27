<?php
/**
 * Template: Community Feed
 *
 * Override this template by copying it to:
 *   {your-theme}/buddycommunity/feed/feed.php
 *
 * @package BuddyCommunity
 * @var array $atts Shortcode attributes.
 */

if ( ! defined( 'ABSPATH' ) ) exit;

$current_user_id = bc_current_user_id();
$nonce           = wp_create_nonce( 'wp_rest' );
?>
<div id="bc-feed-app"
	class="bc-feed-container"
	data-user-id="<?php echo esc_attr( $current_user_id ); ?>"
	data-nonce="<?php echo esc_attr( $nonce ); ?>"
	data-rest-url="<?php echo esc_url( rest_url( BC_REST_NS ) ); ?>"
	x-data="bcFeed()"
	x-init="init()">

	<?php
	/**
	 * Fires before the feed composer.
	 *
	 * @since 1.0.0
	 * @param int $user_id Current user ID.
	 */
	do_action( 'bc_before_feed', $current_user_id, 'global' );
	?>

	<?php if ( is_user_logged_in() ) : ?>
	<!-- Post Composer -->
	<div class="bc-composer bc-card">
		<?php do_action( 'bc_composer_before_content', 'feed' ); ?>

		<div class="bc-composer__header">
			<?php bc_avatar( $current_user_id, 40, 'bc-composer__avatar' ); ?>
			<textarea
				class="bc-composer__input"
				x-model="newPostContent"
				x-on:focus="composerExpanded = true"
				placeholder="<?php esc_attr_e( "What's on your mind?", 'buddycommunity' ); ?>"
				rows="1"
				maxlength="<?php echo esc_attr( get_option( 'bc_max_post_length', 5000 ) ); ?>"></textarea>
		</div>

		<div class="bc-composer__toolbar" x-show="composerExpanded" x-transition>
			<?php do_action( 'bc_composer_toolbar_buttons', 'feed' ); ?>

			<div class="bc-composer__actions">
				<select x-model="newPostPrivacy" class="bc-select bc-select--sm" aria-label="<?php esc_attr_e( 'Post privacy', 'buddycommunity' ); ?>">
					<option value="public"><?php esc_html_e( 'Public', 'buddycommunity' ); ?></option>
					<option value="friends"><?php esc_html_e( 'Friends only', 'buddycommunity' ); ?></option>
					<option value="private"><?php esc_html_e( 'Only me', 'buddycommunity' ); ?></option>
				</select>

				<span class="bc-char-count" :class="{ 'bc-char-count--warn': newPostContent.length > maxLength * 0.9 }">
					<span x-text="newPostContent.length"></span> / <span x-text="maxLength"></span>
				</span>

				<button
					class="bc-btn bc-btn--primary bc-btn--sm"
					:disabled="! newPostContent.trim() || posting"
					x-on:click="submitPost()"
					:class="{ 'bc-btn--loading': posting }">
					<span x-show="! posting"><?php esc_html_e( 'Post', 'buddycommunity' ); ?></span>
					<span x-show="posting"><?php esc_html_e( 'Posting…', 'buddycommunity' ); ?></span>
				</button>
			</div>
		</div>

		<?php do_action( 'bc_composer_after_content', 'feed' ); ?>
	</div>
	<?php endif; ?>

	<!-- Feed items -->
	<div class="bc-feed" role="feed" aria-label="<?php esc_attr_e( 'Community feed', 'buddycommunity' ); ?>">

		<!-- Skeleton loaders while loading -->
		<template x-if="loading && activities.length === 0">
			<div>
				<?php for ( $i = 0; $i < 3; $i++ ) : ?>
				<div class="bc-card bc-skeleton-card" aria-hidden="true">
					<div class="bc-skeleton bc-skeleton__avatar"></div>
					<div class="bc-skeleton__body">
						<div class="bc-skeleton bc-skeleton__line bc-skeleton__line--title"></div>
						<div class="bc-skeleton bc-skeleton__line"></div>
						<div class="bc-skeleton bc-skeleton__line bc-skeleton__line--short"></div>
					</div>
				</div>
				<?php endfor; ?>
			</div>
		</template>

		<!-- Activity items -->
		<template x-for="activity in activities" :key="activity.id">
			<article class="bc-card bc-activity-item" :data-id="activity.id">

				<?php do_action( 'bc_before_activity_item', null ); ?>

				<!-- Header -->
				<div class="bc-activity-item__header">
					<img
						:src="activity.author_avatar"
						:alt="activity.author_name"
						class="bc-avatar bc-avatar--md"
						loading="lazy"
						width="40"
						height="40">
					<div class="bc-activity-item__meta">
						<a :href="'/members/' + activity.author_name" class="bc-activity-item__author" x-text="activity.author_name"></a>
						<span class="bc-activity-item__time" x-text="timeAgo(activity.created_at)"></span>
					</div>
					<div class="bc-activity-item__menu">
						<button class="bc-btn bc-btn--ghost bc-btn--icon" :aria-label="'<?php esc_attr_e( 'Options', 'buddycommunity' ); ?>'"  x-on:click="toggleMenu(activity.id)">
							<span class="bc-icon bc-icon--dots"></span>
						</button>
					</div>
				</div>

				<!-- Content -->
				<div class="bc-activity-item__content" x-html="activity.content"></div>

				<!-- Reaction bar -->
				<div class="bc-activity-item__reactions">
					<span class="bc-reaction-count" x-show="activity.reaction_count > 0">
						<span class="bc-icon bc-icon--heart"></span>
						<span x-text="activity.reaction_count"></span>
					</span>
					<span class="bc-comment-count" x-show="activity.comment_count > 0">
						<span x-text="activity.comment_count"></span>
						<?php esc_html_e( 'comments', 'buddycommunity' ); ?>
					</span>
				</div>

				<!-- Action buttons -->
				<div class="bc-activity-item__actions">
					<?php do_action( 'bc_activity_item_actions', null ); ?>

					<button
						class="bc-btn bc-btn--ghost"
						:class="{ 'bc-btn--reacted': activity.user_reacted }"
						x-on:click="toggleReaction(activity)"
						:aria-pressed="activity.user_reacted">
						<span class="bc-icon bc-icon--heart" aria-hidden="true"></span>
						<?php esc_html_e( 'Like', 'buddycommunity' ); ?>
					</button>

					<button
						class="bc-btn bc-btn--ghost"
						x-on:click="activity.showComments = ! activity.showComments"
						:aria-expanded="activity.showComments">
						<span class="bc-icon bc-icon--comment" aria-hidden="true"></span>
						<?php esc_html_e( 'Comment', 'buddycommunity' ); ?>
					</button>
				</div>

				<!-- Comments section -->
				<div class="bc-comments" x-show="activity.showComments" x-transition>
					<div class="bc-comments__list">
						<template x-for="comment in (activity.comments || [])" :key="comment.id">
							<div class="bc-comment">
								<img :src="comment.author_avatar" :alt="comment.author_name" class="bc-avatar bc-avatar--sm" loading="lazy" width="32" height="32">
								<div class="bc-comment__bubble">
									<span class="bc-comment__author" x-text="comment.author_name"></span>
									<p class="bc-comment__text" x-text="comment.content"></p>
								</div>
							</div>
						</template>
					</div>

					<?php if ( is_user_logged_in() ) : ?>
					<div class="bc-comment-composer">
						<?php bc_avatar( $current_user_id, 32, 'bc-avatar--sm' ); ?>
						<input
							type="text"
							class="bc-input"
							x-model="activity.newComment"
							placeholder="<?php esc_attr_e( 'Write a comment…', 'buddycommunity' ); ?>"
							x-on:keydown.enter="submitComment(activity)">
					</div>
					<?php endif; ?>
				</div>

				<?php do_action( 'bc_after_activity_item', null ); ?>

			</article>
		</template>

		<!-- Empty state -->
		<template x-if="! loading && activities.length === 0">
			<div class="bc-empty-state">
				<svg width="80" height="80" viewBox="0 0 80 80" fill="none" aria-hidden="true">
					<circle cx="40" cy="40" r="38" stroke="var(--bc-border)" stroke-width="2"/>
					<path d="M24 32h32M24 40h24M24 48h16" stroke="var(--bc-primary)" stroke-width="2.5" stroke-linecap="round"/>
				</svg>
				<h3><?php esc_html_e( 'Nothing here yet', 'buddycommunity' ); ?></h3>
				<p><?php esc_html_e( 'Be the first to post something!', 'buddycommunity' ); ?></p>
			</div>
		</template>

		<!-- Load more -->
		<div class="bc-load-more" x-intersect="loadMore()" x-show="nextCursor && ! loading"></div>

		<!-- Loading indicator -->
		<div class="bc-feed__loading" x-show="loading && activities.length > 0" aria-live="polite">
			<div class="bc-spinner" role="status"><span class="screen-reader-text"><?php esc_html_e( 'Loading more posts…', 'buddycommunity' ); ?></span></div>
		</div>
	</div>

	<?php do_action( 'bc_after_feed', $current_user_id, 'global' ); ?>
</div>

<script>
function bcFeed() {
	return {
		activities:      [],
		loading:         false,
		nextCursor:      0,
		newPostContent:  '',
		newPostPrivacy:  'public',
		composerExpanded:false,
		posting:         false,
		maxLength:       <?php echo (int) get_option( 'bc_max_post_length', 5000 ); ?>,
		restUrl:         '<?php echo esc_url( rest_url( BC_REST_NS ) ); ?>',
		nonce:           '<?php echo esc_js( wp_create_nonce( 'wp_rest' ) ); ?>',

		async init() {
			await this.loadFeed();
		},

		async loadFeed( append = false ) {
			if ( this.loading ) return;
			this.loading = true;
			try {
				const params = new URLSearchParams({ per_page: 20 });
				if ( this.nextCursor ) params.append( 'cursor', this.nextCursor );

				const res  = await fetch( bcRest( this.restUrl, `/feed`, `${params}` ), { headers: { 'X-WP-Nonce': this.nonce } } );
				const json = await res.json();

				if ( json.success ) {
					this.activities  = append ? [ ...this.activities, ...json.data ] : json.data;
					this.nextCursor  = json.meta?.next_cursor ?? null;
				}
			} catch (e) {
				console.error( 'BuddyCommunity feed error:', e );
			} finally {
				this.loading = false;
			}
		},

		async loadMore() {
			if ( this.nextCursor ) await this.loadFeed( true );
		},

		async submitPost() {
			if ( ! this.newPostContent.trim() || this.posting ) return;
			this.posting = true;
			try {
				const res  = await fetch( `${this.restUrl}/feed`, {
					method:  'POST',
					headers: { 'Content-Type': 'application/json', 'X-WP-Nonce': this.nonce },
					body:    JSON.stringify({ content: this.newPostContent, privacy: this.newPostPrivacy }),
				} );
				const json = await res.json();
				if ( json.success ) {
					this.activities.unshift( json.data );
					this.newPostContent   = '';
					this.composerExpanded = false;
				}
			} finally {
				this.posting = false;
			}
		},

		async toggleReaction( activity ) {
			const res  = await fetch( `${this.restUrl}/reactions`, {
				method:  activity.user_reacted ? 'DELETE' : 'POST',
				headers: { 'Content-Type': 'application/json', 'X-WP-Nonce': this.nonce },
				body:    JSON.stringify({ object_type: 'activity', object_id: activity.id, reaction: 'like' }),
			} );
			if ( (await res.json()).success ) {
				activity.user_reacted    = ! activity.user_reacted;
				activity.reaction_count += activity.user_reacted ? 1 : -1;
			}
		},

		async submitComment( activity ) {
			if ( ! activity.newComment?.trim() ) return;
			// Placeholder — comment endpoint in next iteration.
			activity.newComment = '';
		},

		toggleMenu( activityId ) {
			// Dropdown menu logic handled via Alpine.js Collapse plugin.
		},

		timeAgo( dateStr ) {
			const diff = Math.floor( ( Date.now() - new Date(dateStr) ) / 1000 );
			if ( diff < 60 ) return '<?php esc_html_e( 'Just now', 'buddycommunity' ); ?>';
			if ( diff < 3600 ) return Math.floor(diff/60) + '<?php esc_html_e( 'm ago', 'buddycommunity' ); ?>';
			if ( diff < 86400 ) return Math.floor(diff/3600) + '<?php esc_html_e( 'h ago', 'buddycommunity' ); ?>';
			return Math.floor(diff/86400) + '<?php esc_html_e( 'd ago', 'buddycommunity' ); ?>';
		},
	};
}
</script>
