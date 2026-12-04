<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$qbls_candidates = QBLS_IP::candidates();
$qbls_suggested  = QBLS_IP::suggested_source();
$qbls_sources    = array();
foreach ( QBLS_IP::sources() as $qbls_key => $qbls_label ) {
	$qbls_seen                = $qbls_candidates[ $qbls_key ];
	$qbls_sources[ $qbls_key ] = $qbls_label . ( $qbls_seen ? ': ' . $qbls_seen : ': not sent' );
}

QBLS_UI::card_start( 'Visitor address', 'Lockouts and IP rules need each visitor\'s real address. Behind Cloudflare, a load balancer or a proxy, the direct connection is the proxy, not the visitor.' );
QBLS_UI::select(
	'ip_source',
	'Read the address from',
	$qbls_sources,
	array( 'help' => 'Each option shows what it reports for you right now. Pick the one that shows your own public address.' )
);
if ( $qbls_suggested !== QBLS_Settings::get( 'ip_source' ) && 'REMOTE_ADDR' !== $qbls_suggested ) {
	QBLS_UI::notice( '<strong>This site looks like it is behind a proxy.</strong> The suggested source is <code>' . esc_html( $qbls_suggested ) . '</code>. Only choose a header your proxy sets, because visitors can fake headers on a direct connection.', 'warn' );
}
QBLS_UI::card_end();

QBLS_UI::card_start( 'Allowlist', 'Addresses that are never locked out, never blocked and never limited.' );
QBLS_UI::textarea(
	'ip_allow',
	'Always allow',
	array(
		'rows'        => 5,
		'mono'        => true,
		'placeholder' => "203.0.113.7 # office\n198.51.100.0/24\n2001:db8::/32",
		'help'        => 'One per line: an address, a network such as <code>198.51.100.0/24</code>, a range such as <code>203.0.113.10-203.0.113.50</code> or a pattern such as <code>203.0.113.*</code>. Text after <code>#</code> is a note.',
	)
);
QBLS_UI::card_end();

QBLS_UI::card_start( 'Blocklist', 'Addresses that can never sign in.' );
QBLS_UI::textarea(
	'ip_deny',
	'Always block',
	array(
		'rows'        => 6,
		'mono'        => true,
		'placeholder' => "192.0.2.15 # brute force, 2026-11-20\n192.0.2.0/24",
		'help'        => 'Same format as the allowlist. Your own address can\'t be added, and the allowlist wins when an address is on both lists.',
	)
);
do_action( 'qbls_view_firewall_blocklist' );
QBLS_UI::card_end();

do_action( 'qbls_view_firewall_after' );
if ( ! QBLS::has( 'country' ) ) {
	QBLS_UI::pro_card( 'country' );
} elseif ( ! QBLS::has( 'site_block' ) ) {
	QBLS_UI::pro_card( 'site_block' );
}
