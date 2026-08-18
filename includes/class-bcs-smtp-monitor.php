<?php
/**
 * Health-check engine and alert dispatch.
 *
 * @package BCS_SMTP_Manager
 * @since   1.0
 */

if ( ! defined( 'ABSPATH' ) ) { exit; }

class BCS_SMTP_Monitor {

	/** @var BCS_SMTP_DB */
	private $db;

	/** @var BCS_SMTP_Mailer */
	private $mailer;

	public function __construct( $db, $mailer ) {
		$this->db     = $db;
		$this->mailer = $mailer;
	}

	/* ─────────────────────────────────────────────────────────────────── */
	/* Cron Schedule                                                        */
	/* ─────────────────────────────────────────────────────────────────── */

	public function register_cron_schedule( $schedules ) {
		$mins = $this->get_interval_minutes();
		$schedules['bcs_smtp_monitor'] = array(
			'interval' => $mins * 60,
			/* translators: %d: interval in minutes */
			'display'  => sprintf( __( 'Every %d Minute(s) — SMTP Monitor', 'bcs-smtp-manager' ), $mins ),
		);
		// Monthly schedule for report emails (WordPress has no built-in monthly).
		if ( ! isset( $schedules['bcs_smtp_monthly'] ) ) {
			$schedules['bcs_smtp_monthly'] = array(
				'interval' => 30 * DAY_IN_SECONDS,
				'display'  => __( 'Monthly — SMTP Report', 'bcs-smtp-manager' ),
			);
		}
		return $schedules;
	}

	private function get_interval_minutes() {
		$mins = (int) get_option( BCS_SMTP_OPT_CHECK_INTERVAL, 5 );
		return max( 1, min( 1440, $mins ) );
	}

	public function maybe_schedule_event() {
		$enabled = get_option( BCS_SMTP_OPT_MONITOR_ENABLED, false );
		$next    = wp_next_scheduled( 'bcs_smtp_health_check' );

		if ( $enabled && ! $next ) {
			$mins = $this->get_interval_minutes();
			wp_schedule_event( time() + ( $mins * 60 ), 'bcs_smtp_monitor', 'bcs_smtp_health_check' );
		} elseif ( ! $enabled && $next ) {
			wp_unschedule_event( $next, 'bcs_smtp_health_check' );
		}
	}

	/* ─────────────────────────────────────────────────────────────────── */
	/* Health Check (cron callback)                                         */
	/* ─────────────────────────────────────────────────────────────────── */

	public function run_health_check() {
		if ( ! get_option( BCS_SMTP_OPT_MONITOR_ENABLED, false ) ) {
			return;
		}

		// Prevent concurrent runs (WP-Cron + manual AJAX can overlap).
		if ( get_transient( 'bcs_smtp_check_lock' ) ) {
			return;
		}
		$mins = $this->get_interval_minutes();
		set_transient( 'bcs_smtp_check_lock', 1, max( 55, $mins * 60 - 5 ) );

		// TCP test — no email sent; alerts fire on failure only via configured channel.
		$result = $this->mailer->test_smtp_connection();

		update_option( BCS_SMTP_OPT_LAST_CHECK, time() );
		update_option( BCS_SMTP_OPT_LAST_CHECK_SUCCESS, $result['success'] );

		if ( $result['success'] ) {
			$this->on_success();
		} else {
			$this->on_failure( $result );
		}

		delete_transient( 'bcs_smtp_check_lock' );
	}

	/* ─────────────────────────────────────────────────────────────────── */
	/* Success / Failure handlers                                           */
	/* ─────────────────────────────────────────────────────────────────── */

	private function on_success() {
		update_option( BCS_SMTP_OPT_CONSECUTIVE_FAILURES, 0 );
		update_option( BCS_SMTP_OPT_ALERT_SENT_COUNT, 0 );
	}

