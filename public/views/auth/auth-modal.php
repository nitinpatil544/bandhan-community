<?php
/**
 * Template: BuddyCommunity auth modal (login / register popup).
 *
 * A tabbed card (Log in / Register) driven by Alpine.js. Used in two ways:
 *  - As a centred full-screen card on the login wall (auth-wall.php).
 *  - As a dismissible popup injected into the footer of community pages.
 *
 * Colours come from the shared --bc-* design tokens, so it matches light/dark
 * mode automatically.
 *
 * Override by copying to: {your-theme}/buddycommunity/auth/auth-modal.php
 *
 * @package BuddyCommunity
 * @var bool   $bc_auth_wall         Whether rendered as the full-screen wall.
 * @var bool   $bc_auth_can_register Whether the register tab is available.
 * @var string $bc_auth_redirect     Redirect URL after success.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$bc_auth_wall         = ! empty( $bc_auth_wall );
$bc_auth_can_register = ! isset( $bc_auth_can_register ) || $bc_auth_can_register;
$bc_auth_redirect     = isset( $bc_auth_redirect ) ? (string) $bc_auth_redirect : home_url( '/' );
$bc_site_name         = get_bloginfo( 'name' );

// Which tab to open on. Set by the login-page override redirect
// (?bc_auth=login|register) so a link like "Register" lands on the register
// tab. Falls back to 'login'. Only honour 'register' if registration is on.
$bc_auth_open_tab = isset( $bc_auth_open_tab ) ? (string) $bc_auth_open_tab : '';
if ( 'register' === $bc_auth_open_tab && ! $bc_auth_can_register ) {
	$bc_auth_open_tab = 'login';
}
$bc_auth_tab = 'register' === $bc_auth_open_tab ? 'register' : 'login';

// On the wall the modal is always open and cannot be dismissed; as a popup it
// starts closed and opens on a [data-bc-auth] trigger click — but also opens
// immediately when a specific tab was requested via the URL (the override).
$bc_open_init = ( $bc_auth_wall || '' !== $bc_auth_open_tab ) ? 'true' : 'false';
?>
<div
	class="bc-auth <?php echo $bc_auth_wall ? 'bc-auth--wall' : 'bc-auth--popup'; ?>"
	x-data="bcAuth({ open: <?php echo esc_attr( $bc_open_init ); ?>, wall: <?php echo $bc_auth_wall ? 'true' : 'false'; ?>, tab: '<?php echo esc_js( $bc_auth_tab ); ?>' })"
	x-cloak
	@keydown.escape.window="!wall && close()"
	@bc-auth-open.window="openTab($event.detail || 'login')"
>
	<div class="bc-auth__overlay" x-show="open" x-transition.opacity @click="!wall && close()"></div>

	<div class="bc-auth__dialog" x-show="open" x-transition role="dialog" aria-modal="true" aria-labelledby="bc-auth-title">

		<?php if ( ! $bc_auth_wall ) : ?>
			<button type="button" class="bc-auth__close" @click="close()" aria-label="<?php esc_attr_e( 'Close', 'buddycommunity' ); ?>">
				<?php bc_icon( 'x', '', 18 ); ?>
			</button>
		<?php endif; ?>

		<div class="bc-auth__head">
			<span class="bc-auth__mark"><?php bc_icon( 'users', '', 24 ); ?></span>
			<h2 class="bc-auth__title" id="bc-auth-title">
				<span x-show="tab === 'login'"><?php
					/* translators: %s: site name */
					printf( esc_html__( 'Welcome back to %s', 'buddycommunity' ), esc_html( $bc_site_name ) );
				?></span>
				<span x-show="tab === 'register'" x-cloak><?php
					/* translators: %s: site name */
					printf( esc_html__( 'Join %s', 'buddycommunity' ), esc_html( $bc_site_name ) );
				?></span>
			</h2>
			<p class="bc-auth__subtitle">
				<span x-show="tab === 'login'"><?php esc_html_e( 'Log in to continue to the community.', 'buddycommunity' ); ?></span>
				<span x-show="tab === 'register'" x-cloak><?php esc_html_e( 'Create your account in seconds.', 'buddycommunity' ); ?></span>
			</p>
		</div>

		<?php if ( $bc_auth_can_register ) : ?>
			<div class="bc-auth__tabs" role="tablist">
				<button type="button" class="bc-auth__tab" :class="{ 'is-active': tab === 'login' }" @click="tab = 'login'" :aria-selected="tab === 'login'">
					<?php esc_html_e( 'Log in', 'buddycommunity' ); ?>
				</button>
				<button type="button" class="bc-auth__tab" :class="{ 'is-active': tab === 'register' }" @click="tab = 'register'" :aria-selected="tab === 'register'">
					<?php esc_html_e( 'Register', 'buddycommunity' ); ?>
				</button>
			</div>
		<?php endif; ?>

		<!-- Feedback banner -->
		<div class="bc-notice bc-auth__alert" :class="'bc-notice--' + alertType"
			x-show="alert" x-transition x-cloak role="alert" aria-live="polite">
			<span x-text="alert"></span>
		</div>

		<!-- ============ Login form ============ -->
		<form class="bc-auth__form" x-show="tab === 'login'" @submit.prevent="submitLogin()">
			<label class="bc-auth__field">
				<span class="bc-auth__label"><?php esc_html_e( 'Username or email', 'buddycommunity' ); ?></span>
				<span class="bc-auth__control">
					<?php bc_icon( 'user', 'bc-auth__icon', 18 ); ?>
					<input type="text" name="log" x-model="login.log" autocomplete="username" required
						placeholder="<?php esc_attr_e( 'you@example.com', 'buddycommunity' ); ?>">
				</span>
			</label>

			<label class="bc-auth__field">
				<span class="bc-auth__label"><?php esc_html_e( 'Password', 'buddycommunity' ); ?></span>
				<span class="bc-auth__control">
					<?php bc_icon( 'lock', 'bc-auth__icon', 18 ); ?>
					<input :type="showPass ? 'text' : 'password'" name="pwd" x-model="login.pwd" autocomplete="current-password" required
						placeholder="<?php esc_attr_e( 'Your password', 'buddycommunity' ); ?>">
					<button type="button" class="bc-auth__reveal" @click="showPass = !showPass" :aria-label="showPass ? '<?php esc_attr_e( 'Hide password', 'buddycommunity' ); ?>' : '<?php esc_attr_e( 'Show password', 'buddycommunity' ); ?>'">
						<?php bc_icon( 'eye', '', 18 ); ?>
					</button>
				</span>
			</label>

			<!-- Second factor: shown after a correct password when the account
			     has 2FA enabled (require2fa toggled by submitLogin()). -->
			<div x-show="require2fa" x-cloak>
				<label class="bc-auth__field">
					<span class="bc-auth__label"><?php esc_html_e( 'Two-factor code', 'buddycommunity' ); ?></span>
					<span class="bc-auth__control">
						<?php bc_icon( 'shield', 'bc-auth__icon', 18 ); ?>
						<input type="text" x-model="twofa" inputmode="numeric" autocomplete="one-time-code"
							x-ref="twofaInput" x-effect="if (require2fa) $nextTick(() => $refs.twofaInput.focus())"
							placeholder="<?php esc_attr_e( '123456 or a backup code', 'buddycommunity' ); ?>">
					</span>
				</label>
				<p class="bc-auth__hint" x-show="twofaVia === 'email'">
					<?php esc_html_e( 'We emailed you a code.', 'buddycommunity' ); ?>
					<button type="button" class="bc-auth__link" x-on:click="twofa=''; submitLogin()"><?php esc_html_e( 'Resend', 'buddycommunity' ); ?></button>
				</p>
			</div>

			<div class="bc-auth__row" x-show="!require2fa">
				<label class="bc-auth__check">
					<input type="checkbox" x-model="login.remember">
					<span><?php esc_html_e( 'Remember me', 'buddycommunity' ); ?></span>
				</label>
				<a class="bc-auth__link" href="<?php echo esc_url( wp_lostpassword_url() ); ?>">
					<?php esc_html_e( 'Forgot password?', 'buddycommunity' ); ?>
				</a>
			</div>

			<button type="submit" class="bc-btn bc-btn--primary bc-btn--full" :disabled="busy" :class="{ 'bc-btn--loading': busy }">
				<span x-show="!busy"><span x-text="require2fa ? '<?php echo esc_js( __( 'Verify', 'buddycommunity' ) ); ?>' : '<?php echo esc_js( __( 'Log in', 'buddycommunity' ) ); ?>'"></span></span>
				<span x-show="busy" x-cloak><?php esc_html_e( 'Logging in…', 'buddycommunity' ); ?></span>
			</button>

			<?php if ( $bc_auth_can_register ) : ?>
				<p class="bc-auth__switch">
					<?php esc_html_e( "Don't have an account?", 'buddycommunity' ); ?>
					<button type="button" class="bc-auth__link" @click="tab = 'register'"><?php esc_html_e( 'Create one', 'buddycommunity' ); ?></button>
				</p>
			<?php endif; ?>
		</form>

		<!-- ============ Register form ============ -->
		<?php if ( $bc_auth_can_register ) : ?>
			<form class="bc-auth__form" x-show="tab === 'register'" x-cloak @submit.prevent="submitRegister()">
				<label class="bc-auth__field">
					<span class="bc-auth__label"><?php esc_html_e( 'Username', 'buddycommunity' ); ?> <span class="bc-pf-required" aria-hidden="true">*</span></span>
					<span class="bc-auth__control">
						<?php bc_icon( 'user', 'bc-auth__icon', 18 ); ?>
						<input type="text" name="user_login" x-model="reg.user_login" autocomplete="username" required
							placeholder="<?php esc_attr_e( 'Choose a username', 'buddycommunity' ); ?>">
					</span>
				</label>

				<label class="bc-auth__field">
					<span class="bc-auth__label"><?php esc_html_e( 'Email', 'buddycommunity' ); ?> <span class="bc-pf-required" aria-hidden="true">*</span></span>
					<span class="bc-auth__control">
						<?php bc_icon( 'mail', 'bc-auth__icon', 18 ); ?>
						<input type="email" name="user_email" x-model="reg.user_email" autocomplete="email" required
							placeholder="<?php esc_attr_e( 'you@example.com', 'buddycommunity' ); ?>">
					</span>
				</label>

				<label class="bc-auth__field">
					<span class="bc-auth__label"><?php esc_html_e( 'Password', 'buddycommunity' ); ?> <span class="bc-pf-required" aria-hidden="true">*</span></span>
					<span class="bc-auth__control">
						<?php bc_icon( 'lock', 'bc-auth__icon', 18 ); ?>
						<input :type="showPass ? 'text' : 'password'" name="user_pass" x-model="reg.user_pass" autocomplete="new-password" required minlength="6"
							placeholder="<?php esc_attr_e( 'At least 6 characters', 'buddycommunity' ); ?>">
						<button type="button" class="bc-auth__reveal" @click="showPass = !showPass" :aria-label="showPass ? '<?php esc_attr_e( 'Hide password', 'buddycommunity' ); ?>' : '<?php esc_attr_e( 'Show password', 'buddycommunity' ); ?>'">
							<?php bc_icon( 'eye', '', 18 ); ?>
						</button>
					</span>
					<div class="bc-auth__strength" x-show="reg.user_pass" x-cloak>
						<div class="bc-auth__strength-track">
							<div class="bc-auth__strength-fill" :class="passwordStrength().className" :style="{ width: passwordStrength().percent + '%' }"></div>
						</div>
						<span class="bc-auth__strength-label" :class="passwordStrength().className" x-text="passwordStrength().label"></span>
					</div>
				</label>

				<?php
				/**
				 * Render extra registration fields. The Profile Fields engine
				 * prints fields placed on the registration form here;
				 * bc-auth.js serialises them into the bc_register payload.
				 *
				 * @since 1.9.0
				 */
				do_action( 'bc_auth_register_fields' );
				?>

				<?php
				// When consent is required this renders a checkbox, so it must
				// sit above the submit button rather than as fine print under
				// it — a required control below the action people are about to
				// click is easy to miss.
				if ( bc_legal_consent_required() ) {
					bc_legal_notice();
				}
				?>

				<button type="submit" class="bc-btn bc-btn--primary bc-btn--full"
					:disabled="busy<?php echo bc_legal_consent_required() ? ' || ! consent' : ''; ?>"
					:class="{ 'bc-btn--loading': busy }">
					<span x-show="!busy"><?php esc_html_e( 'Create account', 'buddycommunity' ); ?></span>
					<span x-show="busy" x-cloak><?php esc_html_e( 'Creating…', 'buddycommunity' ); ?></span>
				</button>

				<p class="bc-auth__switch">
					<?php esc_html_e( 'Already have an account?', 'buddycommunity' ); ?>
					<button type="button" class="bc-auth__link" @click="tab = 'login'"><?php esc_html_e( 'Log in', 'buddycommunity' ); ?></button>
				</p>
				<?php
				// Informational mode keeps its original position as fine print.
				if ( ! bc_legal_consent_required() ) {
					bc_legal_notice();
				}
				?>
			</form>
		<?php endif; ?>

	</div>
</div>
