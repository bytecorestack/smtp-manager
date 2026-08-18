<?php
/**
 * SMTP configuration, PHPMailer setup, and email-logging.
 *
 * @package BCS_SMTP_Manager
 * @since   1.0
 */

if ( ! defined( 'ABSPATH' ) ) { exit; }

class BCS_SMTP_Mailer {

	/** @var BCS_SMTP_DB|null */
	private $db;

	/** Log-row ID of the email currently being sent. */
	public $pending_log_id = null;

	/** Body/format of the email currently being sent — held in memory only, never persisted unless the send fails. */
	private $pending_body        = '';
	private $pending_body_format = 'text';

	public function __construct( $db = null ) {
		$this->db = $db;
	}

	/* ─────────────────────────────────────────────────────────────────── */
	/* Hook registration (called from Core after all classes are wired)    */
	/* ─────────────────────────────────────────────────────────────────── */

	public function init_hooks() {
		// Override From address when built-in SMTP is enabled.
		add_filter( 'wp_mail_from',      array( $this, 'get_from_email' ) );
		add_filter( 'wp_mail_from_name', array( $this, 'get_from_name' ) );

		// Email logging — hook early so we capture the original args.
		add_filter( 'wp_mail',        array( $this, 'capture_outgoing_email' ), 1 );
		add_action( 'wp_mail_failed', array( $this, 'on_email_failed' ) );

		// PHPMailer init — configure SMTP settings AND set up post-send logging.
		// Priority 99: run after other SMTP plugins so we're not overridden.
		add_action( 'phpmailer_init', array( $this, 'on_phpmailer_init' ), 99 );
	}

	/* ─────────────────────────────────────────────────────────────────── */
	/* From-address filters                                                 */
	/* ─────────────────────────────────────────────────────────────────── */

	public function get_from_email( $email ) {
		if ( get_option( 'bcs_smtp_enabled' ) ) {
			$from = get_option( 'bcs_from_email', '' );
			if ( $from && is_email( $from ) ) {
				return $from;
			}
		}
		return $email;
	}

	public function get_from_name( $name ) {
		if ( get_option( 'bcs_smtp_enabled' ) ) {
			$from_name = get_option( 'bcs_from_name', '' );
			if ( $from_name ) {
				return $from_name;
			}
		}
		return $name;
	}

	/* ─────────────────────────────────────────────────────────────────── */
	/* Email logging                                                        */
	/* ─────────────────────────────────────────────────────────────────── */

	/**
	 * wp_mail filter — capture email data before send; create a 'pending' log row.
	 * Must return $args unchanged.
	 */
	public function capture_outgoing_email( $args ) {
		if ( ! $this->db ) {
			return $args;
		}

		$to = isset( $args['to'] ) ? $args['to'] : '';
		if ( is_array( $to ) ) {
			$to = implode( ', ', $to );
		}

		// Normalize headers to an array.
		$headers = isset( $args['headers'] ) ? $args['headers'] : array();
		if ( is_string( $headers ) ) {
			$headers = explode( "\n", str_replace( "\r\n", "\n", $headers ) );
		}
		$headers = array_values( array_filter( array_map( 'trim', (array) $headers ) ) );

		// Try to extract From from headers; fall back to the wp_mail_from default.
		// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- filtering a WordPress core hook, not registering a custom one.
		$from_address = apply_filters( 'wp_mail_from', get_option( 'admin_email' ) );
		foreach ( $headers as $header ) {
			list( $hname, $hval ) = array_pad( explode( ':', $header, 2 ), 2, '' );
			if ( 'from' === strtolower( trim( $hname ) ) ) {
				$from_address = trim( $hval );
				break;
			}
		}

		// Inject a unique tracking ID so ESP webhooks can match this log row.
		$tracking_id = 'bcs-smtp-' . wp_generate_uuid4();
		$headers[]   = 'X-BPTSM-ID: ' . $tracking_id;
		$args['headers'] = $headers;

		// Note: message body/headers are NOT persisted to the log table for successful/unconfirmed
		// sends — only delivery metadata is stored (see readme.txt "What is tracked"). The body is
		// held here in memory only; it's written to the DB by on_email_failed() below, and only
		// then, only when the send actually fails, and only if the opt-in retention setting is on.
		$this->pending_body        = isset( $args['message'] ) ? (string) $args['message'] : '';
		$this->pending_body_format = ( false !== stripos( implode( ' ', $headers ), 'text/html' ) ) ? 'html' : 'text';

		$this->pending_log_id = $this->db->log_email( array(
			'subject'      => isset( $args['subject'] ) ? $args['subject'] : '',
			'from_address' => $from_address,
			'to_address'   => $to,
			'status'       => 'pending',
			'message_id'   => $tracking_id,
		) );

		return $args;
	}

