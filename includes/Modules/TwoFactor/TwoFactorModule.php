<?php
/**
 * Two-Factor Authentication module (TOTP + backup codes).
 *
 * Enforcement is centralised on the WordPress `authenticate` filter, which
 * every login path runs through — the community login modal (via wp_signon),
 * wp-login.php, and any other wp_signon() caller. That means there is a
 * single choke point and no bypass: guarding only the plugin's own modal
 * (a common weakness in lightweight 2FA plugins) would leave wp-login.php
 * wide open.
 *
 * Flow (two-step, identical for the modal and wp-login.php):
 *   1. Username + password submitted. If the account has confirmed 2FA and
 *      no valid code is present, authenticate() returns a WP_Error with code
 *      'bndc_2fa_required' — the UI then reveals a 6-digit / backup-code field.
 *   2. The form resubmits username + password + code; authenticate() verifies
 *      the code (TOTP within a ±1 clock-drift window, or a one-time backup
 *      code) and lets the login proceed.
 *
 * Code attempts are limited per ACCOUNT (8 per 10 minutes, shared by sign-in,
 * turning 2FA off, creating backup codes and enrolment — see guarded_attempt()),
 * so the 6-digit space can't be brute-forced, whatever IP address is used.
 *
 * Only TOTP + backup codes are implemented here (email OTP is a planned
 * follow-up). Enrollment is opt-in per member (Settings → Security); an
 * admin may additionally require 2FA for administrators or everyone, with an
 * enrollment grace so turning it on can never instantly lock anyone out.
 *
 * @package BandhanCommunity\Modules\TwoFactor
 */

declare( strict_types=1 );

namespace BandhanCommunity\Modules\TwoFactor;

defined( 'ABSPATH' ) || exit;

use BandhanCommunity\Core\Loader;
use BandhanCommunity\Core\Module;
use BandhanCommunity\Core\Plugin;

class TwoFactorModule implements Module {

	// User-meta keys.
	private const META_ENABLED = 'bndc_2fa_enabled';       // '1' once confirmed
	private const META_METHOD  = 'bndc_2fa_method';        // 'totp' | 'email'
	private const META_SECRET  = 'bndc_2fa_secret';        // obfuscated TOTP secret (totp only)
	private const META_PENDING = 'bndc_2fa_pending_secret';// during enrollment, pre-confirm
	private const META_PENDING_METHOD = 'bndc_2fa_pending_method';
	private const META_BACKUP  = 'bndc_2fa_backup';        // hashed backup codes (array)

	public function __construct( private readonly Plugin $plugin ) {}

	public function get_id(): string {
		return 'two_factor';
	}

	public function register( Loader $loader ): void {
		if ( ! $this->feature_enabled() ) {
			return;
		}

		// Single enforcement point for every login path. Priority 30 runs after
		// WordPress' own username/password check (priority 20), so by then the
		// user object is resolved and we only add the second factor.
		$loader->add_filter( 'authenticate', $this, 'enforce_2fa', 30, 3 );

		// wp-login.php: inject the code field so the native form supports 2FA.
		$loader->add_action( 'login_form', $this, 'render_login_field' );

		// Enrollment panel on the community Settings → Security section.
		$loader->add_action( 'bndc_settings_security_extra', $this, 'render_settings_panel' );

		// Admin: reset a member's 2FA (lost-device support) — a button on the
		// WordPress user-edit screen posting to admin-post.
		$loader->add_action( 'admin_post_bndc_2fa_reset', $this, 'handle_admin_reset' );
		$loader->add_action( 'edit_user_profile', $this, 'render_admin_reset_button' );

		// GDPR: 2FA secrets/backup codes are per-user meta — drop on erase.
		$loader->add_action( 'bndc_privacy_erase_profile', $this, 'erase_user_2fa' );
	}

