<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
if ( QBLS_Settings::network_active() && ! QBLS::pro_installed() ) {
	QBLS_UI::notice( 'Knockgate is on for the whole network. Each site keeps its own rules and log on its own screen.', 'info' );
}
do_action( 'qbls_dashboard_notices' );
?>
<div class="qbls-stats" id="qbls-stats">
	<div class="qbls-stat"><span class="qbls-stat-icon is-ok"><span class="dashicons dashicons-yes" aria-hidden="true"></span></span><div><span class="qbls-stat-label">Sign-ins today</span><strong data-stat="signins">&nbsp;</strong><small>Successful, all methods</small></div></div>
	<div class="qbls-stat"><span class="qbls-stat-icon is-err"><span class="dashicons dashicons-no-alt" aria-hidden="true"></span></span><div><span class="qbls-stat-label">Failed today</span><strong data-stat="failed">&nbsp;</strong><small>Passwords, codes and CAPTCHAs</small></div></div>
	<div class="qbls-stat"><span class="qbls-stat-icon is-warn"><span class="dashicons dashicons-lock" aria-hidden="true"></span></span><div><span class="qbls-stat-label">Locked out now</span><strong data-stat="locked">&nbsp;</strong><small data-stat="blocked">&nbsp;</small></div></div>
	<div class="qbls-stat"><span class="qbls-stat-icon is-info"><span class="dashicons dashicons-smartphone" aria-hidden="true"></span></span><div><span class="qbls-stat-label">Two-factor</span><strong data-stat="coverage">&nbsp;</strong><small data-stat="coverage-admins">&nbsp;</small></div></div>
</div>

<?php
QBLS_UI::card_start( 'Last 14 days', 'Successful sign-ins compared with failures and blocks.', array( 'id' => 'qbls-chart-card' ) );
?>
<div class="qbls-chart" id="qbls-chart" role="img" aria-label="Sign-ins per day"></div>
<div class="qbls-legend">
	<span><i class="is-ok"></i>Sign-ins</span>
	<span><i class="is-err"></i>Failures</span>
	<span><i class="is-warn"></i>Lockouts and blocks</span>
</div>
<?php
QBLS_UI::card_end();

QBLS_UI::card_start( 'Security checklist', 'What is protected and what still needs a look.' );
echo '<ul class="qbls-checklist" id="qbls-checklist"><li class="qbls-empty">Loading…</li></ul>';
QBLS_UI::card_end();

QBLS_UI::card_start(
	'Recent activity',
	'The latest events from the activity log.',
	array(
		'flush' => true,
		'tools' => '<a class="qbls-btn" href="#/activity">View all</a>',
	)
);
echo '<div id="qbls-recent"><p class="qbls-empty">Loading…</p></div>';
QBLS_UI::card_end();
