<?php
/**
 * Template: Single Group Page
 *
 * Override: {theme}/bandhan-community/groups/single.php
 *
 * @package Bandhan Community
 */

if ( ! defined( 'ABSPATH' ) ) exit;

$bndc_slug      = sanitize_title( get_query_var( 'bndc_group' ) );
$bndc_group_tab = sanitize_key( get_query_var( 'bndc_group_tab', 'feed' ) );

$bndc_repo  = new \BandhanCommunity\Modules\Groups\GroupRepository();
$bndc_group = $bndc_repo->get_group_by_slug( $bndc_slug );

// Private and hidden groups are not shown to people who may not see them
// (invited members still get through so they can accept the invite).
if ( $bndc_group && ! bndc_user_can_view_group( $bndc_group )
	&& ! ( bndc_current_user_id() && $bndc_repo->is_invited( (int) $bndc_group->id, bndc_current_user_id() ) )
) {
	$bndc_group = null;
}

if ( ! $bndc_group ) {
	global $wp_query;
	$wp_query->set_404();
	status_header( 404 );
	echo '<div class="bc-wrap"><div class="bc-empty-state">';
	echo '<div class="bc-empty-state__icon">' . bndc_icon_html( 'users', '', 48 ) . '</div>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- trusted inline SVG markup.
	echo '<h3>' . esc_html__( 'Group not found', 'bandhan-community' ) . '</h3>';
	echo '<p>' . esc_html__( 'This group does not exist or has been removed.', 'bandhan-community' ) . '</p>';
	echo '<a href="' . esc_url( home_url( '/groups/' ) ) . '" class="bc-btn bc-btn--primary">' . esc_html__( 'Browse Groups', 'bandhan-community' ) . '</a>';
	echo '</div></div>';
	return;
}

$bndc_group_id    = (int) $bndc_group->id;
$bndc_current_uid = bndc_current_user_id();
$bndc_is_member   = $bndc_current_uid ? $bndc_repo->is_member( $bndc_group_id, $bndc_current_uid ) : false;
$bndc_is_invited  = ( $bndc_current_uid && ! $bndc_is_member ) ? $bndc_repo->is_invited( $bndc_group_id, $bndc_current_uid ) : false;
// Private/hidden groups are invite-only — matches the server-side gate in
// GroupsModule::rest_join_group(). Without this the button would submit and
// simply 403.
$bndc_join_gated  = ! $bndc_is_member && in_array( $bndc_group->visibility ?? 'public', [ 'private', 'hidden' ], true ) && ! $bndc_is_invited;
$bndc_role        = $bndc_current_uid ? $bndc_repo->get_member_role( $bndc_group_id, $bndc_current_uid ) : '';
$bndc_is_admin    = in_array( $bndc_role, [ 'admin', 'moderator' ], true ) || current_user_can( 'manage_options' );
// Group-level moderation menu state (Mute group / Report group).
$bndc_group_muted = $bndc_current_uid ? bndc_is_group_muted( $bndc_current_uid, $bndc_group_id ) : false;
$bndc_rest_url    = esc_url( rest_url( BNDC_REST_NS ) );
$bndc_nonce       = wp_create_nonce( 'wp_rest' );
$bndc_avatar_url        = $bndc_group->avatar_url ?? '';
$bndc_cover_url         = $bndc_group->cover_url ?? '';
$bndc_group_image_nonce = wp_create_nonce( 'bndc_group_image_nonce' );
$bndc_ajax_url          = admin_url( 'admin-ajax.php' );

// Generated colours, seeded exactly as the groups directory seeds them — cover
// from the id, avatar from the name — so a group without uploaded artwork looks
// the same here as it does in the list. Previously this page used its own
// six-colour palette and its own hash, and drew no per-group cover at all, so
// every group shared one gradient and each one changed colour when you opened it.
$bndc_cover_color    = bndc_group_color( (int) $bndc_group_id );
$bndc_fallback_color = bndc_group_color( (string) ( $bndc_group->name ?? 'G' ) );
$bndc_initial        = bndc_upper( mb_substr( $bndc_group->name ?? 'G', 0, 1 ) );

$bndc_vis_icon = match( $bndc_group->visibility ) {
	'private' => bndc_icon_html( 'lock',  '', 14 ),
	'hidden'  => bndc_icon_html( 'eye',   '', 14 ),
	default   => bndc_icon_html( 'globe', '', 14 ),
};
$bndc_vis_labels = [
	'public'  => __( 'Public group', 'bandhan-community' ),
	'private' => __( 'Private group', 'bandhan-community' ),
	'hidden'  => __( 'Hidden group', 'bandhan-community' ),
];

$bndc_tabs = [
	'feed'    => __( 'Feed', 'bandhan-community' ),
	'members' => __( 'Members', 'bandhan-community' ),
];

// Media tab: available whenever the Media module is enabled.
if ( function_exists( 'bndc_is_module_enabled' ) ? bndc_is_module_enabled( 'media' ) : true ) {
	$bndc_tabs['media'] = __( 'Media', 'bandhan-community' );
}

$bndc_tabs['about'] = __( 'About', 'bandhan-community' );

// Group admins / moderators get a Settings tab.
$bndc_can_manage = in_array( $bndc_role, [ 'admin', 'moderator' ], true ) || current_user_can( 'manage_options' );
$bndc_is_group_admin = 'admin' === $bndc_role || current_user_can( 'manage_options' );
if ( $bndc_can_manage ) {
	$bndc_tabs['manage'] = __( 'Settings', 'bandhan-community' );
}

$bndc_tabs = apply_filters( 'bndc_group_tabs', $bndc_tabs, $bndc_group_id );

