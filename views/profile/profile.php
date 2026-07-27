<?php
/**
 * Template: User Profile Page
 *
 * Override: {theme}/buddycommunity/profile/profile.php
 *
 * @package BuddyCommunity
 * @var array $atts Shortcode attributes.
 */

if ( ! defined( 'ABSPATH' ) ) exit;

// Resolve profile user from URL or shortcode attr.
$bc_username  = get_query_var( 'bc_member' );
$bc_profile_tab = sanitize_key( get_query_var( 'bc_profile_tab', 'posts' ) );

if ( $bc_username ) {
	$bc_profile_user = get_user_by( 'login', $bc_username );
} elseif ( ! empty( $atts['user_id'] ) ) {
	$bc_profile_user = get_userdata( (int) $atts['user_id'] );
} else {
	$bc_profile_user = wp_get_current_user();
}

if ( ! $bc_profile_user || ! $bc_profile_user->exists() ) {
	echo '<div class="bc-wrap"><div class="bc-empty-state">';
	echo '<div class="bc-empty-state__icon">👤</div>';
	echo '<h3>' . esc_html__( 'User not found', 'buddycommunity' ) . '</h3>';
	echo '<p>' . esc_html__( 'This profile does not exist or has been removed.', 'buddycommunity' ) . '</p>';
	echo '</div></div>';
	return;
}

$bc_uid          = $bc_profile_user->ID;
$bc_current_uid  = bc_current_user_id();
$bc_is_own       = $bc_uid === $bc_current_uid;
$bc_bio          = (string) get_user_meta( $bc_uid, 'bc_bio', true );
$bc_avatar_url   = get_avatar_url( $bc_uid, [ 'size' => 120 ] );
$bc_cover_url    = (string) get_user_meta( $bc_uid, 'bc_cover_url', true );

// Stats (populated via REST on page load).
$bc_rest_url = esc_url( rest_url( BC_REST_NS ) );
$bc_nonce    = wp_create_nonce( 'wp_rest' );

/**
 * Filter profile tabs shown.
 *
 * @since 1.0.0
 * @param array $tabs    ['slug' => 'Label'] map.
 * @param int   $user_id Profile user ID.
 */
