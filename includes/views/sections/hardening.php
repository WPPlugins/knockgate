<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$qbls_login = QBLS_Login_URL::admin_data();
QBLS_UI::card_start( 'Login address', 'Move the sign-in page away from wp-login.php, the address every bot tries first.' );
QBLS_UI::input(
	'login_slug',
	'New login address',
	array(
		'prefix'      => preg_replace( '#^https?://#', '', $qbls_login['base'] ),
		'placeholder' => 'for example team-door',
		'help'        => 'Letters, numbers and dashes. Leave empty to keep wp-login.php. The new address is emailed to the site admin address when it changes.',
	)
);
QBLS_UI::select(
	'login_hidden',
	'Visitors who open wp-login.php or wp-admin see',
	array(
		'404'  => 'The "page not found" page',
		'home' => 'The home page',
	),
	array( 'show_if' => 'login_slug' )
);
printf(
	'<div class="qbls-notice qbls-notice-tip"><span class="dashicons dashicons-lightbulb" aria-hidden="true"></span><div>Sign in at <a id="qbls-login-address" href="%1$s" target="_blank" rel="noopener noreferrer">%2$s</a>. Bookmark it. Lost it? Add <code>define( &#039;QBLS_DISABLE&#039;, true );</code> to wp-config.php and sign in at wp-login.php.</div></div>',
	esc_url( QBLS::login_url() ),
	esc_html( QBLS::login_url() )
);
QBLS_UI::card_end();

QBLS_UI::card_start( 'XML-RPC', 'An old remote publishing interface that bots use to guess passwords hundreds at a time.' );
QBLS_UI::choices(
	'xmlrpc_mode',
	'',
	array(
		'on'      => array( 'On, with limits', 'Everything works. Each password guess counts toward lockouts.', 'yes' ),
		'no_auth' => array( 'No password sign-in', 'Pingbacks and Jetpack keep working. Methods that take a password are removed.', 'shield' ),
		'off'     => array( 'Off', 'xmlrpc.php answers 403. Old apps that publish through it stop working.', 'dismiss' ),
	),
	array( 'cols' => 3 )
);
QBLS_UI::card_end();

QBLS_UI::card_start( 'Usernames', 'Attackers first collect usernames, then guess passwords. Make the first step harder.' );
QBLS_UI::toggle( 'stop_enumeration', 'Hide usernames from visitors', array( 'help' => 'Stops <code>?author=1</code> scans, hides the users list in the REST API and the users sitemap from visitors who are not signed in, and removes author names from embeds.' ) );
QBLS_UI::toggle( 'generic_errors', 'Vague sign-in errors', array( 'help' => '"The username, email address or password is incorrect" instead of telling which part was wrong. A lost-password request for an unknown account looks like it was sent.' ) );
QBLS_UI::card_end();

QBLS_UI::card_start( 'Application passwords', 'Passwords for apps and scripts that use the REST API. They skip two-factor by design.' );
QBLS_UI::select(
	'app_passwords',
	'Who can create them',
	array(
		'on'     => 'Everyone (WordPress default)',
		'admins' => 'Only administrators',
		'off'    => 'Nobody: turn them off',
	)
);
QBLS_UI::card_end();

QBLS_UI::card_start( 'Sessions', 'How long people stay signed in.' );
QBLS_UI::input(
	'session_hours',
	'Session length',
	array(
		'type'   => 'number',
		'suffix' => 'hours',
		'help'   => 'Without "Remember me". WordPress uses 48 hours.',
	)
);
QBLS_UI::input(
	'remember_days',
	'With "Remember me"',
	array(
		'type'   => 'number',
		'suffix' => 'days',
		'help'   => 'WordPress uses 14 days.',
	)
);
QBLS_UI::toggle( 'single_session', 'One session per user', array( 'help' => 'Signing in ends that user\'s sessions in other browsers.' ) );
QBLS_UI::card_end();

QBLS_UI::card_start( 'Small extras' );
QBLS_UI::toggle( 'hide_wp_version', 'Hide the WordPress version', array( 'help' => 'Removes the generator tag from pages and feeds.' ) );
QBLS_UI::card_end();