	private function on_failure( $result ) {
		$failures  = (int) get_option( BCS_SMTP_OPT_CONSECUTIVE_FAILURES, 0 ) + 1;
		update_option( BCS_SMTP_OPT_CONSECUTIVE_FAILURES, $failures );

		$threshold = (int) get_option( BCS_SMTP_OPT_FAILURE_THRESHOLD, 2 );

		if ( $failures >= $threshold ) {
			$external_down = ! $this->check_external_status( isset( $result['smtp_host'] ) ? $result['smtp_host'] : '' );
			$this->send_alert( $result, $failures, $external_down );
		}
	}

	/* ─────────────────────────────────────────────────────────────────── */
	/* External Status Check                                                */
	/* ─────────────────────────────────────────────────────────────────── */

	public function check_external_status( $host = '' ) {
		if ( empty( $host ) ) {
			return true;
		}

		// phpcs:disable WordPress.WP.AlternativeFunctions.file_system_operations_fsockopen,WordPress.WP.AlternativeFunctions.file_system_operations_fclose -- TCP socket probe; WP_Filesystem has no equivalent.
		foreach ( array( 587, 465, 25 ) as $port ) {
			$socket = @fsockopen( $host, $port, $errno, $errstr, 3 ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
			if ( $socket ) {
				fclose( $socket );
				// phpcs:enable
				return true;
			}
		}
		// phpcs:enable

		if ( false !== strpos( strtolower( $host ), 'office365' ) || false !== strpos( strtolower( $host ), 'outlook' ) ) {
			$response = wp_remote_get( 'https://status.office365.com/api/summary/', array( 'timeout' => 5 ) );
			if ( ! is_wp_error( $response ) && 200 === wp_remote_retrieve_response_code( $response ) ) {
				$body = json_decode( wp_remote_retrieve_body( $response ), true );
				if ( isset( $body['Status']['IndicatorDisplayName'] ) ) {
					return ( 'All Services Are Operational' === $body['Status']['IndicatorDisplayName'] );
				}
			}
		}

		return false;
	}

	/* ─────────────────────────────────────────────────────────────────── */
	/* Alert Dispatch                                                        */
	/* ─────────────────────────────────────────────────────────────────── */

	public function send_alert( $result, $failures, $external_down = false ) {
		if ( ! get_option( BCS_SMTP_OPT_ALERT_CHANNEL_ENABLED, false ) ) {
			return;
		}

		$channel = get_option( BCS_SMTP_OPT_ALERT_CHANNEL, 'none' );
		if ( 'none' === $channel ) {
			return;
		}

		// Respect the max notification cap (0 = unlimited).
		$max_count  = (int) get_option( BCS_SMTP_OPT_MAX_ALERT_COUNT, 0 );
		$sent_count = (int) get_option( BCS_SMTP_OPT_ALERT_SENT_COUNT, 0 );
		if ( $max_count > 0 && $sent_count >= $max_count ) {
			return;
		}

		$payload = $this->build_alert_payload( $result, $failures, $external_down );

		switch ( $channel ) {
			case 'slack':
				$this->send_slack( $payload );
				break;
			case 'teams':
				$this->send_teams( $payload );
				break;
			case 'google_chat':
				$this->send_google_chat( $payload );
				break;
			case 'discord':
				$this->send_discord( $payload );
				break;
			case 'custom':
				$this->send_custom_webhook( $payload );
				break;
		}

		update_option( BCS_SMTP_OPT_ALERT_SENT_COUNT, $sent_count + 1 );
	}

	/* ─────────────────────────────────────────────────────────────────── */
	/* Webhook host validation (SSRF mitigation)                            */
	/* ─────────────────────────────────────────────────────────────────── */

	/**
	 * Confirm a webhook URL's host matches the expected provider domain.
	 * Defense in depth alongside wp_safe_remote_post()'s own private-IP blocking.
	 *
	 * @param string $url
	 * @param string $channel 'slack'|'teams'|'google_chat'|'discord'|'custom'
	 * @return bool
	 */
	public static function is_allowed_webhook_host( $url, $channel ) {
		$parts = wp_parse_url( $url );
		if ( empty( $parts['host'] ) || empty( $parts['scheme'] ) || 'https' !== $parts['scheme'] ) {
			return false;
		}
		$host = strtolower( $parts['host'] );

		if ( 'slack' === $channel ) {
			return 'hooks.slack.com' === $host;
		}
		if ( 'teams' === $channel ) {
			// Microsoft has used several domains for Incoming Webhooks / Workflows over time.
			foreach ( array( 'webhook.office.com', 'office.com', 'logic.azure.com' ) as $suffix ) {
				if ( $host === $suffix || ( strlen( $host ) > strlen( $suffix ) + 1 && '.' . $suffix === substr( $host, -( strlen( $suffix ) + 1 ) ) ) ) {
					return true;
				}
			}
			return false;
		}
		if ( 'google_chat' === $channel ) {
			return 'chat.googleapis.com' === $host;
		}
		if ( 'discord' === $channel ) {
			foreach ( array( 'discord.com', 'discordapp.com' ) as $suffix ) {
				if ( $host === $suffix || ( strlen( $host ) > strlen( $suffix ) + 1 && '.' . $suffix === substr( $host, -( strlen( $suffix ) + 1 ) ) ) ) {
					return true;
				}
			}
			return false;
		}
		if ( 'custom' === $channel ) {
			// No fixed provider domain by design — this is an arbitrary user-supplied
			// endpoint. wp_safe_remote_post() blocks private/loopback IPs at request time;
			// here we just reject obvious IP-literal/localhost targets as a first filter.
			// parse_url() keeps the brackets around IPv6 literals (e.g. "[::1]") — strip
			// them before checking, otherwise filter_var() fails to recognize the IP.
			$host_for_ip_check = trim( $host, '[]' );
			if ( filter_var( $host_for_ip_check, FILTER_VALIDATE_IP ) || 'localhost' === $host ) {
				return false;
			}
			return true;
		}
		return false;
	}

	/* ─────────────────────────────────────────────────────────────────── */
	/* Build alert payload                                                  */
	/* ─────────────────────────────────────────────────────────────────── */

	public function build_alert_payload( $result, $failures, $external_down = false ) {
		$info       = $this->mailer->detect_smtp_plugin();
		$site_name  = get_bloginfo( 'name' );
		$site_url   = get_bloginfo( 'url' );
		$timestamp  = current_time( 'M j, Y \a\t g:i A' );
		$fail_label = $this->mailer->label_failure_type( isset( $result['failure_type'] ) ? $result['failure_type'] : '' );
		$ext_note   = $external_down ? ' (External SMTP service may be down — check provider status.)' : '';

		return array(
			'site_name'     => $site_name,
			'site_url'      => $site_url,
			'timestamp'     => $timestamp,
			'mailbox'       => isset( $result['mailbox'] )   ? $result['mailbox']   : $info['mailbox'],
			'smtp_host'     => isset( $result['smtp_host'] ) ? $result['smtp_host'] : $info['host'],
			'smtp_port'     => isset( $result['smtp_port'] ) ? $result['smtp_port'] : $info['port'],
			'plugin'        => $info['plugin'],
			'error_msg'     => isset( $result['error_msg'] ) ? $result['error_msg'] : 'No details available.',
			'failure_type'  => $fail_label,
			'source_ip'     => isset( $result['source_ip'] ) ? $result['source_ip'] : '—',
			'failures'      => $failures,
			'external_down' => $external_down,
			'ext_note'      => $ext_note,
		);
	}

	/* ─────────────────────────────────────────────────────────────────── */
	/* Slack                                                                */
	/* ─────────────────────────────────────────────────────────────────── */

	public function send_slack( $payload ) {
		$webhook = get_option( BCS_SMTP_OPT_SLACK_WEBHOOK_URL, '' );
		if ( empty( $webhook ) || ! self::is_allowed_webhook_host( $webhook, 'slack' ) ) {
			return;
		}

		$text = sprintf(
			":rotating_light: *WordPress SMTP Alert — %s*\n" .
			">*Time:* %s\n" .
			">*Site:* <%s|%s>\n" .
			">*Sending mailbox:* `%s`\n" .
			">*SMTP host:* `%s:%s`\n" .
			">*Plugin:* %s\n" .
			">*Error:* %s\n" .
			">*Failure type:* %s\n" .
			">*Source IP:* %s\n" .
			">*Consecutive failures:* %d%s",
			$payload['site_name'],
			$payload['timestamp'],
			$payload['site_url'], $payload['site_name'],
			$payload['mailbox'],
			$payload['smtp_host'], $payload['smtp_port'],
			$payload['plugin'],
			$payload['error_msg'],
			$payload['failure_type'],
			$payload['source_ip'],
			$payload['failures'],
			$payload['ext_note']
		);

		wp_safe_remote_post( $webhook, array(
			'body'    => wp_json_encode( array( 'text' => $text ) ),
			'headers' => array( 'Content-Type' => 'application/json' ),
			'timeout' => 10,
		) );
	}

	/* ─────────────────────────────────────────────────────────────────── */
	/* Microsoft Teams                                                       */
	/* ─────────────────────────────────────────────────────────────────── */

	public function send_teams( $payload ) {
		$webhook = get_option( BCS_SMTP_OPT_TEAMS_WEBHOOK_URL, '' );
		if ( empty( $webhook ) || ! self::is_allowed_webhook_host( $webhook, 'teams' ) ) {
			return;
		}

		$card = array(
			'@type'      => 'MessageCard',
			'@context'   => 'http://schema.org/extensions',
			'themeColor' => 'FF0000',
			'summary'    => 'WordPress SMTP Failure Alert',
			'sections'   => array(
				array(
					'activityTitle'    => sprintf( '🚨 SMTP Failure — %s', $payload['site_name'] ),
					'activitySubtitle' => $payload['timestamp'],
					'facts'            => array(
						array( 'name' => 'Site',                 'value' => $payload['site_url'] ),
						array( 'name' => 'Sending Mailbox',      'value' => $payload['mailbox'] ),
						array( 'name' => 'SMTP Host',            'value' => $payload['smtp_host'] . ':' . $payload['smtp_port'] ),
						array( 'name' => 'Plugin Used',          'value' => $payload['plugin'] ),
						array( 'name' => 'Error',                'value' => $payload['error_msg'] ),
						array( 'name' => 'Failure Type',         'value' => $payload['failure_type'] ),
						array( 'name' => 'Source IP',            'value' => $payload['source_ip'] ),
						array( 'name' => 'Consecutive Failures', 'value' => (string) $payload['failures'] ),
					),
					'markdown' => true,
				),
			),
		);

		if ( $payload['external_down'] ) {
			$card['sections'][] = array(
				'text' => '⚠️ External SMTP service may be down — check your provider\'s status page before escalating.',
			);
		}

		wp_safe_remote_post( $webhook, array(
			'body'    => wp_json_encode( $card ),
			'headers' => array( 'Content-Type' => 'application/json' ),
			'timeout' => 10,
		) );
	}

	/* ─────────────────────────────────────────────────────────────────── */
	/* Google Chat                                                          */
	/* ─────────────────────────────────────────────────────────────────── */

	public function send_google_chat( $payload ) {
		$webhook = get_option( BCS_SMTP_OPT_GOOGLE_CHAT_WEBHOOK_URL, '' );
		if ( empty( $webhook ) || ! self::is_allowed_webhook_host( $webhook, 'google_chat' ) ) {
			return;
		}

		$text = sprintf(
			"🚨 *WordPress SMTP Alert — %s*\n" .
			"*Time:* %s\n" .
			"*Site:* <%s|%s>\n" .
			"*Sending mailbox:* `%s`\n" .
			"*SMTP host:* `%s:%s`\n" .
			"*Plugin:* %s\n" .
			"*Error:* %s\n" .
			"*Failure type:* %s\n" .
			"*Source IP:* %s\n" .
			"*Consecutive failures:* %d%s",
			$payload['site_name'],
			$payload['timestamp'],
			$payload['site_url'], $payload['site_name'],
			$payload['mailbox'],
			$payload['smtp_host'], $payload['smtp_port'],
			$payload['plugin'],
			$payload['error_msg'],
			$payload['failure_type'],
			$payload['source_ip'],
			$payload['failures'],
			$payload['ext_note']
		);

		wp_safe_remote_post( $webhook, array(
			'body'    => wp_json_encode( array( 'text' => $text ) ),
			'headers' => array( 'Content-Type' => 'application/json' ),
			'timeout' => 10,
		) );
	}

	/* ─────────────────────────────────────────────────────────────────── */
	/* Discord                                                              */
	/* ─────────────────────────────────────────────────────────────────── */

	public function send_discord( $payload ) {
		$webhook = get_option( BCS_SMTP_OPT_DISCORD_WEBHOOK_URL, '' );
		if ( empty( $webhook ) || ! self::is_allowed_webhook_host( $webhook, 'discord' ) ) {
			return;
		}

		// Discord messages don't support Slack-style <url|text> link aliasing — the
		// site URL is appended plainly so it still autolinks.
		$content = sprintf(
			"🚨 **WordPress SMTP Alert — %s**\n" .
			"**Time:** %s\n" .
			"**Site:** %s\n" .
			"**Sending mailbox:** `%s`\n" .
			"**SMTP host:** `%s:%s`\n" .
			"**Plugin:** %s\n" .
			"**Error:** %s\n" .
			"**Failure type:** %s\n" .
			"**Source IP:** %s\n" .
			"**Consecutive failures:** %d%s",
			$payload['site_name'],
			$payload['timestamp'],
			$payload['site_url'],
			$payload['mailbox'],
			$payload['smtp_host'], $payload['smtp_port'],
			$payload['plugin'],
			$payload['error_msg'],
			$payload['failure_type'],
			$payload['source_ip'],
			$payload['failures'],
			$payload['ext_note']
		);

		wp_safe_remote_post( $webhook, array(
			'body'    => wp_json_encode( array( 'content' => $content ) ),
			'headers' => array( 'Content-Type' => 'application/json' ),
			'timeout' => 10,
		) );
	}

	/* ─────────────────────────────────────────────────────────────────── */
	/* Generic / Custom webhook                                             */
	/* ─────────────────────────────────────────────────────────────────── */

	/**
	 * POST a structured JSON payload (not a chat-formatted message) so this channel
	 * is usable as a generic integration point — Zapier, Make, n8n, or any internal
	 * endpoint that wants to consume individual fields rather than a text blob.
	 */
	public function send_custom_webhook( $payload ) {
		$webhook = get_option( BCS_SMTP_OPT_CUSTOM_WEBHOOK_URL, '' );
		if ( empty( $webhook ) || ! self::is_allowed_webhook_host( $webhook, 'custom' ) ) {
			return;
		}

		$body = array(
			'event'                 => 'smtp_failure',
			'site_name'             => $payload['site_name'],
			'site_url'              => $payload['site_url'],
			'timestamp'             => $payload['timestamp'],
			'mailbox'               => $payload['mailbox'],
			'smtp_host'             => $payload['smtp_host'],
			'smtp_port'             => $payload['smtp_port'],
			'plugin'                => $payload['plugin'],
			'error_msg'             => $payload['error_msg'],
			'failure_type'          => $payload['failure_type'],
			'source_ip'             => $payload['source_ip'],
			'consecutive_failures'  => $payload['failures'],
			'external_service_down' => $payload['external_down'],
		);

		wp_safe_remote_post( $webhook, array(
			'body'    => wp_json_encode( $body ),
			'headers' => array( 'Content-Type' => 'application/json' ),
			'timeout' => 10,
		) );
	}
}
