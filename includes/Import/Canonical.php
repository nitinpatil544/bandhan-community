<?php
/**
 * Canonical — the record shapes readers produce and writers consume.
 *
 * Deliberately narrow. A canonical format that models everything every platform
 * can express is a format nobody can implement and nobody can validate; this
 * one models only what Bandhan Community can actually store. Anything a source has
 * that we cannot keep is reported as skipped rather than carried around in a
 * field no writer reads — the plugin already has a habit of values written and
 * never read, and this is a good place not to add another.
 *
 * Parent references are `*_source_id`, never resolved ids. Resolution happens
 * at write time through ImportMap, which is what lets a comment find its
 * activity and an activity find its group without the reader knowing anything
 * about our tables.
 *
 * @package BandhanCommunity\Import
 * @since   1.0.0
 */

declare( strict_types=1 );

namespace BandhanCommunity\Import;

defined( 'ABSPATH' ) || exit;

final class Canonical {

	// Step ids. Also the object_type recorded in bndc_import_map, so they are
	// part of the on-disk format and must not be renamed casually.
	public const PROFILE_FIELDS = 'profile_fields';
	public const PROFILE_VALUES = 'profile_values';
	public const GROUPS         = 'groups';
	public const GROUP_MEMBERS  = 'group_members';
	public const FRIENDSHIPS    = 'friendships';
	public const ACTIVITIES     = 'activities';
	public const COMMENTS       = 'comments';
	public const MESSAGES       = 'messages';
	public const NOTIFICATIONS  = 'notifications';
	public const MEDIA          = 'media';

	/**
	 * Required keys per record type.
	 *
	 * Validated on the way out of a reader rather than trusted, because a
	 * missing key here surfaces as a confusing SQL error several layers later —
	 * by which time the batch has already written some rows and the failure is
	 * expensive to interpret.
	 *
	 * @var array<string,string[]>
	 */
	public const REQUIRED = [
		self::PROFILE_FIELDS => [ 'source_id', 'name', 'type' ],
		self::PROFILE_VALUES => [ 'source_id', 'field_source_id', 'user_id', 'value' ],
		self::GROUPS         => [ 'source_id', 'name', 'creator_id' ],
		self::GROUP_MEMBERS  => [ 'source_id', 'group_source_id', 'user_id' ],
		self::FRIENDSHIPS    => [ 'source_id', 'initiator_id', 'friend_id' ],
		self::ACTIVITIES     => [ 'source_id', 'user_id', 'content' ],
		self::COMMENTS       => [ 'source_id', 'user_id', 'content', 'parent_source_id' ],
		self::MESSAGES       => [ 'source_id', 'thread_source_id', 'sender_id', 'body' ],
		self::NOTIFICATIONS  => [ 'source_id', 'user_id', 'type' ],
		self::MEDIA          => [ 'source_id', 'user_id', 'attachment_id' ],
	];

	/**
	 * Vocabularies the writers understand.
	 *
	 * A reader maps its platform's words onto these. Anything outside the list
	 * is corrected to the fallback rather than written through: an unknown
	 * visibility reaching the database as a literal would either be rejected by
	 * the ENUM or, worse, silently stored as '' and render as public.
	 *
	 * @var array<string,array{values:string[],fallback:string}>
	 */
	public const VOCAB = [
		// Deliberately the safest value, not the commonest. A group whose
		// visibility could not be mapped becomes private, because guessing
		// "public" would publish something that was not public before.
		'group_visibility'  => [ 'values' => [ 'public', 'private', 'hidden' ],            'fallback' => 'private' ],
		'group_role'        => [ 'values' => [ 'member', 'moderator', 'admin' ],           'fallback' => 'member' ],
		'group_status'      => [ 'values' => [ 'active', 'banned', 'invited', 'pending' ], 'fallback' => 'active' ],
		'friendship_status' => [ 'values' => [ 'pending', 'accepted' ],                    'fallback' => 'pending' ],
		// Same principle: an unmappable post privacy becomes private, not public.
		'activity_privacy'  => [ 'values' => [ 'public', 'friends', 'private' ],           'fallback' => 'private' ],
	];

	/**
	 * Whether a record carries everything its type requires.
	 *
	 * @param array<string,mixed> $record
	 * @return string[] Missing keys; empty means valid.
	 */
	public static function missing_keys( string $type, array $record ): array {
		$missing = [];

		foreach ( self::REQUIRED[ $type ] ?? [] as $key ) {
			// array_key_exists, not isset: null is a real value for some
			// optional-but-required-to-be-present keys, and isset() would
			// report those as missing.
			if ( ! array_key_exists( $key, $record ) ) {
				$missing[] = $key;
			}
		}

		return $missing;
	}

	/**
	 * Coerce a value into one of our vocabularies.
	 *
	 * @param string $vocab One of the VOCAB keys.
	 */
	public static function term( string $vocab, mixed $value ): string {
		$spec = self::VOCAB[ $vocab ] ?? null;

		if ( ! $spec ) {
			return (string) $value;
		}

		$value = is_string( $value ) ? strtolower( trim( $value ) ) : '';

		return in_array( $value, $spec['values'], true ) ? $value : $spec['fallback'];
	}

	/**
	 * Normalise a source datetime.
	 *
	 * Every platform here inherits MySQL's '0000-00-00 00:00:00' for "unset",
	 * which strict mode refuses on insert. Substituting the current time is a
	 * lie, but a small and visible one; refusing the row would lose content
	 * whose only fault is a missing timestamp.
	 */
	public static function date( mixed $value ): string {
		$value = is_string( $value ) ? trim( $value ) : '';

		if ( '' === $value || str_starts_with( $value, '0000-00-00' ) ) {
			return current_time( 'mysql', true );
		}

		return $value;
	}
}
