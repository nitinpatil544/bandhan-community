<?php
/**
 * EmailTemplate — the shared shell every Bandhan Community email is rendered into.
 *
 * This markup was previously private to NotificationSender, which meant only
 * notification and digest mail was branded; account-approval and 2FA-code mail
 * went out as bare plain text. The shell now lives here so every sender uses
 * the same one, and so the palette can be configured rather than hardcoded.
 *
 * ON INLINE STYLES: everything here is table-based with inline styles, which
 * is the opposite of the rule the rest of this plugin follows. That is
 * deliberate and confined to email. Mail clients are not browsers — Gmail and
 * Outlook strip <style> blocks outright, and flexbox, grid and CSS custom
 * properties are unsupported or unreliable. Inline styles on nested tables are
 * the only layout technique that renders consistently. Do not "fix" this file
 * to match the plugin's stylesheet conventions.
 *
 * @package BandhanCommunity\Email
 */

declare( strict_types=1 );

namespace BandhanCommunity\Email;

defined( 'ABSPATH' ) || exit;

class EmailTemplate {

	/** Fallback palette, used when the corresponding option is unset. */
	private const DEFAULT_ACCENT = '#7C3AED';
	private const DEFAULT_CANVAS = '#F5F3FF';
	private const DEFAULT_BORDER = '#DDD6FE';
	private const DEFAULT_HEADING = '#1E1B4B';
	private const DEFAULT_MUTED = '#8B87A8';

	/**
	 * Plain-text alternative for the message currently being sent.
	 *
	 * Set only for the duration of a send() call — see set_alt_body().
	 */
	private static string $plain_body = '';

	// -------------------------------------------------------------------------
	// Palette
	// -------------------------------------------------------------------------

	/** Accent colour used for buttons and highlights. */
	public static function accent(): string {
		$accent = sanitize_hex_color( (string) get_option( 'bndc_email_accent', '' ) ) ?? '';
		$accent = '' !== $accent ? $accent : self::DEFAULT_ACCENT;

		/**
		 * Filters the accent colour used in emails.
		 *
		 * @since 1.0.0
		 * @param string $accent Hex colour.
		 */
		return (string) apply_filters( 'bndc_email_accent', $accent );
	}

	/** Optional logo shown above the card, in place of the site name. */
	public static function logo_url(): string {
		return esc_url_raw( (string) get_option( 'bndc_email_logo_url', '' ) );
	}

	/**
	 * Footer line beneath the card.
	 *
	 * Senders pass their own default so that, for example, a 2FA code email
	 * does not claim the recipient can switch it off in notification settings.
	 */
	public static function footer_text( string $default = '' ): string {
		$custom = trim( (string) get_option( 'bndc_email_footer_text', '' ) );
		return '' !== $custom ? $custom : $default;
	}

	// -------------------------------------------------------------------------
	// Rendering
	// -------------------------------------------------------------------------

