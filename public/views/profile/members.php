<?php
/**
 * Template: Members Directory
 *
 * Override: {theme}/bandhan-community/profile/members.php
 *
 * @package Bandhan Community
 */

if ( ! defined( 'ABSPATH' ) ) exit;

$bndc_current_user_id = bndc_current_user_id();
?>
<div class="bc-wrap bc-dir" id="bc-members-app"
	x-data="bndcMembers()"
	x-init="init()">

	<!-- ── Page Header ──────────────────────────────────────────────────── -->
	<div class="bc-dir__header">
		<div class="bc-dir__header-left">
			<h2 class="bc-dir__title"><?php esc_html_e( 'Members', 'bandhan-community' ); ?></h2>
			<span class="bc-dir__count" x-show="total > 0" x-cloak>
				<span x-text="total.toLocaleString()"></span>
				<?php esc_html_e( 'members', 'bandhan-community' ); ?>
			</span>
		</div>

		<!-- Search -->
		<div class="bc-dir__search-wrap">
			<svg class="bc-dir__search-icon" width="16" height="16" viewBox="0 0 20 20" fill="none" aria-hidden="true">
				<circle cx="9" cy="9" r="6" stroke="currentColor" stroke-width="1.75"/>
				<path d="M13.5 13.5 18 18" stroke="currentColor" stroke-width="1.75" stroke-linecap="round"/>
			</svg>
			<input
				type="search"
				class="bc-dir__search-input"
				placeholder="<?php esc_attr_e( 'Search members…', 'bandhan-community' ); ?>"
				x-model.debounce.400ms="query"
				x-on:input="search()"
				aria-label="<?php esc_attr_e( 'Search members', 'bandhan-community' ); ?>">
		</div>
	</div>

	<!-- ── Sort Tabs ────────────────────────────────────────────────────── -->
	<div class="bc-dir__tabs" role="tablist" aria-label="<?php esc_attr_e( 'Filter members', 'bandhan-community' ); ?>">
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

	<!-- ── Member Type Filter ───────────────────────────────────────────────
	     Same three gates as the groups directory: the admin toggle, then Pro,
	     then (client-side) whether any type actually exists. -->
	<?php if ( get_option( 'bndc_member_type_filter', true ) && function_exists( 'bndc_is_pro' ) && bndc_is_pro() ) : ?>
	<div class="bc-dir__tabs bc-dir__tabs--types" x-show="memberTypes.length > 0" x-cloak
		role="group" aria-label="<?php esc_attr_e( 'Filter members by type', 'bandhan-community' ); ?>">
		<button
			type="button"
			class="bc-dir__tab bc-dir__tab--type"
			:class="{ 'bc-dir__tab--active': activeType === 0 }"
			:aria-pressed="activeType === 0"
			x-on:click="setType(0)">
			<?php esc_html_e( 'All Types', 'bandhan-community' ); ?>
		</button>
		<template x-for="mt in memberTypes" :key="mt.id">
			<button
				type="button"
				class="bc-dir__tab bc-dir__tab--type"
				:class="{ 'bc-dir__tab--active': activeType === mt.id }"
				:aria-pressed="activeType === mt.id"
				x-on:click="setType(mt.id)">
				<span x-show="mt.icon" x-text="mt.icon + ' '" aria-hidden="true"></span><span x-text="mt.name"></span>
			</button>
		</template>
	</div>
	<?php endif; ?>

	<!-- ── Member Grid ──────────────────────────────────────────────────── -->
	<div class="bc-member-grid">

		<!-- Skeletons -->
		<template x-if="loading && members.length === 0">
			<template x-for="n in 12" :key="'sk-' + n">
				<div class="bc-member-card bc-member-card--skeleton" aria-hidden="true">
					<div class="bc-member-card__cover bc-skeleton--block"></div>
					<div class="bc-member-card__body">
						<div class="bc-member-card__avatar-wrap">
							<div class="bc-skeleton bc-skeleton--circle" style="width:68px;height:68px"></div>
						</div>
						<div class="bc-skeleton bc-skeleton--line" style="width:60%;margin:10px auto 6px"></div>
						<div class="bc-skeleton bc-skeleton--line" style="width:40%;margin:0 auto 12px"></div>
						<div class="bc-skeleton bc-skeleton--line" style="width:80%;margin:0 auto 16px;height:10px"></div>
						<div class="bc-skeleton bc-skeleton--line" style="width:100%;height:32px;border-radius:6px"></div>
					</div>
				</div>
			</template>
		</template>

		<!-- Member Cards -->
		<template x-for="member in members" :key="member.user_id">
			<div class="bc-member-card">

				<!-- Cover photo -->
				<div class="bc-member-card__cover"
					:style="member.cover_url
						? 'background-image:url(' + member.cover_url + ')'
						: 'background:' + memberColor(member.name)">
				</div>

				<?php if ( is_user_logged_in() ) : ?>
				<!-- Member options: Mute / Block / Report (never on your own card). -->
				<div class="bc-member-card__menu bc-dropdown" x-show="member.user_id !== currentUserId">
					<button type="button" class="bc-member-card__menu-btn"
						:aria-expanded="member._showMenu ? 'true' : 'false'"
						aria-label="<?php esc_attr_e( 'Member options', 'bandhan-community' ); ?>"
						x-on:click.prevent="member._showMenu = ! member._showMenu">
						<?php bndc_icon( 'dots', '', 16 ); ?>
					</button>
					<div class="bc-dropdown__menu" x-show="member._showMenu" x-transition x-cloak
						x-on:click.outside="member._showMenu = false">
						<button type="button" class="bc-dropdown__item"
							x-on:click="member._showMenu = false; toggleMute(member)"
							x-text="member.is_muted ? '<?php echo esc_js( __( 'Unmute', 'bandhan-community' ) ); ?>' : '<?php echo esc_js( __( 'Mute', 'bandhan-community' ) ); ?>'"></button>
						<button type="button" class="bc-dropdown__item bc-dropdown__item--danger"
							x-on:click="member._showMenu = false; blockMember(member)">
							<?php esc_html_e( 'Block', 'bandhan-community' ); ?>
						</button>
						<button type="button" class="bc-dropdown__item bc-dropdown__item--danger"
							x-on:click="member._showMenu = false; openReport(member)">
							<?php esc_html_e( 'Report', 'bandhan-community' ); ?>
						</button>
					</div>
				</div>
				<?php endif; ?>

				<!-- Body -->
				<div class="bc-member-card__body">

					<!-- Avatar + online indicator -->
					<div class="bc-member-card__avatar-wrap">
						<a :href="'/members/' + member.username + '/'">
							<img
								:src="member.avatar_url"
								:alt="member.name"
								class="bc-member-card__avatar"
								width="68" height="68"
								loading="lazy">
						</a>
						<span
							class="bc-member-card__online"
							x-show="member.is_online"
							:title="'<?php esc_attr_e( 'Online now', 'bandhan-community' ); ?>'">
						</span>
					</div>

					<!-- Name -->
					<a :href="'/members/' + member.username + '/'" class="bc-member-card__name-link">
						<h3 class="bc-member-card__name" x-text="member.name"></h3>
						<?php
						// is_verified is injected per row by Pro's VerificationModule via
						// bndc_format_member, so the directory costs no extra query.
						bndc_verified_badge_alpine( 'member.is_verified', 15 );
						?>
					</a>

					<!-- Username -->
					<div class="bc-member-card__username" x-text="'@' + member.username"></div>

					<!-- Member type badges (Pro, shown when enabled in Settings) -->
					<?php if ( get_option( 'bndc_show_member_types', true ) && function_exists( 'bndc_is_pro' ) && bndc_is_pro() ) : ?>
					<div class="bc-member-card__types" x-show="member.member_types && member.member_types.length > 0" x-cloak>
						<template x-for="mt in (member.member_types || [])" :key="mt.id">
							<span class="bc-type-badge"
								:style="'background:' + mt.color + '20;color:' + mt.color + ';border-color:' + mt.color + '60'">
								<span x-show="mt.icon" x-text="mt.icon + ' '" aria-hidden="true"></span><span x-text="mt.name"></span>
							</span>
						</template>
					</div>
					<?php endif; ?>

					<!-- Bio -->
					<p
						class="bc-member-card__bio"
						x-text="member.bio || ''"
						x-show="member.bio"
						:title="member.bio">
					</p>

					<!-- Custom profile fields placed on the directory (privacy-filtered server-side) -->
					<div class="bc-member-card__fields" x-show="member.profile_fields && member.profile_fields.length" x-cloak>
						<template x-for="pf in (member.profile_fields || [])" :key="pf.label">
							<div class="bc-member-card__field">
								<span class="bc-member-card__field-label" x-text="pf.label"></span>
								<span class="bc-member-card__field-value" x-text="pf.value" :title="pf.value"></span>
							</div>
						</template>
					</div>

					<!-- Stats -->
					<div class="bc-member-card__stats">
						<div class="bc-member-card__stat">
							<span class="bc-member-card__stat-num" x-text="(member.post_count || 0).toLocaleString()"></span>
							<span class="bc-member-card__stat-lbl"><?php esc_html_e( 'Posts', 'bandhan-community' ); ?></span>
						</div>
						<div class="bc-member-card__stat-divider"></div>
						<div class="bc-member-card__stat">
							<span class="bc-member-card__stat-num" x-text="(member.friend_count || 0).toLocaleString()"></span>
							<span class="bc-member-card__stat-lbl"><?php esc_html_e( 'Friends', 'bandhan-community' ); ?></span>
						</div>
						<template x-if="member.mutual_friends > 0">
							<div style="display:contents">
								<div class="bc-member-card__stat-divider"></div>
								<div class="bc-member-card__stat">
									<span class="bc-member-card__stat-num" x-text="member.mutual_friends"></span>
									<span class="bc-member-card__stat-lbl"><?php esc_html_e( 'Mutual', 'bandhan-community' ); ?></span>
								</div>
							</div>
						</template>
					</div>

					<!-- Action buttons -->
					<div class="bc-member-card__actions"
						<?php if ( ! is_user_logged_in() ) : ?>style="justify-content:center"<?php endif; ?>
						:class="{ 'bc-member-card__actions--solo': member.user_id === <?php echo (int) $bndc_current_user_id; ?> }">
						<?php if ( is_user_logged_in() ) : ?>
						<button
							class="bc-btn bc-member-card__connect-btn"
							:class="{
								'bc-btn--primary':   member.friendship_status === 'none' || ! member.friendship_status,
								'bc-btn--pending':    member.friendship_status === 'pending',
								'bc-btn--ghost':      member.friendship_status === 'friends',
							}"
							:disabled="member.friendship_status === 'friends' || member._loading"
							:title="member.friendship_status === 'pending' ? '<?php echo esc_js( __( 'Click to cancel this friend request', 'bandhan-community' ) ); ?>' : null"
							x-on:click.prevent="toggleFriend(member)"
							x-show="member.user_id !== <?php echo (int) $bndc_current_user_id; ?>">
							<span x-show="! member._loading">
								<template x-if="member.friendship_status === 'friends'">
									<span>
										<svg width="13" height="13" viewBox="0 0 20 20" fill="none" aria-hidden="true"><path d="M4 10l4 4 8-8" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"/></svg>
										<?php esc_html_e( 'Friends', 'bandhan-community' ); ?>
									</span>
								</template>
								<template x-if="member.friendship_status === 'pending'">
									<span><?php esc_html_e( 'Pending…', 'bandhan-community' ); ?></span>
								</template>
								<template x-if="member.friendship_status !== 'friends' && member.friendship_status !== 'pending'">
									<span>
										<svg width="13" height="13" viewBox="0 0 20 20" fill="none" aria-hidden="true"><path d="M10 4v12M4 10h12" stroke="currentColor" stroke-width="2" stroke-linecap="round"/></svg>
										<?php esc_html_e( 'Connect', 'bandhan-community' ); ?>
									</span>
								</template>
							</span>
							<span x-show="member._loading">
								<span class="bc-spinner bc-spinner--xs" role="status"></span>
							</span>
						</button>
						<?php endif; ?>

						<a
							:href="'/members/' + member.username + '/'"
							class="bc-btn bc-btn--ghost bc-member-card__view-btn"
							:aria-label="'<?php esc_attr_e( 'View profile', 'bandhan-community' ); ?>'">
							<?php esc_html_e( 'Profile', 'bandhan-community' ); ?>
						</a>
					</div>

				</div><!-- /.bc-member-card__body -->
			</div><!-- /.bc-member-card -->
		</template>

	</div><!-- /.bc-member-grid -->

	<!-- Load more (admin setting: infinite scroll or button; Settings → Feed → Feed pagination) -->
	<?php if ( 'button' === get_option( 'bndc_feed_pagination', 'infinite' ) ) : ?>
	<div class="bc-load-more bc-load-more--button bc-load-more--dir" x-show="nextPage && ! loading">
		<button type="button" class="bc-btn bc-btn--secondary" x-on:click="loadMore()"><?php esc_html_e( 'Load more members', 'bandhan-community' ); ?></button>
	</div>
	<?php else : ?>
	<div class="bc-load-more bc-load-more--dir" x-intersect="loadMore()" x-show="nextPage && ! loading" aria-hidden="true"></div>
	<?php endif; ?>

	<!-- ── Bottom Loader ────────────────────────────────────────────────── -->
	<div x-show="loading && members.length > 0" class="bc-dir__loader" role="status">
		<div class="bc-spinner"></div>
		<span class="bc-sr-only"><?php esc_html_e( 'Loading more members…', 'bandhan-community' ); ?></span>
	</div>

	<!-- ── Report member modal ──────────────────────────────────────────── -->
	<template x-if="reportOpen">
		<div class="bc-overlay" x-on:click.self="reportOpen = false" x-on:keydown.escape.window="reportOpen = false" role="dialog" aria-modal="true" aria-labelledby="bc-report-member-title">
			<div class="bc-modal">
				<div class="bc-modal__header">
					<h3 class="bc-modal__title" id="bc-report-member-title">
						<?php esc_html_e( 'Report', 'bandhan-community' ); ?> <span x-text="reportTarget?.name"></span>
					</h3>
					<button class="bc-modal__close" x-on:click="reportOpen = false" aria-label="<?php esc_attr_e( 'Close', 'bandhan-community' ); ?>"><?php bndc_icon( 'x', '', 18 ); ?></button>
				</div>
				<div class="bc-modal__body">
					<div class="bc-form-group">
						<label class="bc-label" for="bc-report-reason"><?php esc_html_e( 'Reason', 'bandhan-community' ); ?> <span aria-hidden="true">*</span></label>
						<select id="bc-report-reason" class="bc-input" x-model="reportReason">
							<option value=""><?php esc_html_e( 'Select a reason…', 'bandhan-community' ); ?></option>
							<option value="spam"><?php esc_html_e( 'Spam or fake account', 'bandhan-community' ); ?></option>
							<option value="harassment"><?php esc_html_e( 'Harassment or bullying', 'bandhan-community' ); ?></option>
							<option value="inappropriate"><?php esc_html_e( 'Inappropriate content', 'bandhan-community' ); ?></option>
							<option value="impersonation"><?php esc_html_e( 'Impersonation', 'bandhan-community' ); ?></option>
							<option value="other"><?php esc_html_e( 'Other', 'bandhan-community' ); ?></option>
						</select>
					</div>
					<div class="bc-form-group">
						<label class="bc-label" for="bc-report-details"><?php esc_html_e( 'Details (optional)', 'bandhan-community' ); ?></label>
						<textarea id="bc-report-details" class="bc-textarea" rows="3" x-model="reportDetails"
							placeholder="<?php esc_attr_e( 'Anything the moderators should know…', 'bandhan-community' ); ?>"></textarea>
					</div>
				</div>
				<div class="bc-modal__footer">
					<button class="bc-btn bc-btn--secondary" x-on:click="reportOpen = false"><?php esc_html_e( 'Cancel', 'bandhan-community' ); ?></button>
					<button class="bc-btn bc-btn--primary" :disabled="! reportReason || reportBusy" x-on:click="submitReport()">
						<?php esc_html_e( 'Submit Report', 'bandhan-community' ); ?>
					</button>
				</div>
			</div>
		</div>
	</template>

