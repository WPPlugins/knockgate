<?php
/**
 * Admin UI components. Settings render as rows: label and help on the left, control on the right
 * (or below for wide controls). Every control carries data-setting="key"; admin.js saves them over AJAX.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class QBLS_UI {

	private static function value( $key ) {
		$all = QBLS_Settings::for_js();
		return $all[ $key ] ?? '';
	}

	private static function attrs( array $attrs ) {
		$out = '';
		foreach ( $attrs as $name => $value ) {
			if ( null === $value || false === $value ) {
				continue;
			}
			$out .= true === $value ? ' ' . esc_attr( $name ) : sprintf( ' %s="%s"', esc_attr( $name ), esc_attr( $value ) );
		}
		return $out;
	}

	private static function control_html() {
		$common = array(
			'class'        => true,
			'id'           => true,
			'data-setting' => true,
		);
		return array(
			'div'   => array( 'class' => true ),
			'span'  => array( 'class' => true ),
			'input' => $common + array(
				'type'         => true,
				'value'        => true,
				'placeholder'  => true,
				'min'          => true,
				'max'          => true,
				'step'         => true,
				'disabled'     => true,
				'autocomplete' => true,
				'spellcheck'   => true,
			),
		);
	}

	public static function svg_html() {
		return array(
			'svg'  => array(
				'class'       => true,
				'viewbox'     => true,
				'width'       => true,
				'height'      => true,
				'aria-hidden' => true,
				'fill'        => true,
			),
			'rect' => array(
				'x'      => true,
				'y'      => true,
				'width'  => true,
				'height' => true,
				'rx'     => true,
				'fill'   => true,
			),
			'path' => array(
				'd'               => true,
				'fill'            => true,
				'stroke'          => true,
				'stroke-width'    => true,
				'stroke-linecap'  => true,
				'stroke-linejoin' => true,
				'fill-rule'       => true,
			),
			'circle' => array(
				'cx'   => true,
				'cy'   => true,
				'r'    => true,
				'fill' => true,
			),
		);
	}

	public static function icon_html() {
		return array(
			'span' => array(
				'class'       => true,
				'aria-hidden' => true,
			),
		);
	}

	public static function kses() {
		return array(
			'code'   => array(),
			'strong' => array(),
			'em'     => array(),
			'br'     => array(),
			'a'      => array(
				'href'   => true,
				'target' => true,
				'rel'    => true,
			),
		);
	}

	private static function row_start( $id, $label, $args, $stack = false, $extra_class = '' ) {
		printf(
			'<div class="qbls-row%s%s"%s><div class="qbls-row-text"><label class="qbls-row-title" for="%s">%s</label>',
			$stack ? ' qbls-row-stack' : '',
			$extra_class ? ' ' . esc_attr( $extra_class ) : '',
			empty( $args['show_if'] ) ? '' : ' data-show-if="' . esc_attr( $args['show_if'] ) . '"',
			esc_attr( $id ),
			esc_html( $label )
		);
		if ( ! empty( $args['help'] ) ) {
			echo '<p class="qbls-help">' . wp_kses( $args['help'], self::kses() ) . '</p>';
		}
		if ( ! empty( $args['warn'] ) ) {
			echo '<p class="qbls-warn-text"><span class="dashicons dashicons-warning" aria-hidden="true"></span>' . wp_kses( $args['warn'], self::kses() ) . '</p>';
		}
		echo '</div><div class="qbls-row-control">';
	}

	private static function row_end() {
		echo '</div></div>';
	}

	public static function card_start( $title, $desc = '', $args = array() ) {
		printf(
			'<section class="qbls-card"%s%s>',
			empty( $args['show_if'] ) ? '' : ' data-show-if="' . esc_attr( $args['show_if'] ) . '"',
			empty( $args['id'] ) ? '' : ' id="' . esc_attr( $args['id'] ) . '"'
		);
		echo '<header class="qbls-card-head"><div><h2>' . esc_html( $title ) . '</h2>';
		if ( $desc ) {
			echo '<p class="qbls-desc">' . wp_kses( $desc, self::kses() ) . '</p>';
		}
		echo '</div>';
		if ( ! empty( $args['badge'] ) ) {
			echo '<span class="qbls-badge qbls-badge-' . esc_attr( $args['badge'][1] ) . '">' . esc_html( $args['badge'][0] ) . '</span>';
		}
		if ( ! empty( $args['tools'] ) ) {
			echo '<div class="qbls-head-tools">' . wp_kses( $args['tools'], self::tools_html() ) . '</div>';
		}
		echo '</header><div class="qbls-card-body' . ( empty( $args['flush'] ) ? '' : ' qbls-flush' ) . '">';
	}

	/** Allowed markup for card header tools (buttons). */
	public static function tools_html() {
		return array(
			'button' => array(
				'type'        => true,
				'class'       => true,
				'id'          => true,
				'data-action' => true,
				'disabled'    => true,
			),
			'a'      => array(
				'href'   => true,
				'class'  => true,
				'id'     => true,
				'target' => true,
				'rel'    => true,
			),
			'span'   => array(
				'class'       => true,
				'aria-hidden' => true,
			),
		);
	}

	public static function card_end() {
		echo '</div></section>';
	}

	public static function toggle( $key, $label, $args = array() ) {
		$id = 'qbls-f-' . $key;
		self::row_start( $id, $label, $args, false, 'qbls-row-toggle' );
		printf(
			'<span class="qbls-switch"><input type="checkbox" id="%1$s" data-setting="%2$s" %3$s><span class="qbls-slider" aria-hidden="true"></span></span>',
			esc_attr( $id ),
			esc_attr( $key ),
			checked( (bool) self::value( $key ), true, false )
		);
		self::row_end();
	}

	public static function input( $key, $label, $args = array() ) {
		$id     = 'qbls-f-' . $key;
		$type   = $args['type'] ?? 'text';
		$schema = QBLS_Settings::schema();
		$secret = in_array( $schema[ $key ]['type'] ?? '', array( 'secret', 'secret_text' ), true );
		$holder = $args['placeholder'] ?? null;
		if ( $secret && QBLS_Settings::has( $key ) ) {
			$holder = 'Saved. Leave empty to keep it.';
		}
		$input = sprintf(
			'<input%s>',
			self::attrs(
				array(
					'type'         => $type,
					'id'           => $id,
					'class'        => 'qbls-input ' . ( $args['class'] ?? '' ),
					'data-setting' => $key,
					'value'        => $secret ? '' : (string) self::value( $key ),
					'placeholder'  => $holder,
					'min'          => $args['min'] ?? ( $schema[ $key ]['min'] ?? null ),
					'max'          => $args['max'] ?? ( $schema[ $key ]['max'] ?? null ),
					'step'         => $args['step'] ?? null,
					'disabled'     => ! empty( $args['disabled'] ),
					'autocomplete' => 'password' === $type ? 'new-password' : 'off',
					'spellcheck'   => 'false',
				)
			)
		);
		if ( ! empty( $args['prefix'] ) || ! empty( $args['suffix'] ) ) {
			$input = '<div class="qbls-affix">' . ( empty( $args['prefix'] ) ? '' : '<span>' . esc_html( $args['prefix'] ) . '</span>' ) . $input . ( empty( $args['suffix'] ) ? '' : '<span>' . esc_html( $args['suffix'] ) . '</span>' ) . '</div>';
		}
		$class = 'number' === $type ? 'qbls-row-narrow' : '';
		self::row_start( $id, $label, $args, ! empty( $args['wide'] ), $class );
		echo wp_kses( $input, self::control_html() );
		self::row_end();
	}

	public static function select( $key, $label, array $options, $args = array() ) {
		$id      = 'qbls-f-' . $key;
		$current = (string) self::value( $key );
		self::row_start( $id, $label, $args, ! empty( $args['wide'] ) );
		printf( '<select id="%s" class="qbls-input" data-setting="%s">', esc_attr( $id ), esc_attr( $key ) );
		foreach ( $options as $value => $text ) {
			printf( '<option value="%s"%s>%s</option>', esc_attr( $value ), selected( $current, (string) $value, false ), esc_html( $text ) );
		}
		echo '</select>';
		self::row_end();
	}

	public static function textarea( $key, $label, $args = array() ) {
		$id     = 'qbls-f-' . $key;
		$schema = QBLS_Settings::schema();
		$secret = in_array( $schema[ $key ]['type'] ?? '', array( 'secret', 'secret_text' ), true );
		$holder = $args['placeholder'] ?? '';
		if ( $secret && QBLS_Settings::has( $key ) ) {
			$holder = 'Saved. Leave empty to keep it.';
		}
		self::row_start( $id, $label, $args, true );
		printf(
			'<textarea id="%s" class="qbls-input%s" rows="%d" data-setting="%s" placeholder="%s" spellcheck="false">%s</textarea>',
			esc_attr( $id ),
			empty( $args['code'] ) && empty( $args['mono'] ) ? '' : ' qbls-code',
			(int) ( $args['rows'] ?? 5 ),
			esc_attr( $key ),
			esc_attr( $holder ),
			esc_textarea( $secret ? '' : (string) self::value( $key ) )
		);
		self::row_end();
	}

	/** Multi-select rendered as removable chips by admin.js. */
	public static function tags( $key, $label, array $options, $args = array() ) {
		$id       = 'qbls-f-' . $key;
		$selected = (array) self::value( $key );
		self::row_start( $id, $label, $args, true );
		printf( '<select id="%s" multiple data-tags data-setting="%s"%s>', esc_attr( $id ), esc_attr( $key ), empty( $args['empty'] ) ? '' : ' data-empty="' . esc_attr( $args['empty'] ) . '"' );
		foreach ( $options as $value => $text ) {
			printf( '<option value="%s"%s>%s</option>', esc_attr( $value ), in_array( (string) $value, $selected, true ) ? ' selected' : '', esc_html( $text ) );
		}
		echo '</select>';
		self::row_end();
	}

	/**
	 * Radio cards.
	 *
	 * @param string $key     Setting.
	 * @param string $label   Row title ('' for none).
	 * @param array  $options value => array( title, small text, dashicon ).
	 * @param array  $args    help, show_if, cols (2|3|4).
	 */
	public static function choices( $key, $label, array $options, $args = array() ) {
		$current = (string) self::value( $key );
		$cols    = (int) ( $args['cols'] ?? 3 );
		echo '<div class="qbls-row qbls-row-stack"' . ( empty( $args['show_if'] ) ? '' : ' data-show-if="' . esc_attr( $args['show_if'] ) . '"' ) . '>';
		if ( '' !== $label ) {
			echo '<div class="qbls-row-text"><span class="qbls-row-title">' . esc_html( $label ) . '</span>';
			if ( ! empty( $args['help'] ) ) {
				echo '<p class="qbls-help">' . wp_kses( $args['help'], self::kses() ) . '</p>';
			}
			echo '</div>';
		}
		echo '<div class="qbls-choices qbls-choices-' . esc_attr( (string) $cols ) . '" role="radiogroup">';
		foreach ( $options as $value => $opt ) {
			printf(
				'<label class="qbls-choice"><input type="radio" name="qbls-r-%1$s" value="%2$s" data-setting="%1$s"%3$s><span class="qbls-choice-body">%4$s<strong>%5$s</strong><small>%6$s</small></span></label>',
				esc_attr( $key ),
				esc_attr( $value ),
				checked( $current, (string) $value, false ),
				empty( $opt[2] ) ? '' : '<span class="dashicons dashicons-' . esc_attr( $opt[2] ) . '" aria-hidden="true"></span>',
				esc_html( $opt[0] ),
				esc_html( $opt[1] ?? '' )
			);
		}
		echo '</div></div>';
	}

	/** Colour: a swatch picker plus a hex field, kept in step by admin.js. Empty = default. */
	public static function color( $key, $label, $args = array() ) {
		$id    = 'qbls-f-' . $key;
		$value = (string) self::value( $key );
		self::row_start( $id, $label, $args, false, 'qbls-row-color' );
		printf(
			'<div class="qbls-color"><input type="color" class="qbls-color-swatch" value="%1$s" aria-label="%2$s" tabindex="-1"><input type="text" id="%3$s" class="qbls-input qbls-color-hex" data-setting="%4$s" value="%5$s" placeholder="%6$s" maxlength="7" spellcheck="false" autocomplete="off"><button type="button" class="qbls-color-clear" aria-label="Use default">%7$s</button></div>',
			esc_attr( $value ? $value : ( $args['fallback'] ?? '#21b68e' ) ),
			esc_attr( $label ),
			esc_attr( $id ),
			esc_attr( $key ),
			esc_attr( $value ),
			esc_attr( $args['placeholder'] ?? 'Default' ),
			'<span class="dashicons dashicons-undo" aria-hidden="true"></span>'
		);
		self::row_end();
	}

	public static function notice( $html, $type = 'info', $args = array() ) {
		$icons = array(
			'info'  => 'info-outline',
			'tip'   => 'lightbulb',
			'warn'  => 'warning',
			'error' => 'dismiss',
			'ok'    => 'yes-alt',
		);
		printf(
			'<div class="qbls-notice qbls-notice-%1$s"%2$s><span class="dashicons dashicons-%3$s" aria-hidden="true"></span><div>%4$s</div></div>',
			esc_attr( $type ),
			empty( $args['show_if'] ) ? '' : ' data-show-if="' . esc_attr( $args['show_if'] ) . '"',
			esc_attr( $icons[ $type ] ?? 'info-outline' ),
			wp_kses( $html, self::kses() )
		);
	}

	public static function icon( $name ) {
		return '<span class="dashicons dashicons-' . esc_attr( $name ) . '" aria-hidden="true"></span>';
	}

	/** What each Pro feature does, for the cards that describe it: [ title, text, items ]. */
	public static function pro_info( $feature ) {
		$info = array(
			'designs'       => array( 'Premium login designs', 'Seven more templates and full control of the look.', array( 'Split Screen, Midnight, Glass, Corporate, Soft Pastel, Aurora and Paper', 'Background image with an overlay', 'Corner radius, form width and shadow', 'Your own CSS' ) ),
			'fonts'         => array( 'Google Fonts', 'Pick from 43 Google Fonts for the login page.', array( 'One font for the whole login page', 'A copy is kept on your own site, so visitors never load fonts from Google' ) ),
			'totp'          => array( 'Authenticator apps and backup codes', 'Codes from Google Authenticator, Microsoft Authenticator, 1Password and other apps.', array( 'Set up with a QR code on the profile page', 'Backup codes for a lost phone', 'Trust this device for a number of days' ) ),
			'captcha_more'  => array( 'More CAPTCHA services', 'Cloudflare Turnstile and hCaptcha besides Google reCAPTCHA.', array( 'Turnstile: free and usually invisible', 'hCaptcha: privacy-friendly checkbox', 'Light, dark or automatic theme' ) ),
			'captcha_forms' => array( 'CAPTCHA on more forms', 'Protect every place where people sign in or post.', array( 'WooCommerce sign-in, registration and lost password', 'Comment form and multisite sign-up', 'Show the CAPTCHA only after a number of failed attempts' ) ),
			'pw_advanced'   => array( 'Stronger password rules', 'Go beyond length and common passwords.', array( 'Leaked password check (Have I Been Pwned, only a hash prefix is sent)', 'Required character types', 'No names or email addresses in passwords', 'Expiry and no reuse of recent passwords' ) ),
			'force_pw'      => array( 'Force a password change', 'Make chosen users pick a new password at their next sign-in.', array( 'Per user or for a whole role' ) ),
			'require_app'   => array( 'Require app setup', 'Users of required roles must set up an authenticator app, not only email codes.', array() ),
			'log_long'      => array( 'Log export', 'Take the activity log with you.', array( 'Export any filtered view as a CSV file' ) ),
			'country'       => array( 'Country rules', 'Decide by country who may sign in.', array( 'Allow only chosen countries, or block chosen countries', 'Block the whole site for blocked addresses, not only the login page' ) ),
			'alerts_more'   => array( 'More alerts and channels', 'Hear about everything that matters, where you already work.', array( 'All 10 alert types, including attack spikes and every administrator sign-in', 'Slack and signed webhooks', 'Repeat alerts held back for a while' ) ),
			'site_block'    => array( 'Whole-site block', 'Keep blocked addresses off every page, not only the login page.', array() ),
			'backup_codes'  => array( 'Backup codes', 'Single-use codes for the day a phone is lost.', array() ),
			'trusted'       => array( 'Trusted devices', 'Skip the code on a device the user trusts, for a number of days.', array() ),
			'new_device'    => array( 'New device emails', 'Users get an email when their account signs in from a new device or browser.', array() ),
			'sessions'      => array( 'Active sessions', 'See who is signed in right now and end any session.', array( 'Every session with its address, browser and end time', 'End one session, or every session of a user', 'Sign out everyone else in one click' ) ),
			'social'        => array( 'Social login', 'Let people sign in with the accounts they already have.', array( 'Google, Apple, Microsoft, GitHub, Facebook and LinkedIn', 'Any OpenID Connect provider', 'Links to existing accounts by email, with optional sign-up', 'Two-factor after a social sign-in' ) ),
			'access'        => array( 'Access links', 'Give someone access without sharing a password.', array( 'Expiring, limited-use sign-in links', 'Temporary users that are removed when the link ends', 'Passwordless sign-in links by email' ) ),
			'network'       => array( 'Network mode', 'Run a multisite network from one place.', array( 'One set of rules for every site', 'One activity log for the whole network', 'Optional per-site login designs' ) ),
		);
		return $info[ $feature ] ?? array( 'Pro feature', '', array() );
	}

	/** The button under a Pro card: plans, the license screen, or the account to upgrade. */
	private static function pro_cta() {
		if ( ! QBLS::pro_installed() ) {
			return '<a class="qbls-btn qbls-btn-primary" href="' . esc_url( QBLS::plans_url() ) . '" target="_blank" rel="noopener noreferrer">See plans and prices</a>';
		}
		if ( ! QBLS::has( 'pro' ) ) {
			return '<a class="qbls-btn qbls-btn-primary" href="#/license">Enter your license key</a>';
		}
		return '<a class="qbls-btn qbls-btn-primary" href="' . esc_url( QBLS_ACCOUNT_URL . '#licenses' ) . '" target="_blank" rel="noopener noreferrer">Upgrade your plan</a>';
	}

	/**
	 * A card that describes a Pro feature in place of its settings.
	 *
	 * @param string $feature Key of QBLS::PRO_FEATURES.
	 * @param array  $args    show_if, as for other cards.
	 */
	public static function pro_card( $feature, $args = array() ) {
		list( $title, $text, $items ) = self::pro_info( $feature );
		printf(
			'<section class="qbls-card qbls-pro-card"%s><header class="qbls-card-head"><div><h2>%s</h2>%s</div><span class="qbls-badge qbls-badge-pro">%s</span></header><div class="qbls-card-body">',
			empty( $args['show_if'] ) ? '' : ' data-show-if="' . esc_attr( $args['show_if'] ) . '"',
			esc_html( $title ),
			$text ? '<p class="qbls-desc">' . esc_html( $text ) . '</p>' : '',
			esc_html( QBLS::plan_name( $feature ) . ' plan' )
		);
		if ( $items ) {
			echo '<ul class="qbls-pro-list">';
			foreach ( $items as $item ) {
				echo '<li>' . esc_html( $item ) . '</li>';
			}
			echo '</ul>';
		}
		echo '<p class="qbls-pro-cta">' . wp_kses( self::pro_cta(), self::tools_html() ) . '</p></div></section>';
	}

	/** A whole section that belongs to the Pro add-on. */
	public static function pro_section( $feature ) {
		self::pro_card( $feature );
	}

	/**
	 * The Knockgate mark: a flat shield with a keyhole on a rounded slate tile.
	 * Brand colours: #21B68E (green) and #364058 (slate).
	 */
	public static function logo( $size = 32 ) {
		return sprintf(
			'<svg class="qbls-logo" viewBox="0 0 32 32" width="%1$d" height="%1$d" aria-hidden="true"><rect width="32" height="32" rx="7" fill="#364058"/><path d="M16 5.5 25 9v6.4c0 5.6-3.8 9.6-9 11.1-5.2-1.5-9-5.5-9-11.1V9z" fill="#21B68E"/><path d="M16 11.2a2.8 2.8 0 0 0-1.3 5.3l-.7 4.3h4l-.7-4.3a2.8 2.8 0 0 0-1.3-5.3z" fill="#364058"/></svg>',
			(int) $size
		);
	}

	/** Monochrome mark for the WordPress admin menu (WordPress recolours the fill). */
	public static function menu_icon() {
		$svg = '<svg xmlns="http://www.w3.org/2000/svg" viewBox="5 4 22 24"><path fill="black" fill-rule="evenodd" d="M16 5.5 25 9v6.4c0 5.6-3.8 9.6-9 11.1-5.2-1.5-9-5.5-9-11.1V9zm0 5.7a2.8 2.8 0 0 0-1.3 5.3l-.7 4.3h4l-.7-4.3a2.8 2.8 0 0 0-1.3-5.3z"/></svg>';
		return 'data:image/svg+xml;base64,' . base64_encode( $svg ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode -- SVG data URI for the menu icon.
	}
}
