<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
?>
<section class="qbls-card">
	<header class="qbls-card-head">
		<div>
			<h2>Activity log</h2>
			<p class="qbls-desc">Kept for <?php echo esc_html( (string) min( QBLS_Log::max_days(), (int) QBLS_Settings::get( 'log_days' ) ) ); ?> days. Passwords and codes are never recorded.</p>
		</div>
		<div class="qbls-head-tools">
			<?php do_action( 'qbls_activity_tools' ); ?>
		</div>
	</header>
	<div class="qbls-card-body">
		<div class="qbls-filters">
			<select class="qbls-input" id="qbls-log-group" aria-label="Show">
				<?php foreach ( QBLS_Log::groups() as $qbls_key => $qbls_label ) : ?>
					<option value="<?php echo esc_attr( $qbls_key ); ?>"><?php echo esc_html( $qbls_label ); ?></option>
				<?php endforeach; ?>
			</select>
			<input type="search" class="qbls-input" id="qbls-log-search" placeholder="Search user, address or details" aria-label="Search the log">
			<button type="button" class="qbls-btn" id="qbls-log-refresh"><span class="dashicons dashicons-update" aria-hidden="true"></span>Refresh</button>
		</div>
	</div>
	<div class="qbls-card-body qbls-flush">
		<div id="qbls-log"><p class="qbls-empty">Loading…</p></div>
		<div class="qbls-pager" id="qbls-log-pager" hidden>
			<button type="button" class="qbls-btn" data-page="prev">Newer</button>
			<span id="qbls-log-pageinfo"></span>
			<button type="button" class="qbls-btn" data-page="next">Older</button>
		</div>
	</div>
</section>

<?php
QBLS_UI::card_start( 'Log settings', 'What is recorded and for how long.' );
QBLS_UI::input(
	'log_days',
	'Keep entries for',
	array(
		'type'   => 'number',
		'suffix' => 'days',
		'help'   => 'Older entries are removed once a day. Up to ' . QBLS_Log::max_days() . ' days.',
	)
);
QBLS_UI::toggle( 'log_success', 'Record successful sign-ins', array( 'help' => 'Failures, lockouts and account changes are always recorded.' ) );
QBLS_UI::toggle( 'log_logout', 'Record sign-outs' );
?>
<div class="qbls-row">
	<div class="qbls-row-text"><span class="qbls-row-title">Empty the log</span><p class="qbls-help">Deletes every entry now. Lockouts are not affected.</p></div>
	<div class="qbls-row-control qbls-right"><button type="button" class="qbls-btn qbls-btn-danger" id="qbls-log-clear">Empty the log</button></div>
</div>
<?php
QBLS_UI::card_end();

if ( ! QBLS::has( 'log_long' ) ) {
	QBLS_UI::pro_card( 'log_long' );
}