$bc_tabs = apply_filters( 'bc_profile_tabs', [
	'posts'   => __( 'Posts', 'buddycommunity' ),
	'friends' => __( 'Friends', 'buddycommunity' ),
	'groups'  => __( 'Groups', 'buddycommunity' ),
	'about'   => __( 'About', 'buddycommunity' ),
], $bc_uid );
?>
<div class="bc-wrap" id="bc-profile-app"
	data-user-id="<?php echo esc_attr( $bc_uid ); ?>"
	data-is-own="<?php echo $bc_is_own ? '1' : '0'; ?>"
	data-nonce="<?php echo esc_attr( $bc_nonce ); ?>"
	data-rest-url="<?php echo esc_attr( $bc_rest_url ); ?>"
	x-data="bcProfile()"
	x-init="init()">

	<a class="bc-skip-link" href="#bc-profile-content"><?php esc_html_e( 'Skip to profile content', 'buddycommunity' ); ?></a>

	<?php do_action( 'bc_before_profile', $bc_uid ); ?>

	<div class="bc-profile">

		<!-- Cover photo -->
		<div class="bc-profile__cover" role="img" aria-label="<?php esc_attr_e( 'Cover photo', 'buddycommunity' ); ?>">
			<?php if ( $bc_cover_url ) : ?>
				<img src="<?php echo esc_url( $bc_cover_url ); ?>" alt="" loading="lazy">
			<?php endif; ?>
			<?php if ( $bc_is_own ) : ?>
				<div class="bc-profile__cover-edit">
					<label for="bc-cover-upload" class="bc-btn bc-btn--sm bc-btn--secondary" style="cursor:pointer">
						📷 <?php esc_html_e( 'Edit cover', 'buddycommunity' ); ?>
					</label>
					<input id="bc-cover-upload" type="file" accept="image/*" class="bc-sr-only"
						x-on:change="uploadCover($event)" aria-label="<?php esc_attr_e( 'Upload cover photo', 'buddycommunity' ); ?>">
				</div>
			<?php endif; ?>
		</div>

		<!-- Hero section -->
		<div class="bc-profile__hero">

			<div class="bc-profile__avatar-wrap">
				<div class="bc-avatar-wrap">
					<img src="<?php echo esc_url( $bc_avatar_url ); ?>"
						alt="<?php echo esc_attr( $bc_profile_user->display_name ); ?>"
						class="bc-avatar bc-avatar--2xl"
						:src="avatarUrl"
						loading="lazy"
						id="bc-profile-avatar">
				</div>
				<?php if ( $bc_is_own ) : ?>
				<label for="bc-avatar-upload" class="bc-btn bc-btn--xs bc-btn--secondary"
					style="position:absolute;bottom:4px;right:4px;cursor:pointer;border-radius:50%;width:28px;height:28px;padding:0;display:flex;align-items:center;justify-content:center"
					aria-label="<?php esc_attr_e( 'Change profile photo', 'buddycommunity' ); ?>">
					📷
				</label>
				<input id="bc-avatar-upload" type="file" accept="image/*" class="bc-sr-only"
					x-on:change="uploadAvatar($event)">
				<?php endif; ?>
			</div>

			<div class="bc-profile__info">
				<div>
					<h1 class="bc-profile__name">
						<?php echo esc_html( $bc_profile_user->display_name ); ?>
						<?php if ( get_user_meta( $bc_uid, 'bc_verified', true ) ) : ?>
							<span title="<?php esc_attr_e( 'Verified', 'buddycommunity' ); ?>" aria-label="<?php esc_attr_e( 'Verified account', 'buddycommunity' ); ?>">✓</span>
						<?php endif; ?>
					</h1>
					<p class="bc-profile__username">@<?php echo esc_html( $bc_profile_user->user_login ); ?></p>
					<?php if ( $bc_bio ) : ?>
					<p class="bc-profile__bio" id="bc-profile-bio"><?php echo esc_html( $bc_bio ); ?></p>
					<?php else : ?>
					<p class="bc-profile__bio bc-text-muted" id="bc-profile-bio" x-show="! editingBio">
						<?php if ( $bc_is_own ) esc_html_e( 'Add a bio to tell people about yourself.', 'buddycommunity' ); ?>
					</p>
					<?php endif; ?>

					<?php if ( $bc_is_own ) : ?>
					<div x-show="editingBio" x-transition>
						<textarea class="bc-textarea"
							x-model="bioText"
							maxlength="200"
							rows="3"
							placeholder="<?php esc_attr_e( 'Write something about yourself…', 'buddycommunity' ); ?>"
							aria-label="<?php esc_attr_e( 'Bio', 'buddycommunity' ); ?>"></textarea>
						<div class="bc-char-count" :class="{ 'bc-char-count--warn': bioText.length > 180 }">
							<span x-text="bioText.length"></span>/200
						</div>
						<div style="display:flex;gap:var(--bc-space-2);margin-top:var(--bc-space-2)">
							<button class="bc-btn bc-btn--primary bc-btn--sm" x-on:click="saveBio()"><?php esc_html_e( 'Save', 'buddycommunity' ); ?></button>
							<button class="bc-btn bc-btn--secondary bc-btn--sm" x-on:click="editingBio=false"><?php esc_html_e( 'Cancel', 'buddycommunity' ); ?></button>
						</div>
					</div>
					<?php endif; ?>

					<div class="bc-profile__stats" role="list">
						<div class="bc-profile__stat" role="listitem" x-on:click="switchTab('posts')" style="cursor:pointer">
							<span class="bc-profile__stat-value" x-text="stats.post_count">—</span>
							<span class="bc-profile__stat-label"><?php esc_html_e( 'Posts', 'buddycommunity' ); ?></span>
						</div>
						<div class="bc-profile__stat" role="listitem" x-on:click="switchTab('friends')" style="cursor:pointer">
							<span class="bc-profile__stat-value" x-text="stats.friend_count">—</span>
							<span class="bc-profile__stat-label"><?php esc_html_e( 'Friends', 'buddycommunity' ); ?></span>
						</div>
						<div class="bc-profile__stat" role="listitem" x-on:click="switchTab('groups')" style="cursor:pointer">
							<span class="bc-profile__stat-value" x-text="stats.group_count">—</span>
							<span class="bc-profile__stat-label"><?php esc_html_e( 'Groups', 'buddycommunity' ); ?></span>
						</div>
					</div>
				</div>

				<!-- Action buttons -->
				<div style="display:flex;gap:var(--bc-space-2);flex-wrap:wrap;align-items:flex-start">
					<?php if ( $bc_is_own ) : ?>
						<button class="bc-btn bc-btn--secondary bc-btn--sm"
							x-on:click="editingBio = ! editingBio; bioText = '<?php echo esc_js( $bc_bio ); ?>'">
							✏️ <?php esc_html_e( 'Edit profile', 'buddycommunity' ); ?>
						</button>
					<?php elseif ( is_user_logged_in() ) : ?>
						<button class="bc-btn bc-btn--sm"
							:class="friendStatus === 'accepted' ? 'bc-btn--secondary' : friendStatus === 'request_sent' ? 'bc-btn--secondary' : 'bc-btn--primary'"
							x-on:click="toggleFriend()"
							:disabled="friendLoading">
							<span x-show="friendStatus === 'none'">+ <?php esc_html_e( 'Add friend', 'buddycommunity' ); ?></span>
							<span x-show="friendStatus === 'request_sent'"><?php esc_html_e( 'Request sent', 'buddycommunity' ); ?></span>
							<span x-show="friendStatus === 'request_received'"><?php esc_html_e( 'Accept request', 'buddycommunity' ); ?></span>
							<span x-show="friendStatus === 'accepted'">✓ <?php esc_html_e( 'Friends', 'buddycommunity' ); ?></span>
						</button>
						<a href="<?php echo esc_url( home_url( '/messages/' ) ); ?>"
							class="bc-btn bc-btn--secondary bc-btn--sm">
							💬 <?php esc_html_e( 'Message', 'buddycommunity' ); ?>
						</a>
					<?php endif; ?>

					<?php do_action( 'bc_profile_action_buttons', $bc_uid ); ?>
				</div>
			</div>
		</div>

		<!-- Profile tabs -->
		<nav class="bc-profile__tabs" role="tablist" aria-label="<?php esc_attr_e( 'Profile sections', 'buddycommunity' ); ?>">
			<?php foreach ( $bc_tabs as $bc_tab_slug => $bc_tab_label ) : ?>
			<button
				class="bc-profile__tab <?php echo $bc_profile_tab === $bc_tab_slug ? 'active' : ''; ?>"
				role="tab"
				:aria-selected="currentTab === '<?php echo esc_attr( $bc_tab_slug ); ?>'"
				x-on:click="switchTab('<?php echo esc_attr( $bc_tab_slug ); ?>')">
				<?php echo esc_html( $bc_tab_label ); ?>
			</button>
			<?php endforeach; ?>
		</nav>

		<!-- Tab panels -->
		<main id="bc-profile-content" role="tabpanel" :aria-label="currentTab + ' tab'">

			<!-- Posts tab -->
			<div x-show="currentTab === 'posts'">
				<div class="bc-feed" role="feed" :aria-busy="loadingPosts">
					<!-- Skeleton loaders -->
					<template x-if="loadingPosts && posts.length === 0">
						<div>
							<?php for ( $i = 0; $i < 2; $i++ ) : ?>
							<div class="bc-card" aria-hidden="true">
								<div class="bc-skeleton-card">
									<div class="bc-skeleton bc-skeleton__avatar"></div>
									<div class="bc-skeleton__body">
										<div class="bc-skeleton bc-skeleton__line bc-skeleton__line--title"></div>
										<div class="bc-skeleton bc-skeleton__line"></div>
										<div class="bc-skeleton bc-skeleton__line bc-skeleton__line--short"></div>
									</div>
								</div>
								<div class="bc-skeleton bc-skeleton__block" style="margin-top:var(--bc-space-3)"></div>
							</div>
							<?php endfor; ?>
						</div>
					</template>

					<!-- Post list -->
					<template x-for="post in posts" :key="post.id">
						<article class="bc-card bc-activity-item">
							<div class="bc-activity-item__header">
								<img :src="post.author_avatar" :alt="post.author_name"
									class="bc-avatar bc-avatar--md" loading="lazy" width="40" height="40">
								<div class="bc-activity-item__meta">
									<span class="bc-activity-item__author" x-text="post.author_name"></span>
									<div class="bc-activity-item__byline">
										<time class="bc-activity-item__time" :datetime="post.created_at" x-text="timeAgo(post.created_at)"></time>
									</div>
								</div>
							</div>
							<div class="bc-activity-item__content" x-text="post.content"></div>
							<div class="bc-activity-item__stats">
								<span class="bc-reaction-count" x-show="post.reaction_count > 0">
									❤️ <span x-text="post.reaction_count"></span>
								</span>
								<span x-show="post.comment_count > 0" class="bc-activity-item__stat-btn">
									<span x-text="post.comment_count"></span> <?php esc_html_e( 'comments', 'buddycommunity' ); ?>
								</span>
							</div>
							<div class="bc-activity-item__actions">
								<button class="bc-btn bc-btn--ghost bc-btn--sm" x-on:click="toggleReaction(post)"
									:class="{ 'bc-btn--reacted': post.user_reacted }"
									:aria-pressed="String(post.user_reacted)">
									❤️ <?php esc_html_e( 'Like', 'buddycommunity' ); ?>
								</button>
							</div>
						</article>
					</template>

					<!-- Empty state -->
					<template x-if="! loadingPosts && posts.length === 0">
						<div class="bc-empty-state">
							<div class="bc-empty-state__icon">📝</div>
							<h3><?php esc_html_e( 'No posts yet', 'buddycommunity' ); ?></h3>
							<p><?php
								if ( $bc_is_own ) esc_html_e( 'Share your first post with the community!', 'buddycommunity' );
								else              esc_html_e( 'This user has not posted yet.', 'buddycommunity' );
							?></p>
						</div>
					</template>

					<!-- Load more -->
					<div x-intersect="loadMorePosts()" x-show="nextCursor && ! loadingPosts" aria-hidden="true"></div>

					<!-- Loading more -->
					<div x-show="loadingPosts && posts.length > 0" style="text-align:center;padding:var(--bc-space-4)">
						<div class="bc-spinner" style="margin:0 auto" role="status">
							<span class="bc-sr-only"><?php esc_html_e( 'Loading…', 'buddycommunity' ); ?></span>
						</div>
					</div>
				</div>
			</div>

			<!-- Friends tab -->
			<div x-show="currentTab === 'friends'">
				<div style="display:grid;grid-template-columns:repeat(auto-fill,minmax(200px,1fr));gap:var(--bc-space-3)">
					<template x-for="friend in friends" :key="friend.user_id">
						<div class="bc-card bc-card--compact" style="display:flex;align-items:center;gap:var(--bc-space-3)">
							<img :src="friend.avatar_url" :alt="friend.name"
								class="bc-avatar bc-avatar--md" loading="lazy" width="40" height="40">
							<div style="flex:1;min-width:0">
								<div style="font-weight:600;font-size:var(--bc-text-sm);white-space:nowrap;overflow:hidden;text-overflow:ellipsis" x-text="friend.name"></div>
								<div style="font-size:var(--bc-text-xs);color:var(--bc-text-muted)" x-text="'@' + friend.username"></div>
							</div>
						</div>
					</template>
					<template x-if="! loadingFriends && friends.length === 0">
						<div class="bc-empty-state" style="grid-column:1/-1">
							<div class="bc-empty-state__icon">👥</div>
							<h3><?php esc_html_e( 'No friends yet', 'buddycommunity' ); ?></h3>
						</div>
					</template>
				</div>
			</div>

			<!-- Groups tab -->
			<div x-show="currentTab === 'groups'">
				<p style="color:var(--bc-text-muted);font-size:var(--bc-text-sm)"><?php esc_html_e( 'Groups will appear here.', 'buddycommunity' ); ?></p>
			</div>

			<!-- About tab -->
			<div x-show="currentTab === 'about'">
				<div class="bc-card">
					<h3 style="font-size:var(--bc-text-base);font-weight:600;margin:0 0 var(--bc-space-4)"><?php esc_html_e( 'About', 'buddycommunity' ); ?></h3>
					<div style="display:flex;flex-direction:column;gap:var(--bc-space-3)">
						<div style="display:flex;align-items:center;gap:var(--bc-space-3)">
							<span style="font-size:18px" aria-hidden="true">📅</span>
							<span style="font-size:var(--bc-text-sm);color:var(--bc-text-secondary)">
								<?php printf(
									/* translators: join date */
									esc_html__( 'Joined %s', 'buddycommunity' ),
									esc_html( date_i18n( get_option( 'date_format' ), strtotime( $bc_profile_user->user_registered ) ) )
								); ?>
							</span>
						</div>
						<?php if ( $bc_bio ) : ?>
						<div style="display:flex;gap:var(--bc-space-3)">
							<span style="font-size:18px" aria-hidden="true">💬</span>
							<p style="font-size:var(--bc-text-sm);color:var(--bc-text-secondary);margin:0"><?php echo esc_html( $bc_bio ); ?></p>
						</div>
						<?php endif; ?>
					</div>
				</div>
			</div>

		</main>
	</div>

	<?php do_action( 'bc_after_profile', $bc_uid ); ?>
