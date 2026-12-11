<?php
/**
 * Template: Groups Directory
 *
 * Override: {theme}/bandhan-community/groups/groups.php
 *
 * @package Bandhan Community
 */

if ( ! defined( 'ABSPATH' ) ) exit;

$bndc_current_user_id = bndc_current_user_id();
?>
<div id="bc-groups-app"
	class="bc-wrap bc-dir"
	x-data="bndcGroups()"
	x-init="init()">

	<!-- ── Page Header ──────────────────────────────────────────────────── -->
	<div class="bc-dir__header">
		<div class="bc-dir__header-left">
			<h2 class="bc-dir__title"><?php esc_html_e( 'Groups', 'bandhan-community' ); ?></h2>
			<?php
			/*
			 * Cloaked, not server-rendered. The total comes from the same REST
			 * call that fills the list and genuinely is not known at render
			 * time, so there is nothing truthful to print — and without the
			 * cloak the heading painted a bare " groups" with no number in
			 * front of it until the request resolved.
			 */
			?>
			<span class="bc-dir__count" x-show="total > 0" x-cloak>
				<span x-text="total.toLocaleString()"></span>
				<?php esc_html_e( 'groups', 'bandhan-community' ); ?>
			</span>
		</div>

		<div class="bc-dir__header-right">
			<!-- Search -->
			<div class="bc-dir__search-wrap">
				<svg class="bc-dir__search-icon" width="16" height="16" viewBox="0 0 20 20" fill="none" aria-hidden="true">
					<circle cx="9" cy="9" r="6" stroke="currentColor" stroke-width="1.75"/>
					<path d="M13.5 13.5 18 18" stroke="currentColor" stroke-width="1.75" stroke-linecap="round"/>
				</svg>
				<input
					type="search"
					class="bc-dir__search-input"
					placeholder="<?php esc_attr_e( 'Search groups…', 'bandhan-community' ); ?>"
					x-model.debounce.400ms="searchQuery"
					x-on:input="searchGroups()"
					aria-label="<?php esc_attr_e( 'Search groups', 'bandhan-community' ); ?>">
			</div>

			<?php if ( is_user_logged_in() ) : ?>
			<!-- Create button -->
			<button class="bc-btn bc-btn--primary bc-btn--sm bc-dir__create-btn" x-on:click="showCreate = true">
				<svg width="14" height="14" viewBox="0 0 20 20" fill="none" aria-hidden="true">
					<path d="M10 4v12M4 10h12" stroke="currentColor" stroke-width="2" stroke-linecap="round"/>
				</svg>
				<?php esc_html_e( 'Create Group', 'bandhan-community' ); ?>
			</button>
			<?php endif; ?>
		</div>
	</div>

	<!-- ── Sort Tabs ────────────────────────────────────────────────────── -->
	<div class="bc-dir__tabs" role="tablist" aria-label="<?php esc_attr_e( 'Filter groups', 'bandhan-community' ); ?>">
		<template x-for="tab in tabs" :key="tab.key">
			<button
				class="bc-dir__tab"
				:class="{ 'bc-dir__tab--active': activeTab === tab.key }"
				role="tab"
				:aria-selected="activeTab === tab.key"
				x-on:click="setTab(tab.key)"
				x-text="tab.label">
			</button>
		</template>
	</div>

	<!-- ── Group Type Filter ────────────────────────────────────────────────
	     Gated three ways, cheapest check first: the admin toggle, then Pro,
	     then (client-side) whether any type actually exists — so a site with
	     the module enabled but no types defined still sees no empty row.
	     The type badges already shown on each card are what this filters by. -->
	<?php if ( get_option( 'bndc_group_type_filter', true ) && function_exists( 'bndc_is_pro' ) && bndc_is_pro() ) : ?>
	<div class="bc-dir__tabs bc-dir__tabs--types" x-show="groupTypes.length > 0" x-cloak
		role="group" aria-label="<?php esc_attr_e( 'Filter groups by type', 'bandhan-community' ); ?>">
		<button
			type="button"
			class="bc-dir__tab bc-dir__tab--type"
			:class="{ 'bc-dir__tab--active': activeType === 0 }"
			:aria-pressed="activeType === 0"
			x-on:click="setType(0)">
			<?php esc_html_e( 'All Types', 'bandhan-community' ); ?>
		</button>
		<template x-for="gt in groupTypes" :key="gt.id">
			<button
				type="button"
				class="bc-dir__tab bc-dir__tab--type"
				:class="{ 'bc-dir__tab--active': activeType === gt.id }"
				:aria-pressed="activeType === gt.id"
				x-on:click="setType(gt.id)">
				<span x-show="gt.icon" x-text="gt.icon + ' '" aria-hidden="true"></span><span x-text="gt.name"></span>
			</button>
		</template>
	</div>
	<?php endif; ?>

	<!-- ── Groups Grid ──────────────────────────────────────────────────── -->
	<div class="bc-group-grid">

		<!-- Skeletons -->
		<template x-if="loading && groups.length === 0">
			<template x-for="n in 9" :key="'sk-' + n">
				<div class="bc-group-card bc-group-card--skeleton" aria-hidden="true">
					<div class="bc-group-card__cover bc-skeleton--block"></div>
					<div class="bc-group-card__body">
						<div class="bc-group-card__icon-wrap">
							<div class="bc-skeleton bc-skeleton--circle" style="width:52px;height:52px"></div>
						</div>
						<div class="bc-skeleton bc-skeleton--line" style="width:65%;margin:8px 0 6px"></div>
						<div class="bc-skeleton bc-skeleton--line" style="width:90%;margin-bottom:4px;height:10px"></div>
						<div class="bc-skeleton bc-skeleton--line" style="width:75%;margin-bottom:16px;height:10px"></div>
						<div class="bc-skeleton bc-skeleton--line" style="width:100%;height:32px;border-radius:6px"></div>
					</div>
				</div>
			</template>
		</template>

		<!-- Group Cards -->
		<template x-for="(group, gi) in groups" :key="group.id">
			<div class="bc-group-card">

				<!-- Cover photo -->
				<div class="bc-group-card__cover"
					:style="group.cover_url
						? { backgroundImage: 'url(' + group.cover_url + ')' }
						: { background: groupColor(group.id || gi) }">

					<!-- Visibility badge -->
					<span class="bc-group-card__vis-badge"
						:class="group.visibility === 'private' ? 'bc-group-card__vis-badge--private' : 'bc-group-card__vis-badge--public'">
						<template x-if="group.visibility === 'private'">
							<span>
								<svg width="10" height="10" viewBox="0 0 16 16" fill="none" aria-hidden="true"><rect x="3" y="7" width="10" height="8" rx="1.5" stroke="currentColor" stroke-width="1.5"/><path d="M5 7V5a3 3 0 0 1 6 0v2" stroke="currentColor" stroke-width="1.5" stroke-linecap="round"/></svg>
								<?php esc_html_e( 'Private', 'bandhan-community' ); ?>
							</span>
						</template>
						<template x-if="group.visibility !== 'private'">
							<span>
								<svg width="10" height="10" viewBox="0 0 16 16" fill="none" aria-hidden="true"><circle cx="8" cy="8" r="6" stroke="currentColor" stroke-width="1.5"/><path d="M8 2c0 0-3 2.5-3 6s3 6 3 6M8 2c0 0 3 2.5 3 6s-3 6-3 6M2 8h12" stroke="currentColor" stroke-width="1.5" stroke-linecap="round"/></svg>
								<?php esc_html_e( 'Public', 'bandhan-community' ); ?>
							</span>
						</template>
					</span>
				</div>

				<!-- Group icon (avatar overlapping cover) -->
				<div class="bc-group-card__body">
					<div class="bc-group-card__icon-wrap">
						<template x-if="group.avatar_url">
							<img
								:src="group.avatar_url"
								:alt="group.name"
								class="bc-group-card__icon"
								width="52" height="52"
								loading="lazy">
						</template>
						<template x-if="! group.avatar_url">
							<div class="bc-group-card__icon bc-group-card__icon--fallback"
								:style="'background:' + groupColor(group.name)">
								<span x-text="group.name.charAt(0).toUpperCase()"></span>
							</div>
						</template>
					</div>

					<!-- Name -->
					<h3 class="bc-group-card__name">
						<a :href="'/groups/' + group.slug + '/'" x-text="group.name"></a>
					</h3>

					<!-- Group type badge (Pro, shown when enabled in Settings) -->
					<?php if ( get_option( 'bndc_show_group_types', true ) && function_exists( 'bndc_is_pro' ) && bndc_is_pro() ) : ?>
					<div x-show="group.type" x-cloak style="margin:4px 0 2px">
						<span class="bc-type-badge"
							:style="'background:' + group.type?.color + '20;color:' + group.type?.color + ';border-color:' + group.type?.color + '60'">
							<span x-show="group.type?.icon" x-text="group.type?.icon + ' '" aria-hidden="true"></span><span x-text="group.type?.name"></span>
						</span>
					</div>
					<?php endif; ?>

					<!-- Description -->
					<p class="bc-group-card__desc"
						x-text="group.description || '<?php esc_html_e( 'No description yet.', 'bandhan-community' ); ?>'">
					</p>

					<!-- Meta: members + posts -->
					<div class="bc-group-card__meta">
						<span class="bc-group-card__meta-item">
							<svg width="13" height="13" viewBox="0 0 20 20" fill="none" aria-hidden="true">
								<circle cx="8" cy="7" r="3" stroke="currentColor" stroke-width="1.5"/>
								<circle cx="14" cy="7" r="3" stroke="currentColor" stroke-width="1.5"/>
								<path d="M2 17c0-3.314 2.686-6 6-6M12 11c3.314 0 6 2.686 6 6" stroke="currentColor" stroke-width="1.5" stroke-linecap="round"/>
							</svg>
							<span x-text="(group.member_count || 0).toLocaleString()"></span>
							<?php esc_html_e( 'members', 'bandhan-community' ); ?>
						</span>
						<span class="bc-group-card__meta-item" x-show="group.post_count > 0">
							<svg width="13" height="13" viewBox="0 0 20 20" fill="none" aria-hidden="true">
								<path d="M4 4h12v10H4zM7 17h6" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round"/>
							</svg>
							<span x-text="(group.post_count || 0).toLocaleString()"></span>
							<?php esc_html_e( 'posts', 'bandhan-community' ); ?>
						</span>
					</div>

					<!-- Action buttons -->
					<div class="bc-group-card__actions">
						<a
							:href="'/groups/' + group.slug + '/'"
							class="bc-btn bc-btn--ghost bc-btn--sm bc-group-card__view-btn">
							<?php esc_html_e( 'View', 'bandhan-community' ); ?>
						</a>

						<?php if ( is_user_logged_in() ) : ?>
						<button
							class="bc-btn bc-btn--sm bc-group-card__join-btn"
							:class="{
								'bc-btn--primary':   ! group.is_member,
								'bc-btn--secondary': group.is_member,
							}"
							:disabled="group._loading"
							x-on:click="toggleMember(group)"
							x-show="group.creator_id !== <?php echo (int) $bndc_current_user_id; ?>">
							<span x-show="! group._loading">
								<template x-if="group.is_member">
									<span>
										<svg width="12" height="12" viewBox="0 0 20 20" fill="none" aria-hidden="true"><path d="M4 10l4 4 8-8" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"/></svg>
										<?php esc_html_e( 'Joined', 'bandhan-community' ); ?>
									</span>
								</template>
								<template x-if="! group.is_member">
									<span>
										<svg width="12" height="12" viewBox="0 0 20 20" fill="none" aria-hidden="true"><path d="M10 4v12M4 10h12" stroke="currentColor" stroke-width="2" stroke-linecap="round"/></svg>
										<?php esc_html_e( 'Join', 'bandhan-community' ); ?>
									</span>
								</template>
							</span>
							<span x-show="group._loading">
								<span class="bc-spinner bc-spinner--xs" role="status"></span>
							</span>
						</button>
						<?php endif; ?>
					</div>

				</div><!-- /.bc-group-card__body -->
			</div><!-- /.bc-group-card -->
		</template>

	</div><!-- /.bc-group-grid -->

	<!-- ── Empty State ──────────────────────────────────────────────────── -->
	<template x-if="! loading && groups.length === 0">
		<div class="bc-empty-state">
			<svg class="bc-empty-state__icon" width="64" height="64" viewBox="0 0 64 64" fill="none" aria-hidden="true">
				<circle cx="32" cy="32" r="30" stroke="var(--bc-border)" stroke-width="2"/>
				<circle cx="23" cy="27" r="6" stroke="var(--bc-primary-light)" stroke-width="2"/>
				<circle cx="41" cy="27" r="6" stroke="var(--bc-primary)" stroke-width="2"/>
				<path d="M11 47c0-6.627 5.373-12 12-12M41 35c6.627 0 12 5.373 12 12" stroke="var(--bc-primary)" stroke-width="2" stroke-linecap="round"/>
			</svg>
			<h3><?php esc_html_e( 'No groups found', 'bandhan-community' ); ?></h3>
			<p x-show="searchQuery"><?php esc_html_e( 'Try a different search term.', 'bandhan-community' ); ?></p>
			<p x-show="! searchQuery"><?php esc_html_e( 'Be the first to create a community group!', 'bandhan-community' ); ?></p>
			<?php if ( is_user_logged_in() ) : ?>
			<button class="bc-btn bc-btn--primary" x-on:click="showCreate = true" x-show="! searchQuery" style="margin-top:var(--bc-space-4)">
				<?php esc_html_e( '+ Create the first group', 'bandhan-community' ); ?>
			</button>
			<?php endif; ?>
		</div>
	</template>

	<!-- Load more (admin setting: infinite scroll or button; Settings → Feed → Feed pagination) -->
	<?php if ( 'button' === get_option( 'bndc_feed_pagination', 'infinite' ) ) : ?>
	<div class="bc-load-more bc-load-more--button bc-load-more--dir" x-show="nextCursor && ! loading">
		<button type="button" class="bc-btn bc-btn--secondary" x-on:click="loadMore()"><?php esc_html_e( 'Load more groups', 'bandhan-community' ); ?></button>
	</div>
	<?php else : ?>
	<div class="bc-load-more bc-load-more--dir" x-intersect="loadMore()" x-show="nextCursor && ! loading" aria-hidden="true"></div>
	<?php endif; ?>

	<!-- ── Bottom Loader ────────────────────────────────────────────────── -->
	<div x-show="loading && groups.length > 0" class="bc-dir__loader" role="status">
		<div class="bc-spinner"></div>
		<span class="bc-sr-only"><?php esc_html_e( 'Loading more groups…', 'bandhan-community' ); ?></span>
	</div>

	<!-- ── Create Group Modal ───────────────────────────────────────────── -->
	<?php if ( is_user_logged_in() ) : ?>
	<template x-if="showCreate">
		<div
			class="bc-overlay"
			x-on:click.self="showCreate = false"
			x-on:keydown.escape.window="showCreate = false"
			role="dialog"
			aria-modal="true"
			aria-labelledby="bc-create-group-title">
			<div class="bc-modal">

				<!-- Modal header -->
				<div class="bc-modal__header">
					<h3 id="bc-create-group-title" class="bc-modal__title">
						<?php esc_html_e( 'Create a New Group', 'bandhan-community' ); ?>
					</h3>
					<button
						class="bc-modal__close"
						x-on:click="showCreate = false"
						aria-label="<?php esc_attr_e( 'Close', 'bandhan-community' ); ?>">
						<?php bndc_icon( 'x', '', 18 ); ?>
					</button>
				</div>

				<div class="bc-modal__body">

				<!-- Group Name -->
				<div class="bc-form-row">
					<label class="bc-label" for="bc-group-name">
						<?php esc_html_e( 'Group Name', 'bandhan-community' ); ?>
						<span class="bc-label__required" aria-hidden="true">*</span>
					</label>
					<input
						id="bc-group-name"
						type="text"
						class="bc-input"
						x-model="newGroup.name"
						maxlength="100"
						placeholder="<?php esc_attr_e( 'e.g. WordPress Developers', 'bandhan-community' ); ?>"
						x-ref="groupNameInput">
				</div>

				<!-- Description -->
				<div class="bc-form-row">
					<label class="bc-label" for="bc-group-desc">
						<?php esc_html_e( 'Description', 'bandhan-community' ); ?>
					</label>
					<textarea
						id="bc-group-desc"
						class="bc-textarea"
						x-model="newGroup.description"
						rows="3"
						maxlength="500"
						placeholder="<?php esc_attr_e( 'What is this group about?', 'bandhan-community' ); ?>">
					</textarea>
					<span class="bc-input-hint" x-text="(newGroup.description || '').length + ' / 500'"></span>
				</div>

				<!-- Visibility -->
				<div class="bc-form-row">
					<label class="bc-label"><?php esc_html_e( 'Visibility', 'bandhan-community' ); ?></label>
					<div class="bc-radio-group">
						<label class="bc-radio-option" :class="{ 'bc-radio-option--active': newGroup.visibility === 'public' }">
							<input type="radio" name="bndc_group_visibility" value="public" x-model="newGroup.visibility" class="bc-sr-only">
							<div class="bc-radio-option__icon">
								<svg width="18" height="18" viewBox="0 0 20 20" fill="none" aria-hidden="true">
									<circle cx="10" cy="10" r="8" stroke="currentColor" stroke-width="1.5"/>
									<path d="M10 2c0 0-4 3-4 8s4 8 4 8M10 2c0 0 4 3 4 8s-4 8-4 8M2 10h16" stroke="currentColor" stroke-width="1.5" stroke-linecap="round"/>
								</svg>
							</div>
							<div>
								<div class="bc-radio-option__label"><?php esc_html_e( 'Public', 'bandhan-community' ); ?></div>
								<div class="bc-radio-option__desc"><?php esc_html_e( 'Anyone can find and join', 'bandhan-community' ); ?></div>
							</div>
						</label>
						<label class="bc-radio-option" :class="{ 'bc-radio-option--active': newGroup.visibility === 'private' }">
							<input type="radio" name="bndc_group_visibility" value="private" x-model="newGroup.visibility" class="bc-sr-only">
							<div class="bc-radio-option__icon">
								<svg width="18" height="18" viewBox="0 0 20 20" fill="none" aria-hidden="true">
									<rect x="4" y="9" width="12" height="9" rx="1.5" stroke="currentColor" stroke-width="1.5"/>
									<path d="M7 9V7a3 3 0 0 1 6 0v2" stroke="currentColor" stroke-width="1.5" stroke-linecap="round"/>
								</svg>
							</div>
							<div>
								<div class="bc-radio-option__label"><?php esc_html_e( 'Private', 'bandhan-community' ); ?></div>
								<div class="bc-radio-option__desc"><?php esc_html_e( 'Invite only — hidden from search', 'bandhan-community' ); ?></div>
							</div>
						</label>
					</div>
				</div>

				<!-- Error -->
				<div class="bc-notice bc-notice--error bc-notice--sm"
					x-show="createError"
					x-text="createError"
					role="alert"
					aria-live="polite">
				</div>

				</div><!-- /.bc-modal__body -->

				<!-- Footer actions -->
				<div class="bc-modal__footer">
					<button class="bc-btn bc-btn--ghost" x-on:click="showCreate = false">
						<?php esc_html_e( 'Cancel', 'bandhan-community' ); ?>
					</button>
					<button
						class="bc-btn bc-btn--primary"
						:disabled="! newGroup.name.trim() || creating"
						x-on:click="createGroup()">
						<span x-show="! creating"><?php esc_html_e( 'Create Group', 'bandhan-community' ); ?></span>
						<span x-show="creating">
							<span class="bc-spinner bc-spinner--xs" role="status"></span>
							<?php esc_html_e( 'Creating…', 'bandhan-community' ); ?>
						</span>
					</button>
				</div>

			</div><!-- /.bc-modal -->
		</div><!-- /.bc-modal-overlay -->
	</template>
	<?php endif; ?>

