<?php
/**
 * NotificationSender — delivers email notifications and daily digests.
 *
 * Emails share one modern, minimal card layout (defined in email_shell() /
 * button() / priority_pill() / avatar_html()) so a single notification email
 * and the daily digest always look like the same product. Markup is
 * table-based with inline styles throughout — email clients (Outlook, Gmail
 * app, etc.) strip <style> blocks and ignore flexbox/grid, so inline styles
 * are the only reliable way to control rendering.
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

		$rows = '';
		// List the busiest categories first so the most relevant thing is on top.
		arsort( $summary );
		foreach ( $summary as $type => $count ) {
			$is_high  = 'high' === NotificationFormatter::priority( (string) $type );
			$rows    .= sprintf(
				'<tr>
					<td style="padding:12px 0;border-top:1px solid %4$s;font-size:14px;color:%5$s;">%1$s%2$s</td>
					<td style="padding:12px 0;border-top:1px solid %4$s;text-align:right;">%3$s</td>
				</tr>',
				esc_html( $this->type_label( (string) $type ) ),
				$is_high ? $this->priority_pill( 'high' ) : '',
				$this->count_pill( (int) $count ),
				'#EDE9FE',
				'#1E1B4B'
			);
		}

		$inner = sprintf(
			'<p style="margin:0 0 20px;font-size:16px;line-height:1.5;font-weight:600;color:#1E1B4B;">%s</p>
			<table role="presentation" width="100%%" cellpadding="0" cellspacing="0">%s</table>
			<div style="margin-top:24px;">%s</div>',
			sprintf(
				/* translators: 1: user display name, 2: notification count */
				esc_html( _n(
					'Hi %1$s, you have %2$d new notification.',
					'Hi %1$s, you have %2$d new notifications.',
					$total,
					'buddycommunity'
				) ),
				esc_html( $user->display_name ),
				$total
			),
			$rows,
			$this->button( home_url( '/community/?section=notifications' ), __( 'View all notifications', 'buddycommunity' ) )
		);

		$body = $this->email_shell( $subject, $inner );

		/**
		 * Filter the daily digest email subject.
		 *
		 * @since 1.8.0
		 * @param string             $subject Email subject.
		 * @param array<string,int>  $summary Type => count map.
		 * @param int                $user_id Recipient user ID.
		 */
		$subject = (string) apply_filters( 'bc_digest_email_subject', $subject, $summary, (int) $user->ID );

		/**
		 * Filter the daily digest email body (HTML).
		 *
		 * @since 1.8.0
		 * @param string             $body    Email body (HTML).
		 * @param array<string,int>  $summary Type => count map.
		 * @param int                $user_id Recipient user ID.
		 */
		$body = (string) apply_filters( 'bc_digest_email_body', $body, $summary, (int) $user->ID );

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

	/**
	 * Build the single-notification email: avatar, bold subject line, an
	 * optional preview snippet (pulled from the related comment/message/post),
	 * a timestamp, an optional "Important" priority pill, and a CTA button.
	 */
	private function build_body( object $notif, string $actor_name ): string {
		// Kept as plain text (not pre-escaped) so it can be reused, unescaped,
		// as the email preheader/title — email_shell() escapes it exactly once.
		$messages = [
			'activity_liked'   => sprintf( __( '%s liked your post.', 'buddycommunity' ), $actor_name ),
			'comment_added'    => sprintf( __( '%s commented on your post.', 'buddycommunity' ), $actor_name ),
			'activity_reshared'=> sprintf( __( '%s reshared your post.', 'buddycommunity' ), $actor_name ),
			'friend_request'   => sprintf( __( '%s sent you a friend request.', 'buddycommunity' ), $actor_name ),
			'friend_accepted'  => sprintf( __( '%s accepted your friend request.', 'buddycommunity' ), $actor_name ),
			'group_new_member' => sprintf( __( '%s joined your group.', 'buddycommunity' ), $actor_name ),
			'new_message'      => sprintf( __( 'You have a new message from %s.', 'buddycommunity' ), $actor_name ),
		];

		$message_plain = $messages[ $notif->type ] ?? __( 'You have a new notification.', 'buddycommunity' );
		$message       = esc_html( $message_plain );
		$data          = $notif->data ? ( json_decode( (string) $notif->data, true ) ?: [] ) : [];
		$preview = NotificationFormatter::preview( (string) $notif->type, (int) ( $notif->object_id ?? 0 ), $data );
		$priority= NotificationFormatter::priority( (string) $notif->type );

		$avatar_url = $notif->actor_id ? get_avatar_url( (int) $notif->actor_id, [ 'size' => 112 ] ) : '';
		$time_label = $notif->created_at
			? get_date_from_gmt( $notif->created_at, get_option( 'date_format' ) . ' ' . get_option( 'time_format' ) )
			: '';

		$content = sprintf(
			'<table role="presentation" cellpadding="0" cellspacing="0"><tr>
				<td style="width:56px;vertical-align:top;">%1$s</td>
				<td style="padding-left:16px;vertical-align:top;">
					<p style="margin:0 0 4px;font-size:16px;line-height:1.4;font-weight:600;color:#1E1B4B;">%2$s%3$s</p>
					%4$s
					<p style="margin:8px 0 0;font-size:12px;line-height:1.4;color:#8B87A8;">%5$s</p>
				</td>
			</tr></table>
			<div style="margin-top:24px;">%6$s</div>',
			$this->avatar_html( $avatar_url, $actor_name ),
			$message,
			'high' === $priority ? $this->priority_pill( 'high' ) : '',
			$preview ? sprintf( '<p style="margin:0;font-size:14px;line-height:1.5;color:#4B5470;">%s</p>', esc_html( $preview ) ) : '',
			esc_html( $time_label ),
			$this->button( home_url( '/community/' ), __( 'View on site', 'buddycommunity' ) )
		);

		return $this->email_shell( $message_plain, $content );
	}

	// -------------------------------------------------------------------------
	// Shared email chrome — one visual language for both email types.
	// -------------------------------------------------------------------------

	/**
	 * Wrap inner card content in the full HTML document: brand header,
	 * white rounded card, muted footer. Table-based + inline styles for
	 * broad email-client compatibility.
	 */
	private function email_shell( string $preheader, string $inner_html ): string {
		$site_name = get_bloginfo( 'name' );

		return sprintf(
			'<!DOCTYPE html>
			<html>
			<head>
				<meta charset="utf-8">
				<meta name="viewport" content="width=device-width, initial-scale=1.0">
				<title>%1$s</title>
			</head>
			<body style="margin:0;padding:0;background:#F5F3FF;font-family:-apple-system,BlinkMacSystemFont,\'Segoe UI\',Roboto,Helvetica,Arial,sans-serif;">
				<span style="display:none;font-size:1px;color:#F5F3FF;line-height:1px;max-height:0;max-width:0;opacity:0;overflow:hidden;">%2$s</span>
				<table role="presentation" width="100%%" cellpadding="0" cellspacing="0" style="background:#F5F3FF;">
					<tr>
						<td align="center" style="padding:32px 16px;">
							<table role="presentation" width="100%%" cellpadding="0" cellspacing="0" style="max-width:560px;">
								<tr>
									<td style="padding:0 4px 20px;text-align:center;">
										<span style="font-size:15px;font-weight:700;color:#1E1B4B;letter-spacing:-0.01em;">%3$s</span>
									</td>
								</tr>
								<tr>
									<td style="background:#FFFFFF;border:1px solid #DDD6FE;border-radius:16px;padding:32px 28px;">
										%4$s
									</td>
								</tr>
								<tr>
									<td style="padding:20px 8px 0;text-align:center;">
										<p style="margin:0;font-size:12px;line-height:1.5;color:#8B87A8;">%5$s</p>
									</td>
								</tr>
							</table>
						</td>
					</tr>
				</table>
			</body>
			</html>',
			esc_html( $preheader ),
			esc_html( $preheader ),
			esc_html( $site_name ),
			$inner_html,
			sprintf(
				/* translators: %s: site name */
				esc_html__( 'You\'re receiving this because you have email notifications enabled on %s. You can turn these off from your notification settings.', 'buddycommunity' ),
				esc_html( $site_name )
			)
		);
	}

	/** Pill-shaped CTA button — matches the app's own .bc-btn styling. */
	private function button( string $url, string $label ): string {
		return sprintf(
			'<a href="%s" style="display:inline-block;background:#7C3AED;color:#FFFFFF;text-decoration:none;font-size:14px;font-weight:600;padding:12px 26px;border-radius:999px;">%s</a>',
			esc_url( $url ),
			esc_html( $label )
		);
	}

	/** Small "Important" pill for high-priority notification types. */
	private function priority_pill( string $priority ): string {
		if ( 'high' !== $priority ) return '';
		return sprintf(
			' <span style="display:inline-block;background:#FFF1F2;color:#DC2626;font-size:10px;font-weight:700;text-transform:uppercase;letter-spacing:0.02em;padding:2px 8px;border-radius:999px;vertical-align:middle;">%s</span>',
			esc_html__( 'Important', 'buddycommunity' )
		);
	}

	/** Rounded count pill used in the digest row list. */
	private function count_pill( int $count ): string {
		return sprintf(
			'<span style="display:inline-block;background:#F5F3FF;color:#7C3AED;font-size:12px;font-weight:700;padding:2px 10px;border-radius:999px;">%d</span>',
			$count
		);
	}

	/** Circular avatar image, or a violet initial-letter circle when no avatar is available. */
	private function avatar_html( string $avatar_url, string $name ): string {
		if ( $avatar_url ) {
			return sprintf(
				'<img src="%s" width="56" height="56" alt="" style="width:56px;height:56px;border-radius:999px;display:block;">',
				esc_url( $avatar_url )
			);
		}

		$initial = $name ? mb_strtoupper( mb_substr( $name, 0, 1 ) ) : '•';
		return sprintf(
			'<div style="width:56px;height:56px;border-radius:999px;background:#F5F3FF;color:#7C3AED;font-size:20px;font-weight:700;text-align:center;line-height:56px;">%s</div>',
			esc_html( $initial )
		);
	}

	/** Human-readable label for a notification type, used in the digest row list. */
	private function type_label( string $type ): string {
		$labels = [
			'activity_liked'    => __( 'Likes on your posts', 'buddycommunity' ),
			'comment_added'     => __( 'Comments on your posts', 'buddycommunity' ),
			'activity_reshared' => __( 'Reshares of your posts', 'buddycommunity' ),
			'friend_request'    => __( 'Friend requests', 'buddycommunity' ),
			'friend_accepted'   => __( 'Accepted friend requests', 'buddycommunity' ),
			'group_new_member'  => __( 'New group members', 'buddycommunity' ),
			'group_invite'      => __( 'Group invites', 'buddycommunity' ),
			'new_message'       => __( 'New messages', 'buddycommunity' ),
			'group_deleted'     => __( 'Group updates', 'buddycommunity' ),
			'group_removed'     => __( 'Group updates', 'buddycommunity' ),
			'post_removed'      => __( 'Moderation updates', 'buddycommunity' ),
			'forum_reply'       => __( 'Forum replies', 'buddycommunity' ),
		];

		return $labels[ $type ] ?? ucfirst( str_replace( '_', ' ', $type ) );
	}
}
