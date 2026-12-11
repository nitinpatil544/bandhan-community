<?php
/**
 * FieldPrivacy — decides whether a viewer may see a field value.
 *
 * Levels (most → least visible): public, members, friends, private, admin.
 * The effective level is the member's per-value override when the field
 * allows it (and the site enables member overrides), else the field default.
 *
 * "friends" is future-ready by design: when the Friends module is enabled it
 * checks a real friendship; when it isn't, it degrades to members-only.
 *
 * @package BandhanCommunity\Modules\Profile\Fields
 */

declare( strict_types=1 );

namespace BandhanCommunity\Modules\Profile\Fields;

defined( 'ABSPATH' ) || exit;

class FieldPrivacy {

	/**
	 * Effective privacy level for a value.
	 */
	public function effective_level( object $field, ?string $value_privacy ): string {
		$member_override_ok = $field->member_privacy && (bool) get_option( 'bndc_pf_member_privacy_enabled', true );

		$level = ( $member_override_ok && $value_privacy && in_array( $value_privacy, FieldRepository::PRIVACY_LEVELS, true ) )
			? $value_privacy
			: $field->privacy;

		return $level;
	}

	/**
	 * Whether $viewer_id may see $owner_id's value for $field.
	 */
	public function can_view( object $field, ?string $value_privacy, int $owner_id, int $viewer_id ): bool {
		// Owners and site admins always see everything (admins need to
		// moderate; owners need to review their own data).
		if ( $viewer_id && ( $viewer_id === $owner_id || user_can( $viewer_id, 'manage_options' ) ) ) {
			$can = true;
		} else {
			$can = match ( $this->effective_level( $field, $value_privacy ) ) {
				'public'  => true,
				'members' => $viewer_id > 0,
				'friends' => $viewer_id > 0 && $this->is_friend_or_member_fallback( $owner_id, $viewer_id ),
				default   => false, // private / admin.
			};
		}

		/**
		 * Filter whether a viewer can see a profile field value.
		 *
		 * @since 1.9.0
		 * @param bool    $can           Computed decision.
		 * @param object  $field         Field definition.
		 * @param ?string $value_privacy Member override (null = none).
		 * @param int     $owner_id      Profile owner.
		 * @param int     $viewer_id     Viewer (0 = guest).
		 */
		return (bool) apply_filters( 'bndc_profile_field_can_view', $can, $field, $value_privacy, $owner_id, $viewer_id );
	}

	private function is_friend_or_member_fallback( int $owner_id, int $viewer_id ): bool {
		if ( function_exists( 'bndc_is_module_enabled' )
			&& bndc_is_module_enabled( 'friends' )
			&& class_exists( \BandhanCommunity\Modules\Friends\FriendRepository::class )
		) {
			return ( new \BandhanCommunity\Modules\Friends\FriendRepository() )->are_friends( $owner_id, $viewer_id );
		}
		// Friends module off: degrade to members-only (viewer is logged in
		// by the time this runs) so the value doesn't silently disappear.
		return true;
	}
}
