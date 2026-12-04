<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

QBLS_UI::card_start( 'Two-factor sign-in', 'After the password, people confirm it is really them with a one-time code. Each person turns it on from their own <strong>Profile</strong> page.' );
QBLS_UI::toggle(
	'twofa_enabled',
	'Turn on two-factor sign-in',
	array( 'help' => 'When off, nobody is asked for a code, not even people who set it up. Their methods stay saved for when you turn it back on.' )
);
do_action( 'qbls_view_twofactor_main' );
QBLS_UI::card_end();

if ( ! QBLS::has( 'totp' ) ) {
	QBLS_UI::pro_card( 'totp', array( 'show_if' => 'twofa_enabled' ) );
}

QBLS_UI::card_start( 'Required roles', 'Make two-factor sign-in compulsory for accounts that can change the site.', array( 'show_if' => 'twofa_enabled' ) );
QBLS_UI::tags(
	'twofa_roles',
	'Require two-factor for',
	QBLS_Settings::role_options(),
	array( 'help' => 'Leave empty to keep two-factor optional for everyone.' . ( QBLS::has( 'require_app' ) ? '' : ' Until people in these roles turn on a method themselves, a code is emailed to them at every sign-in.' ) . ' On multisite, Administrator also covers network administrators.' )
);
do_action( 'qbls_view_twofactor_required' );
QBLS_UI::card_end();

if ( ! QBLS::has( 'require_app' ) ) {
	QBLS_UI::pro_card( 'require_app', array( 'show_if' => 'twofa_enabled' ) );
}

QBLS_UI::card_start( 'Codes', 'How long codes last and how often people are asked.', array( 'show_if' => 'twofa_enabled' ) );
QBLS_UI::select(
	'twofa_email_digits',
	'Email code length',
	array(
		'6' => '6 digits',
		'8' => '8 digits',
	)
);
QBLS_UI::input(
	'twofa_email_minutes',
	'Email codes work for',
	array(
		'type'   => 'number',
		'min'    => 2,
		'max'    => 60,
		'suffix' => 'minutes',
	)
);
QBLS_UI::input(
	'twofa_resend_seconds',
	'Wait before another email code',
	array(
		'type'   => 'number',
		'min'    => 15,
		'max'    => 600,
		'suffix' => 'seconds',
		'help'   => 'Stops the "Send the code again" link from flooding an inbox.',
	)
);
QBLS_UI::input(
	'twofa_max_tries',
	'Wrong codes allowed',
	array(
		'type' => 'number',
		'min'  => 1,
		'max'  => 20,
		'help' => 'After this many wrong codes the person starts again from the password. Every wrong code also counts toward <strong>Login Limits</strong>.',
	)
);
do_action( 'qbls_view_twofactor_codes' );
QBLS_UI::card_end();

QBLS_UI::card_start( 'Other ways in', 'Sign-ins that do not go through the login form.', array( 'show_if' => 'twofa_enabled' ) );
QBLS_UI::toggle(
	'twofa_block_api',
	'Block password sign-in through XML-RPC and the REST API',
	array( 'help' => 'For people with two-factor on, a password alone could otherwise still open the account through these interfaces. Application passwords keep working, so apps and integrations should use those.' )
);
do_action( 'qbls_view_twofactor_other' );
QBLS_UI::card_end();

$qbls_coverage = QBLS_Two_Factor::coverage();
?>
<section class="qbls-card" data-show-if="twofa_enabled">
	<header class="qbls-card-head">
		<div>
			<h2>Who has it on</h2>
			<p class="qbls-desc">People who turned on two-factor sign-in, by role. The <strong>Two-factor</strong> column on the Users screen shows each person.</p>
		</div>
		<a class="qbls-btn" href="<?php echo esc_url( admin_url( 'users.php' ) ); ?>">Open Users</a>
	</header>
	<div class="qbls-card-body qbls-flush">
		<?php if ( ! $qbls_coverage ) : ?>
			<p class="qbls-empty">No users yet.</p>
		<?php else : ?>
			<table class="qbls-table">
				<thead>
					<tr>
						<th scope="col">Role</th>
						<th scope="col">People</th>
						<th scope="col">Two-factor on</th>
						<th scope="col">Status</th>
					</tr>
				</thead>
				<tbody>
					<?php foreach ( $qbls_coverage as $qbls_row ) : ?>
						<?php
						$qbls_pct = $qbls_row['total'] ? (int) round( $qbls_row['on'] / $qbls_row['total'] * 100 ) : 0;
						if ( $qbls_row['required'] ) {
							$qbls_badge = $qbls_row['on'] >= $qbls_row['total'] ? array( 'Required, all set', 'ok' ) : array( 'Required', 'warn' );
						} else {
							$qbls_badge = array( 'Optional', 'muted' );
						}
						?>
						<tr>
							<td><?php echo esc_html( $qbls_row['name'] ); ?></td>
							<td><?php echo esc_html( number_format_i18n( $qbls_row['total'] ) ); ?></td>
							<td><?php echo esc_html( number_format_i18n( $qbls_row['on'] ) . ' (' . $qbls_pct . '%)' ); ?></td>
							<td><span class="qbls-badge qbls-badge-<?php echo esc_attr( $qbls_badge[1] ); ?>"><?php echo esc_html( $qbls_badge[0] ); ?></span></td>
						</tr>
					<?php endforeach; ?>
				</tbody>
			</table>
		<?php endif; ?>
	</div>
</section>
<?php
QBLS_UI::notice( '<strong>Locked out of your own account?</strong> Another administrator can turn two-factor off for you on your user screen. If nobody else can sign in, add <code>define( \'QBLS_DISABLE\', true );</code> to wp-config.php, sign in, fix the settings, then remove the line.', 'tip' );
