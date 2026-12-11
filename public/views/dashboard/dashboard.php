<?php
/**
 * Template: Bandhan Community Dashboard shell (rendered by the [bndc_dashboard] shortcode).
 *
 * A full-width, theme-independent social dashboard with a three-column layout:
 * left people/menu column, centre content (the active section), and a right
 * column with the member's profile card and recommendations.
 *
 * It is embedded inside the host page (which provides the theme header/footer)
 * and is visually isolated via public/assets/css/dashboard.css. Colours come
 * from the shared design tokens, so light/dark mode work automatically.
 *
 * Override by copying to: {your-theme}/bandhan-community/dashboard/dashboard.php
 *
 * @package Bandhan Community
 * @var array  $bndc_sections Section map (key => [label, icon, shortcode]).
 * @var string $bndc_current  Current section key.
 * @var string $bndc_base     Permalink of the page hosting the dashboard.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

use BandhanCommunity\Core\Dashboard;
use BandhanCommunity\Core\NavMenu;

$bndc_sections = isset( $bndc_sections ) && is_array( $bndc_sections ) ? $bndc_sections : Dashboard::sections();
$bndc_current  = isset( $bndc_current ) ? (string) $bndc_current : 'feed';
$bndc_base     = isset( $bndc_base ) ? (string) $bndc_base : home_url( '/' );
$bndc_user     = wp_get_current_user();
$bndc_logged   = is_user_logged_in();
$bndc_active   = $bndc_sections[ $bndc_current ] ?? reset( $bndc_sections );

// Optional inner template for the centre column (used by profile / single-group
// pages). When empty, the centre renders the current section's shortcode.
$bndc_center_template = isset( $bndc_center_template ) ? (string) $bndc_center_template : '';

/**
 * Build a member profile URL (/members/{username}/).
 *
 * @param \WP_User|object $u User object.
 */
$bndc_member_url = static function ( $u ): string {
	$nicename = isset( $u->user_nicename ) ? $u->user_nicename : '';
	return $nicename ? bndc_member_url( $nicename ) : '#';
};

// Recent members for the left list and right recommendations (core, safe).
$bndc_recent_members = get_users(
	[
		'number'  => 12,
		'orderby' => 'registered',
		'order'   => 'DESC',
		'exclude' => $bndc_logged ? [ $bndc_user->ID ] : [],
		'fields'  => [ 'ID', 'display_name', 'user_nicename' ],
	]
);

// Profile-card stats. Defaults to 0; plugins can wire real numbers via the filter.
$bndc_stats = (array) apply_filters(
	'bndc_dashboard_profile_stats',
	[
		'posts'     => 0,
		'followers' => 0,
		'following' => 0,
	],
	$bndc_logged ? $bndc_user->ID : 0
);

// Optional topic chips (e.g. interests). Hidden when empty.
$bndc_topics = (array) apply_filters( 'bndc_dashboard_topics', [], $bndc_logged ? $bndc_user->ID : 0 );

// The centre links in the top bar come from NavMenu (Settings → Menus). The
// default set is Feed / Members / Groups; Messages and notifications live on the
// right side of the bar as icon buttons, so they are not in the default set, to
// avoid duplicate icons.

