<?php
/**
 * Template: Member Settings
 *
 * Self-service preferences for the logged-in user (notifications + privacy).
 * Backed by the /me/settings REST endpoints.
 *
 * Override: {theme}/bandhan-community/settings/settings.php
 *
 * @package Bandhan Community
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! is_user_logged_in() ) {
	echo '<div class="bc-notice bc-notice--info">'
		. '<span class="bc-notice__icon" aria-hidden="true">' . bndc_icon_html( 'info', '', 18 ) . '</span>' // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- trusted inline SVG markup.
		. '<span class="bc-notice__text">' . esc_html__( 'Please log in to manage your settings.', 'bandhan-community' ) . '</span>'
		. '</div>';
	return;
}

$bndc_rest_url = esc_url( rest_url( BNDC_REST_NS ) );
$bndc_nonce    = wp_create_nonce( 'wp_rest' );
?>
<div class="bc-wrap bc-settings-app"
	x-data="bndcMemberSettings()"
	x-init="init()"
	data-rest="<?php echo $bndc_rest_url; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>"
	data-nonce="<?php echo esc_attr( $bndc_nonce ); ?>">

	<div class="bc-settings-app__header">
		<h2 class="bc-settings-app__title"><?php esc_html_e( 'Settings', 'bandhan-community' ); ?></h2>
		<p class="bc-settings-app__subtitle"><?php esc_html_e( 'Manage your notifications and privacy.', 'bandhan-community' ); ?></p>
	</div>

	<template x-if="loading">
		<div class="bc-empty-state">
			<div class="bc-empty-state__icon" aria-hidden="true"><?php bndc_icon( 'settings', '', 32 ); ?></div>
			<h3><?php esc_html_e( 'Loading…', 'bandhan-community' ); ?></h3>
		</div>
	</template>

	<div x-show="! loading" x-cloak>
		<!-- Notifications -->
		<div class="bc-card bc-settings-card">
			<h3 class="bc-settings-card__title"><?php bndc_icon( 'bell', '', 16 ); ?> <?php esc_html_e( 'Notifications', 'bandhan-community' ); ?></h3>

			<label class="bc-setting-row">
				<span class="bc-setting-row__main">
					<span class="bc-setting-row__label"><?php esc_html_e( 'Email notifications', 'bandhan-community' ); ?></span>
					<span class="bc-setting-row__hint"><?php esc_html_e( 'Receive emails for community activity.', 'bandhan-community' ); ?></span>
				</span>
				<input type="checkbox" class="bc-switch" x-model="form.email_notifications">
			</label>

			<div class="bc-setting-group" :class="{ 'bc-setting-group--off': ! form.email_notifications }">
				<label class="bc-setting-row">
					<span class="bc-setting-row__label"><?php esc_html_e( 'Friend requests & accepts', 'bandhan-community' ); ?></span>
					<input type="checkbox" class="bc-switch" x-model="form.notify_friends">
				</label>
				<label class="bc-setting-row">
					<span class="bc-setting-row__label"><?php esc_html_e( 'Comments on my posts', 'bandhan-community' ); ?></span>
					<input type="checkbox" class="bc-switch" x-model="form.notify_comments">
				</label>
				<label class="bc-setting-row">
					<span class="bc-setting-row__label"><?php esc_html_e( 'Reactions on my posts', 'bandhan-community' ); ?></span>
					<input type="checkbox" class="bc-switch" x-model="form.notify_reactions">
				</label>
				<label class="bc-setting-row">
					<span class="bc-setting-row__label"><?php esc_html_e( 'Group invites & activity', 'bandhan-community' ); ?></span>
					<input type="checkbox" class="bc-switch" x-model="form.notify_groups">
				</label>
				<label class="bc-setting-row">
					<span class="bc-setting-row__label"><?php esc_html_e( 'Direct messages', 'bandhan-community' ); ?></span>
					<input type="checkbox" class="bc-switch" x-model="form.notify_messages">
				</label>
			</div>

			<?php
			// Sound toggle — only shown when the admin enabled sounds site-wide AND
			// allows members to control it themselves.
			$bndc_sound_on      = (bool) get_option( 'bndc_notification_sound', true );
			$bndc_sound_control = (bool) get_option( 'bndc_sound_member_control', true );
			if ( $bndc_sound_on && $bndc_sound_control ) :
			?>
			<label class="bc-setting-row" style="margin-top:8px">
				<span class="bc-setting-row__main">
					<span class="bc-setting-row__label"><?php esc_html_e( 'Notification sound', 'bandhan-community' ); ?></span>
					<span class="bc-setting-row__hint"><?php esc_html_e( 'Play a sound when a new notification or message arrives.', 'bandhan-community' ); ?></span>
				</span>
				<input type="checkbox" class="bc-switch" x-model="form.notification_sound">
			</label>
			<?php endif; ?>

			<?php
			/**
			 * Fires inside the Notifications card, after the built-in toggles.
			 * Used by the Pro Push Notifications module to render its own
			 * self-contained preferences panel (own markup, own REST calls) —
			 * a no-op when Pro / Push Notifications is inactive.
			 *
			 * @since 1.11.0
			 */
			do_action( 'bndc_settings_notifications_extra' );
			?>
		</div>

		<!-- Privacy -->
		<div class="bc-card bc-settings-card">
			<h3 class="bc-settings-card__title"><?php bndc_icon( 'lock', '', 16 ); ?> <?php esc_html_e( 'Privacy', 'bandhan-community' ); ?></h3>

			<div class="bc-setting-row">
				<span class="bc-setting-row__main">
					<span class="bc-setting-row__label"><?php esc_html_e( 'Default post visibility', 'bandhan-community' ); ?></span>
					<span class="bc-setting-row__hint"><?php esc_html_e( 'Who can see new posts you create.', 'bandhan-community' ); ?></span>
				</span>
				<select class="bc-select" x-model="form.default_privacy">
					<option value="public"><?php esc_html_e( 'Public', 'bandhan-community' ); ?></option>
					<option value="friends"><?php esc_html_e( 'Friends only', 'bandhan-community' ); ?></option>
					<option value="private"><?php esc_html_e( 'Only me', 'bandhan-community' ); ?></option>
				</select>
			</div>

			<div class="bc-setting-row">
				<span class="bc-setting-row__main">
					<span class="bc-setting-row__label"><?php esc_html_e( 'Profile visibility', 'bandhan-community' ); ?></span>
					<span class="bc-setting-row__hint"><?php esc_html_e( 'Who can view your profile.', 'bandhan-community' ); ?></span>
				</span>
				<select class="bc-select" x-model="form.profile_visibility">
					<option value="everyone"><?php esc_html_e( 'Everyone', 'bandhan-community' ); ?></option>
					<option value="members"><?php esc_html_e( 'Logged-in members', 'bandhan-community' ); ?></option>
					<option value="friends"><?php esc_html_e( 'Friends only', 'bandhan-community' ); ?></option>
				</select>
			</div>

			<div class="bc-setting-row">
				<span class="bc-setting-row__main">
					<span class="bc-setting-row__label"><?php esc_html_e( 'Who can message me', 'bandhan-community' ); ?></span>
				</span>
				<select class="bc-select" x-model="form.messages_from">
					<option value="everyone"><?php esc_html_e( 'Everyone', 'bandhan-community' ); ?></option>
					<option value="friends"><?php esc_html_e( 'Friends only', 'bandhan-community' ); ?></option>
				</select>
			</div>

			<label class="bc-setting-row">
				<span class="bc-setting-row__main">
					<span class="bc-setting-row__label"><?php esc_html_e( 'Show when I\'m online', 'bandhan-community' ); ?></span>
					<span class="bc-setting-row__hint"><?php esc_html_e( 'Display your online status to others.', 'bandhan-community' ); ?></span>
				</span>
				<input type="checkbox" class="bc-switch" x-model="form.show_online">
			</label>

			<?php
			/**
			 * Fires inside the Privacy card, after the built-in toggles. Mirrors
			 * bndc_settings_notifications_extra — used by Pro modules (e.g. Profile
			 * Views) to render their own self-contained privacy panel (own markup,
			 * own REST calls) — a no-op when the owning module is inactive.
			 *
			 * @since 1.7.9
			 */
			do_action( 'bndc_settings_privacy_extra' );
			?>
		</div>

		<!-- Blocked members -->
		<div class="bc-card bc-settings-card">
			<h3 class="bc-settings-card__title"><?php bndc_icon( 'shield', '', 16 ); ?> <?php esc_html_e( 'Blocked members', 'bandhan-community' ); ?></h3>
			<p class="bc-setting-row__hint" style="margin:0 0 var(--bc-space-3,12px)">
				<?php esc_html_e( 'Blocked members cannot see your posts or message you, and you will not see theirs. Unblock someone to restore visibility for both of you.', 'bandhan-community' ); ?>
			</p>

			<template x-if="blockedLoaded && blocked.length === 0">
				<p style="font-size:var(--bc-text-sm);color:var(--bc-text-muted);margin:0">
					<?php esc_html_e( 'You have not blocked anyone.', 'bandhan-community' ); ?>
				</p>
			</template>

			<template x-for="b in blocked" :key="b.user_id">
				<div class="bc-blocked-row">
					<img :src="b.avatar_url" :alt="b.name" class="bc-blocked-row__avatar" width="36" height="36" loading="lazy">
					<span class="bc-blocked-row__main">
						<span class="bc-blocked-row__name" x-text="b.name"></span>
						<span class="bc-blocked-row__username" x-text="'@' + b.username"></span>
					</span>
					<?php // No :disabled while busy — unblock() has its own re-entry
					// guard, and a hung request must never leave this button
					// looking dead (see the AbortController timeout in unblock()). ?>
					<button type="button" class="bc-btn bc-btn--secondary bc-btn--sm"
						x-on:click="unblock(b)">
						<?php esc_html_e( 'Unblock', 'bandhan-community' ); ?>
					</button>
				</div>
			</template>
		</div>

		<!-- Security (two-factor authentication, etc.) -->
		<div class="bc-card bc-settings-card">
			<h3 class="bc-settings-card__title"><?php bndc_icon( 'shield', '', 16 ); ?> <?php esc_html_e( 'Security', 'bandhan-community' ); ?></h3>
			<?php
			/**
			 * Fires inside the Security card. The Two-Factor module renders its
			 * self-contained enrollment panel here (own markup + REST calls).
			 *
			 * @since 1.0.0
			 */
			do_action( 'bndc_settings_security_extra' );
			?>
		</div>

		<div class="bc-settings-app__actions">
			<button class="bc-btn bc-btn--primary" :disabled="saving" x-on:click="save()">
				<span x-show="! saving"><?php esc_html_e( 'Save settings', 'bandhan-community' ); ?></span>
				<span x-show="saving"><?php esc_html_e( 'Saving…', 'bandhan-community' ); ?></span>
			</button>
		</div>
	</div>
