<?php
/**
 * Plugin Name: ByteCoreStack - SMTP & Health Monitor
 * Plugin URI: https://bytecorestack.com/plugins/smtp-manager/
 * Description: Send WordPress email through any authenticated SMTP server, log every message, and get an alert on Slack, Microsoft Teams, Google Chat, or Discord the moment delivery fails.
 * Version: 1.2.1
 * Author: ByteCore Stack
 * Author URI: https://bytecorestack.com/
 * License: GPL v2 or later
 * License URI: https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain: bcs-smtp-manager
 * Domain Path: /languages
 * Requires at least: 5.3
 * Requires PHP: 7.2
 */

// Prevent direct access to this file
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

// Define plugin constants
define( 'BCS_SMTP_VERSION',         '1.2.1' );
define( 'BCS_SMTP_PLUGIN_DIR',      plugin_dir_path( __FILE__ ) );
define( 'BCS_SMTP_PLUGIN_URL',      plugin_dir_url( __FILE__ ) );
define( 'BCS_SMTP_PLUGIN_BASENAME', plugin_basename( __FILE__ ) );

// Monitor/alert option names — defined once so the read side and write side can
// never drift apart (a literal-string mismatch caused the monitor toggle to silently
// no-op in 1.1.0; see class-bcs-smtp-monitor.php).
define( 'BCS_SMTP_OPT_MONITOR_ENABLED',       'bcs_monitor_enabled' );
define( 'BCS_SMTP_OPT_CHECK_INTERVAL',        'bcs_check_interval' );
define( 'BCS_SMTP_OPT_FAILURE_THRESHOLD',     'bcs_failure_threshold' );
define( 'BCS_SMTP_OPT_CONSECUTIVE_FAILURES',  'bcs_consecutive_failures' );
define( 'BCS_SMTP_OPT_LAST_CHECK',            'bcs_last_check' );
define( 'BCS_SMTP_OPT_LAST_CHECK_SUCCESS',    'bcs_last_check_success' );
define( 'BCS_SMTP_OPT_ALERT_CHANNEL_ENABLED', 'bcs_alert_channel_enabled' );
define( 'BCS_SMTP_OPT_ALERT_CHANNEL',         'bcs_alert_channel' );
define( 'BCS_SMTP_OPT_SLACK_WEBHOOK_URL',     'bcs_slack_webhook_url' );
define( 'BCS_SMTP_OPT_TEAMS_WEBHOOK_URL',     'bcs_teams_webhook_url' );
define( 'BCS_SMTP_OPT_GOOGLE_CHAT_WEBHOOK_URL', 'bcs_google_chat_webhook_url' );
define( 'BCS_SMTP_OPT_DISCORD_WEBHOOK_URL',     'bcs_discord_webhook_url' );
define( 'BCS_SMTP_OPT_CUSTOM_WEBHOOK_URL',      'bcs_custom_webhook_url' );
define( 'BCS_SMTP_OPT_MAX_ALERT_COUNT',       'bcs_max_alert_count' );
define( 'BCS_SMTP_OPT_ALERT_SENT_COUNT',      'bcs_alert_sent_count' );

// Resend feature — failed-email body storage is opt-in and retained only briefly.
define( 'BCS_SMTP_OPT_STORE_FAILED_BODY',           'bcs_store_failed_body' );
define( 'BCS_SMTP_OPT_FAILED_BODY_RETENTION_DAYS',  'bcs_failed_body_retention_days' );

// Load required files
require_once BCS_SMTP_PLUGIN_DIR . 'includes/class-bcs-smtp-db.php';
require_once BCS_SMTP_PLUGIN_DIR . 'includes/class-bcs-smtp-email-template.php';
require_once BCS_SMTP_PLUGIN_DIR . 'includes/class-bcs-smtp-mailer.php';
require_once BCS_SMTP_PLUGIN_DIR . 'includes/class-bcs-smtp-monitor.php';
require_once BCS_SMTP_PLUGIN_DIR . 'includes/class-bcs-smtp-core.php';
require_once BCS_SMTP_PLUGIN_DIR . 'admin/class-bcs-smtp-admin.php';

if ( defined( 'WP_CLI' ) && WP_CLI ) {
	require_once BCS_SMTP_PLUGIN_DIR . 'includes/class-bcs-smtp-wp-cli.php';
	WP_CLI::add_command( 'bcs-smtp', 'BCS_SMTP_WP_CLI_Command' );
}

// Settings link on the Plugins page.
if ( ! function_exists( 'bcs_smtp_plugin_action_links' ) ) {
	function bcs_smtp_plugin_action_links( $links ) {
		$settings = '<a href="' . esc_url( admin_url( 'options-general.php?page=bcs-smtp-manager' ) ) . '">' . __( 'Settings', 'bcs-smtp-manager' ) . '</a>';
		array_unshift( $links, $settings );
		return $links;
	}
	add_filter( 'plugin_action_links_' . BCS_SMTP_PLUGIN_BASENAME, 'bcs_smtp_plugin_action_links' );
}

if ( ! function_exists( 'bcs_smtp_init' ) ) {
	/**
	 * Initialize the plugin.
	 */
	function bcs_smtp_init() {
		$plugin = new BCS_SMTP_Core();
		$plugin->run();
	}
	add_action( 'plugins_loaded', 'bcs_smtp_init' );
}