// Settings → Appearance → "Container width". Default (on) breaks the app out
// of the theme's content column to fill the full browser width; off keeps it
// boxed within a max width like a normal page — see .bc-dashboard--boxed.
// Default must match the registered setting and the admin field, or the
// preview in Settings would disagree with what the page actually renders.
$bndc_full_width_class = get_option( 'bndc_dashboard_full_width', false ) ? '' : ' bc-dashboard--boxed';
?>
<div class="bc-dashboard bc-wrap<?php echo esc_attr( $bndc_full_width_class ); ?>" data-section="<?php echo esc_attr( $bndc_current ); ?>" x-data="{ navOpen: false }">

	<?php do_action( 'bndc_dashboard_before', $bndc_current ); ?>

	<!-- ===================== Top bar ===================== -->
	<header class="bc-dash-topbar">
		<div class="bc-dash-topbar__left">
		<button type="button" class="bc-dash-burger" aria-label="<?php esc_attr_e( 'Toggle menu', 'bandhan-community' ); ?>" @click="navOpen = !navOpen">
			<?php bndc_icon( 'dots', '', 20 ); ?>
		</button>

		<a class="bc-dash-brand" href="<?php echo esc_url( home_url( '/' ) ); ?>">
			<?php
			/**
			 * Community logo fallback chain (Settings → Appearance):
			 *   1. Community Light/Dark/Mobile logo, if configured.
			 *   2. The WordPress custom logo (Appearance → Customize → Site Identity).
			 *   3. The plain site title.
			 *
			 * Dark falls back to whatever Light resolved to (step 1 or 2) rather
			 * than skipping straight to the site title, so setting only a Light
			 * logo (the common case) still looks right in dark mode. The Mobile
			 * logo is a pure override for narrow screens — it doesn't affect the
			 * Light/Dark cascade for wider screens at all.
			 */
			$bndc_site_name = get_bloginfo( 'name' );

			$bndc_wp_logo_id  = (int) get_theme_mod( 'custom_logo' );
			$bndc_wp_logo_src = $bndc_wp_logo_id ? wp_get_attachment_image_src( $bndc_wp_logo_id, 'full' ) : false;
			$bndc_wp_logo_url = $bndc_wp_logo_src ? $bndc_wp_logo_src[0] : '';

			$bndc_light_id  = (int) get_option( 'bndc_logo_light', 0 );
			$bndc_dark_id   = (int) get_option( 'bndc_logo_dark', 0 );
			$bndc_mobile_id = (int) get_option( 'bndc_logo_mobile', 0 );

			// The Elvis operator (?:) here also covers a stale attachment id
			// (e.g. the chosen image was deleted from the media library):
			// wp_get_attachment_image_url() then returns false/'', so it falls
			// through to the next step in the chain instead of rendering blank.
			$bndc_light_url  = ( $bndc_light_id ? (string) wp_get_attachment_image_url( $bndc_light_id, 'full' ) : '' ) ?: $bndc_wp_logo_url;
			$bndc_dark_url   = ( $bndc_dark_id ? (string) wp_get_attachment_image_url( $bndc_dark_id, 'full' ) : '' ) ?: $bndc_light_url;
			$bndc_mobile_url = $bndc_mobile_id ? (string) wp_get_attachment_image_url( $bndc_mobile_id, 'full' ) : '';

			// A dedicated mobile logo only needs to hide the desktop slot(s) below
			// — when none is configured, the light/dark slot(s) just keep showing
			// at every width, exactly like before this feature existed.
			$bndc_hide_mobile_class = $bndc_mobile_url ? ' bc-dash-brand__v-hide-mobile' : '';

			/**
			 * Print one light/dark "slot": an <img> if a URL resolved for it,
			 * otherwise the site title text — both wearing the same visibility
			 * class so the light/dark CSS toggle applies uniformly either way.
			 */
			$bndc_print_brand_slot = static function ( string $url, string $variant_class ) use ( $bndc_site_name, $bndc_hide_mobile_class ) {
				$class = trim( $variant_class . $bndc_hide_mobile_class );
				if ( $url ) {
					printf(
						'<img class="bc-dash-brand__logo %s" src="%s" alt="%s">',
						esc_attr( $class ),
						esc_url( $url ),
						esc_attr( $bndc_site_name )
					);
				} else {
					printf(
						'<span class="bc-dash-brand__name %s">%s</span>',
						esc_attr( $class ),
						esc_html( $bndc_site_name )
					);
				}
			};
			?>
			<?php if ( $bndc_mobile_url ) : ?>
				<img class="bc-dash-brand__logo bc-dash-brand__logo--mobile" src="<?php echo esc_url( $bndc_mobile_url ); ?>" alt="<?php echo esc_attr( $bndc_site_name ); ?>">
			<?php endif; ?>

			<?php if ( $bndc_light_url === $bndc_dark_url ) : ?>
				<?php $bndc_print_brand_slot( $bndc_light_url, '' ); ?>
			<?php else : ?>
				<?php $bndc_print_brand_slot( $bndc_light_url, 'bc-dash-brand__v-light' ); ?>
				<?php $bndc_print_brand_slot( $bndc_dark_url, 'bc-dash-brand__v-dark' ); ?>
			<?php endif; ?>
		</a>

		<?php
		$bndc_action     = explode( '?', $bndc_base )[0];
		$bndc_base_query = [];
		$bndc_base_parts = wp_parse_url( $bndc_base );
		if ( ! empty( $bndc_base_parts['query'] ) ) {
			parse_str( $bndc_base_parts['query'], $bndc_base_query );
		}
		?>
		<form class="bc-dash-search" role="search" method="get" action="<?php echo esc_url( $bndc_action ); ?>">
			<?php bndc_icon( 'search', 'bc-dash-search__icon', 18 ); ?>
			<?php foreach ( $bndc_base_query as $bndc_qk => $bndc_qv ) : ?>
				<?php if ( 'q' === $bndc_qk || 'section' === $bndc_qk ) { continue; } ?>
				<input type="hidden" name="<?php echo esc_attr( $bndc_qk ); ?>" value="<?php echo esc_attr( is_scalar( $bndc_qv ) ? (string) $bndc_qv : '' ); ?>">
			<?php endforeach; ?>
			<input type="hidden" name="section" value="search">
			<input type="search" name="q" class="bc-dash-search__input"
				placeholder="<?php esc_attr_e( 'Search posts and people…', 'bandhan-community' ); ?>"
				aria-label="<?php esc_attr_e( 'Search', 'bandhan-community' ); ?>">
		</form>
		</div><!-- /.bc-dash-topbar__left -->

		<!-- Centre primary navigation — perfectly centred in the bar via the
		     3-column grid layout. Driven by the same sections as the sidebar, so
		     active state and ?section routing stay in sync automatically. -->
		<nav class="bc-dash-centernav" aria-label="<?php esc_attr_e( 'Primary navigation', 'bandhan-community' ); ?>">
			<?php
			// Items come from Settings → Menus. With nothing saved this is exactly
			// the three links this loop used to hardcode.
			foreach ( NavMenu::items( 'header', $bndc_sections ) as $bndc_item ) :
				$bndc_is_custom = ! empty( $bndc_item['custom'] );
				$bndc_href      = $bndc_is_custom ? $bndc_item['url'] : Dashboard::url( $bndc_item['key'], $bndc_base );
				$bndc_nav_active    = $bndc_is_custom ? NavMenu::is_current( $bndc_href ) : $bndc_item['key'] === $bndc_current;
				?>
				<a class="bc-dash-centernav__link <?php echo $bndc_nav_active ? 'is-active' : ''; ?>"
					href="<?php echo esc_url( $bndc_href ); ?>"
					<?php echo $bndc_nav_active ? 'aria-current="page"' : ''; ?>
					<?php echo ! empty( $bndc_item['new_tab'] ) ? 'target="_blank" rel="noopener noreferrer"' : ''; ?>>
					<span class="bc-dash-centernav__icon"><?php bndc_icon( $bndc_item['icon'], '', 18 ); ?></span>
					<span class="bc-dash-centernav__label"><?php echo esc_html( $bndc_item['label'] ); ?></span>
				</a>
			<?php endforeach; ?>
		</nav>

		<div class="bc-dash-topbar__right">
			<!-- Theme toggle mounts here (theme-toggle.js); falls back to floating.
			     On narrow screens theme-toggle.js relocates the same button into
			     the user menu's "Appearance" row instead (data-bc-theme-slot="menu")
			     to save header space. -->
			<div class="bc-dash-theme" data-bc-theme-slot="topbar"></div>

			<?php if ( $bndc_logged ) : ?>
				<?php
				$bndc_messages_url      = Dashboard::url( 'messages', $bndc_base );
				$bndc_notifications_url = Dashboard::url( 'notifications', $bndc_base );
				?>

				<!-- Messages dropdown -->
				<div class="bc-dash-menupop" x-data="bndcMessagesMenu()" x-init="init()" @keydown.escape.window="open = false">
					<button type="button" class="bc-dash-iconbtn" @click="toggle()" :aria-expanded="open ? 'true' : 'false'" aria-label="<?php esc_attr_e( 'Messages', 'bandhan-community' ); ?>">
						<?php bndc_icon( 'mail', '', 20 ); ?>
						<span class="bc-dash-badge" x-show="count > 0" x-text="count > 99 ? '99+' : count" x-cloak></span>
					</button>

					<div class="bc-dash-pop" x-show="open" x-transition @click.outside="open = false" role="dialog" aria-label="<?php esc_attr_e( 'Messages', 'bandhan-community' ); ?>" x-cloak>
						<div class="bc-dash-pop__head">
							<span class="bc-dash-pop__title"><?php esc_html_e( 'Messages', 'bandhan-community' ); ?></span>
							<button type="button" class="bc-dash-pop__action" x-show="count > 0" @click="markAllRead()"><?php esc_html_e( 'Mark all read', 'bandhan-community' ); ?></button>
						</div>
						<div class="bc-dash-pop__list">
							<template x-if="loading">
								<div class="bc-dash-pop__empty"><?php esc_html_e( 'Loading…', 'bandhan-community' ); ?></div>
							</template>
							<template x-for="conv in items" :key="conv.id">
								<button type="button" class="bc-dash-pop__item" :class="{ 'is-unread': isUnread(conv) }" @click="markRead(conv)">
									<img class="bc-dash-pop__avatar" :src="conv.other_avatar" alt="" loading="lazy">
									<span class="bc-dash-pop__body">
										<span class="bc-dash-pop__name bc-dash-pop__name--1" x-text="conv.title"></span>
										<span class="bc-dash-pop__preview" x-text="conv.last_message"></span>
									</span>
									<span class="bc-dash-pop__aside">
										<span class="bc-dash-pop__meta" x-text="timeAgo(conv.last_activity_at)"></span>
										<span class="bc-dash-pop__dot" x-show="isUnread(conv)"
										data-tip="<?php esc_attr_e( 'Mark as read', 'bandhan-community' ); ?>"
										aria-label="<?php esc_attr_e( 'Unread message', 'bandhan-community' ); ?>" role="img"></span>
									</span>
								</button>
							</template>
							<template x-if="!loading && items.length === 0">
								<div class="bc-dash-pop__empty"><?php esc_html_e( 'No messages yet.', 'bandhan-community' ); ?></div>
							</template>
						</div>
						<div class="bc-dash-pop__foot">
							<a href="<?php echo esc_url( $bndc_messages_url ); ?>"><?php esc_html_e( 'View all messages', 'bandhan-community' ); ?></a>
						</div>
					</div>
				</div>

				<!-- Notifications dropdown -->
				<div class="bc-dash-menupop" x-data="bndcNotificationsMenu()" x-init="init()" @keydown.escape.window="open = false">
					<button type="button" class="bc-dash-iconbtn" @click="toggle()" :aria-expanded="open ? 'true' : 'false'" aria-label="<?php esc_attr_e( 'Notifications', 'bandhan-community' ); ?>">
						<?php bndc_icon( 'bell', '', 20 ); ?>
						<span class="bc-dash-badge" x-show="count > 0" x-text="count > 99 ? '99+' : count" x-cloak></span>
					</button>

					<div class="bc-dash-pop" x-show="open" x-transition @click.outside="open = false" role="dialog" aria-label="<?php esc_attr_e( 'Notifications', 'bandhan-community' ); ?>" x-cloak>
						<div class="bc-dash-pop__head">
							<span class="bc-dash-pop__title"><?php esc_html_e( 'Notifications', 'bandhan-community' ); ?></span>
							<button type="button" class="bc-dash-pop__action" x-show="count > 0" @click="markAllRead()"><?php esc_html_e( 'Mark all read', 'bandhan-community' ); ?></button>
						</div>
						<div class="bc-dash-pop__list">
							<template x-if="loading">
								<div class="bc-dash-pop__empty"><?php esc_html_e( 'Loading…', 'bandhan-community' ); ?></div>
							</template>
							<template x-for="notif in items" :key="notif.id">
								<button type="button" class="bc-dash-pop__item" :class="{ 'is-unread': isUnread(notif) }" @click="markRead(notif)">
									<span class="bc-dash-pop__avatar-wrap">
										<img class="bc-dash-pop__avatar" :src="notif.actor_avatar" alt="" loading="lazy" x-show="notif.actor_avatar">
										<span class="bc-dash-pop__avatar bc-dash-pop__avatar--fallback" x-show="! notif.actor_avatar" aria-hidden="true">
											<svg width="18" height="18" aria-hidden="true"><use href="#bc-icon-bell"></use></svg>
										</span>
										<span class="bc-dash-pop__type" aria-hidden="true">
											<svg width="11" height="11" aria-hidden="true"><use :href="'#bc-icon-' + ({ activity_liked: 'heart', comment_added: 'comment', friend_request: 'user', friend_accepted: 'users', group_new_member: 'users', group_invite: 'users', group_deleted: 'trash', group_removed: 'trash', post_removed: 'flag', new_message: 'mail' }[notif.type] || 'bell')"></use></svg>
										</span>
									</span>
									<span class="bc-dash-pop__body">
										<span class="bc-dash-pop__name" x-text="notif.message"></span>
										<span class="bc-dash-pop__meta" x-text="timeAgo(notif.created_at)"></span>
									</span>
									<span class="bc-dash-pop__dot" x-show="isUnread(notif)"
									data-tip="<?php esc_attr_e( 'Mark as read', 'bandhan-community' ); ?>"
									aria-label="<?php esc_attr_e( 'Unread notification', 'bandhan-community' ); ?>" role="img"></span>
								</button>
							</template>
							<template x-if="!loading && items.length === 0">
								<div class="bc-dash-pop__empty"><?php esc_html_e( 'No notifications yet.', 'bandhan-community' ); ?></div>
							</template>
						</div>
						<div class="bc-dash-pop__foot">
							<a href="<?php echo esc_url( $bndc_notifications_url ); ?>"><?php esc_html_e( 'View all notifications', 'bandhan-community' ); ?></a>
						</div>
					</div>
				</div>

				<div class="bc-dash-menupop bc-dash-usermenu" x-data="{ open: false }" @keydown.escape.window="open = false">
					<button type="button" class="bc-dash-user" @click="open = ! open" :aria-expanded="open ? 'true' : 'false'" aria-haspopup="true">
						<?php echo get_avatar( $bndc_user->ID, 36, '', '', [ 'class' => 'bc-avatar' ] ); ?>
						<span class="bc-dash-user__name"><?php echo esc_html( $bndc_user->display_name ); ?></span>
					</button>

					<div class="bc-dash-pop bc-dash-pop--right bc-dash-pop--menu" x-show="open" x-transition @click.outside="open = false" role="menu" x-cloak>
						<a class="bc-dash-pop__link" role="menuitem" href="<?php echo esc_url( $bndc_member_url( $bndc_user ) ); ?>">
							<?php bndc_icon( 'user', '', 16 ); ?> <span><?php esc_html_e( 'My profile', 'bandhan-community' ); ?></span>
						</a>
						<a class="bc-dash-pop__link" role="menuitem" href="<?php echo esc_url( Dashboard::url( 'settings', $bndc_base ) ); ?>">
							<?php bndc_icon( 'settings', '', 16 ); ?> <span><?php esc_html_e( 'Settings', 'bandhan-community' ); ?></span>
						</a>
						<?php if ( get_option( 'bndc_show_theme_toggle', true ) ) : ?>
						<!-- Mobile-only: the header theme toggle relocates here (theme-toggle.js)
						     below (max-width: 540px) to save top-bar space. Hidden on desktop.
						     Whole row is skipped when Settings → Appearance → Theme switcher is off. -->
						<div class="bc-dash-pop__link bc-dash-pop__link--theme" role="menuitem">
							<span class="bc-dash-theme bc-dash-theme--menu" data-bc-theme-slot="menu"></span>
							<span><?php esc_html_e( 'Appearance', 'bandhan-community' ); ?></span>
						</div>
						<?php endif; ?>
						<?php if ( current_user_can( 'read' ) ) : ?>
						<a class="bc-dash-pop__link" role="menuitem" href="<?php echo esc_url( admin_url( 'profile.php' ) ); ?>">
							<?php bndc_icon( 'pencil', '', 16 ); ?> <span><?php esc_html_e( 'Account', 'bandhan-community' ); ?></span>
						</a>
						<?php endif; ?>
						<div class="bc-dash-pop__divider" role="separator"></div>
						<a class="bc-dash-pop__link bc-dash-pop__link--danger" role="menuitem" href="<?php echo esc_url( wp_logout_url( $bndc_base ) ); ?>">
							<?php bndc_icon( 'logout', '', 16 ); ?> <span><?php esc_html_e( 'Log out', 'bandhan-community' ); ?></span>
						</a>
					</div>
				</div>
			<?php else : ?>
				<a class="bc-btn bc-btn--primary bc-btn--sm" data-bc-auth="login" href="<?php echo esc_url( wp_login_url( Dashboard::url( $bndc_current, $bndc_base ) ) ); ?>">
					<?php esc_html_e( 'Log in', 'bandhan-community' ); ?>
				</a>
			<?php endif; ?>
		</div>
	</header>

	<!-- ===================== Body ===================== -->
	<div class="bc-dash-body">

		<!-- Left column -->
		<aside class="bc-dash-left" :class="{ 'is-open': navOpen }">
			<div class="bc-dash-sticky">
			<div class="bc-dash-card bc-dash-card--pad">
				<form class="bc-dash-minisearch" role="search" method="get" action="<?php echo esc_url( $bndc_action ); ?>">
					<?php bndc_icon( 'search', 'bc-dash-minisearch__icon', 16 ); ?>
					<input type="hidden" name="section" value="members">
					<input type="search" name="q" placeholder="<?php esc_attr_e( 'Search people or group', 'bandhan-community' ); ?>" aria-label="<?php esc_attr_e( 'Search people or group', 'bandhan-community' ); ?>">
				</form>

				<p class="bc-dash-eyebrow"><?php esc_html_e( 'Menu', 'bandhan-community' ); ?></p>
				<nav class="bc-dash-menu" aria-label="<?php esc_attr_e( 'Community navigation', 'bandhan-community' ); ?>">
					<?php
					foreach ( NavMenu::items( 'sidebar', $bndc_sections ) as $bndc_item ) :
						$bndc_is_custom = ! empty( $bndc_item['custom'] );
						$bndc_href      = $bndc_is_custom ? $bndc_item['url'] : Dashboard::url( $bndc_item['key'], $bndc_base );
						$bndc_nav_active    = $bndc_is_custom ? NavMenu::is_current( $bndc_href ) : $bndc_item['key'] === $bndc_current;
						?>
						<a class="bc-dash-menu__item <?php echo $bndc_nav_active ? 'is-active' : ''; ?>"
							href="<?php echo esc_url( $bndc_href ); ?>"
							<?php echo $bndc_nav_active ? 'aria-current="page"' : ''; ?>
							<?php echo ! empty( $bndc_item['new_tab'] ) ? 'target="_blank" rel="noopener noreferrer"' : ''; ?>>
							<span class="bc-dash-menu__icon"><?php bndc_icon( $bndc_item['icon'], '', 18 ); ?></span>
							<span class="bc-dash-menu__label"><?php echo esc_html( $bndc_item['label'] ); ?></span>
						</a>
					<?php endforeach; ?>
					<?php do_action( 'bndc_dashboard_nav_after', $bndc_current ); ?>
				</nav>

				<?php if ( ! empty( $bndc_recent_members ) ) : ?>
					<div class="bc-dash-members" x-data="bndcSidebarMembers()" x-init="init()" style="margin-top:16px">
						<p class="bc-dash-eyebrow"><?php esc_html_e( 'Members', 'bandhan-community' ); ?></p>

						<!-- Filter chips -->
						<div class="bc-dash-members__filters" role="tablist" aria-label="<?php esc_attr_e( 'Filter members', 'bandhan-community' ); ?>">
							<template x-for="f in filters" :key="f.key">
								<button type="button" class="bc-dash-members__filter" role="tab"
									:class="{ 'is-active': active === f.key }"
									:aria-selected="active === f.key"
									x-on:click="setFilter(f.key)" x-text="f.label"></button>
							</template>
						</div>

						<div class="bc-dash-people">
							<!-- NOTE: visibility is toggled with the .bc-hide CLASS (not x-show /
							     inline display), because this site's HTML optimiser rewrites
							     inline `display:none` into a comment, which breaks x-show. -->

							<!-- Server-rendered fallback (shown only before the first load completes). -->
							<div :class="{ 'bc-hide': attempted }">
								<?php foreach ( array_slice( $bndc_recent_members, 0, 6 ) as $bndc_m ) : ?>
									<a class="bc-dash-person" href="<?php echo esc_url( $bndc_member_url( $bndc_m ) ); ?>">
										<?php echo get_avatar( $bndc_m->ID, 36, '', '', [ 'class' => 'bc-avatar' ] ); ?>
										<span class="bc-dash-person__name"><?php echo esc_html( $bndc_m->display_name ); ?></span>
										<?php if ( bndc_is_user_online( (int) $bndc_m->ID ) ) : ?>
											<span class="bc-dash-person__dot" aria-hidden="true" title="<?php esc_attr_e( 'Online', 'bandhan-community' ); ?>"></span>
										<?php endif; ?>
									</a>
								<?php endforeach; ?>
							</div>

							<!-- Filtered list (shown after the first load, success or not). -->
							<div :class="{ 'bc-hide': ! attempted, 'bc-dash-members--loading': loading }">
								<template x-for="m in members" :key="m.user_id">
									<a class="bc-dash-person" :href="'/members/' + m.username + '/'">
										<img :src="m.avatar_url" :alt="m.name" class="bc-avatar" width="36" height="36" loading="lazy">
										<span class="bc-dash-person__name" x-text="m.name"></span>
									<?php bndc_verified_badge_alpine( 'm.is_verified', 13 ); ?>
										<span class="bc-dash-person__dot" :class="{ 'bc-hide': ! m.is_online }" aria-hidden="true" title="<?php esc_attr_e( 'Online', 'bandhan-community' ); ?>"></span>
									</a>
								</template>
							</div>
						</div>
					</div>
				<?php endif; ?>
			</div>
			</div>

		</aside>

		<div class="bc-dash-backdrop" x-show="navOpen" @click="navOpen = false" x-cloak></div>

		<!-- Center column -->
		<main class="bc-dash-center" id="bc-dash-content">
			<?php
			if ( '' !== $bndc_center_template ) {
				// Render an explicit inner template (e.g. a member profile or a
				// single group) supplied by the standalone document.
				bndc_get_template( $bndc_center_template );
			} else {
				$bndc_shortcode = $bndc_active['shortcode'] ?? 'bndc_feed';

				/**
				 * Filter the shortcode rendered for the current dashboard section.
				 *
				 * @since 1.1.0
				 * @param string $shortcode The shortcode tag.
				 * @param string $section   Current section key.
				 */
				$bndc_shortcode = apply_filters( 'bndc_dashboard_section_shortcode', $bndc_shortcode, $bndc_current );

				if ( Dashboard::SHORTCODE === $bndc_shortcode ) {
					$bndc_shortcode = 'bndc_feed';
				}

				echo do_shortcode( '[' . $bndc_shortcode . ']' );
			}
			?>
		</main>

		<!-- Right column -->
		<aside class="bc-dash-right">
			<div class="bc-dash-sticky">
			<?php
			/**
			 * Fires before anything else in the right column - above the
			 * welcome banner and the profile card. Separate from
			 * bndc_dashboard_widgets (which fires after the hardcoded
			 * "People you may know" / "Topics you follow" cards) so a
			 * widget can opt into true top-of-column placement, e.g. the
			 * Pro Advertising module's "Top" sidebar position.
			 *
			 * @param string $bndc_current Current dashboard section key.
			 */
			do_action( 'bndc_dashboard_widgets_top', $bndc_current );
			?>
			<?php
			// Banner text: admin setting (Settings → Appearance) wins; empty
			// setting falls back to the default. The "Welcome banner" toggle
			// hides it entirely. The bndc_dashboard_banner filter still runs
			// last, so existing filter-based customisations keep working.
			$bndc_banner_text = trim( (string) get_option( 'bndc_dashboard_banner_text', '' ) );
			if ( '' === $bndc_banner_text ) {
				$bndc_banner_text = sprintf(
					/* translators: %s: site name */
					__( 'Welcome to the %s community', 'bandhan-community' ),
					get_bloginfo( 'name' )
				);
			}
			if ( ! (bool) get_option( 'bndc_dashboard_banner_enabled', true ) ) {
				$bndc_banner_text = '';
			}
			$bndc_banner = (string) apply_filters( 'bndc_dashboard_banner', $bndc_banner_text );
			if ( '' !== $bndc_banner ) :
				?>
				<div class="bc-dash-banner"><?php echo esc_html( $bndc_banner ); ?></div>
			<?php endif; ?>

			<!-- Profile card -->
			<?php
			// Same generated colour this member gets in the directory and on
			// their own profile, so the sidebar card is not the one place still
			// showing the shared gradient. Logged-out visitors keep the
			// gradient, since there is no member to generate a colour from.
			$bndc_dash_cover = $bndc_logged
				? sprintf( ' style="--bc-member-cover:%s"', esc_attr( bndc_member_color( (string) $bndc_user->display_name ) ) )
				: '';
			?>
			<div class="bc-dash-card bc-dash-profile"<?php echo $bndc_dash_cover; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- built above from esc_attr(). ?>>
				<div class="bc-dash-profile__cover"></div>
				<div class="bc-dash-profile__avatar">
					<?php echo $bndc_logged ? get_avatar( $bndc_user->ID, 72, '', '', [ 'class' => 'bc-avatar' ] ) : get_avatar( 0, 72, '', '', [ 'class' => 'bc-avatar' ] ); ?>
				</div>
				<div class="bc-dash-profile__body">
					<?php if ( $bndc_logged ) : ?>
						<h3 class="bc-dash-profile__name">
							<a href="<?php echo esc_url( $bndc_member_url( $bndc_user ) ); ?>" style="color:inherit;text-decoration:none"><?php echo esc_html( $bndc_user->display_name ); ?></a>
						</h3>
						<p class="bc-dash-profile__handle">
							<a href="<?php echo esc_url( $bndc_member_url( $bndc_user ) ); ?>" style="color:inherit;text-decoration:none">@<?php echo esc_html( $bndc_user->user_login ); ?></a>
						</p>
						<div class="bc-dash-stats">
							<div class="bc-dash-stat"><span class="bc-dash-stat__n"><?php echo esc_html( number_format_i18n( (int) ( $bndc_stats['posts'] ?? 0 ) ) ); ?></span><span class="bc-dash-stat__l"><?php esc_html_e( 'Posts', 'bandhan-community' ); ?></span></div>
							<div class="bc-dash-stat"><span class="bc-dash-stat__n"><?php echo esc_html( number_format_i18n( (int) ( $bndc_stats['followers'] ?? 0 ) ) ); ?></span><span class="bc-dash-stat__l"><?php esc_html_e( 'Followers', 'bandhan-community' ); ?></span></div>
							<div class="bc-dash-stat"><span class="bc-dash-stat__n"><?php echo esc_html( number_format_i18n( (int) ( $bndc_stats['following'] ?? 0 ) ) ); ?></span><span class="bc-dash-stat__l"><?php esc_html_e( 'Following', 'bandhan-community' ); ?></span></div>
						</div>
						<a class="bc-btn bc-btn--primary bc-dash-profile__cta" href="<?php echo esc_url( Dashboard::url( 'feed', $bndc_base ) ); ?>">
							<?php bndc_icon( 'pencil', '', 16 ); ?>
							<?php esc_html_e( 'Create Post', 'bandhan-community' ); ?>
						</a>
					<?php else : ?>
						<h3 class="bc-dash-profile__name"><?php esc_html_e( 'Join the community', 'bandhan-community' ); ?></h3>
						<p class="bc-dash-profile__handle"><?php esc_html_e( 'Log in to post and connect.', 'bandhan-community' ); ?></p>
						<a class="bc-btn bc-btn--primary bc-dash-profile__cta" data-bc-auth="login" href="<?php echo esc_url( wp_login_url( $bndc_base ) ); ?>">
							<?php esc_html_e( 'Log in', 'bandhan-community' ); ?>
						</a>
					<?php endif; ?>
				</div>
			</div>

			<!-- Recommendations -->
			<?php if ( ! empty( $bndc_recent_members ) ) : ?>
				<div class="bc-dash-card bc-dash-card--pad">
					<p class="bc-dash-eyebrow"><?php esc_html_e( 'People you may know', 'bandhan-community' ); ?></p>
					<div class="bc-dash-reco">
						<?php foreach ( array_slice( $bndc_recent_members, 0, 4 ) as $bndc_r ) : ?>
							<div class="bc-dash-reco__row">
								<a class="bc-dash-reco__user" href="<?php echo esc_url( $bndc_member_url( $bndc_r ) ); ?>">
									<?php echo get_avatar( $bndc_r->ID, 40, '', '', [ 'class' => 'bc-avatar' ] ); ?>
									<span class="bc-dash-reco__meta">
										<span class="bc-dash-reco__name"><?php echo esc_html( $bndc_r->display_name ); ?><?php bndc_verified_badge( (int) $bndc_r->ID, 13 ); ?></span>
										<span class="bc-dash-reco__sub"><?php esc_html_e( 'Suggested member', 'bandhan-community' ); ?></span>
									</span>
								</a>
								<a class="bc-dash-reco__add" href="<?php echo esc_url( $bndc_member_url( $bndc_r ) ); ?>" aria-label="<?php esc_attr_e( 'View profile', 'bandhan-community' ); ?>">
									<?php bndc_icon( 'plus', '', 16 ); ?>
								</a>
							</div>
						<?php endforeach; ?>
					</div>
				</div>
			<?php endif; ?>

			<!-- Topics -->
			<?php if ( ! empty( $bndc_topics ) ) : ?>
				<div class="bc-dash-card bc-dash-card--pad">
					<p class="bc-dash-eyebrow"><?php esc_html_e( 'Topics you follow', 'bandhan-community' ); ?></p>
					<div class="bc-dash-tags">
						<?php foreach ( $bndc_topics as $bndc_topic ) : ?>
							<span class="bc-dash-tag"><?php echo esc_html( is_scalar( $bndc_topic ) ? (string) $bndc_topic : '' ); ?></span>
						<?php endforeach; ?>
					</div>
				</div>
			<?php endif; ?>

			<?php do_action( 'bndc_dashboard_widgets', $bndc_current ); ?>
			</div>
		</aside>
	</div>

	<?php do_action( 'bndc_dashboard_after', $bndc_current ); ?>