	/**
	 * Wrap inner HTML in the branded shell.
	 *
	 * @param string $preheader   Hidden preview line shown by mail clients.
	 * @param string $inner_html  Card contents (already escaped by the caller).
	 * @param string $footer_text Footer line; falls back to a generic notice.
	 */
	public static function render( string $preheader, string $inner_html, string $footer_text = '' ): string {
		$site_name = wp_specialchars_decode( (string) get_bloginfo( 'name' ), ENT_QUOTES );
		$canvas    = self::DEFAULT_CANVAS;
		$border    = self::DEFAULT_BORDER;
		$heading   = self::DEFAULT_HEADING;
		$muted     = self::DEFAULT_MUTED;

		$logo = self::logo_url();
		$masthead = $logo
			? sprintf(
				'<img src="%1$s" alt="%2$s" height="32" style="height:32px;max-width:220px;display:inline-block;">',
				esc_url( $logo ),
				esc_attr( $site_name )
			)
			: sprintf(
				'<span style="font-size:15px;font-weight:700;color:%1$s;letter-spacing:-0.01em;">%2$s</span>',
				$heading,
				esc_html( $site_name )
			);

		// A configured footer replaces whatever the sender passed; otherwise the
		// sender's own line wins, because it explains why this particular email
		// arrived. Only fall back to the generic line when neither is set.
		$footer_text = self::footer_text( $footer_text );

		if ( '' === $footer_text ) {
			$footer_text = sprintf(
				/* translators: %s: site name */
				__( 'You are receiving this email from %s.', 'bandhan-community' ),
				$site_name
			);
		}

		$html = sprintf(
			'<!DOCTYPE html>
			<html>
			<head>
				<meta charset="utf-8">
				<meta name="viewport" content="width=device-width, initial-scale=1.0">
				<title>%1$s</title>
			</head>
			<body style="margin:0;padding:0;background:%6$s;font-family:-apple-system,BlinkMacSystemFont,\'Segoe UI\',Roboto,Helvetica,Arial,sans-serif;">
				<span style="display:none;font-size:1px;color:%6$s;line-height:1px;max-height:0;max-width:0;opacity:0;overflow:hidden;">%2$s</span>
				<table role="presentation" width="100%%" cellpadding="0" cellspacing="0" style="background:%6$s;">
					<tr>
						<td align="center" style="padding:32px 16px;">
							<table role="presentation" width="100%%" cellpadding="0" cellspacing="0" style="max-width:560px;">
								<tr>
									<td style="padding:0 4px 20px;text-align:center;">
										%3$s
									</td>
								</tr>
								<tr>
									<td style="background:#FFFFFF;border:1px solid %7$s;border-radius:16px;padding:32px 28px;">
										%4$s
									</td>
								</tr>
								<tr>
									<td style="padding:20px 8px 0;text-align:center;">
										<p style="margin:0;font-size:12px;line-height:1.5;color:%8$s;">%5$s</p>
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
			$masthead,
			$inner_html,
			esc_html( $footer_text ),
			$canvas,
			$border,
			$muted
		);

		/**
		 * Filters the fully rendered email HTML.
		 *
		 * @since 1.0.0
		 * @param string $html       Rendered email.
		 * @param string $preheader  Preview line.
		 * @param string $inner_html Card contents.
		 */
		return (string) apply_filters( 'bndc_email_shell', $html, $preheader, $inner_html );
	}

	/** Pill-shaped CTA button — matches the app's own .bc-btn styling. */
	public static function button( string $url, string $label ): string {
		return sprintf(
			'<a href="%1$s" style="display:inline-block;background:%2$s;color:#FFFFFF;text-decoration:none;font-size:14px;font-weight:600;padding:12px 26px;border-radius:999px;">%3$s</a>',
			esc_url( $url ),
			self::accent(),
			esc_html( $label )
		);
	}

	/**
	 * Render a straightforward heading + paragraphs + optional CTA email.
	 *
	 * Exists so senders with simple messages (account approved, login code)
	 * get the branded layout without hand-writing table markup.
	 *
	 * @param string   $heading    Card heading.
	 * @param string[] $paragraphs Body paragraphs, plain text.
	 * @param string   $cta_url    Optional button URL.
	 * @param string   $cta_label  Optional button label.
	 */
	public static function simple_card( string $heading, array $paragraphs, string $cta_url = '', string $cta_label = '' ): string {
		$html = sprintf(
			'<h1 style="margin:0 0 16px;font-size:20px;line-height:1.3;font-weight:700;color:%1$s;">%2$s</h1>',
			self::DEFAULT_HEADING,
			esc_html( $heading )
		);

		foreach ( $paragraphs as $text ) {
			$html .= sprintf(
				'<p style="margin:0 0 14px;font-size:14px;line-height:1.6;color:#4B5563;">%s</p>',
				nl2br( esc_html( $text ) )
			);
		}

		if ( '' !== $cta_url && '' !== $cta_label ) {
			$html .= sprintf( '<p style="margin:22px 0 0;">%s</p>', self::button( $cta_url, $cta_label ) );
		}

		return $html;
	}