if ( ! function_exists( 'bcs_smtp_activate' ) ) {
	/**
	 * Activation hook — creates tables and sets default options.
	 *
	 * @since 1.0
	 */
	function bcs_smtp_activate() {
		$db = new BCS_SMTP_DB();
		$db->create_tables();

		// SMTP connection settings
		add_option( 'bcs_smtp_enabled',           false );
		add_option( 'bcs_from_email',             get_option( 'admin_email' ) );
		add_option( 'bcs_from_name',              get_option( 'blogname' ) );
		add_option( 'bcs_smtp_host',              '' );
		add_option( 'bcs_smtp_encryption',        'tls' );
		add_option( 'bcs_smtp_port',              587 );
		add_option( 'bcs_auto_tls',               true );
		add_option( 'bcs_smtp_auth',              true );
		add_option( 'bcs_smtp_username',          '' );
		add_option( 'bcs_smtp_password',          '' );

		// Monitoring settings
		add_option( BCS_SMTP_OPT_MONITOR_ENABLED,      false );
		add_option( BCS_SMTP_OPT_CHECK_INTERVAL,       5 );
		add_option( BCS_SMTP_OPT_FAILURE_THRESHOLD,    2 );
		add_option( BCS_SMTP_OPT_CONSECUTIVE_FAILURES, 0 );
		add_option( BCS_SMTP_OPT_LAST_CHECK,           0 );
		add_option( BCS_SMTP_OPT_LAST_CHECK_SUCCESS,   null );

		// Alert channel settings
		add_option( BCS_SMTP_OPT_ALERT_CHANNEL_ENABLED, false );
		add_option( BCS_SMTP_OPT_ALERT_CHANNEL,         'none' );
		add_option( 'bcs_alert_webhook_url',            '' );
		add_option( BCS_SMTP_OPT_SLACK_WEBHOOK_URL,        '' );
		add_option( BCS_SMTP_OPT_TEAMS_WEBHOOK_URL,        '' );
		add_option( BCS_SMTP_OPT_GOOGLE_CHAT_WEBHOOK_URL,  '' );
		add_option( BCS_SMTP_OPT_DISCORD_WEBHOOK_URL,      '' );
		add_option( BCS_SMTP_OPT_CUSTOM_WEBHOOK_URL,       '' );
		add_option( BCS_SMTP_OPT_MAX_ALERT_COUNT,       0 );
		add_option( BCS_SMTP_OPT_ALERT_SENT_COUNT,      0 );

		// Migrate old single webhook URL to per-channel options.
		$old_url = get_option( 'bcs_alert_webhook_url', '' );
		$channel = get_option( 'bcs_alert_channel', 'none' );
		if ( ! empty( $old_url ) ) {
			if ( 'slack' === $channel && ! get_option( 'bcs_slack_webhook_url' ) ) {
				update_option( 'bcs_slack_webhook_url', $old_url );
			} elseif ( 'teams' === $channel && ! get_option( 'bcs_teams_webhook_url' ) ) {
				update_option( 'bcs_teams_webhook_url', $old_url );
			}
		}

		// Scheduled report settings
		add_option( 'bcs_report_schedule_enabled',    false );
		add_option( 'bcs_report_emails',              '' );
		add_option( 'bcs_report_frequency',           'weekly' );

		add_option( 'bcs_smtp_snapshot',              array() );

		// Log retention / auto-prune settings
		add_option( 'bcs_log_prune_mode',  'disabled' );
		add_option( 'bcs_log_prune_value', 30 );

		// Resend feature — opt-in, off by default.
		add_option( BCS_SMTP_OPT_STORE_FAILED_BODY,          false );
		add_option( BCS_SMTP_OPT_FAILED_BODY_RETENTION_DAYS, 7 );

		flush_rewrite_rules();
	}
	register_activation_hook( __FILE__, 'bcs_smtp_activate' );
}

if ( ! function_exists( 'bcs_smtp_deactivate' ) ) {
	/**
	 * Deactivation hook.
	 */
	function bcs_smtp_deactivate() {
		$timestamp = wp_next_scheduled( 'bcs_smtp_health_check' );
		if ( $timestamp ) {
			wp_unschedule_event( $timestamp, 'bcs_smtp_health_check' );
		}
		flush_rewrite_rules();
	}
	register_deactivation_hook( __FILE__, 'bcs_smtp_deactivate' );
}

// One-time migration: copy old single webhook URL into per-channel options if not yet done.
if ( ! function_exists( 'bcs_smtp_migrate_webhook_options' ) ) {
	function bcs_smtp_migrate_webhook_options() {
		if ( get_option( 'bcs_smtp_migrated_v2' ) ) {
			return;
		}
		$bcs_smtp_old_url = get_option( 'bcs_alert_webhook_url', '' );
		$bcs_smtp_channel = get_option( 'bcs_alert_channel', 'none' );
		if ( ! empty( $bcs_smtp_old_url ) ) {
			if ( 'slack' === $bcs_smtp_channel ) {
				update_option( 'bcs_slack_webhook_url', $bcs_smtp_old_url );
			} elseif ( 'teams' === $bcs_smtp_channel ) {
				update_option( 'bcs_teams_webhook_url', $bcs_smtp_old_url );
			}
		}
		if ( false === get_option( 'bcs_max_alert_count', false ) ) {
			add_option( 'bcs_max_alert_count', 0 );
		}
		if ( false === get_option( 'bcs_alert_sent_count', false ) ) {
			add_option( 'bcs_alert_sent_count', 0 );
		}
		update_option( 'bcs_smtp_migrated_v2', true );

		// Resend feature defaults for sites that installed before 1.2 (add_option is a no-op if already set).
		add_option( BCS_SMTP_OPT_STORE_FAILED_BODY,          false );
		add_option( BCS_SMTP_OPT_FAILED_BODY_RETENTION_DAYS, 7 );
	}
	add_action( 'plugins_loaded', 'bcs_smtp_migrate_webhook_options' );
}
