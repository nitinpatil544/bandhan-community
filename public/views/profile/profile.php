<?php
/**
 * Template: User Profile Page
 *
 * Override: {theme}/bandhan-community/profile/profile.php
 *
 * @package Bandhan Community
 * @var array $atts Shortcode attributes.
 */

if ( ! defined( 'ABSPATH' ) ) exit;

// Resolve profile user from URL or shortcode attr.
$bndc_username  = get_query_var( 'bndc_member' );
$bndc_profile_tab = sanitize_key( get_query_var( 'bndc_profile_tab', 'posts' ) );

if ( $bndc_username ) {
	$bndc_profile_user = get_user_by( 'login', $bndc_username );
} elseif ( ! empty( $atts['user_id'] ) ) {
	$bndc_profile_user = get_userdata( (int) $atts['user_id'] );
} else {
	$bndc_profile_user = wp_get_current_user();
}

if ( ! $bndc_profile_user || ! $bndc_profile_user->exists() ) {
	echo '<div class="bc-wrap"><div class="bc-empty-state">';
	echo '<div class="bc-empty-state__icon">' . bndc_icon_html( 'user', '', 48 ) . '</div>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- trusted inline SVG markup.
	echo '<h3>' . esc_html__( 'User not found', 'bandhan-community' ) . '</h3>';
	echo '<p>' . esc_html__( 'This profile does not exist or has been removed.', 'bandhan-community' ) . '</p>';
	echo '</div></div>';
	return;
}

$bndc_uid          = $bndc_profile_user->ID;
$bndc_current_uid  = bndc_current_user_id();
$bndc_is_own       = $bndc_uid === $bndc_current_uid;
$bndc_bio          = (string) get_user_meta( $bndc_uid, 'bndc_bio', true );
// Use custom-uploaded avatar first; fall back to Gravatar.
$bndc_custom_avatar = (string) get_user_meta( $bndc_uid, 'bndc_avatar_url', true );
// Only an uploaded avatar can be removed — there is nothing to delete when
// the picture is coming from Gravatar or the WordPress default.
$bndc_has_custom_avatar = '' !== $bndc_custom_avatar;
$bndc_avatar_url    = $bndc_custom_avatar ?: get_avatar_url( $bndc_uid, [ 'size' => 120 ] );
$bndc_cover_url    = (string) get_user_meta( $bndc_uid, 'bndc_cover_url', true );

// Editable identity + profile fields.
$bndc_headline   = (string) get_user_meta( $bndc_uid, 'bndc_headline', true );
$bndc_location   = (string) get_user_meta( $bndc_uid, 'bndc_location', true );
$bndc_website    = (string) $bndc_profile_user->user_url;
$bndc_first_name = (string) $bndc_profile_user->first_name;
$bndc_last_name  = (string) $bndc_profile_user->last_name;
$bndc_nickname   = (string) get_user_meta( $bndc_uid, 'nickname', true );
$bndc_social     = [
	'x'         => (string) get_user_meta( $bndc_uid, 'bndc_social_x', true ),
	'instagram' => (string) get_user_meta( $bndc_uid, 'bndc_social_instagram', true ),
	'linkedin'  => (string) get_user_meta( $bndc_uid, 'bndc_social_linkedin', true ),
	'github'    => (string) get_user_meta( $bndc_uid, 'bndc_social_github', true ),
];

// Birthday (Birthdays module, free — powers the dashboard "Birthdays"
// widget). Only ever loaded for the profile owner; the module's own privacy
// setting controls who else can see it, so it's never fetched for viewers.
$bndc_birthdays_enabled  = bndc_is_module_enabled( 'birthdays' );
$bndc_birthday_month     = 0;
$bndc_birthday_day       = 0;
$bndc_birthday_year      = '';
$bndc_birthday_show_year = false;
$bndc_birthday_privacy   = 'friends';
if ( $bndc_is_own && $bndc_birthdays_enabled ) {
	$bndc_birthday_data = ( new \BandhanCommunity\Modules\Birthdays\BirthdayRepository() )->get_own( $bndc_uid );
	if ( $bndc_birthday_data ) {
		$bndc_birthday_month     = $bndc_birthday_data['birth_month'];
		$bndc_birthday_day       = $bndc_birthday_data['birth_day'];
		$bndc_birthday_year      = $bndc_birthday_data['birth_year'] ?? '';
		$bndc_birthday_show_year = $bndc_birthday_data['show_year'];
		$bndc_birthday_privacy   = $bndc_birthday_data['privacy'];
	}
}

// Follow / following feature toggle (Settings → Users & Groups).
$bndc_follow_enabled = (bool) get_option( 'bndc_enable_follow', true );

// Friend/follow status is computed server-side (instead of only fetched via
// REST after page load) so the "Add friend"/"Follow" buttons render in their
// correct state on the very first paint. Previously they always started in
// the default state and flipped to the real one once the REST call resolved
// — a visible flash of the wrong button on every profile load.
$bndc_friend_status   = 'none';
$bndc_is_following    = false;
$bndc_follower_count  = 0;
$bndc_following_count = 0;

$bndc_is_muted_user   = false;
$bndc_is_blocked_user = false;

if ( ! $bndc_is_own && $bndc_current_uid ) {
	$bndc_friend_repo   = new \BandhanCommunity\Modules\Friends\FriendRepository();
	$bndc_friend_status = $bndc_friend_repo->get_friendship_status( $bndc_current_uid, $bndc_uid );

	// Moderation state for the header "..." menu (Mute / Block / Report).
	$bndc_is_muted_user   = bndc_is_muted( $bndc_current_uid, $bndc_uid );
	$bndc_is_blocked_user = ( 'blocked' === $bndc_friend_status );

	if ( $bndc_follow_enabled ) {
		$bndc_follow_repo     = new \BandhanCommunity\Modules\Follow\FollowRepository();
		$bndc_is_following    = $bndc_follow_repo->is_following( $bndc_current_uid, $bndc_uid );
		$bndc_follower_count  = $bndc_follow_repo->count_followers( $bndc_uid );
		$bndc_following_count = $bndc_follow_repo->count_following( $bndc_uid );
	}
}

// Counts, computed here rather than only fetched over REST after paint.
//
// They used to start as em-dash placeholders and fill in when the request
// resolved, so every refresh showed "— — —" for a moment before the real
// numbers appeared. Three indexed COUNT(*) queries are cheaper than that
// flicker, and the REST call still runs afterwards and overwrites these, so a
// number that changes between render and response is still corrected.
$bndc_profile_repo = new \BandhanCommunity\Modules\Profile\ProfileRepository();

$bndc_stats = [
	'post_count'   => $bndc_profile_repo->get_post_count( $bndc_uid ),
	'friend_count' => $bndc_profile_repo->get_friend_count( $bndc_uid ),
	'group_count'  => $bndc_profile_repo->get_group_count( $bndc_uid ),
];

$bndc_rest_url = esc_url( rest_url( BNDC_REST_NS ) );
$bndc_nonce    = wp_create_nonce( 'wp_rest' );

/**
 * Filter profile tabs shown.
 *
 * @since 1.0.0
 * @param array $tabs    ['slug' => 'Label'] map.
 * @param int   $user_id Profile user ID.
 */
$bndc_tab_defaults = [
	'posts'   => __( 'Posts', 'bandhan-community' ),
	'friends' => __( 'Friends', 'bandhan-community' ),
	'groups'  => __( 'Groups', 'bandhan-community' ),
];

// Media tab: available whenever the Media module is enabled.
if ( function_exists( 'bndc_is_module_enabled' ) ? bndc_is_module_enabled( 'media' ) : true ) {
	$bndc_tab_defaults['media'] = __( 'Media', 'bandhan-community' );
}

$bndc_tab_defaults['about'] = __( 'About', 'bandhan-community' );

// The owner gets Edit Profile + Settings tabs on their own profile.
if ( $bndc_is_own ) {
	$bndc_tab_defaults['edit']     = __( 'Edit Profile', 'bandhan-community' );
	$bndc_tab_defaults['settings'] = __( 'Settings', 'bandhan-community' );
}

$bndc_tabs = apply_filters( 'bndc_profile_tabs', $bndc_tab_defaults, $bndc_uid );

