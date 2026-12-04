<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$qbls_types = array();
foreach ( QBLS_Alerts::types() as $qbls_key => $qbls_type ) {
	$qbls_types[ $qbls_key ] = $qbls_type[0];
}

QBLS_UI::card_start(
	'What to report',
	'Pick the events worth an interruption.',
	array( 'tools' => '<button type="button" class="qbls-btn" id="qbls-alert-test"><span class="dashicons dashicons-megaphone" aria-hidden="true"></span>Send a test</button>' )
);
QBLS_UI::tags( 'alert_events', 'Alerts', $qbls_types, array( 'help' => 'A new administrator and two-factor being turned off are the ones most sites want.' ) );
echo '<dl class="qbls-deflist">';
foreach ( QBLS_Alerts::types() as $qbls_type ) {
	echo '<dt>' . esc_html( $qbls_type[0] ) . '</dt><dd>' . esc_html( $qbls_type[1] ) . '</dd>';
}
echo '</dl>';
do_action( 'qbls_view_alerts_report' );
QBLS_UI::card_end();

QBLS_UI::card_start( 'Email' );
QBLS_UI::toggle( 'alert_email_on', 'Send alerts by email' );
QBLS_UI::textarea(
	'alert_emails',
	'Send to',
	array(
		'rows'        => 2,
		'show_if'     => 'alert_email_on',
		'placeholder' => get_option( 'admin_email' ),
		'help'        => 'One or more addresses. Empty means the site admin email.',
	)
);
QBLS_UI::card_end();

do_action( 'qbls_view_alerts_channels' );
if ( ! QBLS::has( 'alerts_more' ) ) {
	QBLS_UI::pro_card( 'alerts_more' );
}

do_action( 'qbls_view_alerts_users' );
if ( ! QBLS::has( 'new_device' ) ) {
	QBLS_UI::pro_card( 'new_device' );
}
