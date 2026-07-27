<?php
/**
 * Template: Groups Directory
 *
 * Override: {theme}/buddycommunity/groups/groups.php
 *
 * @package BuddyCommunity
 */

if ( ! defined( 'ABSPATH' ) ) exit;
$rest_url = esc_url( rest_url( BC_REST_NS ) );
$nonce    = wp_create_nonce( 'wp_rest' );
$user_id  = bc_current_user_id();
?>
<div id="bc-groups-app"
	class="bc-feed-container"
	x-data="bcGroups()"
	x-init="init()">

	<!-- Header -->
	<div style="display:flex;align-items:center;justify-content:space-between;margin-bottom:var(--bc-space-5)">
		<h2 style="margin:0;font-size:var(--bc-text-xl);font-weight:700"><?php esc_html_e( 'Groups', 'buddycommunity' ); ?></h2>
		<?php if ( is_user_logged_in() ) : ?>
		<button class="bc-btn bc-btn--primary bc-btn--sm" x-on:click="showCreate = true">
			+ <?php esc_html_e( 'Create Group', 'buddycommunity' ); ?>
		</button>
		<?php endif; ?>
	</div>

	<!-- Search bar -->
	<div style="margin-bottom:var(--bc-space-5)">
		<input
			type="search"
			class="bc-input"
			placeholder="<?php esc_attr_e( 'Search groups…', 'buddycommunity' ); ?>"
			x-model.debounce.400ms="searchQuery"
			x-on:input="searchGroups()">
	</div>

	<!-- Create Group modal -->
	<template x-if="showCreate">
		<div class="bc-modal-overlay" x-on:click.self="showCreate = false" role="dialog" aria-modal="true" aria-labelledby="bc-create-group-title">
			<div class="bc-modal bc-card">
				<h3 id="bc-create-group-title" style="margin-top:0"><?php esc_html_e( 'Create a New Group', 'buddycommunity' ); ?></h3>

				<div class="bc-form-row">
					<label class="bc-label"><?php esc_html_e( 'Group Name', 'buddycommunity' ); ?> <span aria-hidden="true">*</span></label>
					<input type="text" class="bc-input" x-model="newGroup.name" maxlength="100"
						placeholder="<?php esc_attr_e( 'e.g. WordPress Developers', 'buddycommunity' ); ?>">
				</div>

				<div class="bc-form-row">
					<label class="bc-label"><?php esc_html_e( 'Description', 'buddycommunity' ); ?></label>
					<textarea class="bc-textarea" x-model="newGroup.description" rows="3"
						placeholder="<?php esc_attr_e( 'What is this group about?', 'buddycommunity' ); ?>"></textarea>
				</div>

				<div class="bc-form-row">
					<label class="bc-label"><?php esc_html_e( 'Visibility', 'buddycommunity' ); ?></label>
					<select class="bc-select" x-model="newGroup.visibility">
						<option value="public"><?php esc_html_e( 'Public — anyone can find and join', 'buddycommunity' ); ?></option>
						<option value="private"><?php esc_html_e( 'Private — invite only', 'buddycommunity' ); ?></option>
					</select>
				</div>

				<p class="bc-text-error" x-show="createError" x-text="createError" style="color:var(--bc-error);font-size:var(--bc-text-sm)"></p>

				<div style="display:flex;gap:var(--bc-space-3);justify-content:flex-end;margin-top:var(--bc-space-5)">
					<button class="bc-btn bc-btn--secondary" x-on:click="showCreate = false"><?php esc_html_e( 'Cancel', 'buddycommunity' ); ?></button>
					<button class="bc-btn bc-btn--primary" :disabled="! newGroup.name.trim() || creating" x-on:click="createGroup()">
						<span x-show="! creating"><?php esc_html_e( 'Create Group', 'buddycommunity' ); ?></span>
						<span x-show="creating"><?php esc_html_e( 'Creating…', 'buddycommunity' ); ?></span>
					</button>
				</div>
			</div>
		</div>
	</template>

	<!-- Group cards grid -->
	<div style="display:grid;grid-template-columns:repeat(auto-fill,minmax(280px,1fr));gap:var(--bc-space-4)">

		<!-- Skeletons -->
		<template x-if="loading && groups.length === 0">
			<template x-for="n in 6" :key="n">
				<div class="bc-card bc-skeleton-card" aria-hidden="true">
					<div class="bc-skeleton" style="height:80px;border-radius:var(--bc-radius-md);margin-bottom:12px"></div>
					<div class="bc-skeleton bc-skeleton__line bc-skeleton__line--title"></div>
					<div class="bc-skeleton bc-skeleton__line" style="margin-top:8px"></div>
				</div>
			</template>
		</template>

		<!-- Group cards -->
		<template x-for="group in groups" :key="group.id">
			<div class="bc-card bc-group-card">
				<div class="bc-group-card__cover" :style="group.avatar_url ? 'background-image:url('+group.avatar_url+')' : ''">
					<template x-if="! group.avatar_url">
						<div class="bc-group-card__cover-fallback" :style="'background:' + groupColor(group.name)">
							<span x-text="group.name.charAt(0).toUpperCase()"></span>
						</div>
					</template>
				</div>
				<div class="bc-group-card__body">
					<h3 class="bc-group-card__name" x-text="group.name"></h3>
					<p class="bc-group-card__desc" x-text="group.description || '<?php esc_html_e( 'No description yet.', 'buddycommunity' ); ?>'"></p>
					<div class="bc-group-card__meta">
						<span>👥 <span x-text="group.member_count"></span> <?php esc_html_e( 'members', 'buddycommunity' ); ?></span>
						<span class="bc-group-card__vis" x-text="group.visibility === 'public' ? '🌍' : '🔒'"></span>
					</div>
					<a :href="'/groups/' + group.slug + '/'" class="bc-btn bc-btn--secondary bc-btn--sm" style="width:100%;margin-top:var(--bc-space-3)">
						<?php esc_html_e( 'View Group', 'buddycommunity' ); ?>
					</a>
				</div>
			</div>
		</template>
	</div>

	<!-- Empty state -->
	<template x-if="! loading && groups.length === 0">
		<div class="bc-empty-state">
			<svg width="64" height="64" viewBox="0 0 64 64" fill="none" aria-hidden="true">
				<circle cx="32" cy="32" r="30" stroke="var(--bc-border)" stroke-width="2"/>
				<path d="M20 28a6 6 0 1 1 12 0 6 6 0 0 1-12 0zM32 28a6 6 0 1 1 12 0 6 6 0 0 1-12 0z" stroke="var(--bc-primary)" stroke-width="2"/>
				<path d="M14 44c0-5.523 4.477-10 10-10h16c5.523 0 10 4.477 10 10" stroke="var(--bc-primary)" stroke-width="2" stroke-linecap="round"/>
			</svg>
			<h3><?php esc_html_e( 'No groups found', 'buddycommunity' ); ?></h3>
			<p><?php esc_html_e( 'Be the first to create a community group!', 'buddycommunity' ); ?></p>
		</div>
	</template>

	<!-- Load more -->
	<div x-intersect="loadMore()" x-show="nextCursor && ! loading" style="height:1px"></div>
