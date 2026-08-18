<?php
/**
 * Admin interface — ByteCoreStack - SMTP & Health Monitor
 *
 * @package BCS_SMTP_Manager
 * @since   1.0
 */

if ( ! defined( 'ABSPATH' ) ) { exit; }

class BCS_SMTP_Admin {

	/** @var BCS_SMTP_DB */
	private $db;

	/** @var BCS_SMTP_Mailer */
	private $mailer;

	/** @var BCS_SMTP_Monitor */
	private $monitor;

	public function __construct( $db, $mailer, $monitor ) {
		$this->db      = $db;
		$this->mailer  = $mailer;
		$this->monitor = $monitor;
	}

	/* ─────────────────────────────────────────────────────────────────── */
	/* Menu                                                                  */
	/* ─────────────────────────────────────────────────────────────────── */

	public function add_admin_menu() {
		add_options_page(
			__( 'ByteCoreStack - SMTP & Health Monitor', 'bcs-smtp-manager' ),
			__( 'SMTP Manager', 'bcs-smtp-manager' ),
			'manage_options',
			'bcs-smtp-manager',
			array( $this, 'render_settings_page' )
		);
	}

	/* ─────────────────────────────────────────────────────────────────── */
	/* WP Dashboard widget                                                  */
	/* ─────────────────────────────────────────────────────────────────── */

	public function add_dashboard_widget() {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		wp_add_dashboard_widget(
			'bcs_smtp_dashboard_widget',
			__( 'ByteCoreStack - SMTP & Health Monitor', 'bcs-smtp-manager' ),
			array( $this, 'render_dashboard_widget' )
		);
	}

	public function render_dashboard_widget() {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}

		$smtp_enabled = (bool) get_option( 'bcs_smtp_enabled', false );
		$last_check   = (int) get_option( BCS_SMTP_OPT_LAST_CHECK, 0 );
		$last_success = get_option( BCS_SMTP_OPT_LAST_CHECK_SUCCESS, null );
		$failures     = (int) get_option( BCS_SMTP_OPT_CONSECUTIVE_FAILURES, 0 );
		$summary      = $this->db->get_email_summary( '30days' );
		$settings_url = admin_url( 'options-general.php?page=bcs-smtp-manager' );

		if ( ! $smtp_enabled ) {
			$status_class = 'is-neutral';
			$status_icon  = 'info-outline';
			$status_label = __( 'SMTP Not Enabled', 'bcs-smtp-manager' );
			$status_meta  = __( 'Using PHP mail() or another SMTP plugin.', 'bcs-smtp-manager' );
		} elseif ( null === $last_success ) {
			$status_class = 'is-neutral';
			$status_icon  = 'clock';
			$status_label = __( 'Not Checked Yet', 'bcs-smtp-manager' );
			$status_meta  = __( 'Enable monitoring or save your SMTP settings to run a check.', 'bcs-smtp-manager' );
		} elseif ( $last_success ) {
			$status_class = 'is-good';
			$status_icon  = 'yes-alt';
			$status_label = __( 'SMTP Healthy', 'bcs-smtp-manager' );
			/* translators: %s: human-readable time since the last health check, e.g. "5 minutes" */
			$status_meta  = $last_check ? sprintf( __( 'Last checked %s ago', 'bcs-smtp-manager' ), human_time_diff( $last_check ) ) : '';
		} else {
			$status_class = 'is-bad';
			$status_icon  = 'warning';
			$status_label = __( 'SMTP Failing', 'bcs-smtp-manager' );
			$status_meta  = sprintf(
				/* translators: 1: number of consecutive failures, 2: human-readable time since the last check */
				_n( '%1$d consecutive failure — last checked %2$s ago', '%1$d consecutive failures — last checked %2$s ago', $failures, 'bcs-smtp-manager' ),
				$failures,
				$last_check ? human_time_diff( $last_check ) : __( 'just now', 'bcs-smtp-manager' )
			);
		}
		?>
		<div class="bcs-smtp-dash-widget">
			<div class="bcs-smtp-dash-widget__status <?php echo esc_attr( $status_class ); ?>">
				<span class="dashicons dashicons-<?php echo esc_attr( $status_icon ); ?>"></span>
				<div>
					<strong><?php echo esc_html( $status_label ); ?></strong>
					<?php if ( $status_meta ) : ?>
						<span class="bcs-smtp-dash-widget__meta"><?php echo esc_html( $status_meta ); ?></span>
					<?php endif; ?>
				</div>
			</div>

			<div class="bcs-smtp-dash-widget__stats">
				<div class="bcs-smtp-dash-widget__stat">
					<span class="bcs-smtp-dash-widget__stat-value"><?php echo esc_html( number_format_i18n( $summary['total'] ) ); ?></span>
					<span class="bcs-smtp-dash-widget__stat-label"><?php esc_html_e( 'Total (30d)', 'bcs-smtp-manager' ); ?></span>
				</div>
				<div class="bcs-smtp-dash-widget__stat is-good">
					<span class="bcs-smtp-dash-widget__stat-value"><?php echo esc_html( number_format_i18n( $summary['success'] ) ); ?></span>
					<span class="bcs-smtp-dash-widget__stat-label"><?php esc_html_e( 'Sent', 'bcs-smtp-manager' ); ?></span>
				</div>
				<div class="bcs-smtp-dash-widget__stat is-bad">
					<span class="bcs-smtp-dash-widget__stat-value"><?php echo esc_html( number_format_i18n( $summary['failed'] ) ); ?></span>
					<span class="bcs-smtp-dash-widget__stat-label"><?php esc_html_e( 'Failed', 'bcs-smtp-manager' ); ?></span>
				</div>
				<div class="bcs-smtp-dash-widget__stat">
					<span class="bcs-smtp-dash-widget__stat-value"><?php echo esc_html( number_format_i18n( $summary['unconfirmed'] ) ); ?></span>
					<span class="bcs-smtp-dash-widget__stat-label"><?php esc_html_e( 'Unconfirmed', 'bcs-smtp-manager' ); ?></span>
				</div>
			</div>

