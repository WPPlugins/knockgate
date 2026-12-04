<?php
/**
 * Hardening: XML-RPC, username discovery, vague login errors, application passwords, session length.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class QBLS_Hardening {

	/** @var string Session token of the sign-in being completed. */
	private static $token = '';

	public static function schema() {
		return array(
			'xmlrpc_mode'      => array( 'type' => 'enum', 'default' => 'on', 'options' => array( 'on', 'no_auth', 'off' ) ),
			'stop_enumeration' => array( 'type' => 'bool', 'default' => 1 ),
			'generic_errors'   => array( 'type' => 'bool', 'default' => 1 ),
			'app_passwords'    => array( 'type' => 'enum', 'default' => 'on', 'options' => array( 'on', 'admins', 'off' ) ),
			'session_hours'    => array( 'type' => 'int', 'default' => 48, 'min' => 1, 'max' => 8760 ),
			'remember_days'    => array( 'type' => 'int', 'default' => 14, 'min' => 1, 'max' => 365 ),
			'single_session'   => array( 'type' => 'bool', 'default' => 0 ),
			'hide_wp_version'  => array( 'type' => 'bool', 'default' => 0 ),
		);
	}

	public static function init() {
		$xmlrpc = QBLS_Settings::get( 'xmlrpc_mode' );
		if ( 'no_auth' === $xmlrpc ) {
			add_filter( 'xmlrpc_enabled', '__return_false' );
			add_filter( 'xmlrpc_methods', array( __CLASS__, 'xmlrpc_methods' ) );
		} elseif ( 'off' === $xmlrpc ) {
			add_filter( 'xmlrpc_enabled', '__return_false' );
			add_filter( 'xmlrpc_methods', '__return_empty_array' );
			add_action( 'init', array( __CLASS__, 'block_xmlrpc' ), 0 );
			add_filter( 'wp_headers', array( __CLASS__, 'remove_pingback_header' ) );
			remove_action( 'wp_head', 'rsd_link' );
		}

		if ( QBLS_Settings::get( 'stop_enumeration' ) ) {
			add_action( 'template_redirect', array( __CLASS__, 'block_author_scan' ), 1 );
			add_filter( 'rest_endpoints', array( __CLASS__, 'rest_endpoints' ) );
			add_filter( 'wp_sitemaps_add_provider', array( __CLASS__, 'sitemaps_provider' ), 10, 2 );
			add_filter( 'oembed_response_data', array( __CLASS__, 'oembed_data' ) );
		}

		if ( QBLS_Settings::get( 'generic_errors' ) ) {
			add_filter( 'wp_login_errors', array( __CLASS__, 'generic_errors' ), 50 );
			add_action( 'lostpassword_post', array( __CLASS__, 'generic_lostpassword' ), 50, 2 );
		}

		$app = QBLS_Settings::get( 'app_passwords' );
		if ( 'off' === $app ) {
			add_filter( 'wp_is_application_passwords_available', '__return_false' );
		} elseif ( 'admins' === $app ) {
			add_filter( 'wp_is_application_passwords_available_for_user', array( __CLASS__, 'app_passwords_for_user' ), 10, 2 );
		}

		add_filter( 'auth_cookie_expiration', array( __CLASS__, 'cookie_expiration' ), 20, 3 );

		if ( QBLS_Settings::get( 'single_session' ) ) {
			add_action( 'set_logged_in_cookie', array( __CLASS__, 'capture_token' ), 10, 6 );
			add_action( 'wp_login', array( __CLASS__, 'end_other_sessions' ), 30, 2 );
		}

		if ( ! QBLS::has( 'access' ) ) {
			add_filter( 'authenticate', array( __CLASS__, 'refuse_temp_user' ), 100 );
			add_filter( 'determine_current_user', array( __CLASS__, 'drop_temp_user' ), 99 );
		}

		if ( QBLS_Settings::get( 'hide_wp_version' ) ) {
			remove_action( 'wp_head', 'wp_generator' );
			add_filter( 'the_generator', '__return_empty_string' );
		}
	}

	/** Remove only the methods that take a username and password. */
	public static function xmlrpc_methods( $methods ) {
		foreach ( array_keys( $methods ) as $name ) {
			if ( 0 === strpos( $name, 'wp.' ) || 0 === strpos( $name, 'blogger.' ) || 0 === strpos( $name, 'metaWeblog.' ) || 0 === strpos( $name, 'mt.' ) ) {
				unset( $methods[ $name ] );
			}
		}
		unset( $methods['system.multicall'] );
		return $methods;
	}

	public static function block_xmlrpc() {
		if ( defined( 'XMLRPC_REQUEST' ) && XMLRPC_REQUEST ) {
			status_header( 403 );
			header( 'Content-Type: text/plain; charset=utf-8' );
			echo 'XML-RPC is turned off on this site.';
			exit;
		}
	}

	public static function remove_pingback_header( $headers ) {
		unset( $headers['X-Pingback'] );
		return $headers;
	}

	/**
	 * ?author= scans by guests go to the home page. Any value counts, not only digits, because WordPress turns
	 * values such as "1x" into an author ID and would redirect to that author's archive.
	 */
	public static function block_author_scan() {
		if ( is_user_logged_in() ) {
			return;
		}
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- presence check of a public query var, the value is not used.
		if ( isset( $_GET['author'] ) ) {
			wp_safe_redirect( home_url( '/' ), 301 );
			exit;
		}
	}

	public static function rest_endpoints( $endpoints ) {
		if ( is_user_logged_in() ) {
			return $endpoints;
		}
		foreach ( array_keys( $endpoints ) as $route ) {
			if ( 0 === strpos( $route, '/wp/v2/users' ) ) {
				unset( $endpoints[ $route ] );
			}
		}
		return $endpoints;
	}

	public static function sitemaps_provider( $provider, $name ) {
		return 'users' === $name ? false : $provider;
	}

	public static function oembed_data( $data ) {
		unset( $data['author_name'], $data['author_url'] );
		return $data;
	}

	/** One message for unknown usernames and wrong passwords. */
	public static function generic_errors( $errors ) {
		if ( ! $errors instanceof WP_Error ) {
			return $errors;
		}
		$codes = array( 'invalid_username', 'invalid_email', 'incorrect_password' );
		$hit   = false;
		foreach ( $codes as $code ) {
			if ( $errors->get_error_messages( $code ) ) {
				$errors->remove( $code );
				$hit = true;
			}
		}
		if ( $hit ) {
			$errors->add( 'qbls_invalid', __( '<strong>Error:</strong> The username, email address or password is incorrect.', 'knockgate' ) );
		}
		return $errors;
	}

	/** "Lost password" for an unknown account looks exactly like a sent email, so it can't be used to find usernames. */
	public static function generic_lostpassword( $errors, $user_data = false ) {
		if ( $user_data || ! $errors instanceof WP_Error || empty( $GLOBALS['pagenow'] ) || 'wp-login.php' !== $GLOBALS['pagenow'] ) {
			return;
		}
		$codes = $errors->get_error_codes();
		if ( array_diff( $codes, array( 'invalid_email', 'invalidcombo' ) ) ) {
			return;
		}
		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- core lost password form has no nonce; read only.
		if ( empty( $_POST['user_login'] ) ) {
			return;
		}
		wp_safe_redirect( QBLS::login_url( array( 'checkemail' => 'confirm' ) ) );
		exit;
	}

	/**
	 * Temporary users come from access links of the Pro add-on. While that feature is not active they
	 * can't sign in and their open sessions stop working.
	 */
	private static function is_temp_user( $user_id ) {
		return $user_id && get_user_meta( (int) $user_id, 'qbls_temp', true );
	}

	public static function refuse_temp_user( $user ) {
		if ( $user instanceof WP_User && self::is_temp_user( $user->ID ) ) {
			return new WP_Error( 'qbls_temp_user', __( '<strong>Error:</strong> This temporary account cannot sign in right now.', 'knockgate' ) );
		}
		return $user;
	}

	public static function drop_temp_user( $user_id ) {
		return self::is_temp_user( $user_id ) ? 0 : $user_id;
	}

	public static function app_passwords_for_user( $available, $user ) {
		return $available && $user instanceof WP_User && user_can( $user, 'manage_options' );
	}

	public static function cookie_expiration( $length, $user_id = 0, $remember = false ) {
		return $remember ? DAY_IN_SECONDS * (int) QBLS_Settings::get( 'remember_days' ) : HOUR_IN_SECONDS * (int) QBLS_Settings::get( 'session_hours' );
	}

	public static function capture_token( $cookie, $expire, $expiration, $user_id, $scheme, $token ) {
		self::$token = (string) $token;
	}

	/** Keep only the session that was just created. */
	public static function end_other_sessions( $login, $user ) {
		if ( '' === self::$token || ! $user instanceof WP_User ) {
			return;
		}
		$manager = WP_Session_Tokens::get_instance( $user->ID );
		$manager->destroy_others( self::$token );
	}
}
