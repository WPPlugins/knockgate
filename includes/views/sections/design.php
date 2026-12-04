<?php
/**
 * Login Page section: template gallery, branding, colours, texts and a live preview.
 *
 * Add-ons add rows and cards through the qbls_view_design_* actions.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$qbls_templates = QBLS_Design::templates();
$qbls_current   = QBLS_Design::template();
$qbls_missing   = QBLS_Design::template_missing();
$qbls_vars      = $qbls_templates[ $qbls_current ]['vars'];
$qbls_preview   = QBLS_Design::preview_url();
?>
<div class="qbls-design" id="qbls-design">
	<div class="qbls-design-controls">
		<?php
		do_action( 'qbls_design_notices' );

		QBLS_UI::card_start(
			'Login page design',
			'Restyles wp-login.php: sign in, lost password, registration, two-factor and password screens. When this is off, WordPress keeps its own look and the parts this plugin adds to the form are styled to match it.',
			array( 'tools' => '<button type="button" class="qbls-btn qbls-btn-ghost" id="qbls-design-reset"><span class="dashicons dashicons-image-rotate" aria-hidden="true"></span>Reset design</button>' )
		);
		QBLS_UI::toggle( 'design_on', 'Use a custom design', array( 'help' => 'Changes show in the preview right away. Visitors see them after you save.' ) );
		QBLS_UI::card_end();

		QBLS_UI::card_start( 'Template', 'Pick a starting point. Everything below adjusts it further, and empty colours keep the template\'s own.' );
		if ( $qbls_missing ) {
			QBLS_UI::notice( 'The saved template is not available right now, so the login page uses Classic. Your choice is kept. Pick a template below to replace it.', 'info' );
		}
		echo '<div class="qbls-tpls" role="radiogroup" aria-label="Template">';
		foreach ( $qbls_templates as $qbls_key => $qbls_tpl ) {
			printf(
				'<label class="qbls-tpl"><input type="radio" name="qbls-design-template" value="%1$s" data-setting="design_template"%2$s><span class="qbls-tpl-body"><span class="qbls-tpl-thumb qbls-tt-%1$s" aria-hidden="true"><span class="qbls-tm"><span class="qbls-tm-logo"></span><span class="qbls-tm-field"></span><span class="qbls-tm-field"></span><span class="qbls-tm-btn"></span></span></span><span class="qbls-tpl-text"><strong>%3$s</strong><small>%4$s</small></span></span></label>',
				esc_attr( $qbls_key ),
				$qbls_missing ? '' : checked( $qbls_current, $qbls_key, false ),
				esc_html( $qbls_tpl['label'] ),
				esc_html( $qbls_tpl['desc'] )
			);
		}
		echo '</div>';
		QBLS_UI::card_end();
		do_action( 'qbls_view_design_templates' );
		if ( ! QBLS::has( 'designs' ) ) {
			QBLS_UI::pro_card( 'designs' );
		}

		QBLS_UI::card_start( 'Branding', 'Your logo and the words in the browser tab.' );
		QBLS_Design::image_picker( 'design_logo', 'Logo', 'Shown above the form. Without one, the site icon is used, or else the site name as text. SVG, PNG or WebP with a transparent background works best.' );
		QBLS_UI::input(
			'design_logo_width',
			'Logo width',
			array(
				'type'   => 'number',
				'suffix' => 'px',
				'min'    => 24,
				'max'    => 400,
				'help'   => 'The height follows the image\'s proportions.',
			)
		);
		QBLS_UI::input(
			'design_logo_url',
			'Logo link',
			array(
				'type'        => 'url',
				'placeholder' => home_url( '/' ),
				'help'        => 'Where the logo goes when clicked. Empty means your home page.',
			)
		);
		QBLS_UI::input(
			'design_title',
			'Browser tab title',
			array(
				'placeholder' => wp_strip_all_tags( (string) get_bloginfo( 'name' ) ),
				'help'        => 'Tabs read "Log In &lsaquo; this title". Empty means the site name.',
			)
		);
		QBLS_UI::card_end();

		QBLS_UI::card_start( 'Colours', 'Empty fields use the template\'s colours, shown as hints.' );
		QBLS_UI::color(
			'design_bg',
			'Page background',
			array(
				'placeholder' => $qbls_vars['bg'],
				'fallback'    => $qbls_vars['bg'],
			)
		);
		QBLS_UI::color(
			'design_bg2',
			'Second background colour',
			array(
				'placeholder' => $qbls_vars['bg2'],
				'fallback'    => $qbls_vars['bg2'],
				'help'        => 'Blends with the page background into a gradient.',
			)
		);
		QBLS_UI::select(
			'design_bg_angle',
			'Gradient direction',
			array(
				'auto' => 'Template default',
				'0'    => 'Upward (0°)',
				'45'   => 'Up and right (45°)',
				'90'   => 'Left to right (90°)',
				'135'  => 'Down and right (135°)',
				'160'  => 'Down, slightly right (160°)',
				'180'  => 'Downward (180°)',
				'225'  => 'Down and left (225°)',
				'270'  => 'Right to left (270°)',
				'315'  => 'Up and left (315°)',
			)
		);
		do_action( 'qbls_view_design_background' );
		$qbls_colors = array(
			'design_card'         => array( 'Card', 'card', 'The box around the form.' ),
			'design_text'         => array( 'Text', 'text', '' ),
			'design_muted'        => array( 'Secondary text', 'muted', 'Hints, links under the form and small print.' ),
			'design_accent'       => array( 'Buttons and focus', 'accent', 'The sign-in button and the ring around the active field.' ),
			'design_accent_text'  => array( 'Button text', 'accent_text', '' ),
			'design_link'         => array( 'Links', 'link', '' ),
			'design_field_bg'     => array( 'Field background', 'field_bg', '' ),
			'design_field_border' => array( 'Field border', 'field_border', '' ),
		);
		foreach ( $qbls_colors as $qbls_key => $qbls_c ) {
			QBLS_UI::color(
				$qbls_key,
				$qbls_c[0],
				array(
					'placeholder' => $qbls_vars[ $qbls_c[1] ],
					'fallback'    => $qbls_vars[ $qbls_c[1] ],
					'help'        => $qbls_c[2],
				)
			);
		}
		QBLS_UI::card_end();

		do_action( 'qbls_view_design_typography' );
		if ( ! QBLS::has( 'fonts' ) ) {
			QBLS_UI::pro_card( 'fonts' );
		}

		do_action( 'qbls_view_design_layout' );

		QBLS_UI::card_start( 'Texts', 'Words around the form. Links, <strong>bold</strong> and <em>italic</em> are allowed in the message and footer.' );
		QBLS_UI::input( 'design_heading', 'Heading above the form', array( 'placeholder' => 'Welcome back' ) );
		QBLS_UI::textarea(
			'design_message',
			'Welcome message',
			array(
				'rows'        => 3,
				'placeholder' => 'Sign in to manage your site.',
			)
		);
		QBLS_UI::textarea(
			'design_footer',
			'Footer text',
			array(
				'rows'        => 2,
				'placeholder' => 'Need help? Write to support@example.com',
				'help'        => 'Shown under the form on every login screen.',
			)
		);
		QBLS_UI::card_end();

		QBLS_UI::card_start( 'Visibility', 'Hide the parts you don\'t need.' );
		QBLS_UI::toggle( 'design_hide_backlink', 'Hide "Go to site"', array( 'help' => 'The link back to the home page under the form.' ) );
		QBLS_UI::toggle( 'design_hide_lostpw', 'Hide "Lost your password?"', array( 'help' => 'Only hides the link. The lost password screen still works for anyone who opens it.' ) );
		QBLS_UI::toggle( 'design_hide_language', 'Hide the language switcher', array( 'help' => 'Shown by WordPress when more than one language is installed.' ) );
		QBLS_UI::toggle( 'design_remember', 'Tick "Remember Me" by default', array( 'help' => 'Visitors stay signed in for 14 days unless they untick it.' ) );
		QBLS_UI::card_end();

		do_action( 'qbls_view_design_css' );
		?>
	</div>

	<aside class="qbls-design-preview" aria-label="Live preview">
		<section class="qbls-card qbls-preview-card">
			<header class="qbls-card-head">
				<div>
					<h2>Live preview</h2>
					<p class="qbls-desc">Unsaved changes show here as you make them.</p>
				</div>
				<div class="qbls-device" role="group" aria-label="Preview size">
					<button type="button" class="is-active" data-device="desktop" aria-pressed="true"><span class="dashicons dashicons-desktop" aria-hidden="true"></span>Desktop</button>
					<button type="button" data-device="mobile" aria-pressed="false"><span class="dashicons dashicons-smartphone" aria-hidden="true"></span>Mobile</button>
				</div>
			</header>
			<div class="qbls-preview-stage" data-device="desktop">
				<div class="qbls-preview-frame">
					<iframe title="Login page preview" data-src="<?php echo esc_url( $qbls_preview ); ?>" tabindex="-1"></iframe>
					<div class="qbls-preview-loading"><span class="qbls-spinner"></span>Loading preview</div>
				</div>
			</div>
			<div class="qbls-preview-foot">
				<a href="<?php echo esc_url( $qbls_preview ); ?>" target="_blank" rel="noopener noreferrer">Open the saved design in a new tab</a>
				<button type="button" class="qbls-link" id="qbls-preview-reload">Reload</button>
			</div>
		</section>
	</aside>
</div>
