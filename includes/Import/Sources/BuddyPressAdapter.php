<?php
/**
 * BuddyPressAdapter — the reference source adapter.
 *
 * Holds the schema knowledge that used to be constants inside SchemaProbe. The
 * importers are unchanged: they still read these tables directly, because
 * BuddyPress's column meanings are the ones they were written against. What
 * moves here is *which* tables and *which* columns, so a second source can
 * answer those questions differently without any importer knowing.
 *
 * The table map below was captured from a live BuddyPress 14.5.2 install rather
 * than written from memory — every column named in REQUIRED was confirmed
 * present in the real DDL.
 *
 * @package BandhanCommunity\Import
 * @since   1.0.0
 */

declare( strict_types=1 );

namespace BandhanCommunity\Import\Sources;

defined( 'ABSPATH' ) || exit;

use BandhanCommunity\Import\Canonical;
use BandhanCommunity\Import\Reader;
use BandhanCommunity\Import\SourceAdapter;
use BandhanCommunity\Import\SourceInfo;

class BuddyPressAdapter implements SourceAdapter {

	/**
	 * Logical name => real table, minus the prefix.
	 *
	 * @var array<string,string>
	 */
	protected const TABLES = [
		'activity'            => 'bp_activity',
		'activity_meta'       => 'bp_activity_meta',
		'groups'              => 'bp_groups',
		'group_members'       => 'bp_groups_members',
		'group_meta'          => 'bp_groups_groupmeta',
		'friends'             => 'bp_friends',
		'messages'            => 'bp_messages_messages',
		'message_recipients'  => 'bp_messages_recipients',
		'xprofile_groups'     => 'bp_xprofile_groups',
		'xprofile_fields'     => 'bp_xprofile_fields',
		'xprofile_data'       => 'bp_xprofile_data',
		'notifications'       => 'bp_notifications',
	];

	/**
	 * Columns each logical table must have.
	 *
	 * Minimal on purpose: naming a column here makes it mandatory and can block
	 * a whole step, so only genuinely-read columns belong. Extras are always
	 * fine — that is how one adapter spans several versions of its platform,
	 * and how it tolerates a fork that adds columns.
	 *
	 * @var array<string,string[]>
	 */
	protected const REQUIRED = [
		'activity'           => [ 'id', 'user_id', 'component', 'type', 'content', 'item_id', 'secondary_item_id', 'date_recorded', 'hide_sitewide' ],
		'groups'             => [ 'id', 'creator_id', 'name', 'slug', 'description', 'status', 'date_created' ],
		'group_members'      => [ 'id', 'group_id', 'user_id', 'is_admin', 'is_mod', 'is_confirmed', 'is_banned', 'date_modified' ],
		'friends'            => [ 'id', 'initiator_user_id', 'friend_user_id', 'is_confirmed', 'date_created' ],
		'messages'           => [ 'id', 'thread_id', 'sender_id', 'subject', 'message', 'date_sent' ],
		'message_recipients' => [ 'id', 'user_id', 'thread_id', 'is_deleted' ],
		'xprofile_groups'    => [ 'id', 'name', 'group_order' ],
		'xprofile_fields'    => [ 'id', 'group_id', 'parent_id', 'type', 'name', 'description', 'is_required', 'field_order' ],
		'xprofile_data'      => [ 'id', 'field_id', 'user_id', 'value' ],
		'notifications'      => [ 'id', 'user_id', 'item_id', 'secondary_item_id', 'component_name', 'component_action', 'date_notified', 'is_new' ],
	];

	/** Which logical tables each step needs before it may run. */
	protected const STEP_TABLES = [
		Canonical::PROFILE_FIELDS => [ 'xprofile_fields' ],
		Canonical::PROFILE_VALUES => [ 'xprofile_fields', 'xprofile_data' ],
		Canonical::GROUPS         => [ 'groups' ],
		Canonical::GROUP_MEMBERS  => [ 'groups', 'group_members' ],
		Canonical::FRIENDSHIPS    => [ 'friends' ],
		Canonical::ACTIVITIES     => [ 'activity' ],
		Canonical::COMMENTS       => [ 'activity' ],
		Canonical::MESSAGES       => [ 'messages', 'message_recipients' ],
		Canonical::NOTIFICATIONS  => [ 'notifications' ],
	];

	/** Resolved prefix; '' means "looked and found nothing". */
	private ?string $prefix = null;

	public function id(): string {
		return 'buddypress';
	}

	public function label(): string {
		return __( 'BuddyPress', 'bandhan-community' );
	}

	/**
	 * Lowest priority, deliberately.
	 *
	 * Every fork of BuddyPress has BuddyPress's tables, so this adapter would
	 * happily claim a BuddyBoss site. Running last means a fork gets to
	 * identify itself first and this becomes the fallback it should be.
	 */
	public function detect_priority(): int {
		return 0;
	}

	public function detect(): ?SourceInfo {
		$prefix = $this->prefix();

		if ( null === $prefix ) {
			return null;
		}

		return new SourceInfo(
			$this->id(),
			$this->label(),
			$prefix,
			defined( 'BP_VERSION' ) ? BP_VERSION : null,
			[ 'components' => get_option( 'bp-active-components', [] ) ]
		);
	}

	/**
	 * Locate the source tables.
	 *
	 * Works purely from table presence — the plugin does not need to still be
	 * active, which matters because people routinely deactivate the old plugin
	 * before migrating and would otherwise be told there is nothing to import.
	 *
	 * Both the network base prefix and the blog prefix are tried: BuddyPress
	 * installs on the base prefix by default, but single-site and some
	 * multisite configurations use the blog prefix.
	 */
	protected function prefix(): ?string {
		if ( null !== $this->prefix ) {
			return '' === $this->prefix ? null : $this->prefix;
		}

		global $wpdb;

		// Activity first, then groups: activity is core, but a site that
		// disabled and dropped it may still have everything else.
		foreach ( [ 'bp_activity', 'bp_groups', 'bp_xprofile_fields' ] as $probe ) {
			foreach ( array_unique( [ $wpdb->base_prefix, $wpdb->prefix ] ) as $candidate ) {
				$table = $candidate . $probe;
				$found = $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( $table ) ) );

				if ( $found === $table ) {
					$this->prefix = (string) $candidate;
					return $this->prefix;
				}
			}
		}

		$this->prefix = '';

		return null;
	}

	public function supports(): array {
		return array_keys( static::STEP_TABLES );
	}

	/** Logical tables a step depends on. */
	public function step_tables( string $step ): array {
		return static::STEP_TABLES[ $step ] ?? [];
	}

	public function table( string $logical ): ?string {
		$name   = static::TABLES[ $logical ] ?? null;
		$prefix = $this->prefix();

		return ( null === $name || null === $prefix ) ? null : $prefix . $name;
	}

	public function required_columns( string $logical ): array {
		return static::REQUIRED[ $logical ] ?? [];
	}

	/**
	 * No custom readers: the existing importers already read these tables with
	 * these column meanings. See the interface docblock for when one is needed.
	 */
	public function reader( string $step ): ?Reader {
		return null;
	}
}
