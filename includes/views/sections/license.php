<?php
/**
 * Pro Plans: what the Pro add-on adds, plan by plan. The add-on replaces this section with its License screen.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$qbls_plans = array(
	'basic'        => array(
		'Basic',
		'Login designs, authenticator apps and stronger passwords.',
		array( 'designs', 'fonts', 'totp', 'captcha_more', 'pw_advanced', 'log_long' ),
		'Everything in this free plugin, plus:',
	),
	'professional' => array(
		'Professional',
		'Country rules, every alert, sessions and more forms.',
		array( 'country', 'alerts_more', 'sessions', 'new_device', 'captcha_forms', 'force_pw' ),
		'Everything in Basic, plus:',
	),
	'business'     => array(
		'Business',
		'Social login, access links and network mode.',
		array( 'social', 'access', 'network' ),
		'Everything in Professional, plus:',
	),
);
?>
<div class="qbls-plans">
	<?php foreach ( $qbls_plans as $qbls_plan => $qbls_def ) : ?>
		<section class="qbls-card qbls-plan<?php echo 'professional' === $qbls_plan ? ' is-popular' : ''; ?>">
			<header class="qbls-card-head">
				<div>
					<h2><?php echo esc_html( $qbls_def[0] ); ?></h2>
					<p class="qbls-desc"><?php echo esc_html( $qbls_def[1] ); ?></p>
				</div>
				<?php if ( 'professional' === $qbls_plan ) : ?>
					<span class="qbls-badge qbls-badge-pro">Most popular</span>
				<?php endif; ?>
			</header>
			<div class="qbls-card-body">
				<p class="qbls-help"><?php echo esc_html( $qbls_def[3] ); ?></p>
				<ul class="qbls-pro-list">
					<?php foreach ( $qbls_def[2] as $qbls_feature ) : ?>
						<li><?php echo esc_html( QBLS_UI::pro_info( $qbls_feature )[0] ); ?></li>
					<?php endforeach; ?>
				</ul>
			</div>
		</section>
	<?php endforeach; ?>
</div>

<?php QBLS_UI::card_start( 'How Pro works', 'Pro is a separate add-on that works next to this plugin. Your settings stay in place.' ); ?>
<ul class="qbls-pro-list">
	<li>Plans for 1, 3 or 10 sites, or unlimited sites, billed yearly or once for life.</li>
	<li>If you stop paying for a yearly plan, Pro keeps working. Only updates and support stop.</li>
	<li>Local and staging copies of your site never use up a site.</li>
	<li>14-day money-back guarantee, and you can upgrade any time by paying only the difference.</li>
</ul>
<p class="qbls-pro-cta"><a class="qbls-btn qbls-btn-primary" href="<?php echo esc_url( QBLS::plans_url() ); ?>" target="_blank" rel="noopener noreferrer">See plans and prices</a></p>
<?php
QBLS_UI::card_end();