</div>

<style>
.bc-group-card { padding: 0; overflow: hidden; }
.bc-group-card__cover { height: 72px; background: var(--bc-surface-alt); background-size: cover; background-position: center; position: relative; }
.bc-group-card__cover-fallback { position: absolute; inset: 0; display: flex; align-items: center; justify-content: center; font-size: 32px; font-weight: 700; color: #fff; }
.bc-group-card__body { padding: var(--bc-space-4); }
.bc-group-card__name { font-size: var(--bc-text-base); font-weight: 600; margin: 0 0 var(--bc-space-2); }
.bc-group-card__desc { font-size: var(--bc-text-sm); color: var(--bc-text-secondary); margin: 0 0 var(--bc-space-3); display: -webkit-box; -webkit-line-clamp: 2; -webkit-box-orient: vertical; overflow: hidden; }
.bc-group-card__meta { display: flex; justify-content: space-between; font-size: var(--bc-text-xs); color: var(--bc-text-muted); }
.bc-modal-overlay { position: fixed; inset: 0; background: rgba(0,0,0,.4); display: flex; align-items: center; justify-content: center; z-index: 9999; padding: var(--bc-space-4); }
.bc-modal { width: 100%; max-width: 480px; }
.bc-form-row { margin-bottom: var(--bc-space-4); }
.bc-label { display: block; font-size: var(--bc-text-sm); font-weight: 500; margin-bottom: var(--bc-space-2); }
</style>

<script>
function bcGroups() {
	return {
		groups:      [],
		loading:     false,
		nextCursor:  0,
		searchQuery: '',
		showCreate:  false,
		creating:    false,
		createError: '',
		newGroup:    { name: '', description: '', visibility: 'public' },
		restUrl:     '<?php echo esc_js( rest_url( BC_REST_NS ) ); ?>',
		nonce:       '<?php echo esc_js( wp_create_nonce( 'wp_rest' ) ); ?>',

		async init() { await this.load(); },

		async load( append = false ) {
			if ( this.loading ) return;
			this.loading = true;
			try {
				const params = new URLSearchParams({ per_page: 12 });
				if ( this.nextCursor ) params.append( 'cursor', this.nextCursor );
				if ( this.searchQuery ) params.append( 'search', this.searchQuery );

				const res  = await fetch( bcRest( this.restUrl, `/groups`, `${params}` ), { headers: { 'X-WP-Nonce': this.nonce } } );
				const json = await res.json();
				if ( json.success ) {
					this.groups     = append ? [ ...this.groups, ...json.data ] : json.data;
					this.nextCursor = json.meta?.next_cursor ?? null;
				}
			} finally { this.loading = false; }
		},

		async loadMore() { if ( this.nextCursor ) await this.load( true ); },

		async searchGroups() {
			this.nextCursor = 0;
			await this.load();
		},

		async createGroup() {
			this.creating    = true;
			this.createError = '';
			try {
				const res  = await fetch( `${this.restUrl}/groups`, {
					method:  'POST',
					headers: { 'Content-Type': 'application/json', 'X-WP-Nonce': this.nonce },
					body:    JSON.stringify( this.newGroup ),
				} );
				const json = await res.json();
				if ( json.success ) {
					this.groups.unshift( json.data );
					this.showCreate = false;
					this.newGroup   = { name: '', description: '', visibility: 'public' };
				} else {
					this.createError = json.message || '<?php esc_html_e( 'Failed to create group.', 'buddycommunity' ); ?>';
				}
			} finally { this.creating = false; }
		},

		groupColor( name ) {
			const colors = ['#5B6AF0','#F06B6B','#34C98A','#FFC857','#A78BFA','#F59E0B'];
			return colors[ name.charCodeAt(0) % colors.length ];
		},
	};
}
</script>
