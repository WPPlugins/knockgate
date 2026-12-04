<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

QBLS_UI::card_start( 'Limit failed attempts', 'Stops password guessing: after too many failures from one address, that address has to wait.' );
QBLS_UI::toggle( 'limit_enabled', 'Limit failed sign-ins', array( 'help' => 'Counts wrong passwords, wrong two-factor codes, failed CAPTCHAs and invalid links from each address.' ) );
QBLS_UI::input(
	'limit_attempts',
	'Allowed failures',
	array(
		'type'    => 'number',
		'suffix'  => 'tries',
		'show_if' => 'limit_enabled',
		'help'    => 'How many failures an address may have before it is locked out.',
	)
);
QBLS_UI::input(
	'limit_window',
	'Counted within',
	array(
		'type'    => 'number',
		'suffix'  => 'minutes',
		'show_if' => 'limit_enabled',
		'help'    => 'Failures older than this are forgotten.',
	)
);
QBLS_UI::input(
	'limit_lockout',
	'Lockout length',
	array(
		'type'    => 'number',
		'suffix'  => 'minutes',
		'show_if' => 'limit_enabled',
	)
);
QBLS_UI::toggle(
	'limit_show_remaining',
	'Show attempts left',
	array(
		'show_if' => 'limit_enabled',
		'help'    => 'Tells people how many tries they have left once three or fewer remain.',
	)
);
QBLS_UI::card_end();

QBLS_UI::card_start( 'Repeat offenders', 'Addresses that keep getting locked out wait much longer.', array( 'show_if' => 'limit_enabled' ) );
QBLS_UI::input(
	'limit_long_after',
	'Long lockout after',
	array(
		'type'   => 'number',
		'suffix' => 'lockouts',
		'help'   => 'Lockouts within 24 hours. Set 0 to turn long lockouts off.',
	)
);
QBLS_UI::input(
	'limit_long_hours',
	'Long lockout length',
	array(
		'type'    => 'number',
		'suffix'  => 'hours',
		'show_if' => 'limit_long_after!=0',
	)
);
QBLS_UI::textarea(
	'limit_instant',
	'Lock out at once for these usernames',
	array(
		'rows'        => 4,
		'mono'        => true,
		'placeholder' => "admin\nadministrator\nroot\ntest",
		'help'        => 'One per line. Anyone who tries one of these is locked out on the first try. Names that belong to a real account on this site are ignored, so you can\'t lock yourself out.',
	)
);
QBLS_UI::card_end();

QBLS_UI::card_start( 'Lockout message', 'What a locked-out visitor sees on the sign-in page.', array( 'show_if' => 'limit_enabled' ) );
QBLS_UI::textarea(
	'limit_message',
	'Custom message',
	array(
		'rows'        => 3,
		'placeholder' => 'Too many failed attempts. Please try again in {time}.',
		'help'        => 'Leave empty for the default. <code>{time}</code> becomes the time left, for example "18 minutes".',
	)
);
QBLS_UI::notice( 'Locked out yourself? Unlock from <a href="#/lockouts">Lockouts</a> on another connection, put your address on the allowlist, or add <code>define( \'QBLS_DISABLE\', true );</code> to wp-config.php to pause the plugin.', 'info' );
QBLS_UI::card_end();