			<div class="bcs-smtp-dash-widget__footer">
				<a href="<?php echo esc_url( $settings_url ); ?>"><?php esc_html_e( 'Manage Settings', 'bcs-smtp-manager' ); ?> &rarr;</a>
			</div>
		</div>
		<?php
	}

	/* ─────────────────────────────────────────────────────────────────── */
	/* Assets                                                                */
	/* ─────────────────────────────────────────────────────────────────── */

	public function enqueue_admin_assets( $hook ) {
		if ( 'index.php' === $hook ) {
			wp_enqueue_style( 'bcs-smtp-dashboard-widget', BCS_SMTP_PLUGIN_URL . 'assets/css/dashboard-widget.css', array(), BCS_SMTP_VERSION );
			return;
		}

		if ( 'settings_page_bcs-smtp-manager' !== $hook ) { return; }

		wp_enqueue_style(  'bcs-smtp-admin', BCS_SMTP_PLUGIN_URL . 'assets/css/admin.css', array(), BCS_SMTP_VERSION );

		wp_enqueue_script( 'chartjs', BCS_SMTP_PLUGIN_URL . 'assets/js/chart.umd.min.js', array(), '4.4.0', true );
		wp_enqueue_script( 'bcs-smtp-admin', BCS_SMTP_PLUGIN_URL . 'assets/js/admin.js', array( 'jquery', 'chartjs' ), BCS_SMTP_VERSION, true );

		wp_localize_script( 'bcs-smtp-admin', 'bcsSmtpData', array(
			'nonce'                => wp_create_nonce( 'bcs_smtp_nonce' ),
			'exportNonce'          => wp_create_nonce( 'bcs_smtp_export' ),
			'exportUrl'            => admin_url( 'options-general.php?page=bcs-smtp-manager&bcs_smtp_action=export_csv' ),
			'ajaxurl'              => admin_url( 'admin-ajax.php' ),
			'timezone'             => wp_timezone_string(),
			'smtpEnabled'          => (bool) get_option( 'bcs_smtp_enabled', false ),
			'smtpAuth'             => (bool) get_option( 'bcs_smtp_auth', true ),
			'smtpEncryption'       => get_option( 'bcs_smtp_encryption', 'tls' ),
			'monitorEnabled'       => (bool) get_option( BCS_SMTP_OPT_MONITOR_ENABLED, false ),
			'alertChannelEnabled'  => (bool) get_option( BCS_SMTP_OPT_ALERT_CHANNEL_ENABLED, false ),
			'alertChannel'         => get_option( BCS_SMTP_OPT_ALERT_CHANNEL, 'none' ),
			'passwordIsSet'        => ! empty( get_option( 'bcs_smtp_password', '' ) ),
		) );
	}

	/* ─────────────────────────────────────────────────────────────────── */
	/* Rate-limit helper                                                    */
	/* ─────────────────────────────────────────────────────────────────── */

	/**
	 * Enforce a per-user rate limit using a transient.
	 * Returns true (blocked) if the user has already triggered this action within $seconds.
	 *
	 * @param string $action  Short identifier, e.g. 'send_test'.
	 * @param int    $seconds Cooldown window.
	 */
	private function is_rate_limited( $action, $seconds = 60 ) {
		$key = 'bcs_smtp_rl_' . $action . '_' . get_current_user_id();
		if ( get_transient( $key ) ) {
			return true;
		}
		set_transient( $key, 1, $seconds );
		return false;
	}

	/* ─────────────────────────────────────────────────────────────────── */
	/* AJAX — Save SMTP settings                                             */
	/* ─────────────────────────────────────────────────────────────────── */

	public function ajax_save_smtp_settings() {
		// Discard any stray PHP notice/warning output so WP_DEBUG_DISPLAY doesn't corrupt the JSON.
		while ( ob_get_level() > 0 ) { ob_end_clean(); }
		ob_start();
		check_ajax_referer( 'bcs_smtp_nonce', 'nonce' );
		if ( ! current_user_can( 'manage_options' ) ) { ob_end_clean(); wp_send_json_error( __( 'Permission denied.', 'bcs-smtp-manager' ) ); }

		$enabled    = ! empty( $_POST['smtp_enabled'] );
		$from_email = isset( $_POST['from_email'] )    ? sanitize_email( wp_unslash( $_POST['from_email'] ) )           : '';
		$from_name  = isset( $_POST['from_name'] )     ? sanitize_text_field( wp_unslash( $_POST['from_name'] ) )       : '';
		$host       = isset( $_POST['smtp_host'] )     ? sanitize_text_field( wp_unslash( $_POST['smtp_host'] ) )       : '';
		$port       = isset( $_POST['smtp_port'] )     ? absint( $_POST['smtp_port'] )                                  : 587;
		$encryption = isset( $_POST['smtp_encryption'] ) ? sanitize_key( wp_unslash( $_POST['smtp_encryption'] ) )     : 'tls';
		$auto_tls   = ! empty( $_POST['auto_tls'] );
		$auth       = ! empty( $_POST['smtp_auth'] );
		$username   = isset( $_POST['smtp_username'] ) ? sanitize_text_field( wp_unslash( $_POST['smtp_username'] ) )   : '';
		// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- sanitize_text_field strips chars valid in passwords; stored encrypted.
		$password   = isset( $_POST['smtp_password'] ) ? wp_unslash( $_POST['smtp_password'] ) : '';
		// Strip spaces — handles Google App Passwords copied as "xxxx xxxx xxxx xxxx".
		$password   = str_replace( ' ', '', $password );

		$allowed_enc = array( 'none', 'ssl', 'tls' );
		if ( ! in_array( $encryption, $allowed_enc, true ) ) {
			$encryption = 'tls';
		}
		$port = max( 1, min( 65535, $port ) );

		update_option( 'bcs_smtp_enabled',    $enabled );
		update_option( 'bcs_from_email',      $from_email );
		update_option( 'bcs_from_name',       $from_name );
		update_option( 'bcs_smtp_host',       $host );
		update_option( 'bcs_smtp_port',       $port );
		update_option( 'bcs_smtp_encryption', $encryption );
		update_option( 'bcs_auto_tls',        $auto_tls );
		update_option( 'bcs_smtp_auth',       $auth );
		update_option( 'bcs_smtp_username',   $username );

		// Only overwrite the stored password if the user submitted a non-empty value.
		// Encrypted at rest — see BCS_SMTP_Mailer::encrypt_password()/get_smtp_password().
		if ( '' !== trim( $password ) ) {
			update_option( 'bcs_smtp_password', $this->mailer->encrypt_password( $password ) );
		}

		// Run a TCP connection test so the user gets immediate feedback.
		$test_result = null;
		if ( $enabled && ! empty( $host ) ) {
			$test_result = $this->mailer->test_smtp_connection();
			update_option( BCS_SMTP_OPT_LAST_CHECK,         time() );
			update_option( BCS_SMTP_OPT_LAST_CHECK_SUCCESS, $test_result['success'] );
			if ( $test_result['success'] ) {
				update_option( BCS_SMTP_OPT_CONSECUTIVE_FAILURES, 0 );
			}
		}

		$response = array(
			'message'      => __( 'SMTP settings saved.', 'bcs-smtp-manager' ),
			'password_set' => ! empty( get_option( 'bcs_smtp_password', '' ) ),
		);

		if ( null !== $test_result ) {
			$response['connection'] = array(
				'success' => $test_result['success'],
				'message' => $test_result['success']
					/* translators: 1: SMTP host, 2: SMTP port. */
					? sprintf( __( 'Connection test passed — SMTP server is reachable on %1$s:%2$s.', 'bcs-smtp-manager' ), esc_html( $host ), esc_html( (string) $port ) )
					: ( isset( $test_result['error_msg'] ) ? $test_result['error_msg'] : __( 'Connection test failed.', 'bcs-smtp-manager' ) ),
			);
		}

		ob_end_clean();
		wp_send_json_success( $response );
	}

	/* ─────────────────────────────────────────────────────────────────── */
	/* AJAX — Send test email                                                */
	/* ─────────────────────────────────────────────────────────────────── */

	public function ajax_send_test() {
		while ( ob_get_level() > 0 ) { ob_end_clean(); }
		ob_start();
		check_ajax_referer( 'bcs_smtp_nonce', 'nonce' );
		if ( ! current_user_can( 'manage_options' ) ) { ob_end_clean(); wp_send_json_error( __( 'Permission denied.', 'bcs-smtp-manager' ) ); }
		if ( $this->is_rate_limited( 'send_test', 60 ) ) { ob_end_clean(); wp_send_json_error( __( 'Please wait 60 seconds before sending another test email.', 'bcs-smtp-manager' ) ); }

		$to = isset( $_POST['to'] ) ? sanitize_email( wp_unslash( $_POST['to'] ) ) : '';
		if ( ! is_email( $to ) ) {
			ob_end_clean();
			wp_send_json_error( __( 'Invalid recipient email address.', 'bcs-smtp-manager' ) );
		}

		$result = $this->mailer->send_test_email( $to );

		ob_end_clean();
		if ( $result['success'] ) {
			wp_send_json_success( array(
				/* translators: %s: recipient email address. */
				'message' => sprintf( __( 'Test email sent successfully to %s. Check your inbox.', 'bcs-smtp-manager' ), esc_html( $to ) ),
			) );
		} else {
			$type = $this->mailer->label_failure_type( $result['failure_type'] );
			$hint = '';
			if ( 'mail_unavailable' === $result['failure_type'] ) {
				$smtp_on   = (bool) get_option( 'bcs_smtp_enabled' );
				$smtp_host = get_option( 'bcs_smtp_host', '' );
				if ( $smtp_on && ! empty( $smtp_host ) ) {
					$hint = ' ' . __( 'SMTP is configured but PHPMailer is still using PHP mail(). Try deactivating and reactivating this plugin, or check if another email plugin is overriding the settings.', 'bcs-smtp-manager' );
				} else {
					$hint = ' ' . __( 'Configure and enable SMTP in the Settings tab — PHP mail() is not available on this server.', 'bcs-smtp-manager' );
				}
			} elseif ( 'not_configured' === $result['failure_type'] ) {
				$hint = ' ' . __( 'Go to Settings, enter your SMTP details, and save before sending a test.', 'bcs-smtp-manager' );
			}
			wp_send_json_error( array(
				'message'      => $result['error_msg'] . $hint,
				'failure_type' => $type,
			) );
		}
	}

	/* ─────────────────────────────────────────────────────────────────── */
	/* AJAX — Run health check immediately                                   */
	/* ─────────────────────────────────────────────────────────────────── */

	public function ajax_check_now() {
		check_ajax_referer( 'bcs_smtp_nonce', 'nonce' );
		if ( ! current_user_can( 'manage_options' ) ) { wp_send_json_error( __( 'Permission denied.', 'bcs-smtp-manager' ) ); }
		if ( $this->is_rate_limited( 'check_now', 30 ) ) { wp_send_json_error( __( 'Please wait 30 seconds before running another health check.', 'bcs-smtp-manager' ) ); }

		$this->monitor->run_health_check();

		$success  = (bool) get_option( BCS_SMTP_OPT_LAST_CHECK_SUCCESS );
		$failures = (int)  get_option( BCS_SMTP_OPT_CONSECUTIVE_FAILURES, 0 );

		wp_send_json_success( array(
			'success'  => $success,
			'failures' => $failures,
			'message'  => $success
				? __( 'Health check passed — SMTP connection successful.', 'bcs-smtp-manager' )
				/* translators: %d: number of consecutive failures. */
				: sprintf( __( 'Health check failed — %d consecutive failure(s).', 'bcs-smtp-manager' ), $failures ),
		) );
	}

	/* ─────────────────────────────────────────────────────────────────── */
	/* AJAX — Save monitor settings                                          */
	/* ─────────────────────────────────────────────────────────────────── */

	public function ajax_save_monitor() {
		check_ajax_referer( 'bcs_smtp_nonce', 'nonce' );
		if ( ! current_user_can( 'manage_options' ) ) { wp_send_json_error( __( 'Permission denied.', 'bcs-smtp-manager' ) ); }

		$enabled        = ! empty( $_POST['monitor_enabled'] );
		$interval       = isset( $_POST['check_interval'] )    ? absint( $_POST['check_interval'] )    : 5;
		$threshold      = isset( $_POST['failure_threshold'] ) ? absint( $_POST['failure_threshold'] ) : 2;
		$max_alert      = isset( $_POST['max_alert_count'] )   ? absint( $_POST['max_alert_count'] )   : 0;

		$interval  = max( 1, min( 1440, $interval ) );
		$threshold = max( 1, min( 10, $threshold ) );
		$max_alert = min( 100, $max_alert );

		$old_interval = (int) get_option( BCS_SMTP_OPT_CHECK_INTERVAL, 5 );

		update_option( BCS_SMTP_OPT_MONITOR_ENABLED,   $enabled );
		update_option( BCS_SMTP_OPT_CHECK_INTERVAL,    $interval );
		update_option( BCS_SMTP_OPT_FAILURE_THRESHOLD, $threshold );
		update_option( BCS_SMTP_OPT_MAX_ALERT_COUNT,   $max_alert );

		if ( $enabled && $interval !== $old_interval ) {
			$next = wp_next_scheduled( 'bcs_smtp_health_check' );
			if ( $next ) {
				wp_unschedule_event( $next, 'bcs_smtp_health_check' );
			}
		}

		$this->monitor->maybe_schedule_event();

		wp_send_json_success( array( 'message' => __( 'Monitor settings saved.', 'bcs-smtp-manager' ) ) );
	}

	/* ─────────────────────────────────────────────────────────────────── */
	/* AJAX — Save alert channel settings                                    */
	/* ─────────────────────────────────────────────────────────────────── */

	public function ajax_save_alerts() {
		check_ajax_referer( 'bcs_smtp_nonce', 'nonce' );
		if ( ! current_user_can( 'manage_options' ) ) { wp_send_json_error( __( 'Permission denied.', 'bcs-smtp-manager' ) ); }

		$channel_enabled = ! empty( $_POST['alert_channel_enabled'] );
		$allowed         = array( 'none', 'slack', 'teams', 'google_chat', 'discord', 'custom' );
		$channel         = isset( $_POST['alert_channel'] ) ? sanitize_key( wp_unslash( $_POST['alert_channel'] ) ) : 'none';
		$channel         = in_array( $channel, $allowed, true ) ? $channel : 'none';
		$slack_url       = isset( $_POST['slack_webhook_url'] ) ? esc_url_raw( wp_unslash( $_POST['slack_webhook_url'] ) ) : '';
		$teams_url       = isset( $_POST['teams_webhook_url'] ) ? esc_url_raw( wp_unslash( $_POST['teams_webhook_url'] ) ) : '';
		$google_chat_url = isset( $_POST['google_chat_webhook_url'] ) ? esc_url_raw( wp_unslash( $_POST['google_chat_webhook_url'] ) ) : '';
		$discord_url     = isset( $_POST['discord_webhook_url'] ) ? esc_url_raw( wp_unslash( $_POST['discord_webhook_url'] ) ) : '';
		$custom_url      = isset( $_POST['custom_webhook_url'] ) ? esc_url_raw( wp_unslash( $_POST['custom_webhook_url'] ) ) : '';

		// Reject webhook URLs that don't match the expected provider domain (SSRF hardening).
		if ( '' !== $slack_url && ! BCS_SMTP_Monitor::is_allowed_webhook_host( $slack_url, 'slack' ) ) {
			wp_send_json_error( __( 'Slack webhook URL must be an https://hooks.slack.com/... URL.', 'bcs-smtp-manager' ) );
		}
		if ( '' !== $teams_url && ! BCS_SMTP_Monitor::is_allowed_webhook_host( $teams_url, 'teams' ) ) {
			wp_send_json_error( __( 'Teams webhook URL must be a Microsoft Office/Logic Apps https:// URL.', 'bcs-smtp-manager' ) );
		}
		if ( '' !== $google_chat_url && ! BCS_SMTP_Monitor::is_allowed_webhook_host( $google_chat_url, 'google_chat' ) ) {
			wp_send_json_error( __( 'Google Chat webhook URL must be an https://chat.googleapis.com/... URL.', 'bcs-smtp-manager' ) );
		}
		if ( '' !== $discord_url && ! BCS_SMTP_Monitor::is_allowed_webhook_host( $discord_url, 'discord' ) ) {
			wp_send_json_error( __( 'Discord webhook URL must be an https://discord.com/api/webhooks/... URL.', 'bcs-smtp-manager' ) );
		}
		if ( '' !== $custom_url && ! BCS_SMTP_Monitor::is_allowed_webhook_host( $custom_url, 'custom' ) ) {
			wp_send_json_error( __( 'Custom webhook URL must be a valid https:// URL (not an IP address or localhost).', 'bcs-smtp-manager' ) );
		}

		update_option( BCS_SMTP_OPT_ALERT_CHANNEL_ENABLED,    $channel_enabled );
		update_option( BCS_SMTP_OPT_ALERT_CHANNEL,            $channel );
		update_option( BCS_SMTP_OPT_SLACK_WEBHOOK_URL,        $slack_url );
		update_option( BCS_SMTP_OPT_TEAMS_WEBHOOK_URL,        $teams_url );
		update_option( BCS_SMTP_OPT_GOOGLE_CHAT_WEBHOOK_URL,  $google_chat_url );
		update_option( BCS_SMTP_OPT_DISCORD_WEBHOOK_URL,      $discord_url );
		update_option( BCS_SMTP_OPT_CUSTOM_WEBHOOK_URL,       $custom_url );

		wp_send_json_success( array( 'message' => __( 'Alert settings saved.', 'bcs-smtp-manager' ) ) );
	}

	/* ─────────────────────────────────────────────────────────────────── */
	/* AJAX — Send test alert                                                */
	/* ─────────────────────────────────────────────────────────────────── */

	public function ajax_send_test_alert() {
		check_ajax_referer( 'bcs_smtp_nonce', 'nonce' );
		if ( ! current_user_can( 'manage_options' ) ) { wp_send_json_error( __( 'Permission denied.', 'bcs-smtp-manager' ) ); }
		if ( $this->is_rate_limited( 'send_alert', 60 ) ) { wp_send_json_error( __( 'Please wait 60 seconds before sending another test alert.', 'bcs-smtp-manager' ) ); }

		if ( ! get_option( BCS_SMTP_OPT_ALERT_CHANNEL_ENABLED, false ) ) {
			wp_send_json_error( __( 'Alert channel is not enabled.', 'bcs-smtp-manager' ) );
		}

		$channel = get_option( BCS_SMTP_OPT_ALERT_CHANNEL, 'none' );
		if ( 'none' === $channel ) {
			wp_send_json_error( __( 'No alert channel configured.', 'bcs-smtp-manager' ) );
		}

		$mock_result = array(
			'success'      => false,
			'error_msg'    => __( 'This is a test alert — SMTP connection timed out.', 'bcs-smtp-manager' ),
			'failure_type' => 'plugin_failure',
			'smtp_host'    => get_option( 'bcs_smtp_host', 'smtp.example.com' ),
			'smtp_port'    => get_option( 'bcs_smtp_port', 587 ),
			'mailbox'      => get_option( 'bcs_from_email', get_option( 'admin_email' ) ),
			'source_ip'    => $this->mailer->get_source_ip(),
		);

		$this->monitor->send_alert( $mock_result, 2, false );
		$channel_labels = array( 'slack' => 'Slack', 'teams' => 'Teams', 'google_chat' => 'Google Chat', 'discord' => 'Discord', 'custom' => 'Custom Webhook' );
		$channel_label  = isset( $channel_labels[ $channel ] ) ? $channel_labels[ $channel ] : ucfirst( $channel );
		/* translators: %s: alert channel name (e.g. Slack, Teams, Google Chat). */
		wp_send_json_success( array( 'message' => sprintf( __( 'Test alert dispatched via %s channel.', 'bcs-smtp-manager' ), $channel_label ) ) );
	}

	/* ─────────────────────────────────────────────────────────────────── */
	/* AJAX — Get email log (paginated)                                      */
	/* ─────────────────────────────────────────────────────────────────── */

	public function ajax_get_email_log() {
		check_ajax_referer( 'bcs_smtp_nonce', 'nonce' );
		if ( ! current_user_can( 'manage_options' ) ) { wp_send_json_error( __( 'Permission denied.', 'bcs-smtp-manager' ) ); }

		$args = array(
			'page'       => isset( $_POST['page'] )     ? absint( $_POST['page'] )                                        : 1,
			'per_page'   => isset( $_POST['per_page'] ) ? absint( $_POST['per_page'] )                                    : 25,
			'status'     => isset( $_POST['status'] )   ? sanitize_key( wp_unslash( $_POST['status'] ) )                  : '',
			'search'     => isset( $_POST['search'] )   ? sanitize_text_field( wp_unslash( $_POST['search'] ) )           : '',
			'date_range' => isset( $_POST['date_range'] ) ? sanitize_key( wp_unslash( $_POST['date_range'] ) )            : '30days',
		);

		$result = $this->db->get_email_log( $args );

		ob_start();
		if ( empty( $result['rows'] ) ) {
			echo '<tr><td colspan="7" style="text-align:center;padding:24px;color:var(--bcs-smtp-text-3)">' . esc_html__( 'No emails found matching your filters.', 'bcs-smtp-manager' ) . '</td></tr>';
		} else {
			foreach ( $result['rows'] as $row ) {
				$this->render_email_log_row( $row );
			}
		}
		$html = ob_get_clean();

		wp_send_json_success( array(
			'html'  => $html,
			'total' => $result['total'],
			'pages' => $result['pages'],
			'page'  => $result['page'],
		) );
	}

	/* ─────────────────────────────────────────────────────────────────── */
	/* AJAX — Get email report data                                          */
	/* ─────────────────────────────────────────────────────────────────── */

	public function ajax_get_email_report() {
		check_ajax_referer( 'bcs_smtp_nonce', 'nonce' );
		if ( ! current_user_can( 'manage_options' ) ) { wp_send_json_error( __( 'Permission denied.', 'bcs-smtp-manager' ) ); }

		$date_range = isset( $_POST['date_range'] ) ? sanitize_key( wp_unslash( $_POST['date_range'] ) ) : '30days';

		$summary    = $this->db->get_email_summary( $date_range );
		$chart_data = $this->db->get_email_chart_data( $date_range );

		wp_send_json_success( array(
			'summary' => $summary,
			'chart'   => $chart_data,
		) );
	}


	/* ─────────────────────────────────────────────────────────────────── */
	/* admin_init — CSV export (direct file download, not AJAX)             */
	/* ─────────────────────────────────────────────────────────────────── */

	public function handle_export_csv() {
		if ( ! isset( $_GET['bcs_smtp_action'] ) || 'export_csv' !== $_GET['bcs_smtp_action'] ) {
			return;
		}
		if ( ! isset( $_GET['nonce'] ) || ! wp_verify_nonce( sanitize_key( wp_unslash( $_GET['nonce'] ) ), 'bcs_smtp_export' ) ) {
			wp_die( esc_html__( 'Security check failed.', 'bcs-smtp-manager' ) );
		}
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'Permission denied.', 'bcs-smtp-manager' ) );
		}

		$args = array(
			'date_range' => isset( $_GET['date_range'] ) ? sanitize_key( wp_unslash( $_GET['date_range'] ) )           : '30days',
			'status'     => isset( $_GET['status'] )     ? sanitize_key( wp_unslash( $_GET['status'] ) )               : 'all',
			'search'     => isset( $_GET['search'] )     ? sanitize_text_field( wp_unslash( $_GET['search'] ) )        : '',
		);

		$rows = $this->db->get_email_log_for_export( $args );

		$filename = 'email-log-' . gmdate( 'Y-m-d' ) . '.csv';
		header( 'Content-Type: text/csv; charset=UTF-8' );
		header( 'Content-Disposition: attachment; filename="' . $filename . '"' );
		header( 'Pragma: no-cache' );
		header( 'Expires: 0' );

		// phpcs:disable WordPress.WP.AlternativeFunctions.file_system_operations_fopen,WordPress.WP.AlternativeFunctions.file_system_operations_fwrite,WordPress.WP.AlternativeFunctions.file_system_operations_fclose,WordPress.WP.AlternativeFunctions.file_system_operations_fputcsv -- php://output is a stream, not a file; WP_Filesystem has no equivalent for output buffering.
		$out = fopen( 'php://output', 'w' );
		fwrite( $out, "\xEF\xBB\xBF" ); // UTF-8 BOM for Excel compatibility
		fputcsv( $out, array( 'ID', 'Date', 'Subject', 'From', 'To', 'Status', 'Error' ) );
		foreach ( $rows as $row ) {
			fputcsv( $out, array(
				$row['id'],
				$row['sent_at'],
				$row['subject'],
				$row['from_address'],
				$row['to_address'],
				$row['status'],
				$row['error_msg'],
			) );
		}
		fclose( $out );
		// phpcs:enable
		exit;
	}

	/* ─────────────────────────────────────────────────────────────────── */
	/* AJAX — Save log retention / auto-prune settings                      */
	/* ─────────────────────────────────────────────────────────────────── */

	public function ajax_save_log_prune() {
		check_ajax_referer( 'bcs_smtp_nonce', 'nonce' );
		if ( ! current_user_can( 'manage_options' ) ) { wp_send_json_error( __( 'Permission denied.', 'bcs-smtp-manager' ) ); }

		$allowed_modes = array( 'days', 'records' );
		$mode = isset( $_POST['prune_mode'] ) ? sanitize_key( wp_unslash( $_POST['prune_mode'] ) ) : 'days';

		if ( ! in_array( $mode, $allowed_modes, true ) ) { $mode = 'days'; }

		// Values are locked — 30 days or 1000 records. Server always enforces these limits.
		$value = ( 'records' === $mode ) ? 1000 : 30;

		update_option( 'bcs_log_prune_mode',  $mode );
		update_option( 'bcs_log_prune_value', $value );

		wp_send_json_success( array( 'message' => __( 'Log retention settings saved.', 'bcs-smtp-manager' ) ) );
	}

	/* ─────────────────────────────────────────────────────────────────── */
	/* Cron callback — run auto-prune                                        */
	/* ─────────────────────────────────────────────────────────────────── */

	public function run_log_pruning() {
		$mode  = get_option( 'bcs_log_prune_mode',  'days' );
		$value = (int) get_option( 'bcs_log_prune_value', 30 );
		$this->db->prune_email_log( $mode, $value );

		// Failed-email bodies get their own, typically shorter, retention window.
		$this->db->clear_old_failed_bodies( (int) get_option( BCS_SMTP_OPT_FAILED_BODY_RETENTION_DAYS, 7 ) );
	}

	/* ─────────────────────────────────────────────────────────────────── */
	/* AJAX — Resend a failed email                                          */
	/* ─────────────────────────────────────────────────────────────────── */

	public function ajax_resend_email() {
		check_ajax_referer( 'bcs_smtp_nonce', 'nonce' );
		if ( ! current_user_can( 'manage_options' ) ) { wp_send_json_error( __( 'Permission denied.', 'bcs-smtp-manager' ) ); }

		$log_id = isset( $_POST['log_id'] ) ? absint( $_POST['log_id'] ) : 0;
		if ( ! $log_id ) { wp_send_json_error( __( 'Missing log entry ID.', 'bcs-smtp-manager' ) ); }

		if ( $this->is_rate_limited( 'resend_' . $log_id, 30 ) ) {
			wp_send_json_error( __( 'Please wait 30 seconds before resending this email again.', 'bcs-smtp-manager' ) );
		}

		$result = $this->mailer->resend_stored_email( $log_id );
		if ( $result['success'] ) {
			wp_send_json_success( array( 'message' => $result['message'] ) );
		}
		wp_send_json_error( $result['message'] );
	}

	/* ─────────────────────────────────────────────────────────────────── */
	/* AJAX — Save Resend settings                                           */
	/* ─────────────────────────────────────────────────────────────────── */

	public function ajax_save_resend_settings() {
		check_ajax_referer( 'bcs_smtp_nonce', 'nonce' );
		if ( ! current_user_can( 'manage_options' ) ) { wp_send_json_error( __( 'Permission denied.', 'bcs-smtp-manager' ) ); }

		$enabled = ! empty( $_POST['store_failed_body'] );
		$days    = isset( $_POST['retention_days'] ) ? absint( $_POST['retention_days'] ) : 7;
		$days    = max( 1, min( 30, $days ) );

		update_option( BCS_SMTP_OPT_STORE_FAILED_BODY, $enabled );
		update_option( BCS_SMTP_OPT_FAILED_BODY_RETENTION_DAYS, $days );

		wp_send_json_success( array( 'message' => __( 'Resend settings saved.', 'bcs-smtp-manager' ) ) );
	}

	/* ─────────────────────────────────────────────────────────────────── */
	/* AJAX — Save report schedule                                           */
	/* ─────────────────────────────────────────────────────────────────── */

	public function ajax_save_report_schedule() {
		check_ajax_referer( 'bcs_smtp_nonce', 'nonce' );
		if ( ! current_user_can( 'manage_options' ) ) { wp_send_json_error( __( 'Permission denied.', 'bcs-smtp-manager' ) ); }

		$enabled   = ! empty( $_POST['enabled'] );
		$emails    = isset( $_POST['emails'] )    ? sanitize_text_field( wp_unslash( $_POST['emails'] ) )    : '';
		$frequency = isset( $_POST['frequency'] ) ? sanitize_key( wp_unslash( $_POST['frequency'] ) )        : 'weekly';

		if ( ! in_array( $frequency, array( 'daily', 'weekly', 'monthly' ), true ) ) {
			$frequency = 'weekly';
		}

		update_option( 'bcs_report_schedule_enabled', $enabled );
		update_option( 'bcs_report_emails',           $emails );
		update_option( 'bcs_report_frequency',        $frequency );

		// Re-schedule the cron event.
		$timestamp = wp_next_scheduled( 'bcs_smtp_send_report' );
		if ( $timestamp ) {
			wp_unschedule_event( $timestamp, 'bcs_smtp_send_report' );
		}
		if ( $enabled && ! empty( $emails ) ) {
			$recurrence = ( 'daily' === $frequency ) ? 'daily' : ( ( 'monthly' === $frequency ) ? 'bcs_smtp_monthly' : 'weekly' );
			wp_schedule_event( time() + DAY_IN_SECONDS, $recurrence, 'bcs_smtp_send_report' );
		}

		wp_send_json_success( array( 'message' => __( 'Report schedule saved.', 'bcs-smtp-manager' ) ) );
	}

	/* ─────────────────────────────────────────────────────────────────── */
	/* AJAX — Send report now                                                */
	/* ─────────────────────────────────────────────────────────────────── */

	public function ajax_send_report_now() {
		check_ajax_referer( 'bcs_smtp_nonce', 'nonce' );
		if ( ! current_user_can( 'manage_options' ) ) { wp_send_json_error( __( 'Permission denied.', 'bcs-smtp-manager' ) ); }
		if ( $this->is_rate_limited( 'send_report', 120 ) ) { wp_send_json_error( __( 'Please wait 2 minutes before sending another report.', 'bcs-smtp-manager' ) ); }

		$emails    = isset( $_POST['emails'] ) ? sanitize_text_field( wp_unslash( $_POST['emails'] ) ) : '';
		$frequency = get_option( 'bcs_report_frequency', 'weekly' );
		$range_map = array( 'daily' => 'today', 'weekly' => '7days', 'monthly' => 'this_month' );
		$date_range = isset( $range_map[ $frequency ] ) ? $range_map[ $frequency ] : '7days';

		if ( empty( $emails ) ) {
			wp_send_json_error( __( 'No recipient email addresses entered.', 'bcs-smtp-manager' ) );
		}

		$result = $this->send_report_to( $emails, $date_range );

		if ( empty( $result['sent'] ) && empty( $result['failed'] ) ) {
			wp_send_json_error( __( 'No valid recipient email addresses entered.', 'bcs-smtp-manager' ) );
		} elseif ( ! empty( $result['failed'] ) ) {
			/* translators: 1: number of recipients sent to, 2: list of failed recipient addresses. */
			wp_send_json_error( sprintf( __( 'Sent to %1$d recipient(s), but failed for: %2$s. Check your SMTP settings.', 'bcs-smtp-manager' ), count( $result['sent'] ), implode( ', ', $result['failed'] ) ) );
		} else {
			/* translators: %d: number of recipients the report was sent to. */
			wp_send_json_success( array( 'message' => sprintf( __( 'Report sent successfully to %d recipient(s).', 'bcs-smtp-manager' ), count( $result['sent'] ) ) ) );
		}
	}

	/* ─────────────────────────────────────────────────────────────────── */
	/* Cron callback — send scheduled report                                 */
	/* ─────────────────────────────────────────────────────────────────── */

	public function send_scheduled_report() {
		if ( ! get_option( 'bcs_report_schedule_enabled', false ) ) {
			return;
		}
		$emails    = get_option( 'bcs_report_emails', '' );
		$frequency = get_option( 'bcs_report_frequency', 'weekly' );
		$range_map = array( 'daily' => 'today', 'weekly' => '7days', 'monthly' => 'this_month' );
		$date_range = isset( $range_map[ $frequency ] ) ? $range_map[ $frequency ] : '7days';
		if ( ! empty( $emails ) ) {
			$this->send_report_to( $emails, $date_range );
		}
	}

	/* ─────────────────────────────────────────────────────────────────── */
	/* Internal: compile + dispatch the HTML report email                    */
	/* ─────────────────────────────────────────────────────────────────── */

	private function send_report_to( $emails_csv, $date_range ) {
		$recipients = array_filter( array_map( 'trim', explode( ',', $emails_csv ) ) );
		$recipients = array_filter( $recipients, 'is_email' );
		if ( empty( $recipients ) ) {
			return array( 'sent' => array(), 'failed' => array() );
		}

		$summary    = $this->db->get_email_summary( $date_range );
		$chart_data = $this->db->get_email_chart_data( $date_range );
		$subject    = sprintf( '[%s] Email Delivery Report', get_bloginfo( 'name' ) );
		$body       = $this->build_report_html_email( $summary, $chart_data, $date_range );

		$headers = array( 'Content-Type: text/html; charset=UTF-8' );
		$sent    = array();
		$failed  = array();
		foreach ( $recipients as $to ) {
			if ( wp_mail( $to, $subject, $body, $headers ) ) {
				$sent[] = $to;
			} else {
				$failed[] = $to;
			}
		}
		return array( 'sent' => $sent, 'failed' => $failed );
	}

	private function build_report_html_email( $summary, $chart_data, $date_range ) {
		$site_name = get_bloginfo( 'name' );
		$site_url  = get_bloginfo( 'url' );
		$timestamp = current_time( 'M j, Y \a\t g:i A' );
		$range_labels = array(
			'today'      => 'Today',
			'7days'      => 'Last 7 Days',
			'30days'     => 'Last 30 Days',
			'this_week'  => 'This Week',
			'this_month' => 'This Month',
			'3months'    => 'Last 3 Months',
			'6months'    => 'Last 6 Months',
			'year'       => 'Last Year',
			'all'        => 'All Time',
		);
		$range_label = isset( $range_labels[ $date_range ] ) ? $range_labels[ $date_range ] : $date_range;

		// Build simple HTML bar chart rows.
		$max_total = 1;
		foreach ( $chart_data['labels'] as $i => $day ) {
			$day_total = $chart_data['success'][ $i ] + $chart_data['failed'][ $i ] + $chart_data['unconfirmed'][ $i ];
			if ( $day_total > $max_total ) { $max_total = $day_total; }
		}

		// Build bar chart rows — skip days with zero activity; show last 14 days with data.
		$active_days = array();
		foreach ( $chart_data['labels'] as $i => $label ) {
			if ( $chart_data['success'][ $i ] > 0 || $chart_data['failed'][ $i ] > 0 || $chart_data['unconfirmed'][ $i ] > 0 ) {
				$active_days[] = $i;
			}
		}
		$active_days = array_slice( $active_days, -14 ); // cap at 14

		$chart_rows = '';
		foreach ( $active_days as $i ) {
			$s   = $chart_data['success'][ $i ];
			$f   = $chart_data['failed'][ $i ];
			$u   = $chart_data['unconfirmed'][ $i ];
			$tot = $s + $f + $u;
			$sw  = $max_total > 0 ? round( ( $s / $max_total ) * 100 ) : 0;
			$fw  = $max_total > 0 ? round( ( $f / $max_total ) * 100 ) : 0;
			$uw  = $max_total > 0 ? round( ( $u / $max_total ) * 100 ) : 0;
			$day = substr( $chart_data['labels'][ $i ], 5 ); // MM-DD
			$chart_rows .= '<tr>
				<td style="font-size:10px;color:#64748b;width:44px;text-align:right;padding-right:8px;white-space:nowrap">' . esc_html( $day ) . '</td>
				<td style="padding:2px 0">
					<table cellpadding="0" cellspacing="0" border="0" width="100%"><tr>
						' . ( $sw > 0 ? '<td style="background:#10b981;width:' . $sw . '%;height:14px;border-radius:2px"></td>' : '' ) . '
						' . ( $fw > 0 ? '<td style="background:#ef4444;width:' . $fw . '%;height:14px;border-radius:2px"></td>' : '' ) . '
						' . ( $uw > 0 ? '<td style="background:#f59e0b;width:' . $uw . '%;height:14px;border-radius:2px"></td>' : '' ) . '
						<td></td>
					</tr></table>
				</td>
				<td style="font-size:10px;color:#64748b;width:32px;text-align:right;padding-left:6px">' . $tot . '</td>
			</tr>';
		}

		$success_rate = $summary['total'] > 0 ? round( ( $summary['success'] / $summary['total'] ) * 100 ) : 0;

		return BCS_SMTP_Email_Template::wrapper_open( 'Email Report', 620, 16, '.09' ) . '
  <!-- Header — bgcolor attr = Outlook fallback; background-color = Yahoo/other fallback; background-image = gradient for supporting clients -->
  <tr><td bgcolor="#6366f1" style="background-color:#6366f1;background-image:linear-gradient(135deg,#6366f1 0%,#4f46e5 100%);padding:36px 48px">
    <p style="margin:0;font-size:11px;color:#c7d2fe;letter-spacing:1.5px;text-transform:uppercase;font-weight:600">Email Delivery Report</p>
    <h1 style="margin:8px 0 4px;font-size:26px;color:#ffffff;font-weight:700;letter-spacing:-0.3px">' . esc_html( $site_name ) . '</h1>
    <p style="margin:0;font-size:13px;color:#e0e7ff">' . esc_html( $range_label ) . ' &nbsp;&bull;&nbsp; Generated ' . esc_html( $timestamp ) . '</p>
  </td></tr>

  <!-- Delivery rate banner -->
  <tr><td bgcolor="#4f46e5" style="background-color:#4f46e5;padding:14px 48px">
    <p style="margin:0;font-size:13px;color:#e0e7ff">
      <strong style="color:#ffffff">Delivery Rate: ' . $success_rate . '%</strong>
      &nbsp;&mdash;&nbsp;' . intval( $summary['success'] ) . ' of ' . intval( $summary['total'] ) . ' emails delivered successfully
    </p>
  </td></tr>

  <!-- Stat boxes -->
  <tr><td style="padding:36px 48px 0">
    <table width="100%" cellpadding="0" cellspacing="0" border="0">
    <tr>
      <td width="25%" style="padding:0 5px 0 0">
        <table width="100%" cellpadding="0" cellspacing="0" border="0" style="background:#f0fdf4;border:1px solid #bbf7d0;border-radius:10px">
          <tr><td style="padding:18px 12px;text-align:center">
            <div style="font-size:32px;font-weight:700;color:#15803d;line-height:1">' . intval( $summary['success'] ) . '</div>
            <div style="font-size:11px;color:#16a34a;margin-top:6px;font-weight:600;text-transform:uppercase;letter-spacing:.5px">Sent</div>
          </td></tr>
        </table>
      </td>
      <td width="25%" style="padding:0 5px">
        <table width="100%" cellpadding="0" cellspacing="0" border="0" style="background:#fef2f2;border:1px solid #fecaca;border-radius:10px">
          <tr><td style="padding:18px 12px;text-align:center">
            <div style="font-size:32px;font-weight:700;color:#dc2626;line-height:1">' . intval( $summary['failed'] ) . '</div>
            <div style="font-size:11px;color:#ef4444;margin-top:6px;font-weight:600;text-transform:uppercase;letter-spacing:.5px">Failed</div>
          </td></tr>
        </table>
      </td>
      <td width="25%" style="padding:0 5px">
        <table width="100%" cellpadding="0" cellspacing="0" border="0" style="background:#fffbeb;border:1px solid #fde68a;border-radius:10px">
          <tr><td style="padding:18px 12px;text-align:center">
            <div style="font-size:32px;font-weight:700;color:#d97706;line-height:1">' . intval( $summary['unconfirmed'] ) . '</div>
            <div style="font-size:11px;color:#f59e0b;margin-top:6px;font-weight:600;text-transform:uppercase;letter-spacing:.5px">Unconfirmed</div>
          </td></tr>
        </table>
      </td>
      <td width="25%" style="padding:0 0 0 5px">
        <table width="100%" cellpadding="0" cellspacing="0" border="0" style="background:#f8fafc;border:1px solid #e2e8f0;border-radius:10px">
          <tr><td style="padding:18px 12px;text-align:center">
            <div style="font-size:32px;font-weight:700;color:#334155;line-height:1">' . intval( $summary['total'] ) . '</div>
            <div style="font-size:11px;color:#64748b;margin-top:6px;font-weight:600;text-transform:uppercase;letter-spacing:.5px">Total</div>
          </td></tr>
        </table>
      </td>
    </tr>
    </table>
  </td></tr>

  <!-- Chart -->
  <tr><td style="padding:32px 48px 0">
    <p style="margin:0 0 16px;font-size:14px;font-weight:700;color:#1e293b;letter-spacing:-0.2px">Daily Activity</p>
    <table width="100%" cellpadding="0" cellspacing="0" border="0">
      ' . $chart_rows . '
    </table>
    <!-- Legend -->
    <table cellpadding="0" cellspacing="0" border="0" style="margin-top:16px">
      <tr>
        <td style="width:10px;height:10px;background:#10b981;border-radius:2px;vertical-align:middle"></td>
        <td style="font-size:11px;color:#64748b;padding:0 16px 0 6px;vertical-align:middle">Sent</td>
        <td style="width:10px;height:10px;background:#ef4444;border-radius:2px;vertical-align:middle"></td>
        <td style="font-size:11px;color:#64748b;padding:0 16px 0 6px;vertical-align:middle">Failed</td>
        <td style="width:10px;height:10px;background:#f59e0b;border-radius:2px;vertical-align:middle"></td>
        <td style="font-size:11px;color:#64748b;padding:0 0 0 6px;vertical-align:middle">Unconfirmed</td>
      </tr>
    </table>
  </td></tr>

  <!-- Footer -->
  <tr><td style="padding:32px 48px;margin-top:32px;border-top:1px solid #e2e8f0">
    <table width="100%" cellpadding="0" cellspacing="0" border="0">
      <tr>
        <td style="text-align:center">
          <p style="margin:0 0 4px;font-size:12px;color:#64748b">
            <a href="' . esc_url( $site_url ) . '" style="color:#6366f1;text-decoration:none;font-weight:600">' . esc_html( $site_name ) . '</a>
          </p>
          <p style="margin:0;font-size:11px;color:#94a3b8">Automated report by <strong>ByteCoreStack SMTP</strong> &bull; <a href="' . esc_url( $site_url ) . '/wp-admin/options-general.php?page=bcs-smtp-manager" style="color:#94a3b8;text-decoration:none">Manage settings</a></p>
        </td>
      </tr>
    </table>
  </td></tr>
' . BCS_SMTP_Email_Template::wrapper_close();
	}

	/* ─────────────────────────────────────────────────────────────────── */
	/* Helper: render one email log table row                                */
	/* ─────────────────────────────────────────────────────────────────── */

	private function render_email_log_row( $row ) {
		$status_map = array(
			'success'     => array( 'class' => 'bcs-smtp-badge-success', 'label' => __( '✓ Sent', 'bcs-smtp-manager' ) ),
			'failed'      => array( 'class' => 'bcs-smtp-badge-error',   'label' => __( '✗ Failed', 'bcs-smtp-manager' ) ),
			'unconfirmed' => array( 'class' => 'bcs-smtp-badge-warning', 'label' => __( '? Unconfirmed', 'bcs-smtp-manager' ) ),
		);
		$st = isset( $status_map[ $row['status'] ] ) ? $status_map[ $row['status'] ] : array( 'class' => '', 'label' => esc_html( $row['status'] ) );

		$is_failed    = 'failed' === $row['status'];
		$has_body     = ! empty( $row['body'] );
		$resend_count = isset( $row['resend_count'] ) ? (int) $row['resend_count'] : 0;
		?>
		<tr>
			<td style="font-size:11px;white-space:nowrap;font-family:monospace"><?php echo esc_html( wp_date( 'M j, Y g:i A', strtotime( $row['sent_at'] ) ) ); ?></td>
			<td style="max-width:220px;overflow:hidden;text-overflow:ellipsis;white-space:nowrap" title="<?php echo esc_attr( $row['subject'] ); ?>"><?php echo esc_html( $row['subject'] ?: __( '(no subject)', 'bcs-smtp-manager' ) ); ?></td>
			<td style="font-size:11px;font-family:monospace;max-width:160px;overflow:hidden;text-overflow:ellipsis;white-space:nowrap"><?php echo esc_html( $row['from_address'] ); ?></td>
			<td style="font-size:11px;font-family:monospace;max-width:160px;overflow:hidden;text-overflow:ellipsis;white-space:nowrap"><?php echo esc_html( $row['to_address'] ); ?></td>
			<td><span class="bcs-smtp-badge <?php echo esc_attr( $st['class'] ); ?>"><?php echo esc_html( $st['label'] ); ?></span></td>
			<td style="font-size:10px;color:var(--bcs-smtp-text-3);max-width:200px;overflow:hidden;text-overflow:ellipsis;white-space:nowrap" title="<?php echo esc_attr( $row['error_msg'] ); ?>"><?php echo esc_html( $row['error_msg'] ?: '—' ); ?></td>
			<td style="white-space:nowrap">
				<?php if ( $is_failed ) : ?>
					<button type="button"
						class="bcs-smtp-btn bcs-smtp-btn-secondary bcs-smtp-btn-sm bcs-smtp-resend-btn"
						data-log-id="<?php echo esc_attr( $row['id'] ); ?>"
						<?php echo $has_body ? '' : 'disabled title="' . esc_attr__( 'No stored content — enable "Store failed email content" in the Config tab before this failure occurred.', 'bcs-smtp-manager' ) . '"'; ?>>
						<span class="dashicons dashicons-controls-repeat"></span><?php esc_html_e( 'Resend', 'bcs-smtp-manager' ); ?>
					</button>
					<?php if ( $resend_count > 0 ) : ?>
						<div style="font-size:10px;color:var(--bcs-smtp-text-3);margin-top:4px">
							<?php
							printf(
								/* translators: %d: number of times this email has been resent. */
								esc_html( _n( 'Resent %d time', 'Resent %d times', $resend_count, 'bcs-smtp-manager' ) ),
								esc_html( $resend_count )
							);
							?>
						</div>
					<?php endif; ?>
				<?php else : ?>
					<span style="color:var(--bcs-smtp-text-3)">—</span>
				<?php endif; ?>
			</td>
		</tr>
		<?php
	}

	/* ═══════════════════════════════════════════════════════════════════
	   PAGE RENDER
	   ═══════════════════════════════════════════════════════════════════ */

	public function render_settings_page() {
		if ( ! current_user_can( 'manage_options' ) ) { return; }

		$info          = $this->mailer->detect_smtp_plugin();

		// SMTP settings
		$smtp_enabled  = (bool) get_option( 'bcs_smtp_enabled', false );
		$from_email    = get_option( 'bcs_from_email', get_option( 'admin_email' ) );
		$from_name     = get_option( 'bcs_from_name',  get_option( 'blogname' ) );
		$smtp_host     = get_option( 'bcs_smtp_host', '' );
		$smtp_port     = (int) get_option( 'bcs_smtp_port', 587 );
		$smtp_enc      = get_option( 'bcs_smtp_encryption', 'tls' );
		$auto_tls      = (bool) get_option( 'bcs_auto_tls', true );
		$smtp_auth     = (bool) get_option( 'bcs_smtp_auth', true );
		$smtp_user     = get_option( 'bcs_smtp_username', '' );

		// Monitor settings
		$monitor_on    = (bool) get_option( BCS_SMTP_OPT_MONITOR_ENABLED, false );
		$check_interval = (int) get_option( BCS_SMTP_OPT_CHECK_INTERVAL, 5 );
		$threshold     = (int) get_option( BCS_SMTP_OPT_FAILURE_THRESHOLD, 2 );
		$last_check    = (int) get_option( BCS_SMTP_OPT_LAST_CHECK, 0 );
		$last_success  = get_option( BCS_SMTP_OPT_LAST_CHECK_SUCCESS, null );

		// Alert settings
		$alert_enabled = (bool) get_option( BCS_SMTP_OPT_ALERT_CHANNEL_ENABLED, false );
		$alert_channel = get_option( BCS_SMTP_OPT_ALERT_CHANNEL, 'none' );

		// Summary for stat row
		$smtp_status   = is_null( $last_success ) ? 'unknown' : ( $last_success ? 'ok' : 'fail' );

		// Report defaults (30-day)
		$summary_30d   = $this->db->get_email_summary( '30days' );

		// Scheduled report settings
		$report_schedule_enabled = (bool) get_option( 'bcs_report_schedule_enabled', false );
		$report_emails           = get_option( 'bcs_report_emails', '' );
		$report_frequency        = get_option( 'bcs_report_frequency', 'weekly' );

		// Resend settings
		$store_failed_body     = (bool) get_option( BCS_SMTP_OPT_STORE_FAILED_BODY, false );
		$failed_body_retention = (int) get_option( BCS_SMTP_OPT_FAILED_BODY_RETENTION_DAYS, 7 );
		?>
		<div class="bcs-smtp-wrap wrap">

			<!-- ═══ HEADER ═══════════════════════════════════════════════════ -->
			<div class="bcs-smtp-header">
				<div class="bcs-smtp-header-left">
					<div class="bcs-smtp-header-icon">
						<span class="dashicons dashicons-email-alt"></span>
					</div>
					<div>
						<h1><?php esc_html_e( 'ByteCoreStack - SMTP & Health Monitor', 'bcs-smtp-manager' ); ?></h1>
						<p class="bcs-smtp-header-sub"><?php esc_html_e( 'WordPress email monitoring & alerting by ByteCore Stack', 'bcs-smtp-manager' ); ?></p>
					</div>
				</div>
				<div class="bcs-smtp-header-right">
					<span class="bcs-smtp-header-badge">v<?php echo esc_html( BCS_SMTP_VERSION ); ?></span>
				</div>
			</div>

			<!-- ═══ STAT ROW ══════════════════════════════════════════════════ -->
			<div class="bcs-smtp-stat-row">
				<div class="bcs-smtp-stat">
					<div class="bcs-smtp-stat-icon <?php echo 'ok' === $smtp_status ? 'good' : ( 'fail' === $smtp_status ? 'bad' : '' ); ?>">
						<span class="dashicons dashicons-yes-alt"></span>
					</div>
					<div class="bcs-smtp-stat-body">
						<div class="bcs-smtp-stat-value <?php echo 'ok' === $smtp_status ? 'good' : ( 'fail' === $smtp_status ? 'bad' : '' ); ?>">
							<?php echo 'ok' === $smtp_status ? '✓' : ( 'fail' === $smtp_status ? '✗' : '—' ); ?>
						</div>
						<div class="bcs-smtp-stat-label"><?php esc_html_e( 'SMTP Status', 'bcs-smtp-manager' ); ?></div>
					</div>
				</div>
				<div class="bcs-smtp-stat">
					<div class="bcs-smtp-stat-icon <?php echo $smtp_enabled ? 'good' : ''; ?>">
						<span class="dashicons dashicons-admin-plugins"></span>
					</div>
					<div class="bcs-smtp-stat-body">
						<div class="bcs-smtp-stat-value <?php echo $smtp_enabled ? 'good' : ''; ?>">
							<?php echo $smtp_enabled ? esc_html__( 'On', 'bcs-smtp-manager' ) : esc_html__( 'Off', 'bcs-smtp-manager' ); ?>
						</div>
						<div class="bcs-smtp-stat-label"><?php esc_html_e( 'SMTP Active', 'bcs-smtp-manager' ); ?></div>
					</div>
				</div>
				<div class="bcs-smtp-stat">
					<div class="bcs-smtp-stat-icon">
						<span class="dashicons dashicons-email-alt"></span>
					</div>
					<div class="bcs-smtp-stat-body">
						<div class="bcs-smtp-stat-value" style="font-size:18px"><?php echo esc_html( number_format( $summary_30d['total'] ) ); ?></div>
						<div class="bcs-smtp-stat-label"><?php esc_html_e( 'Emails (30d)', 'bcs-smtp-manager' ); ?></div>
					</div>
				</div>
				<div class="bcs-smtp-stat">
					<div class="bcs-smtp-stat-icon good">
						<span class="dashicons dashicons-yes"></span>
					</div>
					<div class="bcs-smtp-stat-body">
						<div class="bcs-smtp-stat-value good" style="font-size:22px"><?php echo esc_html( number_format( $summary_30d['success'] ) ); ?></div>
						<div class="bcs-smtp-stat-label"><?php esc_html_e( 'Sent (30d)', 'bcs-smtp-manager' ); ?></div>
					</div>
				</div>
				<div class="bcs-smtp-stat">
					<div class="bcs-smtp-stat-icon <?php echo $summary_30d['failed'] > 0 ? 'bad' : ( $last_check ? 'good' : '' ); ?>">
						<span class="dashicons dashicons-warning"></span>
					</div>
					<div class="bcs-smtp-stat-body">
						<div class="bcs-smtp-stat-value <?php echo $summary_30d['failed'] > 0 ? 'bad' : ( $last_check ? 'good' : '' ); ?>" style="font-size:22px">
							<?php echo esc_html( number_format( $summary_30d['failed'] ) ); ?>
						</div>
						<div class="bcs-smtp-stat-label"><?php esc_html_e( 'Failed (30d)', 'bcs-smtp-manager' ); ?></div>
					</div>
				</div>
			</div>

			<!-- ═══ TABS ══════════════════════════════════════════════════════ -->
			<div class="bcs-smtp-tabs">
				<button type="button" class="bcs-smtp-tab active" data-panel="settings">
					<span class="dashicons dashicons-admin-settings"></span><?php esc_html_e( 'Settings', 'bcs-smtp-manager' ); ?>
				</button>
				<button type="button" class="bcs-smtp-tab" data-panel="email-log">
					<span class="dashicons dashicons-list-view"></span><?php esc_html_e( 'Email Log', 'bcs-smtp-manager' ); ?>
				</button>
				<button type="button" class="bcs-smtp-tab" data-panel="email-report">
					<span class="dashicons dashicons-chart-bar"></span><?php esc_html_e( 'Email Report', 'bcs-smtp-manager' ); ?>
				</button>
				<button type="button" class="bcs-smtp-tab" data-panel="test">
					<span class="dashicons dashicons-email"></span><?php esc_html_e( 'Send Test Email', 'bcs-smtp-manager' ); ?>
				</button>
				<button type="button" class="bcs-smtp-tab" data-panel="alerts">
					<span class="dashicons dashicons-bell"></span><?php esc_html_e( 'Alerts', 'bcs-smtp-manager' ); ?>
				</button>
				<button type="button" class="bcs-smtp-tab" data-panel="config">
					<span class="dashicons dashicons-admin-generic"></span><?php esc_html_e( 'Config', 'bcs-smtp-manager' ); ?>
				</button>
			</div>

			<!-- ═══════════════════════════════════════════════════════════════
			     PANEL: Settings (SMTP connection)
			     ═══════════════════════════════════════════════════════════════ -->
			<div id="bcs-smtp-panel-settings" class="bcs-smtp-tab-panel active">
				<div class="bcs-smtp-grid">
				<div>
					<div class="bcs-smtp-card">
						<div class="bcs-smtp-card-header">
							<p class="bcs-smtp-card-title"><span class="dashicons dashicons-email-alt"></span><?php esc_html_e( 'SMTP Connection', 'bcs-smtp-manager' ); ?></p>
							<p class="bcs-smtp-card-desc"><?php esc_html_e( 'Configure this plugin to send all WordPress emails via your SMTP server. Leave disabled to use PHP mail or another SMTP plugin.', 'bcs-smtp-manager' ); ?></p>
						</div>
						<div class="bcs-smtp-card-body">
							<!-- Enable toggle -->
							<div class="bcs-smtp-toggle-row" style="margin-bottom:0">
								<div class="bcs-smtp-toggle-row-info">
									<div class="bcs-smtp-toggle-row-label"><?php esc_html_e( 'Enable SMTP', 'bcs-smtp-manager' ); ?></div>
									<div class="bcs-smtp-toggle-row-desc"><?php esc_html_e( 'Override WordPress default email with your SMTP settings below', 'bcs-smtp-manager' ); ?></div>
								</div>
								<label class="bcs-smtp-toggle">
									<input type="checkbox" id="bcs-smtp-smtp-enabled" <?php checked( $smtp_enabled ); ?>>
									<span class="bcs-smtp-toggle-slider"></span>
								</label>
							</div>

							<!-- SMTP settings accordion -->
							<div id="bcs-smtp-smtp-accordion" class="bcs-smtp-accordion <?php echo $smtp_enabled ? 'open' : ''; ?>" style="margin-top:12px">
								<button type="button" class="bcs-smtp-accordion-head">
									<div class="bcs-smtp-accordion-head-left">
										<div class="bcs-smtp-accordion-head-icon" style="background:rgba(99,102,241,.15);color:var(--bcs-smtp-indigo)">
											<span class="dashicons dashicons-admin-network"></span>
										</div>
										<div>
											<div class="bcs-smtp-accordion-head-title"><?php esc_html_e( 'SMTP Server Settings', 'bcs-smtp-manager' ); ?></div>
											<div class="bcs-smtp-accordion-head-desc"><?php esc_html_e( 'Host, port, encryption & authentication', 'bcs-smtp-manager' ); ?></div>
										</div>
									</div>
									<span class="dashicons dashicons-arrow-down-alt2 bcs-smtp-accordion-chevron"></span>
								</button>
								<div class="bcs-smtp-accordion-body">
									<div class="bcs-smtp-field-row">
										<div class="bcs-smtp-field">
											<label class="bcs-smtp-field-label" for="bcs-smtp-from-email"><?php esc_html_e( 'Force From Email', 'bcs-smtp-manager' ); ?></label>
											<input type="email" id="bcs-smtp-from-email" class="bcs-smtp-input" value="<?php echo esc_attr( $from_email ); ?>" placeholder="no-reply@yoursite.com">
										</div>
										<div class="bcs-smtp-field">
											<label class="bcs-smtp-field-label" for="bcs-smtp-from-name"><?php esc_html_e( 'Force From Name', 'bcs-smtp-manager' ); ?></label>
											<input type="text" id="bcs-smtp-from-name" class="bcs-smtp-input" value="<?php echo esc_attr( $from_name ); ?>" placeholder="Your Site Name">
										</div>
									</div>

									<div class="bcs-smtp-field-row">
										<div class="bcs-smtp-field">
											<label class="bcs-smtp-field-label" for="bcs-smtp-smtp-host"><?php esc_html_e( 'SMTP Host', 'bcs-smtp-manager' ); ?></label>
											<input type="text" id="bcs-smtp-smtp-host" class="bcs-smtp-input" value="<?php echo esc_attr( $smtp_host ); ?>" placeholder="smtp.gmail.com">
										</div>
										<div class="bcs-smtp-field">
											<label class="bcs-smtp-field-label" for="bcs-smtp-smtp-port"><?php esc_html_e( 'SMTP Port', 'bcs-smtp-manager' ); ?></label>
											<input type="number" id="bcs-smtp-smtp-port" class="bcs-smtp-input" value="<?php echo esc_attr( $smtp_port ); ?>" min="1" max="65535">
											<small style="color:var(--bcs-smtp-text-3);font-size:11px;margin-top:4px;display:block"><?php esc_html_e( 'SSL = 465 • TLS = 587 • None = 25', 'bcs-smtp-manager' ); ?></small>
										</div>
									</div>

									<!-- Encryption -->
									<div class="bcs-smtp-field">
										<label class="bcs-smtp-field-label"><?php esc_html_e( 'Encryption', 'bcs-smtp-manager' ); ?></label>
										<div class="bcs-smtp-check-list" style="flex-direction:row;gap:8px">
											<?php foreach ( array( 'none' => __( 'None', 'bcs-smtp-manager' ), 'ssl' => __( 'SSL', 'bcs-smtp-manager' ), 'tls' => __( 'TLS', 'bcs-smtp-manager' ) ) as $val => $label ) : ?>
											<label class="bcs-smtp-check-item" style="flex-direction:row;align-items:center;gap:6px;padding:8px 14px;min-width:70px">
												<input type="radio" name="bcs_smtp_encryption" class="bcs-smtp-enc-radio" value="<?php echo esc_attr( $val ); ?>" <?php checked( $smtp_enc, $val ); ?> style="width:20px;height:20px;flex-shrink:0">
												<span class="bcs-smtp-check-label-title"><?php echo esc_html( $label ); ?></span>
											</label>
											<?php endforeach; ?>
										</div>
									</div>

									<!-- Auto TLS toggle -->
									<div class="bcs-smtp-toggle-row" style="padding:10px 0">
										<div class="bcs-smtp-toggle-row-info">
											<div class="bcs-smtp-toggle-row-label" style="font-size:13px"><?php esc_html_e( 'Auto TLS', 'bcs-smtp-manager' ); ?></div>
											<div class="bcs-smtp-toggle-row-desc"><?php esc_html_e( 'Automatically upgrade to TLS if supported by the server', 'bcs-smtp-manager' ); ?></div>
										</div>
										<label class="bcs-smtp-toggle">
											<input type="checkbox" id="bcs-smtp-auto-tls" <?php checked( $auto_tls ); ?>>
											<span class="bcs-smtp-toggle-slider"></span>
										</label>
									</div>

									<!-- Authentication toggle -->
									<div class="bcs-smtp-toggle-row" style="padding:10px 0">
										<div class="bcs-smtp-toggle-row-info">
											<div class="bcs-smtp-toggle-row-label" style="font-size:13px"><?php esc_html_e( 'Authentication', 'bcs-smtp-manager' ); ?></div>
											<div class="bcs-smtp-toggle-row-desc"><?php esc_html_e( 'Authenticate with the SMTP server using username & password', 'bcs-smtp-manager' ); ?></div>
										</div>
										<label class="bcs-smtp-toggle">
											<input type="checkbox" id="bcs-smtp-smtp-auth" <?php checked( $smtp_auth ); ?>>
											<span class="bcs-smtp-toggle-slider"></span>
										</label>
									</div>

									<!-- Username + Password (shown when auth enabled) -->
									<div id="bcs-smtp-auth-fields" style="<?php echo $smtp_auth ? '' : 'display:none'; ?>">
									<div class="bcs-smtp-field-row">
										<div class="bcs-smtp-field" style="flex:0 0 50%;max-width:50%">
											<label class="bcs-smtp-field-label" for="bcs-smtp-smtp-username"><?php esc_html_e( 'Username', 'bcs-smtp-manager' ); ?></label>
											<input type="text" id="bcs-smtp-smtp-username" class="bcs-smtp-input" value="<?php echo esc_attr( $smtp_user ); ?>" placeholder="your@email.com" autocomplete="off">
										</div>
									</div>
									<?php $has_pw = ! empty( get_option( 'bcs_smtp_password', '' ) ); ?>
									<div class="bcs-smtp-field-row">
										<div class="bcs-smtp-field" style="flex:0 0 50%;max-width:50%">
											<label class="bcs-smtp-field-label" for="bcs-smtp-smtp-password"><?php esc_html_e( 'Password / App Password', 'bcs-smtp-manager' ); ?></label>

											<!-- Masked display — shown when a password is already saved -->
											<div id="bcs-smtp-pw-display" style="<?php echo $has_pw ? 'display:flex' : 'display:none'; ?>;gap:8px;align-items:center">
												<input type="password" class="bcs-smtp-input" value="placeholder_pw"
												   disabled style="flex:1" aria-label="<?php esc_attr_e( 'Saved password (masked)', 'bcs-smtp-manager' ); ?>">
												<button type="button" id="bcs-smtp-change-pw-btn"
														class="bcs-smtp-btn bcs-smtp-btn-secondary bcs-smtp-btn-sm"
														style="flex-shrink:0;white-space:nowrap">
													<span class="dashicons dashicons-edit"></span> <?php esc_html_e( 'Change', 'bcs-smtp-manager' ); ?>
												</button>
											</div>

											<!-- Actual input — visible when no password yet, or after Change is clicked -->
											<div id="bcs-smtp-pw-input" style="<?php echo $has_pw ? 'display:none' : ''; ?>">
												<div class="bcs-smtp-pw-wrap">
													<input type="password" id="bcs-smtp-smtp-password" class="bcs-smtp-input"
														   value="" placeholder="<?php esc_attr_e( 'Enter password or app password…', 'bcs-smtp-manager' ); ?>"
														   autocomplete="new-password" style="width:100%">
													<button type="button" id="bcs-smtp-toggle-pw-btn" class="bcs-smtp-pw-eye" aria-label="<?php esc_attr_e( 'Show password', 'bcs-smtp-manager' ); ?>" tabindex="-1">
														<span class="dashicons dashicons-visibility"></span>
													</button>
												</div>
												<!-- Cancel link — shown after Change is clicked -->
												<div id="bcs-smtp-pw-cancel-row" style="display:none;margin-top:6px">
													<a href="#" id="bcs-smtp-cancel-pw-btn" style="font-size:12px;color:var(--bcs-smtp-text-3);text-decoration:none">
														&#8592; <?php esc_html_e( 'Cancel — keep existing password', 'bcs-smtp-manager' ); ?>
													</a>
												</div>
											</div>

											<small style="font-size:11px;margin-top:6px;display:block">
												<span id="bcs-smtp-pw-status" style="color:<?php echo $has_pw ? 'var(--bcs-smtp-emerald)' : 'var(--bcs-smtp-text-3)'; ?>">
													<?php echo $has_pw ? esc_html__( '✓ Password saved — leave blank to keep it.', 'bcs-smtp-manager' ) : esc_html__( 'No password saved yet.', 'bcs-smtp-manager' ); ?>
												</span><br>
												<span style="color:var(--bcs-smtp-text-3)">
													<?php esc_html_e( 'Gmail / Workspace: use a 16-char', 'bcs-smtp-manager' ); ?> <strong><?php esc_html_e( 'App Password', 'bcs-smtp-manager' ); ?></strong>
													(<a href="https://myaccount.google.com/apppasswords" target="_blank" rel="noopener"><?php esc_html_e( 'generate ↗', 'bcs-smtp-manager' ); ?></a>).
													<?php esc_html_e( 'Outlook / Microsoft 365: use your account or app password.', 'bcs-smtp-manager' ); ?>
													<?php esc_html_e( 'Spaces are stripped automatically.', 'bcs-smtp-manager' ); ?>
												</span>
											</small>
										</div>
									</div>
									</div>
								</div>
							</div>

							<div style="margin-top:16px">
								<button type="button" id="bcs-smtp-save-smtp-btn" class="bcs-smtp-btn bcs-smtp-btn-primary">
									<span class="dashicons dashicons-saved"></span><?php esc_html_e( 'Save SMTP Settings', 'bcs-smtp-manager' ); ?>
								</button>
								<div id="bcs-smtp-smtp-msg" role="status" aria-live="polite" style="display:none;margin-top:10px;width:100%"></div>
							</div>
						</div>
					</div>
				</div>

				<div>
					<div class="bcs-smtp-card">
						<div class="bcs-smtp-card-header">
							<p class="bcs-smtp-card-title"><span class="dashicons dashicons-info-outline"></span><?php esc_html_e( 'Common SMTP Providers', 'bcs-smtp-manager' ); ?></p>
							<p class="bcs-smtp-card-desc"><?php esc_html_e( 'Reference host, port & encryption settings for popular providers.', 'bcs-smtp-manager' ); ?></p>
						</div>
						<div class="bcs-smtp-card-body">
							<div class="bcs-smtp-field-group" style="gap:10px">
								<div class="bcs-smtp-server-row">
									<span class="bcs-smtp-server-key"><?php esc_html_e( 'Gmail / Google Workspace', 'bcs-smtp-manager' ); ?></span>
									<span class="bcs-smtp-server-val bcs-smtp-mono">smtp.gmail.com &bull; 587 &bull; TLS</span>
								</div>
								<div class="bcs-smtp-server-row">
									<span class="bcs-smtp-server-key"><?php esc_html_e( 'Outlook / Microsoft 365', 'bcs-smtp-manager' ); ?></span>
									<span class="bcs-smtp-server-val bcs-smtp-mono">smtp.office365.com &bull; 587 &bull; TLS</span>
								</div>
								<div class="bcs-smtp-server-row">
									<span class="bcs-smtp-server-key"><?php esc_html_e( 'Yahoo Mail', 'bcs-smtp-manager' ); ?></span>
									<span class="bcs-smtp-server-val bcs-smtp-mono">smtp.mail.yahoo.com &bull; 587 &bull; TLS</span>
								</div>
								<div class="bcs-smtp-server-row">
									<span class="bcs-smtp-server-key"><?php esc_html_e( 'SendGrid', 'bcs-smtp-manager' ); ?></span>
									<span class="bcs-smtp-server-val bcs-smtp-mono">smtp.sendgrid.net &bull; 587 &bull; TLS</span>
								</div>
								<div class="bcs-smtp-server-row">
									<span class="bcs-smtp-server-key"><?php esc_html_e( 'Amazon SES', 'bcs-smtp-manager' ); ?></span>
									<span class="bcs-smtp-server-val bcs-smtp-mono">email-smtp.[region].amazonaws.com &bull; 587 &bull; TLS</span>
								</div>
								<div class="bcs-smtp-server-row">
									<span class="bcs-smtp-server-key"><?php esc_html_e( 'Mailgun', 'bcs-smtp-manager' ); ?></span>
									<span class="bcs-smtp-server-val bcs-smtp-mono">smtp.mailgun.org &bull; 587 &bull; TLS</span>
								</div>
							</div>
							<div class="bcs-smtp-alert bcs-smtp-alert-info" style="margin-top:14px;margin-bottom:0">
								<span class="dashicons dashicons-info-outline"></span>
								<div class="bcs-smtp-alert-content" style="font-size:11.5px"><?php esc_html_e( 'Gmail and Microsoft 365 require an app password when 2-factor authentication is enabled — your normal account password won’t work.', 'bcs-smtp-manager' ); ?></div>
							</div>
						</div>
					</div>
				</div>

				</div>

			</div>

			<!-- ═══════════════════════════════════════════════════════════════
			     PANEL: Email Log
			     ═══════════════════════════════════════════════════════════════ -->
			<div id="bcs-smtp-panel-email-log" class="bcs-smtp-tab-panel">
				<div class="bcs-smtp-card">
					<div class="bcs-smtp-card-header">
						<div style="display:flex;align-items:center;justify-content:space-between;flex-wrap:wrap;gap:12px;margin-bottom:14px">
							<p class="bcs-smtp-card-title" style="margin:0"><span class="dashicons dashicons-list-view"></span><?php esc_html_e( 'Email Log', 'bcs-smtp-manager' ); ?></p>
							<div style="display:flex;gap:8px;flex-wrap:wrap">
								<a id="bcs-smtp-export-csv-btn" href="#" class="bcs-smtp-btn bcs-smtp-btn-secondary bcs-smtp-btn-sm">
									<span class="dashicons dashicons-download"></span><?php esc_html_e( 'Export CSV', 'bcs-smtp-manager' ); ?>
								</a>
							</div>
						</div>
						<p class="bcs-smtp-card-desc"><?php esc_html_e( 'Every email sent via', 'bcs-smtp-manager' ); ?> <code>wp_mail()</code> <?php esc_html_e( 'is logged here with its delivery status.', 'bcs-smtp-manager' ); ?></p>
					</div>
					<div class="bcs-smtp-card-body">
						<!-- Filters -->
					<div style="display:flex;gap:10px;flex-wrap:wrap;margin-bottom:14px;align-items:center">
						<select id="bcs-smtp-log-date-range" class="bcs-smtp-input" style="width:25%;min-width:130px">
							<option value="today"><?php esc_html_e( 'Today', 'bcs-smtp-manager' ); ?></option>
							<option value="yesterday"><?php esc_html_e( 'Yesterday', 'bcs-smtp-manager' ); ?></option>
							<option value="7days"><?php esc_html_e( 'Last 7 days', 'bcs-smtp-manager' ); ?></option>
							<option value="30days" selected><?php esc_html_e( 'Last 30 days', 'bcs-smtp-manager' ); ?></option>
							<option value="this_week"><?php esc_html_e( 'This week', 'bcs-smtp-manager' ); ?></option>
							<option value="last_week"><?php esc_html_e( 'Last week', 'bcs-smtp-manager' ); ?></option>
							<option value="this_month"><?php esc_html_e( 'This month', 'bcs-smtp-manager' ); ?></option>
							<option value="3months"><?php esc_html_e( 'Last 3 months', 'bcs-smtp-manager' ); ?></option>
							<option value="6months"><?php esc_html_e( 'Last 6 months', 'bcs-smtp-manager' ); ?></option>
							<option value="year"><?php esc_html_e( 'This year', 'bcs-smtp-manager' ); ?></option>
							<option value="all"><?php esc_html_e( 'All time', 'bcs-smtp-manager' ); ?></option>
						</select>
						<select id="bcs-smtp-log-status" class="bcs-smtp-input" style="width:25%;min-width:120px">
							<option value=""><?php esc_html_e( 'All statuses', 'bcs-smtp-manager' ); ?></option>
							<option value="success"><?php esc_html_e( 'Sent', 'bcs-smtp-manager' ); ?></option>
							<option value="failed"><?php esc_html_e( 'Failed', 'bcs-smtp-manager' ); ?></option>
							<option value="unconfirmed"><?php esc_html_e( 'Unconfirmed', 'bcs-smtp-manager' ); ?></option>
						</select>
						<input type="text" id="bcs-smtp-log-search" class="bcs-smtp-input" style="width:50%;min-width:200px;flex:1" placeholder="<?php esc_attr_e( 'Search subject, from, or to email…', 'bcs-smtp-manager' ); ?>">
					</div>

					<div class="bcs-smtp-table-wrap">
						<table class="bcs-smtp-table">
							<thead>
								<tr>
									<th><?php esc_html_e( 'Date', 'bcs-smtp-manager' ); ?></th>
									<th><?php esc_html_e( 'Subject', 'bcs-smtp-manager' ); ?></th>
									<th><?php esc_html_e( 'From', 'bcs-smtp-manager' ); ?></th>
									<th><?php esc_html_e( 'To', 'bcs-smtp-manager' ); ?></th>
									<th><?php esc_html_e( 'Status', 'bcs-smtp-manager' ); ?></th>
									<th><?php esc_html_e( 'Error', 'bcs-smtp-manager' ); ?></th>
									<th><?php esc_html_e( 'Actions', 'bcs-smtp-manager' ); ?></th>
								</tr>
							</thead>
							<tbody id="bcs-smtp-log-tbody">
								<tr><td colspan="7" style="text-align:center;padding:24px;color:var(--bcs-smtp-text-3)"><?php esc_html_e( 'Loading…', 'bcs-smtp-manager' ); ?></td></tr>
							</tbody>
						</table>
					</div>

					<!-- Pagination + per-page at bottom -->
					<div style="margin-top:12px;display:flex;align-items:center;justify-content:space-between;flex-wrap:wrap;gap:10px">
						<div style="display:flex;align-items:center;gap:8px">
							<label style="font-size:12px;color:var(--bcs-smtp-text-2)"><?php esc_html_e( 'Show per page:', 'bcs-smtp-manager' ); ?></label>
							<select id="bcs-smtp-log-per-page" class="bcs-smtp-input" style="width:auto;min-width:80px">
								<option value="10" selected>10</option>
								<option value="20">20</option>
								<option value="50">50</option>
								<option value="100">100</option>
							</select>
						</div>
						<div id="bcs-smtp-log-pagination" style="display:flex;align-items:center;gap:8px;flex-wrap:wrap">
							<button type="button" id="bcs-smtp-log-prev" class="bcs-smtp-btn bcs-smtp-btn-secondary bcs-smtp-btn-sm" disabled>&larr; <?php esc_html_e( 'Prev', 'bcs-smtp-manager' ); ?></button>
							<span id="bcs-smtp-log-page-info" style="font-size:12px;color:var(--bcs-smtp-text-2)"><?php esc_html_e( 'Page 1', 'bcs-smtp-manager' ); ?></span>
							<button type="button" id="bcs-smtp-log-next" class="bcs-smtp-btn bcs-smtp-btn-secondary bcs-smtp-btn-sm"><?php esc_html_e( 'Next', 'bcs-smtp-manager' ); ?> &rarr;</button>
						</div>
					</div>
					</div>
				</div>

				<!-- Log Retention accordion -->
				<?php
				$prune_mode = get_option( 'bcs_log_prune_mode', 'days' );
				?>
				<div class="bcs-smtp-accordion" style="margin-top:12px">
					<button type="button" class="bcs-smtp-accordion-header" aria-expanded="false">
						<span class="dashicons dashicons-trash"></span>
						<span><?php esc_html_e( 'Log Retention', 'bcs-smtp-manager' ); ?></span>
						<span class="bcs-smtp-accordion-arrow dashicons dashicons-arrow-down-alt2" style="margin-left:auto"></span>
					</button>
					<div class="bcs-smtp-accordion-body" style="display:none">
						<p style="font-size:13px;color:var(--bcs-smtp-text-2);margin:0 0 16px"><?php esc_html_e( 'Automatically delete old log entries to keep the database lean. Runs daily via WP-Cron.', 'bcs-smtp-manager' ); ?></p>
						<div class="bcs-smtp-check-list" style="flex-direction:column;gap:6px;margin-bottom:16px">
							<label class="bcs-smtp-check-item" style="flex-direction:row;align-items:center;gap:10px;padding:10px 14px">
								<input type="radio" name="bcs_smtp_prune_mode" class="bcs-smtp-prune-radio" value="days" <?php checked( $prune_mode, 'days' ); ?> style="width:20px;height:20px;flex-shrink:0">
								<span class="bcs-smtp-check-label-title"><?php esc_html_e( 'Keep last', 'bcs-smtp-manager' ); ?></span>
								<input type="number" class="bcs-smtp-input" value="30" readonly disabled
									style="width:80px;display:inline-block;opacity:.7;cursor:not-allowed">
								<span style="font-size:13px;color:var(--bcs-smtp-text-2)"><?php esc_html_e( 'days', 'bcs-smtp-manager' ); ?> <span style="font-size:11px;color:var(--bcs-smtp-text-3)"><?php esc_html_e( '(fixed)', 'bcs-smtp-manager' ); ?></span></span>
							</label>
							<label class="bcs-smtp-check-item" style="flex-direction:row;align-items:center;gap:10px;padding:10px 14px">
								<input type="radio" name="bcs_smtp_prune_mode" class="bcs-smtp-prune-radio" value="records" <?php checked( $prune_mode, 'records' ); ?> style="width:20px;height:20px;flex-shrink:0">
								<span class="bcs-smtp-check-label-title"><?php esc_html_e( 'Keep last', 'bcs-smtp-manager' ); ?></span>
								<input type="number" class="bcs-smtp-input" value="1000" readonly disabled
									style="width:80px;display:inline-block;opacity:.7;cursor:not-allowed">
								<span style="font-size:13px;color:var(--bcs-smtp-text-2)"><?php esc_html_e( 'records', 'bcs-smtp-manager' ); ?> <span style="font-size:11px;color:var(--bcs-smtp-text-3)"><?php esc_html_e( '(fixed)', 'bcs-smtp-manager' ); ?></span></span>
							</label>
						</div>
						<button type="button" id="bcs-smtp-save-log-prune-btn" class="bcs-smtp-btn bcs-smtp-btn-primary">
							<span class="dashicons dashicons-saved"></span><?php esc_html_e( 'Save Retention Settings', 'bcs-smtp-manager' ); ?>
						</button>
						<div id="bcs-smtp-log-prune-msg" role="status" aria-live="polite" style="display:none;margin-top:10px"></div>
					</div>
				</div>
			</div>

			<!-- ═══════════════════════════════════════════════════════════════
			     PANEL: Email Report
			     ═══════════════════════════════════════════════════════════════ -->
			<div id="bcs-smtp-panel-email-report" class="bcs-smtp-tab-panel">
				<div class="bcs-smtp-card">
					<div class="bcs-smtp-card-header">
						<div style="display:flex;align-items:center;justify-content:space-between;flex-wrap:wrap;gap:12px">
							<p class="bcs-smtp-card-title" style="margin:0"><span class="dashicons dashicons-chart-bar"></span><?php esc_html_e( 'Email Report', 'bcs-smtp-manager' ); ?></p>
							<select id="bcs-smtp-report-date-range" class="bcs-smtp-input" style="max-width:160px">
								<option value="today"><?php esc_html_e( 'Today', 'bcs-smtp-manager' ); ?></option>
								<option value="yesterday"><?php esc_html_e( 'Yesterday', 'bcs-smtp-manager' ); ?></option>
								<option value="7days"><?php esc_html_e( 'Last 7 days', 'bcs-smtp-manager' ); ?></option>
								<option value="30days" selected><?php esc_html_e( 'Last 30 days', 'bcs-smtp-manager' ); ?></option>
								<option value="this_week"><?php esc_html_e( 'This week', 'bcs-smtp-manager' ); ?></option>
								<option value="last_week"><?php esc_html_e( 'Last week', 'bcs-smtp-manager' ); ?></option>
								<option value="this_month"><?php esc_html_e( 'This month', 'bcs-smtp-manager' ); ?></option>
								<option value="3months"><?php esc_html_e( 'Last 3 months', 'bcs-smtp-manager' ); ?></option>
								<option value="6months"><?php esc_html_e( 'Last 6 months', 'bcs-smtp-manager' ); ?></option>
								<option value="year"><?php esc_html_e( 'This year', 'bcs-smtp-manager' ); ?></option>
								<option value="all"><?php esc_html_e( 'All time', 'bcs-smtp-manager' ); ?></option>
							</select>
						</div>
					</div>
					<div class="bcs-smtp-card-body">
						<!-- Summary stat boxes -->
						<div class="bcs-smtp-report-stats" style="display:grid;grid-template-columns:repeat(auto-fit,minmax(160px,1fr));gap:12px;margin-bottom:20px">
							<div class="bcs-smtp-stat" style="border:1px solid var(--bcs-smtp-border);border-radius:var(--bcs-smtp-radius);padding:16px">
								<div class="bcs-smtp-stat-icon good">
									<span class="dashicons dashicons-yes"></span>
								</div>
								<div class="bcs-smtp-stat-body">
									<div class="bcs-smtp-stat-value good" id="bcs-smtp-report-success" style="font-size:28px"><?php echo esc_html( $summary_30d['success'] ); ?></div>
									<div class="bcs-smtp-stat-label"><?php esc_html_e( 'Sent', 'bcs-smtp-manager' ); ?></div>
								</div>
							</div>
							<div class="bcs-smtp-stat" style="border:1px solid var(--bcs-smtp-border);border-radius:var(--bcs-smtp-radius);padding:16px">
								<div class="bcs-smtp-stat-icon bad">
									<span class="dashicons dashicons-warning"></span>
								</div>
								<div class="bcs-smtp-stat-body">
									<div class="bcs-smtp-stat-value bad" id="bcs-smtp-report-failed" style="font-size:28px"><?php echo esc_html( $summary_30d['failed'] ); ?></div>
									<div class="bcs-smtp-stat-label"><?php esc_html_e( 'Failed', 'bcs-smtp-manager' ); ?></div>
								</div>
							</div>
							<div class="bcs-smtp-stat" style="border:1px solid var(--bcs-smtp-border);border-radius:var(--bcs-smtp-radius);padding:16px">
								<div class="bcs-smtp-stat-icon">
									<span class="dashicons dashicons-editor-help"></span>
								</div>
								<div class="bcs-smtp-stat-body">
									<div class="bcs-smtp-stat-value" id="bcs-smtp-report-unconfirmed" style="font-size:28px"><?php echo esc_html( $summary_30d['unconfirmed'] ); ?></div>
									<div class="bcs-smtp-stat-label"><?php esc_html_e( 'Unconfirmed', 'bcs-smtp-manager' ); ?></div>
								</div>
							</div>
							<div class="bcs-smtp-stat" style="border:1px solid var(--bcs-smtp-border);border-radius:var(--bcs-smtp-radius);padding:16px">
								<div class="bcs-smtp-stat-icon">
									<span class="dashicons dashicons-chart-bar"></span>
								</div>
								<div class="bcs-smtp-stat-body">
									<div class="bcs-smtp-stat-value" id="bcs-smtp-report-total" style="font-size:28px"><?php echo esc_html( $summary_30d['total'] ); ?></div>
									<div class="bcs-smtp-stat-label"><?php esc_html_e( 'Total', 'bcs-smtp-manager' ); ?></div>
								</div>
							</div>
						</div>

						<!-- Chart -->
						<div style="position:relative;height:320px;width:100%;margin-bottom:0">
							<canvas id="bcs-smtp-report-chart"></canvas>
						</div>
					</div>
				</div>

				<!-- Schedule Report accordion — inside the panel, outside the card -->
				<div class="bcs-smtp-accordion" style="margin-top:12px">
					<button type="button" class="bcs-smtp-accordion-header" aria-expanded="false">
						<span class="dashicons dashicons-calendar-alt"></span>
						<span><?php esc_html_e( 'Schedule Report', 'bcs-smtp-manager' ); ?></span>
						<span class="bcs-smtp-accordion-arrow dashicons dashicons-arrow-down-alt2" style="margin-left:auto"></span>
					</button>
					<div class="bcs-smtp-accordion-body" style="display:none">
						<div class="bcs-smtp-toggle-row" style="padding:4px 0 16px">
							<div class="bcs-smtp-toggle-row-info">
								<div class="bcs-smtp-toggle-row-label"><?php esc_html_e( 'Enable automated report emails', 'bcs-smtp-manager' ); ?></div>
								<div class="bcs-smtp-toggle-row-desc"><?php esc_html_e( 'Automatically send email reports on the schedule below', 'bcs-smtp-manager' ); ?></div>
							</div>
							<label class="bcs-smtp-toggle">
								<input type="checkbox" id="bcs-smtp-report-schedule-enabled" <?php checked( $report_schedule_enabled ); ?>>
								<span class="bcs-smtp-toggle-slider"></span>
							</label>
						</div>
						<div class="bcs-smtp-field-row" style="margin-bottom:20px">
							<div class="bcs-smtp-field">
								<label class="bcs-smtp-field-label" for="bcs-smtp-report-emails"><?php esc_html_e( 'Recipients', 'bcs-smtp-manager' ); ?> <span style="color:var(--bcs-smtp-text-3);font-weight:400"><?php esc_html_e( '(comma-separated)', 'bcs-smtp-manager' ); ?></span></label>
								<input type="text" id="bcs-smtp-report-emails" class="bcs-smtp-input" value="<?php echo esc_attr( $report_emails ); ?>" placeholder="admin@example.com, manager@example.com">
							</div>
							<div class="bcs-smtp-field">
								<label class="bcs-smtp-field-label" for="bcs-smtp-report-frequency"><?php esc_html_e( 'Frequency', 'bcs-smtp-manager' ); ?></label>
								<select id="bcs-smtp-report-frequency" class="bcs-smtp-input">
									<option value="daily"   <?php selected( $report_frequency, 'daily' ); ?>><?php esc_html_e( 'Daily', 'bcs-smtp-manager' ); ?></option>
									<option value="weekly"  <?php selected( $report_frequency, 'weekly' ); ?>><?php esc_html_e( 'Weekly', 'bcs-smtp-manager' ); ?></option>
									<option value="monthly" <?php selected( $report_frequency, 'monthly' ); ?>><?php esc_html_e( 'Monthly', 'bcs-smtp-manager' ); ?></option>
								</select>
							</div>
						</div>
						<div style="display:flex;align-items:center;gap:12px;flex-wrap:wrap">
							<button type="button" id="bcs-smtp-save-report-schedule-btn" class="bcs-smtp-btn bcs-smtp-btn-primary">
								<span class="dashicons dashicons-saved"></span><?php esc_html_e( 'Save Schedule', 'bcs-smtp-manager' ); ?>
							</button>
							<button type="button" id="bcs-smtp-send-report-now-btn" class="bcs-smtp-btn bcs-smtp-btn-secondary">
								<span class="dashicons dashicons-email-alt"></span><?php esc_html_e( 'Send Report Now', 'bcs-smtp-manager' ); ?>
							</button>
						</div>
						<div id="bcs-smtp-report-schedule-msg" role="status" aria-live="polite" style="display:none;margin-top:12px"></div>
					</div>
				</div>

			</div>

			<!-- ═══════════════════════════════════════════════════════════════
			     PANEL: Send Test Email
			     ═══════════════════════════════════════════════════════════════ -->
			<div id="bcs-smtp-panel-test" class="bcs-smtp-tab-panel">
				<div class="bcs-smtp-grid">
					<div>
						<div class="bcs-smtp-card">
							<div class="bcs-smtp-card-header">
								<p class="bcs-smtp-card-title"><span class="dashicons dashicons-email"></span><?php esc_html_e( 'Send Test Email', 'bcs-smtp-manager' ); ?></p>
								<p class="bcs-smtp-card-desc"><?php esc_html_e( "Trigger a real email send via WordPress's", 'bcs-smtp-manager' ); ?> <code>wp_mail()</code>. <?php esc_html_e( 'This validates the full SMTP stack and logs the result.', 'bcs-smtp-manager' ); ?></p>
							</div>
							<div class="bcs-smtp-card-body">
								<div class="bcs-smtp-field">
									<label class="bcs-smtp-field-label" for="bcs-smtp-test-to"><?php esc_html_e( 'Recipient address', 'bcs-smtp-manager' ); ?></label>
									<input type="email" id="bcs-smtp-test-to" class="bcs-smtp-input" value="<?php echo esc_attr( get_option( 'admin_email' ) ); ?>" placeholder="recipient@example.com">
								</div>

								<div style="margin-top:16px;display:flex;align-items:center;gap:12px;flex-wrap:wrap">
									<button type="button" id="bcs-smtp-send-test-btn" class="bcs-smtp-btn bcs-smtp-btn-primary">
										<span class="dashicons dashicons-email-alt"></span><?php esc_html_e( 'Send Test Email', 'bcs-smtp-manager' ); ?>
									</button>
									<?php if ( $monitor_on ) : ?>
									<button type="button" id="bcs-smtp-check-now-btn" class="bcs-smtp-btn bcs-smtp-btn-secondary">
										<span class="dashicons dashicons-update"></span><?php esc_html_e( 'Run Health Check Now', 'bcs-smtp-manager' ); ?>
									</button>
									<?php endif; ?>
								</div>
								<div id="bcs-smtp-test-msg" role="status" aria-live="polite" style="display:none;margin-top:12px"></div>
							</div>
						</div>
					</div>

					<div>
						<div class="bcs-smtp-card">
							<div class="bcs-smtp-card-header">
								<p class="bcs-smtp-card-title"><span class="dashicons dashicons-info-outline"></span><?php esc_html_e( 'What this tests', 'bcs-smtp-manager' ); ?></p>
								<p class="bcs-smtp-card-desc"><?php esc_html_e( 'A real email is sent via', 'bcs-smtp-manager' ); ?> <code>wp_mail()</code> <?php esc_html_e( 'through your configured SMTP. The result is logged to the Email Log tab.', 'bcs-smtp-manager' ); ?></p>
							</div>
							<div class="bcs-smtp-card-body">
								<div class="bcs-smtp-alert bcs-smtp-alert-info" style="margin-bottom:0">
									<span class="dashicons dashicons-info-outline"></span>
									<div class="bcs-smtp-alert-content" style="font-size:11.5px">
										<strong><?php esc_html_e( 'Failure types detected:', 'bcs-smtp-manager' ); ?></strong>
										<ul style="margin:6px 0 0 14px;padding:0">
											<li><strong><?php esc_html_e( 'Authentication Failure', 'bcs-smtp-manager' ); ?></strong> — <?php esc_html_e( 'Bad credentials / OAuth token', 'bcs-smtp-manager' ); ?></li>
											<li><strong><?php esc_html_e( 'SMTP Rejection', 'bcs-smtp-manager' ); ?></strong> — <?php esc_html_e( 'Server rejects the message', 'bcs-smtp-manager' ); ?></li>
											<li><strong><?php esc_html_e( 'Plugin / System Failure', 'bcs-smtp-manager' ); ?></strong> — <?php esc_html_e( 'Timeout, DNS, PHP error', 'bcs-smtp-manager' ); ?></li>
										</ul>
									</div>
								</div>
							</div>
						</div>
					</div>
				</div>
			</div>

			<!-- ═══════════════════════════════════════════════════════════════
			     PANEL: Alerts
			     ═══════════════════════════════════════════════════════════════ -->
			<div id="bcs-smtp-panel-alerts" class="bcs-smtp-tab-panel">
				<div class="bcs-smtp-grid">
					<div>
						<!-- Section 1: Enable Automated Monitoring -->
						<div class="bcs-smtp-card">
						<div class="bcs-smtp-card-body">
							<div class="bcs-smtp-toggle-row" style="margin-bottom:0">
								<div class="bcs-smtp-toggle-row-info">
									<div class="bcs-smtp-toggle-row-label"><?php esc_html_e( 'Enable Automated Monitoring', 'bcs-smtp-manager' ); ?></div>
									<div class="bcs-smtp-toggle-row-desc"><?php esc_html_e( 'Tests SMTP connectivity on a schedule and alerts on failure', 'bcs-smtp-manager' ); ?></div>
								</div>
								<label class="bcs-smtp-toggle">
									<input type="checkbox" id="bcs-smtp-monitor-enabled" <?php checked( $monitor_on ); ?>>
									<span class="bcs-smtp-toggle-slider"></span>
								</label>
							</div>

							<div id="bcs-smtp-monitor-accordion" class="bcs-smtp-accordion <?php echo $monitor_on ? 'open' : ''; ?>" style="margin-top:12px">
								<button type="button" class="bcs-smtp-accordion-head">
									<div class="bcs-smtp-accordion-head-left">
										<div class="bcs-smtp-accordion-head-icon" style="background:rgba(99,102,241,.15);color:var(--bcs-smtp-indigo)">
											<span class="dashicons dashicons-clock"></span>
										</div>
										<div>
											<div class="bcs-smtp-accordion-head-title"><?php esc_html_e( 'Monitor Settings', 'bcs-smtp-manager' ); ?></div>
											<div class="bcs-smtp-accordion-head-desc"><?php esc_html_e( 'Check interval & failure threshold', 'bcs-smtp-manager' ); ?></div>
										</div>
									</div>
									<span class="dashicons dashicons-arrow-down-alt2 bcs-smtp-accordion-chevron"></span>
								</button>
								<div class="bcs-smtp-accordion-body">
									<div class="bcs-smtp-field">
										<label class="bcs-smtp-field-label" for="bcs-smtp-check-interval"><?php esc_html_e( 'Check every', 'bcs-smtp-manager' ); ?> <abbr title="<?php esc_attr_e( 'Minutes between automated SMTP tests', 'bcs-smtp-manager' ); ?>">N</abbr> <?php esc_html_e( 'minutes', 'bcs-smtp-manager' ); ?></label>
										<input type="number" id="bcs-smtp-check-interval" class="bcs-smtp-input" value="<?php echo esc_attr( $check_interval ); ?>" min="1" max="1440" style="max-width:100px">
										<small style="color:var(--bcs-smtp-text-3);font-size:11px;margin-top:4px;display:block"><?php esc_html_e( 'Default: 5 min. Changing this reschedules the cron event immediately.', 'bcs-smtp-manager' ); ?></small>
									</div>
									<div class="bcs-smtp-field">
										<label class="bcs-smtp-field-label" for="bcs-smtp-failure-threshold"><?php esc_html_e( 'Alert after', 'bcs-smtp-manager' ); ?> <abbr title="<?php esc_attr_e( 'Consecutive failures before alerting', 'bcs-smtp-manager' ); ?>">N</abbr> <?php esc_html_e( 'consecutive failures', 'bcs-smtp-manager' ); ?></label>
										<input type="number" id="bcs-smtp-failure-threshold" class="bcs-smtp-input" value="<?php echo esc_attr( $threshold ); ?>" min="1" max="10" style="max-width:100px">
									</div>
									<div class="bcs-smtp-field">
										<label class="bcs-smtp-field-label" for="bcs-smtp-max-alert-count"><?php esc_html_e( 'Stop after', 'bcs-smtp-manager' ); ?> <abbr title="<?php esc_attr_e( 'Maximum notifications per failure cycle. 0 = unlimited.', 'bcs-smtp-manager' ); ?>">N</abbr> <?php esc_html_e( 'notifications', 'bcs-smtp-manager' ); ?></label>
										<input type="number" id="bcs-smtp-max-alert-count" class="bcs-smtp-input" value="<?php echo esc_attr( (int) get_option( BCS_SMTP_OPT_MAX_ALERT_COUNT, 0 ) ); ?>" min="0" max="100" style="max-width:100px">
										<small style="color:var(--bcs-smtp-text-3);font-size:11px;margin-top:4px;display:block"><?php esc_html_e( '0 = unlimited — resets automatically when SMTP recovers', 'bcs-smtp-manager' ); ?></small>
									</div>
								</div>
							</div>

							<div style="margin-top:14px">
								<button type="button" id="bcs-smtp-save-monitor-btn" class="bcs-smtp-btn bcs-smtp-btn-primary">
									<span class="dashicons dashicons-saved"></span><?php esc_html_e( 'Save Monitor Settings', 'bcs-smtp-manager' ); ?>
								</button>
								<div id="bcs-smtp-monitor-msg" role="status" aria-live="polite" style="display:none;margin-top:10px"></div>
							</div>
						</div>
						</div>

						<!-- Section 2: Alert Channel -->
						<div class="bcs-smtp-card" style="margin-top:0">
						<div class="bcs-smtp-card-body">
							<div class="bcs-smtp-toggle-row" style="margin-bottom:0">
								<div class="bcs-smtp-toggle-row-info">
									<div class="bcs-smtp-toggle-row-label"><?php esc_html_e( 'Alert Channel', 'bcs-smtp-manager' ); ?></div>
									<div class="bcs-smtp-toggle-row-desc"><?php esc_html_e( 'Send failure alerts via an independent notification channel', 'bcs-smtp-manager' ); ?></div>
								</div>
								<label class="bcs-smtp-toggle">
									<input type="checkbox" id="bcs-smtp-alert-channel-enabled" <?php checked( $alert_enabled ); ?>>
									<span class="bcs-smtp-toggle-slider"></span>
								</label>
							</div>

							<div id="bcs-smtp-alert-channel-accordion" class="bcs-smtp-accordion <?php echo $alert_enabled ? 'open' : ''; ?>" style="margin-top:12px">
								<button type="button" class="bcs-smtp-accordion-head">
									<div class="bcs-smtp-accordion-head-left">
										<div class="bcs-smtp-accordion-head-icon" style="background:rgba(239,68,68,.12);color:var(--bcs-smtp-rose)">
											<span class="dashicons dashicons-megaphone"></span>
										</div>
										<div>
											<div class="bcs-smtp-accordion-head-title"><?php esc_html_e( 'Channel Settings', 'bcs-smtp-manager' ); ?></div>
											<div class="bcs-smtp-accordion-head-desc"><?php esc_html_e( 'Slack or Microsoft Teams webhook', 'bcs-smtp-manager' ); ?></div>
										</div>
									</div>
									<span class="dashicons dashicons-arrow-down-alt2 bcs-smtp-accordion-chevron"></span>
								</button>
								<div class="bcs-smtp-accordion-body">
									<div class="bcs-smtp-field">
										<label class="bcs-smtp-field-label"><?php esc_html_e( 'Alert delivery method', 'bcs-smtp-manager' ); ?></label>
										<div class="bcs-smtp-check-list" style="flex-direction:row;flex-wrap:wrap;gap:8px">
											<?php
											$channels = array(
												'slack'       => array( 'icon' => '💬', 'label' => __( 'Slack', 'bcs-smtp-manager' ) ),
												'teams'       => array( 'icon' => '🟦', 'label' => __( 'Teams', 'bcs-smtp-manager' ) ),
												'google_chat' => array( 'icon' => '🟢', 'label' => __( 'Google Chat', 'bcs-smtp-manager' ) ),
												'discord'     => array( 'icon' => '🟣', 'label' => __( 'Discord', 'bcs-smtp-manager' ) ),
												'custom'      => array( 'icon' => '🔗', 'label' => __( 'Custom Webhook', 'bcs-smtp-manager' ) ),
											);
											foreach ( $channels as $val => $ch ) : ?>
											<label class="bcs-smtp-check-item" style="flex-direction:row;align-items:center;gap:8px;padding:10px 16px;min-width:90px">
												<input type="radio" name="bcs_alert_channel" class="bcs-smtp-channel-radio" value="<?php echo esc_attr( $val ); ?>" <?php checked( $alert_channel, $val ); ?> style="width:20px;height:20px;flex-shrink:0">
												<span style="font-size:16px"><?php echo esc_html( $ch['icon'] ); ?></span>
												<div class="bcs-smtp-check-label-title"><?php echo esc_html( $ch['label'] ); ?></div>
											</label>
											<?php endforeach; ?>
										</div>
									</div>

									<div id="bcs-smtp-slack-webhook-row" class="bcs-smtp-field" style="display:none">
										<label class="bcs-smtp-field-label" for="bcs-smtp-slack-webhook-url"><?php esc_html_e( 'Incoming Webhook URL', 'bcs-smtp-manager' ); ?></label>
										<input type="url" id="bcs-smtp-slack-webhook-url" class="bcs-smtp-input"
											value="<?php echo esc_attr( get_option( BCS_SMTP_OPT_SLACK_WEBHOOK_URL, '' ) ); ?>"
											placeholder="https://hooks.slack.com/services/…">
										<small style="color:var(--bcs-smtp-text-3);font-size:11px;margin-top:4px;display:block">
											<em><?php esc_html_e( 'Apps → Incoming Webhooks', 'bcs-smtp-manager' ); ?></em> —
											<a href="https://api.slack.com/messaging/webhooks" target="_blank" rel="noopener"><?php esc_html_e( 'Setup guide ↗', 'bcs-smtp-manager' ); ?></a>
										</small>
									</div>
									<div id="bcs-smtp-teams-webhook-row" class="bcs-smtp-field" style="display:none">
										<label class="bcs-smtp-field-label" for="bcs-smtp-teams-webhook-url"><?php esc_html_e( 'Incoming Webhook URL', 'bcs-smtp-manager' ); ?></label>
										<input type="url" id="bcs-smtp-teams-webhook-url" class="bcs-smtp-input"
											value="<?php echo esc_attr( get_option( BCS_SMTP_OPT_TEAMS_WEBHOOK_URL, '' ) ); ?>"
											placeholder="https://outlook.office.com/webhook/…">
										<small style="color:var(--bcs-smtp-text-3);font-size:11px;margin-top:4px;display:block">
											<em><?php esc_html_e( 'Channel → Connectors → Incoming Webhook', 'bcs-smtp-manager' ); ?></em> —
											<a href="https://learn.microsoft.com/en-us/microsoftteams/platform/webhooks-and-connectors/how-to/add-incoming-webhook" target="_blank" rel="noopener"><?php esc_html_e( 'Setup guide ↗', 'bcs-smtp-manager' ); ?></a>
										</small>
									</div>
									<div id="bcs-smtp-google-chat-webhook-row" class="bcs-smtp-field" style="display:none">
										<label class="bcs-smtp-field-label" for="bcs-smtp-google-chat-webhook-url"><?php esc_html_e( 'Incoming Webhook URL', 'bcs-smtp-manager' ); ?></label>
										<input type="url" id="bcs-smtp-google-chat-webhook-url" class="bcs-smtp-input"
											value="<?php echo esc_attr( get_option( BCS_SMTP_OPT_GOOGLE_CHAT_WEBHOOK_URL, '' ) ); ?>"
											placeholder="https://chat.googleapis.com/v1/spaces/…/messages?key=…&token=…">
										<small style="color:var(--bcs-smtp-text-3);font-size:11px;margin-top:4px;display:block">
											<em><?php esc_html_e( 'Space → Apps & integrations → Webhooks', 'bcs-smtp-manager' ); ?></em> —
											<a href="https://developers.google.com/workspace/chat/quickstart/webhooks" target="_blank" rel="noopener"><?php esc_html_e( 'Setup guide ↗', 'bcs-smtp-manager' ); ?></a>
										</small>
									</div>
									<div id="bcs-smtp-discord-webhook-row" class="bcs-smtp-field" style="display:none">
										<label class="bcs-smtp-field-label" for="bcs-smtp-discord-webhook-url"><?php esc_html_e( 'Incoming Webhook URL', 'bcs-smtp-manager' ); ?></label>
										<input type="url" id="bcs-smtp-discord-webhook-url" class="bcs-smtp-input"
											value="<?php echo esc_attr( get_option( BCS_SMTP_OPT_DISCORD_WEBHOOK_URL, '' ) ); ?>"
											placeholder="https://discord.com/api/webhooks/…/…">
										<small style="color:var(--bcs-smtp-text-3);font-size:11px;margin-top:4px;display:block">
											<em><?php esc_html_e( 'Server Settings → Integrations → Webhooks', 'bcs-smtp-manager' ); ?></em> —
											<a href="https://support.discord.com/hc/en-us/articles/228383668-Intro-to-Webhooks" target="_blank" rel="noopener"><?php esc_html_e( 'Setup guide ↗', 'bcs-smtp-manager' ); ?></a>
										</small>
									</div>
									<div id="bcs-smtp-custom-webhook-row" class="bcs-smtp-field" style="display:none">
										<label class="bcs-smtp-field-label" for="bcs-smtp-custom-webhook-url"><?php esc_html_e( 'Webhook URL', 'bcs-smtp-manager' ); ?></label>
										<input type="url" id="bcs-smtp-custom-webhook-url" class="bcs-smtp-input"
											value="<?php echo esc_attr( get_option( BCS_SMTP_OPT_CUSTOM_WEBHOOK_URL, '' ) ); ?>"
											placeholder="https://example.com/your-webhook-endpoint">
										<small style="color:var(--bcs-smtp-text-3);font-size:11px;margin-top:4px;display:block">
											<?php esc_html_e( 'Sends a structured JSON payload (event, site, error details, failure count) — use this with Zapier, Make, n8n, or your own endpoint.', 'bcs-smtp-manager' ); ?>
										</small>
									</div>
								</div>
							</div>

							<div style="margin-top:14px;display:flex;gap:10px;flex-wrap:wrap;align-items:center">
								<button type="button" id="bcs-smtp-save-alerts-btn" class="bcs-smtp-btn bcs-smtp-btn-primary">
									<span class="dashicons dashicons-saved"></span><?php esc_html_e( 'Save Alert Settings', 'bcs-smtp-manager' ); ?>
								</button>
								<button type="button" id="bcs-smtp-test-alert-btn" class="bcs-smtp-btn bcs-smtp-btn-secondary">
									<span class="dashicons dashicons-megaphone"></span><?php esc_html_e( 'Send Test Alert', 'bcs-smtp-manager' ); ?>
								</button>
							</div>
							<div id="bcs-smtp-alerts-msg" role="status" aria-live="polite" style="display:none;margin-top:10px"></div>
						</div>
						</div>
					</div>

					<div>
						<div class="bcs-smtp-card">
							<div class="bcs-smtp-card-header">
								<p class="bcs-smtp-card-title"><span class="dashicons dashicons-info-outline"></span><?php esc_html_e( 'How monitoring works', 'bcs-smtp-manager' ); ?></p>
							</div>
							<div class="bcs-smtp-card-body">
								<div class="bcs-smtp-field-group" style="gap:14px">
									<div class="bcs-smtp-server-row" style="border-radius:var(--bcs-smtp-radius);padding:12px 14px">
										<span class="bcs-smtp-server-key" style="font-size:12px;font-weight:600;color:var(--bcs-smtp-indigo-h)">⏱ <?php esc_html_e( 'TCP-only test', 'bcs-smtp-manager' ); ?></span>
										<span class="bcs-smtp-server-val" style="font-size:12px;color:var(--bcs-smtp-text-2);font-family:var(--bcs-smtp-font);margin-top:4px"><?php esc_html_e( 'WP-Cron connects to your SMTP server via TCP — no email is sent on successful checks.', 'bcs-smtp-manager' ); ?></span>
									</div>
									<div class="bcs-smtp-server-row" style="border-radius:var(--bcs-smtp-radius);padding:12px 14px">
										<span class="bcs-smtp-server-key" style="font-size:12px;font-weight:600;color:var(--bcs-smtp-indigo-h)">🔔 <?php esc_html_e( 'Failure-only alerts', 'bcs-smtp-manager' ); ?></span>
										<span class="bcs-smtp-server-val" style="font-size:12px;color:var(--bcs-smtp-text-2);font-family:var(--bcs-smtp-font);margin-top:4px"><?php esc_html_e( 'Alerts only fire when consecutive failures hit your threshold. No noise on healthy checks.', 'bcs-smtp-manager' ); ?></span>
									</div>
									<div class="bcs-smtp-server-row" style="border-radius:var(--bcs-smtp-radius);padding:12px 14px">
										<span class="bcs-smtp-server-key" style="font-size:12px;font-weight:600;color:var(--bcs-smtp-indigo-h)">🔁 <?php esc_html_e( 'Auto-reset', 'bcs-smtp-manager' ); ?></span>
										<span class="bcs-smtp-server-val" style="font-size:12px;color:var(--bcs-smtp-text-2);font-family:var(--bcs-smtp-font);margin-top:4px"><?php esc_html_e( 'When delivery recovers, the failure counter resets automatically.', 'bcs-smtp-manager' ); ?></span>
									</div>
								</div>
								<div class="bcs-smtp-alert bcs-smtp-alert-info" style="margin-top:14px;margin-bottom:0">
									<span class="dashicons dashicons-info-outline"></span>
									<div class="bcs-smtp-alert-content" style="font-size:11.5px"><?php esc_html_e( 'WP-Cron fires on page load. For accurate intervals, point a real server', 'bcs-smtp-manager' ); ?> <code>crontab</code> <?php esc_html_e( 'at', 'bcs-smtp-manager' ); ?> <code>wp-cron.php</code>.</div>
								</div>
							</div>
						</div>
						<div class="bcs-smtp-card">
							<div class="bcs-smtp-card-header">
								<p class="bcs-smtp-card-title"><span class="dashicons dashicons-shield"></span><?php esc_html_e( 'Alert message includes', 'bcs-smtp-manager' ); ?></p>
							</div>
							<div class="bcs-smtp-card-body">
								<div class="bcs-smtp-check-list" style="gap:6px">
									<?php
									$fields = array(
										__( 'Date and time of failure', 'bcs-smtp-manager' ),
										__( 'Sending mailbox (from address)', 'bcs-smtp-manager' ),
										__( 'SMTP host & port', 'bcs-smtp-manager' ),
										__( 'SMTP plugin detected', 'bcs-smtp-manager' ),
										__( 'Raw error message', 'bcs-smtp-manager' ),
										__( 'Source IP address', 'bcs-smtp-manager' ),
										__( 'Failure classification', 'bcs-smtp-manager' ),
										__( 'Consecutive failure count', 'bcs-smtp-manager' ),
										__( 'External provider status note', 'bcs-smtp-manager' ),
									);
									foreach ( $fields as $f ) : ?>
									<div style="display:flex;align-items:center;gap:8px;font-size:12px;color:var(--bcs-smtp-text-2);padding:4px 0">
										<span style="color:var(--bcs-smtp-emerald);font-size:14px">✓</span><?php echo wp_kses_post( $f ); ?>
									</div>
									<?php endforeach; ?>
								</div>
							</div>
						</div>
					</div>
				</div>
			</div>

			<!-- ═══════════════════════════════════════════════════════════════
			     PANEL: Config
			     ═══════════════════════════════════════════════════════════════ -->
			<div id="bcs-smtp-panel-config" class="bcs-smtp-tab-panel">
				<div class="bcs-smtp-grid">
					<div>
						<div class="bcs-smtp-card">
							<div class="bcs-smtp-card-header">
								<p class="bcs-smtp-card-title"><span class="dashicons dashicons-admin-generic"></span><?php esc_html_e( 'Detected SMTP Configuration', 'bcs-smtp-manager' ); ?></p>
								<p class="bcs-smtp-card-desc"><?php esc_html_e( 'Auto-detected from your active SMTP configuration. Credentials are never stored by this plugin beyond what you enter in Settings.', 'bcs-smtp-manager' ); ?></p>
							</div>
							<div class="bcs-smtp-card-body">
								<div class="bcs-smtp-server-grid">
									<div class="bcs-smtp-server-row">
										<span class="bcs-smtp-server-key"><?php esc_html_e( 'Plugin', 'bcs-smtp-manager' ); ?></span>
										<span class="bcs-smtp-server-val"><?php echo esc_html( $info['plugin'] ); ?></span>
									</div>
									<div class="bcs-smtp-server-row">
										<span class="bcs-smtp-server-key"><?php esc_html_e( 'Version', 'bcs-smtp-manager' ); ?></span>
										<span class="bcs-smtp-server-val"><?php echo esc_html( $info['version'] ); ?></span>
									</div>
									<div class="bcs-smtp-server-row">
										<span class="bcs-smtp-server-key"><?php esc_html_e( 'SMTP Host', 'bcs-smtp-manager' ); ?></span>
										<span class="bcs-smtp-server-val bcs-smtp-mono"><?php echo esc_html( $info['host'] ?: '—' ); ?></span>
									</div>
									<div class="bcs-smtp-server-row">
										<span class="bcs-smtp-server-key"><?php esc_html_e( 'Port', 'bcs-smtp-manager' ); ?></span>
										<span class="bcs-smtp-server-val bcs-smtp-mono"><?php echo esc_html( $info['port'] ?: '—' ); ?></span>
									</div>
									<div class="bcs-smtp-server-row">
										<span class="bcs-smtp-server-key"><?php esc_html_e( 'Encryption', 'bcs-smtp-manager' ); ?></span>
										<span class="bcs-smtp-server-val"><?php echo esc_html( strtoupper( $info['encryption'] ?: '—' ) ); ?></span>
									</div>
									<div class="bcs-smtp-server-row">
										<span class="bcs-smtp-server-key"><?php esc_html_e( 'From mailbox', 'bcs-smtp-manager' ); ?></span>
										<span class="bcs-smtp-server-val bcs-smtp-mono" style="font-size:11px;word-break:break-all"><?php echo esc_html( $info['mailbox'] ); ?></span>
									</div>
									<div class="bcs-smtp-server-row">
										<span class="bcs-smtp-server-key"><?php esc_html_e( 'Auth method', 'bcs-smtp-manager' ); ?></span>
										<span class="bcs-smtp-server-val"><?php echo esc_html( $info['auth_type'] ); ?></span>
									</div>
									<div class="bcs-smtp-server-row">
										<span class="bcs-smtp-server-key"><?php esc_html_e( 'WordPress TZ', 'bcs-smtp-manager' ); ?></span>
										<span class="bcs-smtp-server-val"><?php echo esc_html( wp_timezone_string() ); ?></span>
									</div>
								</div>
							</div>
						</div>
					</div>

					<div>
						<div class="bcs-smtp-card">
							<div class="bcs-smtp-card-header">
								<p class="bcs-smtp-card-title"><span class="dashicons dashicons-shield"></span><?php esc_html_e( 'What is tracked', 'bcs-smtp-manager' ); ?></p>
							</div>
							<div class="bcs-smtp-card-body">
								<div class="bcs-smtp-field-group" style="gap:6px">
									<?php
									$tracked = array(
										sprintf(
											/* translators: %s: wp_mail() function name wrapped in <code> tags. */
											__( 'All %s sends (subject, from, to, status)', 'bcs-smtp-manager' ),
											'<code>wp_mail()</code>'
										),
										__( 'SMTP plugin detected', 'bcs-smtp-manager' ),
										__( 'SMTP hostname & port', 'bcs-smtp-manager' ),
										__( 'Encryption method (TLS / SSL)', 'bcs-smtp-manager' ),
										__( 'From mailbox (sender address)', 'bcs-smtp-manager' ),
										__( 'Authentication type', 'bcs-smtp-manager' ),
									);
									foreach ( $tracked as $t ) : ?>
									<div style="display:flex;align-items:center;gap:8px;font-size:12px;color:var(--bcs-smtp-text-2);padding:4px 0">
										<span style="color:var(--bcs-smtp-indigo-h)">◈</span><?php echo wp_kses_post( $t ); ?>
									</div>
									<?php endforeach; ?>
								</div>
								<div class="bcs-smtp-alert bcs-smtp-alert-warning" style="margin-top:14px;margin-bottom:0">
									<span class="dashicons dashicons-warning"></span>
									<div class="bcs-smtp-alert-content" style="font-size:11.5px"><?php esc_html_e( 'Email body content is', 'bcs-smtp-manager' ); ?> <strong><?php esc_html_e( 'never', 'bcs-smtp-manager' ); ?></strong> <?php esc_html_e( 'stored by default — only metadata. The optional Resend feature below is the sole exception.', 'bcs-smtp-manager' ); ?></div>
								</div>
							</div>
						</div>

						<div class="bcs-smtp-card">
							<div class="bcs-smtp-card-header">
								<p class="bcs-smtp-card-title"><span class="dashicons dashicons-controls-repeat"></span><?php esc_html_e( 'Failed Email Resend', 'bcs-smtp-manager' ); ?></p>
								<p class="bcs-smtp-card-desc"><?php esc_html_e( 'When enabled, the content of an email is stored only if it fails to send, so you can resend it from the Email Log. Off by default.', 'bcs-smtp-manager' ); ?></p>
							</div>
							<div class="bcs-smtp-card-body">
								<div class="bcs-smtp-toggle-row" style="margin-bottom:14px">
									<div class="bcs-smtp-toggle-row-info">
										<div class="bcs-smtp-toggle-row-label"><?php esc_html_e( 'Store failed email content', 'bcs-smtp-manager' ); ?></div>
										<div class="bcs-smtp-toggle-row-desc"><?php esc_html_e( 'Required for the Resend button to work — has no effect on emails that send successfully', 'bcs-smtp-manager' ); ?></div>
									</div>
									<label class="bcs-smtp-toggle">
										<input type="checkbox" id="bcs-smtp-store-failed-body" <?php checked( $store_failed_body ); ?>>
										<span class="bcs-smtp-toggle-slider"></span>
									</label>
								</div>
								<div class="bcs-smtp-field">
									<label class="bcs-smtp-field-label" for="bcs-smtp-failed-body-retention"><?php esc_html_e( 'Retention (days)', 'bcs-smtp-manager' ); ?></label>
									<input type="number" id="bcs-smtp-failed-body-retention" class="bcs-smtp-input" style="max-width:120px" value="<?php echo esc_attr( $failed_body_retention ); ?>" min="1" max="30">
									<small style="color:var(--bcs-smtp-text-3);font-size:11px;margin-top:4px;display:block"><?php esc_html_e( 'Stored content is auto-purged after this many days, independent of the overall log retention setting.', 'bcs-smtp-manager' ); ?></small>
								</div>
								<div style="margin-top:14px">
									<button type="button" id="bcs-smtp-save-resend-btn" class="bcs-smtp-btn bcs-smtp-btn-primary bcs-smtp-btn-sm">
										<span class="dashicons dashicons-saved"></span><?php esc_html_e( 'Save', 'bcs-smtp-manager' ); ?>
									</button>
									<div id="bcs-smtp-resend-settings-msg" role="status" aria-live="polite" style="display:none;margin-top:10px;width:100%"></div>
								</div>
							</div>
						</div>

						<div class="bcs-smtp-card">
							<div class="bcs-smtp-card-header">
								<p class="bcs-smtp-card-title"><span class="dashicons dashicons-admin-links"></span><?php esc_html_e( 'Quick links', 'bcs-smtp-manager' ); ?></p>
							</div>
							<div class="bcs-smtp-card-body">
								<div class="bcs-smtp-field-group">
									<a href="https://admin.microsoft.com/" target="_blank" rel="noopener" class="bcs-smtp-btn bcs-smtp-btn-secondary bcs-smtp-btn-sm bcs-smtp-btn-full">
										<span class="dashicons dashicons-external"></span> <?php esc_html_e( 'Microsoft 365 Admin', 'bcs-smtp-manager' ); ?>
									</a>
									<a href="https://status.office365.com/" target="_blank" rel="noopener" class="bcs-smtp-btn bcs-smtp-btn-secondary bcs-smtp-btn-sm bcs-smtp-btn-full">
										<span class="dashicons dashicons-external"></span> <?php esc_html_e( 'Microsoft 365 Status', 'bcs-smtp-manager' ); ?>
									</a>
									<a href="https://api.slack.com/messaging/webhooks" target="_blank" rel="noopener" class="bcs-smtp-btn bcs-smtp-btn-secondary bcs-smtp-btn-sm bcs-smtp-btn-full">
										<span class="dashicons dashicons-external"></span> <?php esc_html_e( 'Slack Webhook Guide', 'bcs-smtp-manager' ); ?>
									</a>
									<a href="https://learn.microsoft.com/en-us/microsoftteams/platform/webhooks-and-connectors/how-to/add-incoming-webhook" target="_blank" rel="noopener" class="bcs-smtp-btn bcs-smtp-btn-secondary bcs-smtp-btn-sm bcs-smtp-btn-full">
										<span class="dashicons dashicons-external"></span> <?php esc_html_e( 'Teams Webhook Guide', 'bcs-smtp-manager' ); ?>
									</a>
								</div>
							</div>
						</div>
					</div>
				</div>
			</div>

		</div><!-- /.bcs-smtp-wrap -->
		<?php
	}
}
