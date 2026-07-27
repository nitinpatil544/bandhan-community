<?php
/**
 * Template: Members Directory
 *
 * Override: {theme}/buddycommunity/profile/members.php
 *
 * @package BuddyCommunity
 */

if ( ! defined( 'ABSPATH' ) ) exit;

$bc_rest_url = rest_url( BC_REST_NS );
$bc_nonce    = wp_create_nonce( 'wp_rest' );
?>
<div class="bc-wrap" id="bc-members-app"
	x-data="bcMembers()"
	x-init="init()">

	<!-- Header -->
	<div style="display:flex;align-items:center;justify-content:space-between;margin-bottom:var(--bc-space-5)">
		<h2 style="margin:0;font-size:var(--bc-text-xl);font-weight:700"><?php esc_html_e( 'Members', 'buddycommunity' ); ?></h2>
		<span style="font-size:var(--bc-text-sm);color:var(--bc-text-muted)" x-text="totalText"></span>
	</div>

	<!-- Search -->
	<div style="margin-bottom:var(--bc-space-5)">
		<div class="bc-search-wrap">
			<span class="bc-search-icon" aria-hidden="true">🔍</span>
			<input type="search"
				class="bc-input bc-search-input"
				placeholder="<?php esc_attr_e( 'Search members by name or username…', 'buddycommunity' ); ?>"
				x-model.debounce.400ms="query"
				x-on:input="search()"
				aria-label="<?php esc_attr_e( 'Search members', 'buddycommunity' ); ?>">
		</div>
	</div>

	<!-- Grid -->
	<div style="display:grid;grid-template-columns:repeat(auto-fill,minmax(200px,1fr));gap:var(--bc-space-4)">

		<!-- Skeletons -->
		<template x-if="loading && members.length === 0">
			<template x-for="n in 8" :key="n">
				<div class="bc-card bc-card--compact" style="text-align:center" aria-hidden="true">
					<div class="bc-skeleton bc-skeleton__circle" style="width:64px;height:64px;margin:0 auto var(--bc-space-3)"></div>
					<div class="bc-skeleton bc-skeleton__line bc-skeleton__line--title" style="margin:0 auto var(--bc-space-2);width:70%"></div>
					<div class="bc-skeleton bc-skeleton__line bc-skeleton__line--sub" style="margin:0 auto;width:50%"></div>
				</div>
			</template>
		</template>

		<!-- Member cards -->
		<template x-for="member in members" :key="member.user_id">
			<a :href="'/members/' + member.username + '/'"
				class="bc-card bc-card--compact"
				style="text-align:center;text-decoration:none;display:block;transition:transform var(--bc-duration-base) var(--bc-ease)"
				x-on:mouseenter="$el.style.transform='translateY(-2px)'"
				x-on:mouseleave="$el.style.transform=''"
				:aria-label="member.name">

				<img :src="member.avatar_url" :alt="member.name"
					class="bc-avatar bc-avatar--xl"
					style="margin:0 auto var(--bc-space-3)"
					loading="lazy" width="80" height="80">

				<div style="font-weight:600;font-size:var(--bc-text-sm);white-space:nowrap;overflow:hidden;text-overflow:ellipsis;color:var(--bc-text)" x-text="member.name"></div>
				<div style="font-size:var(--bc-text-xs);color:var(--bc-text-muted);margin-top:2px" x-text="'@' + member.username"></div>

				<div x-show="member.mutual_friends > 0"
					style="font-size:var(--bc-text-xs);color:var(--bc-text-secondary);margin-top:var(--bc-space-2)">
					<span x-text="member.mutual_friends"></span> <?php esc_html_e( 'mutual', 'buddycommunity' ); ?>
				</div>
			</a>
		</template>
	</div>

	<!-- Empty state -->
	<template x-if="! loading && members.length === 0">
		<div class="bc-empty-state">
			<div class="bc-empty-state__icon" aria-hidden="true">👥</div>
			<h3><?php esc_html_e( 'No members found', 'buddycommunity' ); ?></h3>
			<p x-show="query"><?php esc_html_e( 'Try a different search term.', 'buddycommunity' ); ?></p>
			<p x-show="! query"><?php esc_html_e( 'Be the first to join this community!', 'buddycommunity' ); ?></p>
		</div>
	</template>

	<!-- Load more -->
	<div x-intersect="loadMore()" x-show="nextPage && ! loading" aria-hidden="true" style="height:1px;margin-top:var(--bc-space-5)"></div>

	<!-- Loading -->
	<div x-show="loading && members.length > 0" style="text-align:center;padding:var(--bc-space-5)">
		<div class="bc-spinner" style="margin:0 auto" role="status">
			<span class="bc-sr-only"><?php esc_html_e( 'Loading members…', 'buddycommunity' ); ?></span>
		</div>
	</div>
</div>

<script>
function bcMembers() {
	return {
		members:   [],
		loading:   false,
		query:     '',
		nextPage:  1,
		total:     0,
		totalText: '',
		restUrl:   '<?php echo esc_js( rest_url( BC_REST_NS ) ); ?>',
		nonce:     '<?php echo esc_js( wp_create_nonce( 'wp_rest' ) ); ?>',

		async init() { await this.load(); },

		async load( append = false ) {
			if ( this.loading ) return;
			this.loading = true;
			try {
				const params = new URLSearchParams({ per_page: 20, page: this.nextPage });
				if ( this.query ) params.append( 'q', this.query );
				const r    = await fetch( bcRest( this.restUrl, `/search/members`, `${params}` ), { headers: { 'X-WP-Nonce': this.nonce } } );
				const json = await r.json();
				if ( json.success ) {
					this.members   = append ? [ ...this.members, ...json.data ] : json.data;
					this.nextPage  = json.data.length === 20 ? this.nextPage + 1 : null;
					this.totalText = this.members.length > 0
						? `${this.members.length}+ <?php esc_html_e( 'members', 'buddycommunity' ); ?>`
						: '';
				}
			} catch(e) {} finally { this.loading = false; }
		},

		async search() {
			this.nextPage = 1;
			this.members  = [];
			await this.load();
		},

		async loadMore() { if ( this.nextPage ) { this.nextPage; await this.load(true); } },
	};
}
</script>
