<?php
/**
 * Shared HTML chrome for outgoing plugin emails (test email + scheduled report).
 * Holds only the markup that is genuinely identical between templates — each
 * template still builds its own header banner and body content.
 *
 * @package BCS_SMTP_Manager
 * @since   1.2
 */

if ( ! defined( 'ABSPATH' ) ) { exit; }

class BCS_SMTP_Email_Template {

	/**
	 * Opening half of the email: DOCTYPE/head/body + the outer centering table
	 * + the inner content card table (open only — caller fills in everything else).
	 *
	 * @param string $title          <title> text.
	 * @param int    $width          Inner card width in px.
	 * @param int    $radius         Inner card border-radius in px.
	 * @param string $shadow_opacity Box-shadow alpha, e.g. '.08'.
	 */
	public static function wrapper_open( $title, $width = 600, $radius = 14, $shadow_opacity = '.08' ) {
		return '<!DOCTYPE html>
<html lang="en">
<head><meta charset="UTF-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>' . esc_html( $title ) . '</title></head>
<body style="margin:0;padding:0;background:#f1f5f9;font-family:-apple-system,BlinkMacSystemFont,\'Segoe UI\',Roboto,sans-serif">
<table width="100%" cellpadding="0" cellspacing="0" border="0" bgcolor="#f1f5f9" style="background-color:#f1f5f9;padding:40px 16px">
<tr><td align="center">
<table width="' . (int) $width . '" cellpadding="0" cellspacing="0" border="0" bgcolor="#ffffff" style="background-color:#ffffff;border-radius:' . (int) $radius . 'px;overflow:hidden;box-shadow:0 4px 24px rgba(0,0,0,' . esc_attr( $shadow_opacity ) . ')">
';
	}

	/** Closing half of the email — matches wrapper_open(). */
	public static function wrapper_close() {
		return '
</table>
</td></tr>
</table>
</body>
</html>';
	}

	/**
	 * The small "Sent from / via ByteCoreStack SMTP" branding line
	 * used in every plugin email footer. $extra is appended after the brand name
	 * (e.g. a "Manage settings" link) so each template can still differ slightly.
	 */
	public static function brand_footer_line( $site_url, $site_name, $extra = '' ) {
		return '<p style="margin:0;font-size:11px;color:#94a3b8">' .
			'Sent from <a href="' . esc_url( $site_url ) . '" style="color:#6366f1;text-decoration:none">' . esc_html( $site_name ) . '</a> ' .
			'via <strong style="color:#64748b">ByteCoreStack SMTP</strong>' . $extra .
			'</p>';
	}
}
