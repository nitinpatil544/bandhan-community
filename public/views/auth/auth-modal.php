<?php
/**
 * Template: Bandhan Community auth modal (login / register popup).
 *
 * A tabbed card (Log in / Register) driven by Alpine.js. Used in two ways:
 *  - As a centred full-screen card on the login wall (auth-wall.php).
 *  - As a dismissible popup injected into the footer of community pages.
 *
 * Colours come from the shared --bc-* design tokens, so it matches light/dark
 * mode automatically.
 *
 * Override by copying to: {your-theme}/bandhan-community/auth/auth-modal.php
 *
 * @package Bandhan Community
 * @var bool   $bndc_auth_wall         Whether rendered as the full-screen wall.
 * @var bool   $bndc_auth_can_register Whether the register tab is available.
 * @var string $bndc_auth_redirect     Redirect URL after success.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$bndc_auth_wall         = ! empty( $bndc_auth_wall );
$bndc_auth_can_register = ! isset( $bndc_auth_can_register ) || $bndc_auth_can_register;
$bndc_auth_redirect     = isset( $bndc_auth_redirect ) ? (string) $bndc_auth_redirect : home_url( '/' );
$bndc_site_name         = get_bloginfo( 'name' );

// Which tab to open on. Set by the login-page override redirect
// (?bndc_auth=login|register) so a link like "Register" lands on the register
// tab. Falls back to 'login'. Only honour 'register' if registration is on.
$bndc_auth_open_tab = isset( $bndc_auth_open_tab ) ? (string) $bndc_auth_open_tab : '';
if ( 'register' === $bndc_auth_open_tab && ! $bndc_auth_can_register ) {
	$bndc_auth_open_tab = 'login';
}
$bndc_auth_tab = 'register' === $bndc_auth_open_tab ? 'register' : 'login';

// On the wall the modal is always open and cannot be dismissed; as a popup it
// starts closed and opens on a [data-bc-auth] trigger click — but also opens
// immediately when a specific tab was requested via the URL (the override).
$bndc_open_init = ( $bndc_auth_wall || '' !== $bndc_auth_open_tab ) ? 'true' : 'false';
?>
<div
	class="bc-auth <?php echo $bndc_auth_wall ? 'bc-auth--wall' : 'bc-auth--popup'; ?>"
	x-data="bndcAuth({ open: <?php echo esc_attr( $bndc_open_init ); ?>, wall: <?php echo $bndc_auth_wall ? 'true' : 'false'; ?>, tab: '<?php echo esc_js( $bndc_auth_tab ); ?>' })"
	x-cloak
	@keydown.escape.window="!wall && close()"
	@bc-auth-open.window="openTab($event.detail || 'login')"
>
	<div class="bc-auth__overlay" x-show="open" x-transition.opacity @click="!wall && close()"></div>

	<div class="bc-auth__dialog" x-show="open" x-transition role="dialog" aria-modal="true" aria-labelledby="bc-auth-title">

		<?php if ( ! $bndc_auth_wall ) : ?>
			<button type="button" class="bc-auth__close" @click="close()" aria-label="<?php esc_attr_e( 'Close', 'bandhan-community' ); ?>">
				<?php bndc_icon( 'x', '', 18 ); ?>
			</button>
		<?php endif; ?>

		<div class="bc-auth__head">
			<span class="bc-auth__mark"><?php bndc_icon( 'users', '', 24 ); ?></span>
			<h2 class="bc-auth__title" id="bc-auth-title">
				<span x-show="tab === 'login'"><?php
					/* translators: %s: site name */
					printf( esc_html__( 'Welcome back to %s', 'bandhan-community' ), esc_html( $bndc_site_name ) );
				?></span>
				<span x-show="tab === 'register'" x-cloak><?php
					/* translators: %s: site name */
					printf( esc_html__( 'Join %s', 'bandhan-community' ), esc_html( $bndc_site_name ) );
				?></span>
			</h2>
			<p class="bc-auth__subtitle">
				<span x-show="tab === 'login'"><?php esc_html_e( 'Log in to continue to the community.', 'bandhan-community' ); ?></span>
				<span x-show="tab === 'register'" x-cloak><?php esc_html_e( 'Create your account in seconds.', 'bandhan-community' ); ?></span>
			</p>
		</div>

		<?php if ( $bndc_auth_can_register ) : ?>
			<div class="bc-auth__tabs" role="tablist">
				<button type="button" class="bc-auth__tab" :class="{ 'is-active': tab === 'login' }" @click="tab = 'login'" :aria-selected="tab === 'login'">
					<?php esc_html_e( 'Log in', 'bandhan-community' ); ?>
				</button>
				<button type="button" class="bc-auth__tab" :class="{ 'is-active': tab === 'register' }" @click="tab = 'register'" :aria-selected="tab === 'register'">
					<?php esc_html_e( 'Register', 'bandhan-community' ); ?>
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
				<span class="bc-auth__label"><?php esc_html_e( 'Username or email', 'bandhan-community' ); ?></span>
				<span class="bc-auth__control">
					<?php bndc_icon( 'user', 'bc-auth__icon', 18 ); ?>
					<input type="text" name="log" x-model="login.log" autocomplete="username" required
						placeholder="<?php esc_attr_e( 'you@example.com', 'bandhan-community' ); ?>">
				</span>
			</label>

			<label class="bc-auth__field">
				<span class="bc-auth__label"><?php esc_html_e( 'Password', 'bandhan-community' ); ?></span>
				<span class="bc-auth__control">
					<?php bndc_icon( 'lock', 'bc-auth__icon', 18 ); ?>
					<input :type="showPass ? 'text' : 'password'" name="pwd" x-model="login.pwd" autocomplete="current-password" required
						placeholder="<?php esc_attr_e( 'Your password', 'bandhan-community' ); ?>">
					<button type="button" class="bc-auth__reveal" @click="showPass = !showPass" :aria-label="showPass ? '<?php esc_attr_e( 'Hide password', 'bandhan-community' ); ?>' : '<?php esc_attr_e( 'Show password', 'bandhan-community' ); ?>'">
						<?php bndc_icon( 'eye', '', 18 ); ?>
					</button>
				</span>
			</label>

			<!-- Second factor: shown after a correct password when the account
			     has 2FA enabled (require2fa toggled by submitLogin()). -->
			<div x-show="require2fa" x-cloak>
				<label class="bc-auth__field">
					<span class="bc-auth__label"><?php esc_html_e( 'Two-factor code', 'bandhan-community' ); ?></span>
					<span class="bc-auth__control">
						<?php bndc_icon( 'shield', 'bc-auth__icon', 18 ); ?>
						<input type="text" x-model="twofa" inputmode="numeric" autocomplete="one-time-code"
							x-ref="twofaInput" x-effect="if (require2fa) $nextTick(() => $refs.twofaInput.focus())"
							placeholder="<?php esc_attr_e( '123456 or a backup code', 'bandhan-community' ); ?>">
					</span>
				</label>
				<p class="bc-auth__hint" x-show="twofaVia === 'email'">
					<?php esc_html_e( 'We emailed you a code.', 'bandhan-community' ); ?>
					<button type="button" class="bc-auth__link" x-on:click="twofa=''; submitLogin()"><?php esc_html_e( 'Resend', 'bandhan-community' ); ?></button>
				</p>
			</div>

			<div class="bc-auth__row" x-show="!require2fa">
				<label class="bc-auth__check">
					<input type="checkbox" x-model="login.remember">
					<span><?php esc_html_e( 'Remember me', 'bandhan-community' ); ?></span>
				</label>
				<a class="bc-auth__link" href="<?php echo esc_url( wp_lostpassword_url() ); ?>">
					<?php esc_html_e( 'Forgot password?', 'bandhan-community' ); ?>
				</a>
			</div>

			<button type="submit" class="bc-btn bc-btn--primary bc-btn--full" :disabled="busy" :class="{ 'bc-btn--loading': busy }">
				<span x-show="!busy"><span x-text="require2fa ? '<?php echo esc_js( __( 'Verify', 'bandhan-community' ) ); ?>' : '<?php echo esc_js( __( 'Log in', 'bandhan-community' ) ); ?>'"></span></span>
				<span x-show="busy" x-cloak><?php esc_html_e( 'Logging in…', 'bandhan-community' ); ?></span>
			</button>

			<?php if ( $bndc_auth_can_register ) : ?>
				<p class="bc-auth__switch">
					<?php esc_html_e( "Don't have an account?", 'bandhan-community' ); ?>
					<button type="button" class="bc-auth__link" @click="tab = 'register'"><?php esc_html_e( 'Create one', 'bandhan-community' ); ?></button>
				</p>
			<?php endif; ?>
		</form>

		<!-- ============ Register form ============ -->
		<?php if ( $bndc_auth_can_register ) : ?>
			<form class="bc-auth__form" x-show="tab === 'register'" x-cloak @submit.prevent="submitRegister()">
				<label class="bc-auth__field">
					<span class="bc-auth__label"><?php esc_html_e( 'Username', 'bandhan-community' ); ?> <span class="bc-pf-required" aria-hidden="true">*</span></span>
					<span class="bc-auth__control">
						<?php bndc_icon( 'user', 'bc-auth__icon', 18 ); ?>
						<input type="text" name="user_login" x-model="reg.user_login" autocomplete="username" required
							placeholder="<?php esc_attr_e( 'Choose a username', 'bandhan-community' ); ?>">
					</span>
				</label>

				<label class="bc-auth__field">
					<span class="bc-auth__label"><?php esc_html_e( 'Email', 'bandhan-community' ); ?> <span class="bc-pf-required" aria-hidden="true">*</span></span>
					<span class="bc-auth__control">
						<?php bndc_icon( 'mail', 'bc-auth__icon', 18 ); ?>
						<input type="email" name="user_email" x-model="reg.user_email" autocomplete="email" required
							placeholder="<?php esc_attr_e( 'you@example.com', 'bandhan-community' ); ?>">
					</span>
				</label>

				<label class="bc-auth__field">
					<span class="bc-auth__label"><?php esc_html_e( 'Password', 'bandhan-community' ); ?> <span class="bc-pf-required" aria-hidden="true">*</span></span>
					<span class="bc-auth__control">
						<?php bndc_icon( 'lock', 'bc-auth__icon', 18 ); ?>
						<input :type="showPass ? 'text' : 'password'" name="user_pass" x-model="reg.user_pass" autocomplete="new-password" required minlength="6"
							placeholder="<?php esc_attr_e( 'At least 6 characters', 'bandhan-community' ); ?>">
						<button type="button" class="bc-auth__reveal" @click="showPass = !showPass" :aria-label="showPass ? '<?php esc_attr_e( 'Hide password', 'bandhan-community' ); ?>' : '<?php esc_attr_e( 'Show password', 'bandhan-community' ); ?>'">
							<?php bndc_icon( 'eye', '', 18 ); ?>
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
				 * bc-auth.js serialises them into the bndc_register payload.
				 *
				 * @since 1.9.0
				 */
				do_action( 'bndc_auth_register_fields' );
				?>

				<?php
				// When consent is required this renders a checkbox, so it must
				// sit above the submit button rather than as fine print under
				// it — a required control below the action people are about to
				// click is easy to miss.
				if ( bndc_legal_consent_required() ) {
					bndc_legal_notice();
				}
				?>

				<button type="submit" class="bc-btn bc-btn--primary bc-btn--full"
					:disabled="busy<?php echo bndc_legal_consent_required() ? ' || ! consent' : ''; ?>"
					:class="{ 'bc-btn--loading': busy }">
					<span x-show="!busy"><?php esc_html_e( 'Create account', 'bandhan-community' ); ?></span>
					<span x-show="busy" x-cloak><?php esc_html_e( 'Creating…', 'bandhan-community' ); ?></span>
				</button>

				<p class="bc-auth__switch">
					<?php esc_html_e( 'Already have an account?', 'bandhan-community' ); ?>
					<button type="button" class="bc-auth__link" @click="tab = 'login'"><?php esc_html_e( 'Log in', 'bandhan-community' ); ?></button>
				</p>
				<?php
				// Informational mode keeps its original position as fine print.
				if ( ! bndc_legal_consent_required() ) {
					bndc_legal_notice();
				}
				?>
			</form>
		<?php endif; ?>

	</div>
</div>