// Reaction types (shared with the feed, so reactions behave identically).
$bndc_reaction_types = (array) apply_filters( 'bndc_feed_reaction_types', [
	[ 'slug' => 'like', 'label' => __( 'Like', 'bandhan-community' ), 'emoji' => '', 'color' => '' ],
] );
?>
<div class="bc-wrap" id="bc-profile-app"
	data-user-id="<?php echo esc_attr( $bndc_uid ); ?>"
	data-is-own="<?php echo $bndc_is_own ? '1' : '0'; ?>"
	data-nonce="<?php echo esc_attr( $bndc_nonce ); ?>"
	data-rest-url="<?php echo esc_attr( $bndc_rest_url ); ?>"
	data-reactions="<?php echo esc_attr( wp_json_encode( array_values( $bndc_reaction_types ) ) ); ?>"
	data-can-reshare="<?php echo apply_filters( 'bndc_reshare_enabled', is_user_logged_in() ) ? '1' : '0'; ?>"
	data-can-pin="<?php echo apply_filters( 'bndc_pin_enabled', false ) ? '1' : '0'; ?>"
	x-data="bndcProfile()"
	x-init="init()"
	x-on:bc-post-created.window="onComposerPost($event.detail)">

	<a class="bc-skip-link" href="#bc-profile-content"><?php esc_html_e( 'Skip to profile content', 'bandhan-community' ); ?></a>

	<?php do_action( 'bndc_before_profile', $bndc_uid ); ?>

	<?php
	// Generated cover colour, seeded by display name exactly as the members
	// directory seeds its card covers — so a member with no cover photo keeps
	// the same colour when you open their profile. Every profile used to show
	// one shared gradient here regardless of whose it was.
	//
	// Handed to CSS as a custom property so the declaration itself stays in
	// bandhan-community.css and a theme can still override it.
	?>
	<div class="bc-profile bc-profile--side bc-profile--member"
		style="--bc-member-cover:<?php echo esc_attr( bndc_member_color( (string) $bndc_profile_user->display_name ) ); ?>">

		<!-- Cover photo -->
		<div class="bc-profile__cover" role="img" aria-label="<?php esc_attr_e( 'Cover photo', 'bandhan-community' ); ?>">
			<img :src="coverUrl || ''"
				x-show="coverUrl"
				alt=""
				loading="lazy"
				style="width:100%;height:100%;object-fit:cover;display:block">
			<?php if ( $bndc_is_own ) : ?>
				<div class="bc-profile__cover-edit">
					<!-- Upload button -->
					<label for="bc-cover-upload"
						class="bc-btn bc-btn--sm bc-btn--secondary bc-profile__cover-btn"
						style="cursor:pointer">
						<template x-if="! coverUploading">
							<span style="display:flex;align-items:center;gap:5px">
								<svg width="14" height="14" viewBox="0 0 20 20" fill="none" aria-hidden="true"><path d="M3 13v3a1 1 0 0 0 1 1h12a1 1 0 0 0 1-1v-3M10 3v10M6 7l4-4 4 4" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round"/></svg>
								<?php esc_html_e( 'Edit cover', 'bandhan-community' ); ?>
							</span>
						</template>
						<template x-if="coverUploading">
							<span style="display:flex;align-items:center;gap:5px">
								<span class="bc-spinner bc-spinner--xs" role="status"></span>
								<?php esc_html_e( 'Uploading…', 'bandhan-community' ); ?>
							</span>
						</template>
					</label>
					<input id="bc-cover-upload" type="file" accept="image/jpeg,image/png,image/webp,image/gif"
						class="bc-sr-only"
						x-on:change="uploadCover($event)"
						aria-label="<?php esc_attr_e( 'Upload cover photo', 'bandhan-community' ); ?>">

					<!-- Remove button (only shown when cover exists) -->
					<button
						x-show="coverUrl"
						class="bc-btn bc-btn--sm bc-profile__cover-btn"
						style="background:rgba(0,0,0,.45);color:#fff;border-color:transparent"
						x-on:click="removeCover()"
						:disabled="coverUploading"
						type="button">
						<?php esc_html_e( 'Remove', 'bandhan-community' ); ?>
					</button>
				</div>

				<!-- Cover upload error -->
				<p x-show="coverError" x-text="coverError"
					role="alert"
					class="bc-img-error-tooltip bc-img-error-tooltip--cover">
				</p>
			<?php endif; ?>
		</div>

		<!-- Hero section -->
		<div class="bc-profile__hero">

			<!-- Avatar + name row -->
			<div class="bc-profile__top">

				<div class="bc-profile__avatar-wrap">
					<div class="bc-avatar-wrap" style="position:relative">
						<?php
						/*
						 * src is printed, not only bound.
						 *
						 * With `:src` alone the server sends an <img> with no src
						 * at all, so until Alpine boots the browser has a sized
						 * box and nothing to put in it — and renders the alt text
						 * instead. That is the member's name appearing as raw text
						 * inside the avatar circle on every load, clipped by the
						 * circle. Printing src means the image is already correct
						 * in the HTML and starts downloading during parse; the
						 * binding stays so an upload still swaps it live.
						 *
						 * loading="lazy" is wrong here for the same reason: this
						 * image is the top of the page, never below the fold, and
						 * lazy defers the very request we want earliest.
						 */
						?>
						<img src="<?php echo esc_url( $bndc_avatar_url ); ?>"
							:src="avatarUrl"
							alt="<?php echo esc_attr( $bndc_profile_user->display_name ); ?>"
							class="bc-avatar bc-avatar--2xl"
							decoding="async"
							fetchpriority="high"
							id="bc-profile-avatar">

						<?php if ( $bndc_is_own ) : ?>
						<!-- Camera overlay -->
						<label for="bc-avatar-upload"
							class="bc-profile__avatar-edit-btn"
							:class="{ 'bc-profile__avatar-edit-btn--loading': avatarUploading }"
							aria-label="<?php esc_attr_e( 'Change profile photo', 'bandhan-community' ); ?>"
							style="cursor:pointer">
							<template x-if="! avatarUploading">
								<svg width="16" height="16" viewBox="0 0 20 20" fill="none" aria-hidden="true">
									<path d="M14 3l3 3-9 9H5v-3L14 3z" stroke="currentColor" stroke-width="1.5" stroke-linejoin="round"/>
								</svg>
							</template>
							<template x-if="avatarUploading">
								<span class="bc-spinner bc-spinner--xs" role="status"></span>
							</template>
						</label>
						<input id="bc-avatar-upload" type="file"
							accept="image/jpeg,image/png,image/webp,image/gif"
							class="bc-sr-only"
							x-on:change="uploadAvatar($event)">

						<!-- Only shown once a photo has actually been uploaded. -->
						<button type="button"
							class="bc-profile__avatar-remove-btn"
							x-show="hasCustomAvatar"
							x-cloak
							:disabled="avatarUploading"
							x-on:click="removeAvatar()"
							aria-label="<?php esc_attr_e( 'Remove profile photo', 'bandhan-community' ); ?>"
							title="<?php esc_attr_e( 'Remove profile photo', 'bandhan-community' ); ?>">
							<svg width="14" height="14" viewBox="0 0 20 20" fill="none" aria-hidden="true">
								<path d="M5 5l10 10M15 5L5 15" stroke="currentColor" stroke-width="2" stroke-linecap="round"/>
							</svg>
						</button>

						<!-- Avatar upload error -->
						<p x-show="avatarError" x-text="avatarError"
							role="alert"
							class="bc-img-error-tooltip">
						</p>
						<?php endif; ?>
					</div>
				</div>

				<!-- Name + username, beside the avatar -->
				<div class="bc-profile__heading">
					<h1 class="bc-profile__name">
						<span <?php echo $bndc_is_own ? 'x-text="displayName"' : ''; ?>><?php echo esc_html( $bndc_profile_user->display_name ); ?></span>
						<?php bndc_verified_badge( $bndc_uid, 18 ); ?>
					</h1>
					<p class="bc-profile__username">@<?php echo esc_html( $bndc_profile_user->user_login ); ?></p>

					<!-- Member type badges (Pro, shown when enabled in Settings) -->
					<?php if ( get_option( 'bndc_show_member_types', true ) && function_exists( 'bndc_is_pro' ) && bndc_is_pro() ) : ?>
					<div x-show="memberTypes.length > 0" x-cloak style="display:flex;flex-wrap:wrap;gap:4px;margin-top:6px">
						<template x-for="mt in memberTypes" :key="mt.id">
							<span class="bc-type-badge"
								:style="'background:' + mt.color + '20;color:' + mt.color + ';border-color:' + mt.color + '60'">
								<span x-show="mt.icon" x-text="mt.icon + ' '" aria-hidden="true"></span><span x-text="mt.name"></span>
							</span>
						</template>
					</div>
					<?php endif; ?>
				</div>
			</div><!-- /.bc-profile__top -->

			<div class="bc-profile__info">
				<div class="bc-profile__info-main">

					<?php if ( $bndc_bio ) : ?>
					<p class="bc-profile__bio" id="bc-profile-bio" x-show="! editingBio"><?php echo esc_html( $bndc_bio ); ?></p>
					<?php elseif ( $bndc_is_own ) : ?>
					<!-- Only the profile owner sees the "add a bio" prompt; other visitors
					     get nothing here instead of an empty <p> (which still renders a
					     blank line via its default margin). -->
					<p class="bc-profile__bio bc-text-muted" id="bc-profile-bio" x-show="! editingBio">
						<?php esc_html_e( 'Add a bio to tell people about yourself.', 'bandhan-community' ); ?>
					</p>
					<?php endif; ?>

					<?php if ( $bndc_is_own ) : ?>
					<div x-show="editingBio" x-transition>
						<textarea class="bc-textarea"
							x-model="bioText"
							:maxlength="bioLimit"
							rows="3"
							placeholder="<?php esc_attr_e( 'Write something about yourself…', 'bandhan-community' ); ?>"
							aria-label="<?php esc_attr_e( 'Bio', 'bandhan-community' ); ?>"></textarea>
						<div class="bc-char-count" :class="{ 'bc-char-count--warn': bioText.length > bioLimit - 20 }">
							<span x-text="bioText.length"></span>/<span x-text="bioLimit"></span>
						</div>
						<div style="display:flex;gap:var(--bc-space-2);margin-top:var(--bc-space-2)">
							<button class="bc-btn bc-btn--primary bc-btn--sm" x-on:click="saveBio()"><?php esc_html_e( 'Save', 'bandhan-community' ); ?></button>
							<button class="bc-btn bc-btn--secondary bc-btn--sm" x-on:click="editingBio=false"><?php esc_html_e( 'Cancel', 'bandhan-community' ); ?></button>
						</div>
					</div>
					<?php endif; ?>

					<div class="bc-profile__stats" role="list">
						<div class="bc-profile__stat" role="listitem" x-on:click="switchTab('posts')" style="cursor:pointer">
							<span class="bc-profile__stat-value" x-text="stats.post_count"><?php echo esc_html( number_format_i18n( $bndc_stats['post_count'] ) ); ?></span>
							<span class="bc-profile__stat-label"><?php esc_html_e( 'Posts', 'bandhan-community' ); ?></span>
						</div>
						<div class="bc-profile__stat" role="listitem" x-on:click="switchTab('friends')" style="cursor:pointer">
							<span class="bc-profile__stat-value" x-text="stats.friend_count"><?php echo esc_html( number_format_i18n( $bndc_stats['friend_count'] ) ); ?></span>
							<span class="bc-profile__stat-label"><?php esc_html_e( 'Friends', 'bandhan-community' ); ?></span>
						</div>
						<div class="bc-profile__stat" role="listitem" x-on:click="switchTab('groups')" style="cursor:pointer">
							<span class="bc-profile__stat-value" x-text="stats.group_count"><?php echo esc_html( number_format_i18n( $bndc_stats['group_count'] ) ); ?></span>
							<span class="bc-profile__stat-label"><?php esc_html_e( 'Groups', 'bandhan-community' ); ?></span>
						</div>
					</div>

					<?php
					/**
					 * Compact achievement-badge strip in the profile header. The
					 * FULL grid (earned + locked) lives in the profile's own
					 * "Badges" tab — keeping it out of the header stops a ~250px
					 * block pushing the composer and feed below the fold. The Pro
					 * Gamification module hooks here to print a few earned badges
					 * plus an "n / total" counter that jumps to that tab.
					 *
					 * @since 1.0.0
					 * @param int $bndc_uid The profile owner's user ID.
					 */
					do_action( 'bndc_profile_header_badges', (int) $bndc_uid );
					?>
				</div>

				<!-- Action buttons -->
				<div class="bc-profile__actions">
					<?php
					if ( ! $bndc_is_own && is_user_logged_in() ) :
						/*
						 * The whole button is rendered in its real state server-side.
						 *
						 * Every piece of it used to be decided by Alpine alone, so the
						 * first paint — before Alpine had run — showed a grey button
						 * with all four labels at once: "Add friend ✓ Request sent ✓
						 * Accept ✓ Friends". x-show had not hidden anything yet and
						 * :class had not coloured anything yet.
						 *
						 * $bndc_friend_status is already known here, so the colour class
						 * is printed and the three states that are not current are
						 * printed with display:none. Alpine then takes over: x-show
						 * removes that inline display when a state becomes current,
						 * and .bc-btn__state supplies the layout.
						 */
						$bndc_friend_btn_class = [
							'none'             => 'bc-btn--primary',
							'request_received' => 'bc-btn--primary',
							'accepted'         => 'bc-btn--secondary',
							'request_sent'     => 'bc-btn--pending',
						][ $bndc_friend_status ] ?? 'bc-btn--primary';

						// Printed on every state span except the current one.
						$bndc_hide_unless = static fn( string $state ): string =>
							$bndc_friend_status === $state ? '' : ' style="display:none"';
						?>
						<button class="bc-btn bc-btn--sm <?php echo esc_attr( $bndc_friend_btn_class ); ?>"
							:class="{
								'bc-btn--primary':   friendStatus === 'none' || friendStatus === 'request_received',
								'bc-btn--secondary': friendStatus === 'accepted',
								'bc-btn--pending':    friendStatus === 'request_sent',
							}"
							:title="friendStatus === 'request_sent' ? '<?php echo esc_js( __( 'Click to cancel this friend request', 'bandhan-community' ) ); ?>' : null"
							x-on:click="toggleFriend()"
							:disabled="friendLoading">
							<span class="bc-btn__state" x-show="friendStatus === 'none'"<?php echo $bndc_hide_unless( 'none' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>>
								<svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5"><path d="M16 21v-2a4 4 0 0 0-4-4H6a4 4 0 0 0-4 4v2"/><circle cx="9" cy="7" r="4"/><line x1="19" y1="8" x2="19" y2="14"/><line x1="22" y1="11" x2="16" y2="11"/></svg>
								<?php esc_html_e( 'Add friend', 'bandhan-community' ); ?>
							</span>
							<span class="bc-btn__state" x-show="friendStatus === 'request_sent'"<?php echo $bndc_hide_unless( 'request_sent' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>><?php bndc_icon( 'check', '', 14 ); ?> <?php esc_html_e( 'Request sent', 'bandhan-community' ); ?></span>
							<span class="bc-btn__state" x-show="friendStatus === 'request_received'"<?php echo $bndc_hide_unless( 'request_received' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>>
								<svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5"><polyline points="20 6 9 17 4 12"/></svg>
								<?php esc_html_e( 'Accept', 'bandhan-community' ); ?>
							</span>
							<span class="bc-btn__state" x-show="friendStatus === 'accepted'"<?php echo $bndc_hide_unless( 'accepted' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>>
								<svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5"><polyline points="20 6 9 17 4 12"/></svg>
								<?php esc_html_e( 'Friends', 'bandhan-community' ); ?>
							</span>
						</button>
						<?php if ( $bndc_follow_enabled ) : ?>
						<?php
						/*
						 * x-if, not x-show, was the problem here: a <template> has no
						 * rendered content until Alpine evaluates it, so before boot
						 * this button was a correctly-sized pill containing nothing at
						 * all. x-show keeps both labels in the HTML and hides one, so
						 * the server can decide which is visible on first paint.
						 */
						$bndc_follow_btn_class = $bndc_is_following ? 'bc-btn--secondary' : 'bc-btn--primary';
						?>
						<button class="bc-btn bc-btn--sm bc-btn__state <?php echo esc_attr( $bndc_follow_btn_class ); ?>"
							x-show="followEnabled"
							:class="isFollowing ? 'bc-btn--secondary' : 'bc-btn--primary'"
							x-on:click="toggleFollow()"
							:disabled="followLoading">
							<span class="bc-btn__state" x-show="! isFollowing"<?php echo $bndc_is_following ? ' style="display:none"' : ''; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>>
								<svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5"><path d="M12 5v14M5 12h14"/></svg>
								<?php esc_html_e( 'Follow', 'bandhan-community' ); ?>
							</span>
							<span class="bc-btn__state" x-show="isFollowing"<?php echo $bndc_is_following ? '' : ' style="display:none"'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>>
								<svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5"><polyline points="20 6 9 17 4 12"/></svg>
								<?php esc_html_e( 'Following', 'bandhan-community' ); ?>
							</span>
						</button>
						<?php endif; ?>

						<a href="<?php echo esc_url( home_url( '/messages/' ) ); ?>"
							class="bc-btn bc-btn--secondary bc-btn--sm bc-btn__state">
							<svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M21 15a2 2 0 0 1-2 2H7l-4 4V5a2 2 0 0 1 2-2h14a2 2 0 0 1 2 2z"/></svg>
							<?php esc_html_e( 'Message', 'bandhan-community' ); ?>
						</a>

						<!-- Member options: Mute / Block-Unblock / Report -->
						<div class="bc-dropdown" style="position:relative" x-on:click.outside="modShowMenu = false">
							<button type="button" class="bc-btn bc-btn--secondary bc-btn--sm bc-btn--icon"
								:aria-expanded="modShowMenu ? 'true' : 'false'"
								aria-label="<?php esc_attr_e( 'Member options', 'bandhan-community' ); ?>"
								x-on:click="modShowMenu = ! modShowMenu">
								<?php bndc_icon( 'dots', '', 16 ); ?>
							</button>
							<div class="bc-dropdown__menu" x-show="modShowMenu" x-transition x-cloak style="right:0;left:auto;top:calc(100% + 6px)">
								<button type="button" class="bc-dropdown__item"
									x-on:click="modShowMenu = false; modToggleMute()"
									x-text="modMuted ? '<?php echo esc_js( __( 'Unmute', 'bandhan-community' ) ); ?>' : '<?php echo esc_js( __( 'Mute', 'bandhan-community' ) ); ?>'"></button>
								<button type="button" class="bc-dropdown__item bc-dropdown__item--danger"
									x-on:click="modShowMenu = false; modToggleBlock()"
									x-text="modBlocked ? '<?php echo esc_js( __( 'Unblock', 'bandhan-community' ) ); ?>' : '<?php echo esc_js( __( 'Block', 'bandhan-community' ) ); ?>'"></button>
								<button type="button" class="bc-dropdown__item bc-dropdown__item--danger"
									x-on:click="modShowMenu = false; modReportOpen = true">
									<?php esc_html_e( 'Report', 'bandhan-community' ); ?>
								</button>
							</div>
						</div>
					<?php endif; ?>

					<?php do_action( 'bndc_profile_action_buttons', $bndc_uid ); ?>
				</div>
			</div>
		</div><!-- /.bc-profile__hero -->

		<!-- Profile tabs -->
		<nav class="bc-profile__tabs" role="tablist" aria-label="<?php esc_attr_e( 'Profile sections', 'bandhan-community' ); ?>">
			<?php foreach ( $bndc_tabs as $bndc_tab_slug => $bndc_tab_label ) :
				// Core tabs are a plain string label. Tabs added via the
				// bndc_profile_tabs filter may instead be an array with a
				// 'label' key (see the 'template' array form below and
				// docs/hooks.md) — support both without changing the
				// simple string form other integrations already rely on.
				$bndc_tab_label_text = is_array( $bndc_tab_label ) ? (string) ( $bndc_tab_label['label'] ?? $bndc_tab_slug ) : (string) $bndc_tab_label;
			?>
			<button
				class="bc-profile__tab"
				:class="{ active: currentTab === '<?php echo esc_attr( $bndc_tab_slug ); ?>' }"
				role="tab"
				:aria-selected="currentTab === '<?php echo esc_attr( $bndc_tab_slug ); ?>'"
				x-on:click="switchTab('<?php echo esc_attr( $bndc_tab_slug ); ?>')">
				<?php echo esc_html( $bndc_tab_label_text ); ?>
			</button>
			<?php endforeach; ?>
		</nav>

		<!-- Tab panels -->
		<main id="bc-profile-content" role="tabpanel" :aria-label="currentTab + ' tab'">

			<!-- Posts tab -->
			<div x-show="currentTab === 'posts'">
				<?php if ( $bndc_is_own ) : ?>
				<!-- Composer trigger — opens the shared create-post modal. -->
				<div class="bc-composer-trigger bc-card">
					<?php bndc_avatar( $bndc_current_uid, 44, 'bc-composer-trigger__avatar' ); ?>
					<button type="button" class="bc-composer-trigger__input"
						x-on:click="window.dispatchEvent( new CustomEvent('bc-open-composer') )">
						<?php esc_html_e( "What's on your mind?", 'bandhan-community' ); ?>
					</button>
				</div>

				<?php
				// Shared "Create post" composer (full toolbar: media, poll, feeling,
				// GIF, location, emoji, backgrounds). Posts to the profile owner's feed
				// and emits bc-post-created, which bndcProfile listens for below.
				bndc_get_template( 'partials/composer.php', [
					'bndc_ctx'      => 'profile',
					'bndc_group_id' => 0,
					'bndc_uid'      => $bndc_current_uid,
				] );
				?>
				<?php endif; ?>

				<?php if ( get_option( 'bndc_feed_filter_tabs', true ) && get_option( 'bndc_feed_tab_media', true ) ) : ?>
				<!-- Feed filter tabs (parity with the main feed; profile scope: All / Media) -->
				<div class="bc-feed-tabs" role="tablist" aria-label="<?php esc_attr_e( 'Filter posts', 'bandhan-community' ); ?>">
					<button type="button" class="bc-feed-tabs__tab" role="tab"
						:class="{ 'is-active': ! feedFilter }" :aria-selected="! feedFilter"
						x-on:click="setFeedFilter('')"><?php esc_html_e( 'All', 'bandhan-community' ); ?></button>
					<button type="button" class="bc-feed-tabs__tab" role="tab"
						:class="{ 'is-active': feedFilter === 'media' }" :aria-selected="feedFilter === 'media'"
						x-on:click="setFeedFilter('media')"><?php esc_html_e( 'Media', 'bandhan-community' ); ?></button>
				</div>
				<?php endif; ?>

				<div class="bc-feed" role="feed" :aria-busy="loadingPosts">
					<!-- Skeleton loaders -->
					<template x-if="loadingPosts && posts.length === 0">
						<div>
							<?php for ( $bndc_i = 0; $bndc_i < 2; $bndc_i++ ) : ?>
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

							<!-- Pinned badge (Pro) -->
							<template x-if="post.is_pinned">
								<div class="bc-pin-badge" role="note">
									<svg width="12" height="12" viewBox="0 0 24 24" fill="currentColor" aria-hidden="true"><path d="M16 12V4h1V2H7v2h1v8l-2 2v2h5.2v6h1.6v-6H18v-2l-2-2z"/></svg>
									<?php esc_html_e( 'Pinned post', 'bandhan-community' ); ?>
								</div>
							</template>

							<div class="bc-activity-item__header">
								<img :src="post.author_avatar" :alt="post.author_name"
									class="bc-avatar bc-avatar--md" loading="lazy" width="40" height="40">
								<div class="bc-activity-item__meta">
									<span class="bc-activity-item__authorrow">
										<a :href="'/members/' + post.author_username + '/'" class="bc-activity-item__author" x-text="post.author_name"></a>
										<template x-if="post.feeling"><span class="bc-activity-feeling"><span x-text="feelingText(post.feeling)"></span> <span x-text="post.feeling.emoji"></span></span></template>
										<span class="bc-activity-item__action" x-show="post.is_stream" x-html="post.content" x-cloak></span>
									</span>
									<div class="bc-activity-item__byline">
										<time class="bc-activity-item__time" :datetime="post.created_at" x-text="timeAgo(post.created_at)"></time>
									<template x-if="post.is_edited">
										<span style="display:contents">
											<span class="bc-activity-item__dot" aria-hidden="true">·</span>
											<span class="bc-activity-item__edited"><?php esc_html_e( 'Edited', 'bandhan-community' ); ?></span>
										</span>
									</template>
										<span class="bc-activity-item__dot" aria-hidden="true">·</span>
										<span class="bc-activity-item__privacy" x-cloak x-show="(post.privacy || 'public') === 'public'" title="<?php esc_attr_e( 'Public', 'bandhan-community' ); ?>" aria-label="<?php esc_attr_e( 'Public', 'bandhan-community' ); ?>" role="img"><?php bndc_icon( 'globe', '', 12 ); ?></span>
										<span class="bc-activity-item__privacy" x-cloak x-show="post.privacy === 'friends'" title="<?php esc_attr_e( 'Friends', 'bandhan-community' ); ?>" aria-label="<?php esc_attr_e( 'Friends', 'bandhan-community' ); ?>" role="img"><?php bndc_icon( 'users', '', 12 ); ?></span>
										<span class="bc-activity-item__privacy" x-cloak x-show="post.privacy === 'private'" title="<?php esc_attr_e( 'Only me', 'bandhan-community' ); ?>" aria-label="<?php esc_attr_e( 'Only me', 'bandhan-community' ); ?>" role="img"><?php bndc_icon( 'lock', '', 12 ); ?></span>
										<!-- Location badge (Pro) — click to open map popup -->
										<template x-if="post.location && post.location.name">
											<span>
												<span class="bc-activity-item__dot" aria-hidden="true">·</span>
												<span class="bc-location-badge" x-data="{ mapOpen: false }">
													<button type="button" class="bc-activity-location"
														x-on:click.stop="mapOpen = !mapOpen"
														:aria-expanded="mapOpen"
														:title="post.location.name">
														<?php bndc_icon( 'map-pin', '', 14 ); ?> <span x-text="post.location.short || post.location.name"></span>
													</button>
													<div class="bc-location-map-popup" x-show="mapOpen" x-cloak
														x-on:click.outside="mapOpen = false"
														role="dialog" :aria-label="post.location.name">
														<template x-if="mapOpen && post.location.embed_url">
															<iframe class="bc-location-map-popup__iframe"
																:src="post.location.embed_url"
																loading="lazy"
																:title="'<?php echo esc_js( __( 'Map of', 'bandhan-community' ) ); ?> ' + (post.location.short || post.location.name)"
																frameborder="0" scrolling="no"
																marginheight="0" marginwidth="0"></iframe>
														</template>
														<div class="bc-location-map-popup__footer">
															<p class="bc-location-map-popup__name" x-text="post.location.name"></p>
															<div class="bc-location-map-popup__links">
																<a :href="post.location.gmap_url" class="bc-location-map-popup__link bc-location-map-popup__link--gmap" target="_blank" rel="noopener noreferrer" x-on:click.stop><?php esc_html_e( 'Google Maps', 'bandhan-community' ); ?></a>
																<a :href="'https://www.openstreetmap.org/' + post.location.osm_type + '/' + post.location.osm_id" class="bc-location-map-popup__link bc-location-map-popup__link--osm" target="_blank" rel="noopener noreferrer" x-on:click.stop><?php esc_html_e( 'OpenStreetMap', 'bandhan-community' ); ?></a>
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
									<button class="bc-btn bc-btn--ghost bc-btn--icon" :aria-expanded="post.showMenu ? 'true' : 'false'" x-on:click="toggleMenu(post)" aria-label="<?php esc_attr_e( 'Options', 'bandhan-community' ); ?>"><?php bndc_icon( 'dots' ); ?></button>
									<div class="bc-dropdown__menu" x-show="post.showMenu" x-transition x-cloak x-on:click.outside="post.showMenu = false">
										<button type="button" class="bc-dropdown__item" x-show="canManage(post) && ! post.is_stream" x-on:click="startEdit(post)"><?php bndc_icon( 'pencil', '', 15 ); ?> <?php esc_html_e( 'Edit post', 'bandhan-community' ); ?></button>
										<button type="button" class="bc-dropdown__item bc-dropdown__item--danger" x-show="canManage(post)" x-on:click="deletePost(post)"><?php bndc_icon( 'trash', '', 15 ); ?> <?php esc_html_e( 'Delete post', 'bandhan-community' ); ?></button>
										<button type="button" class="bc-dropdown__item" x-show="! canManage(post)" x-on:click="reportPost(post)"><?php bndc_icon( 'flag', '', 15 ); ?> <?php esc_html_e( 'Report post', 'bandhan-community' ); ?></button>
										<button type="button" class="bc-dropdown__item" x-show="canPin && post.can_pin && ! post.is_pinned && ! post.is_stream" x-on:click="pinPost(post)">
											<svg width="13" height="13" viewBox="0 0 24 24" fill="currentColor" aria-hidden="true"><path d="M16 12V4h1V2H7v2h1v8l-2 2v2h5.2v6h1.6v-6H18v-2l-2-2z"/></svg>
											<?php esc_html_e( 'Pin post', 'bandhan-community' ); ?>
										</button>
										<button type="button" class="bc-dropdown__item" x-show="canPin && post.can_pin && post.is_pinned" x-on:click="unpinPost(post)">
											<svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M16 12V4h1V2H7v2h1v8l-2 2v2h5.2v6h1.6v-6H18v-2l-2-2zM3 3l18 18"/></svg>
											<?php esc_html_e( 'Unpin post', 'bandhan-community' ); ?>
										</button>
									</div>
								</div>
								<?php endif; ?>
							</div>
							<div class="bc-activity-item__content" x-html="post.content" x-show="! post.editing && post.content && ! post.is_stream"
								x-on:click="onPostMediaClick($event)"></div>

							<!-- Activity-stream image (cover / profile photo update) -->
							<div class="bc-activity-item__stream-media"
								:class="{
									'bc-activity-item__stream-media--avatar': post.type === 'profile_photo',
									'bc-activity-item__stream-media--cover': post.type === 'cover_photo'
								}"
								x-show="post.is_stream && post.stream_image" x-cloak>
								<img :src="post.stream_image" alt="" loading="lazy">
							</div>

							<!-- Activity-stream friend card -->
							<template x-if="post.is_stream && post.stream_card && post.stream_card.kind === 'user'">
								<div class="bc-usercard">
									<a class="bc-usercard__avatar" :href="post.stream_card.url">
										<img :src="post.stream_card.avatar" :alt="post.stream_card.name" loading="lazy">
									</a>
									<div class="bc-usercard__meta">
										<a class="bc-usercard__name" :href="post.stream_card.url" x-text="post.stream_card.name"></a>
										<span class="bc-usercard__sub" x-text="'@' + post.stream_card.username"></span>
									</div>
									<a class="bc-usercard__btn" :href="post.stream_card.url"><?php esc_html_e( 'View profile', 'bandhan-community' ); ?></a>
								</div>
							</template>

							<!-- Activity-stream group card (join / create) -->
							<template x-if="post.is_stream && post.stream_card && post.stream_card.kind === 'group'">
								<div class="bc-groupcard"
									:style="'--bc-groupcard-cover:' + (post.stream_card.color || '') + ';--bc-groupcard-avatar:' + (post.stream_card.avatar_color || '')">
									<a class="bc-groupcard__cover" :href="post.stream_card.url"
										:style="post.stream_card.cover ? ('background-image:url(' + post.stream_card.cover + ')') : ''"></a>
									<div class="bc-groupcard__body">
										<a class="bc-groupcard__avatar" :href="post.stream_card.url">
											<img x-show="post.stream_card.avatar" :src="post.stream_card.avatar" alt="" loading="lazy">
											<span x-show="! post.stream_card.avatar" class="bc-groupcard__avatar-fallback"
												x-text="(post.stream_card.name || '?').charAt(0).toUpperCase()"></span>
										</a>
										<div class="bc-groupcard__meta">
											<a class="bc-groupcard__name" :href="post.stream_card.url" x-text="post.stream_card.name"></a>
											<span class="bc-groupcard__sub">
												<?php bndc_icon( 'globe', '', 12 ); ?>
												<span x-text="(post.stream_card.members || 0) + ' <?php echo esc_js( __( 'members', 'bandhan-community' ) ); ?>'"></span>
											</span>
										</div>
										<a class="bc-groupcard__btn" :href="post.stream_card.url"><?php esc_html_e( 'View group', 'bandhan-community' ); ?></a>
									</div>
								</div>
							</template>

							<!-- Activity-stream WordPress post card -->
							<template x-if="post.is_stream && post.stream_card && post.stream_card.kind === 'post'">
								<a class="bc-postcard" :href="post.stream_card.url">
									<div class="bc-postcard__cover" x-show="post.stream_card.cover" :style="post.stream_card.cover ? ('background-image:url(' + post.stream_card.cover + ')') : ''"></div>
									<div class="bc-postcard__body">
										<span class="bc-postcard__badge"><?php bndc_icon( 'pencil', '', 12 ); ?> <?php esc_html_e( 'Blog Post', 'bandhan-community' ); ?></span>
										<span class="bc-postcard__title" x-text="post.stream_card.name"></span>
										<span class="bc-postcard__excerpt" x-show="post.stream_card.excerpt" x-text="post.stream_card.excerpt"></span>
									</div>
								</a>
							</template>
							<!-- Plugin card (bndc_add_activity): any plugin's object, badge text supplied by the plugin -->
							<template x-if="post.is_stream && post.stream_card && post.stream_card.kind === 'link'">
								<a class="bc-postcard bc-postcard--link" :href="post.stream_card.url">
									<div class="bc-postcard__cover" x-show="post.stream_card.cover" :style="post.stream_card.cover ? ('background-image:url(' + post.stream_card.cover + ')') : ''"></div>
									<div class="bc-postcard__body">
										<span class="bc-postcard__badge" x-show="post.stream_card.badge" x-text="post.stream_card.badge"></span>
										<span class="bc-postcard__title" x-text="post.stream_card.name"></span>
										<span class="bc-postcard__excerpt" x-show="post.stream_card.excerpt" x-text="post.stream_card.excerpt"></span>
									</div>
								</a>
							</template>

							<template x-if="post.is_stream && post.stream_card && post.stream_card.kind === 'wc'">
								<a class="bc-postcard bc-postcard--wc" :href="post.stream_card.url">
									<div class="bc-postcard__cover" x-show="post.stream_card.cover" :style="post.stream_card.cover ? ('background-image:url(' + post.stream_card.cover + ')') : ''"></div>
									<div class="bc-postcard__body">
										<span class="bc-postcard__badge">
											<template x-if="post.stream_card.rating > 0">
												<span class="bc-wc-stars" :aria-label="post.stream_card.rating + ' / 5'"><span class="bc-wc-stars__on" :style="'width:' + (post.stream_card.rating * 20) + '%'">★★★★★</span><span class="bc-wc-stars__off">★★★★★</span></span>
											</template>
											<template x-if="! (post.stream_card.rating > 0)">
												<span><?php bndc_icon( 'bookmark', '', 12 ); ?> <?php esc_html_e( 'Purchased', 'bandhan-community' ); ?></span>
											</template>
										</span>
										<span class="bc-postcard__title" x-text="post.stream_card.name"></span>
										<span class="bc-postcard__excerpt" x-show="post.stream_card.excerpt" x-text="post.stream_card.excerpt"></span>
									</div>
								</a>
							</template>

							<!-- GIF attachment (Pro) -->
							<template x-if="post.gif && post.gif.url">
								<div class="bc-activity-gif">
									<img
										:src="post.gif.url"
										:alt="post.gif.title || 'GIF'"
										class="bc-activity-gif__img"
										loading="lazy">
								</div>
							</template>

							<!-- Link preview card (Pro) -->
							<template x-if="post.link_preview">
								<a class="bc-link-preview" :href="post.link_preview.url" target="_blank" rel="noopener noreferrer nofollow" x-on:click.stop>
									<template x-if="post.link_preview.image">
										<img class="bc-link-preview__image" :src="post.link_preview.image" alt="" loading="lazy">
									</template>
									<span class="bc-link-preview__body">
										<span class="bc-link-preview__site" x-text="post.link_preview.site"></span>
										<span class="bc-link-preview__title" x-text="post.link_preview.title"></span>
										<span class="bc-link-preview__desc" x-show="post.link_preview.description" x-text="post.link_preview.description"></span>
									</span>
								</a>
							</template>

							<!-- Inline map card (Pro) -->
							<template x-if="post.location && post.location.embed_url">
								<div class="bc-activity-map-card" x-data="{ mapLoaded: false }">
									<div class="bc-activity-map-card__placeholder" x-show="! mapLoaded" x-on:click="mapLoaded = true" role="button" tabindex="0" x-on:keydown.enter="mapLoaded = true">
										<?php bndc_icon( 'map-pin', 'bc-activity-map-card__pin', 20 ); ?>
										<div class="bc-activity-map-card__info">
											<span class="bc-activity-map-card__label" x-text="post.location.short || post.location.name"></span>
											<span class="bc-activity-map-card__hint"><?php esc_html_e( 'Tap to view map', 'bandhan-community' ); ?></span>
										</div>
									</div>
									<template x-if="mapLoaded">
										<div class="bc-activity-map-card__frame-wrap">
											<iframe
												:src="post.location.embed_url"
												class="bc-activity-map-card__iframe"
												loading="lazy"
												frameborder="0" scrolling="no"
												marginheight="0" marginwidth="0"
												:title="'<?php echo esc_js( __( 'Map of', 'bandhan-community' ) ); ?> ' + (post.location.short || post.location.name)">
											</iframe>
											<div class="bc-activity-map-card__footer">
												<a :href="post.location.gmap_url" class="bc-activity-map-card__link" target="_blank" rel="noopener noreferrer"><?php esc_html_e( 'Google Maps', 'bandhan-community' ); ?></a>
												<a :href="'https://www.openstreetmap.org/' + post.location.osm_type + '/' + post.location.osm_id" class="bc-activity-map-card__link" target="_blank" rel="noopener noreferrer"><?php esc_html_e( 'OpenStreetMap', 'bandhan-community' ); ?></a>
											</div>
										</div>
									</template>
								</div>
							</template>

							<!-- Reshared (embedded original) post -->
							<template x-if="post.is_share && post.shared">
								<div class="bc-reshare">
									<template x-if="post.shared.available">
										<div class="bc-reshare__inner">
											<div class="bc-reshare__header">
												<img :src="post.shared.author_avatar" :alt="post.shared.author_name"
													class="bc-avatar bc-avatar--sm" width="32" height="32" loading="lazy">
												<div class="bc-reshare__meta">
													<a :href="'/members/' + post.shared.author_username + '/'"
														class="bc-reshare__author" x-text="post.shared.author_name"></a>
													<span class="bc-reshare__time" x-text="timeAgo(post.shared.created_at)"></span>
												</div>
											</div>
											<div class="bc-reshare__content" x-html="post.shared.content" x-on:click="onPostMediaClick($event)"></div>
										</div>
									</template>
									<template x-if="! post.shared.available">
										<div class="bc-reshare__unavailable">
											<?php bndc_icon( 'eye', '', 18 ); ?>
											<span><?php esc_html_e( 'This post is no longer available.', 'bandhan-community' ); ?></span>
										</div>
									</template>
								</div>
							</template>

							<div class="bc-activity-item__edit" x-show="post.editing" x-cloak style="margin-bottom:var(--bc-space-4)">
								<textarea class="bc-textarea" x-model="post.editContent" rows="3" maxlength="<?php echo (int) get_option( 'bndc_max_post_length', 5000 ); ?>"></textarea>
								<div style="display:flex;gap:var(--bc-space-2);justify-content:flex-end;margin-top:var(--bc-space-2)">
									<button class="bc-btn bc-btn--ghost bc-btn--sm" x-on:click="cancelEdit(post)"><?php esc_html_e( 'Cancel', 'bandhan-community' ); ?></button>
									<button class="bc-btn bc-btn--primary bc-btn--sm" x-on:click="saveEdit(post)"><?php esc_html_e( 'Save', 'bandhan-community' ); ?></button>
								</div>
							</div>
							<div class="bc-activity-item__reactions">
								<span class="bc-reaction-count" x-show="post.reaction_count > 0"
									x-on:click="showReactors(post)"
									role="button" tabindex="0"
									x-on:keydown.enter="showReactors(post)"
									title="<?php esc_attr_e( 'See who reacted', 'bandhan-community' ); ?>">
									<?php bndc_icon( 'heart' ); ?>
									<span x-text="post.reaction_count"></span>
								</span>
								<div class="bc-reactions-right">
									<span class="bc-comment-count" x-show="post.comment_count > 0"
										x-on:click="post.showComments = ! post.showComments; if ( post.showComments ) loadComments( post )"
										x-text="post.comment_count + ' ' + ( post.comment_count == 1 ? '<?php echo esc_js( __( 'comment', 'bandhan-community' ) ); ?>' : '<?php echo esc_js( __( 'comments', 'bandhan-community' ) ); ?>' )"></span>
									<span class="bc-share-count" x-show="post.share_count > 0"
										x-text="post.share_count + ' ' + ( post.share_count == 1 ? '<?php echo esc_js( __( 'share', 'bandhan-community' ) ); ?>' : '<?php echo esc_js( __( 'shares', 'bandhan-community' ) ); ?>' )"></span>
								</div>
							</div>
							<div class="bc-activity-item__actions">
								<div class="bc-reaction-wrap"
									x-on:mouseenter="openPicker(post)"
									x-on:mouseleave="closePicker()">

									<!-- Reaction picker (Pro: shown when more than one reaction exists) -->
									<div class="bc-reaction-picker" x-show="reactionPickerId === post.id" x-cloak
										x-transition.opacity
										role="menu" aria-label="<?php esc_attr_e( 'Pick a reaction', 'bandhan-community' ); ?>">
										<template x-for="rt in pickerReactions" :key="rt.slug">
											<button type="button" class="bc-reaction-picker__btn"
												:class="{ 'bc-reaction-picker__btn--active': post.user_reaction === rt.slug }"
												x-on:click="react(post, rt.slug)"
												:aria-label="rt.label" role="menuitem">
												<span class="bc-reaction-picker__tip" x-text="rt.label" aria-hidden="true"></span>
												<span class="bc-reaction-picker__emoji" x-text="rt.emoji"></span>
											</button>
										</template>
									</div>

									<button
										class="bc-btn bc-btn--ghost bc-reaction-btn"
										:class="{ 'bc-btn--reacted': post.user_reacted }"
										:style="post.user_reacted && post.user_reaction ? ('color:' + ((reactionBySlug(post.user_reaction)||{}).color || '')) : ''"
										x-on:click="primaryReaction(post)"
										:aria-pressed="String(post.user_reacted)"
										:aria-label="reactionLabel(post)">
										<span x-show="! post.user_reacted"><?php bndc_icon( 'heart' ); ?></span>

										<!-- Reacted state needs its own icon — the outline
										     heart above is hidden once reacted, and under
										     480px the text label is hidden too, so without
										     this the button rendered completely empty. -->
										<span x-show="post.user_reacted" x-cloak x-text="reactionEmoji(post.user_reaction)"></span>

										<span class="bc-btn__label" x-text="reactionLabel(post)"></span>
									</button>
								</div>
								<button class="bc-btn bc-btn--ghost"
									x-on:click="post.showComments = ! post.showComments; if(post.showComments) loadComments(post)"
									:aria-expanded="String(post.showComments)"
									aria-label="<?php esc_attr_e( 'Comment', 'bandhan-community' ); ?>">
									<?php bndc_icon( 'comment' ); ?>
									<span class="bc-btn__label"><?php esc_html_e( 'Comment', 'bandhan-community' ); ?></span>
								</button>

								<?php if ( is_user_logged_in() ) : ?>
								<button class="bc-btn bc-btn--ghost bc-share-btn"
									x-show="canReshare"
									:class="{ 'bc-btn--reacted': post.user_shared }"
									x-on:click="openShare(post)"
									:aria-pressed="String(post.user_shared)"
									aria-label="<?php esc_attr_e( 'Share', 'bandhan-community' ); ?>">
									<?php bndc_icon( 'share' ); ?>
									<span class="bc-btn__label"><?php esc_html_e( 'Share', 'bandhan-community' ); ?></span>
								</button>
								<?php endif; ?>

								<?php
								/**
								 * End of a profile activity's action bar. The Alpine
								 * loop variable here is `post`.
								 *
								 * @since 1.9.1
								 * @param string $alpine_var Alpine loop variable name.
								 */
								do_action( 'bndc_activity_item_actions_end', 'post' );
								?>
							</div>

							<!-- Comments section -->
							<div class="bc-comments" x-show="post.showComments" x-transition>
								<template x-if="! post._commentsLoaded">
									<div style="padding:var(--bc-space-2) 0">
										<div class="bc-skeleton bc-skeleton__line" style="width:60%;margin-bottom:6px"></div>
									</div>
								</template>
								<div class="bc-comments__list">
									<template x-for="comment in (post.comments || [])" :key="comment.id">
										<div class="bc-comment-thread">
											<div class="bc-comment">
												<img :src="comment.author_avatar" :alt="comment.author_name"
													class="bc-avatar bc-avatar--sm" loading="lazy" width="32" height="32">
												<div class="bc-comment__body">
													<div class="bc-comment__bubble">
														<div class="bc-comment__meta">
															<a :href="'/members/' + comment.author_username + '/'"
																class="bc-comment__author"
																x-text="comment.author_name"></a>
															<span class="bc-comment__time"
																x-text="timeAgo(comment.created_at)"></span>
														</div>
														<p class="bc-comment__text" x-html="comment.content_html" x-show="comment.content_html"></p><p class="bc-comment__text" x-text="comment.content" x-show="! comment.content_html"></p>
													</div>
													<div class="bc-comment__actions">
														<?php if ( is_user_logged_in() ) : ?>
														<button class="bc-comment__action"
															x-on:click="comment.showReplyBox = ! comment.showReplyBox">
															<?php esc_html_e( 'Reply', 'bandhan-community' ); ?>
														</button>
														<?php endif; ?>
													</div>
													<?php if ( is_user_logged_in() ) : ?>
													<div class="bc-comment-composer bc-comment-composer--reply" x-show="comment.showReplyBox" x-transition>
														<?php bndc_avatar( $bndc_current_uid, 24, 'bc-avatar--xs' ); ?>
														<input type="text" class="bc-input bc-input--sm"
															x-model="comment.replyText"
															:placeholder="'<?php echo esc_js( __( 'Reply to', 'bandhan-community' ) ); ?> ' + comment.author_name + '…'"
															:disabled="comment._replying"
															x-on:keydown.enter.prevent="replyToComment(post, comment)">
														<button class="bc-btn bc-btn--primary bc-btn--sm"
															:disabled="! comment.replyText?.trim() || comment._replying"
															x-on:click="replyToComment(post, comment)">
															<span x-show="! comment._replying"><?php esc_html_e( 'Reply', 'bandhan-community' ); ?></span>
															<span x-show="comment._replying">…</span>
														</button>
														<button class="bc-btn bc-btn--ghost bc-btn--sm"
															x-on:click="comment.showReplyBox = false; comment.replyText = ''">
															<?php esc_html_e( 'Cancel', 'bandhan-community' ); ?>
														</button>
													</div>
													<?php endif; ?>
												</div>
											</div>
											<!-- Nested replies -->
											<template x-if="(comment.replies || []).length > 0">
												<div class="bc-replies">
													<template x-for="reply in (comment.replies || [])" :key="reply.id">
														<div class="bc-comment bc-comment--reply">
															<img :src="reply.author_avatar" :alt="reply.author_name"
																class="bc-avatar bc-avatar--xs" loading="lazy" width="24" height="24">
															<div class="bc-comment__body">
																<div class="bc-comment__bubble">
																	<div class="bc-comment__meta">
																		<a :href="'/members/' + reply.author_username + '/'"
																			class="bc-comment__author"
																			x-text="reply.author_name"></a>
																		<span class="bc-comment__time"
																			x-text="timeAgo(reply.created_at)"></span>
																	</div>
																	<p class="bc-comment__text" x-html="reply.content_html" x-show="reply.content_html"></p><p class="bc-comment__text" x-text="reply.content" x-show="! reply.content_html"></p>
																</div>
															</div>
														</div>
													</template>
												</div>
											</template>
										</div>
									</template>
									<template x-if="post._commentsLoaded && (post.comments || []).length === 0">
										<p style="font-size:var(--bc-text-sm);color:var(--bc-text-muted);padding:var(--bc-space-2) 0;margin:0">
											<?php esc_html_e( 'No comments yet.', 'bandhan-community' ); ?>
										</p>
									</template>
								</div>
								<?php if ( is_user_logged_in() ) : ?>
								<div class="bc-comment-composer">
									<?php bndc_avatar( $bndc_current_uid, 32, 'bc-avatar--sm' ); ?>
									<div class="bc-emoji-wrap" x-on:click.outside="post._showEmoji = false">
										<button type="button" class="bc-comment-composer__attach"
											x-on:click="post._showEmoji = ! post._showEmoji"
											:aria-expanded="post._showEmoji ? 'true' : 'false'"
											title="<?php esc_attr_e( 'Add emoji', 'bandhan-community' ); ?>"
											aria-label="<?php esc_attr_e( 'Add emoji', 'bandhan-community' ); ?>">
											<span class="bc-emoji-btn__face" aria-hidden="true">&#128578;</span>
										</button>
										<template x-if="post._showEmoji">
											<div class="bc-emoji-pop" aria-label="<?php esc_attr_e( 'Emoji', 'bandhan-community' ); ?>">
												<emoji-picker class="bc-emoji-picker light" data-source="<?php echo esc_attr( BNDC_PLUGIN_URL . 'public/assets/vendor/emoji-picker-element/data.json' ); ?>" x-on:emoji-click="post.newComment = ( post.newComment || '' ) + $event.detail.unicode"></emoji-picker>
											</div>
										</template>
									</div>
									<input type="text" class="bc-input"
										x-model="post.newComment"
										placeholder="<?php esc_attr_e( 'Write a comment…', 'bandhan-community' ); ?>"
										x-on:keydown.enter.prevent="submitComment(post)">
									<button class="bc-btn bc-btn--primary bc-btn--sm"
										:disabled="! post.newComment?.trim() || post._commenting"
										x-on:click="submitComment(post)"
										style="flex-shrink:0">
										<?php esc_html_e( 'Send', 'bandhan-community' ); ?>
									</button>
								</div>
								<?php endif; ?>
							</div>
						</article>
					</template>

					<!-- Empty state -->
					<template x-if="! loadingPosts && posts.length === 0">
						<div class="bc-empty-state">
							<div class="bc-empty-state__icon"><?php bndc_icon( 'pencil', '', 40 ); ?></div>
							<h3><?php esc_html_e( 'No posts yet', 'bandhan-community' ); ?></h3>
							<p><?php
								if ( $bndc_is_own ) esc_html_e( 'Share your first post with the community!', 'bandhan-community' );
								else              esc_html_e( 'This user has not posted yet.', 'bandhan-community' );
							?></p>
						</div>
					</template>

					<!-- Load more (admin setting: infinite scroll or button) -->
					<?php if ( 'button' === get_option( 'bndc_feed_pagination', 'infinite' ) ) : ?>
					<div class="bc-load-more bc-load-more--button" x-show="nextCursor && ! loadingPosts">
						<button type="button" class="bc-btn bc-btn--secondary" x-on:click="loadMorePosts()"><?php esc_html_e( 'Load more posts', 'bandhan-community' ); ?></button>
					</div>
					<?php else : ?>
					<div x-intersect="loadMorePosts()" x-show="nextCursor && ! loadingPosts" aria-hidden="true"></div>
					<?php endif; ?>

					<!-- Loading more -->
					<div x-show="loadingPosts && posts.length > 0" style="text-align:center;padding:var(--bc-space-4)">
						<div class="bc-spinner" style="margin:0 auto" role="status">
							<span class="bc-sr-only"><?php esc_html_e( 'Loading…', 'bandhan-community' ); ?></span>
						</div>
					</div>
				</div>
			</div>

			<!-- Friends tab -->
			<div x-show="currentTab === 'friends'">
				<div style="display:grid;grid-template-columns:repeat(auto-fill,minmax(200px,1fr));gap:var(--bc-space-3)">
					<template x-for="friend in friends" :key="friend.user_id">
						<div class="bc-card bc-card--compact" style="display:flex;align-items:center;gap:var(--bc-space-3);margin-bottom:0">
							<img :src="friend.avatar_url" :alt="friend.name"
								class="bc-avatar bc-avatar--md" loading="lazy" width="40" height="40">
							<div style="flex:1;min-width:0">
								<div style="font-weight:600;font-size:var(--bc-text-sm);white-space:nowrap;overflow:hidden;text-overflow:ellipsis" x-text="friend.name"></div>
								<div style="font-size:var(--bc-text-xs);color:var(--bc-text-muted)" x-text="'@' + friend.username"></div>
							</div>
						</div>
					</template>
					<template x-if="! loadingFriends && friends.length === 0">
						<div class="bc-empty-state bc-empty-state--flat" style="grid-column:1/-1">
							<div class="bc-empty-state__icon"><?php bndc_icon( 'users', '', 40 ); ?></div>
							<h3><?php esc_html_e( 'No friends yet', 'bandhan-community' ); ?></h3>
						</div>
					</template>
				</div>
			</div>

			<!-- Groups tab -->
			<div x-show="currentTab === 'groups'">
				<div style="display:grid;grid-template-columns:repeat(auto-fill,minmax(200px,1fr));gap:var(--bc-space-3)">
					<template x-for="group in groups" :key="group.id">
						<a :href="groupsBase + group.slug + '/'" class="bc-card bc-card--compact"
							style="display:flex;align-items:center;gap:var(--bc-space-3);text-decoration:none;color:inherit;margin-bottom:0">
							<img :src="group.avatar_url || '<?php echo esc_js( get_avatar_url( 0, [ 'size' => 40 ] ) ); ?>'"
								:alt="group.name"
								class="bc-avatar bc-avatar--md"
								style="border-radius:var(--bc-radius-md);flex-shrink:0"
								loading="lazy" width="40" height="40">
							<div style="flex:1;min-width:0">
								<div style="font-weight:600;font-size:var(--bc-text-sm);white-space:nowrap;overflow:hidden;text-overflow:ellipsis" x-text="group.name"></div>
								<div style="font-size:var(--bc-text-xs);color:var(--bc-text-muted)"
									x-text="group.member_count + ' ' + (group.member_count === 1 ? '<?php echo esc_js( __( 'member', 'bandhan-community' ) ); ?>' : '<?php echo esc_js( __( 'members', 'bandhan-community' ) ); ?>')"></div>
							</div>
						</a>
					</template>
					<template x-if="! loadingGroups && groups.length === 0">
						<div class="bc-empty-state bc-empty-state--flat" style="grid-column:1/-1">
							<div class="bc-empty-state__icon"><?php bndc_icon( 'users', '', 40 ); ?></div>
							<h3><?php esc_html_e( 'No groups yet', 'bandhan-community' ); ?></h3>
						</div>
					</template>
					<template x-if="loadingGroups">
						<div class="bc-card bc-card--compact bc-skeleton" style="height:72px;grid-column:1/-1"></div>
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

			<!-- About tab -->
			<div x-show="currentTab === 'about'">
				<div class="bc-card">
					<h3 style="font-size:var(--bc-text-base);font-weight:600;margin:0 0 var(--bc-space-4)"><?php esc_html_e( 'About', 'bandhan-community' ); ?></h3>
					<div style="display:flex;flex-direction:column;gap:var(--bc-space-3)">
						<?php if ( $bndc_headline ) : ?>
						<div style="display:flex;align-items:center;gap:var(--bc-space-3)">
							<span aria-hidden="true" style="color:var(--bc-text-muted)"><?php bndc_icon( 'star', '', 18 ); ?></span>
							<span style="font-size:var(--bc-text-sm);color:var(--bc-text-secondary);font-weight:600"><?php echo esc_html( $bndc_headline ); ?></span>
						</div>
						<?php endif; ?>
						<div style="display:flex;align-items:center;gap:var(--bc-space-3)">
							<span aria-hidden="true" style="color:var(--bc-text-muted)"><?php bndc_icon( 'calendar', '', 18 ); ?></span>
							<span style="font-size:var(--bc-text-sm);color:var(--bc-text-secondary)">
								<?php printf(
									/* translators: join date */
									esc_html__( 'Joined %s', 'bandhan-community' ),
									esc_html( date_i18n( get_option( 'date_format' ), strtotime( $bndc_profile_user->user_registered ) ) )
								); ?>
							</span>
						</div>
						<?php if ( $bndc_bio ) : ?>
						<div style="display:flex;gap:var(--bc-space-3)">
							<span aria-hidden="true" style="color:var(--bc-text-muted)"><?php bndc_icon( 'comment', '', 18 ); ?></span>
							<p style="font-size:var(--bc-text-sm);color:var(--bc-text-secondary);margin:0"><?php echo esc_html( $bndc_bio ); ?></p>
						</div>
						<?php endif; ?>
						<?php if ( $bndc_location ) : ?>
						<div style="display:flex;align-items:center;gap:var(--bc-space-3)">
							<span aria-hidden="true" style="color:var(--bc-text-muted)"><?php bndc_icon( 'globe', '', 18 ); ?></span>
							<span style="font-size:var(--bc-text-sm);color:var(--bc-text-secondary)"><?php echo esc_html( $bndc_location ); ?></span>
						</div>
						<?php endif; ?>
						<?php if ( $bndc_website ) : ?>
						<div style="display:flex;align-items:center;gap:var(--bc-space-3)">
							<span aria-hidden="true" style="color:var(--bc-text-muted)"><?php bndc_icon( 'external', '', 18 ); ?></span>
							<a href="<?php echo esc_url( $bndc_website ); ?>" target="_blank" rel="noopener noreferrer nofollow" style="font-size:var(--bc-text-sm);color:var(--bc-primary)"><?php echo esc_html( preg_replace( '#^https?://#', '', $bndc_website ) ); ?></a>
						</div>
						<?php endif; ?>
						<?php
						$bndc_social_bases  = [ 'x' => 'https://x.com/', 'instagram' => 'https://instagram.com/', 'linkedin' => 'https://www.linkedin.com/in/', 'github' => 'https://github.com/' ];
						$bndc_social_labels = [ 'x' => 'X', 'instagram' => 'Instagram', 'linkedin' => 'LinkedIn', 'github' => 'GitHub' ];
						$bndc_social_icons  = [ 'x' => 'brand-x', 'instagram' => 'brand-instagram', 'linkedin' => 'brand-linkedin', 'github' => 'brand-github' ];
						$bndc_social_links  = [];
						foreach ( $bndc_social as $bndc_k => $bndc_v ) {
							if ( '' === $bndc_v ) { continue; }
							$bndc_href = preg_match( '#^https?://#', $bndc_v ) ? $bndc_v : $bndc_social_bases[ $bndc_k ] . ltrim( $bndc_v, '@/' );
							$bndc_social_links[] = [ 'key' => $bndc_k, 'label' => $bndc_social_labels[ $bndc_k ], 'icon' => $bndc_social_icons[ $bndc_k ], 'href' => $bndc_href ];
						}
						if ( $bndc_social_links ) : ?>
						<div style="display:flex;align-items:center;gap:var(--bc-space-2);flex-wrap:wrap">
							<span aria-hidden="true" style="color:var(--bc-text-muted)"><?php bndc_icon( 'users', '', 18 ); ?></span>
							<?php foreach ( $bndc_social_links as $bndc_l ) : ?>
							<a href="<?php echo esc_url( $bndc_l['href'] ); ?>" target="_blank" rel="noopener noreferrer nofollow"
								class="bc-btn bc-btn--secondary bc-btn--sm bc-social-btn"
								aria-label="<?php echo esc_attr( $bndc_l['label'] ); ?>">
								<?php bndc_icon( $bndc_l['icon'], 'bc-social-btn__icon', 16 ); ?>
								<span class="bc-social-btn__label"><?php echo esc_html( $bndc_l['label'] ); ?></span>
							</a>
							<?php endforeach; ?>
						</div>
						<?php endif; ?>

						<?php
						// Custom profile fields (Profile Fields system) — only
						// the rows this viewer may see, per field privacy.
						\BandhanCommunity\Modules\Profile\Fields\ProfileFieldsEngine::instance()->render_about_section( $bndc_uid, $bndc_current_uid );
						?>
					</div>
				</div>
			</div>

			<?php if ( $bndc_is_own ) : ?>
			<!-- Edit Profile tab (own profile only) -->
			<div x-show="currentTab === 'edit'" x-cloak>
				<form class="bc-card bc-profile-edit" x-on:submit.prevent="saveProfile()">
					<h3 class="bc-profile-edit__title"><?php esc_html_e( 'Edit your profile', 'bandhan-community' ); ?></h3>
					<div class="bc-profile-edit__grid">
						<div class="bc-form-row">
							<label class="bc-label" for="bc-pf-display"><?php esc_html_e( 'Display name', 'bandhan-community' ); ?></label>
							<input id="bc-pf-display" type="text" class="bc-input" x-model="form.display_name" maxlength="100" required>
						</div>
						<div class="bc-form-row">
							<label class="bc-label" for="bc-pf-nick"><?php esc_html_e( 'Nickname', 'bandhan-community' ); ?></label>
							<input id="bc-pf-nick" type="text" class="bc-input" x-model="form.nickname" maxlength="100">
						</div>
						<div class="bc-form-row">
							<label class="bc-label" for="bc-pf-first"><?php esc_html_e( 'First name', 'bandhan-community' ); ?></label>
							<input id="bc-pf-first" type="text" class="bc-input" x-model="form.first_name" maxlength="100">
						</div>
						<div class="bc-form-row">
							<label class="bc-label" for="bc-pf-last"><?php esc_html_e( 'Last name', 'bandhan-community' ); ?></label>
							<input id="bc-pf-last" type="text" class="bc-input" x-model="form.last_name" maxlength="100">
						</div>
						<div class="bc-form-row bc-profile-edit__full">
							<label class="bc-label" for="bc-pf-headline"><?php esc_html_e( 'Headline', 'bandhan-community' ); ?></label>
							<input id="bc-pf-headline" type="text" class="bc-input" x-model="form.headline" maxlength="120"
								placeholder="<?php esc_attr_e( 'e.g. WordPress Developer & Designer', 'bandhan-community' ); ?>">
						</div>
						<div class="bc-form-row bc-profile-edit__full">
							<label class="bc-label" for="bc-pf-bio"><?php esc_html_e( 'Bio', 'bandhan-community' ); ?></label>
							<textarea id="bc-pf-bio" class="bc-textarea" x-model="form.bio" rows="3" maxlength="<?php echo (int) get_option( 'bndc_profile_bio_limit', 200 ); ?>"
								placeholder="<?php esc_attr_e( 'Tell people about yourself…', 'bandhan-community' ); ?>"></textarea>
							<small class="bc-profile-edit__hint"><span x-text="(form.bio || '').length"></span> / <?php echo (int) get_option( 'bndc_profile_bio_limit', 200 ); ?></small>
						</div>
						<div class="bc-form-row">
							<label class="bc-label" for="bc-pf-loc"><?php esc_html_e( 'Location', 'bandhan-community' ); ?></label>
							<input id="bc-pf-loc" type="text" class="bc-input" x-model="form.location" maxlength="120"
								placeholder="<?php esc_attr_e( 'City, Country', 'bandhan-community' ); ?>">
						</div>
						<div class="bc-form-row">
							<label class="bc-label" for="bc-pf-web"><?php esc_html_e( 'Website', 'bandhan-community' ); ?></label>
							<input id="bc-pf-web" type="url" class="bc-input" x-model="form.website" placeholder="https://">
						</div>
					</div>

					<?php if ( $bndc_birthdays_enabled ) : ?>
					<h4 class="bc-profile-edit__subtitle"><?php esc_html_e( 'Birthday', 'bandhan-community' ); ?></h4>
					<p class="bc-profile-edit__hint" style="margin:0 0 var(--bc-space-3)"><?php esc_html_e( 'Powers the "Birthdays" widget so friends can wish you well. Leave the month blank to remove your birthday.', 'bandhan-community' ); ?></p>
					<div class="bc-profile-edit__grid">
						<div class="bc-form-row">
							<label class="bc-label" for="bc-pf-bday-month"><?php esc_html_e( 'Month', 'bandhan-community' ); ?></label>
							<select id="bc-pf-bday-month" class="bc-input" x-model.number="form.birthday_month">
								<option value="0"><?php esc_html_e( '—', 'bandhan-community' ); ?></option>
								<?php
								$bndc_months = [
									1 => __( 'January', 'bandhan-community' ), 2 => __( 'February', 'bandhan-community' ), 3 => __( 'March', 'bandhan-community' ),
									4 => __( 'April', 'bandhan-community' ), 5 => __( 'May', 'bandhan-community' ), 6 => __( 'June', 'bandhan-community' ),
									7 => __( 'July', 'bandhan-community' ), 8 => __( 'August', 'bandhan-community' ), 9 => __( 'September', 'bandhan-community' ),
									10 => __( 'October', 'bandhan-community' ), 11 => __( 'November', 'bandhan-community' ), 12 => __( 'December', 'bandhan-community' ),
								];
								foreach ( $bndc_months as $bndc_m_num => $bndc_m_label ) :
									?>
									<option value="<?php echo (int) $bndc_m_num; ?>" <?php selected( $bndc_birthday_month, $bndc_m_num ); ?>><?php echo esc_html( $bndc_m_label ); ?></option>
								<?php endforeach; ?>
							</select>
						</div>
						<div class="bc-form-row">
							<label class="bc-label" for="bc-pf-bday-day"><?php esc_html_e( 'Day', 'bandhan-community' ); ?></label>
							<select id="bc-pf-bday-day" class="bc-input" x-model.number="form.birthday_day">
								<option value="0"><?php esc_html_e( '—', 'bandhan-community' ); ?></option>
								<?php for ( $bndc_d = 1; $bndc_d <= 31; $bndc_d++ ) : ?>
									<option value="<?php echo (int) $bndc_d; ?>" <?php selected( $bndc_birthday_day, $bndc_d ); ?>><?php echo (int) $bndc_d; ?></option>
								<?php endfor; ?>
							</select>
						</div>
						<div class="bc-form-row">
							<label class="bc-label" for="bc-pf-bday-year"><?php esc_html_e( 'Year (optional)', 'bandhan-community' ); ?></label>
							<input id="bc-pf-bday-year" type="number" class="bc-input" x-model.number="form.birthday_year"
								min="1900" max="<?php echo (int) current_time( 'Y' ); ?>" placeholder="<?php esc_attr_e( 'YYYY', 'bandhan-community' ); ?>">
						</div>
						<div class="bc-form-row">
							<label class="bc-label" for="bc-pf-bday-privacy"><?php esc_html_e( 'Who can see it', 'bandhan-community' ); ?></label>
							<select id="bc-pf-bday-privacy" class="bc-input" x-model="form.birthday_privacy">
								<option value="everyone" <?php selected( $bndc_birthday_privacy, 'everyone' ); ?>><?php esc_html_e( 'Everyone', 'bandhan-community' ); ?></option>
								<option value="friends" <?php selected( $bndc_birthday_privacy, 'friends' ); ?>><?php esc_html_e( 'Friends only', 'bandhan-community' ); ?></option>
								<option value="only_me" <?php selected( $bndc_birthday_privacy, 'only_me' ); ?>><?php esc_html_e( 'Only me (hidden)', 'bandhan-community' ); ?></option>
							</select>
						</div>
						<div class="bc-form-row bc-profile-edit__full">
							<label class="bc-setting-row" style="padding:0">
								<span class="bc-setting-row__label"><?php esc_html_e( 'Show my birth year (displays your age)', 'bandhan-community' ); ?></span>
								<input type="checkbox" class="bc-switch" x-model="form.birthday_show_year">
							</label>
						</div>
					</div>
					<?php endif; ?>

					<h4 class="bc-profile-edit__subtitle"><?php esc_html_e( 'Social links', 'bandhan-community' ); ?></h4>
					<div class="bc-profile-edit__grid">
						<div class="bc-form-row">
							<label class="bc-label" for="bc-pf-x"><?php esc_html_e( 'X (Twitter)', 'bandhan-community' ); ?></label>
							<input id="bc-pf-x" type="text" class="bc-input" x-model="form.social_x" placeholder="@handle">
						</div>
						<div class="bc-form-row">
							<label class="bc-label" for="bc-pf-ig"><?php esc_html_e( 'Instagram', 'bandhan-community' ); ?></label>
							<input id="bc-pf-ig" type="text" class="bc-input" x-model="form.social_instagram" placeholder="@handle">
						</div>
						<div class="bc-form-row">
							<label class="bc-label" for="bc-pf-li"><?php esc_html_e( 'LinkedIn', 'bandhan-community' ); ?></label>
							<input id="bc-pf-li" type="text" class="bc-input" x-model="form.social_linkedin" placeholder="<?php esc_attr_e( 'Profile URL', 'bandhan-community' ); ?>">
						</div>
						<div class="bc-form-row">
							<label class="bc-label" for="bc-pf-gh"><?php esc_html_e( 'GitHub', 'bandhan-community' ); ?></label>
							<input id="bc-pf-gh" type="text" class="bc-input" x-model="form.social_github" placeholder="username">
						</div>
					</div>

					<?php
					// Custom profile fields (Profile Fields system) — grouped
					// sections bound to form.fields / form.fields_privacy and
					// saved through the same profile REST call.
					\BandhanCommunity\Modules\Profile\Fields\ProfileFieldsEngine::instance()->render_edit_section( $bndc_uid );
					?>

					<div class="bc-profile-edit__actions">
						<button type="submit" class="bc-btn bc-btn--primary" :disabled="savingProfile">
							<span x-show="! savingProfile"><?php esc_html_e( 'Save changes', 'bandhan-community' ); ?></span>
							<span x-show="savingProfile"><?php esc_html_e( 'Saving…', 'bandhan-community' ); ?></span>
						</button>
					</div>
				</form>
			</div>

			<!-- Settings tab (own profile only) -->
			<div x-show="currentTab === 'settings'" x-cloak>
				<?php bndc_get_template( 'settings/settings.php' ); ?>
			</div>
			<?php endif; ?>

			<?php
			/**
			 * Render tabs added via the bndc_profile_tabs filter that supply a
			 * 'template' key (the array form documented in docs/hooks.md), e.g.
			 * `$tabs['portfolio'] = [ 'label' => …, 'template' => … ]`. Core tabs
			 * above (posts, friends, groups, media, about, edit, settings) are
			 * plain string entries and are skipped here — this loop only ever
			 * adds panels, never duplicates one.
			 *
			 * 'template' may be either an absolute file path (used by Pro modules
			 * whose views live outside this plugin, e.g. the Pro plugin's own
			 * includes/Modules/*\/views/ directory) or a path relative to
			 * public/views/ resolved via bndc_get_template() (theme-overridable,
			 * matches the docs/hooks.md example).
			 *
			 * @since 1.7.9
			 */
			foreach ( $bndc_tabs as $bndc_tab_slug => $bndc_tab_def ) :
				if ( ! is_array( $bndc_tab_def ) || empty( $bndc_tab_def['template'] ) ) {
					continue;
				}
				$bndc_tab_template = (string) $bndc_tab_def['template'];
				$bndc_tab_abs_file = ( '' !== $bndc_tab_template && file_exists( $bndc_tab_template ) ) ? $bndc_tab_template : '';
				?>
				<div x-show="currentTab === '<?php echo esc_attr( $bndc_tab_slug ); ?>'" x-cloak>
					<?php
					if ( '' !== $bndc_tab_abs_file ) {
						include $bndc_tab_abs_file;
					} else {
						bndc_get_template( $bndc_tab_template, [ 'bndc_uid' => $bndc_uid, 'bndc_is_own' => $bndc_is_own ] );
					}
					?>
				</div>
				<?php
			endforeach;
			?>

		</main>
	</div>

	<?php do_action( 'bndc_after_profile', $bndc_uid ); ?>



	<!-- ── Avatar crop modal ─────────────────────────────────
	     Opened when a file is chosen; nothing is uploaded until
	     the member confirms the framing. -->
	<template x-if="cropOpen">
		<div class="bc-modal-overlay" role="dialog" aria-modal="true"
			aria-labelledby="bc-crop-title"
			x-on:click.self="cancelCrop()"
			x-on:keydown.escape.window="cancelCrop()">
			<div class="bc-modal bc-crop">
				<div class="bc-modal__header">
					<h3 id="bc-crop-title" class="bc-modal__title"><?php esc_html_e( 'Position your photo', 'bandhan-community' ); ?></h3>
					<button type="button" class="bc-modal__close" x-on:click="cancelCrop()"
						aria-label="<?php esc_attr_e( 'Cancel', 'bandhan-community' ); ?>">&times;</button>
				</div>

				<div class="bc-modal__body">
					<div class="bc-crop__stage"
						x-ref="cropStage"
						x-on:pointerdown="cropPointerDown($event)"
						x-on:pointermove="cropPointerMove($event)"
						x-on:pointerup="cropPointerUp($event)"
						x-on:pointercancel="cropPointerUp($event)"
						x-on:wheel.prevent="cropWheel($event)">
						<img :src="cropSrc" x-ref="cropImg" alt=""
							class="bc-crop__img"
							draggable="false"
							x-on:load="cropImageLoaded()"
							:style="cropTransform">
						<div class="bc-crop__mask" aria-hidden="true"></div>
					</div>

					<label class="bc-crop__zoom">
						<span class="bc-crop__zoom-label"><?php esc_html_e( 'Zoom', 'bandhan-community' ); ?></span>
						<input type="range" min="1" max="3" step="0.01"
							x-model.number="cropZoom"
							x-on:input="clampCropPan()"
							aria-label="<?php esc_attr_e( 'Zoom', 'bandhan-community' ); ?>">
					</label>

					<p class="bc-crop__hint"><?php esc_html_e( 'Drag the photo to reposition it.', 'bandhan-community' ); ?></p>
					<p x-show="avatarError" x-text="avatarError" role="alert" class="bc-crop__error"></p>
				</div>

				<div class="bc-modal__footer">
					<button type="button" class="bc-btn bc-btn--secondary" x-on:click="cancelCrop()"><?php esc_html_e( 'Cancel', 'bandhan-community' ); ?></button>
					<button type="button" class="bc-btn bc-btn--primary"
						:disabled="avatarUploading || ! cropReady"
						x-on:click="confirmCrop()">
						<span x-show="! avatarUploading"><?php esc_html_e( 'Save photo', 'bandhan-community' ); ?></span>
						<span x-show="avatarUploading"><?php esc_html_e( 'Saving…', 'bandhan-community' ); ?></span>
					</button>
				</div>
			</div>
		</div>
	</template>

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

	<!-- Gallery lightbox (for images in posts) -->
	<template x-if="galleryLb.open">
		<div class="bc-media-lightbox" x-on:click.self="closeGalleryLb()" x-on:keydown.escape.window="closeGalleryLb()"
			x-on:keydown.arrow-left.window="prevGalleryLb()" x-on:keydown.arrow-right.window="nextGalleryLb()"
			role="dialog" aria-modal="true" aria-label="<?php esc_attr_e( 'Media viewer', 'bandhan-community' ); ?>">
			<button type="button" class="bc-media-lightbox__close" x-on:click="closeGalleryLb()" aria-label="<?php esc_attr_e( 'Close', 'bandhan-community' ); ?>"><?php bndc_icon( 'x', '', 22 ); ?></button>
			<button type="button" class="bc-media-lightbox__nav bc-media-lightbox__nav--prev" x-show="galleryLb.items.length > 1" x-on:click="prevGalleryLb()" aria-label="<?php esc_attr_e( 'Previous', 'bandhan-community' ); ?>"><?php bndc_icon( 'chevron-left', '', 24 ); ?></button>
			<div class="bc-media-lightbox__stage">
				<template x-if="galleryLbItem && galleryLbItem.type === 'video'">
					<video :src="galleryLbItem.url" controls autoplay playsinline></video>
				</template>
				<template x-if="galleryLbItem && galleryLbItem.type !== 'video'">
					<img :src="galleryLbItem.url" :alt="galleryLbItem.alt || ''">
				</template>
			</div>
			<button type="button" class="bc-media-lightbox__nav bc-media-lightbox__nav--next" x-show="galleryLb.items.length > 1" x-on:click="nextGalleryLb()" aria-label="<?php esc_attr_e( 'Next', 'bandhan-community' ); ?>"><?php bndc_icon( 'chevron-right', '', 24 ); ?></button>
			<span class="bc-media-lightbox__counter" x-show="galleryLb.items.length > 1" x-text="(galleryLb.index + 1) + ' / ' + galleryLb.items.length"></span>
		</div>
	</template>

	<!-- Media tab lightbox -->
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
			role="dialog" aria-modal="true" aria-labelledby="bc-profile-share-title">
			<div class="bc-modal bc-composer-modal">
				<div class="bc-modal__header">
					<h3 class="bc-modal__title" id="bc-profile-share-title"><?php esc_html_e( 'Reshare post', 'bandhan-community' ); ?></h3>
					<button class="bc-modal__close" x-on:click="closeShare()" aria-label="<?php esc_attr_e( 'Close', 'bandhan-community' ); ?>"><?php bndc_icon( 'x', '', 18 ); ?></button>
				</div>
				<div class="bc-modal__body">
					<div class="bc-composer__author">
						<?php bndc_avatar( $bndc_current_uid, 44, 'bc-composer__avatar' ); ?>
						<div class="bc-composer__author-meta">
							<span class="bc-composer__author-name"><?php echo esc_html( wp_get_current_user()->display_name ); ?></span>
							<select x-model="sharePrivacy" class="bc-select bc-select--sm" aria-label="<?php esc_attr_e( 'Post privacy', 'bandhan-community' ); ?>">
								<option value="public"><?php esc_html_e( 'Public', 'bandhan-community' ); ?></option>
								<option value="friends"><?php esc_html_e( 'Friends only', 'bandhan-community' ); ?></option>
								<option value="private"><?php esc_html_e( 'Only me', 'bandhan-community' ); ?></option>
							</select>
						</div>
					</div>
					<textarea class="bc-composer__input bc-composer__input--modal" x-ref="shareText" x-model="shareComment"
						placeholder="<?php esc_attr_e( 'Say something about this… (optional)', 'bandhan-community' ); ?>"
						rows="3" maxlength="<?php echo esc_attr( get_option( 'bndc_max_post_length', 5000 ) ); ?>"></textarea>
					<template x-if="sharePreview">
						<div class="bc-reshare bc-reshare--preview">
							<div class="bc-reshare__inner">
								<div class="bc-reshare__header">
									<img :src="sharePreview.author_avatar" :alt="sharePreview.author_name"
										class="bc-avatar bc-avatar--sm" width="32" height="32" loading="lazy">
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

	<!-- ── Report member modal ──────────────────────────────────────────── -->
	<template x-if="modReportOpen">
		<div class="bc-overlay" x-on:click.self="modReportOpen = false" x-on:keydown.escape.window="modReportOpen = false" role="dialog" aria-modal="true" aria-labelledby="bc-report-user-title">
			<div class="bc-modal">
				<div class="bc-modal__header">
					<h3 class="bc-modal__title" id="bc-report-user-title">
						<?php
						/* translators: %s: member display name */
						echo esc_html( sprintf( __( 'Report %s', 'bandhan-community' ), $bndc_profile_user->display_name ) );
						?>
					</h3>
					<button class="bc-modal__close" x-on:click="modReportOpen = false" aria-label="<?php esc_attr_e( 'Close', 'bandhan-community' ); ?>"><?php bndc_icon( 'x', '', 18 ); ?></button>
				</div>
				<div class="bc-modal__body">
					<div class="bc-form-group">
						<label class="bc-label" for="bc-report-user-reason"><?php esc_html_e( 'Reason', 'bandhan-community' ); ?> <span aria-hidden="true">*</span></label>
						<select id="bc-report-user-reason" class="bc-input" x-model="modReportReason">
							<option value=""><?php esc_html_e( 'Select a reason…', 'bandhan-community' ); ?></option>
							<option value="spam"><?php esc_html_e( 'Spam or fake account', 'bandhan-community' ); ?></option>
							<option value="harassment"><?php esc_html_e( 'Harassment or bullying', 'bandhan-community' ); ?></option>
							<option value="inappropriate"><?php esc_html_e( 'Inappropriate content', 'bandhan-community' ); ?></option>
							<option value="impersonation"><?php esc_html_e( 'Impersonation', 'bandhan-community' ); ?></option>
							<option value="other"><?php esc_html_e( 'Other', 'bandhan-community' ); ?></option>
						</select>
					</div>
					<div class="bc-form-group">
						<label class="bc-label" for="bc-report-user-details"><?php esc_html_e( 'Details (optional)', 'bandhan-community' ); ?></label>
						<textarea id="bc-report-user-details" class="bc-textarea" rows="3" x-model="modReportDetails"
							placeholder="<?php esc_attr_e( 'Anything the moderators should know…', 'bandhan-community' ); ?>"></textarea>
					</div>
				</div>
				<div class="bc-modal__footer">
					<button class="bc-btn bc-btn--secondary" x-on:click="modReportOpen = false"><?php esc_html_e( 'Cancel', 'bandhan-community' ); ?></button>
					<button class="bc-btn bc-btn--primary" :disabled="! modReportReason || modReportBusy" x-on:click="modSubmitReport()">
						<?php esc_html_e( 'Submit Report', 'bandhan-community' ); ?>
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
function bndcProfile() {
	return {
		currentTab:    '<?php echo esc_js( $bndc_profile_tab ); ?>',
		// Seeded from the same counts the markup above was rendered with, so
		// Alpine's first evaluation does not replace real numbers with
		// placeholders. The REST call later overwrites these.
		stats:         <?php echo wp_json_encode( $bndc_stats ); ?>,
		memberTypes:   [],
		posts:         [],
		friends:       [],
		groups:        [],
		media:           [],
		loadingMedia:    false,
		mediaNextCursor: 0,
		lightboxOpen:    false,
		lightboxIndex:   0,
		galleryLb: { open: false, items: [], index: 0 },
		loadingPosts:   false,
		feedFilter:     '',
		loadingFriends: false,
		loadingGroups:  false,
		nextCursor:    0,

		editingBio:    false,
		bio:           '<?php echo esc_js( $bndc_bio ); ?>',
		bioText:       '',
		bioLimit:      <?php echo (int) get_option( 'bndc_profile_bio_limit', 200 ); ?>,
		avatarUrl:      '<?php echo esc_js( $bndc_avatar_url ); ?>',
		hasCustomAvatar: <?php echo $bndc_has_custom_avatar ? 'true' : 'false'; ?>,
		// Avatar cropper. cropFile holds the chosen file until the member
		// confirms; nothing reaches the server before that.
		cropOpen: false, cropSrc: '', cropFile: null, cropReady: false,
		cropZoom: 1, cropX: 0, cropY: 0,
		cropNaturalW: 0, cropNaturalH: 0, cropViewport: 0,
		_cropDrag: null, _cropPinch: null,
		avatarUploading: false,
		avatarError:    '',
		coverUrl:       '<?php echo esc_js( $bndc_cover_url ); ?>',
		coverUploading: false,
		coverError:     '',
		ajaxUrl:        '<?php echo esc_js( admin_url( 'admin-ajax.php' ) ); ?>',
		avatarNonce:    '<?php echo esc_js( wp_create_nonce( 'bndc_avatar_nonce' ) ); ?>',
		coverNonce:     '<?php echo esc_js( wp_create_nonce( 'bndc_cover_nonce' ) ); ?>',
		// Seeded server-side (see $bndc_friend_status / $bndc_is_following above) so
		// the buttons render correctly on first paint — no flash of "Add
		// friend"/"Follow" before flipping to the real state.
		friendStatus:   '<?php echo esc_js( $bndc_friend_status ); ?>',
		friendLoading:  false,
		followEnabled:  <?php echo $bndc_follow_enabled ? 'true' : 'false'; ?>,
		isFollowing:    <?php echo $bndc_is_following ? 'true' : 'false'; ?>,
		followLoading:  false,
		followerCount:  <?php echo (int) $bndc_follower_count; ?>,
		followingCount: <?php echo (int) $bndc_following_count; ?>,
		userId:        <?php echo (int) $bndc_uid; ?>,
		restUrl:       '<?php echo esc_js( rest_url( BNDC_REST_NS ) ); ?>',
		nonce:         '<?php echo esc_js( wp_create_nonce( 'wp_rest' ) ); ?>',

		// Moderation menu (Mute / Block / Report) — seeded server-side.
		modShowMenu:      false,
		modMuted:         <?php echo $bndc_is_muted_user ? 'true' : 'false'; ?>,
		modBlocked:       <?php echo $bndc_is_blocked_user ? 'true' : 'false'; ?>,
		modReportOpen:    false,
		modReportReason:  '',
		modReportDetails: '',
		modReportBusy:    false,

		async modToggleMute() {
			try {
				// POST + override header instead of literal DELETE — some local
				// servers hang/reject DELETE; WP core translates the override.
				const res  = await fetch( `${this.restUrl}/users/${this.userId}/mute`, {
					method:  'POST',
					headers: { 'X-WP-Nonce': this.nonce, ...( this.modMuted ? { 'X-HTTP-Method-Override': 'DELETE' } : {} ) },
				} );
				const json = await res.json();
				if ( json.success ) {
					this.modMuted = ! this.modMuted;
					if ( window.bndcToast ) bndcToast.success( json.message );
				} else if ( window.bndcToast ) {
					bndcToast.error( json.message || '<?php echo esc_js( __( 'Something went wrong.', 'bandhan-community' ) ); ?>' );
				}
			} catch ( e ) {
				if ( window.bndcToast ) bndcToast.error( '<?php echo esc_js( __( 'Something went wrong.', 'bandhan-community' ) ); ?>' );
			}
		},

		async modToggleBlock() {
			if ( ! this.modBlocked && ! confirm( '<?php echo esc_js( __( 'Block this member? You will no longer see each other anywhere in the community, and any friendship will be removed.', 'bandhan-community' ) ); ?>' ) ) {
				return;
			}
			try {
				// POST + override header instead of literal DELETE (see modToggleMute).
				const res  = await fetch( `${this.restUrl}/users/${this.userId}/block`, {
					method:  'POST',
					headers: { 'X-WP-Nonce': this.nonce, ...( this.modBlocked ? { 'X-HTTP-Method-Override': 'DELETE' } : {} ) },
				} );
				const json = await res.json();
				if ( json.success ) {
					this.modBlocked = ! this.modBlocked;
					if ( this.modBlocked ) this.friendStatus = 'blocked';
					if ( window.bndcToast ) bndcToast.success( json.message );
					// Their content visibility changed everywhere — reload so the
					// page reflects it (posts, comments, buttons).
					window.location.reload();
				} else if ( window.bndcToast ) {
					bndcToast.error( json.message || '<?php echo esc_js( __( 'Something went wrong.', 'bandhan-community' ) ); ?>' );
				}
			} catch ( e ) {
				if ( window.bndcToast ) bndcToast.error( '<?php echo esc_js( __( 'Something went wrong.', 'bandhan-community' ) ); ?>' );
			}
		},

		async modSubmitReport() {
			if ( ! this.modReportReason ) return;
			this.modReportBusy = true;
			try {
				const res  = await fetch( `${this.restUrl}/reports`, {
					method:  'POST',
					headers: { 'X-WP-Nonce': this.nonce, 'Content-Type': 'application/json' },
					body: JSON.stringify( {
						object_type: 'user',
						object_id:   this.userId,
						reason:      this.modReportReason,
						details:     this.modReportDetails,
					} ),
				} );
				const json = await res.json();
				if ( json.success ) {
					this.modReportOpen = false;
					if ( window.bndcToast ) bndcToast.success( '<?php echo esc_js( __( 'Report submitted. Thank you.', 'bandhan-community' ) ); ?>' );
				} else if ( window.bndcToast ) {
					bndcToast.error( json.message || '<?php echo esc_js( __( 'Something went wrong.', 'bandhan-community' ) ); ?>' );
				}
			} catch ( e ) {
				if ( window.bndcToast ) bndcToast.error( '<?php echo esc_js( __( 'Something went wrong.', 'bandhan-community' ) ); ?>' );
			} finally {
				this.modReportBusy = false;
			}
		},
		// Canonical base path for this member profile, e.g. "/members/puja/".
		// Used by switchTab() so tab slugs always replace each other instead of
		// stacking (the bug that produced /members/puja/media/about/media/).
		profileBase:   '<?php echo esc_js( trailingslashit( (string) wp_parse_url( home_url( '/members/' . $bndc_profile_user->user_nicename . '/' ), PHP_URL_PATH ) ) ); ?>',
		groupsBase:    '<?php echo esc_js( home_url( '/groups/' ) ); ?>',
		isOwn:         <?php echo $bndc_is_own ? 'true' : 'false'; ?>,
		currentUserId: <?php echo (int) $bndc_current_uid; ?>,
		isAdmin:       <?php echo current_user_can( 'manage_options' ) ? 'true' : 'false'; ?>,

		// Edit Profile form (own profile only).
		displayName:   '<?php echo esc_js( $bndc_profile_user->display_name ); ?>',
		savingProfile: false,
		form: {
			display_name:     '<?php echo esc_js( $bndc_profile_user->display_name ); ?>',
			nickname:         '<?php echo esc_js( $bndc_nickname ); ?>',
			first_name:       '<?php echo esc_js( $bndc_first_name ); ?>',
			last_name:        '<?php echo esc_js( $bndc_last_name ); ?>',
			headline:         '<?php echo esc_js( $bndc_headline ); ?>',
			bio:              '<?php echo esc_js( $bndc_bio ); ?>',
			location:         '<?php echo esc_js( $bndc_location ); ?>',
			website:          '<?php echo esc_js( $bndc_website ); ?>',
			social_x:         '<?php echo esc_js( $bndc_social['x'] ); ?>',
			social_instagram: '<?php echo esc_js( $bndc_social['instagram'] ); ?>',
			social_linkedin:  '<?php echo esc_js( $bndc_social['linkedin'] ); ?>',
			social_github:    '<?php echo esc_js( $bndc_social['github'] ); ?>',
			<?php
			// Custom profile fields (Profile Fields system): current values +
			// member privacy overrides, keyed by field id. Saved through the
			// same PUT /users/{id}/profile call as the rest of this form.
			$bndc_pf_state = \BandhanCommunity\Modules\Profile\Fields\ProfileFieldsEngine::instance()->edit_form_state( $bndc_uid );
			?>
			fields:         <?php echo wp_json_encode( (object) $bndc_pf_state['fields'] ); ?>,
			fields_privacy: <?php echo wp_json_encode( (object) $bndc_pf_state['privacy'] ); ?>,
			<?php if ( $bndc_birthdays_enabled ) : ?>
			birthday_month:     <?php echo (int) $bndc_birthday_month; ?>,
			birthday_day:       <?php echo (int) $bndc_birthday_day; ?>,
			birthday_year:      <?php echo '' !== $bndc_birthday_year ? (int) $bndc_birthday_year : 'null'; ?>,
			birthday_show_year: <?php echo $bndc_birthday_show_year ? 'true' : 'false'; ?>,
			birthday_privacy:   '<?php echo esc_js( $bndc_birthday_privacy ); ?>',
			<?php endif; ?>
		},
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

		async init() {
			try {
				this.reactionTypes = JSON.parse( this.$el.dataset.reactions || '[]' );
			} catch ( e ) { this.reactionTypes = []; }
			this.canReshare = this.$el.dataset.canReshare === '1';
			this.canPin     = this.$el.dataset.canPin     === '1';
			// friendStatus/isFollowing are already correct from the server-rendered
			// initial state above, so these are just a quiet background revalidation
			// (e.g. a friend request accepted from another tab) — they no longer
			// block the buttons from rendering correctly, and don't need to block
			// the rest of init() either, so they run alongside loadProfile/loadPosts
			// instead of after them.
			const bndcRevalidate = ( ! this.isOwn )
				? Promise.all( [ this.loadFriendStatus(), this.followEnabled ? this.loadFollowStatus() : null ] )
				: Promise.resolve();

			await Promise.all( [ this.loadProfile(), this.loadPosts(), bndcRevalidate ] );
			// Pre-load data if the page was opened directly on a non-posts tab.
			if ( this.currentTab === 'groups'  ) this.loadGroups();
			if ( this.currentTab === 'friends' ) this.loadFriends();
			if ( this.currentTab === 'media'   ) this.loadMedia();
		},

		async loadFollowStatus() {
			try {
				const r    = await fetch( `${this.restUrl}/follow/status/${this.userId}`, { headers: { 'X-WP-Nonce': this.nonce } } );
				const json = await r.json();
				if ( json.success ) {
					this.followEnabled  = !! json.data.enabled;
					this.isFollowing    = !! json.data.is_following;
					this.followerCount  = json.data.follower_count ?? 0;
					this.followingCount = json.data.following_count ?? 0;
				}
			} catch(e) {}
		},

		async toggleFollow() {
			if ( this.followLoading ) return;
			this.followLoading = true;
			const method = this.isFollowing ? 'DELETE' : 'POST';
			try {
				const r    = await fetch( `${this.restUrl}/users/${this.userId}/follow`, {
					method,
					headers: { 'X-WP-Nonce': this.nonce },
				} );
				const json = await r.json();
				if ( json.success ) {
					this.isFollowing    = !! json.data.is_following;
					this.followerCount  = json.data.follower_count ?? this.followerCount;
					this.followingCount = json.data.following_count ?? this.followingCount;
				}
			} catch(e) {} finally { this.followLoading = false; }
		},

		async loadProfile() {
			try {
				const r    = await fetch( `${this.restUrl}/users/${this.userId}/profile`, { headers: { 'X-WP-Nonce': this.nonce } } );
				const json = await r.json();
				if ( json.success ) {
					this.stats       = { post_count: json.data.post_count, friend_count: json.data.friend_count, group_count: json.data.group_count ?? 0 };
					this.memberTypes = json.data.member_types || [];
				}
			} catch(e) {}
		},

		// ── Shared composer callback ──────────────────────────────────────────
		// Called when bndcComposerKit emits bc-post-created after a successful post.
		// Prepends the new activity to the profile feed and increments the counter.
		onComposerPost( activity ) {
			if ( ! activity || ! activity.id ) return;
			this.posts.unshift({
				...activity,
				showComments: false, comments: [], newComment: '',
				_commentsLoaded: false, _commenting: false,
				showMenu: false, editing: false, editContent: '', _saving: false,
			});
			if ( this.stats && typeof this.stats.post_count === 'number' ) this.stats.post_count += 1;
		},

		// Used in the post feed to render the feeling/activity label.
		feelingText( f ) {
			if ( ! f ) return '';
			if ( f.type === 'activity' ) return '<?php echo esc_js( __( 'is', 'bandhan-community' ) ); ?> ' + f.label + ( f.detail ? ' ' + f.detail : '' );
			return '<?php echo esc_js( __( 'is feeling', 'bandhan-community' ) ); ?> ' + f.label;
		},

		// Filter tab: '' (All) | 'media' — parity with the main feed tabs.
		async setFeedFilter( filter ) {
			if ( this.loadingPosts || filter === this.feedFilter ) return;
			this.feedFilter = filter;
			this.nextCursor = null;
			await this.loadPosts();
		},

		async loadPosts() {
			if ( this.loadingPosts ) return;
			this.loadingPosts = true;
			try {
				const params = new URLSearchParams({ per_page: 10, user_id: this.userId });
				if ( this.nextCursor ) params.append( 'cursor', this.nextCursor );
				if ( this.feedFilter ) params.append( 'filter', this.feedFilter );
				const r    = await fetch( bndcRest( this.restUrl, `/feed`, `${params}` ), { headers: { 'X-WP-Nonce': this.nonce } } );
				const json = await r.json();
				if ( json.success ) {
					const items = json.data.map( p => ({ ...p, showComments: false, comments: [], newComment: '', _commentsLoaded: false, _commenting: false }) );
					this.posts      = this.nextCursor ? [ ...this.posts, ...items ] : items;
					this.nextCursor = json.meta?.next_cursor ?? null;
				}
			} catch(e) {}
			finally { this.loadingPosts = false; }
		},

		async loadMorePosts() { if ( this.nextCursor ) await this.loadPosts(); },

		_buildTree( flat ) {
			const normalize = c => ({ ...c, replies: [], showReplyBox: false, replyText: '', _replying: false });
			const roots   = flat.filter( c => ! c.parent_id ).map( normalize );
			const replies = flat.filter( c =>   c.parent_id ).map( normalize );
			roots.forEach( r => { r.replies = replies.filter( rep => rep.parent_id === r.id ); } );
			return roots;
		},

		async loadComments( post ) {
			if ( post._commentsLoaded ) return;
			post._commentsLoaded = true;
			try {
				const r    = await fetch( `${this.restUrl}/feed/${post.id}/comments`, { headers: { 'X-WP-Nonce': this.nonce } } );
				const json = await r.json();
				if ( json.success ) post.comments = this._buildTree( json.data );
			} catch(e) {}
		},

		async submitComment( post ) {
			const text = post.newComment?.trim();
			if ( ! text || post._commenting ) return;
			post._commenting = true;
			try {
				const r    = await fetch( `${this.restUrl}/feed/${post.id}/comments`, {
					method:  'POST',
					headers: { 'Content-Type': 'application/json', 'X-WP-Nonce': this.nonce },
					body:    JSON.stringify({ content: text }),
				} );
				const json = await r.json();
				if ( json.success ) {
					if ( ! Array.isArray( post.comments ) ) post.comments = [];
					post.comments.push({ ...json.data, replies: [], showReplyBox: false, replyText: '', _replying: false });
					post.comment_count++;
					post.newComment = '';
				}
			} catch(e) {} finally { post._commenting = false; }
		},

		async replyToComment( post, comment ) {
			const text = comment.replyText?.trim();
			if ( ! text || comment._replying ) return;
			comment._replying = true;
			try {
				const r    = await fetch( `${this.restUrl}/feed/${post.id}/comments`, {
					method:  'POST',
					headers: { 'Content-Type': 'application/json', 'X-WP-Nonce': this.nonce },
					body:    JSON.stringify({ content: text, parent_id: comment.id }),
				} );
				const json = await r.json();
				if ( json.success ) {
					comment.replies.push({ ...json.data, replies: [], showReplyBox: false, replyText: '', _replying: false });
					comment.replyText    = '';
					comment.showReplyBox = false;
					post.comment_count++;
				}
			} catch(e) {} finally { comment._replying = false; }
		},

		switchTab( tab ) {
			this.currentTab = tab;
			// Always build from profileBase (the canonical /members/{username}/ path)
			// so switching tabs replaces the previous tab segment instead of
			// stacking them. Using window.location.pathname here was the bug that
			// produced paths like /members/puja/media/about/media/.
			history.replaceState( null, '', this.profileBase + ( tab !== 'posts' ? tab + '/' : '' ) );
			if ( tab === 'friends' && this.friends.length === 0 ) this.loadFriends();
			if ( tab === 'groups'  && this.groups.length  === 0 ) this.loadGroups();
			if ( tab === 'media'   && this.media.length   === 0 ) this.loadMedia();
		},

		async loadFriends() {
			if ( this.loadingFriends ) return;
			this.loadingFriends = true;
			try {
				const r    = await fetch( `${this.restUrl}/users/${this.userId}/friends`, { headers: { 'X-WP-Nonce': this.nonce } } );
				const json = await r.json();
				if ( json.success ) this.friends = json.data;
			} catch(e) {} finally { this.loadingFriends = false; }
		},

		async loadGroups() {
			if ( this.loadingGroups ) return;
			this.loadingGroups = true;
			try {
				const r    = await fetch( `${this.restUrl}/users/${this.userId}/groups`, { headers: { 'X-WP-Nonce': this.nonce } } );
				const json = await r.json();
				if ( json.success ) this.groups = json.data;
			} catch(e) {} finally { this.loadingGroups = false; }
		},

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
					// Send friend request
					const r = await fetch( `${this.restUrl}/users/${this.userId}/friends`, {
						method: 'POST', headers: { 'X-WP-Nonce': this.nonce }
					} );
					if ( (await r.json()).success ) this.friendStatus = 'request_sent';

				} else if ( this.friendStatus === 'request_received' ) {
					// Accept incoming request
					const r = await fetch( `${this.restUrl}/users/<?php echo (int) $bndc_current_uid; ?>/friends/${this.userId}`, {
						method:  'PUT',
						headers: { 'Content-Type': 'application/json', 'X-WP-Nonce': this.nonce },
						body:    JSON.stringify({ action: 'accept' }),
					} );
					if ( (await r.json()).success ) { this.friendStatus = 'accepted'; this.stats.friend_count++; }

				} else if ( this.friendStatus === 'accepted' || this.friendStatus === 'request_sent' ) {
					// Unfriend / cancel request
					const confirmMsg = this.friendStatus === 'request_sent'
						? '<?php esc_html_e( 'Cancel this friend request?', 'bandhan-community' ); ?>'
						: '<?php esc_html_e( 'Remove this friend?', 'bandhan-community' ); ?>';
					if ( ! confirm( confirmMsg ) ) return;
					const r = await fetch( `${this.restUrl}/users/<?php echo (int) $bndc_current_uid; ?>/friends/${this.userId}`, {
						method: 'DELETE', headers: { 'X-WP-Nonce': this.nonce }
					} );
					if ( (await r.json()).success ) {
						this.friendStatus = 'none';
						if ( this.stats.friend_count > 0 ) this.stats.friend_count--;
					}
				}
			} catch(e) {} finally { this.friendLoading = false; }
		},

		async saveBio() {
			try {
				const r = await fetch( `${this.restUrl}/users/${this.userId}/profile`, {
					method:  'PUT',
					headers: { 'Content-Type': 'application/json', 'X-WP-Nonce': this.nonce },
					body:    JSON.stringify({ bio: this.bioText }),
				} );
				if ( (await r.json()).success ) {
					this.bio        = this.bioText;
					this.editingBio = false;
				}
			} catch(e) {}
		},

		async saveProfile() {
			if ( this.savingProfile ) return;
			this.savingProfile = true;
			try {
				const r = await fetch( `${this.restUrl}/users/${this.userId}/profile`, {
					method:  'PUT',
					headers: { 'Content-Type': 'application/json', 'X-WP-Nonce': this.nonce },
					body:    JSON.stringify( this.form ),
				} );
				const j = await r.json();
				if ( j.success ) {
					this.displayName = j.data?.display_name || this.form.display_name;
					this.bio         = this.form.bio;
					window.bndcToast && window.bndcToast.success( '<?php echo esc_js( __( 'Profile updated', 'bandhan-community' ) ); ?>' );
				} else {
					window.bndcToast && window.bndcToast.error( j.message || '<?php echo esc_js( __( 'Could not save your profile.', 'bandhan-community' ) ); ?>' );
				}
			} catch ( e ) {
				window.bndcToast && window.bndcToast.error( '<?php echo esc_js( __( 'Could not save your profile.', 'bandhan-community' ) ); ?>' );
			} finally { this.savingProfile = false; }
		},

		// Choosing a file no longer uploads it — it opens the cropper.
		uploadAvatar( event ) {
			const file = event.target.files?.[0];
			event.target.value = '';
			if ( ! file ) return;

			if ( file.size > 2 * 1024 * 1024 ) {
				this.avatarError = '<?php echo esc_js( __( 'File must be under 2 MB.', 'bandhan-community' ) ); ?>';
				return;
			}

			this.avatarError = '';
			this.cropFile    = file;
			this.cropSrc     = URL.createObjectURL( file );
			this.cropReady   = false;
			this.cropZoom    = 1;
			this.cropX       = 0;
			this.cropY       = 0;
			this.cropOpen    = true;

			// An object URL usually decodes before Alpine has attached the load
			// listener, so the event is missed and the image is never measured.
			// The stage is also still display:none at this point, so it has no
			// width to measure against. Re-run once the modal is on screen.
			this.$nextTick( () => this.cropImageLoaded() );
		},

		cropImageLoaded() {
			const img   = this.$refs.cropImg;
			const stage = this.$refs.cropStage;
			if ( ! img || ! stage ) return;

			// Already-decoded images never fire load; naturalWidth is the only
			// reliable signal that the bitmap is available.
			if ( ! img.naturalWidth ) return;

			const width = stage.clientWidth || stage.getBoundingClientRect().width;

			// The stage has no width until the modal is laid out. Measuring now
			// would give a base scale of 0 and hide the photo, so wait a frame
			// and try again rather than commit a wrong number.
			if ( ! width ) {
				requestAnimationFrame( () => this.cropImageLoaded() );
				return;
			}

			this.cropNaturalW = img.naturalWidth;
			this.cropNaturalH = img.naturalHeight;
			this.cropViewport = width;
			this.cropReady    = true;
			this.clampCropPan();
		},

		// Scale at which the image exactly covers the circular viewport. Every
		// zoom level is a multiple of this, so zoom 1 always fills the frame
		// and there can never be a gap at the edge.
		get cropBaseScale() {
			if ( ! this.cropNaturalW || ! this.cropNaturalH ) return 1;
			return this.cropViewport / Math.min( this.cropNaturalW, this.cropNaturalH );
		},

		get cropScale() {
			return this.cropBaseScale * this.cropZoom;
		},

		// Size the photo explicitly rather than scaling its intrinsic size.
		// cropRect() assumes the rendered size is naturalWidth * scale; any CSS
		// that sizes or offsets the image breaks that assumption and the saved
		// crop silently stops matching what was previewed. Stating the pixels
		// here removes the assumption, and hiding until measured avoids the
		// flash of an unscaled photo adrift in the circle.
		get cropTransform() {
			if ( ! this.cropReady ) return 'visibility: hidden;';

			const w = this.cropNaturalW * this.cropScale;
			const h = this.cropNaturalH * this.cropScale;

			return `width: ${w}px; height: ${h}px; `
				+ `transform: translate(calc(-50% + ${this.cropX}px), calc(-50% + ${this.cropY}px));`;
		},

		// Keep the image covering the viewport: panning stops as soon as an
		// edge would come into frame.
		clampCropPan() {
			const scale = this.cropScale;
			const maxX  = Math.max( 0, ( this.cropNaturalW * scale - this.cropViewport ) / 2 );
			const maxY  = Math.max( 0, ( this.cropNaturalH * scale - this.cropViewport ) / 2 );
			this.cropX  = Math.min( maxX, Math.max( -maxX, this.cropX ) );
			this.cropY  = Math.min( maxY, Math.max( -maxY, this.cropY ) );
		},

		cropPointerDown( e ) {
			if ( ! this.cropReady ) return;
			e.currentTarget.setPointerCapture?.( e.pointerId );
			this._cropDrag = { id: e.pointerId, x: e.clientX - this.cropX, y: e.clientY - this.cropY };
		},

		cropPointerMove( e ) {
			if ( ! this._cropDrag || this._cropDrag.id !== e.pointerId ) return;
			this.cropX = e.clientX - this._cropDrag.x;
			this.cropY = e.clientY - this._cropDrag.y;
			this.clampCropPan();
		},

		cropPointerUp( e ) {
			if ( ! this._cropDrag || this._cropDrag.id !== e.pointerId ) return;
			this._cropDrag = null;

			// Release explicitly. While the stage holds the capture every
			// subsequent pointer event is routed to it rather than to whatever
			// was actually tapped — which leaves the Cancel and Save buttons
			// unresponsive after the photo has been dragged once.
			try { e.currentTarget.releasePointerCapture?.( e.pointerId ); } catch ( err ) {}
		},

		cropWheel( e ) {
			if ( ! this.cropReady ) return;
			const next = this.cropZoom + ( e.deltaY < 0 ? 0.08 : -0.08 );
			this.cropZoom = Math.min( 3, Math.max( 1, Number( next.toFixed( 2 ) ) ) );
			this.clampCropPan();
		},

		// Translate the on-screen framing into a rectangle in the source image.
		// The viewport centre sits at (-cropX, -cropY) from the image centre in
		// displayed pixels; dividing by the scale converts that to source
		// pixels, and the viewport covers cropViewport / scale of them.
		cropRect() {
			const scale = this.cropScale;
			if ( ! scale || ! this.cropNaturalW ) return null;

			const side = this.cropViewport / scale;
			const cx   = this.cropNaturalW / 2 - this.cropX / scale;
			const cy   = this.cropNaturalH / 2 - this.cropY / scale;

			// Round the edges and derive the size from them. Rounding the size
			// independently lets the error at each edge accumulate, which is
			// visible on a small source at high zoom, where one source pixel
			// covers several on screen.
			const x1 = Math.max( 0, Math.round( cx - side / 2 ) );
			const y1 = Math.max( 0, Math.round( cy - side / 2 ) );
			const x2 = Math.min( this.cropNaturalW, Math.round( cx + side / 2 ) );
			const y2 = Math.min( this.cropNaturalH, Math.round( cy + side / 2 ) );

			return { x: x1, y: y1, w: x2 - x1, h: y2 - y1 };
		},

		cancelCrop() {
			if ( this.cropSrc ) URL.revokeObjectURL( this.cropSrc );
			this.cropOpen  = false;
			this.cropSrc   = '';
			this.cropFile  = null;
			this.cropReady = false;
		},

		async confirmCrop() {
			if ( ! this.cropFile || this.avatarUploading ) return;

			this.avatarUploading = true;
			this.avatarError     = '';

			const rect = this.cropRect();
			const form = new FormData();
			form.append( 'avatar', this.cropFile );
			form.append( 'action', 'bndc_upload_avatar' );
			form.append( 'nonce',  this.avatarNonce );
			if ( rect ) {
				form.append( 'crop_x', rect.x );
				form.append( 'crop_y', rect.y );
				form.append( 'crop_w', rect.w );
				form.append( 'crop_h', rect.h );
			}

			try {
				const r    = await fetch( this.ajaxUrl, { method: 'POST', body: form } );
				const json = await r.json();
				if ( json.success ) {
					this.avatarUrl       = json.data.avatar_url + '?v=' + Date.now();
					this.hasCustomAvatar = true;
					this.cancelCrop();
					if ( window.bndcToast ) bndcToast.success( '<?php echo esc_js( __( 'Profile photo updated!', 'bandhan-community' ) ); ?>' );
				} else {
					this.avatarError = json.data?.message || '<?php echo esc_js( __( 'Upload failed.', 'bandhan-community' ) ); ?>';
				}
			} catch ( err ) {
				this.avatarError = '<?php echo esc_js( __( 'Network error. Please try again.', 'bandhan-community' ) ); ?>';
			} finally {
				this.avatarUploading = false;
			}
		},

		async removeAvatar() {
			if ( ! this.hasCustomAvatar ) return;
			if ( ! confirm( '<?php esc_html_e( 'Remove your profile photo?', 'bandhan-community' ); ?>' ) ) return;

			this.avatarUploading = true;
			this.avatarError     = '';

			const form = new FormData();
			form.append( 'action', 'bndc_remove_avatar' );
			form.append( 'nonce',  this.avatarNonce );

			try {
				const r    = await fetch( this.ajaxUrl, { method: 'POST', body: form } );
				const json = await r.json();
				if ( json.success ) {
					// The server returns the fallback (Gravatar or default) so the
					// picture swaps straight away instead of leaving a dead URL.
					this.avatarUrl       = ( json.data?.avatar_url || '' ) + '?v=' + Date.now();
					this.hasCustomAvatar = false;
					if ( window.bndcToast ) bndcToast.info( '<?php esc_html_e( 'Profile photo removed.', 'bandhan-community' ); ?>' );
				} else {
					this.avatarError = json.data?.message || '<?php esc_html_e( 'Could not remove photo.', 'bandhan-community' ); ?>';
				}
			} catch ( err ) {
				this.avatarError = '<?php esc_html_e( 'Network error. Please try again.', 'bandhan-community' ); ?>';
			} finally {
				this.avatarUploading = false;
			}
		},

		async uploadCover( event ) {
			const file = event.target.files?.[0];
			if ( ! file ) return;

			if ( file.size > 4 * 1024 * 1024 ) {
				this.coverError = '<?php esc_html_e( 'File must be under 4 MB.', 'bandhan-community' ); ?>';
				event.target.value = '';
				return;
			}

			this.coverUploading = true;
			this.coverError     = '';

			const form = new FormData();
			form.append( 'cover',  file );
			form.append( 'action', 'bndc_upload_cover' );
			form.append( 'nonce',  this.coverNonce );

			try {
				const r    = await fetch( this.ajaxUrl, { method: 'POST', body: form } );
				const json = await r.json();
				if ( json.success ) {
					this.coverUrl = json.data.cover_url + '?v=' + Date.now();
					if ( window.bndcToast ) bndcToast.success( '<?php esc_html_e( 'Cover photo updated!', 'bandhan-community' ); ?>' );
				} else {
					this.coverError = json.data?.message || '<?php esc_html_e( 'Upload failed.', 'bandhan-community' ); ?>';
					setTimeout( () => this.coverError = '', 4000 );
				}
			} catch ( err ) {
				this.coverError = '<?php esc_html_e( 'Network error. Please try again.', 'bandhan-community' ); ?>';
				setTimeout( () => this.coverError = '', 4000 );
			} finally {
				this.coverUploading = false;
				event.target.value  = '';
			}
		},

		async removeCover() {
			if ( ! confirm( '<?php esc_html_e( 'Remove your cover photo?', 'bandhan-community' ); ?>' ) ) return;
			this.coverUploading = true;
			const form = new FormData();
			form.append( 'action', 'bndc_remove_cover' );
			form.append( 'nonce',  this.coverNonce );
			try {
				const r    = await fetch( this.ajaxUrl, { method: 'POST', body: form } );
				const json = await r.json();
				if ( json.success ) {
					this.coverUrl = '';
					if ( window.bndcToast ) bndcToast.info( '<?php esc_html_e( 'Cover photo removed.', 'bandhan-community' ); ?>' );
				}
			} catch ( err ) {
				if ( window.bndcToast ) bndcToast.error( '<?php esc_html_e( 'Something went wrong.', 'bandhan-community' ); ?>' );
			} finally {
				this.coverUploading = false;
			}
		},

		async loadMedia() {
			if ( this.loadingMedia ) return;
			this.loadingMedia = true;
			try {
				const params = new URLSearchParams({ per_page: 24 });
				if ( this.mediaNextCursor ) params.append( 'cursor', this.mediaNextCursor );
				const r    = await fetch( bndcRest( this.restUrl, `/media/user/${this.userId}`, `${params}` ), { headers: { 'X-WP-Nonce': this.nonce } } );
				const json = await r.json();
				if ( json.success ) {
					this.media           = this.mediaNextCursor ? [ ...this.media, ...json.data ] : json.data;
					this.mediaNextCursor = json.meta?.next_cursor ?? null;
				}
			} catch(e) {} finally { this.loadingMedia = false; }
		},

		get lightboxItem() { return this.media[ this.lightboxIndex ] ?? null; },
		get galleryLbItem() { return this.galleryLb.items[ this.galleryLb.index ] ?? null; },

		onPostMediaClick( event ) {
			const tile = event.target.closest( '.bc-media-gallery__item' );
			if ( ! tile ) return;
			const gallery = tile.closest( '.bc-media-gallery' );
			if ( ! gallery ) return;
			let items = [];
			try { items = JSON.parse( gallery.dataset.bcMedia || '[]' ); } catch(e) { return; }
			if ( ! items.length ) return;
			event.preventDefault();
			const index = parseInt( tile.dataset.index || '0', 10 );
			this.galleryLb = { open: true, items, index: Math.min( index, items.length - 1 ) };
		},
		closeGalleryLb() { this.galleryLb = { open: false, items: [], index: 0 }; },
		prevGalleryLb() { this.galleryLb.index = ( this.galleryLb.index - 1 + this.galleryLb.items.length ) % this.galleryLb.items.length; },
		nextGalleryLb() { this.galleryLb.index = ( this.galleryLb.index + 1 ) % this.galleryLb.items.length; },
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
		reactionLabel( post ) {
			const r = post.user_reaction ? this.reactionBySlug( post.user_reaction ) : null;
			if ( r && r.label ) return r.label;
			return '<?php echo esc_js( __( 'Like', 'bandhan-community' ) ); ?>';
		},
		openPicker( post ) {
			if ( ! this.hasMultiReactions ) return;
			clearTimeout( this._pickerTimer );
			this.reactionPickerId = post.id;
		},
		closePicker() {
			this._pickerTimer = setTimeout( () => { this.reactionPickerId = null; }, 250 );
		},

		// Set (or switch) a reaction via the Pro endpoint with accurate counts.
		async react( post, slug ) {
			this.reactionPickerId = null;
			try {
				const res  = await fetch( `${this.restUrl}/reactions/react`, {
					method:  'POST',
					headers: { 'Content-Type': 'application/json', 'X-WP-Nonce': this.nonce },
					body:    JSON.stringify({ object_type: 'activity', object_id: post.id, reaction: slug }),
				} );
				const json = await res.json();
				if ( json.success ) {
					post.reaction_count = json.data.count;
					post.user_reacted   = true;
					post.user_reaction  = json.data.reaction;
				}
			} catch ( e ) {}
		},

		async unreact( post ) {
			try {
				const res  = await fetch( `${this.restUrl}/reactions/react`, {
					method:  'DELETE',
					headers: { 'Content-Type': 'application/json', 'X-WP-Nonce': this.nonce },
					body:    JSON.stringify({ object_type: 'activity', object_id: post.id }),
				} );
				const json = await res.json();
				if ( json.success ) {
					post.reaction_count = json.data.count;
					post.user_reacted   = false;
					post.user_reaction  = '';
				}
			} catch ( e ) {}
		},

		// Main button: toggle off if reacted, else react with the default. Falls
		// back to the legacy like endpoint when Pro reactions are inactive.
		primaryReaction( post ) {
			const list = this.pickerReactions;
			if ( list.length === 0 ) return this.toggleReaction( post );
			if ( post.user_reacted ) return this.unreact( post );
			return this.react( post, list[0].slug );
		},

		async toggleReaction( post ) {
			if ( post.user_reacted ) {
				const res  = await fetch( `${this.restUrl}/reactions/react`, {
					method:  'DELETE',
					headers: { 'Content-Type': 'application/json', 'X-WP-Nonce': this.nonce },
					body:    JSON.stringify({ object_type: 'activity', object_id: post.id }),
				} );
				const json = await res.json().catch( () => ({}) );
				if ( json.success ) {
					post.user_reacted   = false;
					post.user_reaction  = '';
					post.reaction_count = json.data?.count ?? Math.max( 0, post.reaction_count - 1 );
				}
				return;
			}
			const res  = await fetch( `${this.restUrl}/reactions`, {
				method:  'POST',
				headers: { 'Content-Type': 'application/json', 'X-WP-Nonce': this.nonce },
				body:    JSON.stringify({ object_type: 'activity', object_id: post.id, reaction: 'like' }),
			} );
			if ( ( await res.json() ).success ) {
				post.user_reacted    = true;
				post.reaction_count += 1;
			}
		},

		async showReactors( post ) {
			if ( ! post || post.reaction_count < 1 ) return;
			this.reactorsOpen    = true;
			this.reactorsLoading = true;
			this.reactors        = [];
			try {
				const r    = await fetch( `${this.restUrl}/reactions/${post.id}/users`, { headers: { 'X-WP-Nonce': this.nonce } } );
				const json = await r.json();
				if ( json.success ) {
					this.reactors = json.data;
					post.reaction_count = this.reactors.length;
				}
			} catch (e) {} finally { this.reactorsLoading = false; }
		},
		closeReactors() { this.reactorsOpen = false; this.reactors = []; },

		// --- Post options menu (edit / delete / report) ---
		toggleMenu( post ) {
			const willOpen = ! post.showMenu;
			this.posts.forEach( p => { p.showMenu = false; } );
			post.showMenu = willOpen;
		},
		canManage( post ) {
			return post.user_id === this.currentUserId || this.isAdmin;
		},
		startEdit( post ) {
			post.showMenu    = false;
			post.editContent = post.raw_content ?? '';
			post.editing     = true;
		},
		cancelEdit( post ) { post.editing = false; },
		async saveEdit( post ) {
			const text = post.editContent?.trim();
			if ( ! text || post._saving ) return;
			post._saving = true;
			try {
				const r = await fetch( `${this.restUrl}/feed/${post.id}`, { method: 'PUT', headers: { 'Content-Type': 'application/json', 'X-WP-Nonce': this.nonce }, body: JSON.stringify({ content: text }) } );
				const json = await r.json();
				if ( json.success ) {
					try {
						const r2 = await fetch( `${this.restUrl}/feed/${post.id}`, { headers: { 'X-WP-Nonce': this.nonce } } );
						const j2 = await r2.json();
						if ( j2.success ) { post.content = j2.data.content; post.raw_content = j2.data.raw_content; }
					} catch (e) { post.content = text; }
					post.editing = false;
					window.bndcToast?.success( '<?php echo esc_js( __( 'Post updated.', 'bandhan-community' ) ); ?>' );
				} else {
					window.bndcToast?.error( json.message || '<?php echo esc_js( __( 'Could not update post.', 'bandhan-community' ) ); ?>' );
				}
			} catch (e) {
				window.bndcToast?.error( '<?php echo esc_js( __( 'Could not update post.', 'bandhan-community' ) ); ?>' );
			} finally { post._saving = false; }
		},
		async deletePost( post ) {
			post.showMenu = false;
			if ( ! confirm( '<?php echo esc_js( __( 'Delete this post? This cannot be undone.', 'bandhan-community' ) ); ?>' ) ) return;
			try {
				const r = await fetch( `${this.restUrl}/feed/${post.id}`, { method: 'DELETE', headers: { 'X-WP-Nonce': this.nonce } } );
				if ( (await r.json()).success ) {
					// Keep the original's share count in sync when a reshare is removed.
					if ( post.is_share && post.shared && post.shared.id ) {
						this.posts.forEach( p => {
							if ( p.id === post.shared.id ) {
								p.share_count = Math.max( 0, ( p.share_count || 0 ) - 1 );
								p.user_shared = false;
							}
						} );
					}
					this.posts = this.posts.filter( p => p.id !== post.id );
					window.bndcToast?.success( '<?php echo esc_js( __( 'Post deleted.', 'bandhan-community' ) ); ?>' );
				} else {
					window.bndcToast?.error( '<?php echo esc_js( __( 'Could not delete post.', 'bandhan-community' ) ); ?>' );
				}
			} catch (e) {
				window.bndcToast?.error( '<?php echo esc_js( __( 'Could not delete post.', 'bandhan-community' ) ); ?>' );
			}
		},
		async reportPost( post ) {
			post.showMenu = false;
			const reason = window.prompt( '<?php echo esc_js( __( 'Why are you reporting this post?', 'bandhan-community' ) ); ?>' );
			if ( ! reason || ! reason.trim() ) return;
			try {
				const r = await fetch( `${this.restUrl}/reports`, { method: 'POST', headers: { 'Content-Type': 'application/json', 'X-WP-Nonce': this.nonce }, body: JSON.stringify({ object_type: 'activity', object_id: post.id, reason: reason.trim() }) } );
				const json = await r.json();
				if ( json.success ) { window.bndcToast?.success( json.message || '<?php echo esc_js( __( 'Report submitted.', 'bandhan-community' ) ); ?>' ); }
				else { window.bndcToast?.error( json.message || '<?php echo esc_js( __( 'Could not submit report.', 'bandhan-community' ) ); ?>' ); }
			} catch (e) {
				window.bndcToast?.error( '<?php echo esc_js( __( 'Could not submit report.', 'bandhan-community' ) ); ?>' );
			}
		},

		// -- Pin Posts (Pro) --
		async pinPost( post ) {
			if ( ! this.canPin ) return;
			post.showMenu = false;
			try {
				const r    = await fetch( `${this.restUrl}/feed/${post.id}/pin`, { method: 'POST', headers: { 'X-WP-Nonce': this.nonce } } );
				const json = await r.json();
				if ( json.success ) {
					post.is_pinned = true;
					this.posts = [ post, ...this.posts.filter( p => p.id !== post.id ) ];
					window.bndcToast?.success( json.message || '<?php echo esc_js( __( 'Post pinned.', 'bandhan-community' ) ); ?>' );
				} else { window.bndcToast?.error( json.message || '<?php echo esc_js( __( 'Could not pin post.', 'bandhan-community' ) ); ?>' ); }
			} catch (e) { window.bndcToast?.error( '<?php echo esc_js( __( 'Could not pin post.', 'bandhan-community' ) ); ?>' ); }
		},
		async unpinPost( post ) {
			if ( ! this.canPin ) return;
			post.showMenu = false;
			try {
				const r    = await fetch( `${this.restUrl}/feed/${post.id}/pin`, { method: 'DELETE', headers: { 'X-WP-Nonce': this.nonce } } );
				const json = await r.json();
				if ( json.success ) {
					post.is_pinned = false;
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

		openShare( post ) {
			if ( ! this.canReshare ) return;
			post.showMenu     = false;
			this.shareTarget  = post;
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
					body:    JSON.stringify({ content: this.shareComment, privacy: this.sharePrivacy }),
				} );
				const json = await r.json();
				if ( json.success ) {
					const sharedId = json.data.shared && json.data.shared.id;
					this.posts.forEach( p => {
						if ( p.id === this.shareTarget.id || p.id === sharedId ) {
							p.share_count = ( p.share_count || 0 ) + 1;
							p.user_shared = true;
						}
					} );
					// Only show the new reshare here if this timeline belongs to the
					// resharer (i.e. you are viewing your own profile).
					if ( json.data.user_id === this.userId ) {
						this.posts.unshift( { ...json.data, showComments: false, comments: [], newComment: '', _commentsLoaded: false, _commenting: false, showMenu: false, editing: false, editContent: '', _saving: false } );
					}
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

		timeAgo( d ) {
			const s = Math.floor( (Date.now() - new Date(d)) / 1000 );
			if ( s < 60 ) return '<?php esc_html_e( 'Just now', 'bandhan-community' ); ?>';
			if ( s < 3600 ) return Math.floor(s/60) + '<?php esc_html_e( 'm', 'bandhan-community' ); ?>';
			if ( s < 86400 ) return Math.floor(s/3600) + '<?php esc_html_e( 'h', 'bandhan-community' ); ?>';
			return Math.floor(s/86400) + '<?php esc_html_e( 'd', 'bandhan-community' ); ?>';
		},

	};
}
<?php bndc_inline_end( 'script' ); ?>
<?php // Emoji-picker web component — same locally-bundled copy the feed uses (no CDN, per WP.org guideline 8). ?>
<?php bndc_enqueue_emoji_picker(); ?>