// Reaction types (shared with the feed, so reactions behave identically).
$bndc_reaction_types = (array) apply_filters( 'bndc_feed_reaction_types', [
	[ 'slug' => 'like', 'label' => __( 'Like', 'bandhan-community' ), 'emoji' => '', 'color' => '' ],
] );
?>
<div class="bc-wrap"
	id="bc-group-app"
	data-group-id="<?php echo esc_attr( $bndc_group_id ); ?>"
	data-nonce="<?php echo esc_attr( $bndc_nonce ); ?>"
	data-rest-url="<?php echo esc_attr( $bndc_rest_url ); ?>"
	data-reactions="<?php echo esc_attr( wp_json_encode( array_values( $bndc_reaction_types ) ) ); ?>"
	data-can-reshare="<?php echo apply_filters( 'bndc_reshare_enabled', is_user_logged_in() ) ? '1' : '0'; ?>"
	data-can-pin="<?php echo apply_filters( 'bndc_pin_enabled', false ) ? '1' : '0'; ?>"
	x-data="bndcGroupSingle()"
	x-init="init()"
	x-on:bc-post-created.window="onComposerPost($event.detail)">

	<a class="bc-skip-link" href="#bc-group-content"><?php esc_html_e( 'Skip to group content', 'bandhan-community' ); ?></a>

	<?php do_action( 'bndc_before_group', $bndc_group_id ); ?>

	<?php
	// The only inline styling on this page, and it carries no styling rules —
	// just the two generated colours, handed over as custom properties. A
	// per-group colour cannot live in a static stylesheet, and passing it as
	// variables keeps every actual declaration in bandhan-community.css where a
	// theme can still override it. This also let a much longer inline style be
	// deleted from the avatar below.
	?>
	<div class="bc-profile bc-profile--side bc-profile--group"
		style="--bc-group-cover:<?php echo esc_attr( $bndc_cover_color ); ?>;--bc-group-avatar:<?php echo esc_attr( $bndc_fallback_color ); ?>">

		<!-- Cover -->
		<div class="bc-profile__cover" role="img" aria-label="<?php esc_attr_e( 'Group cover', 'bandhan-community' ); ?>">
			<?php
			/*
			 * src printed, not only bound — see the member profile header for the
			 * reasoning. The layout moves to a class because x-show shows an
			 * element by *removing* the inline display property: with display:block
			 * in the same style attribute, showing the cover stripped it and the
			 * image fell back to inline.
			 */
			?>
			<img src="<?php echo esc_url( $bndc_cover_url ); ?>"
				:src="coverUrl || ''"
				x-show="coverUrl"
				alt=""
				class="bc-group-cover__img"
				decoding="async"
				<?php echo '' === $bndc_cover_url ? 'style="display:none"' : ''; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>>
			<?php if ( $bndc_is_admin ) : ?>
				<div class="bc-profile__cover-edit">
					<!-- Upload button -->
					<label for="bc-group-cover-upload"
						class="bc-btn bc-btn--sm bc-btn--secondary bc-profile__cover-btn"
						:class="{ 'bc-btn--loading': coverUploading }"
						style="cursor:pointer">
						<span class="bc-btn__state" x-show="! coverUploading">
							<svg width="14" height="14" viewBox="0 0 20 20" fill="none" aria-hidden="true"><path d="M3 13v3a1 1 0 0 0 1 1h12a1 1 0 0 0 1-1v-3M10 3v10M6 7l4-4 4 4" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round"/></svg>
							<?php esc_html_e( 'Edit cover', 'bandhan-community' ); ?>
						</span>
						<?php // Never true on first paint — an upload cannot already be running. ?>
						<span class="bc-btn__state" x-show="coverUploading" style="display:none">
							<span class="bc-spinner bc-spinner--xs" role="status"></span>
							<?php esc_html_e( 'Uploading…', 'bandhan-community' ); ?>
						</span>
					</label>
					<input id="bc-group-cover-upload" type="file" accept="image/jpeg,image/png,image/webp,image/gif"
						class="bc-sr-only"
						x-on:change="uploadGroupCover($event)"
						aria-label="<?php esc_attr_e( 'Upload cover photo', 'bandhan-community' ); ?>">

					<!-- Remove button (only shown when cover exists) -->
					<button
						x-show="coverUrl"
						class="bc-btn bc-btn--sm bc-profile__cover-btn"
						style="background:rgba(0,0,0,.45);color:#fff;border-color:transparent<?php echo '' === $bndc_cover_url ? ';display:none' : ''; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>"
						x-on:click="removeGroupCover()"
						:disabled="coverUploading"
						type="button">
						<?php esc_html_e( 'Remove', 'bandhan-community' ); ?>
					</button>
				</div>

				<!-- Cover upload error -->
				<p x-show="coverError" x-text="coverError"
					x-cloak
					role="alert"
					class="bc-img-error-tooltip bc-img-error-tooltip--cover">
				</p>
			<?php endif; ?>
		</div>

		<!-- Hero -->
		<div class="bc-profile__hero">

			<!-- Avatar + name row -->
			<div class="bc-profile__top">

				<!-- Avatar (overlaps cover, same as member profile) -->
				<div class="bc-profile__avatar-wrap">
					<div class="bc-avatar-wrap" style="position:relative">
						<?php
						/*
						 * x-show, not x-if. A <template> has no rendered content until
						 * Alpine evaluates it, so both of these produced nothing on
						 * first paint and the avatar was an empty hole that filled in
						 * a moment later. With x-show both are in the HTML and the
						 * server decides which one is visible.
						 */
						?>
						<img src="<?php echo esc_url( $bndc_avatar_url ); ?>"
							:src="avatarUrl"
							x-show="avatarUrl"
							alt="<?php echo esc_attr( $bndc_group->name ); ?>"
							class="bc-avatar bc-avatar--2xl"
							decoding="async" fetchpriority="high" width="120" height="120"
							<?php echo '' === $bndc_avatar_url ? 'style="display:none"' : ''; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>>
						<div class="bc-avatar bc-avatar--2xl bc-avatar--generated"
							x-show="! avatarUrl"
							role="img"
							aria-label="<?php echo esc_attr( $bndc_group->name ); ?>"
							<?php echo '' === $bndc_avatar_url ? '' : 'style="display:none"'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>>
							<span><?php echo esc_html( $bndc_initial ); ?></span>
						</div>

						<?php if ( $bndc_is_admin ) : ?>
						<label class="bc-profile__avatar-edit-btn" title="<?php esc_attr_e( 'Change group photo', 'bandhan-community' ); ?>">
							<span x-show="! avatarUploading">
								<svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5"><path d="M23 19a2 2 0 0 1-2 2H3a2 2 0 0 1-2-2V8a2 2 0 0 1 2-2h4l2-3h6l2 3h4a2 2 0 0 1 2 2z"/><circle cx="12" cy="13" r="4"/></svg>
							</span>
							<span x-show="avatarUploading" class="bc-spinner bc-spinner--sm" role="status" style="display:none">
								<span class="bc-sr-only"><?php esc_html_e( 'Uploading…', 'bandhan-community' ); ?></span>
							</span>
							<input type="file" accept="image/*" style="display:none" x-on:change="uploadGroupAvatar($event)" :disabled="avatarUploading">
						</label>
						<p x-show="avatarError" x-text="avatarError" x-cloak class="bc-img-error-tooltip" aria-live="polite"></p>
						<?php endif; ?>
					</div>
				</div>

				<!-- Name + privacy, beside the avatar -->
				<div class="bc-profile__heading">
					<h1 class="bc-profile__name">
						<?php echo esc_html( $bndc_group->name ); ?>
					</h1>

					<p class="bc-profile__username">
						<?php echo $bndc_vis_icon; // phpcs:ignore WordPress.Security.EscapeOutput ?>
						<?php echo esc_html( $bndc_vis_labels[ $bndc_group->visibility ] ?? ucfirst( $bndc_group->visibility ) ); ?>
					</p>

					<!-- Group type badge (Pro, shown when enabled in Settings) -->
					<?php
					if ( get_option( 'bndc_show_group_types', true )
						&& function_exists( 'bndc_is_pro' ) && bndc_is_pro()
						&& class_exists( '\\BandhanCommunity\\Modules\\GroupTypes\\GroupTypeRepository' )
						&& ! empty( $bndc_group->type_id )
					) {
						$bndc_gt_repo = new \BandhanCommunity\Modules\GroupTypes\GroupTypeRepository();
						$bndc_gt      = $bndc_gt_repo->get( (int) $bndc_group->type_id );
						if ( $bndc_gt ) {
							$bndc_gt_color = esc_attr( $bndc_gt->color );
							echo '<div style="margin-top:6px">';
							echo '<span class="bc-type-badge" style="background:' . $bndc_gt_color . '20;color:' . $bndc_gt_color . ';border-color:' . $bndc_gt_color . '60;border:1px solid">'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- colour escaped with esc_attr() above.
							if ( $bndc_gt->icon ) echo esc_html( $bndc_gt->icon ) . ' ';
							echo esc_html( $bndc_gt->name );
							echo '</span>';
							echo '</div>';
						}
					}
					?>
				</div>
			</div><!-- /.bc-profile__top -->

			<div class="bc-profile__info">
				<div class="bc-profile__info-main">

					<?php if ( ! empty( $bndc_group->description ) ) : ?>
					<p class="bc-profile__bio"><?php echo esc_html( $bndc_group->description ); ?></p>
					<?php endif; ?>

					<div class="bc-profile__stats" role="list">
						<div class="bc-profile__stat" role="listitem" x-on:click="switchTab('members')" style="cursor:pointer">
							<span class="bc-profile__stat-value"><?php echo esc_html( number_format_i18n( (int) $bndc_group->member_count ) ); ?></span>
							<span class="bc-profile__stat-label"><?php esc_html_e( 'Members', 'bandhan-community' ); ?></span>
						</div>
						<div class="bc-profile__stat" role="listitem" x-on:click="switchTab('feed')" style="cursor:pointer">
							<span class="bc-profile__stat-value"><?php echo esc_html( number_format_i18n( (int) ( $bndc_group->post_count ?? 0 ) ) ); ?></span>
							<span class="bc-profile__stat-label"><?php esc_html_e( 'Posts', 'bandhan-community' ); ?></span>
						</div>
					</div>
				</div>

				<!-- Action buttons -->
				<div class="bc-profile__actions">
					<?php if ( is_user_logged_in() ) : ?>
						<?php if ( $bndc_can_manage ) : ?>
							<button class="bc-btn bc-btn--secondary bc-btn--sm"
								x-on:click="switchTab('manage')">
								<?php bndc_icon( 'settings', '', 14 ); ?> <?php esc_html_e( 'Settings', 'bandhan-community' ); ?>
							</button>
							<button class="bc-btn bc-btn--secondary bc-btn--sm"
								x-on:click="openInvite()">
								<?php bndc_icon( 'plus', '', 14 ); ?> <?php esc_html_e( 'Invite', 'bandhan-community' ); ?>
							</button>
						<?php endif; ?>
						<?php if ( $bndc_join_gated ) : ?>
							<span class="bc-btn bc-btn--secondary bc-btn--sm" style="pointer-events:none" title="<?php esc_attr_e( 'A group admin needs to invite you before you can join.', 'bandhan-community' ); ?>">
								<?php bndc_icon( 'lock', '', 14 ); ?> <?php esc_html_e( 'Invite only', 'bandhan-community' ); ?>
							</span>
						<?php elseif ( ! $bndc_is_member ) : ?>
							<button class="bc-btn bc-btn--primary bc-btn--sm"
								:disabled="joining"
								x-on:click="joinGroup()">
								<span x-show="! joining">+ <?php echo $bndc_is_invited ? esc_html__( 'Accept Invite', 'bandhan-community' ) : esc_html__( 'Join Group', 'bandhan-community' ); ?></span>
								<?php // Never true on first paint; hidden so both labels do not show at once. ?>
							<span x-show="joining" style="display:none"><?php esc_html_e( 'Joining…', 'bandhan-community' ); ?></span>
							</button>
						<?php elseif ( $bndc_role !== 'admin' ) : ?>
							<button class="bc-btn bc-btn--secondary bc-btn--sm"
								:disabled="leaving"
								x-on:click="leaveGroup()">
								<span x-show="! leaving"><?php bndc_icon( 'check', '', 14 ); ?> <?php esc_html_e( 'Joined', 'bandhan-community' ); ?></span>
								<span x-show="leaving" style="display:none"><?php esc_html_e( 'Leaving…', 'bandhan-community' ); ?></span>
							</button>
						<?php else : ?>
							<span class="bc-btn bc-btn--secondary bc-btn--sm" style="pointer-events:none">
								<?php bndc_icon( 'shield', '', 14 ); ?> <?php esc_html_e( 'Admin', 'bandhan-community' ); ?>
							</span>
						<?php endif; ?>
					<?php elseif ( in_array( $bndc_group->visibility ?? 'public', [ 'private', 'hidden' ], true ) ) : ?>
						<span class="bc-btn bc-btn--secondary bc-btn--sm" style="pointer-events:none">
							<?php bndc_icon( 'lock', '', 14 ); ?> <?php esc_html_e( 'Invite only', 'bandhan-community' ); ?>
						</span>
					<?php else : ?>
						<a href="<?php echo esc_url( wp_login_url( get_permalink() ) ); ?>"
							class="bc-btn bc-btn--primary bc-btn--sm">
							+ <?php esc_html_e( 'Join Group', 'bandhan-community' ); ?>
						</a>
					<?php endif; ?>

					<?php if ( $bndc_current_uid ) : ?>
						<!-- Group options: Mute (everyone) / Report (hidden for this
						     group's own managers, who manage instead of reporting). -->
						<div class="bc-dropdown" style="position:relative" x-on:click.outside="groupMenuOpen = false">
							<button type="button" class="bc-btn bc-btn--secondary bc-btn--sm bc-btn--icon"
								:aria-expanded="groupMenuOpen ? 'true' : 'false'"
								aria-label="<?php esc_attr_e( 'Group options', 'bandhan-community' ); ?>"
								x-on:click="groupMenuOpen = ! groupMenuOpen">
								<?php bndc_icon( 'dots', '', 16 ); ?>
							</button>
							<div class="bc-dropdown__menu" x-show="groupMenuOpen" x-transition x-cloak style="right:0;left:auto;top:calc(100% + 6px)">
								<button type="button" class="bc-dropdown__item"
									x-on:click="groupMenuOpen = false; toggleGroupMute()"
									x-text="groupMuted ? '<?php echo esc_js( __( 'Unmute group', 'bandhan-community' ) ); ?>' : '<?php echo esc_js( __( 'Mute group', 'bandhan-community' ) ); ?>'"></button>
								<?php if ( ! $bndc_is_admin ) : ?>
								<button type="button" class="bc-dropdown__item bc-dropdown__item--danger"
									x-on:click="groupMenuOpen = false; reportGroup()">
									<?php esc_html_e( 'Report group', 'bandhan-community' ); ?>
								</button>
								<?php endif; ?>
							</div>
						</div>
					<?php endif; ?>

					<?php do_action( 'bndc_group_action_buttons', $bndc_group_id ); ?>
				</div>
			</div>
		</div>

		<!-- Tabs -->
		<nav class="bc-profile__tabs" role="tablist" aria-label="<?php esc_attr_e( 'Group sections', 'bandhan-community' ); ?>">
			<?php foreach ( $bndc_tabs as $bndc_tab_slug => $bndc_tab_label ) : ?>
			<button
				class="bc-profile__tab"
				:class="{ active: currentTab === '<?php echo esc_attr( $bndc_tab_slug ); ?>' }"
				role="tab"
				:aria-selected="currentTab === '<?php echo esc_attr( $bndc_tab_slug ); ?>'"
				x-on:click="switchTab('<?php echo esc_attr( $bndc_tab_slug ); ?>')">
				<?php echo esc_html( $bndc_tab_label ); ?>
			</button>
			<?php endforeach; ?>
		</nav>

		<!-- Tab panels -->
		<main id="bc-group-content" role="tabpanel" :aria-label="currentTab + ' tab'">

			<!-- Feed tab -->
			<div x-show="currentTab === 'feed'">

				<?php if ( $bndc_is_member ) : ?>
				<!-- Composer trigger — opens the shared composer (media/poll/feeling/emoji). -->
				<div class="bc-composer-trigger bc-card">
					<?php bndc_avatar( $bndc_current_uid, 44, 'bc-composer-trigger__avatar' ); ?>
					<button type="button" class="bc-composer-trigger__input"
						x-on:click="window.dispatchEvent( new CustomEvent('bc-open-composer') )">
						<?php esc_html_e( 'Share something with the group…', 'bandhan-community' ); ?>
					</button>
				</div>

				<?php
				// Shared "Create post" composer (full toolbar). Posts into this group
				// and emits bc-post-created, which the group feed listens for below.
				bndc_get_template( 'partials/composer.php', [
					'bndc_ctx'      => 'group',
					'bndc_group_id' => $bndc_group_id,
					'bndc_uid'      => $bndc_current_uid,
				] );
				?>
				<?php endif; ?>

				<?php if ( get_option( 'bndc_feed_filter_tabs', true ) && get_option( 'bndc_feed_tab_media', true ) ) : ?>
				<!-- Feed filter tabs (parity with the main feed; group scope: All / Media) -->
				<div class="bc-feed-tabs" role="tablist" aria-label="<?php esc_attr_e( 'Filter posts', 'bandhan-community' ); ?>">
					<button type="button" class="bc-feed-tabs__tab" role="tab"
						:class="{ 'is-active': ! feedFilter }" :aria-selected="! feedFilter"
						x-on:click="setFeedFilter('')"><?php esc_html_e( 'All', 'bandhan-community' ); ?></button>
					<button type="button" class="bc-feed-tabs__tab" role="tab"
						:class="{ 'is-active': feedFilter === 'media' }" :aria-selected="feedFilter === 'media'"
						x-on:click="setFeedFilter('media')"><?php esc_html_e( 'Media', 'bandhan-community' ); ?></button>
				</div>
				<?php endif; ?>

				<div class="bc-feed" role="feed" :aria-busy="loadingFeed">
					<template x-if="loadingFeed && feed.length === 0">
						<div>
							<?php for ( $bndc_i = 0; $bndc_i < 3; $bndc_i++ ) : ?>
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

					<template x-for="item in feed" :key="item.id">
						<article class="bc-card bc-activity-item" :data-id="item.id">

							<!-- Pinned badge (Pro) -->
							<template x-if="item.is_pinned">
								<div class="bc-pin-badge" role="note">
									<svg width="12" height="12" viewBox="0 0 24 24" fill="currentColor" aria-hidden="true"><path d="M16 12V4h1V2H7v2h1v8l-2 2v2h5.2v6h1.6v-6H18v-2l-2-2z"/></svg>
									<?php esc_html_e( 'Pinned post', 'bandhan-community' ); ?>
								</div>
							</template>

							<div class="bc-activity-item__header">
								<img :src="item.author_avatar" :alt="item.author_name"
									class="bc-avatar bc-avatar--md" loading="lazy" width="40" height="40">
								<div class="bc-activity-item__meta">
									<span class="bc-activity-item__authorrow">
										<a :href="'/members/' + item.author_username + '/'" class="bc-activity-item__author" x-text="item.author_name"></a>
										<template x-if="item.feeling"><span class="bc-activity-feeling"><span x-text="feelingText(item.feeling)"></span> <span x-text="item.feeling.emoji"></span></span></template>
										<span class="bc-activity-item__action" x-show="item.is_stream" x-html="item.content" x-cloak></span>
									</span>
									<div class="bc-activity-item__byline">
										<time class="bc-activity-item__time" :datetime="item.created_at" x-text="timeAgo(item.created_at)"></time>
									<template x-if="item.is_edited">
										<span style="display:contents">
											<span class="bc-activity-item__dot" aria-hidden="true">·</span>
											<span class="bc-activity-item__edited"><?php esc_html_e( 'Edited', 'bandhan-community' ); ?></span>
										</span>
									</template>
										<span class="bc-activity-item__dot" aria-hidden="true">·</span>
										<span class="bc-activity-item__privacy" x-cloak x-show="(item.privacy || 'public') === 'public'" title="<?php esc_attr_e( 'Public', 'bandhan-community' ); ?>" aria-label="<?php esc_attr_e( 'Public', 'bandhan-community' ); ?>" role="img"><?php bndc_icon( 'globe', '', 12 ); ?></span>
										<span class="bc-activity-item__privacy" x-cloak x-show="item.privacy === 'friends'" title="<?php esc_attr_e( 'Friends', 'bandhan-community' ); ?>" aria-label="<?php esc_attr_e( 'Friends', 'bandhan-community' ); ?>" role="img"><?php bndc_icon( 'users', '', 12 ); ?></span>
										<span class="bc-activity-item__privacy" x-cloak x-show="item.privacy === 'private'" title="<?php esc_attr_e( 'Only me', 'bandhan-community' ); ?>" aria-label="<?php esc_attr_e( 'Only me', 'bandhan-community' ); ?>" role="img"><?php bndc_icon( 'lock', '', 12 ); ?></span>
										<!-- Location badge (Pro) — click to open map popup -->
										<template x-if="item.location && item.location.name">
											<span>
												<span class="bc-activity-item__dot" aria-hidden="true">·</span>
												<span class="bc-location-badge" x-data="{ mapOpen: false }">
													<button type="button" class="bc-activity-location"
														x-on:click.stop="mapOpen = !mapOpen"
														:aria-expanded="mapOpen"
														:title="item.location.name">
														<?php bndc_icon( 'map-pin', '', 14 ); ?> <span x-text="item.location.short || item.location.name"></span>
													</button>
													<div class="bc-location-map-popup" x-show="mapOpen" x-cloak
														x-on:click.outside="mapOpen = false"
														role="dialog" :aria-label="item.location.name">
														<template x-if="mapOpen && item.location.embed_url">
															<iframe class="bc-location-map-popup__iframe"
																:src="item.location.embed_url"
																loading="lazy"
																:title="'<?php echo esc_js( __( 'Map of', 'bandhan-community' ) ); ?> ' + (item.location.short || item.location.name)"
																frameborder="0" scrolling="no"
																marginheight="0" marginwidth="0"></iframe>
														</template>
														<div class="bc-location-map-popup__footer">
															<p class="bc-location-map-popup__name" x-text="item.location.name"></p>
															<div class="bc-location-map-popup__links">
																<a :href="item.location.gmap_url" class="bc-location-map-popup__link bc-location-map-popup__link--gmap" target="_blank" rel="noopener noreferrer" x-on:click.stop><?php esc_html_e( 'Google Maps', 'bandhan-community' ); ?></a>
																<a :href="'https://www.openstreetmap.org/' + item.location.osm_type + '/' + item.location.osm_id" class="bc-location-map-popup__link bc-location-map-popup__link--osm" target="_blank" rel="noopener noreferrer" x-on:click.stop><?php esc_html_e( 'OpenStreetMap', 'bandhan-community' ); ?></a>
															</div>
														</div>
													</div>
												</span>
											</span>
										</template>
									</div>
								</div>
								<?php if ( is_user_logged_in() ) : ?>
								<div class="bc-activity-item__menu bc-dropdown">
									<button class="bc-btn bc-btn--ghost bc-btn--icon" :aria-expanded="item.showMenu ? 'true' : 'false'" x-on:click="toggleMenu(item)" aria-label="<?php esc_attr_e( 'Options', 'bandhan-community' ); ?>"><?php bndc_icon( 'dots' ); ?></button>
									<div class="bc-dropdown__menu" x-show="item.showMenu" x-transition x-cloak x-on:click.outside="item.showMenu = false">
										<button type="button" class="bc-dropdown__item" x-show="canManage(item) && ! item.is_stream" x-on:click="startEdit(item)"><?php bndc_icon( 'pencil', '', 15 ); ?> <?php esc_html_e( 'Edit post', 'bandhan-community' ); ?></button>
										<button type="button" class="bc-dropdown__item bc-dropdown__item--danger" x-show="canManage(item)" x-on:click="deletePost(item)"><?php bndc_icon( 'trash', '', 15 ); ?> <?php esc_html_e( 'Delete post', 'bandhan-community' ); ?></button>
										<button type="button" class="bc-dropdown__item" x-show="! canManage(item)" x-on:click="reportPost(item)"><?php bndc_icon( 'flag', '', 15 ); ?> <?php esc_html_e( 'Report post', 'bandhan-community' ); ?></button>
										<button type="button" class="bc-dropdown__item" x-show="canPin && item.can_pin && ! item.is_pinned && ! item.is_stream" x-on:click="pinPost(item)">
											<svg width="13" height="13" viewBox="0 0 24 24" fill="currentColor" aria-hidden="true"><path d="M16 12V4h1V2H7v2h1v8l-2 2v2h5.2v6h1.6v-6H18v-2l-2-2z"/></svg>
											<?php esc_html_e( 'Pin post', 'bandhan-community' ); ?>
										</button>
										<button type="button" class="bc-dropdown__item" x-show="canPin && item.can_pin && item.is_pinned" x-on:click="unpinPost(item)">
											<svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M16 12V4h1V2H7v2h1v8l-2 2v2h5.2v6h1.6v-6H18v-2l-2-2zM3 3l18 18"/></svg>
											<?php esc_html_e( 'Unpin post', 'bandhan-community' ); ?>
										</button>
									</div>
								</div>
								<?php endif; ?>
							</div>
							<div class="bc-activity-item__content" x-html="item.content" x-show="! item.editing && item.content && ! item.is_stream"></div>

							<!-- Activity-stream image (cover / profile photo update) -->
							<div class="bc-activity-item__stream-media"
								:class="{
									'bc-activity-item__stream-media--avatar': item.type === 'profile_photo',
									'bc-activity-item__stream-media--cover': item.type === 'cover_photo'
								}"
								x-show="item.is_stream && item.stream_image" x-cloak>
								<img :src="item.stream_image" alt="" loading="lazy">
							</div>

							<!-- Activity-stream friend card -->
							<template x-if="item.is_stream && item.stream_card && item.stream_card.kind === 'user'">
								<div class="bc-usercard">
									<a class="bc-usercard__avatar" :href="item.stream_card.url">
										<img :src="item.stream_card.avatar" :alt="item.stream_card.name" loading="lazy">
									</a>
									<div class="bc-usercard__meta">
										<a class="bc-usercard__name" :href="item.stream_card.url" x-text="item.stream_card.name"></a>
										<span class="bc-usercard__sub" x-text="'@' + item.stream_card.username"></span>
									</div>
									<a class="bc-usercard__btn" :href="item.stream_card.url"><?php esc_html_e( 'View profile', 'bandhan-community' ); ?></a>
								</div>
							</template>

							<!-- Activity-stream group card (join / create) -->
							<template x-if="item.is_stream && item.stream_card && item.stream_card.kind !== 'user'">
								<div class="bc-groupcard"
									:style="'--bc-groupcard-cover:' + (item.stream_card.color || '') + ';--bc-groupcard-avatar:' + (item.stream_card.avatar_color || '')">
									<a class="bc-groupcard__cover" :href="item.stream_card.url"
										:style="item.stream_card.cover ? ('background-image:url(' + item.stream_card.cover + ')') : ''"></a>
									<div class="bc-groupcard__body">
										<a class="bc-groupcard__avatar" :href="item.stream_card.url">
											<img x-show="item.stream_card.avatar" :src="item.stream_card.avatar" alt="" loading="lazy">
											<span x-show="! item.stream_card.avatar" class="bc-groupcard__avatar-fallback"
												x-text="(item.stream_card.name || '?').charAt(0).toUpperCase()"></span>
										</a>
										<div class="bc-groupcard__meta">
											<a class="bc-groupcard__name" :href="item.stream_card.url" x-text="item.stream_card.name"></a>
											<span class="bc-groupcard__sub">
												<?php bndc_icon( 'globe', '', 12 ); ?>
												<span x-text="(item.stream_card.members || 0) + ' <?php echo esc_js( __( 'members', 'bandhan-community' ) ); ?>'"></span>
											</span>
										</div>
										<a class="bc-groupcard__btn" :href="item.stream_card.url"><?php esc_html_e( 'View group', 'bandhan-community' ); ?></a>
									</div>
								</div>
							</template>

							<!-- GIF attachment (Pro) -->
							<template x-if="item.gif && item.gif.url">
								<div class="bc-activity-gif">
									<img
										:src="item.gif.url"
										:alt="item.gif.title || 'GIF'"
										class="bc-activity-gif__img"
										loading="lazy">
								</div>
							</template>

							<!-- Link preview card (Pro) -->
							<template x-if="item.link_preview">
								<a class="bc-link-preview" :href="item.link_preview.url" target="_blank" rel="noopener noreferrer nofollow" x-on:click.stop>
									<template x-if="item.link_preview.image">
										<img class="bc-link-preview__image" :src="item.link_preview.image" alt="" loading="lazy">
									</template>
									<span class="bc-link-preview__body">
										<span class="bc-link-preview__site" x-text="item.link_preview.site"></span>
										<span class="bc-link-preview__title" x-text="item.link_preview.title"></span>
										<span class="bc-link-preview__desc" x-show="item.link_preview.description" x-text="item.link_preview.description"></span>
									</span>
								</a>
							</template>

							<!-- Inline map card (Pro) -->
							<template x-if="item.location && item.location.embed_url">
								<div class="bc-activity-map-card" x-data="{ mapLoaded: false }">
									<div class="bc-activity-map-card__placeholder" x-show="! mapLoaded" x-on:click="mapLoaded = true" role="button" tabindex="0" x-on:keydown.enter="mapLoaded = true">
										<?php bndc_icon( 'map-pin', 'bc-activity-map-card__pin', 20 ); ?>
										<div class="bc-activity-map-card__info">
											<span class="bc-activity-map-card__label" x-text="item.location.short || item.location.name"></span>
											<span class="bc-activity-map-card__hint"><?php esc_html_e( 'Tap to view map', 'bandhan-community' ); ?></span>
										</div>
									</div>
									<template x-if="mapLoaded">
										<div class="bc-activity-map-card__frame-wrap">
											<iframe
												:src="item.location.embed_url"
												class="bc-activity-map-card__iframe"
												loading="lazy"
												frameborder="0" scrolling="no"
												marginheight="0" marginwidth="0"
												:title="'<?php echo esc_js( __( 'Map of', 'bandhan-community' ) ); ?> ' + (item.location.short || item.location.name)">
											</iframe>
											<div class="bc-activity-map-card__footer">
												<a :href="item.location.gmap_url" class="bc-activity-map-card__link" target="_blank" rel="noopener noreferrer"><?php esc_html_e( 'Google Maps', 'bandhan-community' ); ?></a>
												<a :href="'https://www.openstreetmap.org/' + item.location.osm_type + '/' + item.location.osm_id" class="bc-activity-map-card__link" target="_blank" rel="noopener noreferrer"><?php esc_html_e( 'OpenStreetMap', 'bandhan-community' ); ?></a>
											</div>
										</div>
									</template>
								</div>
							</template>

							<!-- Reshared (embedded original) post -->
							<template x-if="item.is_share && item.shared">
								<div class="bc-reshare">
									<template x-if="item.shared.available">
										<div class="bc-reshare__inner">
											<div class="bc-reshare__header">
												<img :src="item.shared.author_avatar" :alt="item.shared.author_name"
													class="bc-avatar bc-avatar--sm" width="32" height="32" loading="lazy">
												<div class="bc-reshare__meta">
													<a :href="'/members/' + item.shared.author_username + '/'"
														class="bc-reshare__author" x-text="item.shared.author_name"></a>
													<span class="bc-reshare__time" x-text="timeAgo(item.shared.created_at)"></span>
												</div>
											</div>
											<div class="bc-reshare__content" x-html="item.shared.content"></div>
										</div>
									</template>
									<template x-if="! item.shared.available">
										<div class="bc-reshare__unavailable">
											<?php bndc_icon( 'eye', '', 18 ); ?>
											<span><?php esc_html_e( 'This post is no longer available.', 'bandhan-community' ); ?></span>
										</div>
									</template>
								</div>
							</template>

							<div class="bc-activity-item__edit" x-show="item.editing" x-cloak style="margin-bottom:var(--bc-space-4)">
								<textarea class="bc-textarea" x-model="item.editContent" rows="3" maxlength="<?php echo (int) get_option( 'bndc_max_post_length', 5000 ); ?>"></textarea>
								<div style="display:flex;gap:var(--bc-space-2);justify-content:flex-end;margin-top:var(--bc-space-2)">
									<button class="bc-btn bc-btn--ghost bc-btn--sm" x-on:click="cancelEdit(item)"><?php esc_html_e( 'Cancel', 'bandhan-community' ); ?></button>
									<button class="bc-btn bc-btn--primary bc-btn--sm" x-on:click="saveEdit(item)"><?php esc_html_e( 'Save', 'bandhan-community' ); ?></button>
								</div>
							</div>
							<div class="bc-activity-item__reactions">
								<span class="bc-reaction-count" x-show="item.reaction_count > 0"
									x-on:click="showReactors(item)"
									role="button" tabindex="0"
									x-on:keydown.enter="showReactors(item)"
									title="<?php esc_attr_e( 'See who reacted', 'bandhan-community' ); ?>">
									<?php bndc_icon( 'heart' ); ?>
									<span x-text="item.reaction_count"></span>
								</span>
								<div class="bc-reactions-right">
									<span class="bc-comment-count" x-show="item.comment_count > 0"
										x-on:click="item.showComments = ! item.showComments; if ( item.showComments ) loadComments( item )"
										x-text="item.comment_count + ' ' + ( item.comment_count == 1 ? '<?php echo esc_js( __( 'comment', 'bandhan-community' ) ); ?>' : '<?php echo esc_js( __( 'comments', 'bandhan-community' ) ); ?>' )"></span>
									<span class="bc-share-count" x-show="item.share_count > 0"
										x-text="item.share_count + ' ' + ( item.share_count == 1 ? '<?php echo esc_js( __( 'share', 'bandhan-community' ) ); ?>' : '<?php echo esc_js( __( 'shares', 'bandhan-community' ) ); ?>' )"></span>
								</div>
							</div>
							<div class="bc-activity-item__actions">
								<div class="bc-reaction-wrap"
									x-on:mouseenter="openPicker(item)"
									x-on:mouseleave="closePicker()">

									<!-- Reaction picker (Pro: shown when more than one reaction exists) -->
									<div class="bc-reaction-picker" x-show="reactionPickerId === item.id" x-cloak
										x-transition.opacity
										role="menu" aria-label="<?php esc_attr_e( 'Pick a reaction', 'bandhan-community' ); ?>">
										<template x-for="rt in pickerReactions" :key="rt.slug">
											<button type="button" class="bc-reaction-picker__btn"
												:class="{ 'bc-reaction-picker__btn--active': item.user_reaction === rt.slug }"
												x-on:click="react(item, rt.slug)"
												:aria-label="rt.label" role="menuitem">
												<span class="bc-reaction-picker__tip" x-text="rt.label" aria-hidden="true"></span>
												<span class="bc-reaction-picker__emoji" x-text="rt.emoji"></span>
											</button>
										</template>
									</div>

									<button
										class="bc-btn bc-btn--ghost bc-reaction-btn"
										:class="{ 'bc-btn--reacted': item.user_reacted }"
										:style="item.user_reacted && item.user_reaction ? ('color:' + ((reactionBySlug(item.user_reaction)||{}).color || '')) : ''"
										x-on:click="primaryReaction(item)"
										:aria-pressed="String(item.user_reacted)"
										:aria-label="reactionLabel(item)">
										<span x-show="! item.user_reacted"><?php bndc_icon( 'heart' ); ?></span>

										<!-- Reacted state needs its own icon — the outline
										     heart above is hidden once reacted, and under
										     480px the text label is hidden too, so without
										     this the button rendered completely empty. -->
										<span x-show="item.user_reacted" x-cloak x-text="reactionEmoji(item.user_reaction)"></span>

										<span class="bc-btn__label" x-text="reactionLabel(item)"></span>
									</button>
								</div>
								<button class="bc-btn bc-btn--ghost"
									x-on:click="item.showComments = ! item.showComments; if(item.showComments) loadComments(item)"
									:aria-expanded="String(item.showComments)"
									aria-label="<?php esc_attr_e( 'Comment', 'bandhan-community' ); ?>">
									<?php bndc_icon( 'comment' ); ?>
									<span class="bc-btn__label"><?php esc_html_e( 'Comment', 'bandhan-community' ); ?></span>
								</button>

								<?php if ( is_user_logged_in() && $bndc_is_member ) : ?>
								<button class="bc-btn bc-btn--ghost bc-share-btn"
									x-show="canReshare"
									:class="{ 'bc-btn--reacted': item.user_shared }"
									x-on:click="openShare(item)"
									:aria-pressed="String(item.user_shared)"
									aria-label="<?php esc_attr_e( 'Share', 'bandhan-community' ); ?>">
									<?php bndc_icon( 'share' ); ?>
									<span class="bc-btn__label"><?php esc_html_e( 'Share', 'bandhan-community' ); ?></span>
								</button>
								<?php endif; ?>

								<?php
								/**
								 * End of a group activity's action bar. The Alpine
								 * loop variable here is `item`.
								 *
								 * @since 1.9.1
								 * @param string $alpine_var Alpine loop variable name.
								 */
								do_action( 'bndc_activity_item_actions_end', 'item' );
								?>
							</div>

							<div class="bc-comments" x-show="item.showComments" x-transition>
								<div class="bc-comments__list">
									<template x-for="comment in (item.comments || [])" :key="comment.id">
										<div class="bc-comment">
											<img :src="comment.author_avatar" :alt="comment.author_name"
												class="bc-avatar bc-avatar--sm" loading="lazy" width="32" height="32">
											<div class="bc-comment__bubble">
												<div style="display:flex;align-items:baseline;gap:var(--bc-space-2);margin-bottom:2px">
													<a :href="'/members/' + comment.author_username + '/'"
														class="bc-comment__author" x-text="comment.author_name"></a><?php bndc_verified_badge_alpine( 'comment.author_verified', 13 ); ?>
													<span style="font-size:var(--bc-text-xs);color:var(--bc-text-muted)"
														x-text="timeAgo(comment.created_at)"></span>
												</div>
												<p class="bc-comment__text" x-html="comment.content_html" x-show="comment.content_html"></p><p class="bc-comment__text" x-text="comment.content" x-show="! comment.content_html"></p>
											</div>
										</div>
									</template>
								</div>
								<?php if ( is_user_logged_in() ) : ?>
								<div class="bc-comment-composer">
									<?php bndc_avatar( $bndc_current_uid, 32, 'bc-avatar--sm' ); ?>
									<div class="bc-emoji-wrap" x-on:click.outside="item._showEmoji = false">
										<button type="button" class="bc-comment-composer__attach"
											x-on:click="item._showEmoji = ! item._showEmoji"
											:aria-expanded="item._showEmoji ? 'true' : 'false'"
											title="<?php esc_attr_e( 'Add emoji', 'bandhan-community' ); ?>"
											aria-label="<?php esc_attr_e( 'Add emoji', 'bandhan-community' ); ?>">
											<span class="bc-emoji-btn__face" aria-hidden="true">&#128578;</span>
										</button>
										<template x-if="item._showEmoji">
											<div class="bc-emoji-pop" aria-label="<?php esc_attr_e( 'Emoji', 'bandhan-community' ); ?>">
												<emoji-picker class="bc-emoji-picker light" data-source="<?php echo esc_attr( BNDC_PLUGIN_URL . 'public/assets/vendor/emoji-picker-element/data.json' ); ?>" x-on:emoji-click="item.newComment = ( item.newComment || '' ) + $event.detail.unicode"></emoji-picker>
											</div>
										</template>
									</div>
									<input type="text" class="bc-input"
										x-model="item.newComment"
										placeholder="<?php esc_attr_e( 'Write a comment…', 'bandhan-community' ); ?>"
										x-on:keydown.enter.prevent="submitComment(item)">
									<button class="bc-btn bc-btn--primary bc-btn--sm"
										:disabled="! item.newComment?.trim() || item._commenting"
										x-on:click="submitComment(item)"
										style="flex-shrink:0">
										<?php esc_html_e( 'Send', 'bandhan-community' ); ?>
									</button>
								</div>
								<?php endif; ?>
							</div>
						</article>
					</template>

					<template x-if="! loadingFeed && feed.length === 0">
						<div class="bc-empty-state">
							<svg width="64" height="64" viewBox="0 0 64 64" fill="none" aria-hidden="true">
								<circle cx="32" cy="32" r="30" stroke="var(--bc-border)" stroke-width="2"/>
								<path d="M16 32h32M16 40h24M16 24h16" stroke="var(--bc-primary)" stroke-width="2.5" stroke-linecap="round"/>
							</svg>
							<h3><?php esc_html_e( 'No posts yet', 'bandhan-community' ); ?></h3>
							<p><?php echo $bndc_is_member
								? esc_html__( 'Be the first to post something!', 'bandhan-community' )
								: esc_html__( 'Join this group to start posting.', 'bandhan-community' ); ?></p>
						</div>
					</template>

					<?php if ( 'button' === get_option( 'bndc_feed_pagination', 'infinite' ) ) : ?>
					<div class="bc-load-more bc-load-more--button" x-show="feedCursor && ! loadingFeed">
						<button type="button" class="bc-btn bc-btn--secondary" x-on:click="loadMoreFeed()"><?php esc_html_e( 'Load more posts', 'bandhan-community' ); ?></button>
					</div>
					<?php else : ?>
					<div x-intersect="loadMoreFeed()" x-show="feedCursor && ! loadingFeed" style="height:1px" aria-hidden="true"></div>
					<?php endif; ?>
					<div x-show="loadingFeed && feed.length > 0" style="text-align:center;padding:var(--bc-space-4)">
						<div class="bc-spinner" style="margin:0 auto" role="status">
							<span class="bc-sr-only"><?php esc_html_e( 'Loading…', 'bandhan-community' ); ?></span>
						</div>
					</div>
				</div>
			</div>

			<!-- Members tab -->
			<div x-show="currentTab === 'members'">
				<div style="display:grid;grid-template-columns:repeat(auto-fill,minmax(220px,1fr));gap:var(--bc-space-3)">
					<template x-for="m in members" :key="m.user_id">
						<div class="bc-card bc-card--compact" style="display:flex;align-items:center;gap:var(--bc-space-3)">
							<img :src="m.avatar_url" :alt="m.name"
								class="bc-avatar bc-avatar--md" loading="lazy" width="40" height="40">
							<div style="flex:1;min-width:0">
								<a :href="'/members/' + m.username + '/'"
									class="bc-activity-item__author"
									style="display:block;white-space:nowrap;overflow:hidden;text-overflow:ellipsis"
									x-text="m.name"></a>
								<div style="font-size:var(--bc-text-xs);color:var(--bc-text-muted)" x-text="'@' + m.username"></div>
							</div>
							<span x-show="m.role === 'admin'" class="bc-badge bc-badge--primary">
								<?php esc_html_e( 'Admin', 'bandhan-community' ); ?>
							</span>
							<span x-show="m.role === 'moderator'" class="bc-badge bc-badge--neutral">
								<?php esc_html_e( 'Mod', 'bandhan-community' ); ?>
							</span>
						</div>
					</template>

					<template x-if="! loadingMembers && members.length === 0">
						<div class="bc-empty-state bc-empty-state--flat">
							<div class="bc-empty-state__icon"><?php bndc_icon( 'users', '', 40 ); ?></div>
							<h3><?php esc_html_e( 'No members yet', 'bandhan-community' ); ?></h3>
						</div>
					</template>
				</div>
			</div>

			<!-- Media tab -->
			<div x-show="currentTab === 'media'" x-cloak>
				<div class="bc-media-tab-grid" role="list">
					<template x-for="(item, idx) in media" :key="item.id">
						<button type="button" class="bc-media-tab-grid__item" role="listitem"
							:class="{ 'bc-media-tab-grid__item--file': item.type === 'document' }"
							x-on:click="openMedia(idx)"
							:aria-label="item.alt_text || '<?php echo esc_js( __( 'View media', 'bandhan-community' ) ); ?>'">
							<!-- Photo / GIF: img thumbnail -->
							<template x-if="item.type === 'photo' || item.type === 'gif'">
								<img :src="item.thumbnail_url" :alt="item.alt_text || ''" loading="lazy">
							</template>
							<!-- Video: browser renders first frame via preload="metadata"; play badge overlay -->
							<template x-if="item.type === 'video'">
								<span style="position:absolute;inset:0;display:block">
									<video :src="item.url" preload="metadata" muted playsinline
										style="width:100%;height:100%;object-fit:cover;display:block;pointer-events:none"></video>
									<span class="bc-media-tab-grid__play" aria-hidden="true"></span>
								</span>
							</template>
							<template x-if="item.type === 'document'">
								<span class="bc-media-file bc-media-file--tile">
									<span class="bc-media-file__icon" :data-ext="fileExt(item)" x-text="fileExt(item).toUpperCase()"></span>
									<span class="bc-media-file__name" x-text="item.alt_text || fileName(item)"></span>
								</span>
							</template>
						</button>
					</template>
				</div>
				<template x-if="! loadingMedia && media.length === 0">
					<div class="bc-empty-state">
						<div class="bc-empty-state__icon"><?php bndc_icon( 'image', '', 40 ); ?></div>
						<h3><?php esc_html_e( 'No media yet', 'bandhan-community' ); ?></h3>
					</div>
				</template>
				<div x-show="mediaNextCursor" style="text-align:center;margin-top:var(--bc-space-4)">
					<button type="button" class="bc-btn bc-btn--secondary" x-on:click="loadMedia()" :disabled="loadingMedia">
						<span x-show="! loadingMedia"><?php esc_html_e( 'Load more', 'bandhan-community' ); ?></span>
						<span x-show="loadingMedia"><?php esc_html_e( 'Loading…', 'bandhan-community' ); ?></span>
					</button>
				</div>
			</div>

			<!-- About tab — mirrors profile's "About" tab style -->
			<div x-show="currentTab === 'about'">
				<div class="bc-card">
					<h2 style="font-size:var(--bc-text-base);font-weight:600;margin:0 0 var(--bc-space-4)"><?php esc_html_e( 'About this group', 'bandhan-community' ); ?></h2>
					<div style="display:flex;flex-direction:column;gap:var(--bc-space-4)">

						<?php if ( ! empty( $bndc_group->description ) ) : ?>
						<div style="display:flex;align-items:flex-start;gap:var(--bc-space-3)">
							<?php bndc_icon( 'comment', 'bc-icon--lg', 18 ); ?>
							<p style="font-size:var(--bc-text-sm);color:var(--bc-text-secondary);margin:0;line-height:1.6">
								<?php echo esc_html( $bndc_group->description ); ?>
							</p>
						</div>
						<?php endif; ?>

						<div style="display:flex;align-items:center;gap:var(--bc-space-3)">
							<span style="font-size:18px;flex-shrink:0" aria-hidden="true">
								<?php echo $bndc_vis_icon; // phpcs:ignore WordPress.Security.EscapeOutput ?>
							</span>
							<span style="font-size:var(--bc-text-sm);color:var(--bc-text-secondary)">
								<?php
								$bndc_vis_full = [
									'public'  => __( 'Public — anyone can find and join', 'bandhan-community' ),
									'private' => __( 'Private — invite only', 'bandhan-community' ),
									'hidden'  => __( 'Hidden — not listed publicly', 'bandhan-community' ),
								];
								echo esc_html( $bndc_vis_full[ $bndc_group->visibility ] ?? ucfirst( $bndc_group->visibility ) );
								?>
							</span>
						</div>

						<div style="display:flex;align-items:center;gap:var(--bc-space-3)">
							<?php bndc_icon( 'calendar', 'bc-icon--lg', 18 ); ?>
							<span style="font-size:var(--bc-text-sm);color:var(--bc-text-secondary)">
								<?php
								printf(
									/* translators: %s: placeholder replaced at runtime. */ esc_html__( 'Created %s', 'bandhan-community' ),
									esc_html( date_i18n( get_option( 'date_format' ), strtotime( (string) $bndc_group->created_at ) ) )
								);
								?>
							</span>
						</div>

					</div>
				</div>
			</div>

			<?php if ( $bndc_can_manage ) : ?>
			<!-- Settings tab (group admins / moderators) -->
			<?php bndc_inline_start(); ?>
				.bc-member-remove {
					display:inline-flex; align-items:center; justify-content:center;
					width:38px; height:38px; flex:0 0 38px; box-sizing:border-box; padding:0;
					border:0; background:none; border-radius:50%; cursor:pointer;
					color:var(--bc-text-muted);
					transition:background .15s ease, color .15s ease;
				}
				.bc-member-remove:hover { background:var(--bc-error-faint, #fdecec); color:var(--bc-error); }
				.bc-member-remove:disabled { opacity:.5; cursor:default; }
			<?php bndc_inline_end( 'style' ); ?>
			<div x-show="currentTab === 'manage'" x-cloak style="display:flex;flex-direction:column;gap:var(--bc-space-4)">

				<div class="bc-card">
					<h2 style="font-size:var(--bc-text-base);font-weight:600;margin:0 0 var(--bc-space-4)"><?php esc_html_e( 'Group information', 'bandhan-community' ); ?></h2>
					<div class="bc-form-row">
						<label class="bc-label" for="bc-manage-name"><?php esc_html_e( 'Group Name', 'bandhan-community' ); ?></label>
						<input id="bc-manage-name" type="text" class="bc-input" x-model="editGroup.name" maxlength="100">
					</div>
					<div class="bc-form-row">
						<label class="bc-label" for="bc-manage-desc"><?php esc_html_e( 'Description', 'bandhan-community' ); ?></label>
						<textarea id="bc-manage-desc" class="bc-textarea" x-model="editGroup.description" rows="3" maxlength="500"></textarea>
					</div>
					<div class="bc-form-row">
						<label class="bc-label" for="bc-manage-vis"><?php esc_html_e( 'Visibility', 'bandhan-community' ); ?></label>
						<select id="bc-manage-vis" class="bc-select" x-model="editGroup.visibility">
							<option value="public"><?php esc_html_e( 'Public — anyone can find and join', 'bandhan-community' ); ?></option>
							<option value="private"><?php esc_html_e( 'Private — invite only', 'bandhan-community' ); ?></option>
							<option value="hidden"><?php esc_html_e( 'Hidden — not listed publicly', 'bandhan-community' ); ?></option>
						</select>
					</div>
					<div class="bc-notice bc-notice--error bc-notice--sm" x-show="editError" x-text="editError" role="alert" aria-live="polite"></div>
					<button class="bc-btn bc-btn--primary bc-btn--sm" :disabled="saving" x-on:click="saveGroup()">
						<span x-show="! saving"><?php esc_html_e( 'Save changes', 'bandhan-community' ); ?></span>
						<span x-show="saving"><?php esc_html_e( 'Saving…', 'bandhan-community' ); ?></span>
					</button>
				</div>

				<div class="bc-card">
					<div style="display:flex;align-items:center;justify-content:space-between;margin:0 0 var(--bc-space-4)">
						<h2 style="font-size:var(--bc-text-base);font-weight:600;margin:0"><?php esc_html_e( 'Members', 'bandhan-community' ); ?></h2>
						<button class="bc-btn bc-btn--secondary bc-btn--sm" x-on:click="openInvite()"><?php bndc_icon( 'plus', '', 14 ); ?> <?php esc_html_e( 'Invite people', 'bandhan-community' ); ?></button>
					</div>
					<template x-if="loadingMembers"><p style="color:var(--bc-text-muted);font-size:var(--bc-text-sm)"><?php esc_html_e( 'Loading…', 'bandhan-community' ); ?></p></template>
					<div style="display:flex;flex-direction:column">
						<template x-for="m in members" :key="m.user_id">
							<div style="display:flex;align-items:center;gap:var(--bc-space-3);padding:var(--bc-space-3) 0;border-bottom:1px solid var(--bc-border)">
								<img :src="m.avatar_url" :alt="m.name" width="40" height="40" style="border-radius:50%;flex:0 0 auto" loading="lazy">
								<div style="flex:1 1 auto;min-width:0">
									<div style="font-weight:600;font-size:var(--bc-text-sm)" x-text="m.name"></div>
									<div style="font-size:var(--bc-text-xs);color:var(--bc-text-muted)" x-text="'@' + m.username"></div>
								</div>
								<template x-if="m.user_id !== creatorId">
									<div style="display:flex;align-items:center;gap:var(--bc-space-2)">
<?php if ( $bndc_is_group_admin ) : ?>
										<select class="bc-select" :disabled="memberBusy === m.user_id" x-on:change="changeRole(m, $event.target.value)">
											<option value="member" :selected="m.role === 'member'"><?php esc_html_e( 'Member', 'bandhan-community' ); ?></option>
											<option value="moderator" :selected="m.role === 'moderator'"><?php esc_html_e( 'Moderator', 'bandhan-community' ); ?></option>
											<option value="admin" :selected="m.role === 'admin'"><?php esc_html_e( 'Admin', 'bandhan-community' ); ?></option>
										</select>
<?php else : ?>
										<span style="font-size:var(--bc-text-xs);color:var(--bc-text-secondary)" x-text="m.role"></span>
<?php endif; ?>
										<button type="button" class="bc-member-remove" :disabled="memberBusy === m.user_id" x-on:click="removeMember(m)" :aria-label="'<?php echo esc_js( __( 'Remove', 'bandhan-community' ) ); ?> ' + m.name" title="<?php esc_attr_e( 'Remove member', 'bandhan-community' ); ?>"><?php bndc_icon( 'trash', '', 16 ); ?></button>
									</div>
								</template>
								<template x-if="m.user_id === creatorId">
									<span style="font-size:var(--bc-text-xs);font-weight:600;padding:.15rem .5rem;border-radius:999px;background:var(--bc-surface-alt);color:var(--bc-text-secondary)"><?php esc_html_e( 'Owner', 'bandhan-community' ); ?></span>
								</template>
							</div>
						</template>
					</div>
				</div>

				<?php if ( $bndc_is_group_admin ) : ?>
				<div class="bc-card bc-card--danger">
					<h2 class="bc-card__danger-title"><?php esc_html_e( 'Danger zone', 'bandhan-community' ); ?></h2>
					<p style="font-size:var(--bc-text-sm);color:var(--bc-text-secondary);margin:0 0 var(--bc-space-4)"><?php esc_html_e( 'Deleting a group permanently removes it and all of its posts. This cannot be undone.', 'bandhan-community' ); ?></p>
					<button class="bc-btn bc-btn--danger bc-btn--sm" :disabled="deleting" x-on:click="deleteGroup()">
						<span x-show="! deleting"><?php bndc_icon( 'trash', '', 14 ); ?> <?php esc_html_e( 'Delete group', 'bandhan-community' ); ?></span>
						<span x-show="deleting"><?php esc_html_e( 'Deleting…', 'bandhan-community' ); ?></span>
					</button>
				</div>
				<?php endif; ?>

			</div>
			<?php endif; ?>

		</main>
	</div>

	<!-- Invite people modal -->
	<?php if ( $bndc_can_manage ) : ?>
	<template x-if="inviteOpen">
		<div class="bc-overlay" x-on:click.self="inviteOpen = false" x-on:keydown.escape.window="inviteOpen = false" role="dialog" aria-modal="true" aria-labelledby="bc-invite-title">
			<div class="bc-modal">
				<div class="bc-modal__header">
					<h3 class="bc-modal__title" id="bc-invite-title"><?php esc_html_e( 'Invite people', 'bandhan-community' ); ?></h3>
					<button class="bc-modal__close" x-on:click="inviteOpen = false" aria-label="<?php esc_attr_e( 'Close', 'bandhan-community' ); ?>"><?php bndc_icon( 'x', '', 18 ); ?></button>
				</div>
				<div class="bc-modal__body">
					<input type="search" class="bc-input" placeholder="<?php esc_attr_e( 'Search members…', 'bandhan-community' ); ?>" x-model.debounce.300ms="inviteSearch" x-on:input="searchCandidates()">
					<div style="margin-top:var(--bc-space-3);display:flex;flex-direction:column">
						<template x-if="inviteLoading"><p style="color:var(--bc-text-muted);font-size:var(--bc-text-sm)"><?php esc_html_e( 'Loading…', 'bandhan-community' ); ?></p></template>
						<template x-if="! inviteLoading && inviteCandidates.length === 0"><p style="color:var(--bc-text-muted);font-size:var(--bc-text-sm)"><?php esc_html_e( 'No members found.', 'bandhan-community' ); ?></p></template>
						<template x-for="u in inviteCandidates" :key="u.user_id">
							<div style="display:flex;align-items:center;gap:var(--bc-space-3);padding:var(--bc-space-2) 0;border-bottom:1px solid var(--bc-border)">
								<img :src="u.avatar_url" :alt="u.name" width="40" height="40" style="border-radius:50%;flex:0 0 auto" loading="lazy">
								<div style="flex:1 1 auto;min-width:0">
									<div style="font-weight:600;font-size:var(--bc-text-sm)" x-text="u.name"></div>
									<div style="font-size:var(--bc-text-xs);color:var(--bc-text-muted)" x-text="'@' + u.username"></div>
								</div>
								<button class="bc-btn bc-btn--primary bc-btn--sm" :disabled="invitedIds.includes(u.user_id)" x-on:click="sendInvite(u)">
									<span x-show="! invitedIds.includes(u.user_id)"><?php esc_html_e( 'Invite', 'bandhan-community' ); ?></span>
									<span x-show="invitedIds.includes(u.user_id)"><?php esc_html_e( 'Invited', 'bandhan-community' ); ?></span>
								</button>
							</div>
						</template>
					</div>
				</div>
				<div class="bc-modal__footer">
					<button class="bc-btn bc-btn--ghost" x-on:click="inviteOpen = false"><?php esc_html_e( 'Done', 'bandhan-community' ); ?></button>
				</div>
			</div>
		</div>
	</template>
	<?php endif; ?>

	<!-- Edit group modal (admin only) -->
	<?php if ( $bndc_is_admin ) : ?>
	<template x-if="showEdit">
		<div class="bc-modal-overlay" x-on:click.self="showEdit = false" role="dialog" aria-modal="true" aria-labelledby="bc-edit-group-title">
			<div class="bc-modal bc-card">
				<h3 id="bc-edit-group-title" style="margin-top:0"><?php esc_html_e( 'Edit Group', 'bandhan-community' ); ?></h3>

				<div class="bc-form-row">
					<label class="bc-label" for="bc-edit-group-name"><?php esc_html_e( 'Group Name', 'bandhan-community' ); ?></label>
					<input id="bc-edit-group-name" type="text" class="bc-input" x-model="editGroup.name" maxlength="100">
				</div>

				<div class="bc-form-row">
					<label class="bc-label" for="bc-edit-group-desc"><?php esc_html_e( 'Description', 'bandhan-community' ); ?></label>
					<textarea id="bc-edit-group-desc" class="bc-textarea" x-model="editGroup.description" rows="3"></textarea>
				</div>

				<div class="bc-form-row">
					<label class="bc-label" for="bc-edit-group-vis"><?php esc_html_e( 'Visibility', 'bandhan-community' ); ?></label>
					<select id="bc-edit-group-vis" class="bc-select" x-model="editGroup.visibility">
						<option value="public"><?php esc_html_e( 'Public — anyone can find and join', 'bandhan-community' ); ?></option>
						<option value="private"><?php esc_html_e( 'Private — invite only', 'bandhan-community' ); ?></option>
						<option value="hidden"><?php esc_html_e( 'Hidden — not listed publicly', 'bandhan-community' ); ?></option>
					</select>
				</div>

				<div class="bc-notice bc-notice--error bc-notice--sm" x-show="editError" x-text="editError" role="alert" aria-live="polite"></div>

				<div style="display:flex;gap:var(--bc-space-3);justify-content:flex-end;margin-top:var(--bc-space-5)">
					<button class="bc-btn bc-btn--secondary" x-on:click="showEdit = false"><?php esc_html_e( 'Cancel', 'bandhan-community' ); ?></button>
					<button class="bc-btn bc-btn--primary" :disabled="saving" x-on:click="saveGroup()">
						<span x-show="! saving"><?php esc_html_e( 'Save Changes', 'bandhan-community' ); ?></span>
						<span x-show="saving"><?php esc_html_e( 'Saving…', 'bandhan-community' ); ?></span>
					</button>
				</div>
			</div>
		</div>
	</template>
	<?php endif; ?>

	<?php do_action( 'bndc_after_group', $bndc_group_id ); ?>

	<!-- People who reacted modal -->
	<template x-if="reactorsOpen">
		<div class="bc-modal-overlay" x-on:click.self="closeReactors()" x-on:keydown.escape.window="closeReactors()"
			role="dialog" aria-modal="true" aria-label="<?php esc_attr_e( 'People who reacted', 'bandhan-community' ); ?>">
			<div class="bc-modal bc-card bc-reactors">
				<div class="bc-reactors__head">
					<h3 class="bc-reactors__title">
						<span class="bc-reactors__title-icon" aria-hidden="true"><?php bndc_icon( 'heart', '', 15 ); ?></span>
						<span x-text="reactors.length"></span> <?php esc_html_e( 'Reactions', 'bandhan-community' ); ?>
					</h3>
					<button type="button" class="bc-btn bc-btn--ghost bc-btn--icon" x-on:click="closeReactors()" aria-label="<?php esc_attr_e( 'Close', 'bandhan-community' ); ?>"><?php bndc_icon( 'x' ); ?></button>
				</div>
				<div class="bc-reactors__list">
					<template x-if="reactorsLoading">
						<div style="padding:var(--bc-space-5);text-align:center"><span class="bc-spinner" role="status"></span></div>
					</template>
					<template x-if="! reactorsLoading && reactors.length === 0">
						<p style="padding:var(--bc-space-4);color:var(--bc-text-muted);text-align:center"><?php esc_html_e( 'No reactions yet.', 'bandhan-community' ); ?></p>
					</template>
					<template x-for="u in reactors" :key="u.user_id">
						<a :href="'/members/' + u.username + '/'" class="bc-reactor-row">
							<span class="bc-reactor-row__avatar">
								<img :src="u.avatar_url" :alt="u.name" class="bc-avatar" width="44" height="44" loading="lazy">
								<span class="bc-reactor-row__badge bc-reactor-row__badge--emoji" aria-hidden="true" x-text="reactionEmoji(u.reaction_type)"></span>
							</span>
							<span class="bc-reactor-row__meta">
								<span class="bc-reactor-row__name" x-text="u.name"></span>
								<span class="bc-reactor-row__handle" x-text="'@' + u.username"></span>
							</span>
						</a>
					</template>
				</div>
			</div>
		</div>
	</template>

	<!-- Media lightbox -->
	<template x-if="lightboxOpen">
		<div class="bc-media-lightbox" x-on:click.self="closeLightbox()" x-on:keydown.escape.window="closeLightbox()"
			x-on:keydown.arrow-left.window="prevMedia()" x-on:keydown.arrow-right.window="nextMedia()"
			role="dialog" aria-modal="true" aria-label="<?php esc_attr_e( 'Media viewer', 'bandhan-community' ); ?>">
			<button type="button" class="bc-media-lightbox__close" x-on:click="closeLightbox()" aria-label="<?php esc_attr_e( 'Close', 'bandhan-community' ); ?>"><?php bndc_icon( 'x', '', 22 ); ?></button>
			<button type="button" class="bc-media-lightbox__nav bc-media-lightbox__nav--prev" x-show="media.length > 1" x-on:click="prevMedia()" aria-label="<?php esc_attr_e( 'Previous', 'bandhan-community' ); ?>"><?php bndc_icon( 'chevron-left', '', 24 ); ?></button>
			<div class="bc-media-lightbox__stage">
				<template x-if="lightboxItem && lightboxItem.type === 'video'">
					<video :src="lightboxItem.url" controls autoplay playsinline></video>
				</template>
				<template x-if="lightboxItem && lightboxItem.type === 'document'">
					<a class="bc-media-file bc-media-file--lightbox" :href="lightboxItem.url" target="_blank" rel="noopener noreferrer" download>
						<span class="bc-media-file__icon" :data-ext="fileExt(lightboxItem)" x-text="fileExt(lightboxItem).toUpperCase()"></span>
						<span class="bc-media-file__name" x-text="lightboxItem.alt_text || fileName(lightboxItem)"></span>
						<span class="bc-media-file__action"><?php esc_html_e( 'Open file', 'bandhan-community' ); ?></span>
					</a>
				</template>
				<template x-if="lightboxItem && lightboxItem.type !== 'video' && lightboxItem.type !== 'document'">
					<img :src="lightboxItem.url" :alt="lightboxItem.alt_text || ''">
				</template>
			</div>
			<button type="button" class="bc-media-lightbox__nav bc-media-lightbox__nav--next" x-show="media.length > 1" x-on:click="nextMedia()" aria-label="<?php esc_attr_e( 'Next', 'bandhan-community' ); ?>"><?php bndc_icon( 'chevron-right', '', 24 ); ?></button>
		</div>
	</template>

	<!-- Reshare modal -->
	<template x-if="shareOpen">
		<div class="bc-overlay" x-on:click.self="closeShare()" x-on:keydown.escape.window="closeShare()"
			role="dialog" aria-modal="true" aria-labelledby="bc-group-share-title">
			<div class="bc-modal bc-composer-modal">
				<div class="bc-modal__header">
					<h3 class="bc-modal__title" id="bc-group-share-title"><?php esc_html_e( 'Reshare post', 'bandhan-community' ); ?></h3>
					<button class="bc-modal__close" x-on:click="closeShare()" aria-label="<?php esc_attr_e( 'Close', 'bandhan-community' ); ?>"><?php bndc_icon( 'x', '', 18 ); ?></button>
				</div>
				<div class="bc-modal__body">
					<div class="bc-composer__author">
						<?php bndc_avatar( $bndc_current_uid, 44, 'bc-composer__avatar' ); ?>
						<div class="bc-composer__author-meta">
							<span class="bc-composer__author-name"><?php echo esc_html( wp_get_current_user()->display_name ); ?></span>
							<span class="bc-reshare-scope"><?php bndc_icon( 'users', '', 12 ); ?> <?php esc_html_e( 'Sharing in this group', 'bandhan-community' ); ?></span>
						</div>
					</div>
					<textarea class="bc-composer__input bc-composer__input--modal" x-ref="shareText" x-model="shareComment"
						placeholder="<?php esc_attr_e( 'Say something about this… (optional)', 'bandhan-community' ); ?>"
						rows="3" maxlength="<?php echo esc_attr( get_option( 'bndc_max_post_length', 5000 ) ); ?>"></textarea>
					<template x-if="sharePreview">
						<div class="bc-reshare bc-reshare--preview">
							<div class="bc-reshare__inner">
								<div class="bc-reshare__header">
									<img :src="sharePreview.author_avatar" :alt="sharePreview.author_name" class="bc-avatar bc-avatar--sm" width="32" height="32" loading="lazy">
									<div class="bc-reshare__meta">
										<span class="bc-reshare__author" x-text="sharePreview.author_name"></span>
										<span class="bc-reshare__time" x-text="timeAgo(sharePreview.created_at)"></span>
									</div>
								</div>
								<div class="bc-reshare__content" x-html="sharePreview.content"></div>
							</div>
						</div>
					</template>
				</div>
				<div class="bc-modal__footer bc-composer-modal__footer">
					<button class="bc-btn bc-btn--primary" :disabled="sharing" x-on:click="submitShare()" :class="{ 'bc-btn--loading': sharing }">
						<span x-show="! sharing"><?php esc_html_e( 'Reshare', 'bandhan-community' ); ?></span>
						<span x-show="sharing" x-cloak><?php esc_html_e( 'Resharing…', 'bandhan-community' ); ?></span>
					</button>
				</div>
			</div>
		</div>
	</template>
</div>

<?php bndc_inline_start(); ?>
.bc-type-badge{display:inline-flex;align-items:center;gap:3px;font-size:11px;font-weight:600;padding:2px 8px;border-radius:20px;border:1px solid transparent;line-height:1.6;white-space:nowrap}
<?php bndc_inline_end( 'style' ); ?>
<?php bndc_inline_start(); ?>
function bndcGroupSingle() {
	return {
		groupId:        <?php echo (int) $bndc_group_id; ?>,
		currentTab:     '<?php echo esc_js( $bndc_group_tab ); ?>',
		// Fixed base path for this group, e.g. "/groups/family-group-1/".
		groupBase:      '<?php echo esc_js( trailingslashit( (string) wp_parse_url( home_url( '/groups/' . $bndc_slug . '/' ), PHP_URL_PATH ) ) ); ?>',
		feed:           [],
		members:        [],
		media:            [],
		loadingMedia:     false,
		mediaNextCursor:  0,
		lightboxOpen:     false,
		lightboxIndex:    0,
		loadingFeed:    false,
		loadingMembers: false,
		feedCursor:     null,
		feedFilter:     '',
		newPost:        '',
		composerOpen:   false,
		posting:        false,
		joining:        false,
		leaving:        false,

		// Group moderation menu (Mute / Report) — seeded server-side.
		groupMenuOpen:  false,
		groupMuted:     <?php echo $bndc_group_muted ? 'true' : 'false'; ?>,
		showEdit:       false,
		saving:         false,
		editError:      '',
		editGroup:      {
			name:        '<?php echo esc_js( $bndc_group->name ); ?>',
			description: '<?php echo esc_js( $bndc_group->description ?? '' ); ?>',
			visibility:  '<?php echo esc_js( $bndc_group->visibility ); ?>',
		},
		restUrl:        '<?php echo esc_js( rest_url( BNDC_REST_NS ) ); ?>',
		nonce:          '<?php echo esc_js( $bndc_nonce ); ?>',
		currentUserId:  <?php echo (int) $bndc_current_uid; ?>,
		isAdmin:        <?php echo $bndc_is_admin ? 'true' : 'false'; ?>,
		reactorsOpen:    false,
		reactors:        [],
		reactorsLoading: false,
		// Custom reactions (Pro). Defaults to a single "Like".
		reactionTypes:    [],
		reactionPickerId: null,
		_pickerTimer:     null,

		// Reshare modal state.
		canReshare:   false,
		shareOpen:    false,
		shareTarget:  null,
		shareComment: '',
		sharePrivacy: 'public',
		sharing:      false,

		// Pin Posts (Pro).
		canPin: false,

		ajaxUrl:        '<?php echo esc_js( $bndc_ajax_url ); ?>',
		imageNonce:     '<?php echo esc_js( $bndc_group_image_nonce ); ?>',
		avatarUrl:      '<?php echo esc_js( $bndc_avatar_url ); ?>',
		coverUrl:       '<?php echo esc_js( $bndc_cover_url ); ?>',
		avatarUploading: false,
		avatarError:     '',
		coverUploading:  false,
		coverError:      '',

		// Management + invites.
		canManage:        <?php echo $bndc_can_manage ? 'true' : 'false'; ?>,
		creatorId:        <?php echo (int) ( $bndc_group->creator_id ?? 0 ); ?>,
		deleting:         false,
		memberBusy:       null,
		inviteOpen:       false,
		inviteSearch:     '',
		inviteCandidates: [],
		inviteLoading:    false,
		invitedIds:       [],

		async init() {
			try {
				this.reactionTypes = JSON.parse( this.$el.dataset.reactions || '[]' );
			} catch ( e ) { this.reactionTypes = []; }
			this.canReshare = this.$el.dataset.canReshare === '1';
			this.canPin     = this.$el.dataset.canPin     === '1';
			await this.loadFeed();
			if ( this.currentTab === 'members' || this.currentTab === 'manage' ) await this.loadMembers();
		},

		switchTab( tab ) {
			this.currentTab = tab;
			// Always build the URL from the group's fixed base path so tab
			// segments replace each other instead of stacking.
			history.replaceState( null, '', this.groupBase + ( tab !== 'feed' ? tab + '/' : '' ) );
			if ( ( tab === 'members' || tab === 'manage' ) && this.members.length === 0 ) this.loadMembers();
			if ( tab === 'media' && this.media.length === 0 ) this.loadMedia();
		},

		async loadMedia() {
			if ( this.loadingMedia ) return;
			this.loadingMedia = true;
			try {
				const params = new URLSearchParams({ per_page: 24 });
				if ( this.mediaNextCursor ) params.append( 'cursor', this.mediaNextCursor );
				const r    = await fetch( bndcRest( this.restUrl, `/media/group/${this.groupId}`, `${params}` ), { headers: { 'X-WP-Nonce': this.nonce } } );
				const json = await r.json();
				if ( json.success ) {
					this.media           = this.mediaNextCursor ? [ ...this.media, ...json.data ] : json.data;
					this.mediaNextCursor = json.meta?.next_cursor ?? null;
				}
			} catch(e) {} finally { this.loadingMedia = false; }
		},

		get lightboxItem() { return this.media[ this.lightboxIndex ] ?? null; },
		fileName( item ) { try { return decodeURIComponent( ( item.url || '' ).split( '/' ).pop() ); } catch(e) { return ( item.url || '' ).split( '/' ).pop(); } },
		fileExt( item ) { return ( ( item.alt_text || this.fileName( item ) || '' ).split( '.' ).pop() || '' ).toLowerCase(); },
		openMedia( idx ) {
			const item = this.media[ idx ];
			if ( item && item.type === 'document' ) { window.open( item.url, '_blank', 'noopener' ); return; }
			this.openLightbox( idx );
		},
		openLightbox( idx ) { this.lightboxIndex = idx; this.lightboxOpen = true; },
		closeLightbox() { this.lightboxOpen = false; },
		prevMedia() { this.lightboxIndex = ( this.lightboxIndex - 1 + this.media.length ) % this.media.length; },
		nextMedia() { this.lightboxIndex = ( this.lightboxIndex + 1 ) % this.media.length; },

		// Filter tab: '' (All) | 'media' — parity with the main feed tabs.
		async setFeedFilter( filter ) {
			if ( this.loadingFeed || filter === this.feedFilter ) return;
			this.feedFilter = filter;
			this.feedCursor = null;
			await this.loadFeed();
		},

		async loadFeed( append = false ) {
			if ( this.loadingFeed ) return;
			this.loadingFeed = true;
			try {
				const params = new URLSearchParams({ per_page: 10, group_id: this.groupId });
				if ( append && this.feedCursor ) params.append( 'cursor', this.feedCursor );
				if ( this.feedFilter ) params.append( 'filter', this.feedFilter );
				const r    = await fetch( bndcRest( this.restUrl, `/feed`, `${params}` ), { headers: { 'X-WP-Nonce': this.nonce } } );
				const json = await r.json();
				if ( json.success ) {
					const items = json.data.map( a => ({ ...a, showComments: false, comments: [], newComment: '', _commentsLoaded: false, _commenting: false }) );
				this.feed       = append ? [ ...this.feed, ...items ] : items;
					this.feedCursor = json.meta?.next_cursor ?? null;
				}
			} catch(e) {} finally { this.loadingFeed = false; }
		},

		async loadMoreFeed() { if ( this.feedCursor ) await this.loadFeed( true ); },

		async loadMembers() {
			this.loadingMembers = true;
			try {
				const r    = await fetch( `${this.restUrl}/groups/${this.groupId}/members`, { headers: { 'X-WP-Nonce': this.nonce } } );
				const json = await r.json();
				if ( json.success ) this.members = json.data;
			} catch(e) {} finally { this.loadingMembers = false; }
		},

		// A post created by the shared composer (partials/composer.php) — prepend
		// it to the group feed. Decorated with the per-item view state the feed
		// template expects.
		onComposerPost( activity ) {
			if ( ! activity || ! activity.id ) return;
			this.feed.unshift({
				...activity,
				showComments: false, comments: [], newComment: '',
				_commentsLoaded: false, _commenting: false,
				showMenu: false, editing: false, editContent: '', _saving: false,
			});
		},

		async joinGroup() {
			this.joining = true;
			try {
				const r    = await fetch( `${this.restUrl}/groups/${this.groupId}/members`, { method: 'POST', headers: { 'X-WP-Nonce': this.nonce } } );
				const json = await r.json();
				if ( json.success ) {
					window.location.reload();
				} else {
					window.bndcToast?.error( json.message || '<?php echo esc_js( __( 'Could not join this group.', 'bandhan-community' ) ); ?>' );
				}
			} catch(e) {} finally { this.joining = false; }
		},

		async leaveGroup() {
			if ( ! confirm( '<?php esc_html_e( 'Are you sure you want to leave this group?', 'bandhan-community' ); ?>' ) ) return;
			this.leaving = true;
			try {
				const r    = await fetch( `${this.restUrl}/groups/${this.groupId}/members/<?php echo (int) $bndc_current_uid; ?>`, { method: 'DELETE', headers: { 'X-WP-Nonce': this.nonce } } );
				const json = await r.json();
				if ( json.success ) window.location.reload();
			} catch(e) {} finally { this.leaving = false; }
		},

		async saveGroup() {
			if ( this.saving ) return;
			this.saving    = true;
			this.editError = '';
			try {
				const r    = await fetch( `${this.restUrl}/groups/${this.groupId}`, {
					method:  'PUT',
					headers: { 'Content-Type': 'application/json', 'X-WP-Nonce': this.nonce },
					body:    JSON.stringify( this.editGroup ),
				} );
				const json = await r.json();
				if ( json.success ) {
					this.showEdit = false;
					window.location.reload();
				} else {
					this.editError = json.message || '<?php esc_html_e( 'Failed to update group.', 'bandhan-community' ); ?>';
				}
			} catch(e) {
				this.editError = '<?php esc_html_e( 'An error occurred. Please try again.', 'bandhan-community' ); ?>';
			} finally { this.saving = false; }
		},

		// ── Member management ───────────────────────────────────
		async changeRole( member, role ) {
			this.memberBusy = member.user_id;
			try {
				const r = await fetch( `${this.restUrl}/groups/${this.groupId}/members/${member.user_id}/role`, {
					method:  'POST',
					headers: { 'Content-Type': 'application/json', 'X-WP-Nonce': this.nonce },
					body:    JSON.stringify({ role }),
				} );
				const json = await r.json();
				if ( json.success ) {
					member.role = role;
					if ( window.bndcToast ) bndcToast.success( '<?php echo esc_js( __( 'Role updated.', 'bandhan-community' ) ); ?>' );
				} else if ( window.bndcToast ) bndcToast.error( json.message || '<?php echo esc_js( __( 'Could not update role.', 'bandhan-community' ) ); ?>' );
			} catch(e) {} finally { this.memberBusy = null; }
		},

		async removeMember( member ) {
			if ( ! confirm( '<?php echo esc_js( __( 'Remove this member from the group?', 'bandhan-community' ) ); ?>' ) ) return;
			this.memberBusy = member.user_id;
			try {
				const r = await fetch( `${this.restUrl}/groups/${this.groupId}/members/${member.user_id}`, { method: 'DELETE', headers: { 'X-WP-Nonce': this.nonce } } );
				const json = await r.json();
				if ( json.success ) this.members = this.members.filter( m => m.user_id !== member.user_id );
				else if ( window.bndcToast ) bndcToast.error( json.message || '<?php echo esc_js( __( 'Could not remove member.', 'bandhan-community' ) ); ?>' );
			} catch(e) {} finally { this.memberBusy = null; }
		},

		async deleteGroup() {
			if ( ! confirm( '<?php echo esc_js( __( 'Delete this group permanently? This cannot be undone.', 'bandhan-community' ) ); ?>' ) ) return;
			this.deleting = true;
			try {
				const r = await fetch( `${this.restUrl}/groups/${this.groupId}`, { method: 'DELETE', headers: { 'X-WP-Nonce': this.nonce } } );
				const json = await r.json();
				if ( json.success ) window.location.href = this.groupBase.replace( /[^/]+\/$/, '' );
				else if ( window.bndcToast ) bndcToast.error( json.message || '<?php echo esc_js( __( 'Could not delete group.', 'bandhan-community' ) ); ?>' );
			} catch(e) {} finally { this.deleting = false; }
		},

		// ── Invites ─────────────────────────────────────────────
		openInvite() {
			this.inviteOpen   = true;
			this.inviteSearch = '';
			this.searchCandidates();
		},

		async searchCandidates() {
			this.inviteLoading = true;
			try {
				const params = new URLSearchParams({ search: this.inviteSearch });
				const r = await fetch( bndcRest( this.restUrl, `/groups/${this.groupId}/invite-candidates`, `${params}` ), { headers: { 'X-WP-Nonce': this.nonce } } );
				const json = await r.json();
				if ( json.success ) this.inviteCandidates = json.data;
			} catch(e) {} finally { this.inviteLoading = false; }
		},

		async sendInvite( user ) {
			try {
				const r = await fetch( `${this.restUrl}/groups/${this.groupId}/invites`, {
					method:  'POST',
					headers: { 'Content-Type': 'application/json', 'X-WP-Nonce': this.nonce },
					body:    JSON.stringify({ user_id: user.user_id }),
				} );
				const json = await r.json();
				if ( json.success ) {
					this.invitedIds.push( user.user_id );
					if ( window.bndcToast ) bndcToast.success( '<?php echo esc_js( __( 'Invitation sent.', 'bandhan-community' ) ); ?>' );
				} else if ( window.bndcToast ) bndcToast.error( json.message || '<?php echo esc_js( __( 'Could not send invite.', 'bandhan-community' ) ); ?>' );
			} catch(e) {}
		},

		async loadComments( item ) {
			if ( item._commentsLoaded ) return;
			item._commentsLoaded = true;
			try {
				const r    = await fetch( `${this.restUrl}/feed/${item.id}/comments`, { headers: { 'X-WP-Nonce': this.nonce } } );
				const json = await r.json();
				if ( json.success ) item.comments = json.data;
			} catch(e) {}
		},

		async submitComment( item ) {
			const text = item.newComment?.trim();
			if ( ! text || item._commenting ) return;
			item._commenting = true;
			try {
				const r    = await fetch( `${this.restUrl}/feed/${item.id}/comments`, {
					method:  'POST',
					headers: { 'Content-Type': 'application/json', 'X-WP-Nonce': this.nonce },
					body:    JSON.stringify({ content: text }),
				} );
				const json = await r.json();
				if ( json.success ) {
					if ( ! Array.isArray( item.comments ) ) item.comments = [];
					item.comments.push( json.data );
					item.comment_count++;
					item.newComment = '';
				}
			} catch(e) {} finally { item._commenting = false; }
		},

		// Reactions shown in the picker — only those with an emoji set.
		get pickerReactions() {
			return ( this.reactionTypes || [] ).filter( r => r.emoji && r.emoji.trim() !== '' );
		},
		get hasMultiReactions() { return this.pickerReactions.length > 1; },
		reactionBySlug( slug ) { return ( this.reactionTypes || [] ).find( r => r.slug === slug ) || null; },
		reactionEmoji( slug ) {
			const r = this.reactionBySlug( slug );
			return ( r && r.emoji ) ? r.emoji : '❤️';
		},
		// Text only. The emoji is rendered as the button's icon (see the
		// reacted-state span above), so including it here too showed it
		// twice wherever the label is visible.
		reactionLabel( item ) {
			const r = item.user_reaction ? this.reactionBySlug( item.user_reaction ) : null;
			if ( r && r.label ) return r.label;
			return '<?php echo esc_js( __( 'Like', 'bandhan-community' ) ); ?>';
		},
		openPicker( item ) {
			if ( ! this.hasMultiReactions ) return;
			clearTimeout( this._pickerTimer );
			this.reactionPickerId = item.id;
		},
		closePicker() {
			this._pickerTimer = setTimeout( () => { this.reactionPickerId = null; }, 250 );
		},

		// Set (or switch) a reaction via the Pro endpoint with accurate counts.
		async react( item, slug ) {
			this.reactionPickerId = null;
			try {
				const res  = await fetch( `${this.restUrl}/reactions/react`, {
					method:  'POST',
					headers: { 'Content-Type': 'application/json', 'X-WP-Nonce': this.nonce },
					body:    JSON.stringify({ object_type: 'activity', object_id: item.id, reaction: slug }),
				} );
				const json = await res.json();
				if ( json.success ) {
					item.reaction_count = json.data.count;
					item.user_reacted   = true;
					item.user_reaction  = json.data.reaction;
				}
			} catch ( e ) {}
		},

		async unreact( item ) {
			try {
				const res  = await fetch( `${this.restUrl}/reactions/react`, {
					method:  'DELETE',
					headers: { 'Content-Type': 'application/json', 'X-WP-Nonce': this.nonce },
					body:    JSON.stringify({ object_type: 'activity', object_id: item.id }),
				} );
				const json = await res.json();
				if ( json.success ) {
					item.reaction_count = json.data.count;
					item.user_reacted   = false;
					item.user_reaction  = '';
				}
			} catch ( e ) {}
		},

		// Main button: toggle off if reacted, else react with the default. Falls
		// back to the legacy like endpoint when Pro reactions are inactive.
		primaryReaction( item ) {
			const list = this.pickerReactions;
			if ( list.length === 0 ) return this.toggleReaction( item );
			if ( item.user_reacted ) return this.unreact( item );
			return this.react( item, list[0].slug );
		},

		async toggleReaction( item ) {
			if ( item.user_reacted ) {
				const res  = await fetch( `${this.restUrl}/reactions/react`, {
					method:  'DELETE',
					headers: { 'Content-Type': 'application/json', 'X-WP-Nonce': this.nonce },
					body:    JSON.stringify({ object_type: 'activity', object_id: item.id }),
				} );
				const json = await res.json().catch( () => ({}) );
				if ( json.success ) {
					item.user_reacted   = false;
					item.user_reaction  = '';
					item.reaction_count = json.data?.count ?? Math.max( 0, item.reaction_count - 1 );
				}
				return;
			}
			const res = await fetch( `${this.restUrl}/reactions`, {
				method:  'POST',
				headers: { 'Content-Type': 'application/json', 'X-WP-Nonce': this.nonce },
				body:    JSON.stringify({ object_type: 'activity', object_id: item.id, reaction: 'like' }),
			} );
			if ( ( await res.json() ).success ) {
				item.user_reacted    = true;
				item.reaction_count += 1;
			}
		},

		async showReactors( item ) {
			if ( ! item || item.reaction_count < 1 ) return;
			this.reactorsOpen    = true;
			this.reactorsLoading = true;
			this.reactors        = [];
			try {
				const r    = await fetch( `${this.restUrl}/reactions/${item.id}/users`, { headers: { 'X-WP-Nonce': this.nonce } } );
				const json = await r.json();
				if ( json.success ) {
					this.reactors = json.data;
					item.reaction_count = this.reactors.length;
				}
			} catch (e) {} finally { this.reactorsLoading = false; }
		},
		closeReactors() { this.reactorsOpen = false; this.reactors = []; },

		// --- Post options menu (edit / delete / report) ---
		toggleMenu( item ) {
			const willOpen = ! item.showMenu;
			this.feed.forEach( p => { p.showMenu = false; } );
			item.showMenu = willOpen;
		},
		canManage( item ) {
			return item.user_id === this.currentUserId || this.isAdmin;
		},
		startEdit( item ) {
			item.showMenu    = false;
			item.editContent = item.raw_content ?? '';
			item.editing     = true;
		},
		cancelEdit( item ) { item.editing = false; },
		async saveEdit( item ) {
			const text = item.editContent?.trim();
			if ( ! text || item._saving ) return;
			item._saving = true;
			try {
				const r = await fetch( `${this.restUrl}/feed/${item.id}`, { method: 'PUT', headers: { 'Content-Type': 'application/json', 'X-WP-Nonce': this.nonce }, body: JSON.stringify({ content: text }) } );
				const json = await r.json();
				if ( json.success ) {
					try {
						const r2 = await fetch( `${this.restUrl}/feed/${item.id}`, { headers: { 'X-WP-Nonce': this.nonce } } );
						const j2 = await r2.json();
						if ( j2.success ) { item.content = j2.data.content; item.raw_content = j2.data.raw_content; }
					} catch (e) { item.content = text; }
					item.editing = false;
					window.bndcToast?.success( '<?php echo esc_js( __( 'Post updated.', 'bandhan-community' ) ); ?>' );
				} else {
					window.bndcToast?.error( json.message || '<?php echo esc_js( __( 'Could not update post.', 'bandhan-community' ) ); ?>' );
				}
			} catch (e) {
				window.bndcToast?.error( '<?php echo esc_js( __( 'Could not update post.', 'bandhan-community' ) ); ?>' );
			} finally { item._saving = false; }
		},
		async deletePost( item ) {
			item.showMenu = false;
			if ( ! confirm( '<?php echo esc_js( __( 'Delete this post? This cannot be undone.', 'bandhan-community' ) ); ?>' ) ) return;
			try {
				const r = await fetch( `${this.restUrl}/feed/${item.id}`, { method: 'DELETE', headers: { 'X-WP-Nonce': this.nonce } } );
				if ( (await r.json()).success ) {
					// Keep the original's share count in sync when a reshare is removed.
					if ( item.is_share && item.shared && item.shared.id ) {
						this.feed.forEach( p => {
							if ( p.id === item.shared.id ) {
								p.share_count = Math.max( 0, ( p.share_count || 0 ) - 1 );
								p.user_shared = false;
							}
						} );
					}
					this.feed = this.feed.filter( p => p.id !== item.id );
					window.bndcToast?.success( '<?php echo esc_js( __( 'Post deleted.', 'bandhan-community' ) ); ?>' );
				} else {
					window.bndcToast?.error( '<?php echo esc_js( __( 'Could not delete post.', 'bandhan-community' ) ); ?>' );
				}
			} catch (e) {
				window.bndcToast?.error( '<?php echo esc_js( __( 'Could not delete post.', 'bandhan-community' ) ); ?>' );
			}
		},
		async toggleGroupMute() {
			try {
				// POST + override header instead of literal DELETE — some local
				// servers hang/reject DELETE; WP core translates the override.
				const r = await fetch( `${this.restUrl}/groups/${this.groupId}/mute`, {
					method:  'POST',
					headers: { 'X-WP-Nonce': this.nonce, ...( this.groupMuted ? { 'X-HTTP-Method-Override': 'DELETE' } : {} ) },
				} );
				const json = await r.json();
				if ( json.success ) {
					this.groupMuted = ! this.groupMuted;
					window.bndcToast?.success( json.message );
				} else {
					window.bndcToast?.error( json.message || '<?php echo esc_js( __( 'Something went wrong.', 'bandhan-community' ) ); ?>' );
				}
			} catch (e) {
				window.bndcToast?.error( '<?php echo esc_js( __( 'Something went wrong.', 'bandhan-community' ) ); ?>' );
			}
		},

		async reportGroup() {
			// Same lightweight prompt flow reportPost() uses on this page.
			const reason = window.prompt( '<?php echo esc_js( __( 'Why are you reporting this group?', 'bandhan-community' ) ); ?>' );
			if ( ! reason || ! reason.trim() ) return;
			try {
				const r = await fetch( `${this.restUrl}/reports`, { method: 'POST', headers: { 'Content-Type': 'application/json', 'X-WP-Nonce': this.nonce }, body: JSON.stringify({ object_type: 'group', object_id: this.groupId, reason: reason.trim() }) } );
				const json = await r.json();
				if ( json.success ) { window.bndcToast?.success( json.message || '<?php echo esc_js( __( 'Report submitted. Thank you.', 'bandhan-community' ) ); ?>' ); }
				else { window.bndcToast?.error( json.message || '<?php echo esc_js( __( 'Could not submit report.', 'bandhan-community' ) ); ?>' ); }
			} catch (e) {
				window.bndcToast?.error( '<?php echo esc_js( __( 'Could not submit report.', 'bandhan-community' ) ); ?>' );
			}
		},

		async reportPost( item ) {
			item.showMenu = false;
			const reason = window.prompt( '<?php echo esc_js( __( 'Why are you reporting this post?', 'bandhan-community' ) ); ?>' );
			if ( ! reason || ! reason.trim() ) return;
			try {
				const r = await fetch( `${this.restUrl}/reports`, { method: 'POST', headers: { 'Content-Type': 'application/json', 'X-WP-Nonce': this.nonce }, body: JSON.stringify({ object_type: 'activity', object_id: item.id, reason: reason.trim() }) } );
				const json = await r.json();
				if ( json.success ) { window.bndcToast?.success( json.message || '<?php echo esc_js( __( 'Report submitted.', 'bandhan-community' ) ); ?>' ); }
				else { window.bndcToast?.error( json.message || '<?php echo esc_js( __( 'Could not submit report.', 'bandhan-community' ) ); ?>' ); }
			} catch (e) {
				window.bndcToast?.error( '<?php echo esc_js( __( 'Could not submit report.', 'bandhan-community' ) ); ?>' );
			}
		},

		// -- Pin Posts (Pro) --
		async pinPost( item ) {
			if ( ! this.canPin ) return;
			item.showMenu = false;
			try {
				const r    = await fetch( `${this.restUrl}/feed/${item.id}/pin`, { method: 'POST', headers: { 'X-WP-Nonce': this.nonce } } );
				const json = await r.json();
				if ( json.success ) {
					item.is_pinned = true;
					this.feed = [ item, ...this.feed.filter( f => f.id !== item.id ) ];
					window.bndcToast?.success( json.message || '<?php echo esc_js( __( 'Post pinned.', 'bandhan-community' ) ); ?>' );
				} else { window.bndcToast?.error( json.message || '<?php echo esc_js( __( 'Could not pin post.', 'bandhan-community' ) ); ?>' ); }
			} catch (e) { window.bndcToast?.error( '<?php echo esc_js( __( 'Could not pin post.', 'bandhan-community' ) ); ?>' ); }
		},
		async unpinPost( item ) {
			if ( ! this.canPin ) return;
			item.showMenu = false;
			try {
				const r    = await fetch( `${this.restUrl}/feed/${item.id}/pin`, { method: 'DELETE', headers: { 'X-WP-Nonce': this.nonce } } );
				const json = await r.json();
				if ( json.success ) {
					item.is_pinned = false;
					window.bndcToast?.success( json.message || '<?php echo esc_js( __( 'Post unpinned.', 'bandhan-community' ) ); ?>' );
				} else { window.bndcToast?.error( json.message || '<?php echo esc_js( __( 'Could not unpin post.', 'bandhan-community' ) ); ?>' ); }
			} catch (e) { window.bndcToast?.error( '<?php echo esc_js( __( 'Could not unpin post.', 'bandhan-community' ) ); ?>' ); }
		},

		// -- Reshare --
		get sharePreview() {
			const t = this.shareTarget;
			if ( ! t ) return null;
			if ( t.is_share && t.shared && t.shared.available ) return t.shared;
			return {
				author_name:     t.author_name,
				author_avatar:   t.author_avatar,
				author_username: t.author_username,
				content:         t.content,
				created_at:      t.created_at,
			};
		},

		openShare( item ) {
			if ( ! this.canReshare ) return;
			item.showMenu     = false;
			this.shareTarget  = item;
			this.shareComment = '';
			this.sharePrivacy = 'public';
			this.shareOpen    = true;
			this.$nextTick( () => { this.$refs.shareText && this.$refs.shareText.focus(); } );
		},

		closeShare() {
			this.shareOpen    = false;
			this.shareTarget  = null;
			this.shareComment = '';
		},

		async submitShare() {
			if ( ! this.shareTarget || this.sharing ) return;
			this.sharing = true;
			try {
				const r = await fetch( `${this.restUrl}/feed/${this.shareTarget.id}/share`, {
					method:  'POST',
					headers: { 'Content-Type': 'application/json', 'X-WP-Nonce': this.nonce },
					body:    JSON.stringify({ content: this.shareComment, privacy: this.sharePrivacy, group_id: this.groupId }),
				} );
				const json = await r.json();
				if ( json.success ) {
					const sharedId = json.data.shared && json.data.shared.id;
					this.feed.forEach( p => {
						if ( p.id === this.shareTarget.id || p.id === sharedId ) {
							p.share_count = ( p.share_count || 0 ) + 1;
							p.user_shared = true;
						}
					} );
					this.feed.unshift( { ...json.data, showComments: false, comments: [], newComment: '', _commentsLoaded: false, _commenting: false, showMenu: false, editing: false, editContent: '', _saving: false } );
					this.closeShare();
					window.bndcToast && window.bndcToast.success( json.message || '<?php echo esc_js( __( 'Post reshared!', 'bandhan-community' ) ); ?>' );
				} else {
					window.bndcToast && window.bndcToast.error( json.message || '<?php echo esc_js( __( 'Could not reshare this post.', 'bandhan-community' ) ); ?>' );
				}
			} catch (e) {
				window.bndcToast && window.bndcToast.error( '<?php echo esc_js( __( 'Could not reshare this post.', 'bandhan-community' ) ); ?>' );
			} finally {
				this.sharing = false;
			}
		},

		feelingText( f ) {
			if ( ! f ) return '';
			if ( f.type === 'activity' ) return '<?php echo esc_js( __( 'is', 'bandhan-community' ) ); ?> ' + f.label + ( f.detail ? ' ' + f.detail : '' );
			return '<?php echo esc_js( __( 'is feeling', 'bandhan-community' ) ); ?> ' + f.label;
		},

		timeAgo( d ) {
			const s = Math.floor( (Date.now() - new Date(d)) / 1000 );
			if ( s < 60 )    return '<?php esc_html_e( 'Just now', 'bandhan-community' ); ?>';
			if ( s < 3600 )  return Math.floor(s/60) + '<?php esc_html_e( 'm ago', 'bandhan-community' ); ?>';
			if ( s < 86400 ) return Math.floor(s/3600) + '<?php esc_html_e( 'h ago', 'bandhan-community' ); ?>';
			return Math.floor(s/86400) + '<?php esc_html_e( 'd ago', 'bandhan-community' ); ?>';
		},

		async uploadGroupAvatar( event ) {
			const file = event.target.files?.[0];
			if ( ! file ) return;
			if ( file.size > 2 * 1024 * 1024 ) {
				this.avatarError = '<?php esc_html_e( 'File too large. Max 2 MB.', 'bandhan-community' ); ?>';
				event.target.value = '';
				return;
			}
			this.avatarError    = '';
			this.avatarUploading = true;
			const form = new FormData();
			form.append( 'avatar', file );
			form.append( 'action', 'bndc_upload_group_avatar' );
			form.append( 'nonce', this.imageNonce );
			form.append( 'group_id', this.groupId );
			try {
				const r    = await fetch( this.ajaxUrl, { method: 'POST', body: form } );
				const json = await r.json();
				if ( json.success ) {
					this.avatarUrl = json.data.avatar_url + '?v=' + Date.now();
				} else {
					this.avatarError = json.data?.message || '<?php esc_html_e( 'Upload failed.', 'bandhan-community' ); ?>';
				}
			} catch (e) {
				this.avatarError = '<?php esc_html_e( 'An error occurred. Please try again.', 'bandhan-community' ); ?>';
			} finally {
				this.avatarUploading = false;
				event.target.value = '';
			}
		},

		async removeGroupAvatar() {
			if ( ! confirm( '<?php esc_html_e( 'Remove group photo?', 'bandhan-community' ); ?>' ) ) return;
			const form = new FormData();
			form.append( 'action', 'bndc_remove_group_avatar' );
			form.append( 'nonce', this.imageNonce );
			form.append( 'group_id', this.groupId );
			try {
				const r    = await fetch( this.ajaxUrl, { method: 'POST', body: form } );
				const json = await r.json();
				if ( json.success ) this.avatarUrl = '';
			} catch (e) {}
		},

		async uploadGroupCover( event ) {
			const file = event.target.files?.[0];
			if ( ! file ) return;
			if ( file.size > 4 * 1024 * 1024 ) {
				this.coverError = '<?php esc_html_e( 'File too large. Max 4 MB.', 'bandhan-community' ); ?>';
				event.target.value = '';
				return;
			}
			this.coverError    = '';
			this.coverUploading = true;
			const form = new FormData();
			form.append( 'cover', file );
			form.append( 'action', 'bndc_upload_group_cover' );
			form.append( 'nonce', this.imageNonce );
			form.append( 'group_id', this.groupId );
			try {
				const r    = await fetch( this.ajaxUrl, { method: 'POST', body: form } );
				const json = await r.json();
				if ( json.success ) {
					this.coverUrl = json.data.cover_url + '?v=' + Date.now();
				} else {
					this.coverError = json.data?.message || '<?php esc_html_e( 'Upload failed.', 'bandhan-community' ); ?>';
				}
			} catch (e) {
				this.coverError = '<?php esc_html_e( 'An error occurred. Please try again.', 'bandhan-community' ); ?>';
			} finally {
				this.coverUploading = false;
				event.target.value = '';
			}
		},

		async removeGroupCover() {
			if ( ! confirm( '<?php esc_html_e( 'Remove cover photo?', 'bandhan-community' ); ?>' ) ) return;
			const form = new FormData();
			form.append( 'action', 'bndc_remove_group_cover' );
			form.append( 'nonce', this.imageNonce );
			form.append( 'group_id', this.groupId );
			try {
				const r    = await fetch( this.ajaxUrl, { method: 'POST', body: form } );
				const json = await r.json();
				if ( json.success ) this.coverUrl = '';
			} catch (e) {}
		},
	};
}
<?php bndc_inline_end( 'script' ); ?>
<?php // Emoji-picker web component — same locally-bundled copy the feed uses (no CDN, per WP.org guideline 8). ?>
<?php bndc_enqueue_emoji_picker(); ?>
