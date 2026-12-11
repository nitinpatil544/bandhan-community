<?php
/**
 * Template: Notifications Page
 *
 * Override: {theme}/bandhan-community/notifications/notifications.php
 *
 * @package Bandhan Community
 */

if ( ! defined( 'ABSPATH' ) ) exit;

if ( ! is_user_logged_in() ) {
	echo '<div class="bc-wrap bc-login-prompt">';
	printf( '<a href="%s">%s</a>', esc_url( wp_login_url( get_permalink() ) ), esc_html__( 'Log in to see your notifications.', 'bandhan-community' ) );
	echo '</div>';
	return;
}

$bndc_rest_url = rest_url( BNDC_REST_NS );
$bndc_nonce    = wp_create_nonce( 'wp_rest' );
?>
<?php bndc_inline_start(); ?>
.bc-ntabs{display:flex;gap:var(--bc-space-1,4px);align-items:center;overflow-x:auto;border-bottom:1px solid var(--bc-border,#e5e7eb);margin-bottom:var(--bc-space-4,16px);scrollbar-width:thin;-webkit-overflow-scrolling:touch}
.bc-ntab{position:relative;display:inline-flex;align-items:center;gap:6px;flex:0 0 auto;padding:10px 14px;background:none;border:0;border-bottom:2px solid transparent;margin-bottom:-1px;font-size:var(--bc-text-sm,14px);font-weight:600;color:var(--bc-text-2,#6b7280);cursor:pointer;white-space:nowrap;transition:color .15s ease,border-color .15s ease}
.bc-ntab:hover{color:var(--bc-text,#111827)}
.bc-ntab.is-active{color:var(--bc-primary,#b91c1c);border-bottom-color:var(--bc-primary,#b91c1c)}
.bc-ntab:focus-visible{outline:2px solid var(--bc-primary,#b91c1c);outline-offset:-2px;border-radius:4px}
.bc-ntab__count{display:inline-flex;align-items:center;justify-content:center;min-width:20px;height:20px;padding:0 6px;border-radius:999px;font-size:12px;font-weight:600;line-height:1;background:var(--bc-surface-alt,#f3f4f6);color:var(--bc-text-2,#6b7280)}
.bc-ntab__count--alert{background:var(--bc-error-faint,#fee2e2);color:var(--bc-error,#dc2626)}
.bc-ntab.is-active .bc-ntab__count{background:var(--bc-primary-faint,#fde8e8);color:var(--bc-primary,#b91c1c)}
<?php bndc_inline_end( 'style' ); ?>
<div class="bc-wrap" id="bc-notifications-app"
	x-data="bndcNotifications()"
	x-init="init()">

	<!-- Header -->
	<div class="bc-notif-head">
		<h2 class="bc-notif-head__title">
			<?php esc_html_e( 'Notifications', 'bandhan-community' ); ?>
			<span class="bc-badge bc-badge--error" x-show="unreadCount > 0" x-text="unreadCount" class="bc-notif-head__count"></span>
		</h2>
		<button class="bc-btn bc-btn--xs bc-btn--ghost"
			x-show="unreadCount > 0"
			x-on:click="markAllRead()"
			:disabled="markingAll">
			<?php esc_html_e( 'Mark all read', 'bandhan-community' ); ?>
		</button>
	</div>

	<!-- Search -->
	<div class="bc-notification-toolbar">
		<div class="bc-search-wrap">
			<span class="bc-search-icon" aria-hidden="true"><?php bndc_icon( 'search', '', 16 ); ?></span>
			<input type="search"
				class="bc-input bc-search-input bc-input--sm"
				placeholder="<?php esc_attr_e( 'Search notifications…', 'bandhan-community' ); ?>"
				x-model="searchQuery"
				x-on:input.debounce.400ms="reload()"
				aria-label="<?php esc_attr_e( 'Search notifications', 'bandhan-community' ); ?>">
		</div>
	</div>

	<!-- Filter tabs -->
	<div class="bc-ntabs" role="tablist" aria-label="<?php esc_attr_e( 'Filter notifications', 'bandhan-community' ); ?>">
		<?php
		$bndc_tabs = [
			'all'       => __( 'All', 'bandhan-community' ),
			'unread'    => __( 'Unread', 'bandhan-community' ),
			'comments'  => __( 'Comments', 'bandhan-community' ),
			'reactions' => __( 'Reactions', 'bandhan-community' ),
			'social'    => __( 'Social', 'bandhan-community' ),
		];
		// Events notifications only exist when the Pro Events module is active.
		if ( function_exists( 'bndc_is_pro' ) && bndc_is_pro() ) {
			$bndc_tabs['events'] = __( 'Events', 'bandhan-community' );
		}
		$bndc_tabs['messages'] = __( 'Messages', 'bandhan-community' );

		/**
		 * Filter the notification filter tabs shown on the page.
		 *
		 * @since 1.1.0
		 * @param array<string,string> $bndc_tabs Tab slug => label.
		 */
		$bndc_tabs = (array) apply_filters( 'bndc_notification_filter_tabs', $bndc_tabs );
		foreach ( $bndc_tabs as $bndc_key => $bndc_label ) :
			$bndc_pill_class = 'unread' === $bndc_key ? 'bc-ntab__count bc-ntab__count--alert' : 'bc-ntab__count';
		?>
		<button type="button" class="bc-ntab" role="tab"
			:class="{ 'is-active': filter === '<?php echo esc_attr( $bndc_key ); ?>' }"
			:aria-selected="filter === '<?php echo esc_attr( $bndc_key ); ?>'"
			x-on:click="setFilter('<?php echo esc_js( $bndc_key ); ?>')">
			<?php echo esc_html( $bndc_label ); ?>
			<span class="<?php echo esc_attr( $bndc_pill_class ); ?>"
				x-show="counts['<?php echo esc_js( $bndc_key ); ?>'] > 0"
				x-text="counts['<?php echo esc_js( $bndc_key ); ?>']" x-cloak></span>
		</button>
		<?php endforeach; ?>
	</div>

	<!-- Bulk selection bar -->
	<div class="bc-bulkbar" x-show="notifications.length > 0" x-cloak>
		<label class="bc-bulkbar__all">
			<input type="checkbox" :checked="allSelected" x-on:change="toggleSelectAll()">
			<span x-text="selected.length > 0 ? selected.length + ' <?php echo esc_js( __( 'selected', 'bandhan-community' ) ); ?>' : '<?php echo esc_js( __( 'Select all', 'bandhan-community' ) ); ?>'"></span>
		</label>
		<div class="bc-bulkbar__actions" x-show="selected.length > 0">
			<button class="bc-btn bc-btn--xs bc-btn--secondary" x-on:click="bulkRead()" :disabled="bulkBusy">
				<?php bndc_icon( 'check', '', 14 ); ?> <?php esc_html_e( 'Mark read', 'bandhan-community' ); ?>
			</button>
			<button class="bc-btn bc-btn--xs bc-btn--danger" x-on:click="bulkDelete()" :disabled="bulkBusy">
				<?php bndc_icon( 'trash', '', 14 ); ?> <?php esc_html_e( 'Delete', 'bandhan-community' ); ?>
			</button>
			<button class="bc-btn bc-btn--xs bc-btn--ghost" x-on:click="clearSelection()"><?php esc_html_e( 'Clear', 'bandhan-community' ); ?></button>
		</div>
	</div>

	<!-- Notification list -->
	<div class="bc-card bc-card--flush">
		<div class="bc-notification-list" role="list" aria-label="<?php esc_attr_e( 'Notifications', 'bandhan-community' ); ?>">

			<!-- Skeleton loaders -->
			<template x-if="loading && notifications.length === 0">
				<div>
					<?php for ( $bndc_i = 0; $bndc_i < 5; $bndc_i++ ) : ?>
					<div class="bc-notification-item" aria-hidden="true">
						<div class="bc-skeleton bc-skeleton__circle bc-notif-skeleton__figure"></div>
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
					:class="{ unread: ! notif.is_read, 'is-selected': isSelected(notif.id) }"
					role="listitem"
					tabindex="0"
					x-on:click="markRead(notif)"
					x-on:keydown.enter="markRead(notif)"
					:aria-label="notif.message + (notif.is_read ? '' : ', unread')">

					<!-- Selection checkbox -->
					<label class="bc-notification-item__check" x-on:click.stop>
						<input type="checkbox" :checked="isSelected(notif.id)" x-on:change="toggleSelect(notif.id)"
							:aria-label="'<?php echo esc_js( __( 'Select notification', 'bandhan-community' ) ); ?>'">
					</label>

					<!-- Who it is from, with what happened badged on the corner.
					     Previously these were two separate circles side by side,
					     which read as two unrelated things and pushed the message
					     text well to the right. -->
					<div class="bc-notif-figure" :class="'bc-notif-tone--' + notifTone(notif.type)">
						<template x-if="notif.actor_avatar">
							<img :src="notif.actor_avatar" :alt="notif.actor_name"
								class="bc-notif-figure__avatar" loading="lazy" width="44" height="44">
						</template>

						<!-- System notifications have no actor; the type icon then
						     fills the circle rather than badging an empty one. -->
						<template x-if="! notif.actor_avatar">
							<span class="bc-notif-figure__solo">
								<span x-html="notifIcon(notif.type)" aria-hidden="true"></span>
							</span>
						</template>

						<span class="bc-notif-figure__badge" x-show="notif.actor_avatar">
							<span x-html="notifIcon(notif.type)" aria-hidden="true"></span>
						</span>
					</div>

					<!-- Content -->
					<div class="bc-notification-item__text">
						<div class="bc-notification-item__head">
							<p class="bc-notification-item__message" x-text="notif.message"></p>
							<span class="bc-badge bc-badge--error bc-notification-item__priority" x-show="notif.priority === 'high'">
								<?php esc_html_e( 'Important', 'bandhan-community' ); ?>
							</span>
							<span class="bc-badge bc-badge--neutral bc-notification-item__priority" x-show="notif.priority === 'low'">
								<?php esc_html_e( 'Low', 'bandhan-community' ); ?>
							</span>
						</div>
						<p class="bc-notification-item__preview" x-show="notif.preview" x-text="notif.preview"></p>
						<time class="bc-notification-item__time" :datetime="notif.created_at" x-text="timeAgo(notif.created_at)"></time>
					</div>

					<!-- Unread dot -->
					<div x-show="! notif.is_read" class="bc-dot" aria-label="<?php esc_attr_e( 'Unread', 'bandhan-community' ); ?>"></div>
				</div>
			</template>

			<!-- Empty state -->
			<template x-if="! loading && notifications.length === 0">
				<div class="bc-empty-state bc-empty-state--flat" role="listitem">
					<div class="bc-empty-state__icon" aria-hidden="true"><?php bndc_icon( 'bell', '', 40 ); ?></div>
					<h3 x-show="! searchQuery"><?php esc_html_e( 'You\'re all caught up!', 'bandhan-community' ); ?></h3>
					<h3 x-show="searchQuery"><?php esc_html_e( 'No matching notifications', 'bandhan-community' ); ?></h3>
					<p>
						<span x-show="searchQuery" x-text="'<?php echo esc_js( /* translators: %s: placeholder replaced at runtime. */ __( 'No results for “%s”.', 'bandhan-community' ) ); ?>'.replace('%s', searchQuery)"></span>
						<span x-show="! searchQuery && filter === 'unread'"><?php esc_html_e( 'No unread notifications.', 'bandhan-community' ); ?></span>
						<span x-show="! searchQuery && filter === 'all'"><?php esc_html_e( 'No notifications yet. Start interacting with the community!', 'bandhan-community' ); ?></span>
						<span x-show="! searchQuery && filter !== 'unread' && filter !== 'all'"><?php esc_html_e( 'Nothing here in this category yet.', 'bandhan-community' ); ?></span>
					</p>
				</div>
			</template>
		</div>
	</div>

	<!-- Load more -->
	<div x-intersect="loadMore()" x-show="nextCursor && ! loading" aria-hidden="true"></div>

	<!-- Loading -->
	<div x-show="loading && notifications.length > 0" class="bc-notif-loading">
		<div class="bc-spinner bc-notif-loading__spinner" role="status">
			<span class="bc-sr-only"><?php esc_html_e( 'Loading…', 'bandhan-community' ); ?></span>
		</div>
	</div>
</div>

<?php bndc_inline_start(); ?>
function bndcNotifications() {
	return {
		notifications: [],
		loading:       false,
		markingAll:    false,
		nextCursor:    0,
		unreadCount:   0,
		filter:        'all',
		searchQuery:   '',
		counts:        { all: 0, unread: 0, comments: 0, reactions: 0, social: 0, events: 0, messages: 0 },
		selected:      [],
		bulkBusy:      false,
		restUrl:       '<?php echo esc_js( rest_url( BNDC_REST_NS ) ); ?>',
		nonce:         '<?php echo esc_js( wp_create_nonce( 'wp_rest' ) ); ?>',

		get allSelected() {
			return this.notifications.length > 0 && this.selected.length === this.notifications.length;
		},
		isSelected( id ) { return this.selected.includes( id ); },
		toggleSelect( id ) {
			const i = this.selected.indexOf( id );
			if ( i === -1 ) this.selected.push( id );
			else this.selected.splice( i, 1 );
		},
		toggleSelectAll() {
			this.selected = this.allSelected ? [] : this.notifications.map( n => n.id );
		},
		clearSelection() { this.selected = []; },

		async bulkRead() {
			if ( ! this.selected.length || this.bulkBusy ) return;
			this.bulkBusy = true;
			const ids = [ ...this.selected ];
			try {
				const r = await fetch( `${this.restUrl}/notifications/bulk`, {
					method:  'POST',
					headers: { 'Content-Type': 'application/json', 'X-WP-Nonce': this.nonce },
					body:    JSON.stringify({ action: 'read', ids }),
				} );
				if ( (await r.json()).success ) {
					this.notifications.forEach( n => { if ( ids.includes( n.id ) ) n.is_read = true; } );
					await this.loadCounts();
					this.clearSelection();
				}
			} catch(e) {} finally { this.bulkBusy = false; }
		},

		async bulkDelete() {
			if ( ! this.selected.length || this.bulkBusy ) return;
			if ( ! confirm( '<?php echo esc_js( __( 'Delete the selected notifications?', 'bandhan-community' ) ); ?>' ) ) return;
			this.bulkBusy = true;
			const ids = [ ...this.selected ];
			try {
				const r = await fetch( `${this.restUrl}/notifications/bulk`, {
					method:  'POST',
					headers: { 'Content-Type': 'application/json', 'X-WP-Nonce': this.nonce },
					body:    JSON.stringify({ action: 'delete', ids }),
				} );
				if ( (await r.json()).success ) {
					this.notifications = this.notifications.filter( n => ! ids.includes( n.id ) );
					await this.loadCounts();
					this.clearSelection();
				}
			} catch(e) {} finally { this.bulkBusy = false; }
		},

		// Live-update plumbing, mirroring the bell so both learn about a
		// change the same way and cannot drift apart.
		live: <?php echo bndc_notif_live_enabled() ? 'true' : 'false'; ?>,
		fastMs: <?php echo (int) bndc_notif_live_interval() * 1000; ?>,
		slowMs: 60000,
		_timer: null,
		_debounce: null,
		_version: null,

		async init() {
			await this.load();
			await this.loadCounts();

			if ( ! this.live ) return;

			this.schedule();

			document.addEventListener( 'visibilitychange', () => {
				this.schedule();
				if ( ! document.hidden ) this.liveRefresh();
			} );

			// Dispatched by the Pro service worker when a push arrives.
			document.addEventListener( 'bc:push-received', () => this.liveRefresh() );

			window.addEventListener( 'pagehide', () => {
				clearInterval( this._timer );
				clearTimeout( this._debounce );
				this._timer = null;
			}, { once: true } );
		},

		schedule() {
			clearInterval( this._timer );
			this._timer = setInterval( () => this.checkVersion(), document.hidden ? this.slowMs : this.fastMs );
		},

		async checkVersion() {
			if ( this.loading || this.bulkBusy ) return;
			try {
				const r = await fetch( `${this.restUrl}/notifications/version`, { headers: { 'X-WP-Nonce': this.nonce } } );
				const j = await r.json();
				if ( ! j.success ) return;
				const v = j.data?.version ?? 0;
				if ( this._version !== null && v === this._version ) return;
				this._version = v;
				this.liveRefresh();
			} catch(e) {}
		},

		// Reloading the list under someone who is mid-selection would throw
		// away their checkboxes and their scroll position, so hold off while
		// anything is selected and just move the counts.
		liveRefresh() {
			clearTimeout( this._debounce );
			this._debounce = setTimeout( async () => {
				await this.loadCounts();
				if ( this.selected.length || this.loading || this.bulkBusy ) return;
				const atTop = window.scrollY < 80;
				await this.reload();
				if ( atTop ) window.scrollTo( { top: 0 } );
			}, 500 );
		},

		setFilter( key ) {
			if ( this.filter === key ) return;
			this.filter = key;
			this.clearSelection();
			this.reload();
		},

		async load( append = false ) {
			if ( this.loading ) return;
			this.loading = true;
			try {
				const params = new URLSearchParams({ per_page: 20, category: this.filter });
				if ( this.searchQuery.trim() ) params.append( 'search', this.searchQuery.trim() );
				if ( this.nextCursor ) params.append( 'cursor', this.nextCursor );
				const r    = await fetch( bndcRest( this.restUrl, `/notifications`, `${params}` ), { headers: { 'X-WP-Nonce': this.nonce } } );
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

		async loadCounts() {
			try {
				const r    = await fetch( `${this.restUrl}/notifications/filter-counts`, { headers: { 'X-WP-Nonce': this.nonce } } );
				const json = await r.json();
				if ( json.success ) {
					this.counts      = { ...this.counts, ...json.data };
					this.unreadCount = json.data.unread ?? this.unreadCount;
				}
			} catch(e) {}
		},

		async reload() { this.nextCursor = 0; await this.load(); },
		async loadMore() { if ( this.nextCursor ) await this.load(true); },

		async markRead( notif ) {
			if ( notif.is_read ) return;
			notif.is_read = true;
			this.unreadCount  = Math.max( 0, this.unreadCount - 1 );
			this.counts.unread = Math.max( 0, this.counts.unread - 1 );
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
					this.unreadCount   = 0;
					this.counts.unread = 0;
				}
			} catch(e) {} finally { this.markingAll = false; }
		},

		notifIcon( type ) {
			const map = {
				activity_liked:   'heart',   comment_added:   'comment',
				activity_reshared:'share',
				friend_request:   'user',    friend_accepted: 'check',
				group_new_member: 'users',   new_message:     'mail',
				group_invite:     'users',   group_deleted:   'users',
				group_removed:    'users',   forum_reply:     'comment',
				post_removed:     'flag',
			};
			// Event types (event_created/rsvp/cancelled/reminder) share the calendar icon.
			const name = type && type.indexOf( 'event_' ) === 0 ? 'calendar' : ( map[type] || 'bell' );
			return '<svg class="bc-icon" width="18" height="18" aria-hidden="true" focusable="false"><use href="#bc-icon-' + name + '"></use></svg>';
		},

		// Returns a tone name, not a colour. The class it feeds sets two custom
		// properties, so the badge can use the solid tone and the full circle
		// the faint one, without either colour being written into the markup.
		notifTone( type ) {
			const tones = {
				// Someone engaged with your content.
				activity_liked:   'like',
				comment_added:    'comment',
				forum_reply:      'comment',
				activity_reshared:'success',

				// Connections and joining things.
				friend_request:   'success',
				friend_accepted:  'success',
				group_new_member: 'success',
				group_invite:     'success',
				membership_plan:  'success',

				// Informational — nothing is being asked of you.
				new_message:      'info',
				profile_view:     'info',

				// Something was removed, or an announcement needs attention.
				admin_broadcast:  'warn',
				group_deleted:    'warn',
				group_removed:    'warn',
				post_removed:     'warn',
			};
			if ( type && type.indexOf( 'event_' ) === 0 ) return 'info';

			// Grey is a genuine fallback for an unrecognised type, not a
			// category. Every type the plugin dispatches is mapped above —
			// leaving one out is what made group invites and profile views
			// render as washed-out grey discs.
			return tones[type] || 'neutral';
		},

		timeAgo( d ) {
			const s = Math.floor( (Date.now() - new Date(d)) / 1000 );
			if ( s < 60 )     return '<?php esc_html_e( 'Just now', 'bandhan-community' ); ?>';
			if ( s < 3600 )   return Math.floor(s/60)   + ' <?php esc_html_e( 'min ago', 'bandhan-community' ); ?>';
			if ( s < 86400 )  return Math.floor(s/3600)  + ' <?php esc_html_e( 'h ago', 'bandhan-community' ); ?>';
			if ( s < 604800 ) return Math.floor(s/86400) + ' <?php esc_html_e( 'd ago', 'bandhan-community' ); ?>';
			return new Date(d).toLocaleDateString();
		},
	};
}
<?php bndc_inline_end( 'script' ); ?>