</div>

<script>
function bcProfile() {
	return {
		currentTab:    '<?php echo esc_js( $bc_profile_tab ); ?>',
		stats:         { post_count: '—', friend_count: '—', group_count: '—' },
		posts:         [],
		friends:       [],
		loadingPosts:  false,
		loadingFriends:false,
		nextCursor:    0,
		editingBio:    false,
		bioText:       '',
		avatarUrl:     '<?php echo esc_js( $bc_avatar_url ); ?>',
		friendStatus:  'none',
		friendLoading: false,
		userId:        <?php echo (int) $bc_uid; ?>,
		restUrl:       '<?php echo esc_js( rest_url( BC_REST_NS ) ); ?>',
		nonce:         '<?php echo esc_js( wp_create_nonce( 'wp_rest' ) ); ?>',
		isOwn:         <?php echo $bc_is_own ? 'true' : 'false'; ?>,

		async init() {
			await this.loadProfile();
			await this.loadPosts();
			if ( ! this.isOwn ) await this.loadFriendStatus();
		},

		async loadProfile() {
			try {
				const r    = await fetch( `${this.restUrl}/users/${this.userId}/profile`, { headers: { 'X-WP-Nonce': this.nonce } } );
				const json = await r.json();
				if ( json.success ) {
					this.stats = { post_count: json.data.post_count, friend_count: json.data.friend_count, group_count: 0 };
				}
			} catch(e) {}
		},

		async loadPosts() {
			if ( this.loadingPosts ) return;
			this.loadingPosts = true;
			try {
				const params = new URLSearchParams({ per_page: 10, user_id: this.userId });
				if ( this.nextCursor ) params.append( 'cursor', this.nextCursor );
				const r    = await fetch( bcRest( this.restUrl, `/feed`, `${params}` ), { headers: { 'X-WP-Nonce': this.nonce } } );
				const json = await r.json();
				if ( json.success ) {
					this.posts      = this.nextCursor ? [ ...this.posts, ...json.data ] : json.data;
					this.nextCursor = json.meta?.next_cursor ?? null;
				}
			} catch(e) {}
			finally { this.loadingPosts = false; }
		},

		async loadMorePosts() { if ( this.nextCursor ) { this.nextCursor; await this.loadPosts(); } },

		async loadFriendStatus() {
			try {
				const r    = await fetch( `${this.restUrl}/friends/status/${this.userId}`, { headers: { 'X-WP-Nonce': this.nonce } } );
				const json = await r.json();
				if ( json.success ) this.friendStatus = json.data.status;
			} catch(e) {}
		},

		async toggleFriend() {
			if ( this.friendLoading ) return;
			this.friendLoading = true;
			try {
				if ( this.friendStatus === 'none' ) {
					const r = await fetch( `${this.restUrl}/users/${this.userId}/friends`, { method: 'POST', headers: { 'X-WP-Nonce': this.nonce } } );
					if ( (await r.json()).success ) this.friendStatus = 'request_sent';
				} else if ( this.friendStatus === 'request_received' ) {
					const r = await fetch( `${this.restUrl}/users/<?php echo (int) $bc_current_uid; ?>/friends/${this.userId}`, { method: 'PUT', headers: { 'Content-Type': 'application/json', 'X-WP-Nonce': this.nonce }, body: JSON.stringify({action:'accept'}) } );
					if ( (await r.json()).success ) { this.friendStatus = 'accepted'; this.stats.friend_count++; }
				}
			} catch(e) {} finally { this.friendLoading = false; }
		},

		async saveBio() {
			try {
				await fetch( `${this.restUrl}/users/${this.userId}/profile`, { method: 'PUT', headers: { 'Content-Type': 'application/json', 'X-WP-Nonce': this.nonce }, body: JSON.stringify({ bio: this.bioText }) } );
				document.getElementById('bc-profile-bio').textContent = this.bioText;
				this.editingBio = false;
			} catch(e) {}
		},

		async uploadAvatar(event) {
			const file = event.target.files?.[0];
			if ( ! file ) return;
			const form = new FormData();
			form.append( 'avatar', file );
			form.append( 'action', 'bc_upload_avatar' );
			form.append( 'nonce', '<?php echo esc_js( wp_create_nonce( 'bc_avatar_nonce' ) ); ?>' );
			try {
				const r    = await fetch( '<?php echo esc_js( admin_url( 'admin-ajax.php' ) ); ?>', { method: 'POST', body: form } );
				const json = await r.json();
				if ( json.success ) this.avatarUrl = json.data.avatar_url;
			} catch(e) {}
		},

		switchTab( tab ) {
			this.currentTab = tab;
			if ( tab === 'friends' && this.friends.length === 0 ) this.loadFriends();
			history.replaceState( null, '', '?tab=' + tab );
		},

		async loadFriends() {
			this.loadingFriends = true;
			try {
				const r    = await fetch( `${this.restUrl}/users/${this.userId}/friends`, { headers: { 'X-WP-Nonce': this.nonce } } );
				const json = await r.json();
				if ( json.success ) this.friends = json.data;
			} catch(e) {} finally { this.loadingFriends = false; }
		},

		async toggleReaction( post ) {
			const method = post.user_reacted ? 'DELETE' : 'POST';
			const r      = await fetch( `${this.restUrl}/reactions`, { method, headers: { 'Content-Type': 'application/json', 'X-WP-Nonce': this.nonce }, body: JSON.stringify({ object_type: 'activity', object_id: post.id, reaction: 'like' }) } );
			if ( (await r.json()).success ) {
				post.user_reacted    = ! post.user_reacted;
				post.reaction_count += post.user_reacted ? 1 : -1;
			}
		},

		timeAgo( d ) {
			const s = Math.floor( (Date.now() - new Date(d)) / 1000 );
			if ( s < 60 ) return '<?php esc_html_e( 'Just now', 'buddycommunity' ); ?>';
			if ( s < 3600 ) return Math.floor(s/60) + '<?php esc_html_e( 'm', 'buddycommunity' ); ?>';
			if ( s < 86400 ) return Math.floor(s/3600) + '<?php esc_html_e( 'h', 'buddycommunity' ); ?>';
			return Math.floor(s/86400) + '<?php esc_html_e( 'd', 'buddycommunity' ); ?>';
		},
	};
}
</script>