</div>

<?php bndc_inline_start(); ?>
	[x-cloak] { display:none !important; }
	.bc-settings-app__header { margin-bottom:var(--bc-space-5,20px); }
	.bc-settings-app__title { margin:0; font-size:var(--bc-text-xl,1.25rem); font-weight:700; color:var(--bc-text); }
	.bc-settings-app__subtitle { margin:.25rem 0 0; color:var(--bc-text-muted); font-size:var(--bc-text-sm,.875rem); }
	.bc-settings-card { padding:var(--bc-space-5,20px); margin-bottom:var(--bc-space-4,16px); }
	.bc-blocked-row { display:flex; align-items:center; gap:var(--bc-space-3,12px); padding:var(--bc-space-2,8px) 0; border-top:1px solid var(--bc-border); }
	.bc-blocked-row:first-of-type { border-top:none; }
	.bc-blocked-row__avatar { border-radius:50%; flex:none; }
	.bc-blocked-row__main { display:flex; flex-direction:column; flex:1; min-width:0; }
	.bc-blocked-row__name { font-weight:600; color:var(--bc-text); font-size:var(--bc-text-sm,.875rem); }
	.bc-blocked-row__username { color:var(--bc-text-muted); font-size:var(--bc-text-xs,.75rem); }
	.bc-settings-card__title { display:flex; align-items:center; gap:.5rem; margin:0 0 var(--bc-space-2,8px); font-size:var(--bc-text-base,1rem); font-weight:700; color:var(--bc-text); }
	.bc-setting-row { display:flex; align-items:center; justify-content:space-between; gap:var(--bc-space-4,16px); padding:var(--bc-space-3,12px) 0; border-bottom:1px solid var(--bc-border); }
	.bc-setting-row:last-child { border-bottom:0; }
	.bc-setting-row__main { display:flex; flex-direction:column; gap:2px; min-width:0; }
	.bc-setting-row__label { font-size:var(--bc-text-sm,.9rem); font-weight:600; color:var(--bc-text); }
	.bc-setting-row__hint { font-size:var(--bc-text-xs,.75rem); color:var(--bc-text-muted); }
	.bc-setting-row .bc-select { max-width:200px; }
	.bc-setting-group { padding-left:var(--bc-space-3,12px); margin-top:.25rem; transition:opacity .15s ease; }
	.bc-setting-group--off { opacity:.45; pointer-events:none; }
	.bc-settings-app__actions { display:flex; justify-content:flex-end; }
	/* Toggle switch */
	.bc-switch { -webkit-appearance:none; appearance:none; flex:0 0 auto; width:42px; height:24px; border-radius:999px; background:var(--bc-border); position:relative; cursor:pointer; transition:background .15s ease; margin:0; }
	.bc-switch::after { content:''; position:absolute; top:2px; left:2px; width:20px; height:20px; border-radius:50%; background:#fff; transition:transform .15s ease; box-shadow:0 1px 2px rgba(0,0,0,.2); }
	.bc-switch:checked { background:var(--bc-primary); }
	.bc-switch:checked::after { transform:translateX(18px); }
<?php bndc_inline_end( 'style' ); ?>
<?php bndc_inline_start(); ?>
function bndcMemberSettings() {
	return {
		restUrl: '',
		nonce: '',
		loading: true,
		saving: false,
		form: {},

		blocked:       [],
		blockedLoaded: false,

		init() {
			this.restUrl = this.$el.dataset.rest;
			this.nonce   = this.$el.dataset.nonce;
			this.load();
			this.loadBlocked();
		},

		async load() {
			this.loading = true;
			try {
				const res  = await fetch(`${this.restUrl}/me/settings`, { headers: { 'X-WP-Nonce': this.nonce } });
				const json = await res.json();
				if (json.success) this.form = json.data;
			} catch (e) {} finally { this.loading = false; }
		},

		async loadBlocked() {
			try {
				const res  = await fetch(`${this.restUrl}/me/blocked`, { headers: { 'X-WP-Nonce': this.nonce } });
				const json = await res.json();
				if (json.success) this.blocked = json.data;
			} catch (e) {} finally { this.blockedLoaded = true; }
		},

		notify(ok, msg) {
			// bndcToast when available; alert() fallback so a failure is never
			// silent (a silent failure here reads as "the button is broken").
			if (window.bndcToast) { ok ? window.bndcToast.success(msg) : window.bndcToast.error(msg); }
			else if (! ok) { alert(msg); }
		},

		async unblock(b) {
			if (b._busy) return;
			b._busy = true;
			// Hard timeout: without it, a request that never settles leaves
			// _busy stuck true forever, and .bc-btn:disabled has
			// pointer-events:none — the button would look permanently dead.
			const ctrl  = new AbortController();
			const timer = setTimeout(() => ctrl.abort(), 15000);
			try {
				// POST + X-HTTP-Method-Override instead of a literal DELETE:
				// WordPress core translates the override server-side, and this
				// sidesteps local servers/proxies that hang or reject DELETE
				// requests (observed: DELETE hanging while POST works fine).
				const res  = await fetch(`${this.restUrl}/users/${b.user_id}/block`, {
					method: 'POST',
					headers: { 'X-WP-Nonce': this.nonce, 'X-HTTP-Method-Override': 'DELETE' },
					signal: ctrl.signal,
				});
				const json = await res.json();
				if (json.success) {
					this.blocked = this.blocked.filter(x => x.user_id !== b.user_id);
					this.notify(true, json.message || '<?php echo esc_js( __( 'User unblocked.', 'bandhan-community' ) ); ?>');
				} else {
					console.error('[Bandhan Community] unblock failed', res.status, json);
					this.notify(false, json.message || '<?php echo esc_js( __( 'Something went wrong.', 'bandhan-community' ) ); ?>');
				}
			} catch (e) {
				console.error('[Bandhan Community] unblock request error', e);
				this.notify(false, '<?php echo esc_js( __( 'Could not reach the server. Please try again.', 'bandhan-community' ) ); ?>');
			} finally {
				clearTimeout(timer);
				b._busy = false;
			}
		},

		async save() {
			this.saving = true;
			try {
				const res  = await fetch(`${this.restUrl}/me/settings`, {
					method:  'POST',
					headers: { 'Content-Type': 'application/json', 'X-WP-Nonce': this.nonce },
					body:    JSON.stringify(this.form),
				});
				const json = await res.json();
				if (json.success) {
					this.form = json.data;
					if (window.bndcToast) bndcToast.success('<?php echo esc_js( __( 'Settings saved.', 'bandhan-community' ) ); ?>');
				} else if (window.bndcToast) {
					bndcToast.error('<?php echo esc_js( __( 'Could not save settings.', 'bandhan-community' ) ); ?>');
				}
			} catch (e) {
				if (window.bndcToast) bndcToast.error('<?php echo esc_js( __( 'Network error. Please try again.', 'bandhan-community' ) ); ?>');
			} finally { this.saving = false; }
		},
	};
}
window.bndcMemberSettings = bndcMemberSettings;
<?php bndc_inline_end( 'script' ); ?>