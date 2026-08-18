/* global bcsSmtpData, jQuery, Chart */
( function ( $ ) {
'use strict';

/* Always dark mode */
document.documentElement.setAttribute( 'data-bcs-smtp-theme', 'dark' );

/* =====================================================================
   Tab Navigation — with persistence
   ===================================================================== */
var TAB_KEY = 'bcs_smtp_active_tab';

function getStoredTab() { return localStorage.getItem( TAB_KEY ) || 'settings'; }

/* Scroll the tab bar so $tab's left edge aligns with the container's left edge —
   keeps the active tab pinned to the start instead of wherever it happened to land. */
function scrollTabIntoViewLeft( $tab, $container ) {
	if ( ! $tab.length || ! $container.length ) { return; }
	var containerEl = $container[ 0 ];
	var delta = $tab[ 0 ].getBoundingClientRect().left - containerEl.getBoundingClientRect().left;
	containerEl.scrollLeft += delta;
}

function setActiveTab( panel ) {
	localStorage.setItem( TAB_KEY, panel );
	$( '.bcs-smtp-tab' ).removeClass( 'active' );
	var $activeTab = $( '.bcs-smtp-tab[data-panel="' + panel + '"]' ).addClass( 'active' );
	scrollTabIntoViewLeft( $activeTab, $( '.bcs-smtp-tabs' ) );
	$( '.bcs-smtp-tab-panel' ).removeClass( 'active' );
	$( '#bcs-smtp-panel-' + panel ).addClass( 'active' );

	// Lazy-load data on first visit to these panels
	if ( panel === 'email-log' && ! emailLogLoaded ) {
		emailLogLoaded = true;
		loadEmailLog();
	}
	if ( panel === 'email-report' && ! emailReportLoaded ) {
		emailReportLoaded = true;
		loadEmailReport();
	}
}

$( document ).on( 'click', '.bcs-smtp-tab', function () {
	setActiveTab( $( this ).data( 'panel' ) );
} );

$( function () {
	var stored = getStoredTab();
	if ( stored && $( '.bcs-smtp-tab[data-panel="' + stored + '"]' ).length ) {
		setActiveTab( stored );
	}
} );

/* =====================================================================
   Accordion toggle
   ===================================================================== */
$( document ).on( 'click', '.bcs-smtp-accordion-head', function () {
	$( this ).closest( '.bcs-smtp-accordion' ).toggleClass( 'open' );
} );

/* =====================================================================
   SETTINGS TAB: SMTP toggle → accordion
   ===================================================================== */
$( document ).on( 'change', '#bcs-smtp-smtp-enabled', function () {
	$( '#bcs-smtp-smtp-accordion' ).toggleClass( 'open', this.checked );
} );

/* Encryption radio → auto-fill port */
var ENC_PORTS = { ssl: 465, tls: 587, none: 25 };
$( document ).on( 'change', '.bcs-smtp-enc-radio', function () {
	var enc  = $( this ).val();
	var $port = $( '#bcs-smtp-smtp-port' );
	// Only auto-fill if the user hasn't customised the port
	var current = parseInt( $port.val(), 10 );
	var knownPorts = [ 25, 465, 587 ];
	if ( knownPorts.indexOf( current ) !== -1 || ! current ) {
		$port.val( ENC_PORTS[ enc ] || 587 );
	}
} );

/* Auth toggle → show/hide username + password */
$( document ).on( 'change', '#bcs-smtp-smtp-auth', function () {
	$( '#bcs-smtp-auth-fields' ).toggle( this.checked );
} );

/* Save SMTP settings */
$( document ).on( 'click', '#bcs-smtp-save-smtp-btn', function () {
	var $btn      = $( this );
	var hasHost   = $( '#bcs-smtp-smtp-host' ).val().trim() !== '';
	var isEnabled = $( '#bcs-smtp-smtp-enabled' ).is( ':checked' );
	var btnLabel  = '<span class="dashicons dashicons-saved"></span> Save SMTP Settings';

	$btn.prop( 'disabled', true ).html(
		'<span class="dashicons dashicons-update bcs-smtp-spinning"></span> ' +
		( isEnabled && hasHost ? 'Saving & testing connection…' : 'Saving…' )
	);

	$.post( bcsSmtpData.ajaxurl, {
		action          : 'bcs_smtp_save_settings',
		nonce           : bcsSmtpData.nonce,
		smtp_enabled    : isEnabled ? 1 : 0,
		from_email      : $( '#bcs-smtp-from-email' ).val(),
		from_name       : $( '#bcs-smtp-from-name' ).val(),
		smtp_host       : $( '#bcs-smtp-smtp-host' ).val(),
		smtp_port       : $( '#bcs-smtp-smtp-port' ).val(),
		smtp_encryption : $( '.bcs-smtp-enc-radio:checked' ).val(),
		auto_tls        : $( '#bcs-smtp-auto-tls' ).is( ':checked' ) ? 1 : 0,
		smtp_auth       : $( '#bcs-smtp-smtp-auth' ).is( ':checked' ) ? 1 : 0,
		smtp_username   : $( '#bcs-smtp-smtp-username' ).val(),
		smtp_password   : $( '#bcs-smtp-smtp-password' ).val(),
	}, function ( r ) {
		$btn.prop( 'disabled', false ).html( btnLabel );

		if ( ! r || ! r.success ) {
			var errMsg = ( r && r.data ) ? r.data : 'Save failed — check server error logs.';
			showInlineMsg( '#bcs-smtp-smtp-msg', 'error', errMsg );
			return;
		}

		// Update password display after save
		var newPw = $( '#bcs-smtp-smtp-password' ).val();
		if ( newPw !== '' && r.data.password_set ) {
			// New password saved — switch back to masked display + Change button
			$( '#bcs-smtp-pw-display' )
				.css( 'display', 'flex' )
				.html(
					'<input type="password" class="bcs-smtp-input" value="placeholder_pw" disabled style="flex:1" aria-label="Saved password (masked)">' +
					'<button type="button" id="bcs-smtp-change-pw-btn" class="bcs-smtp-btn bcs-smtp-btn-secondary bcs-smtp-btn-sm" style="flex-shrink:0;white-space:nowrap">' +
					'<span class="dashicons dashicons-edit"></span> Change</button>'
				);
			$( '#bcs-smtp-pw-input' ).hide();
			$( '#bcs-smtp-smtp-password' ).val( '' );
			$( '#bcs-smtp-pw-status' )
				.text( '✓ Password saved — leave blank to keep it.' )
				.css( 'color', 'var(--bcs-smtp-emerald)' );
		}

		// Show save result
		var msg = '<strong>' + r.data.message + '</strong>';

		// Show connection test result if returned
		if ( r.data.connection ) {
			var conn = r.data.connection;
			if ( conn.success ) {
				msg += '<br><span style="color:var(--bcs-smtp-emerald)">✓ ' + conn.message + '</span>';
			} else {
				msg += '<br><span style="color:var(--bcs-smtp-rose)">✗ Connection failed: ' + conn.message + '</span>';
			}
			// Use warning type if connection failed (settings saved but not reachable)
			showInlineMsg( '#bcs-smtp-smtp-msg', conn.success ? 'success' : 'warning', msg );
		} else {
			showInlineMsg( '#bcs-smtp-smtp-msg', 'success', msg );
		}
	} ).fail( function ( xhr ) {
		$btn.prop( 'disabled', false ).html( btnLabel );
		var detail = xhr.status ? ' (HTTP ' + xhr.status + ')' : '';
		showInlineMsg( '#bcs-smtp-smtp-msg', 'error', 'Request failed' + detail + ' — check server error logs or enable WP_DEBUG.' );
	} );
} );

/* =====================================================================
   EMAIL LOG TAB
   ===================================================================== */
var emailLogLoaded = false;
var emailLogPage      = 1;
var emailLogSearchTmr = null;

function emailLogSkeletonHtml() {
	var widths = [ 85, 150, 120, 120, 64, 90, 70 ];
	var row    = '<tr class="bcs-smtp-skeleton-row">' + widths.map( function ( w ) {
		return '<td><span class="bcs-smtp-skel" style="width:' + w + 'px"></span></td>';
	} ).join( '' ) + '</tr>';
	return new Array( 6 ).fill( row ).join( '' );
}

function loadEmailLog( page ) {
	page = page || 1;
	emailLogPage = page;
	var $tbody = $( '#bcs-smtp-log-tbody' );
	$tbody.html( emailLogSkeletonHtml() );

	$.post( bcsSmtpData.ajaxurl, {
		action      : 'bcs_smtp_get_email_log',
		nonce       : bcsSmtpData.nonce,
		page        : page,
		per_page    : parseInt( $( '#bcs-smtp-log-per-page' ).val(), 10 ) || 10,
		status      : $( '#bcs-smtp-log-status' ).val(),
		search      : $( '#bcs-smtp-log-search' ).val(),
		date_range  : $( '#bcs-smtp-log-date-range' ).val(),
	}, function ( r ) {
		if ( r && r.success ) {
			$tbody.html( r.data.html );
			var info = 'Page ' + r.data.page + ' of ' + ( r.data.pages || 1 ) + ' — ' + r.data.total + ' email(s)';
			$( '#bcs-smtp-log-page-info' ).text( info );
			$( '#bcs-smtp-log-prev' ).prop( 'disabled', page <= 1 );
			$( '#bcs-smtp-log-next' ).prop( 'disabled', page >= r.data.pages );
		} else {
			$tbody.html( '<tr><td colspan="7" style="text-align:center;padding:20px;color:var(--bcs-smtp-text-3)">Error loading log.</td></tr>' );
		}
	} ).fail( function () {
		$tbody.html( '<tr><td colspan="7" style="text-align:center;padding:20px;color:var(--bcs-smtp-text-3)">Request failed.</td></tr>' );
	} );
}

$( document ).on( 'input', '#bcs-smtp-log-search', function () {
	clearTimeout( emailLogSearchTmr );
	emailLogSearchTmr = setTimeout( function () { loadEmailLog( 1 ); }, 400 );
} );
$( document ).on( 'keydown', '#bcs-smtp-log-search', function ( e ) {
	if ( e.key === 'Enter' ) {
		e.preventDefault();
		clearTimeout( emailLogSearchTmr );
		loadEmailLog( 1 );
	}
} );
$( document ).on( 'change', '#bcs-smtp-log-date-range, #bcs-smtp-log-status, #bcs-smtp-log-per-page', function () {
	loadEmailLog( 1 );
} );
$( document ).on( 'click', '#bcs-smtp-log-prev', function () {
	if ( emailLogPage > 1 ) { loadEmailLog( emailLogPage - 1 ); }
} );
$( document ).on( 'click', '#bcs-smtp-log-next', function () {
	loadEmailLog( emailLogPage + 1 );
} );


/* =====================================================================
   EMAIL REPORT TAB
   ===================================================================== */
var emailReportLoaded = false;
var reportChart       = null;

function loadEmailReport() {
	$.post( bcsSmtpData.ajaxurl, {
		action     : 'bcs_smtp_get_email_report',
		nonce      : bcsSmtpData.nonce,
		date_range : $( '#bcs-smtp-report-date-range' ).val(),
	}, function ( r ) {
		if ( ! r || ! r.success ) { return; }
		var d = r.data;

		$( '#bcs-smtp-report-success' ).text( d.summary.success );
		$( '#bcs-smtp-report-failed' ).text( d.summary.failed );
		$( '#bcs-smtp-report-unconfirmed' ).text( d.summary.unconfirmed );
		$( '#bcs-smtp-report-total' ).text( d.summary.total );

		updateReportChart( d.chart );
	} );
}

function updateReportChart( chartData ) {
	var ctx = document.getElementById( 'bcs-smtp-report-chart' );
	if ( ! ctx ) { return; }

	// Filter out days where all values are 0 (no email activity).
	var filteredLabels = [], filteredSuccess = [], filteredFailed = [], filteredUnconf = [];
	for ( var fi = 0; fi < chartData.labels.length; fi++ ) {
		if ( chartData.success[ fi ] > 0 || chartData.failed[ fi ] > 0 || chartData.unconfirmed[ fi ] > 0 ) {
			filteredLabels.push( chartData.labels[ fi ] );
			filteredSuccess.push( chartData.success[ fi ] );
			filteredFailed.push( chartData.failed[ fi ] );
			filteredUnconf.push( chartData.unconfirmed[ fi ] );
		}
	}
	// Fall back to full data if nothing has activity (avoids empty chart).
	if ( filteredLabels.length === 0 ) {
		filteredLabels  = chartData.labels;
		filteredSuccess = chartData.success;
		filteredFailed  = chartData.failed;
		filteredUnconf  = chartData.unconfirmed;
	}
	chartData = { labels: filteredLabels, success: filteredSuccess, failed: filteredFailed, unconfirmed: filteredUnconf };

	// Resolve colours based on active theme
	var isDark    = document.documentElement.getAttribute( 'data-bcs-smtp-theme' ) === 'dark';
	var gridColor = isDark ? 'rgba(255,255,255,0.08)' : 'rgba(0,0,0,0.06)';
	var textColor = isDark ? '#94a3b8' : '#64748b';

	var datasets = [
		{
			label           : 'Sent',
			data            : chartData.success,
			backgroundColor : 'rgba(16,185,129,0.75)',
			borderColor     : '#10b981',
			borderWidth     : 1,
			borderRadius    : 4,
		},
		{
			label           : 'Failed',
			data            : chartData.failed,
			backgroundColor : 'rgba(239,68,68,0.75)',
			borderColor     : '#ef4444',
			borderWidth     : 1,
			borderRadius    : 4,
		},
		{
			label           : 'Unconfirmed',
			data            : chartData.unconfirmed,
			backgroundColor : 'rgba(245,158,11,0.75)',
			borderColor     : '#f59e0b',
			borderWidth     : 1,
			borderRadius    : 4,
		},
	];

	if ( reportChart ) {
		reportChart.data.labels   = chartData.labels;
		reportChart.data.datasets = datasets;
		reportChart.update();
		return;
	}

	reportChart = new Chart( ctx, {
		type : 'bar',
		data : {
			labels   : chartData.labels,
			datasets : datasets,
		},
		options : {
			responsive          : true,
			maintainAspectRatio : false,
			interaction         : { mode: 'index', intersect: false },
			plugins : {
				legend  : { labels : { color: textColor, font: { size: 12 } } },
				tooltip : { mode: 'index' },
			},
			scales : {
				x : {
					stacked   : false,
					grid      : { color: gridColor },
					ticks     : { color: textColor, font: { size: 11 } },
				},
				y : {
					stacked    : false,
					beginAtZero: true,
					grid       : { color: gridColor },
					ticks      : { color: textColor, font: { size: 11 }, precision: 0 },
				},
			},
		},
	} );
}

$( document ).on( 'change', '#bcs-smtp-report-date-range', function () {
	loadEmailReport();
} );

/* Accordion toggle */
$( document ).on( 'click', '.bcs-smtp-accordion-header', function () {
	var $header = $( this );
	var $body   = $header.next( '.bcs-smtp-accordion-body' );
	var open    = $body.is( ':visible' );
	$body.slideToggle( 200 );
	$header.attr( 'aria-expanded', open ? 'false' : 'true' );
	$header.find( '.bcs-smtp-accordion-arrow' )
		.toggleClass( 'dashicons-arrow-down-alt2', open )
		.toggleClass( 'dashicons-arrow-up-alt2', ! open );
} );

/* Save schedule */
$( document ).on( 'click', '#bcs-smtp-save-report-schedule-btn', function () {
	var $btn    = $( this );
	var btnHtml = '<span class="dashicons dashicons-saved"></span>Save Schedule';
	$btn.prop( 'disabled', true ).html( '<span class="dashicons dashicons-update bcs-smtp-spinning"></span> Saving…' );
	$.post( bcsSmtpData.ajaxurl, {
		action    : 'bcs_smtp_save_report_schedule',
		nonce     : bcsSmtpData.nonce,
		enabled   : $( '#bcs-smtp-report-schedule-enabled' ).is( ':checked' ) ? 1 : 0,
		emails    : $( '#bcs-smtp-report-emails' ).val(),
		frequency : $( '#bcs-smtp-report-frequency' ).val(),
	}, function ( r ) {
		$btn.prop( 'disabled', false ).html( btnHtml );
		if ( r && r.success ) {
			showInlineMsg( '#bcs-smtp-report-schedule-msg', 'success', r.data.message || 'Schedule saved.' );
		} else {
			showInlineMsg( '#bcs-smtp-report-schedule-msg', 'error', ( r && r.data ) ? r.data : 'Save failed.' );
		}
	} ).fail( function () {
		$btn.prop( 'disabled', false ).html( btnHtml );
		showInlineMsg( '#bcs-smtp-report-schedule-msg', 'error', 'Request failed.' );
	} );
} );

/* Send report now — date_range is derived server-side from saved frequency */
$( document ).on( 'click', '#bcs-smtp-send-report-now-btn', function () {
	var $btn    = $( this );
	var btnHtml = '<span class="dashicons dashicons-email-alt"></span>Send Report Now';
	$btn.prop( 'disabled', true ).html( '<span class="dashicons dashicons-update bcs-smtp-spinning"></span> Sending…' );
	$.post( bcsSmtpData.ajaxurl, {
		action  : 'bcs_smtp_send_report_now',
		nonce   : bcsSmtpData.nonce,
		emails  : $( '#bcs-smtp-report-emails' ).val(),
	}, function ( r ) {
		$btn.prop( 'disabled', false ).html( btnHtml );
		if ( r && r.success ) {
			showInlineMsg( '#bcs-smtp-report-schedule-msg', 'success', r.data.message || 'Report sent.' );
		} else {
			showInlineMsg( '#bcs-smtp-report-schedule-msg', 'error', ( r && r.data ) ? r.data : 'Send failed.' );
		}
	} ).fail( function () {
		$btn.prop( 'disabled', false ).html( btnHtml );
		showInlineMsg( '#bcs-smtp-report-schedule-msg', 'error', 'Request failed.' );
	} );
} );

/* =====================================================================
   SEND TEST EMAIL TAB
   ===================================================================== */
$( document ).on( 'click', '#bcs-smtp-send-test-btn', function () {
	var $btn = $( this );
	var to   = $( '#bcs-smtp-test-to' ).val().trim();
	if ( ! to ) {
		showInlineMsg( '#bcs-smtp-test-msg', 'error', 'Please enter a recipient email address.' );
		return;
	}
	$btn.prop( 'disabled', true ).html( '<span class="dashicons dashicons-update bcs-smtp-spinning"></span> Sending…' );

	$.post( bcsSmtpData.ajaxurl, {
		action : 'bcs_smtp_send_test',
		nonce  : bcsSmtpData.nonce,
		to     : to,
	}, function ( r ) {
		$btn.prop( 'disabled', false ).html( '<span class="dashicons dashicons-email-alt"></span> Send Test Email' );
		if ( r && r.success ) {
			showInlineMsg( '#bcs-smtp-test-msg', 'success', r.data.message );
		} else {
			var msg = ( r && r.data )
				? ( r.data.failure_type ? '<strong>' + r.data.failure_type + ':</strong> ' + r.data.message : r.data.message )
				: 'Test failed.';
			showInlineMsg( '#bcs-smtp-test-msg', 'error', msg );
		}
	} ).fail( function ( xhr ) {
		$btn.prop( 'disabled', false ).html( '<span class="dashicons dashicons-email-alt"></span> Send Test Email' );
		showInlineMsg( '#bcs-smtp-test-msg', 'error', 'Request failed (HTTP ' + xhr.status + ').' );
	} );
} );

$( document ).on( 'click', '#bcs-smtp-check-now-btn', function () {
	var $btn = $( this );
	$btn.prop( 'disabled', true ).html( '<span class="dashicons dashicons-update bcs-smtp-spinning"></span> Running…' );

	$.post( bcsSmtpData.ajaxurl, {
		action : 'bcs_smtp_check_now',
		nonce  : bcsSmtpData.nonce,
	}, function ( r ) {
		$btn.prop( 'disabled', false ).html( '<span class="dashicons dashicons-update"></span> Run Health Check Now' );
		if ( r && r.success ) {
			var type = r.data.success ? 'success' : 'error';
			showInlineMsg( '#bcs-smtp-test-msg', type, r.data.message );
		}
	} ).fail( function ( xhr ) {
		$btn.prop( 'disabled', false ).html( '<span class="dashicons dashicons-update"></span> Run Health Check Now' );
		showInlineMsg( '#bcs-smtp-test-msg', 'error', 'Request failed (HTTP ' + xhr.status + ').' );
	} );
} );

/* =====================================================================
   ALERTS TAB: toggles + channel
   ===================================================================== */

/* Monitor toggle → accordion */
$( document ).on( 'change', '#bcs-smtp-monitor-enabled', function () {
	$( '#bcs-smtp-monitor-accordion' ).toggleClass( 'open', this.checked );
} );

/* Alert channel toggle → accordion */
$( document ).on( 'change', '#bcs-smtp-alert-channel-enabled', function () {
	$( '#bcs-smtp-alert-channel-accordion' ).toggleClass( 'open', this.checked );
} );

/* Channel radio → show only the matching webhook field, preserve both values */
function syncWebhookFields() {
	var ch = $( '.bcs-smtp-channel-radio:checked' ).val();
	$( '#bcs-smtp-slack-webhook-row' ).toggle( ch === 'slack' );
	$( '#bcs-smtp-teams-webhook-row' ).toggle( ch === 'teams' );
	$( '#bcs-smtp-google-chat-webhook-row' ).toggle( ch === 'google_chat' );
	$( '#bcs-smtp-discord-webhook-row' ).toggle( ch === 'discord' );
	$( '#bcs-smtp-custom-webhook-row' ).toggle( ch === 'custom' );
}
$( document ).on( 'change', '.bcs-smtp-channel-radio', syncWebhookFields );


/* Save monitor settings */
$( document ).on( 'click', '#bcs-smtp-save-monitor-btn', function () {
	var $btn = $( this );
	$btn.prop( 'disabled', true ).html( '<span class="dashicons dashicons-update bcs-smtp-spinning"></span> Saving…' );

	$.post( bcsSmtpData.ajaxurl, {
		action            : 'bcs_smtp_save_monitor',
		nonce             : bcsSmtpData.nonce,
		monitor_enabled   : $( '#bcs-smtp-monitor-enabled' ).is( ':checked' ) ? 1 : 0,
		check_interval    : $( '#bcs-smtp-check-interval' ).val(),
		failure_threshold : $( '#bcs-smtp-failure-threshold' ).val(),
		max_alert_count   : $( '#bcs-smtp-max-alert-count' ).val(),
	}, function ( r ) {
		$btn.prop( 'disabled', false ).html( '<span class="dashicons dashicons-saved"></span> Save Monitor Settings' );
		if ( r && r.success ) {
			showInlineMsg( '#bcs-smtp-monitor-msg', 'success', r.data.message );
		} else {
			showInlineMsg( '#bcs-smtp-monitor-msg', 'error', ( r && r.data ) ? r.data : 'Save failed.' );
		}
	} ).fail( function ( xhr ) {
		$btn.prop( 'disabled', false ).html( '<span class="dashicons dashicons-saved"></span> Save Monitor Settings' );
		showInlineMsg( '#bcs-smtp-monitor-msg', 'error', 'Request failed (HTTP ' + xhr.status + ').' );
	} );
} );

/* Save alert channel settings */
$( document ).on( 'click', '#bcs-smtp-save-alerts-btn', function () {
	var $btn = $( this );
	$btn.prop( 'disabled', true ).html( '<span class="dashicons dashicons-update bcs-smtp-spinning"></span> Saving…' );

	$.post( bcsSmtpData.ajaxurl, {
		action               : 'bcs_smtp_save_alerts',
		nonce                : bcsSmtpData.nonce,
		alert_channel_enabled: $( '#bcs-smtp-alert-channel-enabled' ).is( ':checked' ) ? 1 : 0,
		alert_channel        : $( '.bcs-smtp-channel-radio:checked' ).val(),
		slack_webhook_url    : $( '#bcs-smtp-slack-webhook-url' ).val(),
		teams_webhook_url    : $( '#bcs-smtp-teams-webhook-url' ).val(),
		google_chat_webhook_url: $( '#bcs-smtp-google-chat-webhook-url' ).val(),
		discord_webhook_url  : $( '#bcs-smtp-discord-webhook-url' ).val(),
		custom_webhook_url   : $( '#bcs-smtp-custom-webhook-url' ).val(),
	}, function ( r ) {
		$btn.prop( 'disabled', false ).html( '<span class="dashicons dashicons-saved"></span> Save Alert Settings' );
		if ( r && r.success ) {
			showInlineMsg( '#bcs-smtp-alerts-msg', 'success', r.data.message );
		} else {
			showInlineMsg( '#bcs-smtp-alerts-msg', 'error', ( r && r.data ) ? r.data : 'Save failed.' );
		}
	} ).fail( function ( xhr ) {
		$btn.prop( 'disabled', false ).html( '<span class="dashicons dashicons-saved"></span> Save Alert Settings' );
		showInlineMsg( '#bcs-smtp-alerts-msg', 'error', 'Request failed (HTTP ' + xhr.status + ').' );
	} );
} );

/* Send test alert */
$( document ).on( 'click', '#bcs-smtp-test-alert-btn', function () {
	var $btn = $( this );
	$btn.prop( 'disabled', true ).html( '<span class="dashicons dashicons-update bcs-smtp-spinning"></span> Sending…' );

	$.post( bcsSmtpData.ajaxurl, {
		action : 'bcs_smtp_send_test_alert',
		nonce  : bcsSmtpData.nonce,
	}, function ( r ) {
		$btn.prop( 'disabled', false ).html( '<span class="dashicons dashicons-megaphone"></span> Send Test Alert' );
		if ( r && r.success ) {
			showInlineMsg( '#bcs-smtp-alerts-msg', 'success', r.data.message );
		} else {
			showInlineMsg( '#bcs-smtp-alerts-msg', 'error', ( r && r.data ) ? r.data : 'Alert dispatch failed.' );
		}
	} ).fail( function ( xhr ) {
		$btn.prop( 'disabled', false ).html( '<span class="dashicons dashicons-megaphone"></span> Send Test Alert' );
		showInlineMsg( '#bcs-smtp-alerts-msg', 'error', 'Request failed (HTTP ' + xhr.status + ').' );
	} );
} );

/* =====================================================================
   SETTINGS TAB: Change Password button
   ===================================================================== */
$( document ).on( 'click', '#bcs-smtp-change-pw-btn', function () {
	$( '#bcs-smtp-pw-display' ).hide();
	$( '#bcs-smtp-pw-cancel-row' ).show();
	$( '#bcs-smtp-pw-input' ).show();
	$( '#bcs-smtp-smtp-password' ).val( '' ).focus();
	$( '#bcs-smtp-pw-status' )
		.text( 'Enter a new password — leave blank to keep the existing one.' )
		.css( 'color', 'var(--bcs-smtp-text-3)' );
} );

$( document ).on( 'click', '#bcs-smtp-cancel-pw-btn', function ( e ) {
	e.preventDefault();
	$( '#bcs-smtp-pw-input' ).hide();
	$( '#bcs-smtp-pw-cancel-row' ).hide();
	$( '#bcs-smtp-pw-display' ).css( 'display', 'flex' );
	$( '#bcs-smtp-smtp-password' ).val( '' );
	$( '#bcs-smtp-pw-status' )
		.text( '✓ Password saved — leave blank to keep it.' )
		.css( 'color', 'var(--bcs-smtp-emerald)' );
} );

/* Show/hide the typed password */
$( document ).on( 'click', '#bcs-smtp-toggle-pw-btn', function () {
	var $btn   = $( this );
	var $input = $( '#bcs-smtp-smtp-password' );
	var $icon  = $btn.find( '.dashicons' );
	var hidden = $input.attr( 'type' ) === 'password';

	$input.attr( 'type', hidden ? 'text' : 'password' );
	$icon.toggleClass( 'dashicons-visibility', ! hidden ).toggleClass( 'dashicons-hidden', hidden );
	$btn.attr( 'aria-label', hidden ? 'Hide password' : 'Show password' );
} );

/* =====================================================================
   RESEND FAILED EMAIL (Email Log tab)
   ===================================================================== */
$( document ).on( 'click', '.bcs-smtp-resend-btn', function () {
	var $btn   = $( this );
	var logId  = $btn.data( 'log-id' );
	var orig   = $btn.html();

	$btn.prop( 'disabled', true ).html( '<span class="dashicons dashicons-update bcs-smtp-spinning"></span> Resending…' );

	$.post( bcsSmtpData.ajaxurl, {
		action: 'bcs_smtp_resend_email',
		nonce : bcsSmtpData.nonce,
		log_id: logId,
	} ).done( function ( r ) {
		if ( r && r.success ) {
			// Remove the button in place rather than reloading the table — the original
			// row's status stays 'failed' (the resend created a separate log entry), so a
			// full reload would just show the same Resend button again.
			$btn.replaceWith( '<span class="bcs-smtp-badge bcs-smtp-badge-success">' +
				'<span class="dashicons dashicons-yes"></span> Resent</span>' );
		} else {
			$btn.prop( 'disabled', false ).html( orig );
			window.alert( ( r && r.data ) ? r.data : 'Resend failed.' );
		}
	} ).fail( function () {
		$btn.prop( 'disabled', false ).html( orig );
		window.alert( 'Request failed.' );
	} );
} );

/* =====================================================================
   RESEND SETTINGS (Config tab)
   ===================================================================== */
$( document ).on( 'click', '#bcs-smtp-save-resend-btn', function () {
	var $btn = $( this );
	var orig = $btn.html();

	$btn.prop( 'disabled', true ).html( '<span class="dashicons dashicons-update bcs-smtp-spinning"></span> Saving…' );
	$.post( bcsSmtpData.ajaxurl, {
		action            : 'bcs_smtp_save_resend_settings',
		nonce             : bcsSmtpData.nonce,
		store_failed_body : $( '#bcs-smtp-store-failed-body' ).is( ':checked' ) ? 1 : 0,
		retention_days    : $( '#bcs-smtp-failed-body-retention' ).val(),
	} ).done( function ( r ) {
		showInlineMsg( '#bcs-smtp-resend-settings-msg', r && r.success ? 'success' : 'error', ( r && r.data && r.data.message ) ? r.data.message : ( ( r && r.data ) ? r.data : 'Save failed.' ) );
	} ).fail( function () {
		showInlineMsg( '#bcs-smtp-resend-settings-msg', 'error', 'Request failed.' );
	} ).always( function () {
		$btn.prop( 'disabled', false ).html( orig );
	} );
} );

/* =====================================================================
   Inline message helper
   ===================================================================== */
function showInlineMsg( selector, type, msg ) {
	var icons = { success: 'yes-alt', error: 'dismiss', warning: 'warning', info: 'info-outline' };
	var $el   = $( selector );
	$el.css( { display: 'block', width: '100%' } ).html(
		'<div class="bcs-smtp-alert bcs-smtp-alert-' + type + '" style="margin-top:0;width:100%;">' +
		'<span class="dashicons dashicons-' + icons[ type ] + '"></span>' +
		'<div class="bcs-smtp-alert-content">' + msg + '</div></div>'
	);
	setTimeout( function () {
		$el.fadeOut( 400, function () { $el.empty().show().css( 'display', 'none' ); } );
	}, 5000 );
}


/* =====================================================================
   EMAIL LOG — Export CSV
   ===================================================================== */
$( document ).on( 'click', '#bcs-smtp-export-csv-btn', function ( e ) {
	e.preventDefault();
	var url = bcsSmtpData.exportUrl
		+ '&nonce='      + encodeURIComponent( bcsSmtpData.exportNonce )
		+ '&date_range=' + encodeURIComponent( $( '#bcs-smtp-log-date-range' ).val() )
		+ '&status='     + encodeURIComponent( $( '#bcs-smtp-log-status' ).val() )
		+ '&search='     + encodeURIComponent( $( '#bcs-smtp-log-search' ).val() );
	window.location.href = url;
} );

/* =====================================================================
   EMAIL LOG — Log Retention / Auto-prune
   ===================================================================== */
$( document ).on( 'click', '#bcs-smtp-save-log-prune-btn', function () {
	var $btn    = $( this );
	var btnHtml = '<span class="dashicons dashicons-saved"></span>Save Retention Settings';
	var mode    = $( '.bcs-smtp-prune-radio:checked' ).val();
	var value   = mode === 'days'    ? $( '#bcs-smtp-prune-days' ).val()
	            : mode === 'records' ? $( '#bcs-smtp-prune-records' ).val()
	            : 30;

	$btn.prop( 'disabled', true ).html( '<span class="dashicons dashicons-update bcs-smtp-spinning"></span> Saving…' );

	$.post( bcsSmtpData.ajaxurl, {
		action      : 'bcs_smtp_save_log_prune',
		nonce       : bcsSmtpData.nonce,
		prune_mode  : mode,
		prune_value : value,
	}, function ( r ) {
		$btn.prop( 'disabled', false ).html( btnHtml );
		if ( r && r.success ) {
			showInlineMsg( '#bcs-smtp-log-prune-msg', 'success', r.data.message || 'Saved.' );
		} else {
			showInlineMsg( '#bcs-smtp-log-prune-msg', 'error', ( r && r.data ) ? r.data : 'Save failed.' );
		}
	} ).fail( function () {
		$btn.prop( 'disabled', false ).html( btnHtml );
		showInlineMsg( '#bcs-smtp-log-prune-msg', 'error', 'Request failed.' );
	} );
} );


/* =====================================================================
   Init
   ===================================================================== */
$( function () {
	syncWebhookFields();

	// Load the active panel's data if it's a data panel
	var activePanel = getStoredTab();
	if ( activePanel === 'email-log' ) {
		emailLogLoaded = true;
		loadEmailLog();
	}
	if ( activePanel === 'email-report' ) {
		emailReportLoaded = true;
		loadEmailReport();
	}
} );

} )( jQuery );