	/**
	 * A large, monospaced code block — used for one-time login codes.
	 */
	public static function code_block( string $code ): string {
		return sprintf(
			'<p style="margin:0 0 14px;text-align:center;"><span style="display:inline-block;background:%1$s;color:%2$s;font-family:Menlo,Consolas,monospace;font-size:30px;font-weight:700;letter-spacing:0.18em;padding:14px 26px;border-radius:12px;">%3$s</span></p>',
			self::DEFAULT_CANVAS,
			self::accent(),
			esc_html( $code )
		);
	}

	// -------------------------------------------------------------------------
	// Sending
	// -------------------------------------------------------------------------

	/**
	 * Send an HTML email with a plain-text alternative attached.
	 *
	 * Some recipients and corporate gateways strip or refuse HTML-only mail, so
	 * every message goes out multipart. The phpmailer_init hook is global, so it
	 * is attached only for the duration of this call — leaving it registered
	 * would overwrite AltBody on mail sent by WordPress core and other plugins.
	 *
	 * @param string   $to      Recipient address.
	 * @param string   $subject Subject line.
	 * @param string   $html    Rendered HTML body.
	 * @param string   $plain   Plain-text alternative; derived from $html if omitted.
	 * @param string[] $headers Extra headers.
	 */
	public static function send( string $to, string $subject, string $html, string $plain = '', array $headers = [] ): bool {
		self::$plain_body = '' !== $plain ? $plain : self::to_plain_text( $html );

		$headers = array_merge( [
			'Content-Type: text/html; charset=UTF-8',
			'From: ' . wp_specialchars_decode( (string) get_bloginfo( 'name' ), ENT_QUOTES )
				. ' <' . get_option( 'admin_email' ) . '>',
		], $headers );

		add_action( 'phpmailer_init', [ self::class, 'set_alt_body' ] );
		$sent = wp_mail( $to, $subject, $html, $headers );
		remove_action( 'phpmailer_init', [ self::class, 'set_alt_body' ] );

		self::$plain_body = '';

		return (bool) $sent;
	}

	/**
	 * Attach the plain-text part. Public only because it is a hook callback.
	 *
	 * @param \PHPMailer\PHPMailer\PHPMailer $phpmailer Mailer instance.
	 */
	public static function set_alt_body( $phpmailer ): void {
		if ( '' === self::$plain_body ) {
			return;
		}

		if ( is_object( $phpmailer ) && property_exists( $phpmailer, 'AltBody' ) ) {
			$phpmailer->AltBody = self::$plain_body;
		}
	}

	/**
	 * Reduce rendered HTML to a readable plain-text alternative.
	 *
	 * Links are rendered as "label (url)" so the text part stays actionable
	 * rather than dropping the destination entirely.
	 */
	public static function to_plain_text( string $html ): string {
		// Drop everything that never carries readable content.
		$text = (string) preg_replace( '#<(head|style|script|title)\b[^>]*>.*?</\1>#is', '', $html );

		// Surface link targets before the tags are stripped.
		$text = (string) preg_replace(
			'#<a\b[^>]*href=["\']([^"\']+)["\'][^>]*>(.*?)</a>#is',
			'$2 ($1)',
			$text
		);

		// Preserve block boundaries as line breaks.
		$text = (string) preg_replace( '#<br\s*/?>#i', "\n", $text );
		$text = (string) preg_replace( '#</(p|div|tr|h1|h2|h3|li)>#i', "\n\n", $text );

		$text = wp_strip_all_tags( $text );
		$text = html_entity_decode( $text, ENT_QUOTES | ENT_HTML5, 'UTF-8' );

		// Collapse the whitespace left behind by the table layout.
		$text = (string) preg_replace( '#[ \t]+#', ' ', $text );
		$text = (string) preg_replace( '#\n{3,}#', "\n\n", $text );
		$text = (string) preg_replace( '#^[ \t]+#m', '', $text );

		return trim( $text );
	}
}
