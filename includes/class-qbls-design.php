<?php
/**
 * Login page designer: templates, branding, colours, texts and a live preview.
 *
 * Every template is a set of CSS variable defaults plus a layout family (in assets/login.css). The values
 * chosen on the Login Page screen are printed as one block of CSS variables that override the template.
 * Component styles (CAPTCHA, two-factor and password screens) load on every login screen, even when the
 * design is off, so those parts match the standard WordPress login page too.
 *
 * Hooks for add-ons:
 * - filter qbls_design_templates( array $templates ): more templates (same shape as templates()).
 * - filter qbls_design_css_vars( array $vars, array $settings ): CSS variables, name (without --qbls-) => value.
 * - filter qbls_design_body_class( array $classes ): body classes while the design is on.
 * - filter qbls_design_image_keys( array $keys ): image settings the designer previews.
 * - action qbls_design_enqueue( bool $preview ): login page assets, after the design styles.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class QBLS_Design {

	/** Template used when the saved one is not available. */
	const FALLBACK = 'classic';

	/** @var bool True while the preview screen is being rendered. */
	private static $preview = false;

	/**
	 * Templates: key => array( label, short description, layout family, colour and size defaults ).
	 * Keep the values in step with the body.qbls-t-<key> blocks in assets/login.css.
	 */
	public static function templates() {
		$base = array(
			'classic' => array(
				'label'  => 'Classic',
				'desc'   => 'The WordPress layout, refined',
				'layout' => 'classic',
				'vars'   => array( 'bg' => '#f0f0f1', 'bg2' => '#f0f0f1', 'card' => '#ffffff', 'text' => '#1d2327', 'muted' => '#50575e', 'accent' => '#2271b1', 'accent_text' => '#ffffff', 'link' => '#2271b1', 'field_bg' => '#ffffff', 'field_border' => '#8c8f94', 'radius' => 6, 'width' => 340 ),
			),
			'card'    => array(
				'label'  => 'Clean Card',
				'desc'   => 'White card with a soft shadow',
				'layout' => 'card',
				'vars'   => array( 'bg' => '#eef1f8', 'bg2' => '#f8f9fc', 'card' => '#ffffff', 'text' => '#0f172a', 'muted' => '#64748b', 'accent' => '#4f46e5', 'accent_text' => '#ffffff', 'link' => '#4f46e5', 'field_bg' => '#f8fafc', 'field_border' => '#dbe1ea', 'radius' => 10, 'width' => 400 ),
			),
			'minimal' => array(
				'label'  => 'Minimal Line',
				'desc'   => 'No box, underlined fields',
				'layout' => 'minimal',
				'vars'   => array( 'bg' => '#ffffff', 'bg2' => '#ffffff', 'card' => '#ffffff', 'text' => '#111827', 'muted' => '#6b7280', 'accent' => '#111827', 'accent_text' => '#ffffff', 'link' => '#111827', 'field_bg' => '#ffffff', 'field_border' => '#d1d5db', 'radius' => 0, 'width' => 360 ),
			),
		);
		$all = apply_filters( 'qbls_design_templates', $base );
		$out = array();
		foreach ( (array) $all as $key => $tpl ) {
			$key = sanitize_key( (string) $key );
			if ( '' === $key || ! is_array( $tpl ) || empty( $tpl['vars'] ) || ! is_array( $tpl['vars'] ) ) {
				continue;
			}
			$layout      = sanitize_key( (string) ( $tpl['layout'] ?? '' ) );
			$out[ $key ] = array(
				'label'  => (string) ( $tpl['label'] ?? $key ),
				'desc'   => (string) ( $tpl['desc'] ?? '' ),
				'layout' => '' === $layout ? 'card' : $layout,
				'vars'   => array_merge( $base[ self::FALLBACK ]['vars'], $tpl['vars'] ),
			);
		}
		return $out + $base;
	}

	/** Setting key => CSS variable name, for the colour settings. */
	public static function color_vars() {
		return array(
			'design_bg'           => 'bg',
			'design_bg2'          => 'bg2',
			'design_card'         => 'card',
			'design_text'         => 'text',
			'design_muted'        => 'muted',
			'design_accent'       => 'accent',
			'design_accent_text'  => 'accent-text',
			'design_link'         => 'link',
			'design_field_bg'     => 'field-bg',
			'design_field_border' => 'field-border',
		);
	}

	public static function schema() {
		$site  = function ( array $field ) {
			$field['scope'] = 'site';
			return $field;
		};
		$color = $site( array( 'type' => 'color', 'default' => '' ) );
		$text  = array( __CLASS__, 'sanitize_text' );
		return array(
			'design_on'            => $site( array( 'type' => 'bool', 'default' => 0 ) ),
			'design_template'      => $site(
				array(
					'type'     => 'string',
					'default'  => 'card',
					'sanitize' => array( __CLASS__, 'sanitize_template' ),
				)
			),
			'design_logo'          => $site( array( 'type' => 'image', 'default' => 0 ) ),
			'design_logo_url'      => $site( array( 'type' => 'url', 'default' => '' ) ),
			'design_logo_width'    => $site( array( 'type' => 'int', 'default' => 84, 'min' => 24, 'max' => 400 ) ),
			'design_title'         => $site( array( 'type' => 'string', 'default' => '' ) ),
			'design_bg'            => $color,
			'design_bg2'           => $color,
			'design_bg_angle'      => $site( array( 'type' => 'enum', 'default' => 'auto', 'options' => array( 'auto', '0', '45', '90', '135', '160', '180', '225', '270', '315' ) ) ),
			'design_card'          => $color,
			'design_text'          => $color,
			'design_muted'         => $color,
			'design_accent'        => $color,
			'design_accent_text'   => $color,
			'design_link'          => $color,
			'design_field_bg'      => $color,
			'design_field_border'  => $color,
			'design_heading'       => $site( array( 'type' => 'string', 'default' => '' ) ),
			'design_message'       => $site( array( 'type' => 'raw', 'default' => '', 'html' => true, 'sanitize' => $text ) ),
			'design_footer'        => $site( array( 'type' => 'raw', 'default' => '', 'html' => true, 'sanitize' => $text ) ),
			'design_hide_backlink' => $site( array( 'type' => 'bool', 'default' => 0 ) ),
			'design_hide_language' => $site( array( 'type' => 'bool', 'default' => 0 ) ),
			'design_hide_lostpw'   => $site( array( 'type' => 'bool', 'default' => 0 ) ),
			'design_remember'      => $site( array( 'type' => 'bool', 'default' => 0 ) ),
		);
	}

	/**
	 * Template key as saved. A key this plugin does not know (one an add-on provides) is kept as it is,
	 * so it comes back when the add-on does; template() shows the fallback template meanwhile.
	 *
	 * @param mixed $value Value after the string sanitizer.
	 */
	public static function sanitize_template( $value ) {
		$key = substr( sanitize_key( (string) $value ), 0, 40 );
		return '' === $key ? 'card' : $key;
	}

	/** Tags allowed in the welcome message and footer text. */
	public static function allowed_html() {
		return array(
			'a'      => array(
				'href'   => true,
				'title'  => true,
				'target' => true,
				'rel'    => true,
			),
			'strong' => array(),
			'b'      => array(),
			'em'     => array(),
			'i'      => array(),
			'br'     => array(),
		);
	}

	public static function sanitize_text( $value ) {
		return trim( wp_kses( (string) $value, self::allowed_html() ) );
	}

	public static function init() {
		add_action( 'login_enqueue_scripts', array( __CLASS__, 'enqueue' ), 20 );
		add_filter( 'login_body_class', array( __CLASS__, 'body_class' ), 20, 2 );
		add_filter( 'login_headerurl', array( __CLASS__, 'header_url' ), 20 );
		add_filter( 'login_headertext', array( __CLASS__, 'header_text' ), 20 );
		add_filter( 'login_title', array( __CLASS__, 'title' ), 20, 2 );
		add_filter( 'login_message', array( __CLASS__, 'message' ), 5 );
		add_action( 'login_footer', array( __CLASS__, 'footer' ), 20 );
		add_filter( 'login_display_language_dropdown', array( __CLASS__, 'language' ), 20 );
		add_filter( 'login_site_html_link', array( __CLASS__, 'site_link' ), 20 );
		add_filter( 'lost_password_html_link', array( __CLASS__, 'lost_link' ), 20 );
		add_action( 'login_form_qbls_preview', array( __CLASS__, 'render_preview' ) );
	}

	/** True while the admin preview is rendering (other modules may print sample markup). */
	public static function is_preview() {
		return self::$preview;
	}

	public static function is_on() {
		return (bool) QBLS_Settings::get( 'design_on' );
	}

	private static function active() {
		return self::$preview || self::is_on();
	}

	/** The template in use: the saved one when it is available, otherwise Classic. */
	public static function template() {
		$key = (string) QBLS_Settings::get( 'design_template' );
		$all = self::templates();
		return isset( $all[ $key ] ) ? $key : self::FALLBACK;
	}

	/** True when a template is saved that is not available right now. */
	public static function template_missing() {
		$key = (string) QBLS_Settings::get( 'design_template' );
		$all = self::templates();
		return '' !== $key && ! isset( $all[ $key ] );
	}

	private static function action() {
		return isset( $GLOBALS['action'] ) && is_string( $GLOBALS['action'] ) ? $GLOBALS['action'] : 'login';
	}

	/** Address of the admin preview (renders the login screen without signing anyone out). */
	public static function preview_url() {
		return add_query_arg(
			array(
				'action'   => 'qbls_preview',
				'_wpnonce' => wp_create_nonce( 'qbls_preview' ),
			),
			site_url( 'wp-login.php', 'login' )
		);
	}

	/**
	 * Image URL and size for an attachment: array( url, width, height ) or null.
	 *
	 * @param int    $id   Attachment ID.
	 * @param string $size Image size.
	 */
	public static function image( $id, $size = 'full' ) {
		$id = (int) $id;
		if ( $id <= 0 ) {
			return null;
		}
		$src = wp_get_attachment_image_src( $id, $size );
		return $src ? array( (string) $src[0], (int) $src[1], (int) $src[2] ) : null;
	}

	/**
	 * The logo to show: array( 'type' => 'image'|'text', 'url', 'w', 'h' ).
	 * Order: chosen image, then the site icon, then the site name as text.
	 */
	public static function logo() {
		$width = max( 24, (int) QBLS_Settings::get( 'design_logo_width' ) );
		$img   = self::image( QBLS_Settings::get( 'design_logo' ) );
		if ( $img ) {
			$height = ( $img[1] > 1 && $img[2] > 1 ) ? (int) round( $width * $img[2] / $img[1] ) : $width;
			return array(
				'type' => 'image',
				'url'  => $img[0],
				'w'    => $width,
				'h'    => min( 400, max( 8, $height ) ),
			);
		}
		$icon = get_site_icon_url( 192 );
		if ( $icon ) {
			$size = min( $width, 120 );
			return array(
				'type' => 'image',
				'url'  => $icon,
				'w'    => $size,
				'h'    => $size,
			);
		}
		return array(
			'type' => 'text',
			'url'  => '',
			'w'    => 0,
			'h'    => 0,
		);
	}

	/** A URL as a CSS url() value. */
	public static function css_url( $url ) {
		$url = str_replace( array( '"', "'", '(', ')', '\\', ' ' ), array( '', '', '%28', '%29', '', '%20' ), esc_url_raw( $url ) );
		return 'url("' . $url . '")';
	}

	/** One CSS block with the chosen values as variables (empty values keep the template's). */
	public static function css_vars() {
		$s    = QBLS_Settings::all();
		$vars = array();
		foreach ( self::color_vars() as $key => $var ) {
			if ( ! empty( $s[ $key ] ) ) {
				$vars[ $var ] = $s[ $key ];
			}
		}
		if ( ! empty( $s['design_bg'] ) && empty( $s['design_bg2'] ) ) {
			$vars['bg2'] = $s['design_bg'];
		}
		if ( 'auto' !== $s['design_bg_angle'] ) {
			$vars['angle'] = (int) $s['design_bg_angle'] . 'deg';
		}
		$logo = self::logo();
		if ( 'image' === $logo['type'] ) {
			$vars['logo']   = self::css_url( $logo['url'] );
			$vars['logo-w'] = $logo['w'] . 'px';
			$vars['logo-h'] = $logo['h'] . 'px';
		}
		$vars = (array) apply_filters( 'qbls_design_css_vars', $vars, $s );
		$out  = array();
		foreach ( $vars as $name => $value ) {
			$name  = sanitize_key( (string) $name );
			$value = trim( str_replace( array( '{', '}', '<', '>' ), '', (string) $value ) );
			if ( '' !== $name && '' !== $value ) {
				$out[] = '--qbls-' . $name . ':' . $value;
			}
		}
		return $out ? 'body.qbls-login.qbls-design{' . implode( ';', $out ) . '}' : '';
	}

	public static function enqueue() {
		wp_enqueue_style( 'qbls-login', QBLS_URL . 'assets/login.css', array( 'login' ), QBLS::asset_ver( 'login.css' ) );
		if ( ! self::active() ) {
			return;
		}
		$css = self::css_vars();
		if ( '' !== $css ) {
			wp_add_inline_style( 'qbls-login', $css );
		}
		if ( self::$preview ) {
			wp_enqueue_script( 'qbls-preview', QBLS_URL . 'assets/preview.js', array(), QBLS::asset_ver( 'preview.js' ), true );
		} elseif ( QBLS_Settings::get( 'design_remember' ) ) {
			wp_enqueue_script( 'qbls-login', QBLS_URL . 'assets/login.js', array(), QBLS::asset_ver( 'login.js' ), true );
		}
		do_action( 'qbls_design_enqueue', self::$preview );
	}

	/**
	 * Body classes on every wp-login.php screen.
	 *
	 * @param array  $classes Classes.
	 * @param string $action  Login screen.
	 */
	public static function body_class( $classes, $action = '' ) {
		$classes   = (array) $classes;
		$classes[] = 'qbls-login';
		if ( self::is_on() ) {
			$template  = self::template();
			$all       = self::templates();
			$classes[] = 'qbls-design';
			$classes[] = 'qbls-t-' . $template;
			$classes[] = 'qbls-l-' . $all[ $template ]['layout'];
			$classes[] = 'qbls-logo-' . self::logo()['type'];
			foreach ( array( 'backlink', 'language', 'lostpw' ) as $part ) {
				if ( QBLS_Settings::get( 'design_hide_' . $part ) ) {
					$classes[] = 'qbls-hide-' . $part;
				}
			}
			if ( QBLS_Settings::get( 'design_remember' ) ) {
				$classes[] = 'qbls-remember-default';
			}
			$classes = (array) apply_filters( 'qbls_design_body_class', $classes );
		}
		if ( self::$preview ) {
			$classes[] = 'qbls-preview';
		}
		return array_values( array_unique( $classes ) );
	}

	public static function header_url( $url ) {
		if ( ! self::active() ) {
			return $url;
		}
		$custom = (string) QBLS_Settings::get( 'design_logo_url' );
		return '' !== $custom ? $custom : home_url( '/' );
	}

	public static function header_text( $text ) {
		if ( ! self::active() ) {
			return $text;
		}
		return esc_html( wp_strip_all_tags( (string) get_bloginfo( 'name' ) ) );
	}

	/**
	 * Browser title: "<screen> ‹ <page title or site name>".
	 *
	 * @param string $login_title Full title.
	 * @param string $title       Screen title.
	 */
	public static function title( $login_title, $title = '' ) {
		if ( ! self::active() ) {
			return $login_title;
		}
		$name = trim( (string) QBLS_Settings::get( 'design_title' ) );
		if ( '' === $name ) {
			$name = wp_strip_all_tags( (string) get_bloginfo( 'name' ) );
		}
		return '' === $name ? $login_title : esc_html( $title ) . ' &lsaquo; ' . esc_html( $name );
	}

	/** Heading and welcome message above the sign-in form. */
	public static function message( $message ) {
		if ( ! self::active() || ( ! self::$preview && 'login' !== self::action() ) ) {
			return $message;
		}
		$heading = trim( (string) QBLS_Settings::get( 'design_heading' ) );
		$welcome = trim( (string) QBLS_Settings::get( 'design_message' ) );
		if ( '' === $heading && '' === $welcome && ! self::$preview ) {
			return $message;
		}
		$html = '<div class="qbls-intro"><h2 class="qbls-heading">' . esc_html( $heading ) . '</h2><div class="qbls-welcome">' . wp_kses( nl2br( $welcome ), self::allowed_html() ) . '</div></div>';
		return $html . $message;
	}

	public static function footer() {
		if ( ! self::active() ) {
			return;
		}
		$text = trim( (string) QBLS_Settings::get( 'design_footer' ) );
		if ( '' === $text && ! self::$preview ) {
			return;
		}
		echo '<div class="qbls-footer">' . wp_kses( nl2br( $text ), self::allowed_html() ) . '</div>';
	}

	public static function language( $show ) {
		return ( self::is_on() && QBLS_Settings::get( 'design_hide_language' ) && ! self::$preview ) ? false : $show;
	}

	public static function site_link( $link ) {
		return ( self::is_on() && QBLS_Settings::get( 'design_hide_backlink' ) && ! self::$preview ) ? '' : $link;
	}

	public static function lost_link( $link ) {
		return ( self::is_on() && QBLS_Settings::get( 'design_hide_lostpw' ) && ! self::$preview ) ? '' : $link;
	}

	private static function can_preview() {
		$nonce = isset( $_GET['_wpnonce'] ) ? sanitize_text_field( wp_unslash( $_GET['_wpnonce'] ) ) : '';
		if ( ! wp_verify_nonce( $nonce, 'qbls_preview' ) ) {
			return false;
		}
		return current_user_can( 'manage_options' ) || current_user_can( 'manage_network_options' );
	}

	/** wp-login.php?action=qbls_preview: the sign-in screen with an inert form, for the designer. */
	public static function render_preview() {
		if ( ! self::can_preview() ) {
			wp_die(
				esc_html__( 'This preview link has expired. Open the Login Page screen again.', 'knockgate' ),
				esc_html__( 'Preview', 'knockgate' ),
				array( 'response' => 403 )
			);
		}
		self::$preview = true;
		nocache_headers();
		login_header( __( 'Log In', 'knockgate' ) );
		?>
		<form name="loginform" id="loginform" action="#" method="post" novalidate>
			<p>
				<label for="user_login"><?php esc_html_e( 'Username or Email Address', 'knockgate' ); ?></label>
				<input type="text" id="user_login" class="input" value="" size="20" autocomplete="off" autocapitalize="off">
			</p>
			<div class="user-pass-wrap">
				<label for="user_pass"><?php esc_html_e( 'Password', 'knockgate' ); ?></label>
				<div class="wp-pwd">
					<input type="password" id="user_pass" class="input password-input" value="" size="20" autocomplete="off" spellcheck="false">
					<button type="button" class="button button-secondary wp-hide-pw hide-if-no-js" aria-label="<?php esc_attr_e( 'Show password', 'knockgate' ); ?>">
						<span class="dashicons dashicons-visibility" aria-hidden="true"></span>
					</button>
				</div>
			</div>
			<?php do_action( 'login_form' ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- core hook, so the preview shows what other plugins add to the form. ?>
			<p class="forgetmenot"><input type="checkbox" id="rememberme" value="forever" <?php checked( (bool) QBLS_Settings::get( 'design_remember' ) ); ?>> <label for="rememberme"><?php esc_html_e( 'Remember Me', 'knockgate' ); ?></label></p>
			<p class="submit">
				<input type="submit" id="wp-submit" class="button button-primary button-large" value="<?php esc_attr_e( 'Log In', 'knockgate' ); ?>">
			</p>
		</form>
		<p id="nav">
			<?php
			if ( get_option( 'users_can_register' ) ) {
				echo '<a class="wp-login-register" href="#">' . esc_html__( 'Register', 'knockgate' ) . '</a> | ';
			}
			echo '<a class="wp-login-lost-password" href="#">' . esc_html__( 'Lost your password?', 'knockgate' ) . '</a>';
			?>
		</p>
		<?php
		login_footer();
		exit;
	}

	/** Data for assets/admin-design.js. */
	public static function admin_data() {
		$templates = array();
		foreach ( self::templates() as $key => $t ) {
			$templates[ $key ] = array(
				'label'  => $t['label'],
				'layout' => $t['layout'],
				'vars'   => $t['vars'],
			);
		}
		$images = array();
		$keys   = (array) apply_filters( 'qbls_design_image_keys', array( 'design_logo' ) );
		foreach ( $keys as $key ) {
			$id  = (int) QBLS_Settings::get( (string) $key );
			$img = self::image( $id );
			if ( $img ) {
				$thumb         = self::image( $id, 'medium' );
				$images[ $id ] = array(
					'url'   => $img[0],
					'w'     => $img[1],
					'h'     => $img[2],
					'thumb' => $thumb ? $thumb[0] : $img[0],
				);
			}
		}
		$defaults = array();
		foreach ( QBLS_Settings::schema() as $key => $field ) {
			if ( 0 === strpos( $key, 'design_' ) ) {
				$defaults[ $key ] = $field['default'];
			}
		}
		return array(
			'previewUrl' => self::preview_url(),
			'templates'  => $templates,
			'fallback'   => self::FALLBACK,
			'images'     => $images,
			'siteName'   => wp_strip_all_tags( (string) get_bloginfo( 'name' ) ),
			'siteIcon'   => (string) get_site_icon_url( 192 ),
			'colorVars'  => self::color_vars(),
			'defaults'   => $defaults,
		);
	}

	/** Small helpers for the Login Page section view (add-ons use them for their rows too). */
	public static function row_open( $for, $label, $help = '', $stack = false ) {
		printf(
			'<div class="qbls-row%s"><div class="qbls-row-text"><label class="qbls-row-title"%s>%s</label>',
			$stack ? ' qbls-row-stack' : '',
			'' === $for ? '' : ' for="' . esc_attr( $for ) . '"',
			esc_html( $label )
		);
		if ( '' !== $help ) {
			echo '<p class="qbls-help">' . wp_kses( $help, QBLS_UI::kses() ) . '</p>';
		}
		echo '</div><div class="qbls-row-control">';
	}

	public static function row_close() {
		echo '</div></div>';
	}

	/** Image picker (writes the attachment ID into a hidden data-setting input). */
	public static function image_picker( $key, $label, $help = '' ) {
		$id  = (int) QBLS_Settings::get( $key );
		$img = self::image( $id, 'medium' );
		self::row_open( '', $label, $help, true );
		printf(
			'<div class="qbls-image%1$s" data-image-picker><input type="hidden" data-setting="%2$s" value="%3$s"><div class="qbls-image-thumb">%4$s</div><div class="qbls-image-actions"><button type="button" class="qbls-btn" data-image-choose>%5$s</button><button type="button" class="qbls-btn qbls-btn-ghost" data-image-remove>%6$s</button></div></div>',
			$img ? ' has-image' : '',
			esc_attr( $key ),
			esc_attr( $id ? (string) $id : '0' ),
			$img ? '<img src="' . esc_url( $img[0] ) . '" alt="">' : '<span class="qbls-image-empty">No image</span>',
			esc_html( 'Choose image' ),
			esc_html( 'Remove' )
		);
		self::row_close();
	}
}
