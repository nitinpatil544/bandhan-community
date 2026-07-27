<?php
/**
 * Template: Notifications Page
 *
 * Override: {theme}/buddycommunity/notifications/notifications.php
 *
 * @package BuddyCommunity
 */

if ( ! defined( 'ABSPATH' ) ) exit;

if ( ! is_user_logged_in() ) {
	echo '<div class="bc-wrap bc-login-prompt">';
	printf( '<a href="%s">%s</a>', esc_url( wp_login_url( get_permalink() ) ), esc_html__( 'Log in to see your notifications.', 'buddycommunity' ) );
	echo '</div>';
	return;
}

$bc_rest_url = rest_url( BC_REST_NS );
$bc_nonce    = wp_create_nonce( 'wp_rest' );
?>
<div class="bc-wrap" id="bc-notifications-app"
	x-data="bcNotifications()"
	x-init="init()">

	<!-- Header -->
	<div style="display:flex;align-items:center;justify-content:space-between;margin-bottom:var(--bc-space-4)">
		<h2 style="margin:0;font-size:var(--bc-text-xl);font-weight:700">
			<?php esc_html_e( 'Notifications', 'buddycommunity' ); ?>
			<span class="bc-badge bc-badge--error" x-show="unreadCount > 0" x-text="unreadCount" style="margin-left:var(--bc-space-2)"></span>
		</h2>
		<div style="display:flex;gap:var(--bc-space-2)">
			<button class="bc-btn bc-btn--xs"
				:class="filter === 'all' ? 'bc-btn--primary' : 'bc-btn--secondary'"
				x-on:click="filter = 'all'; reload()">
				<?php esc_html_e( 'All', 'buddycommunity' ); ?>
			</button>
			<button class="bc-btn bc-btn--xs"
				:class="filter === 'unread' ? 'bc-btn--primary' : 'bc-btn--secondary'"
				x-on:click="filter = 'unread'; reload()">
				<?php esc_html_e( 'Unread', 'buddycommunity' ); ?>
			</button>
			<button class="bc-btn bc-btn--xs bc-btn--ghost"
				x-show="unreadCount > 0"
				x-on:click="markAllRead()"
				:disabled="markingAll">
				<?php esc_html_e( 'Mark all read', 'buddycommunity' ); ?>
			</button>
		</div>
	</div>

	<!-- Notification list -->
	<div class="bc-card bc-card--flush">
		<div class="bc-notification-list" role="list" aria-label="<?php esc_attr_e( 'Notifications', 'buddycommunity' ); ?>">

			<!-- Skeleton loaders -->
			<template x-if="loading && notifications.length === 0">
				<div>
					<?php for ( $i = 0; $i < 5; $i++ ) : ?>
					<div class="bc-notification-item" aria-hidden="true">
						<div class="bc-skeleton bc-skeleton__circle" style="width:36px;height:36px;flex-shrink:0"></div>
						<div class="bc-skeleton__body">
							<div class="bc-skeleton bc-skeleton__line bc-skeleton__line--title"></div>
							<div class="bc-skeleton bc-skeleton__line bc-skeleton__line--sub"></div>
						</div>
					</div>
					<?php endfor; ?>
				</div>
			</template>

			<!-- Notification items -->
			<template x-for="notif in notifications" :key="notif.id">
				<div class="bc-notification-item"
					:class="{ unread: ! notif.is_read }"
					role="listitem"
					tabindex="0"
					x-on:click="markRead(notif)"
					x-on:keydown.enter="markRead(notif)"
					:aria-label="notif.message + (notif.is_read ? '' : ', unread')">

					<!-- Icon -->
					<div class="bc-notification-item__icon" :style="'background:' + iconBg(notif.type)">
						<span x-text="notifIcon(notif.type)" aria-hidden="true"></span>
					</div>

					<!-- Content -->
					<div class="bc-notification-item__text">
						<div style="display:flex;align-items:flex-start;gap:var(--bc-space-3)">
							<img x-show="notif.actor_avatar" :src="notif.actor_avatar" :alt="notif.actor_name"
								class="bc-avatar bc-avatar--sm" loading="lazy" width="32" height="32">
							<div>
								<p class="bc-notification-item__message" x-text="notif.message"></p>
								<time class="bc-notification-item__time" :datetime="notif.created_at" x-text="timeAgo(notif.created_at)"></time>
							</div>
						</div>
					</div>

					<!-- Unread dot -->
					<div x-show="! notif.is_read" class="bc-dot" aria-label="<?php esc_attr_e( 'Unread', 'buddycommunity' ); ?>"></div>
				</div>
			</template>

			<!-- Empty state -->
			<template x-if="! loading && notifications.length === 0">
				<div class="bc-empty-state" role="listitem">
					<div class="bc-empty-state__icon" aria-hidden="true">🔔</div>
					<h3><?php esc_html_e( 'You\'re all caught up!', 'buddycommunity' ); ?></h3>
					<p>
						<span x-show="filter === 'unread'"><?php esc_html_e( 'No unread notifications.', 'buddycommunity' ); ?></span>
						<span x-show="filter === 'all'"><?php esc_html_e( 'No notifications yet. Start interacting with the community!', 'buddycommunity' ); ?></span>
					</p>
				</div>
			</template>
		</div>
	</div>

	<!-- Load more -->
	<div x-intersect="loadMore()" x-show="nextCursor && ! loading" aria-hidden="true"></div>

	<!-- Loading -->
	<div x-show="loading && notifications.length > 0" style="text-align:center;padding:var(--bc-space-4)">
		<div class="bc-spinner" style="margin:0 auto" role="status">
			<span class="bc-sr-only"><?php esc_html_e( 'Loading…', 'buddycommunity' ); ?></span>
		</div>
	</div>
