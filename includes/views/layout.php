<?php
/**
 * Admin app shell. Included from QBLS_Admin::render().
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$qbls_sections = array();
foreach ( QBLS_Admin::nav() as $qbls_group => $qbls_items ) {
	$qbls_sections = array_merge( $qbls_sections, array_keys( $qbls_items ) );
}
$qbls_status = QBLS_Admin::status();
?>
<div class="qbls-app" id="qbls-app">
	<aside class="qbls-side">
		<div class="qbls-brand">
			<?php echo wp_kses( QBLS_UI::logo( 34 ), QBLS_UI::svg_html() ); ?>
			<div class="qbls-brand-text">
				<strong>Knockgate</strong>
				<span>Login Security</span>
			</div>
		</div>

		<nav class="qbls-nav" aria-label="Knockgate">
			<?php foreach ( QBLS_Admin::nav() as $qbls_group => $qbls_items ) : ?>
				<div class="qbls-nav-group"><?php echo esc_html( $qbls_group ); ?></div>
				<?php foreach ( $qbls_items as $qbls_slug => $qbls_item ) : ?>
					<a href="#/<?php echo esc_attr( $qbls_slug ); ?>" data-nav="<?php echo esc_attr( $qbls_slug ); ?>">
						<?php echo wp_kses( QBLS_UI::icon( $qbls_item[1] ), QBLS_UI::icon_html() ); ?>
						<span><?php echo esc_html( $qbls_item[0] ); ?></span>
						<?php if ( ! empty( $qbls_item[3] ) && ! QBLS::has( $qbls_item[3] ) ) : ?>
							<em class="qbls-nav-pro">Pro</em>
						<?php endif; ?>
					</a>
				<?php endforeach; ?>
			<?php endforeach; ?>
		</nav>

		<div class="qbls-side-spacer"></div>
		<aside class="qbls-donate" aria-label="Support">
			<svg viewBox="0 0 20 20" width="16" height="16" aria-hidden="true"><path d="M3 6h11v5.5A4.5 4.5 0 0 1 9.5 16h-2A4.5 4.5 0 0 1 3 11.5z" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linejoin="round"/><path d="M14 8h1.5a2.5 2.5 0 0 1 0 5H14" fill="none" stroke="currentColor" stroke-width="1.8"/><path d="M6.5 2.5v1.5M9.5 2.5v1.5" stroke="currentColor" stroke-width="1.8" stroke-linecap="round"/></svg>
			<span><a href="<?php echo esc_url( QBLS_DONATE_URL ); ?>" target="_blank" rel="noopener noreferrer">Buy me a coffee</a></span>
		</aside>

		<div class="qbls-side-foot">
			<span>Version <?php echo esc_html( QBLS_VERSION ); ?></span>
			<a href="<?php echo esc_url( QBLS_PLUGIN_URL ); ?>" target="_blank" rel="noopener noreferrer">Plugin site</a>
		</div>
	</aside>

	<main class="qbls-main">
		<header class="qbls-topbar">
			<div class="qbls-topbar-title">
				<h1 id="qbls-title">Dashboard</h1>
				<p id="qbls-subtitle"></p>
			</div>
			<div class="qbls-topbar-actions">
				<?php if ( ! QBLS_Admin::is_site_page() ) : ?>
					<a class="qbls-pill is-<?php echo esc_attr( $qbls_status['tone'] ); ?>" id="qbls-status" href="#/lockouts" aria-live="polite"><span class="qbls-dot"></span><span class="qbls-pill-text"><?php echo esc_html( $qbls_status['text'] ); ?></span></a>
					<div class="qbls-quickmenu">
						<button type="button" class="qbls-btn qbls-btn-primary qbls-btn-quick" id="qbls-quick" aria-haspopup="menu" aria-expanded="false" aria-controls="qbls-quick-menu">
							<svg viewBox="0 0 20 20" width="16" height="16" aria-hidden="true"><path d="M11.5 2.5 4.5 11h5l-1 6.5 7-8.5h-5z" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linejoin="round"/></svg>
							Quick actions
							<svg class="qbls-caret" viewBox="0 0 20 20" width="14" height="14" aria-hidden="true"><path d="m6 8 4 4 4-4" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"/></svg>
						</button>
						<div class="qbls-menu" id="qbls-quick-menu" role="menu" hidden>
							<button type="button" role="menuitem" data-quick="block-ip">
								<span class="dashicons dashicons-dismiss" aria-hidden="true"></span>
								<span><strong>Block an address</strong><small>Lock out an IP for a while or for good</small></span>
							</button>
							<?php if ( QBLS::has( 'access' ) ) : ?>
								<button type="button" role="menuitem" data-quick="create-access">
									<span class="dashicons dashicons-admin-links" aria-hidden="true"></span>
									<span><strong>Create an access link</strong><small>Expiring sign-in for a helper or developer</small></span>
								</button>
							<?php endif; ?>
							<button type="button" role="menuitem" data-quick="preview">
								<span class="dashicons dashicons-visibility" aria-hidden="true"></span>
								<span><strong>Preview login page</strong><small>Opens in a new tab, you stay signed in</small></span>
							</button>
							<?php if ( QBLS::has( 'sessions' ) ) : ?>
								<button type="button" role="menuitem" data-quick="signout-all">
									<span class="dashicons dashicons-exit" aria-hidden="true"></span>
									<span><strong>Sign out everyone else</strong><small>Ends every session except yours</small></span>
								</button>
							<?php endif; ?>
						</div>
					</div>
				<?php else : ?>
					<button type="button" class="qbls-btn qbls-btn-primary" data-quick="preview">
						<span class="dashicons dashicons-visibility" aria-hidden="true"></span>
						Preview login page
					</button>
				<?php endif; ?>
			</div>
		</header>

		<div class="qbls-content">
			<?php
			foreach ( $qbls_sections as $qbls_slug ) {
				$qbls_feature = QBLS_Admin::section_feature( $qbls_slug );
				$qbls_file    = QBLS_Admin::section_file( $qbls_slug );
				echo '<section class="qbls-section" data-section="' . esc_attr( $qbls_slug ) . '" hidden>';
				if ( $qbls_feature && ! QBLS::has( $qbls_feature ) ) {
					QBLS_UI::pro_section( $qbls_feature );
				} elseif ( is_file( $qbls_file ) ) {
					require $qbls_file;
				} else {
					QBLS_UI::notice( 'This section is not available in this copy of the plugin.', 'warn' );
				}
				echo '</section>';
			}
			?>
		</div>
	</main>

	<div class="qbls-savebar" id="qbls-dirty" role="region" aria-label="Unsaved changes" hidden>
		<span class="qbls-savebar-text"><span class="dashicons dashicons-edit" aria-hidden="true"></span> You have unsaved changes</span>
		<span class="qbls-savebar-actions">
			<button type="button" class="qbls-btn qbls-btn-ghost-dark" id="qbls-discard">Discard</button>
			<button type="button" class="qbls-btn qbls-btn-primary" id="qbls-save">Save changes</button>
		</span>
	</div>

	<div class="qbls-toasts" id="qbls-toasts" aria-live="polite"></div>
</div>
