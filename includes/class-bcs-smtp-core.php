<?php
/**
 * Core plugin class — wires all dependencies together.
 *
 * @package BCS_SMTP_Manager
 * @since   1.0
 */

if ( ! defined( 'ABSPATH' ) ) { exit; }

class BCS_SMTP_Core {

	/** @var BCS_SMTP_Admin */
	protected $admin;

	/** @var BCS_SMTP_Mailer */
	protected $mailer;

	/** @var BCS_SMTP_Monitor */
	protected $monitor;

	/** @var BCS_SMTP_DB */
	protected $db;

	public function __construct() {
		$this->load_dependencies();
		$this->define_mailer_hooks();
		$this->define_admin_hooks();
		$this->define_monitor_hooks();
	}

	private function load_dependencies() {
		$this->db      = new BCS_SMTP_DB();
		$this->mailer  = new BCS_SMTP_Mailer( $this->db );
		$this->monitor = new BCS_SMTP_Monitor( $this->db, $this->mailer );
		$this->admin   = new BCS_SMTP_Admin( $this->db, $this->mailer, $this->monitor );
	}

	private function define_mailer_hooks() {
		$this->mailer->init_hooks();
	}

	private function define_admin_hooks() {
		add_action( 'admin_menu',            array( $this->admin, 'add_admin_menu' ) );
		add_action( 'admin_enqueue_scripts', array( $this->admin, 'enqueue_admin_assets' ) );
		add_action( 'wp_dashboard_setup',    array( $this->admin, 'add_dashboard_widget' ) );

		add_filter( 'cron_schedules', array( $this->monitor, 'register_cron_schedule' ) );

		// CSV export via admin_init (direct download, not AJAX).
		add_action( 'admin_init', array( $this->admin, 'handle_export_csv' ) );

		// AJAX handlers
		add_action( 'wp_ajax_bcs_smtp_save_settings',      array( $this->admin, 'ajax_save_smtp_settings' ) );
		add_action( 'wp_ajax_bcs_smtp_send_test',          array( $this->admin, 'ajax_send_test' ) );
		add_action( 'wp_ajax_bcs_smtp_check_now',          array( $this->admin, 'ajax_check_now' ) );
		add_action( 'wp_ajax_bcs_smtp_save_monitor',       array( $this->admin, 'ajax_save_monitor' ) );
		add_action( 'wp_ajax_bcs_smtp_save_alerts',        array( $this->admin, 'ajax_save_alerts' ) );
		add_action( 'wp_ajax_bcs_smtp_send_test_alert',    array( $this->admin, 'ajax_send_test_alert' ) );
		add_action( 'wp_ajax_bcs_smtp_get_email_log',      array( $this->admin, 'ajax_get_email_log' ) );
		add_action( 'wp_ajax_bcs_smtp_get_email_report',   array( $this->admin, 'ajax_get_email_report' ) );
		add_action( 'wp_ajax_bcs_smtp_save_report_schedule', array( $this->admin, 'ajax_save_report_schedule' ) );
		add_action( 'wp_ajax_bcs_smtp_send_report_now',    array( $this->admin, 'ajax_send_report_now' ) );
		add_action( 'wp_ajax_bcs_smtp_save_log_prune',     array( $this->admin, 'ajax_save_log_prune' ) );
		add_action( 'wp_ajax_bcs_smtp_resend_email',       array( $this->admin, 'ajax_resend_email' ) );
		add_action( 'wp_ajax_bcs_smtp_save_resend_settings', array( $this->admin, 'ajax_save_resend_settings' ) );
	}

	private function define_monitor_hooks() {
		add_action( 'bcs_smtp_health_check', array( $this->monitor, 'run_health_check' ) );
		add_action( 'bcs_smtp_send_report',  array( $this->admin,   'send_scheduled_report' ) );
		add_action( 'bcs_smtp_prune_log',    array( $this->admin,   'run_log_pruning' ) );
	}

	public function run() {
		$this->db->maybe_create_tables();
		$this->monitor->maybe_schedule_event();

		// Schedule daily log pruning cron (runs even when mode is 'disabled' — no-op in that case).
		if ( ! wp_next_scheduled( 'bcs_smtp_prune_log' ) ) {
			wp_schedule_event( time() + DAY_IN_SECONDS, 'daily', 'bcs_smtp_prune_log' );
		}
	}
}
