<?php
/**
 * Database operations — email log, test log, change log.
 *
 * @package BCS_SMTP_Manager
 * @since   1.0
 */

if ( ! defined( 'ABSPATH' ) ) { exit; }

// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery              -- this class is the DB abstraction layer; direct queries are intentional.
// phpcs:disable WordPress.DB.DirectDatabaseQuery.NoCaching               -- write operations and schema queries must not be cached; read queries use short-lived results.
// phpcs:disable WordPress.DB.DirectDatabaseQuery.SchemaChange            -- CREATE/DROP TABLE on activate/deactivate/uninstall is expected.
// phpcs:disable WordPress.DB.PreparedSQL.NotPrepared                     -- TRUNCATE/DROP TABLE cannot use $wpdb->prepare(); all values are hardcoded.
// phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared         -- table names come exclusively from $wpdb->prefix + hardcoded strings (never user input).
// phpcs:disable PluginCheck.Security.DirectDB.UnescapedDBParameter       -- same; table name variables are always assigned from internal methods, not user data.
// phpcs:disable WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare   -- false positive: %s placeholders live inside $where_sql (built internally), invisible to static analysis.
// phpcs:disable WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber -- same false positive.

class BCS_SMTP_DB {

	/* ─────────────────────────────────────────────────────────────────── */
	/* Table names                                                          */
	/* ─────────────────────────────────────────────────────────────────── */

	public function email_log_table() {
		global $wpdb;
		return $wpdb->prefix . 'bcs_smtp_email_log';
	}

	/* ─────────────────────────────────────────────────────────────────── */
	/* Schema                                                               */
	/* ─────────────────────────────────────────────────────────────────── */

