<?php
/**
 * Template: Search Results Page
 *
 * Override: {theme}/buddycommunity/search/search.php
 *
 * @package BuddyCommunity
 */

if ( ! defined( 'ABSPATH' ) ) exit;

$bc_query    = sanitize_text_field( $_GET['q'] ?? '' );
$bc_rest_url = rest_url( BC_REST_NS );
$bc_nonce    = wp_create_nonce( 'wp_rest' );
?>
<div class="bc-wrap" id="bc-search-app"
	x-data="bcSearch('<?php echo esc_js( $bc_query ); ?>')"
	x-init="init()">

	<!-- Search bar -->
	<div style="margin-bottom:var(--bc-space-5)">
		<div class="bc-search-wrap">
			<span class="bc-search-icon" aria-hidden="true">🔍</span>
			<input type="search"
				class="bc-input bc-search-input"
				placeholder="<?php esc_attr_e( 'Search members, groups…', 'buddycommunity' ); ?>"
				x-model="query"
				x-on:input.debounce.400ms="search()"
				x-on:keydown.enter="search()"
				aria-label="<?php esc_attr_e( 'Search BuddyCommunity', 'buddycommunity' ); ?>">
		</div>

		<!-- Filter tabs -->
		<div style="display:flex;gap:var(--bc-space-2);margin-top:var(--bc-space-3)">
			<?php foreach ( [ 'all' => __( 'All', 'buddycommunity' ), 'members' => __( 'Members', 'buddycommunity' ), 'groups' => __( 'Groups', 'buddycommunity' ) ] as $bc_type => $bc_label ) : ?>
			<button class="bc-btn bc-btn--sm bc-btn--pill"
				:class="type === '<?php echo esc_attr( $bc_type ); ?>' ? 'bc-btn--primary' : 'bc-btn--secondary'"
				x-on:click="type = '<?php echo esc_attr( $bc_type ); ?>'; search()">
				<?php echo esc_html( $bc_label ); ?>
			</button>
			<?php endforeach; ?>
		</div>
	</div>

	<!-- Results area -->
	<template x-if="hasSearched">

		<!-- Loading -->
		<template x-if="loading">
			<div style="display:flex;flex-direction:column;gap:var(--bc-space-3)">
				<?php for ( $i = 0; $i < 4; $i++ ) : ?>
				<div class="bc-card bc-card--compact" aria-hidden="true">
					<div class="bc-skeleton-card">
						<div class="bc-skeleton bc-skeleton__circle" style="width:48px;height:48px;flex-shrink:0"></div>
						<div class="bc-skeleton__body">
							<div class="bc-skeleton bc-skeleton__line bc-skeleton__line--title"></div>
							<div class="bc-skeleton bc-skeleton__line bc-skeleton__line--short"></div>
						</div>
					</div>
				</div>
				<?php endfor; ?>
			</div>
		</template>

		<!-- Members section -->
		<template x-if="! loading && (type === 'all' || type === 'members') && results.members && results.members.length">
			<section aria-labelledby="bc-search-members-heading">
				<h3 id="bc-search-members-heading" style="font-size:var(--bc-text-sm);font-weight:600;color:var(--bc-text-muted);text-transform:uppercase;letter-spacing:0.05em;margin:0 0 var(--bc-space-3)">
					<?php esc_html_e( 'Members', 'buddycommunity' ); ?>
					<span style="font-weight:400" x-text="'(' + results.members.length + ')'"></span>
				</h3>
				<div style="display:flex;flex-direction:column;gap:var(--bc-space-2);margin-bottom:var(--bc-space-5)">
					<template x-for="member in results.members" :key="member.user_id">
						<a :href="'/members/' + member.username + '/'"
							class="bc-card bc-card--compact"
							style="display:flex;align-items:center;gap:var(--bc-space-3);text-decoration:none;color:inherit"
							:aria-label="member.name">
							<img :src="member.avatar_url" :alt="member.name"
								class="bc-avatar bc-avatar--lg"
								loading="lazy" width="56" height="56">
							<div style="flex:1;min-width:0">
								<div style="font-weight:600;font-size:var(--bc-text-base);white-space:nowrap;overflow:hidden;text-overflow:ellipsis" x-text="member.name"></div>
								<div style="font-size:var(--bc-text-sm);color:var(--bc-text-muted)" x-text="'@' + member.username"></div>
							</div>
							<span style="font-size:var(--bc-text-xs);color:var(--bc-primary)" aria-hidden="true">→</span>
						</a>
					</template>
				</div>
			</section>
		</template>

		<!-- Groups section -->
		<template x-if="! loading && (type === 'all' || type === 'groups') && results.groups && results.groups.length">
			<section aria-labelledby="bc-search-groups-heading">
				<h3 id="bc-search-groups-heading" style="font-size:var(--bc-text-sm);font-weight:600;color:var(--bc-text-muted);text-transform:uppercase;letter-spacing:0.05em;margin:0 0 var(--bc-space-3)">
					<?php esc_html_e( 'Groups', 'buddycommunity' ); ?>
					<span style="font-weight:400" x-text="'(' + results.groups.length + ')'"></span>
				</h3>
				<div style="display:flex;flex-direction:column;gap:var(--bc-space-2)">
					<template x-for="group in results.groups" :key="group.id">
						<a :href="'/groups/' + group.slug + '/'"
							class="bc-card bc-card--compact"
							style="display:flex;align-items:center;gap:var(--bc-space-3);text-decoration:none;color:inherit"
							:aria-label="group.name">
							<div style="width:56px;height:56px;border-radius:var(--bc-radius-md);background:var(--bc-primary);display:flex;align-items:center;justify-content:center;font-size:24px;font-weight:700;color:white;flex-shrink:0"
								x-text="group.name.charAt(0).toUpperCase()"></div>
							<div style="flex:1;min-width:0">
								<div style="font-weight:600;font-size:var(--bc-text-base);white-space:nowrap;overflow:hidden;text-overflow:ellipsis" x-text="group.name"></div>
								<div style="font-size:var(--bc-text-sm);color:var(--bc-text-muted)">
									👥 <span x-text="group.member_count"></span> <?php esc_html_e( 'members', 'buddycommunity' ); ?>
								</div>
							</div>
							<span style="font-size:var(--bc-text-xs);color:var(--bc-primary)" aria-hidden="true">→</span>
						</a>
					</template>
				</div>
			</section>
		</template>

		<!-- No results -->
		<template x-if="! loading && noResults">
			<div class="bc-empty-state">
				<div class="bc-empty-state__icon" aria-hidden="true">🔍</div>
				<h3><?php esc_html_e( 'No results found', 'buddycommunity' ); ?></h3>
				<p><?php esc_html_e( 'Try a different search term or browse all members.', 'buddycommunity' ); ?></p>
				<a href="<?php echo esc_url( get_option( 'bc_page_members' ) ? get_permalink( (int) get_option( 'bc_page_members' ) ) : home_url( '/members/' ) ); ?>" class="bc-btn bc-btn--secondary bc-btn--sm">
					<?php esc_html_e( 'Browse all members', 'buddycommunity' ); ?>
				</a>
			</div>
		</template>

	</template>

	<!-- Initial state (no search yet) -->
	<template x-if="! hasSearched && ! loading">
		<div class="bc-empty-state">
			<div class="bc-empty-state__icon" aria-hidden="true">🔍</div>
			<h3><?php esc_html_e( 'Search the community', 'buddycommunity' ); ?></h3>
			<p><?php esc_html_e( 'Find members, groups, and content.', 'buddycommunity' ); ?></p>
		</div>
	</template>

