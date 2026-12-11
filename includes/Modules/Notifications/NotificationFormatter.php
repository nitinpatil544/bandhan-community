<?php
/**
 * NotificationFormatter — shared presentation logic for notifications.
 *
 * Single source of truth for priority tiers and preview snippets so the
 * REST API (notifications page + bell dropdown) and the transactional/digest
 * emails always agree on what a notification "looks like".
 *
 * @package BandhanCommunity\Modules\Notifications
 */

declare( strict_types=1 );

namespace BandhanCommunity\Modules\Notifications;

defined( 'ABSPATH' ) || exit;

class NotificationFormatter {

	/**
	 * Priority tier for a notification type: 'high' | 'normal' | 'low'.
	 * Derived purely from type (no schema change), so it stays in sync
	 * automatically as new notification types are added.
	 *
	 * @since 1.8.0
	 */
	public static function priority( string $type ): string {
		$high = [ 'new_message', 'friend_request', 'group_removed', 'post_removed', 'group_deleted' ];
		$low  = [ 'activity_liked', 'activity_reshared' ];

		if ( in_array( $type, $high, true ) ) {
			$priority = 'high';
		} elseif ( in_array( $type, $low, true ) ) {
			$priority = 'low';
		} else {
			$priority = 'normal';
		}

		/**
		 * Filter the priority tier ('high'|'normal'|'low') assigned to a notification type.
		 *
		 * @since 1.8.0
		 * @param string $priority Default priority tier.
		 * @param string $type     Notification type.
		 */
		return (string) apply_filters( 'bndc_notification_priority', $priority, $type );
	}

	/**
	 * Short plain-text excerpt for a notification — shown as the preview line
	 * on the notifications page/bell dropdown, and reused in email bodies.
	 *
	 * @param array $data Decoded notification data payload.
	 * @since 1.8.0
	 */
	public static function preview( string $type, int $object_id, array $data ): string {
		global $wpdb;

		$content = '';

		switch ( $type ) {
			case 'comment_added':
				$comment_id = (int) ( $data['comment_id'] ?? 0 );
				if ( $comment_id ) {
					$content = (string) $wpdb->get_var( $wpdb->prepare(
						"SELECT content FROM {$wpdb->prefix}bndc_comments WHERE id = %d",
						$comment_id
					) );
				}
				break;

			case 'activity_liked':
			case 'activity_reshared':
			case 'post_removed':
				if ( $object_id ) {
					$content = (string) $wpdb->get_var( $wpdb->prepare(
						"SELECT content FROM {$wpdb->prefix}bndc_activities WHERE id = %d",
						$object_id
					) );
				}
				break;

			case 'new_message':
				if ( $object_id ) {
					$content = (string) $wpdb->get_var( $wpdb->prepare(
						"SELECT content FROM {$wpdb->prefix}bndc_messages WHERE conversation_id = %d ORDER BY id DESC LIMIT 1",
						$object_id
					) );
				}
				break;
		}

		if ( '' === $content ) {
			return '';
		}

		$preview = wp_trim_words( wp_strip_all_tags( $content ), 14, '…' );

		/**
		 * Filter the preview snippet shown under a notification message.
		 *
		 * @since 1.8.0
		 * @param string $preview Trimmed preview text (not yet escaped for output).
		 * @param string $type    Notification type.
		 */
		return (string) apply_filters( 'bndc_notification_preview', $preview, $type );
	}
}