</div><!-- /#bc-groups-app -->

<?php bndc_inline_start(); ?>
.bc-type-badge{display:inline-flex;align-items:center;gap:3px;font-size:11px;font-weight:600;padding:2px 8px;border-radius:20px;border:1px solid transparent;line-height:1.6;white-space:nowrap}
<?php bndc_inline_end( 'style' ); ?>
<?php bndc_inline_start(); ?>
function bndcGroups() {
	return {
		// Deterministic cover colour. Accepts a numeric id (distinct per group,
		// even for identical names) or falls back to hashing a string.
		//
		// The palette is printed by bndc_group_palette() rather than written here,
		// because the single group page has to generate the same colour in PHP.
		// Two hand-kept copies had already drifted — a group showed gold in this
		// list and purple on its own page — so there is now one list, and the
		// hash below is mirrored by bndc_group_color().
		groupColor( seed ) {
			const palette = <?php echo wp_json_encode( array_values( bndc_group_palette() ) ); ?>;
			let n;
			if ( typeof seed === 'number' ) {
				n = seed;
			} else {
				const s = String( seed || '' );
				n = 0;
				for ( let i = 0; i < s.length; i++ ) n = ( n * 31 + s.charCodeAt(i) ) >>> 0;
			}
			return palette[ Math.abs( n ) % palette.length ];
		},
		groups:      [],
		loading:     false,
		nextCursor:  null,
		searchQuery: '',
		activeTab:   'all',
		total:       0,
		showCreate:  false,
		creating:    false,
		createError: '',
		newGroup:    { name: '', description: '', visibility: 'public' },

		// Group types (Pro). Empty on a site without the module, which keeps
		// the filter row hidden — see x-show on .bc-dir__tabs--types.
		groupTypes:  [],
		activeType:  0,
		// Mirrors the "Group type filter" admin toggle. When off, the markup
		// above is never printed, so skip fetching the types altogether.
		typeFilterEnabled: <?php echo ( get_option( 'bndc_group_type_filter', true ) && function_exists( 'bndc_is_pro' ) && bndc_is_pro() ) ? 'true' : 'false'; ?>,

		tabs: [
			{ key: 'all',     label: '<?php esc_html_e( 'All Groups', 'bandhan-community' ); ?>' },
			{ key: 'popular', label: '<?php esc_html_e( 'Popular', 'bandhan-community' ); ?>' },
			{ key: 'newest',  label: '<?php esc_html_e( 'Newest', 'bandhan-community' ); ?>' },
			<?php if ( is_user_logged_in() ) : ?>
			{ key: 'mine',    label: '<?php esc_html_e( 'My Groups', 'bandhan-community' ); ?>' },
			<?php endif; ?>
		],

		restUrl: '<?php echo esc_js( rest_url( BNDC_REST_NS ) ); ?>',
		nonce:   '<?php echo esc_js( wp_create_nonce( 'wp_rest' ) ); ?>',

		async init() {
			// Types are optional and non-blocking: the group list must render
			// even if this endpoint is absent (free-only site) or fails.
			this.loadTypes();
			await this.load();
		},

		async loadTypes() {
			if ( ! this.typeFilterEnabled ) return;
			try {
				const res  = await fetch( bndcRest( this.restUrl, `/group-types`, `` ), {
					headers: { 'X-WP-Nonce': this.nonce },
				} );
				if ( ! res.ok ) return;
				const json = await res.json();
				if ( json.success ) this.groupTypes = json.data || [];
			} catch ( err ) {
				// No types available — the filter row simply stays hidden.
			}
		},

		async load( append = false ) {
			if ( this.loading ) return;
			this.loading = true;
			try {
				const params = new URLSearchParams({ per_page: 12 });
				if ( this.nextCursor && append ) params.append( 'cursor', this.nextCursor );
				if ( this.searchQuery )          params.append( 'search', this.searchQuery );
				if ( this.activeTab !== 'all' )  params.append( 'filter', this.activeTab );
				if ( this.activeType )           params.append( 'type_id', this.activeType );

				const res  = await fetch( bndcRest( this.restUrl, `/groups`, `${params}` ), {
					headers: { 'X-WP-Nonce': this.nonce },
				} );
				const json = await res.json();

				if ( json.success ) {
					const fresh      = ( json.data || [] ).map( g => ({ ...g, _loading: false }) );
					this.groups      = append ? [ ...this.groups, ...fresh ] : fresh;
					this.nextCursor  = json.meta?.next_cursor ?? null;
					this.total       = json.meta?.total ?? this.groups.length;
				}
			} catch ( err ) {
				console.error( 'bndcGroups load error', err );
			} finally {
				this.loading = false;
			}
		},

		async loadMore() {
			if ( this.nextCursor ) await this.load( true );
		},

		async searchGroups() {
			this.nextCursor = null;
			await this.load();
		},

		async setTab( key ) {
			if ( this.activeTab === key ) return;
			this.activeTab  = key;
			this.nextCursor = null;
			this.groups     = [];
			await this.load();
		},

		// Type filter stacks with the sort tab and search rather than
		// replacing them, so "Popular" + "Sports" narrows as expected.
		async setType( id ) {
			if ( this.activeType === id ) return;
			this.activeType = id;
			this.nextCursor = null;
			this.groups     = [];
			await this.load();
		},

		async toggleMember( group ) {
			if ( group._loading ) return;
			group._loading = true;
			try {
				if ( group.is_member ) {
					const res  = await fetch( `${this.restUrl}/groups/${group.id}/members/<?php echo (int) $bndc_current_user_id; ?>`, {
						method:  'DELETE',
						headers: { 'X-WP-Nonce': this.nonce },
					} );
					const json = await res.json();
					if ( json.success ) {
						group.is_member    = false;
						group.member_count = Math.max( 0, ( group.member_count || 1 ) - 1 );
						if ( window.bndcToast ) bndcToast.info( '<?php esc_html_e( 'You left the group.', 'bandhan-community' ); ?>' );
					}
				} else {
					const res  = await fetch( `${this.restUrl}/groups/${group.id}/members`, {
						method:  'POST',
						headers: { 'Content-Type': 'application/json', 'X-WP-Nonce': this.nonce },
						body:    JSON.stringify({}),
					} );
					const json = await res.json();
					if ( json.success ) {
						group.is_member    = true;
						group.member_count = ( group.member_count || 0 ) + 1;
						if ( window.bndcToast ) bndcToast.success( '<?php esc_html_e( 'You joined the group!', 'bandhan-community' ); ?>' );
					}
				}
			} catch ( err ) {
				if ( window.bndcToast ) bndcToast.error( '<?php esc_html_e( 'Something went wrong.', 'bandhan-community' ); ?>' );
			} finally {
				group._loading = false;
			}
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
					this.groups.unshift({ ...json.data, _loading: false, is_member: true });
					this.total++;
					this.showCreate = false;
					this.newGroup   = { name: '', description: '', visibility: 'public' };
					if ( window.bndcToast ) bndcToast.success( '<?php esc_html_e( 'Group created!', 'bandhan-community' ); ?>' );
				} else {
					this.createError = json.message || '<?php esc_html_e( 'Failed to create group.', 'bandhan-community' ); ?>';
				}
			} catch ( err ) {
				this.createError = '<?php esc_html_e( 'Network error. Please try again.', 'bandhan-community' ); ?>';
			} finally {
				this.creating = false;
			}
		},
	};
}
<?php bndc_inline_end( 'script' ); ?>