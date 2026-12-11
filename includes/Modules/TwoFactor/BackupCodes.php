<?php
/**
 * BackupCodes — one-time recovery codes for 2FA (lost-device fallback).
 *
 * Codes are shown to the member exactly once at generation; only their
 * hashes are stored, and each is consumed (removed) on use.
 *
 * @package BandhanCommunity\Modules\TwoFactor
 */

declare( strict_types=1 );

namespace BandhanCommunity\Modules\TwoFactor;

defined( 'ABSPATH' ) || exit;

final class BackupCodes {

	private const COUNT  = 10;
	private const LENGTH = 10; // characters per code (base32, unambiguous)

	/** Characters used in codes — no 0/1/O/I to avoid transcription errors. */
	private const ALPHABET = 'ABCDEFGHJKLMNPQRSTUVWXYZ23456789';

	/**
	 * Generate a fresh set of plaintext codes (to display once) plus their
	 * hashes (to store). Returns [ 'plain' => string[], 'hashed' => string[] ].
	 *
	 * @return array{plain: string[], hashed: string[]}
	 */
	public static function generate(): array {
		$plain  = [];
		$hashed = [];
		for ( $i = 0; $i < self::COUNT; $i++ ) {
			$code     = self::random_code();
			$plain[]  = self::format( $code );
			$hashed[] = self::hash( $code );
		}
		return [ 'plain' => $plain, 'hashed' => $hashed ];
	}

	/**
	 * Verify a user-entered backup code against the stored hashes; on a match,
	 * returns the remaining hashes with the used one removed (caller persists
	 * them). Returns null when no code matches.
	 *
	 * @param string   $input        Code the user typed (formatting ignored).
	 * @param string[] $stored_hashes Current stored hashes.
	 * @return string[]|null Remaining hashes on success, null on failure.
	 */
	public static function consume( string $input, array $stored_hashes ): ?array {
		$normalised = self::normalise( $input );
		if ( '' === $normalised ) {
			return null;
		}
		foreach ( $stored_hashes as $index => $hash ) {
			if ( is_string( $hash ) && password_verify( $normalised, $hash ) ) {
				unset( $stored_hashes[ $index ] );
				return array_values( $stored_hashes );
			}
		}
		return null;
	}

	public static function count( array $stored_hashes ): int {
		return count( array_filter( $stored_hashes, 'is_string' ) );
	}

	// -------------------------------------------------------------------------

	private static function random_code(): string {
		$max  = strlen( self::ALPHABET ) - 1;
		$code = '';
		for ( $i = 0; $i < self::LENGTH; $i++ ) {
			$idx   = function_exists( 'random_int' ) ? random_int( 0, $max ) : wp_rand( 0, $max );
			$code .= self::ALPHABET[ $idx ];
		}
		return $code;
	}

	/** Display formatting: XXXXX-XXXXX. */
	private static function format( string $code ): string {
		return implode( '-', str_split( $code, 5 ) );
	}

	/** Strip formatting + uppercase for comparison. */
	private static function normalise( string $input ): string {
		return strtoupper( preg_replace( '/[^A-Za-z0-9]/', '', $input ) );
	}

	private static function hash( string $code ): string {
		return password_hash( $code, PASSWORD_DEFAULT );
	}
}
