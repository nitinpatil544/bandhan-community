<?php
/**
 * NotificationsImporter — bp_notifications → bndc_notifications.
 *
 * Schema confirmed against live installs of BuddyPress 14.5.2 and BuddyBoss
 * Platform 3.4.4: id, user_id, item_id, secondary_item_id, component_name,
 * component_action, date_notified, is_new.
 *
 * The interesting part is the type mapping. BuddyPress describes a notification
 * with a (component_name, component_action) pair; we use a single `type`
 * string. Only pairs with a real equivalent are mapped — an unrecognised pair
 * is skipped and counted, never invented. A notification is a promise that
 * clicking it takes you somewhere; importing one whose meaning we guessed
 * produces a link into nothing, which is worse than the notification simply not
 * being there.
 *
 * @package BandhanCommunity\Import
 * @since   1.0.0
 */

declare( strict_types=1 );

namespace BandhanCommunity\Import\Importers;

defined( 'ABSPATH' ) || exit;

use BandhanCommunity\Import\AbstractImporter;
use BandhanCommunity\Import\Canonical;
use BandhanCommunity\Modules\Notifications\NotificationsModule;

class NotificationsImporter extends AbstractImporter {

	/**
	 * (component_name, component_action) → how to rebuild the notification.
	 *
	 * Keyed "component:action". Each entry says three things:
	 *
	 *   type   Our notification type. Every value here must be a type the
	 *          plugin actually dispatches — see $this->known_types(), which
	 *          enforces it at run time rather than trusting this list.
	 *   object What our object_type should be, or null for none.
	 *   actor  Which source column holds the member who caused it. This is not
	 *          uniform in BuddyPress: the friends component puts the actor in
	 *          item_id, everything else puts it in secondary_item_id. Reading
	 *          the wrong one costs the member's name, and the notification then
	 *          renders as "Someone sent you a friend request."
	 *
	 * Deliberately short. A BuddyPress pair with no real equivalent of ours —
	 * membership requests, moderator promotions, @-mentions — is left out and
	 * skipped, because a notification is a promise that clicking it takes you
	 * somewhere, and one built on an invented type keeps neither the promise
	 * nor its place in the filter tabs.
	 *
	 * @var array<string,array{type:string,object:?string,actor:string}>
	 */
	private const TYPE_MAP = [
		'friends:friendship_request'  => [ 'type' => 'friend_request',  'object' => 'user',         'actor' => 'item_id' ],
		'friends:friendship_accepted' => [ 'type' => 'friend_accepted', 'object' => 'user',         'actor' => 'item_id' ],
		'groups:group_invite'         => [ 'type' => 'group_invite',    'object' => 'group',        'actor' => 'secondary_item_id' ],
		'messages:new_message'        => [ 'type' => 'new_message',     'object' => 'conversation', 'actor' => 'secondary_item_id' ],
		'activity:update_reply'       => [ 'type' => 'comment_added',   'object' => 'activity',     'actor' => 'secondary_item_id' ],
		'activity:comment_reply'      => [ 'type' => 'comment_added',   'object' => 'activity',     'actor' => 'secondary_item_id' ],
	];

	/**
	 * Which map key each object type is resolved through.
	 *
	 * 'user' is absent on purpose: WordPress user IDs are not remapped by the
	 * import, so a user object id is already correct and must not be looked up.
	 *
	 * @var array<string,string>
	 */
	private const OBJECT_STEPS = [
		'activity'     => Canonical::ACTIVITIES,
		'group'        => Canonical::GROUPS,
		'conversation' => 'conversations',
	];

	public function step_id(): string {
		return Canonical::NOTIFICATIONS;
	}

	public function label(): string {
		return __( 'Notifications', 'bandhan-community' );
	}

	/**
	 * Notifications point at content, so they are imported last — a
	 * notification about an activity that has not been imported yet cannot
	 * resolve its object.
	 */
	public function depends_on(): array {
		return [ Canonical::ACTIVITIES, Canonical::GROUPS, Canonical::FRIENDSHIPS, Canonical::MESSAGES ];
	}

	public function total(): int {
		$table = $this->src( 'bp_notifications' );

		if ( null === $table ) {
			return 0;
		}

		global $wpdb;

		// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
		return (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$table}" );
	}