	public function register_rest_routes(): void {
		if ( ! $this->feature_enabled() ) {
			return;
		}
		$logged_in = fn() => is_user_logged_in();

		// Begin enrollment: generate a pending secret + provisioning URI.
		register_rest_route( BNDC_REST_NS, '/2fa/setup', [
			[ 'methods' => \WP_REST_Server::CREATABLE, 'callback' => [ $this, 'rest_setup' ], 'permission_callback' => $logged_in ],
		] );
		// Confirm enrollment: verify a code against the pending secret, enable.
		register_rest_route( BNDC_REST_NS, '/2fa/confirm', [
			[ 'methods' => \WP_REST_Server::CREATABLE, 'callback' => [ $this, 'rest_confirm' ], 'permission_callback' => $logged_in ],
		] );
		// Disable 2FA for the current member (requires a current code).
		register_rest_route( BNDC_REST_NS, '/2fa/disable', [
			[ 'methods' => \WP_REST_Server::CREATABLE, 'callback' => [ $this, 'rest_disable' ], 'permission_callback' => $logged_in ],
		] );
		// Regenerate backup codes.
		register_rest_route( BNDC_REST_NS, '/2fa/backup-codes', [
			[ 'methods' => \WP_REST_Server::CREATABLE, 'callback' => [ $this, 'rest_regenerate_backup' ], 'permission_callback' => $logged_in ],
		] );
		// Current status for the settings panel.
		register_rest_route( BNDC_REST_NS, '/2fa/status', [
			[ 'methods' => \WP_REST_Server::READABLE, 'callback' => [ $this, 'rest_status' ], 'permission_callback' => $logged_in ],
		] );
	}

	// -------------------------------------------------------------------------
	// Settings / state helpers
	// -------------------------------------------------------------------------

	public function feature_enabled(): bool {
		return (bool) apply_filters( 'bndc_2fa_feature_enabled', (bool) get_option( 'bndc_2fa_enabled_feature', true ) );
	}

	/** Whether 2FA is confirmed & active for a user. */
	public function is_active( int $user_id ): bool {
		if ( '1' !== (string) get_user_meta( $user_id, self::META_ENABLED, true ) ) {
			return false;
		}
		// TOTP needs a stored secret; email has none (codes are generated at
		// login), so being enabled is sufficient.
		if ( 'email' === $this->method_for( $user_id ) ) {
			return true;
		}
		return '' !== (string) get_user_meta( $user_id, self::META_SECRET, true );
	}

	/** The active/pending 2FA method for a user: 'totp' (default) or 'email'. */
	public function method_for( int $user_id ): string {
		$m = (string) get_user_meta( $user_id, self::META_METHOD, true );
		return 'email' === $m ? 'email' : 'totp';
	}

	/**
	 * Whether the site requires 2FA for a given user who hasn't enrolled.
	 * 'off' | 'admins' | 'all'. Used by the UI to nudge enrollment; login is
	 * never blocked for un-enrolled users (that would lock people out).
	 */
	public function required_for( int $user_id ): bool {
		$mode = (string) get_option( 'bndc_2fa_require', 'off' );
		if ( 'all' === $mode ) {
			return true;
		}
		if ( 'admins' === $mode ) {
			return user_can( $user_id, 'manage_options' );
		}
		return false;
	}

	// Secret obfuscation: not encryption, but avoids storing the raw base32
	// secret verbatim in usermeta. Uses the site's AUTH_SALT as the key.
	//
	// base64_encode()/base64_decode() are used ONLY to store the XOR-ed binary
	// value as text in usermeta and read it back. They never decode remote or
	// user-supplied code. Decoding is strict (second argument true) and an
	// invalid value is treated as "no secret".
	private function protect( string $secret ): string {
		// phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode -- stores binary text safely in usermeta; no code is decoded or run.
		return base64_encode( $secret ^ str_pad( '', strlen( $secret ), $this->salt() ) );
	}
	private function unprotect( string $stored ): string {
		// phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_decode -- strict decode of this plugin's own stored value; no code is decoded or run.
		$raw = base64_decode( $stored, true );
		if ( false === $raw ) {
			return '';
		}
		return $raw ^ str_pad( '', strlen( $raw ), $this->salt() );
	}
	private function salt(): string {
		$salt = defined( 'AUTH_SALT' ) && AUTH_SALT ? AUTH_SALT : 'bc-2fa-fallback-salt';
		return substr( hash( 'sha256', $salt ), 0, 32 );
	}

