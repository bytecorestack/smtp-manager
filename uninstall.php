<?php
/**
 * Fired when the plugin is uninstalled — removes all data.
 *
 * @package BCS_SMTP_Manager
 */

if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}

// Unschedule cron
$bcs_smtp_timestamp = wp_next_scheduled( 'bcs_smtp_health_check' );
if ( $bcs_smtp_timestamp ) {
	wp_unschedule_event( $bcs_smtp_timestamp, 'bcs_smtp_health_check' );
}

// Drop custom tables
global $wpdb;
// phpcs:disable WordPress.DB.PreparedSQL.NotPrepared,WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.DirectDatabaseQuery.SchemaChange,PluginCheck.Security.DirectDB.UnescapedDBParameter -- uninstall routine; table names are hardcoded plugin prefixes, not user input.
$bcs_smtp_tables = array(
	$wpdb->prefix . 'bcs_smtp_email_log',
	$wpdb->prefix . 'bch_smtp_email_log',
	$wpdb->prefix . 'bptsm_incidents',
);
foreach ( $bcs_smtp_tables as $bcs_smtp_table ) {
	$wpdb->query( "DROP TABLE IF EXISTS {$bcs_smtp_table}" );
}
// phpcs:enable

// Delete all options
$bcs_smtp_options = array(
	'bcs_smtp_enabled',
	'bcs_from_email',
	'bcs_from_name',
	'bcs_smtp_host',
	'bcs_smtp_port',
	'bcs_smtp_encryption',
	'bcs_auto_tls',
	'bcs_smtp_auth',
	'bcs_smtp_username',
	'bcs_smtp_password',
	'bcs_monitor_enabled',
	'bcs_check_interval',
	'bcs_failure_threshold',
	'bcs_consecutive_failures',
	'bcs_last_check',
	'bcs_last_check_success',
	'bcs_alert_channel_enabled',
	'bcs_alert_channel',
	'bcs_alert_webhook_url',
	'bcs_slack_webhook_url',
	'bcs_teams_webhook_url',
	'bcs_google_chat_webhook_url',
	'bcs_discord_webhook_url',
	'bcs_custom_webhook_url',
	'bcs_max_alert_count',
	'bcs_alert_sent_count',
	'bcs_report_schedule_enabled',
	'bcs_report_emails',
	'bcs_report_frequency',
	'bcs_log_prune_mode',
	'bcs_log_prune_value',
	'bcs_smtp_migrated_v2',
	'bcs_db_version',
	'bcs_store_failed_body',
	'bcs_failed_body_retention_days',
);
foreach ( $bcs_smtp_options as $bcs_smtp_option ) {
	delete_option( $bcs_smtp_option );
}