</div><!-- /#bc-members-app -->

<?php bndc_inline_start(); ?>
.bc-member-card{position:relative}
.bc-member-card__menu{position:absolute;top:10px;right:10px;z-index:5}
.bc-member-card__menu-btn{display:inline-flex;align-items:center;justify-content:center;width:32px;height:32px;border-radius:50%;border:none;cursor:pointer;background:var(--bc-surface);color:var(--bc-text);box-shadow:0 1px 4px rgba(0,0,0,.18)}
.bc-member-card__menu-btn:hover{background:var(--bc-surface-alt,var(--bc-surface))}
.bc-member-card__menu .bc-dropdown__menu{right:0;left:auto;top:calc(100% + 6px)}
.bc-member-card__actions--solo{justify-content:center}
.bc-member-card__types{display:flex;flex-wrap:wrap;gap:4px;justify-content:center;margin:4px 0 6px}
.bc-type-badge{display:inline-flex;align-items:center;gap:3px;font-size:11px;font-weight:600;padding:2px 8px;border-radius:20px;border:1px solid transparent;line-height:1.6;white-space:nowrap}
<?php bndc_inline_end( 'style' ); ?>
<?php bndc_inline_start(); ?>
function bndcMembers() {
	return {
		members:   [],
		loading:   false,
		query:     '',
		nextPage:  1,
		total:     0,
		activeTab: 'newest',

		tabs: [
			{ key: 'newest',       label: '<?php esc_html_e( 'Newest', 'bandhan-community' ); ?>' },
			{ key: 'active',       label: '<?php esc_html_e( 'Most Active', 'bandhan-community' ); ?>' },
			{ key: 'online',       label: '<?php esc_html_e( 'Online Now', 'bandhan-community' ); ?>' },
			{ key: 'alphabetical', label: '<?php esc_html_e( 'A–Z', 'bandhan-community' ); ?>' },
		],

		// Member types (Pro). Empty on a site without the module, which keeps
		// the filter row hidden — see x-show on .bc-dir__tabs--types.
		memberTypes: [],
		activeType:  0,
		// Mirrors the "Member type filter" admin toggle. When off, the markup
		// above is never printed, so skip fetching the types altogether.
		typeFilterEnabled: <?php echo ( get_option( 'bndc_member_type_filter', true ) && function_exists( 'bndc_is_pro' ) && bndc_is_pro() ) ? 'true' : 'false'; ?>,

		restUrl:       '<?php echo esc_js( rest_url( BNDC_REST_NS ) ); ?>',
		nonce:         '<?php echo esc_js( wp_create_nonce( 'wp_rest' ) ); ?>',
		currentUserId: <?php echo (int) get_current_user_id(); ?>,

		async init() {
			// Types are optional and non-blocking: the member list must render
			// even if this endpoint is absent (free-only site) or fails.
			this.loadTypes();
			await this.load();
		},

		async loadTypes() {
			if ( ! this.typeFilterEnabled ) return;
			try {
				const r = await fetch( bndcRest( this.restUrl, `/member-types`, `` ), {
					headers: { 'X-WP-Nonce': this.nonce },
				} );
				if ( ! r.ok ) return;
				const json = await r.json();
				if ( json.success ) this.memberTypes = json.data || [];
			} catch ( err ) {
				// No types available — the filter row simply stays hidden.
			}
		},

		async load( append = false ) {
			if ( this.loading ) return;
			this.loading = true;
			try {
				const params = new URLSearchParams({
					per_page: 20,
					page:     this.nextPage,
					orderby:  this.activeTab,
				});
				if ( this.query )      params.append( 'q', this.query );
				if ( this.activeType ) params.append( 'type_id', this.activeType );

				const r    = await fetch( bndcRest( this.restUrl, `/search/members`, `${params}` ), {
					headers: { 'X-WP-Nonce': this.nonce },
				} );
				const json = await r.json();

				if ( json.success ) {
					const fresh      = ( json.data || [] ).map( m => ({ ...m, _loading: false }) );
					this.members     = append ? [ ...this.members, ...fresh ] : fresh;
					this.total       = json.meta?.total ?? this.members.length;
					this.nextPage    = ( json.data?.length ?? 0 ) === 20 ? this.nextPage + 1 : null;
				}
			} catch ( err ) {
				console.error( 'bndcMembers load error', err );
			} finally {
				this.loading = false;
			}
		},

		async search() {
			this.nextPage = 1;
			this.members  = [];
			await this.load();
		},

		async setTab( key ) {
			if ( this.activeTab === key ) return;
			this.activeTab = key;
			this.nextPage  = 1;
			this.members   = [];
			await this.load();
		},

		// Type filter stacks with the sort tab and search rather than
		// replacing them, so "Online Now" + "Teacher" narrows as expected.
		async setType( id ) {
			if ( this.activeType === id ) return;
			this.activeType = id;
			this.nextPage   = 1;
			this.members    = [];
			await this.load();
		},

		async loadMore() {
			if ( this.nextPage ) await this.load( true );
		},

		async toggleFriend( member ) {
			if ( member._loading ) return;
			member._loading = true;
			try {
				if ( member.friendship_status === 'pending' ) {
					// Cancel outgoing friend request — confirm first, same as the profile page.
					if ( ! confirm( '<?php echo esc_js( __( 'Cancel this friend request?', 'bandhan-community' ) ); ?>' ) ) {
						return; // `finally` below still resets member._loading.
					}
					const res  = await fetch( `${this.restUrl}/users/${this.currentUserId}/friends/${member.user_id}`, {
						method:  'DELETE',
						headers: { 'X-WP-Nonce': this.nonce },
					} );
					const json = await res.json();
					if ( json.success ) {
						member.friendship_status = 'none';
						if ( window.bndcToast ) bndcToast.info( '<?php esc_html_e( 'Friend request cancelled.', 'bandhan-community' ); ?>' );
					}
				} else {
					// Send friend request.
					const res  = await fetch( `${this.restUrl}/users/${member.user_id}/friends`, {
						method:  'POST',
						headers: { 'X-WP-Nonce': this.nonce },
					} );
					const json = await res.json();
					if ( json.success ) {
						member.friendship_status = 'pending';
						if ( window.bndcToast ) bndcToast.success( '<?php esc_html_e( 'Friend request sent!', 'bandhan-community' ); ?>' );
					} else if ( json.code === 'bndc_conflict' ) {
						member.friendship_status = 'friends';
					}
				}
			} catch ( err ) {
				if ( window.bndcToast ) bndcToast.error( '<?php esc_html_e( 'Something went wrong.', 'bandhan-community' ); ?>' );
			} finally {
				member._loading = false;
			}
		},

		// Palette printed by bndc_generated_palette() rather than written here, so
		// this list and the one the member's own profile page uses cannot drift
		// apart. The hash below is mirrored by bndc_generated_color().
		memberColor( name ) {
			const palette = <?php echo wp_json_encode( array_values( bndc_generated_palette() ) ); ?>;
			const s = name || '';
			let h = 0;
			for ( let i = 0; i < s.length; i++ ) h = ( h * 31 + s.charCodeAt(i) ) >>> 0;
			return palette[ h % palette.length ];
		},

		// ── Mute / Block / Report (card "..." menu) ──────────────────────────

		async toggleMute( member ) {
			// POST + override header instead of literal DELETE — some local
			// servers hang/reject DELETE; WP core translates the override.
			const unmuting = member.is_muted;
			try {
				const res  = await fetch( `${this.restUrl}/users/${member.user_id}/mute`, {
					method:  'POST',
					headers: { 'X-WP-Nonce': this.nonce, ...( unmuting ? { 'X-HTTP-Method-Override': 'DELETE' } : {} ) },
				} );
				const json = await res.json();
				if ( json.success ) {
					member.is_muted = ! member.is_muted;
					if ( window.bndcToast ) bndcToast.success( json.message );
				} else if ( window.bndcToast ) {
					bndcToast.error( json.message || '<?php echo esc_js( __( 'Something went wrong.', 'bandhan-community' ) ); ?>' );
				}
			} catch ( err ) {
				if ( window.bndcToast ) bndcToast.error( '<?php echo esc_js( __( 'Something went wrong.', 'bandhan-community' ) ); ?>' );
			}
		},

		async blockMember( member ) {
			if ( ! confirm( '<?php echo esc_js( __( 'Block this member? You will no longer see each other anywhere in the community, and any friendship will be removed.', 'bandhan-community' ) ); ?>' ) ) {
				return;
			}
			try {
				const res  = await fetch( `${this.restUrl}/users/${member.user_id}/block`, {
					method: 'POST',
					headers: { 'X-WP-Nonce': this.nonce },
				} );
				const json = await res.json();
				if ( json.success ) {
					// Blocked users vanish from the directory — remove the card.
					this.members = this.members.filter( m => m.user_id !== member.user_id );
					if ( window.bndcToast ) bndcToast.success( json.message );
				} else if ( window.bndcToast ) {
					bndcToast.error( json.message || '<?php echo esc_js( __( 'Something went wrong.', 'bandhan-community' ) ); ?>' );
				}
			} catch ( err ) {
				if ( window.bndcToast ) bndcToast.error( '<?php echo esc_js( __( 'Something went wrong.', 'bandhan-community' ) ); ?>' );
			}
		},

		openReport( member ) {
			this.reportTarget  = member;
			this.reportReason  = '';
			this.reportDetails = '';
			this.reportOpen    = true;
		},

		async submitReport() {
			if ( ! this.reportTarget || ! this.reportReason ) return;
			this.reportBusy = true;
			try {
				const res  = await fetch( `${this.restUrl}/reports`, {
					method:  'POST',
					headers: { 'X-WP-Nonce': this.nonce, 'Content-Type': 'application/json' },
					body: JSON.stringify( {
						object_type: 'user',
						object_id:   this.reportTarget.user_id,
						reason:      this.reportReason,
						details:     this.reportDetails,
					} ),
				} );
				const json = await res.json();
				if ( json.success ) {
					this.reportOpen = false;
					if ( window.bndcToast ) bndcToast.success( '<?php echo esc_js( __( 'Report submitted. Thank you.', 'bandhan-community' ) ); ?>' );
				} else if ( window.bndcToast ) {
					bndcToast.error( json.message || '<?php echo esc_js( __( 'Something went wrong.', 'bandhan-community' ) ); ?>' );
				}
			} catch ( err ) {
				if ( window.bndcToast ) bndcToast.error( '<?php echo esc_js( __( 'Something went wrong.', 'bandhan-community' ) ); ?>' );
			} finally {
				this.reportBusy = false;
			}
		},

		reportTarget:  null,
		reportOpen:    false,
		reportReason:  '',
		reportDetails: '',
		reportBusy:    false,
	};
}
<?php bndc_inline_end( 'script' ); ?>