	private function secret_for( int $user_id ): string {
		return $this->unprotect( (string) get_user_meta( $user_id, self::META_SECRET, true ) );
	}

	// -------------------------------------------------------------------------
	// Enforcement (authenticate filter)
	// -------------------------------------------------------------------------

	/**
	 * @param \WP_User|\WP_Error|null $user
	 * @param string                  $username
	 * @param string                  $password
	 * @return \WP_User|\WP_Error|null
	 */
	public function enforce_2fa( $user, $username, $password ) {
		// Only act once the password check has succeeded.
		if ( ! $user instanceof \WP_User ) {
			return $user;
		}
		if ( ! $this->is_active( (int) $user->ID ) ) {
			return $user;
		}

		$code   = $this->submitted_code();
		$method = $this->method_for( (int) $user->ID );

		if ( '' === $code ) {
			// First step: password was right, now demand the second factor.
			if ( 'email' === $method ) {
				// Send (or reuse, within cooldown) an emailed code. Capped so a
				// stolen password can't be used to spam the inbox.
				$send_ok = ! is_wp_error( bndc_rate_limit( '2fa_email_' . (int) $user->ID, 5, 10 * MINUTE_IN_SECONDS ) );
				if ( $send_ok ) {
					EmailOtp::request( $user );
				}
				return new \WP_Error(
					'bndc_2fa_required',
					__( 'We\'ve emailed you a 6-digit code. Enter it below (or use a backup code).', 'bandhan-community' ),
					[ 'via' => 'email' ]
				);
			}
			return new \WP_Error(
				'bndc_2fa_required',
				__( 'Enter the 6-digit code from your authenticator app (or a backup code).', 'bandhan-community' ),
				[ 'via' => 'app' ]
			);
		}

		// Code attempts are limited per ACCOUNT (not per IP address), so an
		// attacker cannot get more guesses by changing address.
		$result = $this->guarded_attempt( (int) $user->ID, fn(): bool => $this->verify_code( (int) $user->ID, $code ) );
		if ( is_wp_error( $result ) ) {
			return new \WP_Error( 'bndc_2fa_rate_limited', $result->get_error_message() );
		}
		if ( true === $result ) {
			return $user;
		}

		return new \WP_Error(
			'bndc_2fa_invalid',
			__( 'That code is not correct. Please try again.', 'bandhan-community' )
		);
	}

	/** Read the 2FA code from the current login request (modal or wp-login). */
	private function submitted_code(): string {
		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- auth flow; the surrounding login already verifies its own nonce.
		$code = isset( $_POST['bndc_2fa_code'] ) ? trim( sanitize_text_field( wp_unslash( (string) $_POST['bndc_2fa_code'] ) ) ) : '';

		if ( '' !== $code ) {
			return $code;
		}

		/**
		 * Supply a second-factor code that did not arrive as a form post.
		 *
		 * A JSON REST body does not populate $_POST, so a non-browser client —
		 * the mobile app sign-in endpoint, for one — has no way to reach the
		 * check above. This lets such a caller hand over the *candidate* code
		 * only. Everything that decides whether it is correct, including the
		 * per-user attempt limit and one-time backup codes, stays here.
		 *
		 * @since 1.0.0
		 * @param string $code Empty by default.
		 */
		$code = (string) apply_filters( 'bndc_2fa_submitted_code', '' );

		return trim( sanitize_text_field( $code ) );
	}

	/** Failed/used attempts allowed per account inside the window below. */
	private const MAX_ATTEMPTS   = 8;
	private const ATTEMPT_WINDOW = 10 * MINUTE_IN_SECONDS;