	/**
	 * phpmailer_init action — configure PHPMailer with our SMTP settings (if enabled)
	 * and set an action_function callback to finalize the log row on send.
	 *
	 * @param \PHPMailer\PHPMailer\PHPMailer $phpmailer
	 */
	public function on_phpmailer_init( $phpmailer ) {
		$smtp_enabled = (bool) get_option( 'bcs_smtp_enabled' );

		if ( $smtp_enabled ) {
			$this->configure_phpmailer( $phpmailer );
		}

		if ( $this->db && $this->pending_log_id ) {
			$log_id = $this->pending_log_id;
			$db     = $this->db;

			// When our SMTP is active, log our configured From rather than $phpmailer->From,
			// which another plugin at lower priority may have already overridden.
			if ( $smtp_enabled ) {
				$from_email = get_option( 'bcs_from_email', get_option( 'admin_email' ) );
				$from_name  = get_option( 'bcs_from_name', '' );
				$from_str   = trim( $from_name ) !== '' ? $from_name . ' <' . $from_email . '>' : $from_email;
				$db->update_email_log_from( $log_id, $from_str );
			}

			$phpmailer->action_function = function ( $is_sent ) use ( $log_id, $db ) {
				$db->update_email_log_status( $log_id, $is_sent ? 'success' : 'unconfirmed' );
			};
		}
	}

	/**
	 * wp_mail_failed action — mark the pending log row as 'failed' with the error.
	 *
	 * @param \WP_Error $error
	 */
	public function on_email_failed( $error ) {
		if ( $this->db && $this->pending_log_id ) {
			$msg = is_wp_error( $error ) ? $error->get_error_message() : 'Unknown error';
			$this->db->update_email_log_status( $this->pending_log_id, 'failed', $msg );

			if ( get_option( BCS_SMTP_OPT_STORE_FAILED_BODY, false ) && '' !== $this->pending_body ) {
				$this->db->update_email_log_body( $this->pending_log_id, $this->pending_body, $this->pending_body_format );
			}

			$this->pending_log_id     = null;
			$this->pending_body        = '';
			$this->pending_body_format = 'text';
		}
	}

	/* ─────────────────────────────────────────────────────────────────── */
	/* Resend a failed email                                                */
	/* ─────────────────────────────────────────────────────────────────── */

	/**
	 * Resend a previously logged, failed email using its stored body.
	 * Re-enters the normal wp_mail()/capture/log hook chain, so a fresh log row
	 * is created for the resend attempt — the original row is untouched other
	 * than its resend_count/last_resend_at audit fields.
	 *
	 * @param  int $log_id
	 * @return array { success: bool, message: string }
	 */
	public function resend_stored_email( $log_id ) {
		if ( ! $this->db ) {
			return array( 'success' => false, 'message' => __( 'Internal error — database unavailable.', 'bcs-smtp-manager' ) );
		}

		$row = $this->db->get_email_log_row( $log_id );
		if ( ! $row ) {
			return array( 'success' => false, 'message' => __( 'Log entry not found.', 'bcs-smtp-manager' ) );
		}
		if ( 'failed' !== $row['status'] ) {
			return array( 'success' => false, 'message' => __( 'Only failed emails can be resent.', 'bcs-smtp-manager' ) );
		}
		if ( empty( $row['body'] ) ) {
			return array( 'success' => false, 'message' => __( 'No stored content to resend — enable "Store failed email content" in the Config tab before the failure occurs.', 'bcs-smtp-manager' ) );
		}
		if ( empty( $row['to_address'] ) ) {
			return array( 'success' => false, 'message' => __( 'Log entry has no recipient address.', 'bcs-smtp-manager' ) );
		}

		$headers = array();
		if ( 'html' === $row['body_format'] ) {
			$headers[] = 'Content-Type: text/html; charset=UTF-8';
		}

		$this->db->increment_resend_count( $log_id );

		$sent = wp_mail( $row['to_address'], $row['subject'], $row['body'], $headers );

		return array(
			'success' => (bool) $sent,
			'message' => $sent
				? __( 'Resend attempted — check the Email Log for the new entry\'s delivery status.', 'bcs-smtp-manager' )
				: __( 'wp_mail() returned false when resending — check the new log entry for details.', 'bcs-smtp-manager' ),
		);
	}

	/* ─────────────────────────────────────────────────────────────────── */
	/* Password encryption at rest                                          */
	/* ─────────────────────────────────────────────────────────────────── */

