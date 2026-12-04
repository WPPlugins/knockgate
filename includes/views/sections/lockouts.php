<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
?>
<section class="qbls-card">
	<header class="qbls-card-head">
		<div>
			<h2>Locked out now</h2>
			<p class="qbls-desc">Addresses that can't sign in until their lockout ends. Unlock one if it is a real person.</p>
		</div>
		<div class="qbls-head-tools">
			<button type="button" class="qbls-btn" id="qbls-lock-new"><span class="dashicons dashicons-plus-alt2" aria-hidden="true"></span>Block an address</button>
			<button type="button" class="qbls-btn" id="qbls-unlock-all">Unlock all</button>
		</div>
	</header>
	<div class="qbls-card-body qbls-flush">
		<div id="qbls-lockouts"><p class="qbls-empty">Loading…</p></div>
	</div>
</section>

<section class="qbls-card">
	<header class="qbls-card-head">
		<div>
			<h2>Allowlist and blocklist</h2>
			<p class="qbls-desc">Edit both lists under <a href="#/firewall">IP Rules</a>. Your address right now is <code><?php echo esc_html( QBLS_IP::get() ); ?></code>.</p>
		</div>
		<div class="qbls-head-tools">
			<button type="button" class="qbls-btn" id="qbls-allow-me"><span class="dashicons dashicons-yes" aria-hidden="true"></span>Allow my address</button>
		</div>
	</header>
	<div class="qbls-card-body">
		<div class="qbls-two">
			<div><h3 class="qbls-subhead">Always allowed</h3><ul class="qbls-iplist" id="qbls-allow-list"></ul></div>
			<div><h3 class="qbls-subhead">Always blocked</h3><ul class="qbls-iplist" id="qbls-deny-list"></ul></div>
		</div>
	</div>
</section>