	/**
	 * Run one second-factor check under a per-account attempt limit.
	 *
	 * Every place that accepts a 2FA, emailed or backup code goes through
	 * this: sign-in, turning 2FA off, creating new backup codes and finishing
	 * enrolment. The counter belongs to the account, never to an IP address
	 * or session, so a hijacked session — or a guesser who keeps changing IP
	 * address — shares one budget. The attempt is counted BEFORE the check, so
	 * parallel requests cannot all be "free", and the counter is cleared only
	 * by a correct code.
	 *
	 * The counter lives in wp_options (autoload = no) keyed by account and
	 * time window, and is incremented by a single conditional UPDATE so the
	 * read-limit-and-write happens atomically under a row lock. Concurrent
	 * requests can never push the number of checks past MAX_ATTEMPTS, and no
	 * non-autoloaded rows are left behind: the previous window's row is pruned
	 * when a new window starts, and uninstall drops all bndc_ options.
	 *
	 * @param int      $user_id Account being verified.
	 * @param callable $check   Returns true when the submitted code is right.
	 * @return bool|\WP_Error True/false for the check, or a 429 error when locked.
	 */
	private function guarded_attempt( int $user_id, callable $check ) {
		global $wpdb;

		$window     = (int) floor( time() / self::ATTEMPT_WINDOW );
		$key        = sprintf( 'bndc_2fa_try_%d_%d', $user_id, $window );
		$prev_key   = sprintf( 'bndc_2fa_try_%d_%d', $user_id, $window - 1 );

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery
		$inserted = $wpdb->query( $wpdb->prepare(
			"INSERT IGNORE INTO %i (option_name, option_value, autoload) VALUES (%s, %s, %s)",
			$wpdb->options,
			$key,
			'0',
			'no'
		) );

		if ( false === $inserted ) {
			return $this->rate_limit_error();
		}

		if ( 1 === (int) $inserted ) {
			// One prune per account per window keeps old buckets from piling up.
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery
			$wpdb->delete( $wpdb->options, [ 'option_name' => $prev_key ], [ '%s' ] );
		}

		// Atomic conditional increment: InnoDB locks the single option row and
		// re-checks option_value < MAX_ATTEMPTS on the latest value. Exactly one
		// caller wins each step from 0 up to MAX_ATTEMPTS; everyone else gets 0
		// affected rows and is rate-limited without running the code check.
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery
		$incremented = $wpdb->query( $wpdb->prepare(
			"UPDATE %i SET option_value = CAST(option_value AS UNSIGNED) + 1 WHERE option_name = %s AND CAST(option_value AS UNSIGNED) < %d",
			$wpdb->options,
			$key,
			self::MAX_ATTEMPTS
		) );

		if ( false === $incremented || 1 !== (int) $incremented ) {
			return $this->rate_limit_error();
		}

		if ( (bool) $check() ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery
			$wpdb->delete( $wpdb->options, [ 'option_name' => $key ], [ '%s' ] );
			wp_cache_delete( $key, 'options' );
			delete_transient( 'bndc_2fa_try_' . $user_id );
			return true;
		}

		return false;
	}

	/**
	 * Error returned when an account has used up its 2FA attempt budget.
	 *
	 * @return \WP_Error
	 */
	private function rate_limit_error(): \WP_Error {
		return new \WP_Error(
			'bndc_2fa_rate_limited',
			__( 'Too many attempts. Please wait a few minutes and try again.', 'bandhan-community' ),
			[ 'status' => 429 ]
		);
	}

	/** Verify a submitted code by the user's method, or a one-time backup code. */
	private function verify_code( int $user_id, string $code ): bool {
		if ( 'email' === $this->method_for( $user_id ) ) {
			if ( EmailOtp::verify_consume( $user_id, $code ) ) {
				return true;
			}
		} else {
			$secret = $this->secret_for( $user_id );
			if ( '' !== $secret && Totp::verify( $secret, $code ) ) {
				return true;
			}
		}
		// Backup code fallback (works for either method).
		$hashes = (array) get_user_meta( $user_id, self::META_BACKUP, true );
		$remaining = BackupCodes::consume( $code, $hashes );
		if ( null !== $remaining ) {
			update_user_meta( $user_id, self::META_BACKUP, $remaining );
			do_action( 'bndc_2fa_backup_code_used', $user_id, BackupCodes::count( $remaining ) );
			return true;
		}
		return false;
	}

	// -------------------------------------------------------------------------
	// REST: enrollment
	// -------------------------------------------------------------------------