	/** Rename legacy bptsm_* table and drop removed tables if they still exist. */
	private function migrate_table_names() {
		global $wpdb;

		$migrations = array(
			'bptsm_email_log'    => 'bcs_smtp_email_log',
			'bch_smtp_email_log' => 'bcs_smtp_email_log',
		);

		foreach ( $migrations as $old_suffix => $new_suffix ) {
			$old_table = $wpdb->prefix . $old_suffix;
			$new_table = $wpdb->prefix . $new_suffix;

			$old_exists = $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $old_table ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
			if ( ! $old_exists ) {
				continue;
			}

			$new_exists = $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $new_table ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
			if ( $new_exists ) {
				$wpdb->query( "DROP TABLE IF EXISTS {$old_table}" ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.NotPrepared,WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			} else {
				$wpdb->query( "RENAME TABLE {$old_table} TO {$new_table}" ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.NotPrepared,WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			}
		}

		// Drop removed tables (test_log and change_log — no longer used).
		$removed = array( 'bptsm_test_log', 'bptsm_change_log', 'bch_smtp_test_log', 'bch_smtp_change_log', 'bcs_smtp_test_log', 'bcs_smtp_change_log' );
		foreach ( $removed as $suffix ) {
			$wpdb->query( "DROP TABLE IF EXISTS {$wpdb->prefix}{$suffix}" ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.NotPrepared,WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		}
	}

	/** Run create_tables() only when the stored DB version doesn't match. */
	public function maybe_create_tables() {
		$this->migrate_table_names();
		if ( get_option( 'bcs_db_version' ) !== BCS_SMTP_VERSION ) {
			$this->create_tables();
			update_option( 'bcs_db_version', BCS_SMTP_VERSION );
		}
	}

	public function create_tables() {
		global $wpdb;
		$charset = $wpdb->get_charset_collate();
		require_once ABSPATH . 'wp-admin/includes/upgrade.php';

		// Email log — every wp_mail() call is recorded here. Message body/headers are
		// intentionally NOT in this schema by default — only delivery metadata is retained
		// (see readme.txt). The `body`/`body_format` columns below are the sole exception:
		// populated only for FAILED sends, only when the opt-in "Store failed email content"
		// setting is enabled, and purged after a configurable retention window — see
		// BCS_SMTP_Mailer::on_email_failed() and BCS_SMTP_Admin::run_log_pruning().
		$sql = "CREATE TABLE {$this->email_log_table()} (
			id             bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			sent_at        datetime            NOT NULL,
			subject        varchar(500),
			from_address   varchar(255),
			to_address     text,
			status         varchar(20)         NOT NULL DEFAULT 'pending',
			error_msg      text,
			message_id     varchar(255),
			provider       varchar(50),
			body           longtext,
			body_format    varchar(10),
			resend_count   smallint(5) unsigned NOT NULL DEFAULT 0,
			last_resend_at datetime NULL,
			PRIMARY KEY (id),
			KEY sent_at         (sent_at),
			KEY status          (status),
			KEY message_id      (message_id),
			KEY status_sent_at  (status, sent_at)
		) {$charset};";
		dbDelta( $sql );

		// Drop the old incidents table — fully removed in v1.1.
		// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
		$wpdb->query( "DROP TABLE IF EXISTS {$wpdb->prefix}bptsm_incidents" ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.NotPrepared,WordPress.DB.PreparedSQL.InterpolatedNotPrepared

		// Migration: drop the legacy `headers` column from installs that pre-date 1.2 (dbDelta
		// never drops columns). Note: `body` is deliberately NOT in this list from 1.2 onward —
		// it was dropped in 1.1 but is re-added (conditionally populated) by the CREATE TABLE above
		// to support the opt-in "Resend failed emails" feature.
		$table = esc_sql( $this->email_log_table() );
		foreach ( array( 'headers' ) as $col ) {
			// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared,WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			$exists = $wpdb->get_var( $wpdb->prepare( "SHOW COLUMNS FROM {$table} LIKE %s", $col ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			if ( $exists ) {
				// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared,WordPress.DB.PreparedSQL.InterpolatedNotPrepared
				$wpdb->query( "ALTER TABLE {$table} DROP COLUMN {$col}" ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.NotPrepared,WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			}
		}
	}

	public function drop_tables() {
		global $wpdb;
		// phpcs:disable WordPress.DB.PreparedSQL.NotPrepared
		$wpdb->query( "DROP TABLE IF EXISTS {$this->email_log_table()}" ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.NotPrepared,WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$wpdb->query( "DROP TABLE IF EXISTS {$wpdb->prefix}bcs_smtp_incidents" ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.NotPrepared,WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		// phpcs:enable
	}

	/* ─────────────────────────────────────────────────────────────────── */
	/* Email log — write                                                    */
	/* ─────────────────────────────────────────────────────────────────── */

	/**
	 * Insert a new email log row and return its ID.
	 *
	 * @param  array $data Keys: sent_at, subject, from_address, to_address, status, error_msg
	 * @return int   Inserted row ID.
	 */
	public function log_email( $data ) {
		global $wpdb;
		$wpdb->insert( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
			$this->email_log_table(),
			array(
				'sent_at'      => isset( $data['sent_at'] )      ? $data['sent_at']      : current_time( 'mysql' ),
				'subject'      => isset( $data['subject'] )      ? $data['subject']      : '',
				'from_address' => isset( $data['from_address'] ) ? $data['from_address'] : '',
				'to_address'   => isset( $data['to_address'] )   ? $data['to_address']   : '',
				'status'       => isset( $data['status'] )       ? $data['status']       : 'pending',
				'error_msg'    => isset( $data['error_msg'] )    ? $data['error_msg']    : null,
				'message_id'   => isset( $data['message_id'] )   ? $data['message_id']   : null,
				'provider'     => isset( $data['provider'] )     ? $data['provider']     : null,
			),
			array( '%s', '%s', '%s', '%s', '%s', '%s', '%s', '%s' )
		);
		return (int) $wpdb->insert_id;
	}

	/**
	 * Fetch a single email log row by ID.
	 *
	 * @param  int $id
	 * @return array|null
	 */
	public function get_email_log_row( $id ) {
		global $wpdb;
		$table = esc_sql( $this->email_log_table() );
		return $wpdb->get_row( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
			$wpdb->prepare( "SELECT * FROM {$table} WHERE id = %d LIMIT 1", (int) $id ), // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			ARRAY_A
		);
	}

	/**
	 * Update the message_id (tracking ID) for an existing log row.
	 *
	 * @param int    $id
	 * @param string $message_id
	 */
	public function update_email_log_message_id( $id, $message_id ) {
		global $wpdb;
		$wpdb->update( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
			$this->email_log_table(),
			array( 'message_id' => $message_id ),
			array( 'id' => (int) $id ),
			array( '%s' ),
			array( '%d' )
		);
	}

	/**
	 * Update status for a log row matched by tracking ID (used by webhook handler).
	 *
	 * @param string $message_id  The X-BPTSM-ID tracking value.
	 * @param string $status      'success'|'failed'|'unconfirmed'
	 * @param string $provider    e.g. 'sendgrid', 'mailgun', 'postmark'
	 */
	public function update_log_by_tracking_id( $message_id, $status, $provider = '' ) {
		global $wpdb;
		$table = esc_sql( $this->email_log_table() );
		$wpdb->query( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
			$wpdb->prepare(
				"UPDATE {$table} SET status = %s, provider = %s WHERE message_id = %s LIMIT 1", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
				$status,
				$provider,
				$message_id
			)
		);
	}

	/**
	 * Update the from_address for an existing log row (called after phpmailer_init
	 * where PHPMailer has the final, accurate From value).
	 *
	 * @param int    $id
	 * @param string $from_address
	 */
	public function update_email_log_from( $id, $from_address ) {
		global $wpdb;
		$wpdb->update( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
			$this->email_log_table(),
			array( 'from_address' => $from_address ),
			array( 'id' => (int) $id ),
			array( '%s' ),
			array( '%d' )
		);
	}

	/**
	 * Update status (and optionally error_msg) for an existing log row.
	 *
	 * @param int         $id
	 * @param string      $status    'success'|'failed'|'unconfirmed'
	 * @param string|null $error_msg
	 */
	public function update_email_log_status( $id, $status, $error_msg = null ) {
		global $wpdb;
		$data   = array( 'status' => $status );
		$format = array( '%s' );
		if ( null !== $error_msg ) {
			$data['error_msg'] = $error_msg;
			$format[]          = '%s';
		}
		$wpdb->update( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
			$this->email_log_table(),
			$data,
			array( 'id' => (int) $id ),
			$format,
			array( '%d' )
		);
	}

	/**
	 * Store the message body for a failed send (opt-in, see BCS_SMTP_OPT_STORE_FAILED_BODY).
	 * Never called for successful/unconfirmed sends.
	 *
	 * @param int    $id
	 * @param string $body
	 * @param string $format 'html'|'text'
	 */
	public function update_email_log_body( $id, $body, $format = 'text' ) {
		global $wpdb;
		$wpdb->update( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
			$this->email_log_table(),
			array( 'body' => $body, 'body_format' => $format ),
			array( 'id' => (int) $id ),
			array( '%s', '%s' ),
			array( '%d' )
		);
	}

	/**
	 * Bump the resend counter and timestamp on the original log row.
	 * Called regardless of whether the resend attempt itself succeeds.
	 *
	 * @param int $id
	 */
	public function increment_resend_count( $id ) {
		global $wpdb;
		$table = esc_sql( $this->email_log_table() );
		$wpdb->query( $wpdb->prepare( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
			"UPDATE {$table} SET resend_count = resend_count + 1, last_resend_at = %s WHERE id = %d", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			current_time( 'mysql' ),
			(int) $id
		) );
	}

	/**
	 * Clear stored bodies of failed emails older than $days — independent of (and typically
	 * shorter than) the overall log retention window, since bodies are more sensitive than metadata.
	 *
	 * @param int $days
	 */
	public function clear_old_failed_bodies( $days ) {
		global $wpdb;
		$table = esc_sql( $this->email_log_table() );
		$days  = max( 1, (int) $days );
		$wpdb->query( $wpdb->prepare( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
			"UPDATE {$table} SET body = NULL, body_format = NULL WHERE status = 'failed' AND body IS NOT NULL AND sent_at < DATE_SUB(NOW(), INTERVAL %d DAY)", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			$days
		) );
	}

	/* ─────────────────────────────────────────────────────────────────── */
	/* Email log — read                                                     */
	/* ─────────────────────────────────────────────────────────────────── */

	/**
	 * Return paginated, filtered email log rows.
	 *
	 * @param  array $args {
	 *   date_range string  'today'|'yesterday'|'7days'|'this_week'|'last_week'|
	 *                      'this_month'|'3months'|'6months'|'year'|'all'
	 *   status     string  'all'|'success'|'failed'|'unconfirmed'
	 *   search     string  Full-text search on subject/from/to
	 *   page       int     1-based page number
	 *   per_page   int     Rows per page
	 * }
	 * @return array { rows, total, pages, page, per_page }
	 */
	public function get_email_log( $args = array() ) {
		global $wpdb;
		$table    = esc_sql( $this->email_log_table() );
		$defaults = array(
			'date_range' => '7days',
			'status'     => 'all',
			'search'     => '',
			'page'       => 1,
			'per_page'   => 20,
		);
		$args = wp_parse_args( $args, $defaults );

		$where  = array( '1=1' );
		$params = array();

		$date_sql = $this->build_date_where( $args['date_range'] );
		if ( $date_sql ) {
			$where[] = $date_sql;
		}

		if ( ! empty( $args['status'] ) && 'all' !== $args['status'] ) {
			$where[]  = 'status = %s';
			$params[] = sanitize_key( $args['status'] );
		}

		if ( ! empty( $args['search'] ) ) {
			$like     = '%' . $wpdb->esc_like( $args['search'] ) . '%';
			$where[]  = '( subject LIKE %s OR from_address LIKE %s OR to_address LIKE %s )';
			$params[] = $like;
			$params[] = $like;
			$params[] = $like;
		}

		$where_sql = implode( ' AND ', $where );
		$offset    = ( (int) $args['page'] - 1 ) * (int) $args['per_page'];

		if ( empty( $params ) ) {
			$total = (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$table} WHERE {$where_sql}" ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,PluginCheck.Security.DirectDB.UnescapedDBParameter,WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			$rows  = $wpdb->get_results( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,PluginCheck.Security.DirectDB.UnescapedDBParameter
				$wpdb->prepare(
					// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
					"SELECT * FROM {$table} WHERE {$where_sql} ORDER BY sent_at DESC LIMIT %d OFFSET %d",
					(int) $args['per_page'],
					$offset
				),
				ARRAY_A
			);
		} else {
			$total = (int) $wpdb->get_var( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,PluginCheck.Security.DirectDB.UnescapedDBParameter
				// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare,WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber
				$wpdb->prepare( "SELECT COUNT(*) FROM {$table} WHERE {$where_sql}", $params )
			);
			$rows  = $wpdb->get_results( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,PluginCheck.Security.DirectDB.UnescapedDBParameter
				$wpdb->prepare( // phpcs:ignore WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber,WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare
					// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
					"SELECT * FROM {$table} WHERE {$where_sql} ORDER BY sent_at DESC LIMIT %d OFFSET %d",
					array_merge( $params, array( (int) $args['per_page'], $offset ) )
				),
				ARRAY_A
			);
		}

		return array(
			'rows'     => $rows ?: array(),
			'total'    => $total,
			'pages'    => $args['per_page'] > 0 ? (int) ceil( $total / $args['per_page'] ) : 1,
			'page'     => (int) $args['page'],
			'per_page' => (int) $args['per_page'],
		);
	}

	/**
	 * Return success/failed/unconfirmed/total counts for the given date range.
	 *
	 * @param  string $date_range
	 * @return array  { success, failed, unconfirmed, total }
	 */
	public function get_email_summary( $date_range = '7days' ) {
		global $wpdb;
		$table    = esc_sql( $this->email_log_table() );
		$date_sql = $this->build_date_where( $date_range );
		$where    = $date_sql ? "WHERE {$date_sql}" : '';

		$rows = $wpdb->get_results( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,PluginCheck.Security.DirectDB.UnescapedDBParameter
			"SELECT status, COUNT(*) AS cnt FROM {$table} {$where} GROUP BY status", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			ARRAY_A
		);

		$summary = array( 'success' => 0, 'failed' => 0, 'unconfirmed' => 0, 'total' => 0 );
		foreach ( (array) $rows as $row ) {
			$k = $row['status'];
			if ( isset( $summary[ $k ] ) ) {
				$summary[ $k ] = (int) $row['cnt'];
			}
			$summary['total'] += (int) $row['cnt'];
		}
		return $summary;
	}

	/**
	 * Return daily counts per status, suitable for a Chart.js dataset.
	 *
	 * @param  string $date_range
	 * @return array  { labels[], success[], failed[], unconfirmed[] }
	 */
	public function get_email_chart_data( $date_range = '7days' ) {
		global $wpdb;
		$table = esc_sql( $this->email_log_table() );
		$days  = $this->date_range_to_days( $date_range );
		if ( null === $days ) { $days = 30; }
		$days  = min( $days, 365 );

		// Use build_date_where() for exact parity with get_email_summary() so chart and overview never diverge.
		$date_sql = $this->build_date_where( $date_range );
		if ( $date_sql ) {
			$chart_sql = "SELECT DATE(sent_at) AS day, status, COUNT(*) AS cnt FROM {$table} WHERE {$date_sql} GROUP BY DATE(sent_at), status ORDER BY day ASC"; // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		} else {
			$chart_sql = "SELECT DATE(sent_at) AS day, status, COUNT(*) AS cnt FROM {$table} GROUP BY DATE(sent_at), status ORDER BY day ASC"; // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		}
		$rows = $wpdb->get_results( $chart_sql, ARRAY_A ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.NotPrepared,PluginCheck.Security.DirectDB.UnescapedDBParameter

		$labels  = array();
		$success = array();
		$failed  = array();
		$unconf  = array();

		for ( $i = $days; $i >= 0; $i-- ) {
			$day              = gmdate( 'Y-m-d', strtotime( "-{$i} days", current_time( 'timestamp' ) ) );
			$labels[]         = $day;
			$success[ $day ]  = 0;
			$failed[ $day ]   = 0;
			$unconf[ $day ]   = 0;
		}

		foreach ( $rows as $row ) {
			$day = $row['day'];
			if ( ! isset( $success[ $day ] ) ) { continue; }
			switch ( $row['status'] ) {
				case 'success':     $success[ $day ] += (int) $row['cnt']; break;
				case 'failed':      $failed[ $day ]  += (int) $row['cnt']; break;
				case 'unconfirmed': $unconf[ $day ]  += (int) $row['cnt']; break;
			}
		}

		return array(
			'labels'      => $labels,
			'success'     => array_values( $success ),
			'failed'      => array_values( $failed ),
			'unconfirmed' => array_values( $unconf ),
		);
	}

	public function clear_email_log() {
		global $wpdb;
		$table = esc_sql( $this->email_log_table() );
		// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared,WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$wpdb->query( "TRUNCATE TABLE {$table}" ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.NotPrepared,WordPress.DB.PreparedSQL.InterpolatedNotPrepared
	}

	/**
	 * Return all matching rows without pagination — used for CSV export.
	 * Accepts the same filter args as get_email_log() minus page/per_page.
	 *
	 * @param  array $args { date_range, status, search }
	 * @return array  Rows as ARRAY_A.
	 */
	public function get_email_log_for_export( $args = array() ) {
		global $wpdb;
		$table    = esc_sql( $this->email_log_table() );
		$defaults = array( 'date_range' => '7days', 'status' => 'all', 'search' => '' );
		$args     = wp_parse_args( $args, $defaults );

		$where  = array( '1=1' );
		$params = array();

		$date_sql = $this->build_date_where( $args['date_range'] );
		if ( $date_sql ) {
			$where[] = $date_sql;
		}

		if ( ! empty( $args['status'] ) && 'all' !== $args['status'] ) {
			$where[]  = 'status = %s';
			$params[] = sanitize_key( $args['status'] );
		}

		if ( ! empty( $args['search'] ) ) {
			$like     = '%' . $wpdb->esc_like( $args['search'] ) . '%';
			$where[]  = '( subject LIKE %s OR from_address LIKE %s OR to_address LIKE %s )';
			$params[] = $like;
			$params[] = $like;
			$params[] = $like;
		}

		$where_sql = implode( ' AND ', $where );

		// Hard cap so a huge "all time" export can't exhaust memory — get_results() loads
		// the entire result set at once. Large logs should be filtered to a narrower range instead.
		$max_rows = 50000;

		if ( empty( $params ) ) {
			return $wpdb->get_results( $wpdb->prepare( "SELECT id,sent_at,subject,from_address,to_address,status,error_msg FROM {$table} WHERE {$where_sql} ORDER BY sent_at DESC LIMIT %d", $max_rows ), ARRAY_A ) ?: array(); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,PluginCheck.Security.DirectDB.UnescapedDBParameter,WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		}

		return $wpdb->get_results( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,PluginCheck.Security.DirectDB.UnescapedDBParameter
			$wpdb->prepare( // phpcs:ignore WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare,WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber
				// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
				"SELECT id,sent_at,subject,from_address,to_address,status,error_msg FROM {$table} WHERE {$where_sql} ORDER BY sent_at DESC LIMIT %d",
				array_merge( $params, array( $max_rows ) )
			),
			ARRAY_A
		) ?: array();
	}

	/**
	 * Delete old or excess email log rows based on the configured retention rule.
	 *
	 * @param string $mode  'days'|'records'
	 * @param int    $value Number of days to keep, or max record count.
	 */
	public function prune_email_log( $mode, $value ) {
		global $wpdb;
		$table = esc_sql( $this->email_log_table() );
		$value = (int) $value;

		if ( 'days' === $mode && $value > 0 ) {
			$wpdb->query( $wpdb->prepare( "DELETE FROM {$table} WHERE sent_at < DATE_SUB(NOW(), INTERVAL %d DAY)", $value ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		} elseif ( 'records' === $mode && $value > 0 ) {
			// Find the ID of the record at position $value (0-indexed), then delete everything older.
			$cutoff = $wpdb->get_var( $wpdb->prepare( "SELECT id FROM {$table} ORDER BY sent_at DESC LIMIT 1 OFFSET %d", $value ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			if ( $cutoff ) {
				$wpdb->query( $wpdb->prepare( "DELETE FROM {$table} WHERE id <= %d", (int) $cutoff ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			}
		}
	}

	/* ─────────────────────────────────────────────────────────────────── */
	/* Date helpers                                                          */
	/* ─────────────────────────────────────────────────────────────────── */

	private function build_date_where( $date_range ) {
		$now = current_time( 'timestamp' );
		switch ( $date_range ) {
			case 'today':
				$s = gmdate( 'Y-m-d 00:00:00', $now );
				return "sent_at >= '{$s}'";
			case 'yesterday':
				$s = gmdate( 'Y-m-d 00:00:00', strtotime( '-1 day', $now ) );
				$e = gmdate( 'Y-m-d 23:59:59', strtotime( '-1 day', $now ) );
				return "sent_at BETWEEN '{$s}' AND '{$e}'";
			case '7days':
				$s = gmdate( 'Y-m-d 00:00:00', strtotime( '-7 days', $now ) );
				return "sent_at >= '{$s}'";
			case '30days':
				$s = gmdate( 'Y-m-d 00:00:00', strtotime( '-30 days', $now ) );
				return "sent_at >= '{$s}'";
			case 'this_week':
				$s = gmdate( 'Y-m-d 00:00:00', strtotime( 'monday this week', $now ) );
				return "sent_at >= '{$s}'";
			case 'last_week':
				$s = gmdate( 'Y-m-d 00:00:00', strtotime( 'monday last week', $now ) );
				$e = gmdate( 'Y-m-d 23:59:59', strtotime( 'sunday last week', $now ) );
				return "sent_at BETWEEN '{$s}' AND '{$e}'";
			case 'this_month':
				$s = gmdate( 'Y-m-01 00:00:00', $now );
				return "sent_at >= '{$s}'";
			case '3months':
				$s = gmdate( 'Y-m-d 00:00:00', strtotime( '-3 months', $now ) );
				return "sent_at >= '{$s}'";
			case '6months':
				$s = gmdate( 'Y-m-d 00:00:00', strtotime( '-6 months', $now ) );
				return "sent_at >= '{$s}'";
			case 'year':
				$s = gmdate( 'Y-m-d 00:00:00', strtotime( '-1 year', $now ) );
				return "sent_at >= '{$s}'";
			case 'all':
			default:
				return '';
		}
	}

	private function date_range_to_days( $date_range ) {
		$map = array(
			'today'      => 1,
			'yesterday'  => 2,
			'7days'      => 7,
			'30days'     => 30,
			'this_week'  => 7,
			'last_week'  => 14,
			'this_month' => 30,
			'3months'    => 90,
			'6months'    => 180,
			'year'       => 365,
			'all'        => null,
		);
		return isset( $map[ $date_range ] ) ? $map[ $date_range ] : 7;
	}

}