</div>

<script>
function bcSearch( initialQuery ) {
	return {
		query:      initialQuery || '',
		type:       'all',
		results:    {},
		loading:    false,
		hasSearched: false,
		noResults:  false,
		restUrl:    '<?php echo esc_js( rest_url( BC_REST_NS ) ); ?>',
		nonce:      '<?php echo esc_js( wp_create_nonce( 'wp_rest' ) ); ?>',

		async init() {
			if ( this.query ) await this.search();
		},

		async search() {
			const q = this.query.trim();
			if ( ! q ) { this.hasSearched = false; this.results = {}; return; }

			this.loading    = true;
			this.hasSearched = true;

			// Update URL.
			const url = new URL( window.location );
			url.searchParams.set( 'q', q );
			window.history.replaceState( null, '', url );

			try {
				const params = new URLSearchParams({ q, type: this.type, per_page: 10 });
				const r    = await fetch( bcRest( this.restUrl, `/search`, `${params}` ), { headers: { 'X-WP-Nonce': this.nonce } } );
				const json = await r.json();
				if ( json.success ) {
					this.results   = json.data;
					const total    = (json.data.members?.length || 0) + (json.data.groups?.length || 0);
					this.noResults = total === 0;
				}
			} catch(e) {} finally { this.loading = false; }
		},
	};
}
</script>