	public function rest_status( \WP_REST_Request $request ): \WP_REST_Response {
		$uid    = get_current_user_id();
		$hashes = (array) get_user_meta( $uid, self::META_BACKUP, true );
		$user   = get_userdata( $uid );
		return rest_ensure_response( [
			'success' => true,
			'data'    => [
				'active'           => $this->is_active( $uid ),
				'method'           => $this->is_active( $uid ) ? $this->method_for( $uid ) : '',
				'required'         => $this->required_for( $uid ),
				'backup_remaining' => BackupCodes::count( $hashes ),
				'email'            => $user ? $this->mask_email( $user->user_email ) : '',
			],
		] );
	}

	private function mask_email( string $email ): string {
		if ( ! str_contains( $email, '@' ) ) {
			return '';
		}
		[ $name, $domain ] = explode( '@', $email, 2 );
		$masked = strlen( $name ) <= 2 ? substr( $name, 0, 1 ) . '*' : substr( $name, 0, 2 ) . str_repeat( '*', max( 1, strlen( $name ) - 2 ) );
		return $masked . '@' . $domain;
	}

	public function rest_setup( \WP_REST_Request $request ): \WP_REST_Response|\WP_Error {
		$uid = get_current_user_id();
		if ( $this->is_active( $uid ) ) {
			return new \WP_Error( 'bndc_2fa_active', __( 'Two-factor authentication is already enabled.', 'bandhan-community' ), [ 'status' => 409 ] );
		}
		$method = 'email' === ( $request->get_json_params()['method'] ?? '' ) ? 'email' : 'totp';
		update_user_meta( $uid, self::META_PENDING_METHOD, $method );

		if ( 'email' === $method ) {
			// Send a confirmation code to the member's account email.
			$user = get_userdata( $uid );
			if ( $user ) {
				EmailOtp::request( $user, true );
			}
			return rest_ensure_response( [
				'success' => true,
				'data'    => [ 'method' => 'email', 'email' => $user ? $this->mask_email( $user->user_email ) : '' ],
			] );
		}

		$secret = Totp::generate_secret();
		update_user_meta( $uid, self::META_PENDING, $this->protect( $secret ) );

		$user   = get_userdata( $uid );
		$issuer = wp_specialchars_decode( (string) get_bloginfo( 'name' ), ENT_QUOTES );
		$label  = $user ? $user->user_login : (string) $uid;

		return rest_ensure_response( [
			'success' => true,
			'data'    => [
				'method'  => 'totp',
				'secret'  => $secret, // shown once for manual entry
				'otpauth' => Totp::provisioning_uri( $secret, $label, $issuer ),
			],
		] );
	}

	public function rest_confirm( \WP_REST_Request $request ): \WP_REST_Response|\WP_Error {
		$uid    = get_current_user_id();
		$code   = sanitize_text_field( (string) ( $request->get_json_params()['code'] ?? '' ) );
		$method = 'email' === (string) get_user_meta( $uid, self::META_PENDING_METHOD, true ) ? 'email' : 'totp';

		if ( 'email' === $method ) {
			$ok = $this->guarded_attempt( $uid, static fn(): bool => EmailOtp::verify_consume( $uid, $code ) );
			if ( is_wp_error( $ok ) ) {
				return $ok;
			}
			if ( ! $ok ) {
				return new \WP_Error( 'bndc_2fa_bad_code', __( 'That code is not correct or has expired. Check your email and try again.', 'bandhan-community' ), [ 'status' => 422 ] );
			}
			$backup = BackupCodes::generate();
			update_user_meta( $uid, self::META_METHOD, 'email' );
			update_user_meta( $uid, self::META_ENABLED, '1' );
			update_user_meta( $uid, self::META_BACKUP, $backup['hashed'] );
			delete_user_meta( $uid, self::META_PENDING_METHOD );

			do_action( 'bndc_2fa_enabled', $uid );
			return rest_ensure_response( [ 'success' => true, 'data' => [ 'backup_codes' => $backup['plain'] ] ] );
		}

		$pending = $this->unprotect( (string) get_user_meta( $uid, self::META_PENDING, true ) );
		if ( '' === $pending ) {
			return new \WP_Error( 'bndc_2fa_no_pending', __( 'Start setup again — no pending secret was found.', 'bandhan-community' ), [ 'status' => 400 ] );
		}
		$ok = $this->guarded_attempt( $uid, static fn(): bool => Totp::verify( $pending, $code ) );
		if ( is_wp_error( $ok ) ) {
			return $ok;
		}
		if ( ! $ok ) {
			return new \WP_Error( 'bndc_2fa_bad_code', __( 'That code is not correct. Check your authenticator app and try again.', 'bandhan-community' ), [ 'status' => 422 ] );
		}

		// Promote the pending secret + enable, and issue backup codes.
		$backup = BackupCodes::generate();
		update_user_meta( $uid, self::META_SECRET, $this->protect( $pending ) );
		update_user_meta( $uid, self::META_METHOD, 'totp' );
		update_user_meta( $uid, self::META_ENABLED, '1' );
		update_user_meta( $uid, self::META_BACKUP, $backup['hashed'] );
		delete_user_meta( $uid, self::META_PENDING );

		do_action( 'bndc_2fa_enabled', $uid );

		return rest_ensure_response( [
			'success' => true,
			'data'    => [ 'backup_codes' => $backup['plain'] ],
		] );
	}