	public function run_batch( int $after, int $size ): array {
		$table = $this->src( 'bp_notifications' );

		if ( null === $table ) {
			return $this->nothing( $after );
		}

		global $wpdb;

		// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
		$rows = $wpdb->get_results( $wpdb->prepare(
			// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			"SELECT * FROM {$table} WHERE id > %d ORDER BY id ASC LIMIT %d",
			$after,
			$size
		) );

		if ( empty( $rows ) ) {
			return $this->nothing( $after );
		}

		$dest = $this->dest( 'bndc_notifications' );

		// Recipients *and* actors. A notification whose recipient is gone has
		// nobody to show it to and is skipped; one whose actor is gone is still
		// worth keeping — "someone commented on your post" is true and useful —
		// but it must be stored with no actor rather than with an id that
		// resolves to nothing. Both columns are checked in one query.
		$users = $this->existing_users( array_merge(
			array_map( static fn( $r ): int => (int) $r->user_id, $rows ),
			array_map( static fn( $r ): int => (int) $r->item_id, $rows ),
			array_map( static fn( $r ): int => (int) $r->secondary_item_id, $rows )
		) );

		$imported = 0;
		$cursor   = $after;

		foreach ( $rows as $row ) {
			$source_id = (int) $row->id;
			$cursor    = max( $cursor, $source_id );

			if ( null !== $this->map->target( $this->object_type(), $source_id ) ) {
				continue;
			}

			$user_id = (int) $row->user_id;

			// A notification for a deleted member has nobody to show it to.
			if ( ! isset( $users[ $user_id ] ) ) {
				continue;
			}

			$key  = (string) $row->component_name . ':' . (string) $row->component_action;
			$rule = self::TYPE_MAP[ $key ] ?? null;

			// Unmapped pair: skipped rather than guessed. See the class docblock.
			if ( null === $rule ) {
				continue;
			}

			// The guard the first version of this class lacked. Nothing stops a
			// string in the map above from being a type the plugin does not
			// dispatch, and such a row imports cleanly, counts towards the bell
			// badge, and then belongs to no filter tab — present in the data,
			// absent from the interface. Checking against the live registry
			// makes that a skipped row and a log line instead.
			if ( ! isset( $this->known_types()[ $rule['type'] ] ) ) {
				$this->unknown[ $rule['type'] ] = true;
				continue;
			}

			$actor = (int) ( $row->{$rule['actor']} ?? 0 );

			// Dropped rather than carried across when the member no longer
			// exists here. See the comment on $users above.
			if ( ! isset( $users[ $actor ] ) ) {
				$actor = 0;
			}

			$resolved = $this->resolve_object( $rule['object'], (int) $row->item_id );

			$inserted = $wpdb->insert(
				$dest,
				[
					'user_id'     => $user_id,
					'type'        => $rule['type'],
					// 0 means "no member" in the source and stores as NULL here,
					// rather than as a phantom member id nothing can resolve.
					'actor_id'    => $actor ?: null,
					'object_type' => $resolved['type'],
					'object_id'   => $resolved['id'],
					'is_read'     => empty( $row->is_new ) ? 1 : 0,
					'created_at'  => Canonical::date( $row->date_notified ?? '' ),
				],
				[ '%d', '%s', '%d', '%s', '%d', '%d', '%s' ]
			);

			if ( $inserted ) {
				$this->map->record( $this->object_type(), $source_id, (int) $wpdb->insert_id );
				$imported++;
			}
		}

		return [ 'processed' => count( $rows ), 'imported' => $imported, 'cursor' => $cursor ];
	}

	/**
	 * Translate the source's item_id into one of ours.
	 *
	 * Returns nulls when the referenced object was not imported — a
	 * notification that survives with a dangling object id would render as a
	 * link to nothing.
	 *
	 * @return array{type:?string,id:?int}
	 */
	private function resolve_object( ?string $object_type, int $item_id ): array {
		if ( null === $object_type || $item_id < 1 ) {
			return [ 'type' => null, 'id' => null ];
		}

		$step = self::OBJECT_STEPS[ $object_type ] ?? '';

		// No step means the id needs no translation — 'user' is the only such
		// case, because WordPress user ids are shared by both installs.
		if ( '' === $step ) {
			return [ 'type' => $object_type, 'id' => $item_id ];
		}

		$target = $this->map->target( $step, $item_id );

		return null === $target
			? [ 'type' => null, 'id' => null ]
			: [ 'type' => $object_type, 'id' => $target ];
	}

	/** @var array<string,bool> mapped types the plugin turned out not to know */
	private array $unknown = [];

	/**
	 * Every notification type the plugin actually dispatches.
	 *
	 * Read from the same filtered map the notifications page builds its tabs
	 * from, so a type registered by a Pro module counts as known and one that
	 * exists only in this file does not.
	 *
	 * @return array<string,bool>
	 */
	private function known_types(): array {
		static $known = null;

		if ( null !== $known ) {
			return $known;
		}

		$known = [];

		foreach ( NotificationsModule::filter_category_types() as $types ) {
			foreach ( (array) $types as $type ) {
				$known[ (string) $type ] = true;
			}
		}

		return $known;
	}

	/**
	 * Report anything skipped for being unknown, once per run rather than once
	 * per row. Silence here would hide exactly the class of bug the check above
	 * exists to catch.
	 */
	public function __destruct() {
		if ( $this->unknown ) {
			bndc_log( 'import: notification types not dispatched by this install, skipped: ' . implode( ', ', array_keys( $this->unknown ) ) );
		}
	}
}
