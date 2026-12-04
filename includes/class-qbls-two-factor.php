<?php
/**
 * Two-factor sign-in by email code, optional per person and required for chosen roles.
 *
 * Password logins: the authenticate filter marks a 2FA user as pending, the auth cookies are held back,
 * the session WordPress created is destroyed on wp_login (priority 1) and the visitor is sent to
 * wp-login.php?action=qbls_2fa. Sign-ins an add-on completes itself call complete_login() directly.
 *
 * Other methods can be added through the qbls_twofa_* filters. A person who turned on a method this copy
 * does not know (because the add-on that provides it is off) gets email codes instead, so two-factor never
 * turns itself off for them.
 *
 * User meta: qbls_2fa_methods (method keys the person turned on), qbls_2fa_challenge (pending challenge).
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class QBLS_Two_Factor {

	const CHALLENGE_TTL = 900;
	const BIND_COOKIE   = 'qbls_2fa_bind';

	/** Every user meta key of two-factor sign-in, also the ones an add-on writes, so a reset is complete. */
	const USER_KEYS = array( 'qbls_2fa_methods', 'qbls_2fa_challenge', 'qbls_2fa_setup_required', 'qbls_2fa_devices', 'qbls_totp_secret', 'qbls_totp_last', 'qbls_totp_pending', 'qbls_totp_since', 'qbls_backup_codes' );

	/** @var int User ID whose password login waits for a second factor. */
	private static $pending = 0;

	/** @var string Session token WordPress created for the pending user. */
	private static $pending_token = '';

	/** @var bool True while this class completes a sign-in itself. */
	private static $guard = false;

	public static function schema() {
		return array(
			'twofa_enabled'        => array( 'type' => 'bool', 'default' => 1 ),
			'twofa_roles'          => array( 'type' => 'list', 'default' => array() ),
			'twofa_email_digits'   => array( 'type' => 'enum', 'default' => '6', 'options' => array( '6', '8' ) ),
			'twofa_email_minutes'  => array( 'type' => 'int', 'default' => 10, 'min' => 2, 'max' => 60 ),
			'twofa_resend_seconds' => array( 'type' => 'int', 'default' => 60, 'min' => 15, 'max' => 600 ),
			'twofa_max_tries'      => array( 'type' => 'int', 'default' => 5, 'min' => 1, 'max' => 20 ),
			'twofa_block_api'      => array( 'type' => 'bool', 'default' => 1 ),
		);
	}

	public static function init() {
		add_filter( 'manage_users_columns', array( __CLASS__, 'users_column' ) );
		add_filter( 'wpmu_users_columns', array( __CLASS__, 'users_column' ) );
		add_filter( 'manage_users_custom_column', array( __CLASS__, 'users_column_value' ), 10, 3 );

		if ( ! QBLS_Settings::get( 'twofa_enabled' ) ) {
			return;
		}
		add_filter( 'authenticate', array( __CLASS__, 'mark_pending' ), PHP_INT_MAX, 3 );
		add_action( 'set_logged_in_cookie', array( __CLASS__, 'capture_token' ), 10, 6 );
		add_filter( 'send_auth_cookies', array( __CLASS__, 'hold_cookies' ), PHP_INT_MAX, 4 );
		add_action( 'wp_login', array( __CLASS__, 'intercept' ), 1, 2 );
		add_action( 'login_form_qbls_2fa', array( __CLASS__, 'screen' ) );
		add_filter( 'wp_login_errors', array( __CLASS__, 'login_errors' ) );
	}

	/* ------------------------------------------------------------------ *
	 * Methods per user
	 * ------------------------------------------------------------------ */

	/** Method keys this copy can check, in preference order. */
	public static function methods() {
		$list = (array) apply_filters( 'qbls_twofa_methods', array( 'email' ) );
		return array_values( array_unique( array_filter( array_map( 'sanitize_key', $list ) ) ) );
	}

	/** Methods that only count next to another one (one-time recovery codes, for example). */
	public static function extra_methods() {
		return array_values( (array) apply_filters( 'qbls_twofa_extra_methods', array() ) );
	}

	/** Method labels for the UI. */
	public static function labels() {
		return (array) apply_filters(
			'qbls_twofa_labels',
			array(
				'email' => __( 'Email code', 'knockgate' ),
			)
		);
	}

	/** Method keys saved for the user, as stored (also ones this copy does not know). */
	public static function saved_methods( $user_id ) {
		$saved = get_user_meta( (int) $user_id, 'qbls_2fa_methods', true );
		if ( ! is_array( $saved ) ) {
			return array();
		}
		return array_values( array_unique( array_filter( array_map( 'sanitize_key', array_filter( $saved, 'is_string' ) ) ) ) );
	}

	/** Methods the user turned on (and that still work), in preference order. */
	public static function user_methods( $user_id ) {
		$user_id = (int) $user_id;
		$saved   = self::saved_methods( $user_id );
		$out     = in_array( 'email', $saved, true ) ? array( 'email' ) : array();
		/**
		 * Methods of a user that work right now, in preference order. An add-on adds the ones it provides.
		 *
		 * @param string[] $out     Methods.
		 * @param int      $user_id User ID.
		 * @param string[] $saved   Method keys saved for the user.
		 */
		$out = (array) apply_filters( 'qbls_twofa_user_methods', $out, $user_id, $saved );
		return array_values( array_intersect( self::methods(), $out ) );
	}

	/** The user's methods that are enough on their own. */
	public static function primary_methods( $user_id ) {
		return array_values( array_diff( self::user_methods( $user_id ), self::extra_methods() ) );
	}

	/** Saved methods this copy does not know right now (their add-on is off). */
	public static function unavailable_methods( $user_id ) {
		return array_values( array_diff( self::saved_methods( $user_id ), self::methods() ) );
	}

	public static function set_method( $user_id, $method, $on ) {
		$user_id = (int) $user_id;
		$method  = sanitize_key( (string) $method );
		$saved   = array_values( array_diff( self::saved_methods( $user_id ), array( $method ) ) );
		if ( $on ) {
			$saved[] = $method;
		}
		$known = self::methods();
		$saved = array_values( array_unique( array_merge( array_intersect( $known, $saved ), array_diff( $saved, $known ) ) ) );
		if ( $saved ) {
			update_user_meta( $user_id, 'qbls_2fa_methods', $saved );
		} else {
			delete_user_meta( $user_id, 'qbls_2fa_methods' );
		}
		/**
		 * A method was turned on or off for a user.
		 *
		 * @param int    $user_id User ID.
		 * @param string $method  Method key.
		 * @param bool   $on      True when turned on.
		 */
		do_action( 'qbls_twofa_method_changed', $user_id, $method, (bool) $on );
	}

	/** Remove every method, secret, code and trusted device of a user. */
	public static function reset_user( $user_id ) {
		foreach ( self::USER_KEYS as $key ) {
			delete_user_meta( (int) $user_id, $key );
		}
		do_action( 'qbls_twofa_reset_user', (int) $user_id );
	}

	/** Methods people may use on this site. */
	public static function allowed_methods() {
		return array_values( array_intersect( self::methods(), (array) apply_filters( 'qbls_twofa_allowed_methods', array( 'email' ) ) ) );
	}

	/** True when one of the user's roles must use two-factor. */
	public static function role_required( $user ) {
		$roles = (array) QBLS_Settings::get( 'twofa_roles' );
		if ( ! $roles || ! $user instanceof WP_User ) {
			return false;
		}
		if ( class_exists( 'QBLS_Access' ) && method_exists( 'QBLS_Access', 'is_temp_user' ) && QBLS_Access::is_temp_user( $user->ID ) ) {
			return false;
		}
		if ( in_array( 'administrator', $roles, true ) && is_multisite() && is_super_admin( $user->ID ) ) {
			return true;
		}
		return (bool) array_intersect( $roles, (array) $user->roles );
	}

	/** What a required user without a method gets: 'email', or what an add-on decides ('setup', ''). */
	public static function fallback() {
		return (string) apply_filters( 'qbls_twofa_fallback', 'email' );
	}

	/** Methods that can be used at sign-in right now (including the email fallback). */
	public static function active_methods( $user ) {
		if ( ! $user instanceof WP_User ) {
			return array();
		}
		$methods = array_values( array_intersect( self::user_methods( $user->ID ), self::allowed_methods() ) );
		if ( ! array_diff( $methods, self::extra_methods() ) ) {
			$methods = array();
		}
		if ( $methods ) {
			return $methods;
		}
		if ( ! is_email( $user->user_email ) ) {
			return array();
		}
		if ( self::unavailable_methods( $user->ID ) ) {
			return array( 'email' );
		}
		if ( self::role_required( $user ) && 'email' === self::fallback() ) {
			return array( 'email' );
		}
		return array();
	}

	public static function needs_challenge( $user ) {
		return QBLS_Settings::get( 'twofa_enabled' ) && (bool) self::active_methods( $user );
	}

	/** True when this browser may skip the code for the user (an add-on decides). */
	public static function trusted_device( $user_id ) {
		return (bool) apply_filters( 'qbls_twofa_trusted_device', false, (int) $user_id );
	}

	/** Unused backup codes of a user (0 unless an add-on provides them). */
	public static function backup_count( $user_id ) {
		return (int) apply_filters( 'qbls_twofa_backup_count', 0, (int) $user_id );
	}

	/** New backup codes in plain text, shown once (empty unless an add-on provides them). */
	public static function new_backup_codes( $user_id ) {
		return array_values( (array) apply_filters( 'qbls_twofa_new_backup_codes', array(), (int) $user_id ) );
	}

	/** Trusted devices of a user (empty unless an add-on provides them). */
	public static function devices( $user_id ) {
		return (array) apply_filters( 'qbls_twofa_devices', array(), (int) $user_id );
	}

	public static function forget_devices( $user_id ) {
		delete_user_meta( (int) $user_id, 'qbls_2fa_devices' );
		do_action( 'qbls_twofa_forget_devices', (int) $user_id );
	}

	/* ------------------------------------------------------------------ *
	 * Password login interception
	 * ------------------------------------------------------------------ */

	public static function mark_pending( $user, $username, $password ) {
		if ( ! $user instanceof WP_User || self::$guard || '' === (string) $password ) {
			return $user;
		}
		if ( did_action( 'application_password_did_authenticate' ) ) {
			return $user;
		}
		$api = ( defined( 'XMLRPC_REQUEST' ) && XMLRPC_REQUEST ) || ( defined( 'REST_REQUEST' ) && REST_REQUEST );
		if ( ! self::needs_challenge( $user ) ) {
			return $user;
		}
		if ( $api ) {
			if ( QBLS_Settings::get( 'twofa_block_api' ) ) {
				return new WP_Error( 'qbls_2fa_api', __( 'This account uses two-factor sign-in. Use an application password instead.', 'knockgate' ) );
			}
			return $user;
		}
		if ( self::trusted_device( $user->ID ) ) {
			QBLS_Log::set_method( 'trusted' );
			return $user;
		}
		self::$pending = (int) $user->ID;
		return $user;
	}

	public static function capture_token( $cookie, $expire, $expiration, $user_id, $scheme = 'logged_in', $token = '' ) {
		if ( self::$pending && (int) $user_id === self::$pending ) {
			self::$pending_token = (string) $token;
		}
	}

	public static function hold_cookies( $send, $expire = 0, $expiration = 0, $user_id = 0 ) {
		if ( self::$pending && ( ! $user_id || (int) $user_id === self::$pending ) ) {
			return false;
		}
		return $send;
	}

	public static function intercept( $login, $user = null ) {
		if ( self::$guard || ! self::$pending ) {
			return;
		}
		if ( ! $user instanceof WP_User ) {
			$user = get_user_by( 'login', $login );
		}
		if ( ! $user || (int) $user->ID !== self::$pending ) {
			return;
		}
		if ( '' !== self::$pending_token ) {
			WP_Session_Tokens::get_instance( $user->ID )->destroy( self::$pending_token );
		}
		self::$pending       = 0;
		self::$pending_token = '';

		// phpcs:disable WordPress.Security.NonceVerification.Missing, WordPress.Security.NonceVerification.Recommended -- the login form itself has no nonce; values are only carried forward.
		$remember = ! empty( $_POST['rememberme'] );
		$redirect = '';
		if ( isset( $_REQUEST['redirect_to'] ) ) {
			$redirect = esc_url_raw( wp_unslash( $_REQUEST['redirect_to'] ) );
		} elseif ( isset( $_REQUEST['redirect'] ) ) {
			$redirect = esc_url_raw( wp_unslash( $_REQUEST['redirect'] ) );
		}
		// phpcs:enable

		$url = self::start_challenge( $user, $remember, $redirect, 'password' );
		if ( wp_doing_ajax() || ( defined( 'REST_REQUEST' ) && REST_REQUEST ) ) {
			wp_send_json_error(
				array(
					'message'    => __( 'Two-factor verification is needed. Continue on the sign-in page.', 'knockgate' ),
					'redirect'   => $url,
					'two_factor' => true,
				),
				401
			);
		}
		wp_safe_redirect( $url );
		exit;
	}

	/**
	 * Sign a user in, asking for the second factor first when needed. Never returns.
	 *
	 * @param WP_User $user        User.
	 * @param bool    $remember    Remember me.
	 * @param string  $redirect_to Where to go afterwards.
	 * @param string  $method      'password', or how an add-on signed the user in (for example 'social:google').
	 */
	public static function complete_login( $user, $remember = false, $redirect_to = '', $method = 'password' ) {
		$method = sanitize_text_field( (string) $method );
		$skip   = ! QBLS_Settings::get( 'twofa_enabled' );
		/**
		 * Whether a sign-in this plugin completes skips the second step.
		 *
		 * @param bool    $skip   True to skip.
		 * @param WP_User $user   User.
		 * @param string  $method How the user signed in.
		 */
		$skip = (bool) apply_filters( 'qbls_twofa_skip', $skip, $user, $method );
		if ( ! $skip && self::needs_challenge( $user ) && ! self::trusted_device( $user->ID ) ) {
			wp_safe_redirect( self::start_challenge( $user, $remember, $redirect_to, $method ) );
			exit;
		}
		self::finish( $user, $remember, $redirect_to, $method );
	}

	/** Set the cookie, fire wp_login and redirect. Never returns. */
	private static function finish( $user, $remember, $redirect_to, $method ) {
		self::$guard = true;
		wp_set_auth_cookie( $user->ID, (bool) $remember );
		if ( class_exists( 'QBLS_Log' ) ) {
			QBLS_Log::set_method( substr( $method, 0, 32 ) );
		}
		do_action( 'wp_login', $user->user_login, $user ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- core hook, fired for a sign-in this plugin completes.
		self::$guard = false;

		$requested = (string) $redirect_to;
		$target    = '' !== $requested ? $requested : admin_url();
		$target    = apply_filters( 'login_redirect', $target, $requested, $user ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- core hook, fired for a sign-in this plugin completes.
		if ( ( '' === $requested || admin_url() === $target ) && ! $user->has_cap( 'edit_posts' ) ) {
			if ( is_multisite() && ! get_active_blog_for_user( $user->ID ) && ! is_super_admin( $user->ID ) ) {
				$target = user_admin_url();
			} else {
				$target = $user->has_cap( 'read' ) ? admin_url( 'profile.php' ) : home_url();
			}
		}
		$target = wp_validate_redirect( $target, admin_url() );

		if ( class_exists( 'QBLS_Passwords' ) && QBLS_Passwords::must_change( $user->ID ) ) {
			if ( false === strpos( $target, 'action=qbls_password' ) ) {
				$target = QBLS_Passwords::change_url( $target );
			}
		} else {
			/**
			 * Where a sign-in this plugin completed goes next.
			 *
			 * @param string  $target Address.
			 * @param WP_User $user   User.
			 */
			$target = (string) apply_filters( 'qbls_twofa_login_target', $target, $user );
		}
		wp_safe_redirect( $target );
		exit;
	}

	/* ------------------------------------------------------------------ *
	 * Challenges
	 * ------------------------------------------------------------------ */

	public static function cookie_args( $expires ) {
		return array(
			'expires'  => $expires,
			'path'     => SITECOOKIEPATH ? SITECOOKIEPATH : '/',
			'domain'   => COOKIE_DOMAIN ? COOKIE_DOMAIN : '',
			'secure'   => is_ssl(),
			'httponly' => true,
			'samesite' => 'Lax',
		);
	}

	/** Create a challenge, set the browser binding cookie and return the 2FA screen address. */
	public static function start_challenge( $user, $remember, $redirect_to, $origin ) {
		$token   = wp_generate_password( 40, false );
		$bind    = wp_generate_password( 40, false );
		$methods = self::active_methods( $user );
		$first   = $methods ? $methods[0] : 'email';

		update_user_meta(
			$user->ID,
			'qbls_2fa_challenge',
			array(
				'hash'     => hash( 'sha256', $token ),
				'bind'     => hash( 'sha256', $bind ),
				'expires'  => time() + self::CHALLENGE_TTL,
				'remember' => (bool) $remember,
				'redirect' => esc_url_raw( (string) $redirect_to ),
				'origin'   => substr( sanitize_text_field( (string) $origin ), 0, 24 ),
				'tries'    => 0,
				'method'   => $first,
				'email'    => array(),
			)
		);
		if ( ! headers_sent() ) {
			setcookie( self::BIND_COOKIE, $bind, self::cookie_args( time() + self::CHALLENGE_TTL ) );
		}
		$_COOKIE[ self::BIND_COOKIE ] = $bind;

		return QBLS::login_url(
			array(
				'action' => 'qbls_2fa',
				'qbls_u' => (int) $user->ID,
				'qbls_t' => $token,
			)
		);
	}

	/** Load a valid challenge for the request, or null. */
	private static function load_challenge( $user_id, $token ) {
		$challenge = get_user_meta( $user_id, 'qbls_2fa_challenge', true );
		if ( ! is_array( $challenge ) || empty( $challenge['hash'] ) || '' === $token ) {
			return null;
		}
		$bind = isset( $_COOKIE[ self::BIND_COOKIE ] ) ? sanitize_text_field( wp_unslash( $_COOKIE[ self::BIND_COOKIE ] ) ) : '';
		if ( ! hash_equals( $challenge['hash'], hash( 'sha256', $token ) ) || '' === $bind || ! hash_equals( $challenge['bind'], hash( 'sha256', $bind ) ) ) {
			return null;
		}
		if ( (int) $challenge['expires'] < time() ) {
			delete_user_meta( $user_id, 'qbls_2fa_challenge' );
			return null;
		}
		return $challenge;
	}

	private static function end_challenge( $user_id ) {
		delete_user_meta( $user_id, 'qbls_2fa_challenge' );
		if ( ! headers_sent() ) {
			setcookie( self::BIND_COOKIE, '', self::cookie_args( time() - YEAR_IN_SECONDS ) );
		}
	}

	/** Messages shown on the normal login form after a failed or expired challenge. */
	public static function login_errors( $errors ) {
		if ( ! isset( $_GET['qbls_2fa'] ) || ! $errors instanceof WP_Error ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- display only.
			return $errors;
		}
		$code = sanitize_key( wp_unslash( $_GET['qbls_2fa'] ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		if ( 'expired' === $code ) {
			$errors->add( 'qbls_2fa_expired', __( 'Your verification step expired or was opened in another browser. Please sign in again.', 'knockgate' ) );
		} elseif ( 'too_many' === $code ) {
			$errors->add( 'qbls_2fa_too_many', __( 'Too many wrong codes. Please sign in again.', 'knockgate' ) );
		}
		return $errors;
	}

	private static function back_to_login( $reason ) {
		wp_safe_redirect( QBLS::login_url( array( 'qbls_2fa' => $reason ) ) );
		exit;
	}

	/** The verification screen (wp-login.php?action=qbls_2fa). */
	public static function screen() {
		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- the challenge token authorises the screen; POSTs are nonce-checked below.
		$user_id = isset( $_REQUEST['qbls_u'] ) ? absint( $_REQUEST['qbls_u'] ) : 0;
		$token   = isset( $_REQUEST['qbls_t'] ) ? sanitize_text_field( wp_unslash( $_REQUEST['qbls_t'] ) ) : '';
		$user    = $user_id ? get_userdata( $user_id ) : false;
		$chal    = $user ? self::load_challenge( $user_id, $token ) : null;
		if ( ! $user || ! $chal ) {
			self::back_to_login( 'expired' );
		}

		$methods = self::active_methods( $user );
		if ( ! $methods ) {
			self::end_challenge( $user_id );
			self::finish( $user, $chal['remember'], $chal['redirect'], $chal['origin'] );
		}
		$method = isset( $_REQUEST['qbls_method'] ) ? sanitize_key( wp_unslash( $_REQUEST['qbls_method'] ) ) : (string) $chal['method'];
		if ( ! in_array( $method, $methods, true ) ) {
			$method = $methods[0];
		}
		if ( $method !== $chal['method'] ) {
			$chal['method'] = $method;
			update_user_meta( $user_id, 'qbls_2fa_challenge', $chal );
		}
		// phpcs:enable

		$errors  = new WP_Error();
		$message = '';
		$ip_ok   = class_exists( 'QBLS_Limiter' ) ? QBLS_Limiter::check_ip() : true;
		$is_post = isset( $_SERVER['REQUEST_METHOD'] ) && 'POST' === strtoupper( sanitize_text_field( wp_unslash( $_SERVER['REQUEST_METHOD'] ) ) );

		if ( is_wp_error( $ip_ok ) ) {
			$errors = $ip_ok;
		} elseif ( $is_post ) {
			$nonce = isset( $_POST['qbls_nonce'] ) ? sanitize_text_field( wp_unslash( $_POST['qbls_nonce'] ) ) : '';
			if ( ! wp_verify_nonce( $nonce, 'qbls_2fa_' . $user_id ) ) {
				$errors->add( 'qbls_nonce', __( 'The form expired. Please try again.', 'knockgate' ) );
			} else {
				$code = isset( $_POST['qbls_code'] ) ? sanitize_text_field( wp_unslash( $_POST['qbls_code'] ) ) : '';
				if ( '' === trim( $code ) ) {
					$errors->add( 'qbls_empty', __( 'Enter your code.', 'knockgate' ) );
				} elseif ( self::check_code( $user, $method, $code, $chal ) ) {
					self::end_challenge( $user_id );
					/**
					 * The second step was passed on the verification screen (its nonce is verified).
					 *
					 * @param WP_User $user   User.
					 * @param string  $method Method used.
					 */
					do_action( 'qbls_twofa_passed', $user, $method );
					self::log( 'twofa_ok', $user, $method );
					$label = 'password' === $chal['origin'] ? $method : $chal['origin'] . '+' . $method;
					self::finish( $user, $chal['remember'], $chal['redirect'], $label );
				} else {
					$chal = get_user_meta( $user_id, 'qbls_2fa_challenge', true );
					$chal = is_array( $chal ) ? $chal : array( 'tries' => 0 );
					++$chal['tries'];
					update_user_meta( $user_id, 'qbls_2fa_challenge', $chal );
					self::log( 'twofa_failed', $user, $method );
					if ( class_exists( 'QBLS_Limiter' ) ) {
						QBLS_Limiter::record_failure( $user->user_login, 'twofa' );
					}
					if ( $chal['tries'] >= (int) QBLS_Settings::get( 'twofa_max_tries' ) ) {
						self::end_challenge( $user_id );
						self::back_to_login( 'too_many' );
					}
					$text = self::screen_text( $method, $user );
					$errors->add( 'qbls_bad_code', $text['error'] );
				}
			}
		} elseif ( 'email' === $method ) {
			$resend = isset( $_GET['qbls_resend'], $_GET['_wpnonce'] ) && wp_verify_nonce( sanitize_text_field( wp_unslash( $_GET['_wpnonce'] ) ), 'qbls_resend_' . $user_id );
			$sent   = (int) ( $chal['email']['sent'] ?? 0 );
			$valid  = $sent && (int) ( $chal['email']['expires'] ?? 0 ) > time();
			if ( ! $valid || $resend ) {
				$wait = $sent + (int) QBLS_Settings::get( 'twofa_resend_seconds' ) - time();
				if ( $resend && $wait > 0 ) {
					/* translators: %d: seconds to wait */
					$errors->add( 'qbls_wait', sprintf( _n( 'Please wait %d second before asking for another code.', 'Please wait %d seconds before asking for another code.', $wait, 'knockgate' ), $wait ) );
				} elseif ( self::send_email_code( $user, $chal ) ) {
					$message = $resend ? __( 'A new code is on its way.', 'knockgate' ) : '';
				} else {
					$errors->add( 'qbls_mail', __( 'The email could not be sent. Try another method or contact the site owner.', 'knockgate' ) );
				}
			}
		}

		self::render( $user, $token, $method, $methods, $errors, $message );
		exit;
	}

	private static function check_code( $user, $method, $code, $chal ) {
		if ( 'email' === $method ) {
			$code = preg_replace( '/\D+/', '', $code );
			$hash = $chal['email']['hash'] ?? '';
			if ( '' === $hash || (int) ( $chal['email']['expires'] ?? 0 ) < time() ) {
				return false;
			}
			return hash_equals( $hash, self::email_hash( $user->ID, $code ) );
		}
		/**
		 * Check a code of a method an add-on provides.
		 *
		 * @param bool    $ok     True when the code is right.
		 * @param string  $method Method key.
		 * @param WP_User $user   User.
		 * @param string  $code   Code as entered.
		 */
		return true === apply_filters( 'qbls_twofa_check_code', false, $method, $user, $code );
	}

	private static function email_hash( $user_id, $code ) {
		return hash_hmac( 'sha256', $user_id . '|' . $code, wp_salt( 'auth' ) );
	}

	/** Email a fresh code and store its hash in the challenge. */
	private static function send_email_code( $user, $chal ) {
		$digits  = 8 === (int) QBLS_Settings::get( 'twofa_email_digits' ) ? 8 : 6;
		$code    = str_pad( (string) random_int( 0, ( 10 ** $digits ) - 1 ), $digits, '0', STR_PAD_LEFT );
		$minutes = (int) QBLS_Settings::get( 'twofa_email_minutes' );
		$site    = wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES );

		/* translators: %s: site name */
		$subject = sprintf( __( '[%s] Your sign-in code', 'knockgate' ), $site );
		$lines   = array(
			/* translators: %s: the one-time code */
			sprintf( __( 'Your sign-in code is: %s', 'knockgate' ), $code ),
			'',
			/* translators: %d: minutes */
			sprintf( _n( 'It expires in %d minute and works once.', 'It expires in %d minutes and works once.', $minutes, 'knockgate' ), $minutes ),
			'',
			__( 'If you did not try to sign in, someone may know your password. Change it now.', 'knockgate' ),
			'',
			home_url( '/' ),
		);
		if ( ! wp_mail( $user->user_email, $subject, implode( "\n", $lines ) ) ) {
			return false;
		}
		$chal['email'] = array(
			'hash'    => self::email_hash( $user->ID, $code ),
			'expires' => time() + $minutes * MINUTE_IN_SECONDS,
			'sent'    => time(),
		);
		update_user_meta( $user->ID, 'qbls_2fa_challenge', $chal );
		self::log( 'twofa_code_sent', $user, 'email' );
		return true;
	}

	private static function log( $event, $user, $method ) {
		if ( class_exists( 'QBLS_Log' ) ) {
			QBLS_Log::add(
				$event,
				array(
					'user_id'  => (int) $user->ID,
					'username' => $user->user_login,
					'method'   => $method,
				)
			);
		}
	}

	/**
	 * Words of the verification screen for a method.
	 *
	 * @return array [ switch (link to change to it), intro, label, numeric (bool), error ]
	 */
	private static function screen_text( $method, $user ) {
		$text = array(
			'switch'  => __( 'Use another method', 'knockgate' ),
			'intro'   => __( 'Enter your verification code.', 'knockgate' ),
			'label'   => __( 'Verification code', 'knockgate' ),
			'numeric' => true,
			'error'   => __( 'That code is not correct. Try again.', 'knockgate' ),
		);
		if ( 'email' === $method ) {
			$text['switch'] = __( 'Email me a code', 'knockgate' );
			/* translators: %s: masked email address */
			$text['intro'] = sprintf( __( 'We sent a code to %s. Enter it below.', 'knockgate' ), self::mask_email( $user->user_email ) );
		}
		return wp_parse_args( (array) apply_filters( 'qbls_twofa_screen_text', $text, $method, $user ), $text );
	}

	private static function render( $user, $token, $method, $methods, $errors, $message ) {
		$base = array(
			'action' => 'qbls_2fa',
			'qbls_u' => (int) $user->ID,
			'qbls_t' => $token,
		);
		$text = self::screen_text( $method, $user );

		do_action( 'qbls_custom_screen' );
		login_header( __( 'Two-factor verification', 'knockgate' ), $message ? '<p class="message">' . esc_html( $message ) . '</p>' : '', $errors );
		?>
		<form name="qbls_2fa" id="qbls-2fa-form" class="qbls-form" action="<?php echo esc_url( QBLS::login_url( $base ) ); ?>" method="post" autocomplete="off">
			<p class="qbls-form-title"><?php esc_html_e( 'Two-factor verification', 'knockgate' ); ?></p>
			<p class="qbls-note"><?php echo esc_html( $text['intro'] ); ?></p>
			<p>
				<label for="qbls-code"><?php echo esc_html( $text['label'] ); ?></label>
				<input type="text" name="qbls_code" id="qbls-code" class="qbls-code-input input" value="" size="20" autocomplete="<?php echo $text['numeric'] ? 'one-time-code' : 'off'; ?>" inputmode="<?php echo $text['numeric'] ? 'numeric' : 'text'; ?>" spellcheck="false" required>
			</p>
			<?php
			/**
			 * Extra fields inside the verification form.
			 *
			 * @param WP_User $user   User.
			 * @param string  $method Method shown.
			 */
			do_action( 'qbls_twofa_form_fields', $user, $method );
			?>
			<input type="hidden" name="qbls_method" value="<?php echo esc_attr( $method ); ?>">
			<?php wp_nonce_field( 'qbls_2fa_' . (int) $user->ID, 'qbls_nonce', false ); ?>
			<p class="submit">
				<input type="submit" name="wp-submit" id="wp-submit" class="button button-primary button-large" value="<?php esc_attr_e( 'Verify', 'knockgate' ); ?>">
			</p>
		</form>
		<ul class="qbls-alt-methods">
			<?php if ( 'email' === $method ) : ?>
				<li><a href="<?php echo esc_url( wp_nonce_url( QBLS::login_url( $base + array( 'qbls_method' => 'email', 'qbls_resend' => 1 ) ), 'qbls_resend_' . (int) $user->ID ) ); ?>"><?php esc_html_e( 'Send the code again', 'knockgate' ); ?></a></li>
			<?php endif; ?>
			<?php foreach ( $methods as $other ) : ?>
				<?php
				if ( $other === $method ) {
					continue;
				}
				$other_text = self::screen_text( $other, $user );
				?>
				<li><a href="<?php echo esc_url( QBLS::login_url( $base + array( 'qbls_method' => $other ) ) ); ?>"><?php echo esc_html( $other_text['switch'] ); ?></a></li>
			<?php endforeach; ?>
			<li><a href="<?php echo esc_url( wp_login_url() ); ?>"><?php esc_html_e( 'Start over', 'knockgate' ); ?></a></li>
		</ul>
		<?php
		login_footer( 'qbls-code' );
	}

	private static function mask_email( $email ) {
		$parts = explode( '@', (string) $email, 2 );
		if ( 2 !== count( $parts ) ) {
			return '';
		}
		$name = $parts[0];
		$keep = max( 1, min( 3, (int) floor( strlen( $name ) / 3 ) ) );
		return substr( $name, 0, $keep ) . str_repeat( '*', max( 2, strlen( $name ) - $keep ) ) . '@' . $parts[1];
	}

	/* ------------------------------------------------------------------ *
	 * Users list, coverage
	 * ------------------------------------------------------------------ */

	public static function users_column( $columns ) {
		$columns['qbls_2fa'] = __( 'Two-factor', 'knockgate' );
		return $columns;
	}

	public static function users_column_value( $value, $column, $user_id ) {
		if ( 'qbls_2fa' !== $column ) {
			return $value;
		}
		$labels = self::labels();
		$names  = array();
		foreach ( self::primary_methods( $user_id ) as $method ) {
			if ( isset( $labels[ $method ] ) ) {
				$names[] = $labels[ $method ];
			}
		}
		if ( $names ) {
			return esc_html( implode( ', ', $names ) );
		}
		$user = get_userdata( $user_id );
		if ( $user && self::unavailable_methods( $user_id ) && is_email( $user->user_email ) ) {
			return esc_html__( 'Email code (in place of another method)', 'knockgate' );
		}
		if ( $user && self::role_required( $user ) ) {
			return 'email' === self::fallback() ? esc_html__( 'Email code (required)', 'knockgate' ) : '<span style="color:#b32d2e">' . esc_html__( 'Required, not set up', 'knockgate' ) . '</span>';
		}
		return esc_html__( 'Off', 'knockgate' );
	}

	/**
	 * Users per role and how many have a method turned on (current site).
	 *
	 * @return array role => [ 'name', 'total', 'on', 'required' ]
	 */
	public static function coverage() {
		global $wpdb;
		$on_ids = $wpdb->get_col( $wpdb->prepare( "SELECT user_id FROM {$wpdb->usermeta} WHERE meta_key = %s AND meta_value <> ''", 'qbls_2fa_methods' ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		$on_ids = array_map( 'intval', (array) $on_ids );
		$roles  = (array) QBLS_Settings::get( 'twofa_roles' );
		$counts = count_users();
		$out    = array();
		foreach ( QBLS_Settings::role_options() as $role => $name ) {
			$total = (int) ( $counts['avail_roles'][ $role ] ?? 0 );
			if ( ! $total ) {
				continue;
			}
			$on = 0;
			if ( $on_ids ) {
				$on = count(
					get_users(
						array(
							'role'    => $role,
							'include' => $on_ids,
							'fields'  => 'ID',
							'number'  => -1,
						)
					)
				);
			}
			$out[ $role ] = array(
				'name'     => $name,
				'total'    => $total,
				'on'       => $on,
				'required' => in_array( $role, $roles, true ),
			);
		}
		return $out;
	}
}