	public function rest_disable( \WP_REST_Request $request ): \WP_REST_Response|\WP_Error {
		$uid  = get_current_user_id();
		$code = sanitize_text_field( (string) ( $request->get_json_params()['code'] ?? '' ) );

		// Require a current code (or backup code) to disable, so a hijacked
		// live session can't silently remove 2FA.
		if ( $this->is_active( $uid ) ) {
			$ok = $this->guarded_attempt( $uid, fn(): bool => $this->verify_code( $uid, $code ) );
			if ( is_wp_error( $ok ) ) {
				return $ok;
			}
			if ( ! $ok ) {
				return new \WP_Error( 'bndc_2fa_bad_code', __( 'Enter a current code to turn off two-factor authentication.', 'bandhan-community' ), [ 'status' => 422 ] );
			}
		}

		$this->clear_user_2fa( $uid );
		do_action( 'bndc_2fa_disabled', $uid );

		return rest_ensure_response( [ 'success' => true ] );
	}

	public function rest_regenerate_backup( \WP_REST_Request $request ): \WP_REST_Response|\WP_Error {
		$uid = get_current_user_id();
		if ( ! $this->is_active( $uid ) ) {
			return new \WP_Error( 'bndc_2fa_inactive', __( 'Two-factor authentication is not enabled.', 'bandhan-community' ), [ 'status' => 400 ] );
		}

		// Same rule as turning 2FA off: a hijacked live session must not be
		// able to mint fresh second factors without a current code.
		$params = $request->get_json_params();
		$code   = sanitize_text_field( (string) ( is_array( $params ) ? ( $params['code'] ?? '' ) : '' ) );

		// Email-code members have no app to read a code from: send one (the
		// resend cooldown inside EmailOtp::request() limits repeated mails).
		if ( '' === $code && 'email' === $this->method_for( $uid ) ) {
			$user = get_userdata( $uid );
			if ( $user ) {
				EmailOtp::request( $user );
			}
			return new \WP_Error( 'bndc_2fa_code_sent', __( 'We emailed you a code. Enter it to create new backup codes.', 'bandhan-community' ), [ 'status' => 422 ] );
		}

		if ( '' === $code ) {
			return new \WP_Error( 'bndc_2fa_bad_code', __( 'Enter a current code to create new backup codes.', 'bandhan-community' ), [ 'status' => 422 ] );
		}
		$ok = $this->guarded_attempt( $uid, fn(): bool => $this->verify_code( $uid, $code ) );
		if ( is_wp_error( $ok ) ) {
			return $ok;
		}
		if ( ! $ok ) {
			return new \WP_Error( 'bndc_2fa_bad_code', __( 'Enter a current code to create new backup codes.', 'bandhan-community' ), [ 'status' => 422 ] );
		}

		$backup = BackupCodes::generate();
		update_user_meta( $uid, self::META_BACKUP, $backup['hashed'] );
		return rest_ensure_response( [ 'success' => true, 'data' => [ 'backup_codes' => $backup['plain'] ] ] );
	}