</div>

<?php bndc_inline_start(); ?>
function bndcSidebarMembers() {
	return {
		restUrl: '<?php echo esc_js( rest_url( BNDC_REST_NS ) ); ?>',
		nonce:   '<?php echo esc_js( wp_create_nonce( 'wp_rest' ) ); ?>',
		active:  'newest',
		ready:   false,
		attempted: false,
		loading: false,
		members: [],
		filters: [
			{ key: 'newest', label: '<?php echo esc_js( __( 'New', 'bandhan-community' ) ); ?>' },
			{ key: 'online', label: '<?php echo esc_js( __( 'Active', 'bandhan-community' ) ); ?>' },
			{ key: 'active', label: '<?php echo esc_js( __( 'Popular', 'bandhan-community' ) ); ?>' },
		],
		init() { this.load(); },
		setFilter( key ) { if ( key === this.active ) return; this.active = key; this.load(); },
		async load() {
			this.loading = true;
			try {
				const r = await fetch( bndcRest( this.restUrl, `/search/members`, `orderby=${this.active}&per_page=6` ), { headers: { 'X-WP-Nonce': this.nonce } } );
				const j = await r.json();
				if ( j.success ) { this.members = j.data || []; this.ready = true; }
				else { this.members = []; }
			} catch ( e ) { this.members = []; } finally { this.loading = false; this.attempted = true; }
		},
	};
}
<?php bndc_inline_end( 'script' ); ?>
<?php bndc_inline_start(); ?>
/**
 * Smart sticky sidebars: each column's content follows the page scroll and
 * pins at the top (scrolling up) or bottom (scrolling down), so tall sidebars —
 * including the last widget (upcoming events) — stay reachable without going to
 * the bottom of the whole page. Uses position:sticky with a dynamic top offset
 * (jump-free). Disabled below the desktop breakpoint (left becomes a drawer).
 */
