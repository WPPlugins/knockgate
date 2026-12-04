<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

QBLS_UI::card_start( 'Password rules', 'Checked whenever a password is set or changed: on the Profile screen, the password reset form and WooCommerce account forms. Existing passwords keep working until they are changed.' );
QBLS_UI::toggle(
	'pw_policy',
	'Enforce password rules',
	array( 'help' => 'Weak passwords are refused with a clear message saying which rule they miss.' )
);
QBLS_UI::tags(
	'pw_roles',
	'Apply the rules to',
	QBLS_Settings::role_options(),
	array(
		'show_if' => 'pw_policy',
		'help'    => 'Leave empty for everyone.',
	)
);
QBLS_UI::input(
	'pw_min_length',
	'Minimum length',
	array(
		'type'    => 'number',
		'min'     => 6,
		'max'     => 64,
		'suffix'  => 'characters',
		'show_if' => 'pw_policy',
		'help'    => 'Length matters most. 12 or more is a good default; a passphrase of four random words is long and easy to remember.',
	)
);
QBLS_UI::toggle(
	'pw_block_common',
	'Block common passwords',
	array(
		'show_if' => 'pw_policy',
		'help'    => 'Refuses about 200 of the most used passwords, also with numbers or symbols added at the end (like <code>qwerty2024!</code>).',
	)
);
do_action( 'qbls_view_passwords_rules' );
QBLS_UI::card_end();

if ( ! QBLS::has( 'pw_advanced' ) ) {
	QBLS_UI::pro_card( 'pw_advanced' );
}

do_action( 'qbls_view_passwords_cards' );

if ( ! QBLS::has( 'force_pw' ) ) {
	QBLS_UI::pro_card( 'force_pw' );
}
