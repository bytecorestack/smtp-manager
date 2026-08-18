<?php
/**
 * WP-CLI commands for ByteCoreStack - SMTP & Health Monitor.
 *
 * @package BCS_SMTP_Manager
 * @since   1.2
 */

if ( ! defined( 'ABSPATH' ) ) { exit; }

/**
 * Manage ByteCoreStack SMTP email sending, resending, and the email log.
 */
class BCS_SMTP_WP_CLI_Command {

	/**
	 * Send a test email through the configured SMTP connection.
	 *
	 * ## OPTIONS
	 *
	 * <email>
	 * : Recipient email address.
	 *
	 * ## EXAMPLES
	 *
	 *     wp bcs-smtp test you@example.com
	 *
	 * @when after_wp_load
	 */
	public function test( $args ) {
		$to = isset( $args[0] ) ? $args[0] : '';
		if ( ! is_email( $to ) ) {
			WP_CLI::error( 'Please provide a valid recipient email address.' );
			return;
		}

		// Note: no init_hooks() here — the plugin's normal plugins_loaded bootstrap has already
		// registered the real mailer's wp_mail/phpmailer_init/wp_mail_failed hooks, which is what
		// actually logs this send. Calling init_hooks() again on a second instance would register
		// a duplicate set of hooks and log two rows per send (see resend() below for the same note).
		$mailer = new BCS_SMTP_Mailer();
		$result = $mailer->send_test_email( $to );

		if ( $result['success'] ) {
			WP_CLI::success( "Test email sent to {$to} via {$result['smtp_host']}:{$result['smtp_port']}." );
		} else {
			WP_CLI::error( $result['error_msg'] );
		}
	}

	/**
	 * Resend a previously logged, failed email using its stored content.
	 *
	 * Requires "Store failed email content" to have been enabled (Config tab)
	 * at the time the original email failed — otherwise no content was stored.
	 *
	 * ## OPTIONS
	 *
	 * <log_id>
	 * : The email log entry ID to resend (see `wp bcs-smtp log list`).
	 *
	 * ## EXAMPLES
	 *
	 *     wp bcs-smtp resend 482
	 *
	 * @when after_wp_load
	 */
	public function resend( $args ) {
		$log_id = isset( $args[0] ) ? absint( $args[0] ) : 0;
		if ( ! $log_id ) {
			WP_CLI::error( 'Please provide a log entry ID.' );
			return;
		}

		// No init_hooks() here either — see the note in test() above. resend_stored_email()
		// only needs $db directly (to read/update the log row); the actual send is logged
		// by the already-registered global mailer instance's hooks, same as any other wp_mail() call.
		$db     = new BCS_SMTP_DB();
		$mailer = new BCS_SMTP_Mailer( $db );
		$result = $mailer->resend_stored_email( $log_id );

		if ( $result['success'] ) {
			WP_CLI::success( $result['message'] );
		} else {
			WP_CLI::error( $result['message'] );
		}
	}

	/**
	 * List recent email log entries.
	 *
	 * ## OPTIONS
	 *
	 * [--status=<status>]
	 * : Filter by delivery status.
	 * ---
	 * default: all
	 * options:
	 *   - all
	 *   - success
	 *   - failed
	 *   - unconfirmed
	 * ---
	 *
	 * [--days=<days>]
	 * : Only show entries from the last N days. Use 0 for all time.
	 * ---
	 * default: 30
	 * ---
	 *
	 * [--per-page=<n>]
	 * : Maximum number of rows to show.
	 * ---
	 * default: 20
	 * ---
	 *
	 * [--format=<format>]
	 * : Render output in a particular format.
	 * ---
	 * default: table
	 * options:
	 *   - table
	 *   - csv
	 *   - json
	 *   - yaml
	 *   - count
	 * ---
	 *
	 * ## EXAMPLES
	 *
	 *     wp bcs-smtp log list
	 *     wp bcs-smtp log list --status=failed --days=7
	 *
	 * @when after_wp_load
	 */
	public function log( $args, $assoc_args ) {
		$sub = isset( $args[0] ) ? $args[0] : 'list';
		if ( 'list' !== $sub ) {
			WP_CLI::error( 'Unknown subcommand. Try: wp bcs-smtp log list' );
			return;
		}

		$status   = isset( $assoc_args['status'] ) ? $assoc_args['status'] : 'all';
		$days     = isset( $assoc_args['days'] ) ? absint( $assoc_args['days'] ) : 30;
		$per_page = isset( $assoc_args['per-page'] ) ? absint( $assoc_args['per-page'] ) : 20;

		// BCS_SMTP_DB::get_email_log() only understands a fixed set of date_range keywords
		// (not arbitrary day counts) — map the requested day count to the closest supported bucket.
		$date_range = 'all';
		if ( $days > 0 ) {
			$buckets = array( 1 => 'today', 7 => '7days', 30 => '30days', 90 => '3months', 180 => '6months', 365 => 'year' );
			foreach ( $buckets as $bucket_days => $bucket_key ) {
				if ( $days <= $bucket_days ) {
					$date_range = $bucket_key;
					break;
				}
			}
		}

		$db     = new BCS_SMTP_DB();
		$result = $db->get_email_log( array(
			'status'     => $status,
			'date_range' => $date_range,
			'page'       => 1,
			'per_page'   => $per_page,
		) );

		$items = array();
		foreach ( $result['rows'] as $row ) {
			$items[] = array(
				'id'      => $row['id'],
				'sent_at' => $row['sent_at'],
				'subject' => $row['subject'],
				'to'      => $row['to_address'],
				'status'  => $row['status'],
				'error'   => $row['error_msg'],
			);
		}

		$format = isset( $assoc_args['format'] ) ? $assoc_args['format'] : 'table';
		WP_CLI\Utils\format_items( $format, $items, array( 'id', 'sent_at', 'subject', 'to', 'status', 'error' ) );
	}
}
