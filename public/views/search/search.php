<?php
/**
 * Template: Search Results Page
 *
 * Override: {theme}/bandhan-community/search/search.php
 *
 * @package Bandhan Community
 */

if ( ! defined( 'ABSPATH' ) ) exit;

$bndc_query    = sanitize_text_field( wp_unslash( $_GET['q'] ?? '' ) );
$bndc_rest_url = rest_url( BNDC_REST_NS );
$bndc_nonce    = wp_create_nonce( 'wp_rest' );
?>
<div class="bc-wrap" id="bc-search-app"
	x-data="bndcSearch('<?php echo esc_js( $bndc_query ); ?>')"
	x-init="init()">

	<!-- Search bar -->
	<div style="margin-bottom:var(--bc-space-5)">
		<div class="bc-search-wrap">
			<span class="bc-search-icon" aria-hidden="true"><?php bndc_icon( 'search', '', 16 ); ?></span>
			<input type="search"
				class="bc-input bc-search-input"
				placeholder="<?php esc_attr_e( 'Search members, groups, forum, posts…', 'bandhan-community' ); ?>"
				x-model="query"
				x-on:input.debounce.400ms="search()"
				x-on:keydown.enter="search()"
				aria-label="<?php esc_attr_e( 'Search Bandhan Community', 'bandhan-community' ); ?>">
		</div>

		<!-- Filter tabs -->
		<div style="display:flex;gap:var(--bc-space-2);margin-top:var(--bc-space-3);flex-wrap:wrap">
			<?php
			$bndc_search_tabs = [
				'all'     => __( 'All', 'bandhan-community' ),
				'members' => __( 'Members', 'bandhan-community' ),
				'groups'  => __( 'Groups', 'bandhan-community' ),
				'forum'   => __( 'Forum', 'bandhan-community' ),
				'feed'    => __( 'Posts', 'bandhan-community' ),
				'events'  => __( 'Events', 'bandhan-community' ),
			];
			foreach ( $bndc_search_tabs as $bndc_type => $bndc_label ) :
			?>
			<button class="bc-btn bc-btn--sm bc-btn--pill"
				:class="type === '<?php echo esc_attr( $bndc_type ); ?>' ? 'bc-btn--primary' : 'bc-btn--secondary'"
				x-on:click="type = '<?php echo esc_attr( $bndc_type ); ?>'; search()">
				<?php echo esc_html( $bndc_label ); ?>
			</button>
			<?php endforeach; ?>
		</div>
	</div>

	<!-- Results area -->
	<div x-show="hasSearched">

		<!-- Loading -->
		<template x-if="loading">
			<div style="display:flex;flex-direction:column;gap:var(--bc-space-3)">
				<?php for ( $bndc_i = 0; $bndc_i < 4; $bndc_i++ ) : ?>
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
					<?php esc_html_e( 'Members', 'bandhan-community' ); ?>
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
							<span style="color:var(--bc-primary)" aria-hidden="true"><?php bndc_icon( 'arrow-right', '', 16 ); ?></span>
						</a>
					</template>
				</div>
			</section>
		</template>

		<!-- Groups section -->
		<template x-if="! loading && (type === 'all' || type === 'groups') && results.groups && results.groups.length">
			<section aria-labelledby="bc-search-groups-heading">
				<h3 id="bc-search-groups-heading" style="font-size:var(--bc-text-sm);font-weight:600;color:var(--bc-text-muted);text-transform:uppercase;letter-spacing:0.05em;margin:0 0 var(--bc-space-3)">
					<?php esc_html_e( 'Groups', 'bandhan-community' ); ?>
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
									<?php bndc_icon( 'users', '', 14 ); ?> <span x-text="group.member_count"></span> <?php esc_html_e( 'members', 'bandhan-community' ); ?>
								</div>
							</div>
							<span style="color:var(--bc-primary)" aria-hidden="true"><?php bndc_icon( 'arrow-right', '', 16 ); ?></span>
						</a>
					</template>
				</div>
			</section>
		</template>

		<!-- Forum section -->
		<template x-if="! loading && (type === 'all' || type === 'forum') && results.forum && results.forum.length">
			<section aria-labelledby="bc-search-forum-heading">
				<h3 id="bc-search-forum-heading" style="font-size:var(--bc-text-sm);font-weight:600;color:var(--bc-text-muted);text-transform:uppercase;letter-spacing:0.05em;margin:0 0 var(--bc-space-3)">
					<?php esc_html_e( 'Forum', 'bandhan-community' ); ?>
					<span style="font-weight:400" x-text="'(' + results.forum.length + ')'"></span>
				</h3>
				<div style="display:flex;flex-direction:column;gap:var(--bc-space-2);margin-bottom:var(--bc-space-5)">
					<template x-for="topic in results.forum" :key="topic.id">
						<a :href="topic.url"
							class="bc-card bc-card--compact"
							style="display:flex;align-items:center;gap:var(--bc-space-3);text-decoration:none;color:inherit"
							:aria-label="topic.title">
							<span aria-hidden="true" style="width:48px;height:48px;border-radius:var(--bc-radius-md);background:var(--bc-primary-faint);color:var(--bc-primary);display:flex;align-items:center;justify-content:center;flex-shrink:0"><?php bndc_icon( 'comment', '', 20 ); ?></span>
							<div style="flex:1;min-width:0">
								<div style="font-weight:600;font-size:var(--bc-text-base);white-space:nowrap;overflow:hidden;text-overflow:ellipsis" x-text="topic.title"></div>
								<div style="font-size:var(--bc-text-sm);color:var(--bc-text-muted);white-space:nowrap;overflow:hidden;text-overflow:ellipsis" x-text="topic.snippet"></div>
								<div style="font-size:var(--bc-text-xs);color:var(--bc-text-muted);margin-top:2px" x-text="topic.forum_name + ' · ' + topic.reply_count + ' <?php echo esc_js( __( 'replies', 'bandhan-community' ) ); ?>'"></div>
							</div>
							<span style="color:var(--bc-primary)" aria-hidden="true"><?php bndc_icon( 'arrow-right', '', 16 ); ?></span>
						</a>
					</template>
				</div>
			</section>
		</template>

		<!-- Posts (activity feed) section -->
		<template x-if="! loading && (type === 'all' || type === 'feed') && results.feed && results.feed.length">
			<section aria-labelledby="bc-search-feed-heading">
				<h3 id="bc-search-feed-heading" style="font-size:var(--bc-text-sm);font-weight:600;color:var(--bc-text-muted);text-transform:uppercase;letter-spacing:0.05em;margin:0 0 var(--bc-space-3)">
					<?php esc_html_e( 'Posts', 'bandhan-community' ); ?>
					<span style="font-weight:400" x-text="'(' + results.feed.length + ')'"></span>
				</h3>
				<div style="display:flex;flex-direction:column;gap:var(--bc-space-2);margin-bottom:var(--bc-space-5)">
					<template x-for="post in results.feed" :key="post.id">
						<a :href="post.url"
							class="bc-card bc-card--compact"
							style="display:flex;align-items:center;gap:var(--bc-space-3);text-decoration:none;color:inherit"
							:aria-label="post.snippet">
							<img :src="post.avatar_url" :alt="post.author_name"
								class="bc-avatar bc-avatar--lg"
								loading="lazy" width="48" height="48" style="flex-shrink:0">
							<div style="flex:1;min-width:0">
								<div style="font-weight:600;font-size:var(--bc-text-base)" x-text="post.author_name"></div>
								<div style="font-size:var(--bc-text-sm);color:var(--bc-text-muted);white-space:nowrap;overflow:hidden;text-overflow:ellipsis" x-text="post.snippet"></div>
							</div>
							<span style="color:var(--bc-primary)" aria-hidden="true"><?php bndc_icon( 'arrow-right', '', 16 ); ?></span>
						</a>
					</template>
				</div>
			</section>
		</template>

		<!-- Events section (Pro) -->
		<template x-if="! loading && (type === 'all' || type === 'events') && results.events && results.events.length">
			<section aria-labelledby="bc-search-events-heading">
				<h3 id="bc-search-events-heading" style="font-size:var(--bc-text-sm);font-weight:600;color:var(--bc-text-muted);text-transform:uppercase;letter-spacing:0.05em;margin:0 0 var(--bc-space-3)">
					<?php esc_html_e( 'Events', 'bandhan-community' ); ?>
					<span style="font-weight:400" x-text="'(' + results.events.length + ')'"></span>
				</h3>
				<div style="display:flex;flex-direction:column;gap:var(--bc-space-2);margin-bottom:var(--bc-space-5)">
					<template x-for="event in results.events" :key="event.id">
						<a :href="event.url"
							class="bc-card bc-card--compact"
							style="display:flex;align-items:center;gap:var(--bc-space-3);text-decoration:none;color:inherit"
							:aria-label="event.title">
							<span aria-hidden="true" style="width:48px;height:48px;border-radius:var(--bc-radius-md);background:var(--bc-primary-faint);color:var(--bc-primary);display:flex;align-items:center;justify-content:center;flex-shrink:0"><?php bndc_icon( 'calendar', '', 20 ); ?></span>
							<div style="flex:1;min-width:0">
								<div style="font-weight:600;font-size:var(--bc-text-base);white-space:nowrap;overflow:hidden;text-overflow:ellipsis" x-text="event.title"></div>
								<div style="font-size:var(--bc-text-sm);color:var(--bc-text-muted)" x-text="$timeAgo ? $timeAgo(event.start_at) : event.start_at"></div>
							</div>
							<span style="color:var(--bc-primary)" aria-hidden="true"><?php bndc_icon( 'arrow-right', '', 16 ); ?></span>
						</a>
					</template>
				</div>
			</section>
		</template>

		<!-- No results -->
		<template x-if="! loading && noResults">
			<div class="bc-empty-state">
				<div class="bc-empty-state__icon" aria-hidden="true"><?php bndc_icon( 'search', '', 40 ); ?></div>
				<h3><?php esc_html_e( 'No results found', 'bandhan-community' ); ?></h3>
				<p><?php esc_html_e( 'Try a different search term or browse all members.', 'bandhan-community' ); ?></p>
				<a href="<?php echo esc_url( get_option( 'bndc_page_members' ) ? get_permalink( (int) get_option( 'bndc_page_members' ) ) : home_url( '/members/' ) ); ?>" class="bc-btn bc-btn--secondary bc-btn--sm">
					<?php esc_html_e( 'Browse all members', 'bandhan-community' ); ?>
				</a>
			</div>
		</template>

	</div>

	<!-- Initial state (no search yet) -->
	<template x-if="! hasSearched && ! loading">
		<div class="bc-empty-state">
			<div class="bc-empty-state__icon" aria-hidden="true"><?php bndc_icon( 'search', '', 40 ); ?></div>
			<h3><?php esc_html_e( 'Search the community', 'bandhan-community' ); ?></h3>
			<p><?php esc_html_e( 'Find members, groups, forum topics, and posts.', 'bandhan-community' ); ?></p>
		</div>
	</template>

</div>

<?php bndc_inline_start(); ?>
function bndcSearch( initialQuery ) {
	return {
		query:      initialQuery || '',
		type:       'all',
		results:    {},
		loading:    false,
		hasSearched: false,
		noResults:  false,
		restUrl:    '<?php echo esc_js( rest_url( BNDC_REST_NS ) ); ?>',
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
				// per_page is intentionally omitted — the server falls back to the
				// "Results per section" value from Settings → Search.
				const params = new URLSearchParams({ q, type: this.type });
				const r    = await fetch( bndcRest( this.restUrl, `/search`, `${params}` ), { headers: { 'X-WP-Nonce': this.nonce } } );
				const json = await r.json();
				if ( json.success ) {
					this.results   = json.data;
					const total    = ( json.data.members?.length || 0 ) + ( json.data.groups?.length || 0 )
						+ ( json.data.forum?.length || 0 ) + ( json.data.feed?.length || 0 ) + ( json.data.events?.length || 0 );
					this.noResults = total === 0;
				}
			} catch(e) {} finally { this.loading = false; }
		},
	};
}
<?php bndc_inline_end( 'script' ); ?>