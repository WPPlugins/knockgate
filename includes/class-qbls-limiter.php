<?php
/**
 * Limit failed sign-in attempts per address, with longer lockouts for repeat offenders.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class QBLS_Limiter {

	/** Error codes that already handled their own counting. */
	const SKIP_CODES = array( 'qbls_locked', 'qbls_denied', 'qbls_captcha', 'qbls_country' );

	public static function schema() {
		return array(
			'limit_enabled'        => array( 'type' => 'bool', 'default' => 1 ),
			'limit_attempts'       => array( 'type' => 'int', 'default' => 5, 'min' => 1, 'max' => 100 ),
			'limit_window'         => array( 'type' => 'int', 'default' => 15, 'min' => 1, 'max' => 1440 ),
			'limit_lockout'        => array( 'type' => 'int', 'default' => 20, 'min' => 1, 'max' => 10080 ),
			'limit_long_after'     => array( 'type' => 'int', 'default' => 4, 'min' => 0, 'max' => 50 ),
			'limit_long_hours'     => array( 'type' => 'int', 'default' => 24, 'min' => 1, 'max' => 8760 ),
			'limit_show_remaining' => array( 'type' => 'bool', 'default' => 1 ),
			'limit_instant'        => array( 'type' => 'text', 'default' => '' ),
			'limit_message'        => array( 'type' => 'text', 'default' => '' ),
		);
	}

	public static function init() {
		add_filter( 'authenticate', array( __CLASS__, 'authenticate' ), 99999, 3 );
		add_action( 'wp_login_failed', array( __CLASS__, 'on_failed' ), 20, 2 );
		add_action( 'wp_login', array( __CLASS__, 'on_success' ), 20 );
		add_filter( 'registration_errors', array( __CLASS__, 'guard_errors' ), 1 );
		add_action( 'lostpassword_post', array( __CLASS__, 'guard_lostpassword' ), 1 );
		add_action( 'login_init', array( __CLASS__, 'login_screen_notice' ) );
		add_action( 'qbls_ips_cleanup', array( __CLASS__, 'cleanup' ) );
		if ( ! wp_next_scheduled( 'qbls_ips_cleanup' ) ) {
			wp_schedule_event( time() + 2 * HOUR_IN_SECONDS, 'daily', 'qbls_ips_cleanup' );
		}
	}

	private static function row( $ip ) {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- custom table.
		$row = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$wpdb->base_prefix}qbls_ips WHERE ip = %s", $ip ), ARRAY_A );
		return $row ? $row : null;
	}

	private static function save( $ip, array $data ) {
		global $wpdb;
		$data['ip']        = $ip;
		$data['last_seen'] = time();
		$wpdb->replace( QBLS_Store::table( 'ips' ), $data ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- the plugin's own lockout table; always read fresh.
	}

	/**
	 * Can this address try to sign in right now?
	 *
	 * @param string|null $ip Address (current visitor by default).
	 * @return true|WP_Error
	 */
	public static function check_ip( $ip = null ) {
		$ip = null === $ip ? QBLS_IP::get() : $ip;
		if ( QBLS_IP::is_allowed( $ip ) ) {
			return true;
		}
		if ( QBLS_IP::is_denied( $ip ) ) {
			return new WP_Error( 'qbls_denied', __( '<strong>Error:</strong> Sign-in from your network is not allowed.', 'knockgate' ) );
		}
		if ( QBLS_IP::country_blocked() ) {
			return new WP_Error( 'qbls_country', __( '<strong>Error:</strong> Sign-in from your country is not allowed.', 'knockgate' ) );
		}
		if ( ! QBLS_Settings::get( 'limit_enabled' ) ) {
			return true;
		}
		$row = self::row( $ip );
		if ( $row && (int) $row['locked_until'] > time() ) {
			return new WP_Error( 'qbls_locked', self::locked_message( (int) $row['locked_until'] - time() ) );
		}
		return true;
	}

	private static function locked_message( $seconds ) {
		$custom = trim( (string) QBLS_Settings::get( 'limit_message' ) );
		$wait   = self::human_wait( $seconds );
		if ( '' !== $custom ) {
			return esc_html( str_replace( '{time}', $wait, $custom ) );
		}
		/* translators: %s: time left, for example "18 minutes". */
		return sprintf( __( '<strong>Too many failed attempts.</strong> Please try again in %s.', 'knockgate' ), esc_html( $wait ) );
	}

	public static function human_wait( $seconds ) {
		$seconds = max( 60, (int) $seconds );
		if ( $seconds < HOUR_IN_SECONDS ) {
			$m = (int) ceil( $seconds / 60 );
			/* translators: %d: minutes. */
			return sprintf( _n( '%d minute', '%d minutes', $m, 'knockgate' ), $m );
		}
		if ( $seconds < DAY_IN_SECONDS ) {
			$h = (int) ceil( $seconds / HOUR_IN_SECONDS );
			/* translators: %d: hours. */
			return sprintf( _n( '%d hour', '%d hours', $h, 'knockgate' ), $h );
		}
		$d = (int) ceil( $seconds / DAY_IN_SECONDS );
		/* translators: %d: days. */
		return sprintf( _n( '%d day', '%d days', $d, 'knockgate' ), $d );
	}

	/** Last word on every sign-in attempt: locked or blocked addresses never get in. */
	public static function authenticate( $user, $username, $password ) {
		if ( '' === (string) $username && '' === (string) $password ) {
			return $user;
		}
		$check = self::check_ip();
		if ( is_wp_error( $check ) ) {
			if ( 'qbls_denied' === $check->get_error_code() || 'qbls_country' === $check->get_error_code() ) {
				QBLS_Log::add( 'ip_blocked', array( 'username' => (string) $username, 'detail' => 'qbls_denied' === $check->get_error_code() ? 'Blocklist' : 'Country rule (' . QBLS_IP::country() . ')' ) );
			}
			return $check;
		}
		return $user;
	}

	public static function on_failed( $username, $error = null ) {
		if ( is_wp_error( $error ) && in_array( $error->get_error_code(), self::SKIP_CODES, true ) ) {
			return;
		}
		$remaining = self::record_failure( $username, 'password' );
		if ( is_wp_error( $error ) && null !== $remaining && QBLS_Settings::get( 'limit_show_remaining' ) && ! ( defined( 'XMLRPC_REQUEST' ) && XMLRPC_REQUEST ) ) {
			if ( 0 === $remaining ) {
				$row = self::row( QBLS_IP::get() );
				$error->add( 'qbls_locked_now', self::locked_message( $row ? (int) $row['locked_until'] - time() : 60 * (int) QBLS_Settings::get( 'limit_lockout' ) ) );
			} elseif ( $remaining <= 3 ) {
				/* translators: %d: attempts left. */
				$error->add( 'qbls_remaining', sprintf( _n( '%d attempt left before a temporary lockout.', '%d attempts left before a temporary lockout.', $remaining, 'knockgate' ), $remaining ), 'message' );
			}
		}
	}

	/**
	 * Count one failure for the current address.
	 *
	 * @param string $username Name that was tried.
	 * @param string $source   password, twofa, captcha, magic, access or social.
	 * @return int|null Attempts left (0 = now locked), null when limits are off or the address is allowlisted.
	 */
	public static function record_failure( $username, $source = 'password' ) {
		$ip = QBLS_IP::get();
		if ( ! QBLS_Settings::get( 'limit_enabled' ) || QBLS_IP::is_allowed( $ip ) ) {
			return null;
		}
		$now    = time();
		$row    = self::row( $ip );
		$window = 60 * (int) QBLS_Settings::get( 'limit_window' );
		$max    = (int) QBLS_Settings::get( 'limit_attempts' );
		$data   = $row ? $row : array(
			'failures'      => 0,
			'window_start'  => $now,
			'locked_until'  => 0,
			'lockouts'      => 0,
			'lockout_start' => 0,
			'last_user'     => '',
			'reason'        => '',
		);
		unset( $data['ip'], $data['last_seen'] );
		if ( (int) $data['locked_until'] > $now ) {
			return 0;
		}
		if ( $now - (int) $data['window_start'] > $window ) {
			$data['failures']     = 0;
			$data['window_start'] = $now;
		}
		$data['failures']  = (int) $data['failures'] + 1;
		$data['last_user'] = mb_substr( sanitize_user( (string) $username ), 0, 191 );

		$instant = self::is_instant_username( $username );
		if ( $instant || $data['failures'] >= $max ) {
			self::lock_row( $ip, $data, $instant ? 'Tried a blocked username' : self::reason_label( $source ) );
			return 0;
		}
		self::save( $ip, $data );
		return $max - (int) $data['failures'];
	}

	private static function reason_label( $source ) {
		$labels = array(
			'password' => 'Too many wrong passwords',
			'twofa'    => 'Too many wrong two-factor codes',
			'captcha'  => 'Too many failed CAPTCHAs',
			'magic'    => 'Too many sign-in link requests',
			'access'   => 'Too many invalid access links',
			'social'   => 'Too many failed social sign-ins',
		);
		return $labels[ $source ] ?? 'Too many failed attempts';
	}

	private static function lock_row( $ip, array $data, $reason, $minutes = 0 ) {
		$now = time();
		if ( $now - (int) $data['lockout_start'] > DAY_IN_SECONDS ) {
			$data['lockouts']      = 0;
			$data['lockout_start'] = $now;
		}
		$data['lockouts'] = (int) $data['lockouts'] + 1;
		$long_after       = (int) QBLS_Settings::get( 'limit_long_after' );
		$long             = ! $minutes && $long_after > 0 && $data['lockouts'] >= $long_after;
		if ( ! $minutes ) {
			$minutes = $long ? 60 * (int) QBLS_Settings::get( 'limit_long_hours' ) : (int) QBLS_Settings::get( 'limit_lockout' );
		}
		$data['locked_until'] = $now + 60 * $minutes;
		$data['failures']     = 0;
		$data['window_start'] = $now;
		$data['reason']       = mb_substr( $reason, 0, 64 );
		self::save( $ip, $data );
		QBLS_Log::add(
			'lockout',
			array(
				'username' => $data['last_user'],
				'ip'       => $ip,
				'method'   => $long ? 'long' : 'short',
				'detail'   => $reason . ', ' . self::plain_wait( 60 * $minutes ),
			)
		);
	}

	private static function plain_wait( $seconds ) {
		if ( $seconds < HOUR_IN_SECONDS ) {
			return (int) ceil( $seconds / 60 ) . ' min';
		}
		if ( $seconds < DAY_IN_SECONDS ) {
			return round( $seconds / HOUR_IN_SECONDS, 1 ) . ' h';
		}
		return round( $seconds / DAY_IN_SECONDS, 1 ) . ' days';
	}

	/** Usernames that lock out at once (only when no real account has that name). */
	private static function is_instant_username( $username ) {
		$username = strtolower( trim( (string) $username ) );
		if ( '' === $username ) {
			return false;
		}
		$list = array_map( 'strtolower', QBLS_Settings::lines( 'limit_instant' ) );
		if ( ! in_array( $username, $list, true ) ) {
			return false;
		}
		return ! get_user_by( 'login', $username ) && ! get_user_by( 'email', $username );
	}

	/** Lock an address by hand. */
	public static function lock( $ip, $minutes, $reason = 'Locked by an administrator' ) {
		$row  = self::row( $ip );
		$data = $row ? $row : array(
			'failures'      => 0,
			'window_start'  => time(),
			'locked_until'  => 0,
			'lockouts'      => 0,
			'lockout_start' => time(),
			'last_user'     => '',
			'reason'        => '',
		);
		unset( $data['ip'], $data['last_seen'] );
		self::lock_row( $ip, $data, $reason, max( 1, (int) $minutes ) );
	}

	public static function on_success() {
		global $wpdb;
		$ip = QBLS_IP::get();
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- the plugin's own lockout table; always read fresh.
		$wpdb->update( QBLS_Store::table( 'ips' ), array( 'failures' => 0 ), array( 'ip' => $ip ) );
	}

	/** Failures in the current window for an address. */
	public static function failures_for_ip( $ip = null ) {
		$ip  = null === $ip ? QBLS_IP::get() : $ip;
		$row = self::row( $ip );
		if ( ! $row ) {
			return 0;
		}
		if ( time() - (int) $row['window_start'] > 60 * (int) QBLS_Settings::get( 'limit_window' ) ) {
			return 0;
		}
		return (int) $row['failures'];
	}

	public static function unlock( $ip ) {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- the plugin's own lockout table; always read fresh.
		return (bool) $wpdb->update(
			QBLS_Store::table( 'ips' ),
			array(
				'locked_until' => 0,
				'failures'     => 0,
				'lockouts'     => 0,
			),
			array( 'ip' => $ip )
		);
	}

	public static function unlock_all() {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- custom table.
		return (int) $wpdb->query( $wpdb->prepare( "UPDATE {$wpdb->base_prefix}qbls_ips SET locked_until = 0, failures = 0, lockouts = 0 WHERE locked_until > %d", time() ) );
	}

	/** Addresses locked out right now. */
	public static function active( $limit = 200 ) {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- custom table.
		$rows = $wpdb->get_results( $wpdb->prepare( "SELECT * FROM {$wpdb->base_prefix}qbls_ips WHERE locked_until > %d ORDER BY locked_until DESC LIMIT %d", time(), (int) $limit ), ARRAY_A );
		$out  = array();
		foreach ( (array) $rows as $row ) {
			$out[] = array(
				'ip'        => $row['ip'],
				'user'      => $row['last_user'],
				'reason'    => $row['reason'],
				'lockouts'  => (int) $row['lockouts'],
				'until'     => wp_date( 'M j, H:i', (int) $row['locked_until'] ),
				'left'      => self::plain_wait( (int) $row['locked_until'] - time() ),
				'long'      => (int) $row['locked_until'] - time() > 60 * (int) QBLS_Settings::get( 'limit_lockout' ) + 60,
			);
		}
		return $out;
	}

	public static function active_count() {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- custom table.
		return (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$wpdb->base_prefix}qbls_ips WHERE locked_until > %d", time() ) );
	}

	/** Locked addresses can't register or ask for password resets either. */
	public static function guard_errors( $errors ) {
		$check = self::check_ip();
		if ( is_wp_error( $check ) ) {
			$errors->add( $check->get_error_code(), $check->get_error_message() );
		}
		return $errors;
	}

	public static function guard_lostpassword( $errors ) {
		$check = self::check_ip();
		if ( is_wp_error( $check ) && $errors instanceof WP_Error ) {
			$errors->add( $check->get_error_code(), $check->get_error_message() );
		}
	}

	/** Show the lockout on the sign-in screen itself, before anyone types. */
	public static function login_screen_notice() {
		if ( isset( $_SERVER['REQUEST_METHOD'] ) && 'GET' !== $_SERVER['REQUEST_METHOD'] ) {
			return;
		}
		$check = self::check_ip();
		if ( ! is_wp_error( $check ) ) {
			return;
		}
		add_filter(
			'wp_login_errors',
			function ( $errors ) use ( $check ) {
				if ( $errors instanceof WP_Error && ! $errors->get_error_message( $check->get_error_code() ) ) {
					$errors->add( $check->get_error_code(), $check->get_error_message() );
				}
				return $errors;
			}
		);
	}

	public static function cleanup() {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- custom table.
		$wpdb->query( $wpdb->prepare( "DELETE FROM {$wpdb->base_prefix}qbls_ips WHERE locked_until < %d AND last_seen < %d", time(), time() - 2 * DAY_IN_SECONDS ) );
	}
}
