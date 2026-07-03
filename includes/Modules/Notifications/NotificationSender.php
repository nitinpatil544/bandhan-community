<?php
/**
 * NotificationSender — delivers email notifications and daily digests.
 *
 * @package BuddyCommunity\Modules\Notifications
 */

declare( strict_types=1 );

namespace BuddyCommunity\Modules\Notifications;

class NotificationSender {

	/**
	 * Send an email for a notification if the user has email notifications enabled.
	 */
	public function maybe_send_email( int $notification_id ): void {
		if ( ! get_option( 'bc_email_notifications', true ) ) return;

		$repository = new NotificationRepository();
		$notif      = $repository->get_notification( $notification_id );
		if ( ! $notif ) return;

		$user = get_userdata( (int) $notif->user_id );
		if ( ! $user ) return;

		// Respect user-level opt-out.
		$opted_out = get_user_meta( (int) $notif->user_id, 'bc_email_notifications_disabled', true );
		if ( $opted_out ) return;

		$actor      = $notif->actor_id ? get_userdata( (int) $notif->actor_id ) : null;
		$actor_name = $actor ? $actor->display_name : __( 'Someone', 'buddycommunity' );

		$subject = $this->build_subject( $notif->type, $actor_name );
		$body    = $this->build_body( $notif, $actor_name );

		/**
		 * Filter the notification email subject.
		 *
		 * @since 1.0.0
		 * @param string $subject Email subject.
		 * @param string $type    Notification type.
		 * @param array  $data    Notification data.
		 */
		$subject = (string) apply_filters( 'bc_email_subject', $subject, $notif->type, (array) $notif );

		/**
		 * Filter the notification email body.
		 *
		 * @since 1.0.0
		 * @param string $body         Email body (HTML).
		 * @param string $type         Notification type.
		 * @param array  $data         Notification data.
		 * @param int    $recipient_id Recipient user ID.
		 */
		$body = (string) apply_filters( 'bc_email_body', $body, $notif->type, (array) $notif, (int) $notif->user_id );

		$headers = [
			'Content-Type: text/html; charset=UTF-8',
			'From: ' . get_bloginfo( 'name' ) . ' <' . get_option( 'admin_email' ) . '>',
		];

		wp_mail( $user->user_email, $subject, $body, $headers );
	}

	/**
	 * Send daily digest emails to all users with unread notifications.
	 * Called by WP-Cron on bc_send_notification_digest.
	 */
	public function send_digests(): void {
		$repository = new NotificationRepository();
		$user_ids   = $repository->get_users_with_unread();

		foreach ( $user_ids as $user_id ) {
			$user = get_userdata( $user_id );
			if ( ! $user ) continue;

			$opted_out = get_user_meta( $user_id, 'bc_digest_disabled', true );
			if ( $opted_out ) continue;

			$summary = $repository->get_unread_summary( $user_id );
			if ( empty( $summary ) ) continue;

			$this->send_digest_email( $user, $summary );
		}
	}

	/**
	 * @param array<string,int> $summary Type => count map.
	 */
	private function send_digest_email( \WP_User $user, array $summary ): void {
		$site_name = get_bloginfo( 'name' );
		$total     = array_sum( $summary );

		$subject = sprintf(
			/* translators: 1: count, 2: site name */
			_n(
				'You have %1$d new notification on %2$s',
				'You have %1$d new notifications on %2$s',
				$total,
				'buddycommunity'
			),
			$total,
			$site_name
		);

		$lines = [];
		foreach ( $summary as $type => $count ) {
			$lines[] = sprintf( '%d × %s', $count, ucfirst( str_replace( '_', ' ', $type ) ) );
		}

		$body = sprintf(
			'<p>%s</p><ul>%s</ul><p><a href="%s">%s</a></p>',
			sprintf(
				/* translators: User display name */
				__( 'Hi %s,', 'buddycommunity' ),
				esc_html( $user->display_name )
			),
			'<li>' . implode( '</li><li>', array_map( 'esc_html', $lines ) ) . '</li>',
			esc_url( home_url( '/community/' ) ),
			esc_html__( 'View all notifications →', 'buddycommunity' )
		);

		$headers = [
			'Content-Type: text/html; charset=UTF-8',
			'From: ' . $site_name . ' <' . get_option( 'admin_email' ) . '>',
		];

		wp_mail( $user->user_email, $subject, $body, $headers );
	}

	private function build_subject( string $type, string $actor_name ): string {
		$subjects = [
			'activity_liked'   => sprintf( __( '%s liked your post', 'buddycommunity' ), $actor_name ),
			'comment_added'    => sprintf( __( '%s commented on your post', 'buddycommunity' ), $actor_name ),
			'activity_reshared'=> sprintf( __( '%s reshared your post', 'buddycommunity' ), $actor_name ),
			'friend_request'   => sprintf( __( '%s sent you a friend request', 'buddycommunity' ), $actor_name ),
			'friend_accepted'  => sprintf( __( '%s accepted your friend request', 'buddycommunity' ), $actor_name ),
			'group_new_member' => sprintf( __( '%s joined your group', 'buddycommunity' ), $actor_name ),
			'new_message'      => sprintf( __( 'New message from %s', 'buddycommunity' ), $actor_name ),
		];

		return $subjects[ $type ] ?? __( 'New notification', 'buddycommunity' );
	}

	private function build_body( object $notif, string $actor_name ): string {
		$messages = [
			'activity_liked'   => sprintf( __( '%s liked your post.', 'buddycommunity' ), esc_html( $actor_name ) ),
			'comment_added'    => sprintf( __( '%s commented on your post.', 'buddycommunity' ), esc_html( $actor_name ) ),
			'activity_reshared'=> sprintf( __( '%s reshared your post.', 'buddycommunity' ), esc_html( $actor_name ) ),
			'friend_request'   => sprintf( __( '%s sent you a friend request.', 'buddycommunity' ), esc_html( $actor_name ) ),
			'friend_accepted'  => sprintf( __( '%s accepted your friend request.', 'buddycommunity' ), esc_html( $actor_name ) ),
			'group_new_member' => sprintf( __( '%s joined your group.', 'buddycommunity' ), esc_html( $actor_name ) ),
			'new_message'      => sprintf( __( 'You have a new message from %s.', 'buddycommunity' ), esc_html( $actor_name ) ),
		];

		$message = $messages[ $notif->type ] ?? __( 'You have a new notification.', 'buddycommunity' );

		return sprintf(
			'<p>%s</p><p><a href="%s">%s</a></p>',
			$message,
			esc_url( home_url( '/community/' ) ),
			esc_html__( 'View on site →', 'buddycommunity' )
		);
	}
}
