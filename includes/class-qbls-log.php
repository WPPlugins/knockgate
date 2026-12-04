<?php
/**
 * Login activity log.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class QBLS_Log {

	/** @var string How the current sign-in happened (set by modules before wp_login fires). */
	private static $method = '';

	public static function schema() {
		return array(
			'log_days'    => array( 'type' => 'int', 'default' => 30, 'min' => 1, 'max' => self::max_days() ),
			'log_success' => array( 'type' => 'bool', 'default' => 1 ),
			'log_logout'  => array( 'type' => 'bool', 'default' => 1 ),
		);
	}

	/** Event key => [ label, tone, group ]. Tones: ok, warn, err, info, muted. */
	public static function events() {
		return array(
			'login_ok'               => array( 'Signed in', 'ok', 'signin' ),
			'login_failed'           => array( 'Failed sign-in', 'err', 'failed' ),
			'lockout'                => array( 'Locked out', 'err', 'blocked' ),
			'ip_blocked'             => array( 'Blocked address', 'err', 'blocked' ),
			'logout'                 => array( 'Signed out', 'muted', 'signin' ),
			'twofa_ok'               => array( 'Two-factor passed', 'ok', 'twofa' ),
			'twofa_failed'           => array( 'Wrong two-factor code', 'err', 'failed' ),
			'twofa_code_sent'        => array( 'Email code sent', 'info', 'twofa' ),
			'twofa_enabled'          => array( 'Two-factor turned on', 'ok', 'account' ),
			'twofa_disabled'         => array( 'Two-factor turned off', 'warn', 'account' ),
			'backup_codes_new'       => array( 'New backup codes', 'info', 'account' ),
			'password_reset_request' => array( 'Password reset requested', 'info', 'account' ),
			'password_changed'       => array( 'Password changed', 'info', 'account' ),
			'password_expired'       => array( 'Password expired', 'warn', 'account' ),
			'password_rejected'      => array( 'Weak password refused', 'warn', 'account' ),
			'captcha_failed'         => array( 'CAPTCHA failed', 'err', 'failed' ),
			'social_ok'              => array( 'Social sign-in', 'ok', 'signin' ),
			'social_failed'          => array( 'Social sign-in failed', 'err', 'failed' ),
			'social_linked'          => array( 'Social account connected', 'info', 'account' ),
			'social_unlinked'        => array( 'Social account removed', 'info', 'account' ),
			'social_registered'      => array( 'Registered with social login', 'info', 'account' ),
			'access_created'         => array( 'Access link created', 'info', 'access' ),
			'access_used'            => array( 'Access link used', 'ok', 'access' ),
			'access_revoked'         => array( 'Access link revoked', 'muted', 'access' ),
			'access_expired'         => array( 'Access ended', 'muted', 'access' ),
			'magic_sent'             => array( 'Sign-in link emailed', 'info', 'access' ),
			'magic_used'             => array( 'Sign-in link used', 'ok', 'access' ),
			'session_ended'          => array( 'Session ended', 'muted', 'account' ),
			'user_registered'        => array( 'New account', 'info', 'account' ),
			'role_admin'             => array( 'Became administrator', 'warn', 'account' ),
			'settings_changed'       => array( 'Security settings changed', 'muted', 'account' ),
		);
	}

	public static function groups() {
		return array(
			''        => 'All events',
			'signin'  => 'Sign-ins',
			'failed'  => 'Failures',
			'blocked' => 'Lockouts and blocks',
			'twofa'   => 'Two-factor',
			'access'  => 'Access links',
			'account' => 'Account changes',
		);
	}

	public static function init() {
		add_action( 'wp_login', array( __CLASS__, 'on_login' ), 10, 2 );
		add_action( 'wp_logout', array( __CLASS__, 'on_logout' ) );
		add_action( 'wp_login_failed', array( __CLASS__, 'on_failed' ), 10, 2 );
		add_action( 'retrieve_password', array( __CLASS__, 'on_reset_request' ) );
		add_action( 'after_password_reset', array( __CLASS__, 'on_reset' ) );
		add_action( 'profile_update', array( __CLASS__, 'on_profile_update' ), 10, 3 );
		add_action( 'user_register', array( __CLASS__, 'on_register' ) );
		add_action( 'set_user_role', array( __CLASS__, 'on_role' ), 10, 3 );
		add_action( 'add_user_role', array( __CLASS__, 'on_add_role' ), 10, 2 );
		add_action( 'qbls_log_cleanup', array( __CLASS__, 'cleanup' ) );
		if ( ! wp_next_scheduled( 'qbls_log_cleanup' ) ) {
			wp_schedule_event( time() + HOUR_IN_SECONDS, 'daily', 'qbls_log_cleanup' );
		}
	}

	public static function set_method( $method ) {
		self::$method = (string) $method;
	}

	/**
	 * Record an event.
	 *
	 * @param string $event Event key from events().
	 * @param array  $args  user_id, username, method, detail, ip.
	 * @return array The stored row.
	 */
	public static function add( $event, array $args = array() ) {
		global $wpdb;
		$user_id  = (int) ( $args['user_id'] ?? 0 );
		$username = (string) ( $args['username'] ?? '' );
		if ( $user_id && '' === $username ) {
			$user     = get_userdata( $user_id );
			$username = $user ? $user->user_login : '';
		}
		$agent = isset( $_SERVER['HTTP_USER_AGENT'] ) ? sanitize_text_field( wp_unslash( $_SERVER['HTTP_USER_AGENT'] ) ) : '';
		$row   = array(
			'time'     => time(),
			'blog_id'  => get_current_blog_id(),
			'user_id'  => $user_id,
			'username' => mb_substr( sanitize_user( $username ), 0, 191 ),
			'ip'       => (string) ( $args['ip'] ?? QBLS_IP::get() ),
			'country'  => QBLS_IP::country(),
			'event'    => substr( sanitize_key( $event ), 0, 32 ),
			'method'   => substr( sanitize_text_field( (string) ( $args['method'] ?? '' ) ), 0, 32 ),
			'detail'   => mb_substr( sanitize_text_field( (string) ( $args['detail'] ?? '' ) ), 0, 255 ),
			'agent'    => mb_substr( $agent, 0, 255 ),
		);
		$wpdb->insert( QBLS_Store::table( 'log' ), $row ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery -- custom table.
		$row['id'] = (int) $wpdb->insert_id;
		do_action( 'qbls_event', $row['event'], $row );
		return $row;
	}

	public static function on_login( $login, $user ) {
		$method       = self::$method ? self::$method : 'password';
		self::$method = '';
		if ( ! QBLS_Settings::get( 'log_success' ) ) {
			do_action( 'qbls_event', 'login_ok', array( 'user_id' => $user->ID, 'username' => $login, 'method' => $method, 'ip' => QBLS_IP::get(), 'time' => time(), 'blog_id' => get_current_blog_id(), 'detail' => '', 'country' => QBLS_IP::country(), 'agent' => '' ) );
			return;
		}
		self::add(
			'login_ok',
			array(
				'user_id'  => $user->ID,
				'username' => $login,
				'method'   => $method,
			)
		);
	}

	public static function on_logout( $user_id = 0 ) {
		if ( QBLS_Settings::get( 'log_logout' ) && $user_id ) {
			self::add( 'logout', array( 'user_id' => (int) $user_id ) );
		}
	}

	public static function on_failed( $username, $error = null ) {
		$user   = get_user_by( 'login', $username );
		$user   = $user ? $user : get_user_by( 'email', $username );
		$detail = 'Wrong password';
		if ( is_wp_error( $error ) ) {
			$code   = $error->get_error_code();
			$map    = array(
				'invalid_username'     => 'Unknown username',
				'invalid_email'        => 'Unknown email address',
				'incorrect_password'   => 'Wrong password',
				'empty_username'       => 'No username',
				'empty_password'       => 'No password',
				'qbls_locked'          => 'Address locked out',
				'qbls_denied'          => 'Blocked address',
				'qbls_captcha'         => 'CAPTCHA failed',
				'qbls_twofa_required'  => 'Two-factor required for this connection',
				'qbls_temporary_ended' => 'Temporary access ended',
			);
			$detail = $map[ $code ] ?? ( $code ? ucfirst( str_replace( '_', ' ', $code ) ) : $detail );
			if ( in_array( $code, array( 'qbls_locked', 'qbls_denied', 'qbls_captcha' ), true ) ) {
				return;
			}
		}
		$method = '';
		if ( defined( 'XMLRPC_REQUEST' ) && XMLRPC_REQUEST ) {
			$method = 'xmlrpc';
		} elseif ( defined( 'REST_REQUEST' ) && REST_REQUEST ) {
			$method = 'rest';
		}
		self::add(
			'login_failed',
			array(
				'user_id'  => $user ? $user->ID : 0,
				'username' => (string) $username,
				'method'   => $method,
				'detail'   => $detail,
			)
		);
	}

	public static function on_reset_request( $login ) {
		$user = get_user_by( 'login', $login );
		self::add( 'password_reset_request', array( 'user_id' => $user ? $user->ID : 0, 'username' => $login ) );
	}

	public static function on_reset( $user ) {
		self::add( 'password_changed', array( 'user_id' => $user->ID, 'detail' => 'Reset by email link' ) );
	}

	public static function on_profile_update( $user_id, $old_user = null, $data = array() ) {
		if ( $old_user instanceof WP_User && isset( $data['user_pass'] ) && $data['user_pass'] !== $old_user->user_pass ) {
			$by = get_current_user_id();
			self::add(
				'password_changed',
				array(
					'user_id' => $user_id,
					'detail'  => $by && $by !== (int) $user_id ? 'Changed by ' . wp_get_current_user()->user_login : 'Changed on profile',
				)
			);
		}
	}

	public static function on_register( $user_id ) {
		self::add( 'user_registered', array( 'user_id' => $user_id ) );
	}

	public static function on_role( $user_id, $role, $old_roles = array() ) {
		if ( 'administrator' === $role && ! in_array( 'administrator', (array) $old_roles, true ) ) {
			self::admin_granted( $user_id );
		}
	}

	public static function on_add_role( $user_id, $role ) {
		if ( 'administrator' === $role ) {
			self::admin_granted( $user_id );
		}
	}

	private static function admin_granted( $user_id ) {
		static $done = array();
		if ( isset( $done[ $user_id ] ) ) {
			return;
		}
		$done[ $user_id ] = true;
		$by               = wp_get_current_user();
		self::add( 'role_admin', array( 'user_id' => $user_id, 'detail' => $by->ID ? 'By ' . $by->user_login : 'By code or command line' ) );
	}

	/** Longest time entries may be kept: ten years. */
	public static function max_days() {
		return 3650;
	}

	/**
	 * Site whose entries this admin sees: on a multisite where every site keeps its own settings, only that
	 * site's entries; -1 means every site (single sites and network mode).
	 */
	public static function site_scope() {
		return (int) apply_filters( 'qbls_log_site_scope', is_multisite() ? get_current_blog_id() : -1 );
	}

	public static function cleanup() {
		global $wpdb;
		$days  = max( 1, min( self::max_days(), (int) QBLS_Settings::get( 'log_days' ) ) );
		$scope = self::site_scope();
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- custom table name.
		$wpdb->query( $wpdb->prepare( "DELETE FROM {$wpdb->base_prefix}qbls_log WHERE time < %d AND ( %d < 0 OR blog_id = %d )", time() - $days * DAY_IN_SECONDS, $scope, $scope ) );
	}

	/**
	 * Query rows for the admin.
	 *
	 * @param array $args group, event, search, user_id, page, per_page, since, blog_id.
	 * @return array [ rows, total ]
	 */
	public static function query( array $args = array() ) {
		global $wpdb;
		$keys = array();
		if ( ! empty( $args['group'] ) ) {
			foreach ( self::events() as $key => $info ) {
				if ( $info[2] === $args['group'] ) {
					$keys[] = $key;
				}
			}
		}
		$use_group = $keys ? 1 : 0;
		$keys      = $keys ? $keys : array( '' );
		$in        = implode( ',', array_fill( 0, count( $keys ), '%s' ) );
		$event     = empty( $args['event'] ) ? '' : (string) $args['event'];
		$user_id   = empty( $args['user_id'] ) ? 0 : (int) $args['user_id'];
		$since     = empty( $args['since'] ) ? 0 : (int) $args['since'];
		$blog_id   = isset( $args['blog_id'] ) && '' !== $args['blog_id'] && null !== $args['blog_id'] ? (int) $args['blog_id'] : self::site_scope();
		$search    = empty( $args['search'] ) ? '' : (string) $args['search'];
		$like      = '%' . $wpdb->esc_like( $search ) . '%';
		$per_page  = max( 1, min( 500, (int) ( $args['per_page'] ?? 50 ) ) );
		$page      = max( 1, (int) ( $args['page'] ?? 1 ) );
		$values    = array_merge( array( $use_group ), $keys, array( $event, $event, $user_id, $user_id, $since, $blog_id, $blog_id, $search, $like, $like, $like ) );

		// phpcs:disable WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber -- the plugin's own log table; placeholders and values built above.
		$total = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$wpdb->base_prefix}qbls_log WHERE ( %d = 0 OR event IN ({$in}) ) AND ( %s = '' OR event = %s ) AND ( %d = 0 OR user_id = %d ) AND time >= %d AND ( %d < 0 OR blog_id = %d ) AND ( %s = '' OR username LIKE %s OR ip LIKE %s OR detail LIKE %s )", $values ) );
		$rows  = $wpdb->get_results( $wpdb->prepare( "SELECT * FROM {$wpdb->base_prefix}qbls_log WHERE ( %d = 0 OR event IN ({$in}) ) AND ( %s = '' OR event = %s ) AND ( %d = 0 OR user_id = %d ) AND time >= %d AND ( %d < 0 OR blog_id = %d ) AND ( %s = '' OR username LIKE %s OR ip LIKE %s OR detail LIKE %s ) ORDER BY id DESC LIMIT %d OFFSET %d", array_merge( $values, array( $per_page, ( $page - 1 ) * $per_page ) ) ), ARRAY_A );
		// phpcs:enable

		return array(
			'rows'  => array_map( array( __CLASS__, 'present' ), (array) $rows ),
			'total' => $total,
			'pages' => (int) ceil( $total / $per_page ),
		);
	}

	/** Row shaped for the browser. */
	public static function present( array $row ) {
		$events = self::events();
		$info   = $events[ $row['event'] ] ?? array( ucfirst( str_replace( '_', ' ', $row['event'] ) ), 'muted', '' );
		return array(
			'id'       => (int) $row['id'],
			'time'     => (int) $row['time'],
			'when'     => wp_date( 'M j, H:i:s', (int) $row['time'] ),
			'ago'      => human_time_diff( (int) $row['time'] ) . ' ago',
			'blog_id'  => (int) $row['blog_id'],
			'user_id'  => (int) $row['user_id'],
			'username' => $row['username'],
			'ip'       => $row['ip'],
			'country'  => $row['country'],
			'event'    => $row['event'],
			'label'    => $info[0],
			'tone'     => $info[1],
			'method'   => self::event_method( $row['event'], $row['method'] ),
			'detail'   => $row['detail'],
			'device'   => self::device( $row['agent'] ),
			'agent'    => $row['agent'],
		);
	}

	/** Method label for one event: two-factor events name only the second step. */
	public static function event_method( $event, $method ) {
		$short = array(
			'totp'   => 'App code',
			'email'  => 'Email code',
			'backup' => 'Backup code',
		);
		if ( ( 0 === strpos( (string) $event, 'twofa_' ) || 'backup_codes_new' === $event ) && isset( $short[ $method ] ) ) {
			return $short[ $method ];
		}
		return self::method_label( $method );
	}

	public static function method_label( $method ) {
		$map = array(
			'password'   => 'Password',
			'totp'       => 'Password + app code',
			'email'      => 'Password + email code',
			'backup'     => 'Password + backup code',
			'trusted'    => 'Password + trusted device',
			'access_link' => 'Access link',
			'magic_link' => 'Email sign-in link',
			'xmlrpc'     => 'XML-RPC',
			'rest'       => 'REST API',
		);
		$method = (string) $method;
		if ( isset( $map[ $method ] ) ) {
			return $map[ $method ];
		}
		$second = array(
			'totp'   => 'app code',
			'email'  => 'email code',
			'backup' => 'backup code',
		);
		$parts = explode( '+', $method, 2 );
		$first = $parts[0];
		if ( 0 === strpos( $first, 'social:' ) ) {
			$slug  = substr( $first, 7 );
			$first = class_exists( 'QBLS_Social_Providers' ) ? (string) QBLS_Social_Providers::name( $slug ) : ucfirst( $slug );
			$first = '' !== $first ? $first : ucfirst( $slug );
		} elseif ( isset( $map[ $first ] ) ) {
			$first = $map[ $first ];
		}
		if ( isset( $parts[1] ) ) {
			return $first . ' + ' . ( $second[ $parts[1] ] ?? $parts[1] );
		}
		return $first;
	}

	/** "Chrome on Windows" from a user agent string. */
	public static function device( $agent ) {
		if ( '' === (string) $agent ) {
			return '';
		}
		$browser = '';
		$checks  = array(
			'Edg/'      => 'Edge',
			'OPR/'      => 'Opera',
			'SamsungBrowser' => 'Samsung Internet',
			'Firefox/'  => 'Firefox',
			'Chrome/'   => 'Chrome',
			'Safari/'   => 'Safari',
			'curl/'     => 'curl',
			'python'    => 'Python script',
			'Wget'      => 'Wget',
			'WordPress' => 'WordPress',
		);
		foreach ( $checks as $needle => $name ) {
			if ( false !== stripos( $agent, $needle ) ) {
				$browser = $name;
				break;
			}
		}
		$os = '';
		foreach (
			array(
				'Windows'   => 'Windows',
				'iPhone'    => 'iPhone',
				'iPad'      => 'iPad',
				'Android'   => 'Android',
				'Mac OS X'  => 'macOS',
				'CrOS'      => 'ChromeOS',
				'Linux'     => 'Linux',
			) as $needle => $name
		) {
			if ( false !== strpos( $agent, $needle ) ) {
				$os = $name;
				break;
			}
		}
		if ( $browser && $os ) {
			return $browser . ' on ' . $os;
		}
		return $browser ? $browser : ( $os ? $os : mb_substr( $agent, 0, 40 ) );
	}

	/** Daily counts for the dashboard chart. */
	public static function daily( $days = 14 ) {
		global $wpdb;
		$start = strtotime( wp_date( 'Y-m-d 00:00:00', time() - ( $days - 1 ) * DAY_IN_SECONDS ) . ' ' . wp_timezone_string() );
		if ( ! $start ) {
			$start = time() - $days * DAY_IN_SECONDS;
		}
		$scope = self::site_scope();
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- custom table.
		$rows = $wpdb->get_results( $wpdb->prepare( "SELECT time, event FROM {$wpdb->base_prefix}qbls_log WHERE time >= %d AND ( %d < 0 OR blog_id = %d ) AND event IN ('login_ok','login_failed','twofa_failed','captcha_failed','lockout','ip_blocked','social_failed')", $start, $scope, $scope ), ARRAY_A );
		$out  = array();
		for ( $i = 0; $i < $days; $i++ ) {
			$day         = wp_date( 'Y-m-d', $start + $i * DAY_IN_SECONDS + 3 * HOUR_IN_SECONDS );
			$out[ $day ] = array(
				'day'     => $day,
				'label'   => wp_date( 'M j', $start + $i * DAY_IN_SECONDS + 3 * HOUR_IN_SECONDS ),
				'ok'      => 0,
				'failed'  => 0,
				'blocked' => 0,
			);
		}
		foreach ( (array) $rows as $row ) {
			$day = wp_date( 'Y-m-d', (int) $row['time'] );
			if ( ! isset( $out[ $day ] ) ) {
				continue;
			}
			if ( 'login_ok' === $row['event'] ) {
				++$out[ $day ]['ok'];
			} elseif ( in_array( $row['event'], array( 'lockout', 'ip_blocked' ), true ) ) {
				++$out[ $day ]['blocked'];
			} else {
				++$out[ $day ]['failed'];
			}
		}
		return array_values( $out );
	}

	/** Count of events since a time. */
	public static function count( $events, $since ) {
		global $wpdb;
		$events = (array) $events;
		$in     = implode( ',', array_fill( 0, count( $events ), '%s' ) );
		$scope  = self::site_scope();
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber -- custom table, placeholders built above.
		return (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$wpdb->base_prefix}qbls_log WHERE time >= %d AND ( %d < 0 OR blog_id = %d ) AND event IN ({$in})", array_merge( array( (int) $since, $scope, $scope ), $events ) ) );
	}

	public static function clear() {
		global $wpdb;
		$scope = self::site_scope();
		if ( $scope > 0 ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- custom table.
			$wpdb->query( $wpdb->prepare( "DELETE FROM {$wpdb->base_prefix}qbls_log WHERE blog_id = %d", $scope ) );
			return;
		}
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- custom table.
		$wpdb->query( "TRUNCATE TABLE {$wpdb->base_prefix}qbls_log" );
	}
}