( function () {
	var GAP       = 16;   // breathing room from the viewport edges
	var TOPBAR    = 66;   // sticky top bar height
	var MIN_WIDTH = 861;  // matches the CSS desktop breakpoint

	function makeSmart( el ) {
		var applied = NaN;
		var lastScroll = window.pageYOffset;

		function onScroll() {
			if ( window.innerWidth < MIN_WIDTH ) {
				if ( ! isNaN( applied ) ) { el.style.top = ''; applied = NaN; }
				return;
			}

			var topGap = TOPBAR + GAP;
			var vh     = window.innerHeight;
			var h      = el.offsetHeight;
			var sc     = window.pageYOffset;
			var delta  = sc - lastScroll;
			lastScroll = sc;

			// Fits within the viewport → pin to the top.
			if ( h <= vh - topGap - GAP ) {
				if ( applied !== topGap ) { el.style.top = topGap + 'px'; applied = topGap; }
				return;
			}

			// Taller than the viewport → follow the scroll direction so both the
			// top and the bottom (last widget) can be reached.
			var min  = vh - h - GAP;   // most negative → bottom pinned
			var max  = topGap;         // top pinned
			var next = isNaN( applied ) ? max : applied - delta;
			if ( next > max ) next = max;
			if ( next < min ) next = min;
			if ( next !== applied ) { el.style.top = next + 'px'; applied = next; }
		}

		window.addEventListener( 'scroll', onScroll, { passive: true } );
		window.addEventListener( 'resize', onScroll );
		onScroll();
	}

	function init() {
		document.querySelectorAll( '.bc-dash-sticky' ).forEach( makeSmart );
	}

	if ( document.readyState !== 'loading' ) init();
	else document.addEventListener( 'DOMContentLoaded', init );
} )();
<?php bndc_inline_end( 'script' ); ?>