	// -------------------------------------------------------------------------
	// wp-login.php field
	// -------------------------------------------------------------------------

	/**
	 * Add a 2FA code field to the native login form. It's always present but
	 * only meaningful when the account has 2FA — WordPress re-renders the form
	 * with our 'bndc_2fa_required' error message, prompting the user to fill it.
	 */
	public function render_login_field(): void {
		$val = isset( $_POST['bndc_2fa_code'] ) ? esc_attr( sanitize_text_field( wp_unslash( (string) $_POST['bndc_2fa_code'] ) ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Missing
		echo '<p class="bc-2fa-login-field"><label for="bndc_2fa_code">' . esc_html__( 'Two-factor code (if enabled)', 'bandhan-community' ) . '<br />';
		echo '<input type="text" name="bndc_2fa_code" id="bndc_2fa_code" class="input" value="' . esc_attr( $val ) . '" autocomplete="one-time-code" inputmode="numeric" /></label></p>';
	}

	// -------------------------------------------------------------------------
	// Admin reset + GDPR + settings panel
	// -------------------------------------------------------------------------

	/**
	 * Show a "Reset two-factor" control on another user's edit screen when
	 * they have 2FA active (admin lost-device support).
	 *
	 * @param \WP_User $user
	 */
	public function render_admin_reset_button( $user ): void {
		if ( ! current_user_can( 'manage_options' ) || ! $user instanceof \WP_User ) {
			return;
		}
		if ( ! $this->is_active( (int) $user->ID ) ) {
			return;
		}
		echo '<h2>' . esc_html__( 'Bandhan Community — Two-factor authentication', 'bandhan-community' ) . '</h2>';
		echo '<table class="form-table"><tr><th>' . esc_html__( 'Status', 'bandhan-community' ) . '</th><td>';
		echo '<p>' . esc_html__( 'This member has two-factor authentication enabled.', 'bandhan-community' ) . '</p>';
		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">';
		wp_nonce_field( 'bndc_2fa_reset' );
		echo '<input type="hidden" name="action" value="bndc_2fa_reset">';
		echo '<input type="hidden" name="user_id" value="' . esc_attr( (string) $user->ID ) . '">';
		echo '<button type="submit" class="button" onclick="return confirm(' . esc_attr( wp_json_encode( __( 'Reset this member\'s two-factor authentication? They will need to set it up again.', 'bandhan-community' ) ) ) . ')">' . esc_html__( 'Reset two-factor', 'bandhan-community' ) . '</button>';
		echo '</form></td></tr></table>';
	}

	public function handle_admin_reset(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'Access denied.', 'bandhan-community' ) );
		}
		check_admin_referer( 'bndc_2fa_reset' );
		$user_id = isset( $_POST['user_id'] ) ? (int) $_POST['user_id'] : 0;
		if ( $user_id ) {
			$this->clear_user_2fa( $user_id );
			do_action( 'bndc_2fa_admin_reset', $user_id );
		}
		wp_safe_redirect( wp_get_referer() ?: admin_url() );
		exit;
	}

	public function erase_user_2fa( int $user_id ): void {
		$this->clear_user_2fa( $user_id );
	}

	private function clear_user_2fa( int $user_id ): void {
		foreach ( [ self::META_ENABLED, self::META_METHOD, self::META_SECRET, self::META_PENDING, self::META_PENDING_METHOD, self::META_BACKUP ] as $key ) {
			delete_user_meta( $user_id, $key );
		}
	}

	/**
	 * Render the enrollment panel inside Settings → Security. Self-contained
	 * Alpine island with its own REST calls (bndc_settings_security_extra
	 * convention), so it never touches the settings form's own state.
	 */
	public function render_settings_panel(): void {
		if ( ! is_user_logged_in() ) {
			return;
		}
		$tpl = BNDC_PLUGIN_DIR . 'public/views/settings/two-factor.php';
		if ( is_readable( $tpl ) ) {
			include $tpl;
		}
	}
}
