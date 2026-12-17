<?php
/**
 * Settings → Security → Two-factor authentication enrollment panel.
 *
 * Self-contained Alpine island (own REST calls), rendered inside the Security
 * card via the bndc_settings_security_extra hook. No QR image is generated to
 * avoid bundling a QR library or (worse) sending the secret to an external
 * chart service — the secret is shown for manual key entry and the
 * otpauth:// link opens directly in authenticator apps on mobile.
 *
 * @package BandhanCommunity\Modules\TwoFactor
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$bndc_rest  = esc_url( rest_url( BNDC_REST_NS ) );
$bndc_nonce = wp_create_nonce( 'wp_rest' );
?>
<div class="bc-2fa" x-data="bndc2fa()" x-init="init()"
	data-rest="<?php echo $bndc_rest; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>"
	data-nonce="<?php echo esc_attr( $bndc_nonce ); ?>">

	<p class="bc-setting-row__hint" style="margin:0 0 var(--bc-space-3,12px)">
		<?php esc_html_e( 'Add a second step to your login using an authenticator app (Google Authenticator, Authy, 1Password, and similar).', 'bandhan-community' ); ?>
	</p>

	<!-- Loading -->
	<template x-if="loading">
		<p class="bc-setting-row__hint"><?php esc_html_e( 'Loading…', 'bandhan-community' ); ?></p>
	</template>

	<!-- ON -->
	<template x-if="! loading && status.active && step === 'idle'">
		<div class="bc-2fa__status">
			<p class="bc-2fa__on"><?php bndc_icon( 'check-circle', '', 16 ); ?>
				<span x-show="status.method === 'email'"><?php esc_html_e( 'Two-factor authentication is on (email codes).', 'bandhan-community' ); ?></span>
				<span x-show="status.method !== 'email'"><?php esc_html_e( 'Two-factor authentication is on (authenticator app).', 'bandhan-community' ); ?></span>
			</p>
			<p class="bc-setting-row__hint"><span x-text="status.backup_remaining"></span> <?php esc_html_e( 'backup codes remaining.', 'bandhan-community' ); ?></p>
			<div class="bc-2fa__actions">
				<button type="button" class="bc-btn bc-btn--secondary bc-btn--sm" x-on:click="step = 'regen'; code = ''; error = ''"><?php esc_html_e( 'Regenerate backup codes', 'bandhan-community' ); ?></button>
				<button type="button" class="bc-btn bc-btn--ghost bc-btn--sm" x-on:click="step = 'disable'"><?php esc_html_e( 'Turn off', 'bandhan-community' ); ?></button>
			</div>
		</div>
	</template>

	<!-- OFF -->
	<template x-if="! loading && ! status.active && step === 'idle'">
		<div>
			<template x-if="status.required">
				<p class="bc-2fa__required"><?php bndc_icon( 'alert-triangle', '', 14 ); ?> <?php esc_html_e( 'Your account is required to use two-factor authentication.', 'bandhan-community' ); ?></p>
			</template>
			<div class="bc-2fa__actions">
				<button type="button" class="bc-btn bc-btn--primary bc-btn--sm" x-on:click="setup('totp')"><?php esc_html_e( 'Use an authenticator app', 'bandhan-community' ); ?></button>
				<button type="button" class="bc-btn bc-btn--secondary bc-btn--sm" x-on:click="setup('email')"><?php esc_html_e( 'Use email codes', 'bandhan-community' ); ?></button>
			</div>
			<p class="bc-setting-row__hint" style="margin-top:8px"><?php esc_html_e( 'An authenticator app is the most secure option. Email codes are a simpler fallback.', 'bandhan-community' ); ?></p>
		</div>
	</template>

	<!-- SETUP: TOTP (secret) or Email (emailed code) + confirm -->
	<template x-if="step === 'setup'">
		<div class="bc-2fa__setup">
			<template x-if="method === 'totp'">
				<ol class="bc-2fa__steps">
					<li><?php esc_html_e( 'In your authenticator app, add an account and enter this key:', 'bandhan-community' ); ?>
						<code class="bc-2fa__secret" x-text="secret"></code>
					</li>
					<li><?php esc_html_e( 'On a phone? Tap to open it directly:', 'bandhan-community' ); ?>
						<a class="bc-2fa__link" :href="otpauth"><?php esc_html_e( 'Open in authenticator app', 'bandhan-community' ); ?></a>
					</li>
					<li><?php esc_html_e( 'Then enter the 6-digit code it shows:', 'bandhan-community' ); ?></li>
				</ol>
			</template>
			<template x-if="method === 'email'">
				<p class="bc-2fa__steps"><?php esc_html_e( 'We emailed a 6-digit code to', 'bandhan-community' ); ?> <strong x-text="email"></strong>. <?php esc_html_e( 'Enter it below:', 'bandhan-community' ); ?>
					<button type="button" class="bc-2fa__link" style="background:none;border:0;cursor:pointer;padding:0" x-on:click="setup('email')"><?php esc_html_e( 'Resend', 'bandhan-community' ); ?></button>
				</p>
			</template>
			<div class="bc-2fa__confirm">
				<input type="text" class="bc-input" x-model="code" inputmode="numeric" maxlength="6" placeholder="123456" x-ref="confirmInput">
				<button type="button" class="bc-btn bc-btn--primary bc-btn--sm" :disabled="busy" x-on:click="confirm()"><?php esc_html_e( 'Verify & enable', 'bandhan-community' ); ?></button>
				<button type="button" class="bc-btn bc-btn--ghost bc-btn--sm" x-on:click="cancel()"><?php esc_html_e( 'Cancel', 'bandhan-community' ); ?></button>
			</div>
			<p class="bc-2fa__error" x-show="error" x-text="error"></p>
		</div>
	</template>

	<!-- BACKUP CODES (after confirm or regenerate) -->
	<template x-if="step === 'backup'">
		<div class="bc-2fa__backup">
			<p class="bc-2fa__on"><?php bndc_icon( 'check-circle', '', 16 ); ?> <?php esc_html_e( 'Save your backup codes', 'bandhan-community' ); ?></p>
			<p class="bc-setting-row__hint"><?php esc_html_e( 'Each code works once if you lose your device. Store them somewhere safe — they will not be shown again.', 'bandhan-community' ); ?></p>
			<ul class="bc-2fa__codes">
				<template x-for="c in backupCodes" :key="c"><li x-text="c"></li></template>
			</ul>
			<button type="button" class="bc-btn bc-btn--secondary bc-btn--sm" x-on:click="copyCodes()"><?php esc_html_e( 'Copy codes', 'bandhan-community' ); ?></button>
			<button type="button" class="bc-btn bc-btn--primary bc-btn--sm" x-on:click="doneBackup()"><?php esc_html_e( 'Done', 'bandhan-community' ); ?></button>
		</div>
	</template>

	<!-- REGENERATE BACKUP CODES (requires a current code) -->
	<template x-if="step === 'regen'">
		<div class="bc-2fa__disable">
			<p class="bc-setting-row__hint"><?php esc_html_e( 'Enter a current code (or an unused backup code) to create new backup codes. Your old backup codes will stop working.', 'bandhan-community' ); ?></p>
			<div class="bc-2fa__confirm">
				<input type="text" class="bc-input" x-model="code" inputmode="numeric" placeholder="<?php esc_attr_e( '123456 or backup code', 'bandhan-community' ); ?>">
				<button type="button" class="bc-btn bc-btn--primary bc-btn--sm" :disabled="busy" x-on:click="regenerate()"><?php esc_html_e( 'Create new codes', 'bandhan-community' ); ?></button>
				<button type="button" class="bc-btn bc-btn--ghost bc-btn--sm" x-on:click="cancel()"><?php esc_html_e( 'Cancel', 'bandhan-community' ); ?></button>
			</div>
			<p class="bc-2fa__error" x-show="error" x-text="error"></p>
		</div>
	</template>

	<!-- DISABLE (requires a current code) -->
	<template x-if="step === 'disable'">
		<div class="bc-2fa__disable">
			<p class="bc-setting-row__hint"><?php esc_html_e( 'Enter a current code (or a backup code) to turn off two-factor authentication.', 'bandhan-community' ); ?></p>
			<div class="bc-2fa__confirm">
				<input type="text" class="bc-input" x-model="code" inputmode="numeric" placeholder="<?php esc_attr_e( '123456 or backup code', 'bandhan-community' ); ?>">
				<button type="button" class="bc-btn bc-btn--danger bc-btn--sm" :disabled="busy" x-on:click="disable()"><?php esc_html_e( 'Turn off', 'bandhan-community' ); ?></button>
				<button type="button" class="bc-btn bc-btn--ghost bc-btn--sm" x-on:click="cancel()"><?php esc_html_e( 'Cancel', 'bandhan-community' ); ?></button>
			</div>
			<p class="bc-2fa__error" x-show="error" x-text="error"></p>
		</div>
	</template>
</div>
<?php bndc_inline_start(); ?>
function bndc2fa() {
	return {
		restUrl: '', nonce: '',
		loading: true, busy: false,
		step: 'idle',            // idle | setup | backup | regen | disable
		status: { active: false, required: false, backup_remaining: 0, method: '' },
		method: 'totp', email: '',
		secret: '', otpauth: '', code: '', error: '',
		backupCodes: [],

		init() {
			this.restUrl = this.$el.dataset.rest;
			this.nonce   = this.$el.dataset.nonce;
			this.refresh();
		},
		refresh() {
			this.loading = true;
			fetch(`${this.restUrl}/2fa/status`, { headers: { 'X-WP-Nonce': this.nonce } })
				.then(r => r.json()).then(j => { if (j.success) this.status = j.data; })
				.catch(() => {}).finally(() => { this.loading = false; });
		},
		post(path, body) {
			return fetch(`${this.restUrl}${path}`, {
				method: 'POST',
				headers: { 'X-WP-Nonce': this.nonce, 'Content-Type': 'application/json' },
				body: JSON.stringify(body || {})
			}).then(r => r.json().then(j => ({ ok: r.ok, j: j })));
		},
		setup(method) {
			this.error = ''; this.code = ''; this.method = method || 'totp';
			this.post('/2fa/setup', { method: this.method }).then(res => {
				if (res.ok && res.j.success) {
					this.method  = res.j.data.method || this.method;
					this.secret  = res.j.data.secret || '';
					this.otpauth = res.j.data.otpauth || '';
					this.email   = res.j.data.email || '';
					this.step = 'setup';
					this.$nextTick(() => { if (this.$refs.confirmInput) this.$refs.confirmInput.focus(); });
				} else {
					this.error = (res.j && res.j.message) || '';
				}
			});
		},
		confirm() {
			if (this.busy) return;
			this.busy = true; this.error = '';
			this.post('/2fa/confirm', { code: this.code }).then(res => {
				this.busy = false;
				if (res.ok && res.j.success) {
					this.backupCodes = res.j.data.backup_codes;
					this.step = 'backup';
				} else {
					this.error = (res.j && res.j.message) || '<?php echo esc_js( __( 'That code is not correct.', 'bandhan-community' ) ); ?>';
				}
			}).catch(() => { this.busy = false; this.error = '<?php echo esc_js( __( 'Something went wrong.', 'bandhan-community' ) ); ?>'; });
		},
		regenerate() {
			if (this.busy) return;
			this.busy = true; this.error = '';
			this.post('/2fa/backup-codes', { code: this.code }).then(res => {
				this.busy = false;
				if (res.ok && res.j.success) { this.backupCodes = res.j.data.backup_codes; this.code = ''; this.step = 'backup'; }
				else { this.error = (res.j && res.j.message) || '<?php echo esc_js( __( 'That code is not correct.', 'bandhan-community' ) ); ?>'; }
			}).catch(() => { this.busy = false; });
		},
		disable() {
			if (this.busy) return;
			this.busy = true; this.error = '';
			this.post('/2fa/disable', { code: this.code }).then(res => {
				this.busy = false;
				if (res.ok && res.j.success) { this.step = 'idle'; this.code = ''; this.refresh(); }
				else { this.error = (res.j && res.j.message) || '<?php echo esc_js( __( 'That code is not correct.', 'bandhan-community' ) ); ?>'; }
			}).catch(() => { this.busy = false; });
		},
		copyCodes() {
			try { navigator.clipboard.writeText(this.backupCodes.join('\n')); } catch (e) {}
		},
		doneBackup() { this.step = 'idle'; this.code = ''; this.refresh(); },
		cancel() { this.step = 'idle'; this.code = ''; this.error = ''; },
	};
}
<?php bndc_inline_end( 'script' ); ?>