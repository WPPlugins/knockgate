<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$qbls_saved = sanitize_key( (string) QBLS_Settings::get( 'captcha_provider' ) );
if ( '' !== $qbls_saved && 'off' !== $qbls_saved && '' === QBLS_Captcha::provider() ) {
	$qbls_names = array(
		'turnstile' => 'Cloudflare Turnstile',
		'hcaptcha'  => 'hCaptcha',
	);
	$qbls_name  = $qbls_names[ $qbls_saved ] ?? 'The CAPTCHA service you chose';
	QBLS_UI::notice(
		'<strong>No CAPTCHA is running right now.</strong> ' . esc_html( $qbls_name ) . ( QBLS::pro_installed() ? ' needs an active Knockgate Pro license.' : ' needs Knockgate Pro.' ) . ' Pick Google reCAPTCHA below, or activate Pro to use it again. Its keys stay saved.',
		'warn'
	);
}

$qbls_choices = (array) apply_filters(
	'qbls_captcha_choices',
	array(
		'off'        => array( 'Off', 'No CAPTCHA on any form.', 'dismiss' ),
		'recaptcha2' => array( 'reCAPTCHA v2', 'Google\'s "I\'m not a robot" box.', 'yes-alt' ),
		'recaptcha3' => array( 'reCAPTCHA v3', 'Invisible. Google scores each visit.', 'visibility' ),
	)
);

QBLS_UI::card_start( 'CAPTCHA service', 'A quick human check on sign-in and other forms stops bots before they can guess a single password.' );
QBLS_UI::choices( 'captcha_provider', '', $qbls_choices, array( 'cols' => 3 ) );
QBLS_UI::notice( 'Visitors\' browsers load the chosen service\'s script on the forms you pick below, and the answer is checked with that service when the form is sent. Mention it in your privacy policy.', 'info', array( 'show_if' => 'captcha_provider!=off' ) );
QBLS_UI::card_end();

if ( ! QBLS::has( 'captcha_more' ) ) {
	QBLS_UI::pro_card( 'captcha_more' );
}

$qbls_keys = array(
	'recaptcha2' => array(
		'title' => 'reCAPTCHA v2 keys',
		'help'  => 'In the <a href="https://www.google.com/recaptcha/admin/create" target="_blank" rel="noopener noreferrer">reCAPTCHA admin console</a> create a key of type <strong>Challenge (v2), "I\'m not a robot" Checkbox</strong> for this domain. v3 keys do not work here.',
	),
	'recaptcha3' => array(
		'title' => 'reCAPTCHA v3 keys',
		'help'  => 'In the <a href="https://www.google.com/recaptcha/admin/create" target="_blank" rel="noopener noreferrer">reCAPTCHA admin console</a> create a key of type <strong>Score based (v3)</strong> for this domain. v2 keys do not work here.',
	),
);

foreach ( $qbls_keys as $qbls_p => $qbls_info ) {
	QBLS_UI::card_start( $qbls_info['title'], $qbls_info['help'], array( 'show_if' => 'captcha_provider=' . $qbls_p ) );
	QBLS_UI::input(
		'captcha_' . $qbls_p . '_site',
		'Site key',
		array(
			'wide'        => true,
			'placeholder' => 'Public key shown in the page',
		)
	);
	QBLS_UI::input(
		'captcha_' . $qbls_p . '_secret',
		'Secret key',
		array(
			'type'        => 'password',
			'wide'        => true,
			'placeholder' => 'Private key, kept on the server',
		)
	);
	?>
	<div class="qbls-row">
		<div class="qbls-row-text"><span class="qbls-row-title">Check the secret key</span><p class="qbls-help">Asks the service whether it accepts the secret key you typed (or the saved one). Save your settings after a good result.</p></div>
		<div class="qbls-row-control qbls-right"><button type="button" class="qbls-btn" data-qbls-captcha-test="<?php echo esc_attr( $qbls_p ); ?>"><span class="dashicons dashicons-yes-alt" aria-hidden="true"></span>Test key</button></div>
	</div>
	<?php
	QBLS_UI::card_end();
}
do_action( 'qbls_view_captcha_keys' );

QBLS_UI::card_start( 'Where to show it', 'Pick the forms that get the check.', array( 'show_if' => 'captcha_provider!=off' ) );
QBLS_UI::tags(
	'captcha_forms',
	'Forms',
	QBLS_Captcha::form_options(),
	array( 'empty' => 'No forms chosen' )
);
QBLS_UI::toggle(
	'captcha_skip_allowed',
	'Skip for allowlisted addresses',
	array( 'help' => 'Addresses on the allowlist under <a href="#/firewall">IP Rules</a> never see the check.' )
);
do_action( 'qbls_view_captcha_forms' );
QBLS_UI::card_end();

if ( ! QBLS::has( 'captcha_forms' ) ) {
	QBLS_UI::pro_card( 'captcha_forms', array( 'show_if' => 'captcha_provider!=off' ) );
}

QBLS_UI::card_start( 'Behaviour', '', array( 'show_if' => 'captcha_provider!=off' ) );
QBLS_UI::select(
	'captcha_theme',
	'Widget theme',
	array(
		'auto'  => 'Automatic',
		'light' => 'Light',
		'dark'  => 'Dark',
	),
	array(
		'show_if' => 'captcha_provider!=recaptcha3',
		'help'    => 'Automatic follows the visitor\'s light or dark setting where the service supports it, and uses light otherwise.',
	)
);
QBLS_UI::input(
	'captcha_score',
	'Lowest score to let through',
	array(
		'type'    => 'number',
		'suffix'  => '/ 100',
		'show_if' => 'captcha_provider=recaptcha3',
		'help'    => 'Google rates each visit from 0 (likely a bot) to 100 (likely a person). 50 is Google\'s own suggestion. Raise it if bots still get through.',
	)
);
QBLS_UI::toggle(
	'captcha_fail_open',
	'Let people in if the service is down',
	array( 'help' => 'When the CAPTCHA service can\'t be reached, the form works without the check (and the event is logged) so nobody is locked out. Turn off to block instead.' )
);
QBLS_UI::card_end();