	/**
	 * Encrypt a plaintext password for storage in wp_options.
	 * Keyed off this install's AUTH salt, so the ciphertext is unusable outside this site.
	 *
	 * @param  string $plain
	 * @return string Encrypted value (prefixed 'enc:'), or the plain value if openssl is unavailable.
	 */
	public function encrypt_password( $plain ) {
		if ( '' === $plain || ! function_exists( 'openssl_encrypt' ) ) {
			return $plain;
		}
		$key    = hash( 'sha256', wp_salt( 'auth' ), true );
		$iv     = random_bytes( 16 );
		$cipher = openssl_encrypt( $plain, 'aes-256-cbc', $key, OPENSSL_RAW_DATA, $iv );
		if ( false === $cipher ) {
			return $plain;
		}
		return 'enc:' . base64_encode( $iv . $cipher ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode -- ciphertext encoding, not obfuscation.
	}

	/**
	 * Decrypt a password previously stored via encrypt_password().
	 * Values without the 'enc:' prefix are treated as legacy plaintext (pre-encryption upgrade)
	 * and returned as-is, so existing installs keep working until their next save.
	 *
	 * @param  string $stored
	 * @return string
	 */
	public function decrypt_password( $stored ) {
		if ( '' === $stored || 0 !== strpos( $stored, 'enc:' ) ) {
			return $stored;
		}
		if ( ! function_exists( 'openssl_decrypt' ) ) {
			return '';
		}
		$raw = base64_decode( substr( $stored, 4 ) ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_decode -- ciphertext decoding, not obfuscation.
		if ( false === $raw || strlen( $raw ) <= 16 ) {
			return '';
		}
		$iv     = substr( $raw, 0, 16 );
		$cipher = substr( $raw, 16 );
		$key    = hash( 'sha256', wp_salt( 'auth' ), true );
		$plain  = openssl_decrypt( $cipher, 'aes-256-cbc', $key, OPENSSL_RAW_DATA, $iv );
		return false === $plain ? '' : $plain;
	}

	/** Convenience: read + decrypt the stored SMTP password in one call. */
	public function get_smtp_password() {
		return $this->decrypt_password( get_option( 'bcs_smtp_password', '' ) );
	}

	/* ─────────────────────────────────────────────────────────────────── */
	/* PHPMailer SMTP configuration                                         */
	/* ─────────────────────────────────────────────────────────────────── */

	/**
	 * Inject our SMTP settings into PHPMailer.
	 *
	 * @param \PHPMailer\PHPMailer\PHPMailer $phpmailer
	 */
	private function configure_phpmailer( $phpmailer ) {
		$host       = get_option( 'bcs_smtp_host', '' );
		$port       = (int) get_option( 'bcs_smtp_port', 587 );
		$encryption = get_option( 'bcs_smtp_encryption', 'tls' );
		$auto_tls   = (bool) get_option( 'bcs_auto_tls', true );
		$auth       = (bool) get_option( 'bcs_smtp_auth', false );
		$username   = get_option( 'bcs_smtp_username', '' );
		$password   = $this->get_smtp_password();

		if ( empty( $host ) ) {
			return;
		}

		$phpmailer->isSMTP();
		$phpmailer->Host = $host;
		$phpmailer->Port = $port;

		switch ( $encryption ) {
			case 'ssl':
				$phpmailer->SMTPSecure  = 'ssl';
				$phpmailer->SMTPAutoTLS = false;
				break;
			case 'tls':
				$phpmailer->SMTPSecure  = 'tls';
				$phpmailer->SMTPAutoTLS = $auto_tls;
				break;
			default: // none
				$phpmailer->SMTPSecure  = '';
				$phpmailer->SMTPAutoTLS = false;
				break;
		}

		$phpmailer->SMTPAuth = $auth;
		if ( $auth && $username ) {
			$phpmailer->Username = $username;
			$phpmailer->Password = $password;
		}

		// Force From to our configured address so SMTP auth always matches,
		// even when CF7 or another plugin sets a different From header.
		$from_email = get_option( 'bcs_from_email', '' );
		$from_name  = get_option( 'bcs_from_name', '' );
		if ( $from_email ) {
			$phpmailer->setFrom( $from_email, $from_name ?: '' );
		}
	}

	/* ─────────────────────────────────────────────────────────────────── */
	/* SMTP Plugin Detection (used by Config tab)                           */
	/* ─────────────────────────────────────────────────────────────────── */

	/**
	 * Detect the active SMTP plugin (or our own config) and return its settings.
	 *
	 * @return array {plugin, host, port, encryption, mailbox, auth_type, version}
	 */
	public function detect_smtp_plugin() {
		// Our own built-in SMTP takes priority when enabled.
		if ( get_option( 'bcs_smtp_enabled' ) ) {
			$enc = get_option( 'bcs_smtp_encryption', 'tls' );
			return array(
				'plugin'     => 'ByteCoreStack SMTP (Built-in)',
				'host'       => get_option( 'bcs_smtp_host', '' ),
				'port'       => (string) get_option( 'bcs_smtp_port', 587 ),
				'encryption' => $enc,
				'mailbox'    => get_option( 'bcs_from_email', get_option( 'admin_email' ) ),
				'auth_type'  => get_option( 'bcs_smtp_auth' ) ? 'SMTP Credentials' : 'None',
				'version'    => BCS_SMTP_VERSION,
			);
		}

		// WP Mail SMTP — constant only defined when plugin is active/loaded.
		if ( defined( 'WPMS_PLUGIN_VER' ) ) {
			return $this->read_wp_mail_smtp();
		}
		// FluentSMTP — constant only defined when plugin is active/loaded.
		if ( defined( 'FLUENTMAIL' ) ) {
			return $this->read_fluent_smtp();
		}
		// Post SMTP — class only exists when plugin is active.
		if ( class_exists( 'PostmanOptions' ) || class_exists( 'PostSMTPController' ) ) {
			return $this->read_post_smtp();
		}
		// Easy WP SMTP — class only exists when plugin is active.
		if ( class_exists( 'EasyWPSMTP' ) || class_exists( 'EasyWPSMTP\Plugin' ) ) {
			return $this->read_easy_wp_smtp();
		}
		// WP SMTP (simple plugin).
		if ( get_option( 'smtp_host' ) ) {
			return array(
				'plugin'     => 'WP SMTP',
				'host'       => get_option( 'smtp_host', '' ),
				'port'       => get_option( 'smtp_port', '587' ),
				'encryption' => get_option( 'smtp_ssl', 'tls' ),
				'mailbox'    => get_option( 'smtp_from', get_option( 'admin_email' ) ),
				'auth_type'  => 'SMTP Credentials',
				'version'    => '—',
			);
		}
		// WordPress default (PHP mail).
		return array(
			'plugin'     => 'WordPress Default (PHP mail)',
			'host'       => 'localhost',
			'port'       => '25',
			'encryption' => 'none',
			'mailbox'    => get_option( 'admin_email' ),
			'auth_type'  => 'None',
			'version'    => '—',
		);
	}

	private function read_wp_mail_smtp() {
		$opts       = get_option( 'wp_mail_smtp', array() );
		$mail       = isset( $opts['mail'] ) ? $opts['mail'] : array();
		$smtp       = isset( $opts['smtp'] ) ? $opts['smtp'] : array();
		$mailer     = isset( $mail['mailer'] ) ? $mail['mailer'] : 'smtp';
		$auth_map   = array(
			'gmail' => 'Google OAuth', 'outlook' => 'Microsoft 365 OAuth',
			'zoho' => 'Zoho OAuth', 'sendgrid' => 'SendGrid API Key',
			'mailgun' => 'Mailgun API Key', 'sendinblue' => 'Sendinblue API Key',
			'smtp' => 'SMTP Credentials',
		);
		return array(
			'plugin'     => 'WP Mail SMTP',
			'host'       => isset( $smtp['host'] )       ? $smtp['host']           : '',
			'port'       => isset( $smtp['port'] )       ? (string) $smtp['port']  : '587',
			'encryption' => isset( $smtp['encryption'] ) ? $smtp['encryption']     : 'tls',
			'mailbox'    => isset( $mail['from_email'] ) ? $mail['from_email']     : get_option( 'admin_email' ),
			'auth_type'  => isset( $auth_map[ $mailer ] ) ? $auth_map[ $mailer ]  : ucfirst( $mailer ),
			'version'    => defined( 'WPMS_PLUGIN_VER' ) ? WPMS_PLUGIN_VER        : '—',
		);
	}

	private function read_fluent_smtp() {
		$settings = get_option( 'fluentmail-settings', array() );
		$conn     = isset( $settings['connections'] ) ? $settings['connections'] : array();
		$default  = ! empty( $conn ) ? reset( $conn ) : array();
		$ps       = isset( $default['provider_settings'] ) ? $default['provider_settings'] : array();
		return array(
			'plugin'     => 'FluentSMTP',
			'host'       => isset( $ps['host'] )       ? $ps['host']           : '',
			'port'       => isset( $ps['port'] )       ? (string) $ps['port']  : '587',
			'encryption' => isset( $ps['encryption'] ) ? $ps['encryption']     : 'tls',
			'mailbox'    => isset( $default['sender_email'] ) ? $default['sender_email'] : get_option( 'admin_email' ),
			'auth_type'  => isset( $ps['driver'] ) ? ucfirst( $ps['driver'] ) : 'SMTP',
			'version'    => defined( 'FLUENTMAIL_PLUGIN_VERSION' ) ? FLUENTMAIL_PLUGIN_VERSION : '—',
		);
	}

	private function read_post_smtp() {
		return array(
			'plugin'     => 'Post SMTP',
			'host'       => get_option( 'postman_hostname', '' ),
			'port'       => (string) get_option( 'postman_port', '587' ),
			'encryption' => get_option( 'postman_security', 'tls' ),
			'mailbox'    => get_option( 'postman_email_address', get_option( 'admin_email' ) ),
			'auth_type'  => get_option( 'postman_authentication_type', 'Password' ),
			'version'    => '—',
		);
	}

	private function read_easy_wp_smtp() {
		$opts = get_option( 'swpsmtp_options', array() );
		return array(
			'plugin'     => 'Easy WP SMTP',
			'host'       => isset( $opts['host'] )             ? $opts['host']             : '',
			'port'       => isset( $opts['port'] )             ? (string) $opts['port']    : '587',
			'encryption' => isset( $opts['type_encryption'] )  ? $opts['type_encryption']  : 'tls',
			'mailbox'    => isset( $opts['from_email'] )       ? $opts['from_email']       : get_option( 'admin_email' ),
			'auth_type'  => 'SMTP Credentials',
			'version'    => '—',
		);
	}

	/** Returns a simplified snapshot for change detection. */
	public function get_smtp_snapshot() {
		$info = $this->detect_smtp_plugin();
		return array(
			'plugin'     => $info['plugin'],
			'host'       => $info['host'],
			'port'       => $info['port'],
			'encryption' => $info['encryption'],
			'mailbox'    => $info['mailbox'],
			'auth_type'  => $info['auth_type'],
		);
	}

	/* ─────────────────────────────────────────────────────────────────── */
	/* Silent Connection Test (used by automated health checks)            */
	/* ─────────────────────────────────────────────────────────────────── */

	/**
	 * Test SMTP connectivity via TCP without sending any email.
	 *
	 * @return array {success, error_msg, failure_type, smtp_host, smtp_port, mailbox, source_ip}
	 */
	public function test_smtp_connection() {
		$info = $this->detect_smtp_plugin();
		$host = $info['host'];
		$port = (int) ( $info['port'] ?: 587 );

		$base = array(
			'smtp_host' => $host,
			'smtp_port' => (string) $port,
			'mailbox'   => $info['mailbox'],
			'source_ip' => $this->get_source_ip(),
		);

		// No SMTP host configured — don't try PHP mail() as fallback; report clearly.
		if ( empty( $host ) ) {
			return array_merge( $base, array(
				'success'      => false,
				'error_msg'    => 'No SMTP host configured. Enter your SMTP server details in the Settings tab and save first.',
				'failure_type' => 'not_configured',
			) );
		}

		// Using WordPress default PHP mail() — TCP test not meaningful; check if mail() is callable.
		if ( 'WordPress Default (PHP mail)' === $info['plugin'] ) {
			if ( ! function_exists( 'mail' ) || ! is_callable( 'mail' ) ) {
				return array_merge( $base, array(
					'success'      => false,
					'error_msg'    => "PHP mail() is not available on this server. Configure SMTP in the Settings tab for reliable email delivery.",
					'failure_type' => 'mail_unavailable',
				) );
			}
			return array_merge( $base, array(
				'success'      => true,
				'error_msg'    => null,
				'failure_type' => null,
			) );
		}

		$encryption = strtolower( $info['encryption'] ?: 'tls' );
		$timeout    = 8;

		// SSL wrapper requires the openssl extension.
		if ( 'ssl' === $encryption ) {
			if ( ! extension_loaded( 'openssl' ) ) {
				return array_merge( $base, array(
					'success'      => false,
					'error_msg'    => "SSL encryption requires the PHP openssl extension, which is not loaded on this server. Enable it in php.ini (extension=openssl) or switch to TLS on port 587.",
					'failure_type' => 'plugin_failure',
				) );
			}
			$conn_host = 'ssl://' . $host;
		} else {
			// TLS/STARTTLS: plain TCP connect first, upgrade after EHLO.
			$conn_host = $host;
		}

		// phpcs:disable WordPress.WP.AlternativeFunctions.file_system_operations_fsockopen,WordPress.WP.AlternativeFunctions.file_system_operations_fwrite,WordPress.WP.AlternativeFunctions.file_system_operations_fclose -- raw TCP socket for SMTP protocol; WP_Filesystem has no socket API.
		// phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
		$socket = @fsockopen( $conn_host, $port, $errno, $errstr, $timeout );
		if ( ! $socket ) {
			$hint = '';
			if ( $errno === 0 || false !== strpos( strtolower( $errstr ), 'refused' ) ) {
				$hint = ' — the port may be blocked by a firewall or the host is incorrect.';
			} elseif ( false !== strpos( strtolower( $errstr ), 'timed out' ) || false !== strpos( strtolower( $errstr ), 'timeout' ) ) {
				$hint = ' — connection timed out. Check the host/port and that outbound port ' . $port . ' is not blocked.';
			}
			return array_merge( $base, array(
				'success'      => false,
				'error_msg'    => "Cannot connect to {$host}:{$port} — {$errstr} (errno {$errno}){$hint}",
				'failure_type' => 'plugin_failure',
			) );
		}

		stream_set_timeout( $socket, $timeout );
		$banner = fgets( $socket, 1024 );
		if ( ! $banner || '220' !== substr( ltrim( $banner ), 0, 3 ) ) {
			fclose( $socket );
			return array_merge( $base, array(
				'success'      => false,
				'error_msg'    => 'SMTP server did not return 220 banner. Got: ' . trim( $banner ?: 'no response' ),
				'failure_type' => 'smtp_rejection',
			) );
		}

		$localhost = gethostname() ?: 'localhost';
		fwrite( $socket, "EHLO {$localhost}\r\n" );
		$ehlo_ok   = false;
		$starttls_offered = false;
		while ( $line = fgets( $socket, 1024 ) ) {
			if ( '250' === substr( ltrim( $line ), 0, 3 ) ) { $ehlo_ok = true; }
			if ( false !== stripos( $line, 'STARTTLS' ) )  { $starttls_offered = true; }
			if ( strlen( $line ) >= 4 && ' ' === $line[3] ) { break; }
		}

		if ( ! $ehlo_ok ) {
			fwrite( $socket, "QUIT\r\n" );
			fclose( $socket );
			return array_merge( $base, array(
				'success'      => false,
				'error_msg'    => "SMTP EHLO handshake failed for {$host}:{$port}.",
				'failure_type' => 'smtp_rejection',
			) );
		}

		// TLS was selected but the server doesn't even advertise STARTTLS — the real send would fail. Don't report success.
		if ( 'tls' === $encryption && ! $starttls_offered ) {
			fwrite( $socket, "QUIT\r\n" );
			fclose( $socket );
			return array_merge( $base, array(
				'success'      => false,
				'error_msg'    => "Server at {$host}:{$port} does not advertise STARTTLS support, but TLS encryption is selected. Try SSL on port 465, or None on port 25.",
				'failure_type' => 'plugin_failure',
			) );
		}

		// STARTTLS upgrade for TLS connections so AUTH can be tested securely.
		$tls_ok = false;
		if ( 'tls' === $encryption && $starttls_offered && extension_loaded( 'openssl' ) ) {
			fwrite( $socket, "STARTTLS\r\n" );
			$stls_resp = fgets( $socket, 1024 );
			if ( '220' === substr( trim( $stls_resp ), 0, 3 ) ) {
				// phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
				$tls_ok = @stream_socket_enable_crypto( $socket, true, STREAM_CRYPTO_METHOD_TLS_CLIENT );
				if ( $tls_ok ) {
					fwrite( $socket, "EHLO {$localhost}\r\n" );
					while ( $line = fgets( $socket, 1024 ) ) {
						if ( strlen( $line ) >= 4 && ' ' === $line[3] ) { break; }
					}
				}
			}

			// The server offered STARTTLS and we attempted the upgrade, but it failed — the
			// real send (which requires this same upgrade) would fail too. Don't report success.
			if ( ! $tls_ok ) {
				fwrite( $socket, "QUIT\r\n" );
				fclose( $socket );
				return array_merge( $base, array(
					'success'      => false,
					'error_msg'    => "STARTTLS upgrade failed for {$host}:{$port} after the server advertised support for it.",
					'failure_type' => 'plugin_failure',
				) );
			}
		}

		// Test SMTP AUTH LOGIN when credentials are configured. Reachable for SSL, successfully-upgraded
		// TLS, and also plain/'none' connections — matching exactly what a real send would attempt, so a
		// bad username/password doesn't get silently reported as a healthy connection.
		$auth     = (bool) get_option( 'bcs_smtp_auth', false );
		$username = get_option( 'bcs_smtp_username', '' );
		$password = $this->get_smtp_password();

		if ( $auth && $username && $password ) {
			fwrite( $socket, "AUTH LOGIN\r\n" );
			$auth_resp = fgets( $socket, 1024 );
			if ( '334' === substr( trim( $auth_resp ), 0, 3 ) ) {
				fwrite( $socket, base64_encode( $username ) . "\r\n" );
				$user_resp = fgets( $socket, 1024 );
				if ( '334' === substr( trim( $user_resp ), 0, 3 ) ) {
					fwrite( $socket, base64_encode( $password ) . "\r\n" );
					$pass_resp = fgets( $socket, 1024 );
					fwrite( $socket, "QUIT\r\n" );
					fclose( $socket );
					if ( '235' !== substr( trim( $pass_resp ), 0, 3 ) ) {
						return array_merge( $base, array(
							'success'      => false,
							'error_msg'    => 'Authentication failed: ' . trim( $pass_resp ) . ' — Verify your username and password (or app password).',
							'failure_type' => 'auth_failure',
						) );
					}
					return array_merge( $base, array(
						'success'      => true,
						'error_msg'    => null,
						'failure_type' => null,
					) );
				}
			}
			// AUTH LOGIN not accepted — server may use a different mechanism.
			fwrite( $socket, "QUIT\r\n" );
			fclose( $socket );
			return array_merge( $base, array(
				'success'      => true,
				'error_msg'    => null,
				'failure_type' => null,
				'auth_note'    => 'Connection OK — AUTH LOGIN not supported by this server; credentials will be verified on send.',
			) );
		}

		fwrite( $socket, "QUIT\r\n" );
		fclose( $socket );
		// phpcs:enable

		return array_merge( $base, array(
			'success'      => true,
			'error_msg'    => null,
			'failure_type' => null,
		) );
	}

	/* ─────────────────────────────────────────────────────────────────── */
	/* Manual Test Email Send                                               */
	/* ─────────────────────────────────────────────────────────────────── */

	/**
	 * Send a real test email and return a structured result.
	 *
	 * @param string $to
	 * @param string $subject
	 * @param string $body
	 * @return array {success, error_msg, failure_type, smtp_host, smtp_port, mailbox, source_ip}
	 */
	public function send_test_email( $to, $subject = '', $body = '' ) {
		$info      = $this->detect_smtp_plugin();
		$site_name = get_bloginfo( 'name' );
		$site_url  = get_bloginfo( 'url' );
		$timestamp = current_time( 'M j, Y \a\t g:i A' );

		if ( empty( $subject ) ) {
			/* translators: %s: site name */
			$subject = sprintf( __( '[SMTP Test] %s', 'bcs-smtp-manager' ), $site_name );
		}
		if ( empty( $body ) ) {
			$body = $this->build_test_email_html( $site_name, $site_url, $timestamp, $info, $to );
		}

		$headers = array( 'Content-Type: text/html; charset=UTF-8' );

		$captured_error = '';
		$error_catcher  = function( $error ) use ( &$captured_error ) {
			if ( is_wp_error( $error ) ) {
				$captured_error = $error->get_error_message();
			}
		};
		add_action( 'wp_mail_failed', $error_catcher );

		ob_start();
		try {
			$sent = wp_mail( $to, $subject, $body, $headers );
		} catch ( \Exception $e ) {
			$sent = false;
			if ( empty( $captured_error ) ) {
				$captured_error = $e->getMessage();
			}
		}
		ob_end_clean();

		remove_action( 'wp_mail_failed', $error_catcher );

		if ( $sent ) {
			return array(
				'success'      => true,
				'error_msg'    => null,
				'failure_type' => null,
				'smtp_host'    => $info['host'],
				'smtp_port'    => $info['port'],
				'mailbox'      => $info['mailbox'],
				'source_ip'    => $this->get_source_ip(),
			);
		}

		return array(
			'success'      => false,
			'error_msg'    => $captured_error ?: 'wp_mail() returned false — no additional error details.',
			'failure_type' => $this->classify_failure( $captured_error ),
			'smtp_host'    => $info['host'],
			'smtp_port'    => $info['port'],
			'mailbox'      => $info['mailbox'],
			'source_ip'    => $this->get_source_ip(),
		);
	}

	/* ─────────────────────────────────────────────────────────────────── */
	/* Failure Classification                                              */
	/* ─────────────────────────────────────────────────────────────────── */

	public function classify_failure( $error_msg ) {
		if ( empty( $error_msg ) ) { return 'plugin_failure'; }
		$lower = strtolower( $error_msg );

		// PHP mail() not available (localhost / server misconfiguration).
		if ( false !== strpos( $lower, 'instantiate mail' ) ||
		     false !== strpos( $lower, 'could not execute' ) ||
		     false !== strpos( $lower, 'mail function' ) ) {
			return 'mail_unavailable';
		}
		$auth_pats   = array( 'auth', '535', '538', 'login failed', 'authentication', 'invalid credentials', 'credential', 'password', 'oauth', 'token' );
		$reject_pats = array( '550', '551', '552', '553', '554', '421', 'reject', 'blocked', 'spam', 'denied', 'not accepted', 'relay', 'blacklist', 'dnsbl' );
		foreach ( $auth_pats as $p ) {
			if ( false !== strpos( $lower, $p ) ) { return 'auth_failure'; }
		}
		foreach ( $reject_pats as $p ) {
			if ( false !== strpos( $lower, $p ) ) { return 'smtp_rejection'; }
		}
		return 'plugin_failure';
	}

	public function label_failure_type( $type ) {
		$map = array(
			'auth_failure'   => 'Authentication Failure',
			'smtp_rejection' => 'SMTP Rejection',
			'plugin_failure' => 'Plugin / System Failure',
			'mail_unavailable' => 'PHP mail() Not Available',
			'not_configured'   => 'SMTP Not Configured',
		);
		return isset( $map[ $type ] ) ? $map[ $type ] : ucwords( str_replace( '_', ' ', $type ) );
	}

	/* ─────────────────────────────────────────────────────────────────── */
	/* Test email HTML builder                                              */
	/* ─────────────────────────────────────────────────────────────────── */

	private function build_test_email_html( $site_name, $site_url, $timestamp, $info, $to ) {
		return BCS_SMTP_Email_Template::wrapper_open( 'SMTP Test', 580, 14, '.08' ) . '
  <!-- Header — bgcolor attr = Outlook fallback; background-color = Yahoo/other fallback; background-image = gradient for supporting clients -->
  <tr><td bgcolor="#10b981" style="background-color:#10b981;background-image:linear-gradient(135deg,#10b981 0%,#059669 100%);padding:36px 40px;text-align:center">
    <!--[if mso]><table width="100%" cellpadding="0" cellspacing="0" border="0"><tr><td align="center"><![endif]-->
    <div style="width:56px;height:56px;background:#34d399;border-radius:50%;margin:0 auto 16px">
      <span style="font-size:28px;line-height:56px;display:block;text-align:center">✓</span>
    </div>
    <!--[if mso]></td></tr></table><![endif]-->
    <h1 style="margin:0;font-size:24px;font-weight:700;color:#ffffff;letter-spacing:-0.3px">Email Delivery Working</h1>
    <p style="margin:8px 0 0;font-size:14px;color:#d1fae5">Your SMTP configuration is set up correctly</p>
  </td></tr>

  <!-- Body -->
  <tr><td style="padding:36px 40px">
    <p style="margin:0 0 24px;font-size:15px;color:#374151;line-height:1.6">
      This is a test email from <strong>' . esc_html( $site_name ) . '</strong> to confirm that email delivery is working as expected through ByteCoreStack SMTP.
    </p>

    <!-- Info grid -->
    <table width="100%" cellpadding="0" cellspacing="0" border="0" style="background:#f8fafc;border:1px solid #e2e8f0;border-radius:10px;overflow:hidden;margin-bottom:24px">
      <tr style="border-bottom:1px solid #e2e8f0">
        <td style="padding:13px 18px;font-size:12px;color:#6b7280;font-weight:600;text-transform:uppercase;letter-spacing:.5px;width:38%;background:#f1f5f9">Recipient</td>
        <td style="padding:13px 18px;font-size:13px;color:#1e293b;font-family:monospace">' . esc_html( $to ) . '</td>
      </tr>
      <tr style="border-bottom:1px solid #e2e8f0">
        <td style="padding:13px 18px;font-size:12px;color:#6b7280;font-weight:600;text-transform:uppercase;letter-spacing:.5px;background:#f1f5f9">SMTP Host</td>
        <td style="padding:13px 18px;font-size:13px;color:#1e293b;font-family:monospace">' . esc_html( $info['host'] ?: 'PHP mail()' ) . ( $info['port'] ? ':' . esc_html( $info['port'] ) : '' ) . '</td>
      </tr>
      <tr style="border-bottom:1px solid #e2e8f0">
        <td style="padding:13px 18px;font-size:12px;color:#6b7280;font-weight:600;text-transform:uppercase;letter-spacing:.5px;background:#f1f5f9">Plugin</td>
        <td style="padding:13px 18px;font-size:13px;color:#1e293b">' . esc_html( $info['plugin'] ) . '</td>
      </tr>
      <tr>
        <td style="padding:13px 18px;font-size:12px;color:#6b7280;font-weight:600;text-transform:uppercase;letter-spacing:.5px;background:#f1f5f9">Sent At</td>
        <td style="padding:13px 18px;font-size:13px;color:#1e293b">' . esc_html( $timestamp ) . '</td>
      </tr>
    </table>

    <div style="background:#f0fdf4;border:1px solid #bbf7d0;border-radius:8px;padding:14px 18px;margin-bottom:0">
      <p style="margin:0;font-size:13px;color:#15803d;line-height:1.5">
        <strong>All good!</strong> If you received this email, your WordPress site can send emails successfully. Check the Email Log tab in ByteCoreStack SMTP for delivery history.
      </p>
    </div>
  </td></tr>

  <!-- Footer -->
  <tr><td style="padding:20px 40px 28px;border-top:1px solid #f1f5f9;text-align:center">
    ' . BCS_SMTP_Email_Template::brand_footer_line( $site_url, $site_name ) . '
  </td></tr>
' . BCS_SMTP_Email_Template::wrapper_close();
	}

	/* ─────────────────────────────────────────────────────────────────── */
	/* Helpers                                                              */
	/* ─────────────────────────────────────────────────────────────────── */

	public function get_source_ip() {
		$loopbacks = array( '::1', '127.0.0.1', '::ffff:127.0.0.1', 'localhost' );
		if ( ! empty( $_SERVER['SERVER_ADDR'] ) ) {
			$ip = sanitize_text_field( wp_unslash( $_SERVER['SERVER_ADDR'] ) );
			if ( filter_var( $ip, FILTER_VALIDATE_IP ) && ! in_array( $ip, $loopbacks, true ) ) {
				return $ip;
			}
		}
		// Loopback or missing SERVER_ADDR — try external lookup (e.g. local dev / Docker).
		$response = wp_remote_get( 'https://api.ipify.org', array( 'timeout' => 5 ) );
		if ( ! is_wp_error( $response ) ) {
			$ip = trim( wp_remote_retrieve_body( $response ) );
			if ( filter_var( $ip, FILTER_VALIDATE_IP ) ) { return $ip; }
		}
		return 'unknown';
	}
}
