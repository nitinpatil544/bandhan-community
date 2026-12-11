<?php
/**
 * Totp — RFC 6238 time-based one-time passwords, implemented in pure PHP.
 *
 * No external service or library: authenticator-app codes (Google
 * Authenticator, Authy, 1Password, …) are generated locally so this works
 * offline and satisfies the WordPress.org "no third-party services for core
 * functionality" guideline.
 *
 * @package BandhanCommunity\Modules\TwoFactor
 */

declare( strict_types=1 );

namespace BandhanCommunity\Modules\TwoFactor;

defined( 'ABSPATH' ) || exit;

final class Totp {

	private const PERIOD = 30;   // seconds per code
	private const DIGITS = 6;
	private const ALGO   = 'sha1';

	/**
	 * Generate a new base32 secret (default 20 bytes = 160 bits, per RFC 4226).
	 */
	public static function generate_secret( int $bytes = 20 ): string {
		$random = function_exists( 'random_bytes' ) ? random_bytes( $bytes ) : self::fallback_bytes( $bytes );
		return self::base32_encode( $random );
	}

	/**
	 * The current TOTP code for a base32 secret at a given time.
	 *
	 * @param string   $secret Base32 secret.
	 * @param int|null $time   Unix time (defaults to now).
	 */
	public static function code( string $secret, ?int $time = null ): string {
		$time    = $time ?? time();
		$counter = (int) floor( $time / self::PERIOD );
		return self::hotp( $secret, $counter );
	}

	/**
	 * Verify a user-supplied code against the secret, allowing a small clock
	 * drift window (±$window periods, default ±1 = 30s either side).
	 *
	 * @param string $secret Base32 secret.
	 * @param string $code   User-entered code.
	 * @param int    $window Drift tolerance in periods.
	 */
	public static function verify( string $secret, string $code, int $window = 1 ): bool {
		$code = preg_replace( '/\D/', '', $code );
		if ( '' === $code || strlen( $code ) !== self::DIGITS ) {
			return false;
		}
		$counter = (int) floor( time() / self::PERIOD );
		for ( $i = -$window; $i <= $window; $i++ ) {
			if ( hash_equals( self::hotp( $secret, $counter + $i ), $code ) ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * Build the otpauth:// provisioning URI an authenticator app scans.
	 *
	 * @param string $secret Base32 secret.
	 * @param string $label  Account label, e.g. "user@example.com".
	 * @param string $issuer Site name.
	 */
	public static function provisioning_uri( string $secret, string $label, string $issuer ): string {
		$query = http_build_query( [
			'secret'    => $secret,
			'issuer'    => $issuer,
			'algorithm' => strtoupper( self::ALGO ),
			'digits'    => self::DIGITS,
			'period'    => self::PERIOD,
		] );
		return 'otpauth://totp/' . rawurlencode( $issuer . ':' . $label ) . '?' . $query;
	}

	// -------------------------------------------------------------------------
	// Internals
	// -------------------------------------------------------------------------

	/** HOTP (RFC 4226): counter-based code, used by TOTP per 30s step. */
	private static function hotp( string $secret, int $counter ): string {
		$key = self::base32_decode( $secret );
		// 8-byte big-endian counter.
		$bin = pack( 'N*', 0 ) . pack( 'N*', $counter );
		$hash = hash_hmac( self::ALGO, $bin, $key, true );

		$offset = ord( $hash[ strlen( $hash ) - 1 ] ) & 0x0F;
		$part   = substr( $hash, $offset, 4 );
		$value  = ( ( ord( $part[0] ) & 0x7F ) << 24 )
			| ( ( ord( $part[1] ) & 0xFF ) << 16 )
			| ( ( ord( $part[2] ) & 0xFF ) << 8 )
			| ( ord( $part[3] ) & 0xFF );

		$otp = $value % ( 10 ** self::DIGITS );
		return str_pad( (string) $otp, self::DIGITS, '0', STR_PAD_LEFT );
	}

	private const B32_ALPHABET = 'ABCDEFGHIJKLMNOPQRSTUVWXYZ234567';

	public static function base32_encode( string $data ): string {
		if ( '' === $data ) {
			return '';
		}
		$bits = '';
		foreach ( str_split( $data ) as $char ) {
			$bits .= str_pad( decbin( ord( $char ) ), 8, '0', STR_PAD_LEFT );
		}
		$out = '';
		foreach ( str_split( $bits, 5 ) as $chunk ) {
			$chunk = str_pad( $chunk, 5, '0', STR_PAD_RIGHT );
			$out  .= self::B32_ALPHABET[ bindec( $chunk ) ];
		}
		return $out;
	}

	public static function base32_decode( string $b32 ): string {
		$b32 = strtoupper( preg_replace( '/[^A-Z2-7]/', '', $b32 ) );
		if ( '' === $b32 ) {
			return '';
		}
		$bits = '';
		foreach ( str_split( $b32 ) as $char ) {
			$bits .= str_pad( decbin( strpos( self::B32_ALPHABET, $char ) ), 5, '0', STR_PAD_LEFT );
		}
		$out = '';
		foreach ( str_split( $bits, 8 ) as $byte ) {
			if ( 8 === strlen( $byte ) ) {
				$out .= chr( bindec( $byte ) );
			}
		}
		return $out;
	}

	/** Last-resort randomness if random_bytes() is unavailable (very old PHP). */
	private static function fallback_bytes( int $bytes ): string {
		$out = '';
		for ( $i = 0; $i < $bytes; $i++ ) {
			$out .= chr( wp_rand( 0, 255 ) );
		}
		return $out;
	}
}
