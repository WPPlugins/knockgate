<?php
/**
 * Google reCAPTCHA v2 (checkbox) and v3 (score) on the login, registration and lost password forms.
 *
 * A check is only enforced on a request that came from a form where the widget is shown, so XML-RPC,
 * the REST API, application passwords and sign-ins an add-on completes itself are never affected.
 * More services and forms can be added through the qbls_captcha_* filters.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class QBLS_Captcha {

	const PROVIDERS = array( 'recaptcha2', 'recaptcha3' );

	/** @var array Verification results per response token, so one request never verifies a token twice. */
	private static $verified = array();

	/** Services this copy can use. */
	public static function providers() {
		return array_values( array_unique( array_filter( (array) apply_filters( 'qbls_captcha_providers', self::PROVIDERS ), 'is_string' ) ) );
	}

	/** Forms a widget can be added to: key => name. */
	public static function form_options() {
		return (array) apply_filters(
			'qbls_captcha_form_options',
			array(
				'login'        => 'Login',
				'register'     => 'Registration',
				'lostpassword' => 'Lost password',
			)
		);
	}

	public static function schema() {
		$schema = array(
			'captcha_provider'     => array(
				'type'     => 'enum',
				'default'  => 'off',
				'options'  => array_merge( array( 'off' ), self::PROVIDERS ),
				'sanitize' => array( __CLASS__, 'keep_saved_provider' ),
			),
			'captcha_forms'        => array(
				'type'     => 'list',
				'default'  => array( 'login', 'register', 'lostpassword' ),
				'options'  => array( 'login', 'register', 'lostpassword' ),
				'sanitize' => array( __CLASS__, 'keep_saved_forms' ),
			),
			'captcha_theme'        => array( 'type' => 'enum', 'default' => 'auto', 'options' => array( 'auto', 'light', 'dark' ) ),
			'captcha_score'        => array( 'type' => 'int', 'default' => 50, 'min' => 10, 'max' => 90 ),
			'captcha_skip_allowed' => array( 'type' => 'bool', 'default' => 1 ),
			'captcha_fail_open'    => array( 'type' => 'bool', 'default' => 1 ),
		);
		foreach ( self::PROVIDERS as $p ) {
			$schema[ 'captcha_' . $p . '_site' ]   = array( 'type' => 'string', 'default' => '' );
			$schema[ 'captcha_' . $p . '_secret' ] = array( 'type' => 'secret', 'default' => '' );
		}
		return $schema;
	}

	/**
	 * Saving keeps a service chosen while an add-on was on (it simply does not run now), unless another
	 * choice was made.
	 */
	public static function keep_saved_provider( $value, $input, $old ) {
		$asked = (string) ( $input['captcha_provider'] ?? '' );
		$saved = (string) ( $old['captcha_provider'] ?? '' );
		if ( 'off' === $value && '' !== $saved && 'off' !== $saved && $asked === $saved ) {
			return sanitize_key( $saved );
		}
		return $value;
	}

	/** Saving keeps forms chosen while an add-on was on. */
	public static function keep_saved_forms( $value, $input, $old ) {
		$saved = array_map( 'sanitize_key', array_filter( (array) ( $old['captcha_forms'] ?? array() ), 'is_string' ) );
		$keep  = array_diff( $saved, array_keys( self::form_options() ) );
		return array_values( array_unique( array_merge( (array) $value, $keep ) ) );
	}

	/** Script, verify endpoint, response field and widget class of a provider. */
	public static function info( $provider ) {
		$all  = array(
			'recaptcha2' => array(
				'name'   => 'Google reCAPTCHA',
				'script' => 'https://www.google.com/recaptcha/api.js',
				'verify' => 'https://www.google.com/recaptcha/api/siteverify',
				'field'  => 'g-recaptcha-response',
				'class'  => 'g-recaptcha',
			),
			'recaptcha3' => array(
				'name'   => 'Google reCAPTCHA',
				'script' => 'https://www.google.com/recaptcha/api.js',
				'verify' => 'https://www.google.com/recaptcha/api/siteverify',
				'field'  => 'g-recaptcha-response',
				'class'  => '',
			),
		);
		$info = $all[ $provider ] ?? null;
		/**
		 * Details of a CAPTCHA service: name, script, verify, field, class, auto_theme (bool).
		 *
		 * @param array|null $info     Details, or null for an unknown service.
		 * @param string     $provider Service key.
		 */
		$info = apply_filters( 'qbls_captcha_info', $info, (string) $provider );
		return is_array( $info ) ? $info : null;
	}

	/** The chosen service when this copy can use it, else ''. */
	public static function provider() {
		$p = (string) QBLS_Settings::get( 'captcha_provider' );
		return in_array( $p, self::providers(), true ) && self::info( $p ) ? $p : '';
	}

	/** A provider is chosen and both of its keys are saved. */
	public static function active() {
		$p = self::provider();
		return '' !== $p && '' !== trim( (string) QBLS_Settings::get( 'captcha_' . $p . '_site' ) ) && QBLS_Settings::has( 'captcha_' . $p . '_secret' );
	}

	public static function form_enabled( $form ) {
		return isset( self::form_options()[ $form ] ) && in_array( $form, (array) QBLS_Settings::get( 'captcha_forms' ), true );
	}

	/** Is a widget shown (and so checked) on this form for the current visitor? */
	public static function needed( $form ) {
		if ( ! self::active() || ! self::form_enabled( $form ) ) {
			return false;
		}
		if ( QBLS_Settings::get( 'captcha_skip_allowed' ) && QBLS_IP::is_allowed() ) {
			return false;
		}
		/**
		 * Whether the widget is shown on a form for this visitor.
		 *
		 * @param bool   $needed True to show and check it.
		 * @param string $form   Form key.
		 */
		return (bool) apply_filters( 'qbls_captcha_needed', true, (string) $form );
	}

	public static function init() {
		if ( ! self::active() ) {
			return;
		}
		if ( self::form_enabled( 'login' ) ) {
			add_action( 'login_form', array( __CLASS__, 'print_login' ) );
			add_filter( 'login_form_middle', array( __CLASS__, 'filter_login_form_middle' ), 10, 2 );
			add_filter( 'authenticate', array( __CLASS__, 'check_login' ), 90, 3 );
		}
		if ( self::form_enabled( 'register' ) ) {
			add_action( 'register_form', array( __CLASS__, 'print_register' ) );
			add_filter( 'registration_errors', array( __CLASS__, 'check_register' ), 10, 3 );
		}
		if ( self::form_enabled( 'lostpassword' ) ) {
			add_action( 'lostpassword_form', array( __CLASS__, 'print_lostpassword' ) );
			add_action( 'lostpassword_post', array( __CLASS__, 'check_lostpassword' ), 10, 2 );
		}
		if ( 'recaptcha3' === self::provider() ) {
			add_action( 'login_enqueue_scripts', array( __CLASS__, 'hide_v3_badge' ) );
		}
	}

	public static function admin_init() {
		QBLS_Admin::register( 'captcha_test', array( __CLASS__, 'ajax_test' ) );
	}

	/* ------------------------------------------------------------------ *
	 * Widget
	 * ------------------------------------------------------------------ */

	/** Allowed markup of a widget, for wp_kses(). */
	public static function kses() {
		return array(
			'div'   => array(
				'class'        => true,
				'data-sitekey' => true,
				'data-theme'   => true,
				'data-action'  => true,
				'data-qbls-v3' => true,
			),
			'input' => array(
				'type'  => true,
				'name'  => true,
				'value' => true,
			),
			'p'     => array( 'class' => true ),
			'a'     => array(
				'href'   => true,
				'target' => true,
				'rel'    => true,
			),
		);
	}

	private static function theme() {
		$theme = (string) QBLS_Settings::get( 'captcha_theme' );
		if ( 'auto' === $theme ) {
			$info = self::info( self::provider() );
			return empty( $info['auto_theme'] ) ? 'light' : 'auto';
		}
		return 'dark' === $theme ? 'dark' : 'light';
	}

	private static function enqueue() {
		$p    = self::provider();
		$info = self::info( $p );
		$src  = $info['script'];
		if ( 'recaptcha3' === $p ) {
			$src = add_query_arg( 'render', rawurlencode( (string) QBLS_Settings::get( 'captcha_recaptcha3_site' ) ), $src );
		}
		wp_enqueue_script(
			'qbls-captcha-api',
			$src,
			array(),
			QBLS_VERSION,
			array(
				'in_footer' => true,
				'strategy'  => 'defer',
			)
		);
		if ( 'recaptcha3' === $p ) {
			wp_enqueue_script( 'qbls-login-signin', QBLS_URL . 'assets/login-signin.js', array(), QBLS::asset_ver( 'login-signin.js' ), array( 'in_footer' => true ) );
		}
	}

	/**
	 * Widget markup for a form ('' when it isn't needed here). Enqueues the provider script.
	 *
	 * @param string $form Form key from form_options().
	 */
	public static function widget( $form ) {
		if ( ! self::needed( $form ) ) {
			return '';
		}
		self::enqueue();
		$p    = self::provider();
		$info = self::info( $p );
		$site = (string) QBLS_Settings::get( 'captcha_' . $p . '_site' );
		if ( 'recaptcha3' === $p ) {
			$html = sprintf(
				'<div class="qbls-captcha qbls-captcha--v3" data-qbls-v3="%1$s" data-action="%2$s"><input type="hidden" name="g-recaptcha-response" value=""></div>',
				esc_attr( $site ),
				esc_attr( str_replace( '-', '_', $form ) )
			);
			if ( isset( $GLOBALS['pagenow'] ) && 'wp-login.php' === $GLOBALS['pagenow'] ) {
				$html .= '<p class="qbls-note">' . sprintf(
					/* translators: 1: Google privacy policy link, 2: Google terms link. */
					esc_html__( 'Protected by reCAPTCHA. Google %1$s and %2$s apply.', 'knockgate' ),
					'<a href="https://policies.google.com/privacy" target="_blank" rel="noopener noreferrer">' . esc_html__( 'Privacy Policy', 'knockgate' ) . '</a>',
					'<a href="https://policies.google.com/terms" target="_blank" rel="noopener noreferrer">' . esc_html__( 'Terms', 'knockgate' ) . '</a>'
				) . '</p>';
			}
			return $html;
		}
		/**
		 * Attributes of the widget box (data-sitekey, data-theme, and any a service needs).
		 *
		 * @param array  $attrs    name => value.
		 * @param string $provider Service key.
		 * @param string $form     Form key.
		 */
		$attrs = (array) apply_filters(
			'qbls_captcha_widget_attrs',
			array(
				'data-sitekey' => $site,
				'data-theme'   => self::theme(),
			),
			$p,
			(string) $form
		);
		$extra = '';
		foreach ( $attrs as $name => $value ) {
			$extra .= sprintf( ' %s="%s"', esc_attr( (string) $name ), esc_attr( (string) $value ) );
		}
		return sprintf( '<div class="qbls-captcha"><div class="%1$s"%2$s></div></div>', esc_attr( (string) $info['class'] ), $extra );
	}

	private static function out( $form ) {
		echo wp_kses( self::widget( $form ), self::kses() );
	}

	public static function print_login() {
		self::out( 'login' );
	}

	public static function print_register() {
		self::out( 'register' );
	}

	public static function print_lostpassword() {
		self::out( 'lostpassword' );
	}

	/** Forms made with wp_login_form() post to wp-login.php like the real one. */
	public static function filter_login_form_middle( $content, $args = array() ) {
		return $content . self::widget( 'login' );
	}

	public static function hide_v3_badge() {
		wp_register_style( 'qbls-captcha-badge', false, array(), QBLS_VERSION );
		wp_enqueue_style( 'qbls-captcha-badge' );
		wp_add_inline_style( 'qbls-captcha-badge', '.grecaptcha-badge{visibility:hidden}' );
	}

	/* ------------------------------------------------------------------ *
	 * Verification
	 * ------------------------------------------------------------------ */

	private static function is_api_request() {
		return ( defined( 'XMLRPC_REQUEST' ) && XMLRPC_REQUEST )
			|| ( defined( 'REST_REQUEST' ) && REST_REQUEST )
			|| did_action( 'application_password_did_authenticate' );
	}

	private static function on_page( $page ) {
		return isset( $GLOBALS['pagenow'] ) && $page === $GLOBALS['pagenow'];
	}

	private static function is_post() {
		return isset( $_SERVER['REQUEST_METHOD'] ) && 'POST' === strtoupper( sanitize_text_field( wp_unslash( $_SERVER['REQUEST_METHOD'] ) ) );
	}

	private static function error( $code = 'missing' ) {
		$messages = array(
			'missing' => __( 'Please complete the security check.', 'knockgate' ),
			'failed'  => __( 'The security check failed. Please try again.', 'knockgate' ),
			'score'   => __( 'We could not confirm you are a person. Please try again in a moment.', 'knockgate' ),
			'down'    => __( 'The security check could not be reached. Please try again in a moment.', 'knockgate' ),
		);
		return new WP_Error( 'qbls_captcha', $messages[ $code ] ?? $messages['failed'] );
	}

	/**
	 * Verify the response of the form that was just posted.
	 *
	 * @param string $form Form key.
	 * @return true|WP_Error
	 */
	public static function check( $form ) {
		$p    = self::provider();
		$info = self::info( $p );
		if ( ! $info ) {
			return true;
		}
		$field = $info['field'];
		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- the CAPTCHA response is the check; the form's own nonce is verified by its handler.
		$token = isset( $_POST[ $field ] ) ? sanitize_text_field( wp_unslash( $_POST[ $field ] ) ) : '';
		if ( '' === $token ) {
			return self::error( 'missing' );
		}
		if ( isset( self::$verified[ $token ] ) ) {
			return self::$verified[ $token ];
		}
		$response = wp_remote_post(
			$info['verify'],
			array(
				'timeout' => 10,
				'body'    => array(
					'secret'   => (string) QBLS_Settings::get( 'captcha_' . $p . '_secret' ),
					'response' => $token,
					'remoteip' => QBLS_IP::get(),
				),
			)
		);
		$data = null;
		if ( ! is_wp_error( $response ) && 200 === (int) wp_remote_retrieve_response_code( $response ) ) {
			$data = json_decode( wp_remote_retrieve_body( $response ), true );
		}
		if ( ! is_array( $data ) ) {
			if ( QBLS_Settings::get( 'captcha_fail_open' ) ) {
				QBLS_Log::add( 'captcha_failed', array( 'detail' => sprintf( 'Could not reach %s, the %s form was let through', $info['name'], $form ) ) );
				self::$verified[ $token ] = true;
				return true;
			}
			self::$verified[ $token ] = self::error( 'down' );
			return self::$verified[ $token ];
		}
		$result = true;
		if ( empty( $data['success'] ) ) {
			$result = self::error( 'failed' );
		} elseif ( 'recaptcha3' === $p ) {
			$score  = isset( $data['score'] ) ? (float) $data['score'] : 0.0;
			$action = isset( $data['action'] ) ? (string) $data['action'] : '';
			if ( $score < (int) QBLS_Settings::get( 'captcha_score' ) / 100 || ( '' !== $action && str_replace( '-', '_', $form ) !== $action ) ) {
				$result = self::error( 'score' );
			}
		}
		self::$verified[ $token ] = $result;
		return $result;
	}

	/** Log a failed check and count it against the address (forms that are not sign-ins can opt out). */
	public static function failed( $form, $username, WP_Error $error ) {
		$forms = self::form_options();
		QBLS_Log::add(
			'captcha_failed',
			array(
				'username' => (string) $username,
				'detail'   => ( $forms[ $form ] ?? (string) $form ) . ' form: ' . $error->get_error_message(),
			)
		);
		/**
		 * Whether a failed check on this form counts toward Login Limits.
		 *
		 * @param bool   $count True to count it.
		 * @param string $form  Form key.
		 */
		if ( apply_filters( 'qbls_captcha_count_failure', true, (string) $form ) && class_exists( 'QBLS_Limiter' ) ) {
			QBLS_Limiter::record_failure( (string) $username, 'captcha' );
		}
	}

	/**
	 * Which form, if any, the current request was posted from.
	 *
	 * @param string $kind 'login' or 'lostpassword'.
	 */
	private static function posted_form( $kind ) {
		$form = '';
		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- only reads which form posted.
		if ( 'login' === $kind && self::on_page( 'wp-login.php' ) && isset( $_POST['log'] ) ) {
			$form = self::form_enabled( 'login' ) ? 'login' : '';
		} elseif ( 'lostpassword' === $kind && self::on_page( 'wp-login.php' ) ) {
			$form = 'lostpassword';
		}
		/**
		 * The form a sign-in or lost password request was posted from ('' for none this plugin checks).
		 *
		 * @param string $form Form key.
		 * @param string $kind 'login' or 'lostpassword'.
		 */
		return (string) apply_filters( 'qbls_captcha_posted_form', $form, $kind );
	}

	public static function check_login( $user, $username, $password ) {
		if ( self::is_api_request() || ! self::is_post() ) {
			return $user;
		}
		$form = self::posted_form( 'login' );
		if ( '' === $form || '' === (string) $username || ! self::needed( $form ) ) {
			return $user;
		}
		$check = self::check( $form );
		if ( true === $check ) {
			return $user;
		}
		self::failed( $form, $username, $check );
		return $check;
	}

	public static function check_register( $errors, $login = '', $email = '' ) {
		if ( ! self::on_page( 'wp-login.php' ) || ! self::needed( 'register' ) ) {
			return $errors;
		}
		$check = self::check( 'register' );
		if ( true !== $check ) {
			self::failed( 'register', $login, $check );
			$errors->add( 'qbls_captcha', $check->get_error_message() );
		}
		return $errors;
	}

	public static function check_lostpassword( $errors, $user_data = null ) {
		$form = self::posted_form( 'lostpassword' );
		if ( '' === $form || ! self::needed( $form ) || ! is_wp_error( $errors ) ) {
			return;
		}
		$check = self::check( $form );
		if ( true !== $check ) {
			self::failed( $form, $user_data instanceof WP_User ? $user_data->user_login : '', $check );
			$errors->add( 'qbls_captcha', $check->get_error_message() );
		}
	}

	/* ------------------------------------------------------------------ *
	 * Admin
	 * ------------------------------------------------------------------ */

	/**
	 * Check a secret key: the provider is asked to verify a made-up response. A good secret
	 * comes back with "invalid-input-response", a bad one with "invalid-input-secret".
	 */
	public static function ajax_test() {
		$p = sanitize_key( (string) QBLS_Admin::param( 'provider' ) );
		if ( ! in_array( $p, self::providers(), true ) || ! self::info( $p ) ) {
			return new WP_Error( 'qbls_captcha', 'Choose a CAPTCHA service first.' );
		}
		$secret = trim( sanitize_text_field( (string) QBLS_Admin::param( 'secret' ) ) );
		if ( '' === $secret ) {
			$secret = (string) QBLS_Settings::get( 'captcha_' . $p . '_secret' );
		}
		if ( '' === $secret ) {
			return new WP_Error( 'qbls_captcha', 'Enter the secret key first.' );
		}
		$info     = self::info( $p );
		$response = wp_remote_post(
			$info['verify'],
			array(
				'timeout' => 10,
				'body'    => array(
					'secret'   => $secret,
					'response' => 'qbls-key-check',
				),
			)
		);
		if ( is_wp_error( $response ) ) {
			return new WP_Error( 'qbls_captcha', 'Could not reach ' . $info['name'] . ': ' . $response->get_error_message() );
		}
		$data = json_decode( wp_remote_retrieve_body( $response ), true );
		if ( ! is_array( $data ) ) {
			return new WP_Error( 'qbls_captcha', $info['name'] . ' sent an unexpected answer (HTTP ' . (int) wp_remote_retrieve_response_code( $response ) . ').' );
		}
		$codes = array_map( 'strval', (array) ( $data['error-codes'] ?? array() ) );
		if ( array_intersect( $codes, array( 'invalid-input-secret', 'missing-input-secret', 'invalid-keys', 'sitekey-secret-mismatch' ) ) ) {
			return new WP_Error( 'qbls_captcha', $info['name'] . ' does not accept this secret key. Copy it again from your ' . $info['name'] . ' dashboard.' );
		}
		if ( ! empty( $data['success'] ) || in_array( 'invalid-input-response', $codes, true ) || in_array( 'timeout-or-duplicate', $codes, true ) ) {
			return array( 'message' => 'The secret key works. Open the login page to check that the widget shows.' );
		}
		return new WP_Error( 'qbls_captcha', $info['name'] . ' answered: ' . ( $codes ? implode( ', ', $codes ) : 'no details' ) . '.' );
	}
}
