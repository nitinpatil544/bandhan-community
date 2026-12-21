<?php
/**
 * EmailOtp — email-delivered one-time codes, a secondary 2FA method.
 *
 * Unlike TOTP there is no stored secret: at login a 6-digit code is
 * generated on demand, its hash saved in a short-lived transient, and the
 * code emailed via the site's normal wp_mail path (no external service). A
 * cooldown prevents duplicate sends when a login is submitted twice, and the
 * whole thing is rate-limited by the caller.
 *
 * Weaker than TOTP (an attacker who controls the inbox is in), so it's
 * offered as an opt-in alternative, never the default.
 *
 * @package BandhanCommunity\Modules\TwoFactor
 */

declare( strict_types=1 );

namespace BandhanCommunity\Modules\TwoFactor;

defined( 'ABSPATH' ) || exit;

use BandhanCommunity\Email\EmailTemplate;

final class EmailOtp {

	private const TTL      = 600; // code validity, seconds (10 min)
	private const COOLDOWN = 45;  // min seconds between sends
	private const MAX_MISSES = 5; // wrong guesses before the emailed code is discarded

	private static function code_key( int $user_id ): string {
		return 'bndc_2fa_otp_' . $user_id;
	}
	private static function miss_key( int $user_id ): string {
		return 'bndc_2fa_otp_miss_' . $user_id;
	}

	private static function cooldown_key( int $user_id ): string {
		return 'bndc_2fa_otp_cd_' . $user_id;
	}

	/**
	 * Ensure a valid code exists for the user and has been emailed. If a code
	 * is still valid and within the cooldown window, this reuses it instead of
	 * generating/sending a new one (so a double-submitted login doesn't spam).
	 *
	 * @param \WP_User $user
	 * @param bool     $force Force a fresh code + resend (ignores cooldown).
	 * @return bool Whether a code is available (true even if reused).
	 */
	public static function request( \WP_User $user, bool $force = false ): bool {
		$uid = (int) $user->ID;

		$has_code = (bool) get_transient( self::code_key( $uid ) );
		$cooling  = (bool) get_transient( self::cooldown_key( $uid ) );

		if ( $has_code && $cooling && ! $force ) {
			return true; // Reuse the code already sent; stay quiet.
		}

		$code = str_pad( (string) wp_rand( 0, 999999 ), 6, '0', STR_PAD_LEFT );
		set_transient( self::code_key( $uid ), wp_hash( $code ), self::TTL );
		delete_transient( self::miss_key( $uid ) );
		set_transient( self::cooldown_key( $uid ), '1', self::COOLDOWN );

		return self::send( $user, $code );
	}

	/**
	 * Verify a submitted code and consume it on success.
	 */
	public static function verify_consume( int $user_id, string $code ): bool {
		$code = preg_replace( '/\D/', '', $code );
		if ( '' === $code ) {
			return false;
		}
		$stored = (string) get_transient( self::code_key( $user_id ) );
		if ( '' === $stored ) {
			return false;
		}
		if ( hash_equals( $stored, wp_hash( $code ) ) ) {
			delete_transient( self::code_key( $user_id ) );
			delete_transient( self::cooldown_key( $user_id ) );
			delete_transient( self::miss_key( $user_id ) );
			return true;
		}

		// A wrong guess: after a few of them the emailed code is thrown away,
		// so it cannot be brute-forced however the attempts arrive.
		$misses = (int) get_transient( self::miss_key( $user_id ) ) + 1;
		if ( $misses >= self::MAX_MISSES ) {
			delete_transient( self::code_key( $user_id ) );
			delete_transient( self::miss_key( $user_id ) );
		} else {
			set_transient( self::miss_key( $user_id ), $misses, self::TTL );
		}
		return false;
	}

	private static function send( \WP_User $user, string $code ): bool {
		$site = wp_specialchars_decode( (string) get_bloginfo( 'name' ), ENT_QUOTES );

		$subject = sprintf(
			/* translators: %s: site name */
			__( 'Your %s login code', 'bandhan-community' ),
			$site
		);
		$minutes = (int) ( self::TTL / 60 );

		$default_body = sprintf(
			/* translators: 1: display name, 2: 6-digit code, 3: minutes valid */
			__( "Hi %1\$s,\n\nYour login verification code is: %2\$s\n\nIt expires in %3\$d minutes. If you didn't try to log in, you can ignore this email.", 'bandhan-community' ),
			$user->display_name,
			$code,
			$minutes
		);

		/**
		 * Filter the 2FA email code message before sending.
		 *
		 * @since 1.0.0
		 * @param string   $body The email body.
		 * @param \WP_User $user The recipient.
		 * @param string   $code The code (already in $body — for custom templates).
		 */
		$body = (string) apply_filters( 'bndc_2fa_email_body', $default_body, $user, $code );

		// A site that has customised this message through the filter gets exactly
		// what it asked for, sent the way it always was. Wrapping someone's own
		// copy in our HTML shell would silently change their output, so the
		// branded version is only used when the message is still the default.
		if ( $body !== $default_body ) {
			return (bool) wp_mail( $user->user_email, $subject, $body );
		}

		$card = EmailTemplate::simple_card(
			__( 'Your login code', 'bandhan-community' ),
			[
				sprintf(
					/* translators: %s: display name */
					__( 'Hi %s,', 'bandhan-community' ),
					$user->display_name
				),
			]
		);
		$card .= EmailTemplate::code_block( $code );
		$card .= sprintf(
			'<p style="margin:0;font-size:14px;line-height:1.6;color:#4B5563;">%s</p>',
			esc_html( sprintf(
				/* translators: %d: minutes valid */
				__( "It expires in %d minutes. If you didn't try to log in, you can ignore this email.", 'bandhan-community' ),
				$minutes
			) )
		);

		return EmailTemplate::send(
			$user->user_email,
			$subject,
			EmailTemplate::render(
				$subject,
				$card,
				// Deliberately not the notification-settings footer: a login code
				// is a security email and cannot be switched off.
				__( 'This is an automated security email. You cannot unsubscribe from login codes.', 'bandhan-community' )
			),
			$default_body
		);
	}
}
