<?php
/**
 * Password rules: minimum length and no common passwords, checked wherever a password is set.
 *
 * More rules can be added through the qbls_password_rules filter, and a forced password change through
 * the qbls_password_must_change filter.
 *
 * User meta: qbls_pw_changed (time of the last change), qbls_pw_must_change (a pending change request).
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class QBLS_Passwords {

	public static function schema() {
		return array(
			'pw_policy'       => array( 'type' => 'bool', 'default' => 1 ),
			'pw_roles'        => array( 'type' => 'list', 'default' => array() ),
			'pw_min_length'   => array( 'type' => 'int', 'default' => 12, 'min' => 6, 'max' => 64 ),
			'pw_block_common' => array( 'type' => 'bool', 'default' => 1 ),
		);
	}

	public static function init() {
		add_action( 'user_profile_update_errors', array( __CLASS__, 'profile_errors' ), 10, 3 );
		add_action( 'validate_password_reset', array( __CLASS__, 'reset_errors' ), 10, 2 );
		add_action( 'woocommerce_save_account_details_errors', array( __CLASS__, 'woo_account_errors' ), 10, 2 );
		add_action( 'woocommerce_register_post', array( __CLASS__, 'woo_register_errors' ), 10, 3 );
		add_action( 'after_password_reset', array( __CLASS__, 'after_reset' ), 10, 1 );
		add_action( 'profile_update', array( __CLASS__, 'after_update' ), 10, 2 );
	}

	/* ------------------------------------------------------------------ *
	 * Rules
	 * ------------------------------------------------------------------ */

	/** True when the rules apply to this user (or to a new user with $role). */
	public static function policy_applies( $user = null, $role = '' ) {
		if ( ! QBLS_Settings::get( 'pw_policy' ) ) {
			return false;
		}
		$roles = (array) QBLS_Settings::get( 'pw_roles' );
		if ( ! $roles ) {
			return true;
		}
		$have = $user instanceof WP_User ? (array) $user->roles : array();
		if ( $role ) {
			$have[] = $role;
		}
		if ( ! $have ) {
			$have[] = get_option( 'default_role', 'subscriber' );
		}
		return (bool) array_intersect( $roles, $have );
	}

	/**
	 * Each rule and whether the password meets it.
	 *
	 * @param string              $password Password.
	 * @param WP_User|object|null $user     The account (for rules that look at it).
	 * @param bool                $remote   Also run rules that ask another service.
	 * @return array[] [ 'key', 'label', 'ok' ] ('ok' is null when a rule was not checked)
	 */
	public static function rules( $password, $user = null, $remote = false ) {
		$password = (string) $password;
		$min      = (int) QBLS_Settings::get( 'pw_min_length' );
		$length   = function_exists( 'mb_strlen' ) ? mb_strlen( $password, 'UTF-8' ) : strlen( $password );
		$out      = array(
			array(
				'key'   => 'length',
				/* translators: %d: minimum number of characters */
				'label' => sprintf( _n( 'At least %d character', 'At least %d characters', $min, 'knockgate' ), $min ),
				'ok'    => $length >= $min,
			),
		);
		if ( QBLS_Settings::get( 'pw_block_common' ) ) {
			$out[] = array(
				'key'   => 'common',
				'label' => __( 'Not a commonly used password', 'knockgate' ),
				'ok'    => '' !== $password && ! self::is_common( $password ),
			);
		}
		/**
		 * Password rules. An add-on adds its own.
		 *
		 * @param array[]             $out      Rules: [ 'key', 'label', 'ok' ].
		 * @param string              $password Password.
		 * @param WP_User|object|null $user     The account.
		 * @param bool                $remote   Also run rules that ask another service.
		 */
		return array_values( (array) apply_filters( 'qbls_password_rules', $out, $password, $user, (bool) $remote ) );
	}

	/**
	 * Check a password against the rules.
	 *
	 * @return true|WP_Error
	 */
	public static function validate( $password, $user = null ) {
		$errors = new WP_Error();
		foreach ( self::rules( $password, $user, true ) as $rule ) {
			if ( false === $rule['ok'] ) {
				$errors->add(
					'qbls_pw_' . $rule['key'],
					/* translators: %s: the rule the password does not meet */
					sprintf( __( '<strong>Error:</strong> The password must meet this rule: %s.', 'knockgate' ), esc_html( lcfirst( $rule['label'] ) ) )
				);
			}
		}
		return $errors->has_errors() ? $errors : true;
	}

	/** Copy the messages of a failed validation into $errors and log the refusal. */
	public static function add_errors( $errors, $result, $user = null ) {
		if ( ! is_wp_error( $result ) ) {
			return;
		}
		foreach ( $result->get_error_codes() as $code ) {
			$errors->add( $code, $result->get_error_message( $code ) );
		}
		self::log( 'password_rejected', $user, implode( ', ', str_replace( 'qbls_pw_', '', $result->get_error_codes() ) ) );
	}

	public static function is_common( $password ) {
		$lower = strtolower( $password );
		$list  = array_flip( self::common_list() );
		if ( isset( $list[ $lower ] ) ) {
			return true;
		}
		$base = preg_replace( '/[\d\W_]+$/u', '', $lower );
		$base = preg_replace( '/^[\d\W_]+/u', '', (string) $base );
		return strlen( (string) $base ) >= 4 && isset( $list[ $base ] );
	}

	/** About 200 of the most used passwords and password roots. */
	public static function common_list() {
		return array(
			'123456', '123456789', '12345678', '1234567890', '12345', '1234567', '123123', '111111', '000000', '654321',
			'121212', '666666', '696969', '112233', '123321', '987654321', '1q2w3e4r', '1q2w3e4r5t', '1qaz2wsx', 'qwerty',
			'qwerty123', 'qwertyuiop', 'qwert', 'asdfgh', 'asdfghjkl', 'zxcvbnm', 'zxcvbn', 'qazwsx', 'password', 'passw0rd',
			'password1', 'password123', 'pass', 'pass123', 'p@ssw0rd', 'p@ssword', 'letmein', 'welcome', 'welcome1', 'admin',
			'admin123', 'administrator', 'root', 'toor', 'login', 'guest', 'master', 'secret', 'changeme', 'default',
			'iloveyou', 'monkey', 'dragon', 'football', 'baseball', 'basketball', 'soccer', 'hockey', 'superman', 'batman',
			'starwars', 'pokemon', 'princess', 'sunshine', 'shadow', 'michael', 'jennifer', 'jordan', 'hunter', 'buster',
			'charlie', 'thomas', 'robert', 'daniel', 'jessica', 'ashley', 'nicole', 'matthew', 'andrew', 'joshua',
			'freedom', 'whatever', 'trustno1', 'killer', 'cheese', 'computer', 'internet', 'samsung', 'apple', 'google',
			'abc123', 'abcd1234', 'abcdef', 'abcdefg', 'abcdefgh', 'a1b2c3', 'a1b2c3d4', 'aa123456', 'aaaaaa', 'zaq12wsx',
			'qwe123', 'asd123', 'zxc123', 'q1w2e3r4', 'q1w2e3r4t5', '1234qwer', 'qwer1234', 'test', 'test123', 'testing',
			'hello', 'hello123', 'hellohello', 'lovely', 'loveme', 'love', 'lover', 'family', 'friends', 'forever',
			'flower', 'summer', 'winter', 'spring', 'autumn', 'monday', 'tuesday', 'friday', 'january', 'december',
			'chocolate', 'cookie', 'banana', 'orange', 'pepper', 'ginger', 'tigger', 'ranger', 'yankees', 'liverpool',
			'chelsea', 'arsenal', 'barcelona', 'madrid', 'mustang', 'ferrari', 'porsche', 'mercedes', 'harley', 'corvette',
			'matrix', 'access', 'mypass', 'mypassword', 'passport', 'blessed', 'jesus', 'angel', 'angels', 'heaven',
			'qwertyui', 'asdf1234', 'zxcvbnm1', 'iloveu', 'ilovegod', 'myspace', 'facebook', 'youtube', 'instagram', 'wordpress',
			'website', 'business', 'company', 'office', 'server', 'database', 'security', 'secure', 'private', 'system',
			'india', 'india123', 'bharat', 'krishna', 'ganesh', 'sairam', 'omsairam', 'hanuman', 'shiva', 'durga',
			'1111111', '11111111', '1234512345', '0987654321', '147258369', '159753', '789456', '789456123', '741852963', '102030',
			'baby', 'babygirl', 'sweety', 'sweetheart', 'beautiful', 'naruto', 'killer1', 'cricket', 'gaming', 'player',
		);
	}

	/* ------------------------------------------------------------------ *
	 * Enforcement
	 * ------------------------------------------------------------------ */

	public static function profile_errors( $errors, $update, $user ) {
		if ( empty( $user->user_pass ) || $errors->get_error_code() ) {
			return;
		}
		$account = $update && ! empty( $user->ID ) ? get_userdata( $user->ID ) : null;
		$probe   = $account ? $account : $user;
		$role    = isset( $user->role ) ? (string) $user->role : '';
		if ( ! self::policy_applies( $account, $role ) ) {
			return;
		}
		self::add_errors( $errors, self::validate( $user->user_pass, $probe ), $account );
	}

	public static function reset_errors( $errors, $user ) {
		// phpcs:disable WordPress.Security.NonceVerification.Missing, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- WordPress (and WooCommerce) verified the reset key; passwords are compared, never stored or printed.
		if ( isset( $_POST['pass1'] ) ) {
			$password = (string) wp_unslash( $_POST['pass1'] );
		} elseif ( isset( $_POST['password_1'] ) ) {
			$password = (string) wp_unslash( $_POST['password_1'] );
		} else {
			return;
		}
		// phpcs:enable
		if ( '' === $password || ! $user instanceof WP_User || ! self::policy_applies( $user ) ) {
			return;
		}
		self::add_errors( $errors, self::validate( $password, $user ), $user );
	}

	public static function woo_account_errors( $errors, $user ) {
		// phpcs:ignore WordPress.Security.NonceVerification.Missing, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- WooCommerce checked its nonce; the password is only validated.
		$password = isset( $_POST['password_1'] ) ? (string) wp_unslash( $_POST['password_1'] ) : '';
		if ( '' === $password || empty( $user->ID ) ) {
			return;
		}
		$account = get_userdata( $user->ID );
		if ( $account && self::policy_applies( $account ) ) {
			self::add_errors( $errors, self::validate( $password, $account ), $account );
		}
	}

	public static function woo_register_errors( $username, $email, $errors ) {
		// phpcs:ignore WordPress.Security.NonceVerification.Missing, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- WooCommerce checked its nonce; the password is only validated.
		$password = isset( $_POST['password'] ) ? (string) wp_unslash( $_POST['password'] ) : '';
		if ( '' === $password || ! self::policy_applies( null, get_option( 'default_role', 'subscriber' ) ) ) {
			return;
		}
		$probe = (object) array(
			'user_login' => (string) $username,
			'user_email' => (string) $email,
		);
		self::add_errors( $errors, self::validate( $password, $probe ) );
	}

	public static function after_reset( $user ) {
		if ( $user instanceof WP_User ) {
			self::record_change( $user->ID );
			self::log( 'password_changed', $user, 'reset' );
		}
	}

	public static function after_update( $user_id, $old = null ) {
		$new = get_userdata( $user_id );
		if ( ! $new || ! $old instanceof WP_User || $old->user_pass === $new->user_pass ) {
			return;
		}
		self::record_change( $user_id );
		self::log( 'password_changed', $new, get_current_user_id() === (int) $user_id ? 'profile' : 'by admin' );
	}

	/** Note when the password changed; a new password also meets any pending change request. */
	public static function record_change( $user_id ) {
		clean_user_cache( $user_id );
		$user = get_userdata( $user_id );
		if ( ! $user ) {
			return;
		}
		update_user_meta( $user_id, 'qbls_pw_changed', time() );
		delete_user_meta( $user_id, 'qbls_pw_must_change' );
		/**
		 * A user's password changed (the user object holds the new hash).
		 *
		 * @param WP_User $user User.
		 */
		do_action( 'qbls_password_recorded', $user );
	}

	/* ------------------------------------------------------------------ *
	 * Pending changes
	 * ------------------------------------------------------------------ */

	/** True when the user has to choose a new password before going on (an add-on decides). */
	public static function must_change( $user_id ) {
		$user_id = (int) $user_id;
		if ( ! $user_id ) {
			return false;
		}
		return (bool) apply_filters( 'qbls_password_must_change', false, $user_id );
	}

	/** Address of the "choose a new password" screen. */
	public static function change_url( $redirect_to = '' ) {
		$args = array( 'action' => 'qbls_password' );
		if ( '' !== (string) $redirect_to ) {
			$args['redirect_to'] = rawurlencode( (string) $redirect_to );
		}
		return QBLS::login_url( $args );
	}

	public static function log( $event, $user, $detail ) {
		if ( ! class_exists( 'QBLS_Log' ) ) {
			return;
		}
		QBLS_Log::add(
			$event,
			array(
				'user_id'  => $user instanceof WP_User ? (int) $user->ID : 0,
				'username' => $user instanceof WP_User ? $user->user_login : '',
				'detail'   => (string) $detail,
			)
		);
	}
}