</div>

<script>
function bcNotifications() {
	return {
		notifications: [],
		loading:       false,
		markingAll:    false,
		nextCursor:    0,
		unreadCount:   0,
		filter:        'all',
		restUrl:       '<?php echo esc_js( rest_url( BC_REST_NS ) ); ?>',
		nonce:         '<?php echo esc_js( wp_create_nonce( 'wp_rest' ) ); ?>',

		async init() {
			await this.load();
			await this.loadUnreadCount();
		},

		async load( append = false ) {
			if ( this.loading ) return;
			this.loading = true;
			try {
				const params = new URLSearchParams({ per_page: 20 });
				if ( this.nextCursor ) params.append( 'cursor', this.nextCursor );
				if ( this.filter === 'unread' ) params.append( 'unread_only', 'true' );
				const r    = await fetch( bcRest( this.restUrl, `/notifications`, `${params}` ), { headers: { 'X-WP-Nonce': this.nonce } } );
				const json = await r.json();
				if ( json.success ) {
					this.notifications = append ? [ ...this.notifications, ...json.data ] : json.data;
					this.nextCursor    = json.meta?.next_cursor ?? null;
				}
			} catch(e) {} finally { this.loading = false; }
		},

		async loadUnreadCount() {
			try {
				const r    = await fetch( `${this.restUrl}/notifications/unread-count`, { headers: { 'X-WP-Nonce': this.nonce } } );
				const json = await r.json();
				if ( json.success ) this.unreadCount = json.data.count;
			} catch(e) {}
		},

		async reload() { this.nextCursor = 0; await this.load(); },
		async loadMore() { if ( this.nextCursor ) await this.load(true); },

		async markRead( notif ) {
			if ( notif.is_read ) return;
			notif.is_read = true;
			this.unreadCount = Math.max( 0, this.unreadCount - 1 );
			try {
				fetch( `${this.restUrl}/notifications/${notif.id}/read`, { method: 'PUT', headers: { 'X-WP-Nonce': this.nonce } } );
			} catch(e) {}
		},

		async markAllRead() {
			this.markingAll = true;
			try {
				const r    = await fetch( `${this.restUrl}/notifications/read-all`, { method: 'PUT', headers: { 'X-WP-Nonce': this.nonce } } );
				const json = await r.json();
				if ( json.success ) {
					this.notifications.forEach( n => n.is_read = true );
					this.unreadCount = 0;
				}
			} catch(e) {} finally { this.markingAll = false; }
		},

		notifIcon( type ) {
			const icons = {
				activity_liked:   '❤️', comment_added:   '💬',
				friend_request:   '👋', friend_accepted: '🤝',
				group_new_member: '👥', new_message:     '✉️',
			};
			return icons[type] || '🔔';
		},

		iconBg( type ) {
			const bgs = {
				activity_liked:  'var(--bc-error-faint)',
				comment_added:   'var(--bc-primary-faint)',
				friend_request:  'var(--bc-success-faint)',
				friend_accepted: 'var(--bc-success-faint)',
				new_message:     'var(--bc-info-faint)',
			};
			return bgs[type] || 'var(--bc-surface-alt)';
		},

		timeAgo( d ) {
			const s = Math.floor( (Date.now() - new Date(d)) / 1000 );
			if ( s < 60 )     return '<?php esc_html_e( 'Just now', 'buddycommunity' ); ?>';
			if ( s < 3600 )   return Math.floor(s/60)   + ' <?php esc_html_e( 'min ago', 'buddycommunity' ); ?>';
			if ( s < 86400 )  return Math.floor(s/3600)  + ' <?php esc_html_e( 'h ago', 'buddycommunity' ); ?>';
			if ( s < 604800 ) return Math.floor(s/86400) + ' <?php esc_html_e( 'd ago', 'buddycommunity' ); ?>';
			return new Date(d).toLocaleDateString();
		},
	};
}
</script>
