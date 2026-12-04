<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

QBLS_UI::card_start( 'Back up and move settings', 'Export to a file, or import a file from another site. Secret keys (CAPTCHA, social login, Slack, webhook) are never exported.' );
?>
<div class="qbls-row">
	<div class="qbls-row-text"><span class="qbls-row-title">Export settings</span><p class="qbls-help">Downloads a JSON file.</p></div>
	<div class="qbls-row-control qbls-right"><button type="button" class="qbls-btn" id="qbls-export"><span class="dashicons dashicons-download" aria-hidden="true"></span>Export</button></div>
</div>
<div class="qbls-row qbls-row-stack">
	<div class="qbls-row-text"><span class="qbls-row-title">Import settings</span><p class="qbls-help">Replaces the current settings with the ones in the file. Your own address is put on the allowlist if the file would block it.</p></div>
	<div class="qbls-row-control">
		<label class="qbls-drop" id="qbls-import-drop">
			<input type="file" accept=".json,application/json" id="qbls-import-file">
			<span class="qbls-drop-empty"><span class="dashicons dashicons-upload" aria-hidden="true"></span><strong>Choose a settings file</strong><small>or drop it here</small></span>
			<span class="qbls-drop-file" hidden><span class="dashicons dashicons-media-code" aria-hidden="true"></span><span class="qbls-drop-name"></span><button type="button" class="qbls-link" data-drop="change">Change</button><button type="button" class="qbls-link qbls-link-danger" data-drop="remove">Remove</button></span>
		</label>
		<p class="qbls-mt"><button type="button" class="qbls-btn qbls-btn-primary" id="qbls-import" disabled>Import</button></p>
	</div>
</div>
<?php
QBLS_UI::card_end();

QBLS_UI::card_start( 'Locked out of your own site?', 'Three ways back in, from the gentlest.' );
?>
<ol class="qbls-steps">
	<li>Wait for the lockout to end, or sign in from another connection (for example your phone on mobile data) and unlock your address under <a href="#/lockouts">Lockouts</a>.</li>
	<li>Put your address on the allowlist ahead of time: your address right now is <code><?php echo esc_html( QBLS_IP::get() ); ?></code>.</li>
	<li>Pause the whole plugin by adding this line to <code>wp-config.php</code>, then remove it once you are back in:<br><code>define( 'QBLS_DISABLE', true );</code></li>
</ol>
<?php
QBLS_UI::card_end();

QBLS_UI::card_start( 'Reset and remove' );
?>
<div class="qbls-row">
	<div class="qbls-row-text"><span class="qbls-row-title">Reset all settings</span><p class="qbls-help">Puts every setting back to its default. Secret keys, the activity log, two-factor setups and access links are kept.</p></div>
	<div class="qbls-row-control qbls-right"><button type="button" class="qbls-btn qbls-btn-danger" id="qbls-reset">Reset settings</button></div>
</div>
<?php
QBLS_UI::toggle( 'delete_data', 'Delete all data when the plugin is deleted', array( 'help' => 'When on, deleting the plugin from the Plugins screen also removes its settings, tables, the activity log, two-factor setups and temporary users\' access. Leave off if you plan to reinstall.' ) );
do_action( 'qbls_tools_toggles' );
QBLS_UI::card_end();
