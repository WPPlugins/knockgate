<?php
/**
 * Email alerts for the events that matter most: long lockouts, new administrators and two-factor being
 * turned off. Add-ons can add alert types (filter qbls_alert_types), more channels (filter
 * qbls_alert_channels) and hold back repeats (filter qbls_alert_allow).
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class QBLS_Alerts {

	/** Alert types: key => [ title, description ]. */
	public static function types() {
		$types = array(
			'lockout_long'   => array( 'Long lockout', 'An address was locked out for the long period (a repeat offender).' ),
			'role_admin'     => array( 'New administrator', 'A user became an administrator.' ),
			'twofa_disabled' => array( 'Two-factor turned off', 'A user turned off two-factor sign-in.' ),
		);
		return (array) apply_filters( 'qbls_alert_types', $types );
	}

	public static function schema() {
		return array(
			'alert_email_on' => array( 'type' => 'bool', 'default' => 1 ),
			'alert_emails'   => array( 'type' => 'emails', 'default' => '' ),
			'alert_events'   => array(
				'type'     => 'list',
				'default'  => array( 'lockout_long', 'role_admin', 'twofa_disabled' ),
				'options'  => array_keys( self::types() ),
				'sanitize' => array( __CLASS__, 'keep_other_events' ),
			),
		);
	}

	/**
	 * Keep saved alert types this screen does not list (for example ones an add-on added while it was
	 * active), so saving here never drops them.
	 *
	 * @param array $value Sanitized list.
	 * @param array $input Raw input.
	 * @param array $old   Saved settings.
	 */
	public static function keep_other_events( $value, $input = array(), $old = array() ) {
		$value = array_values( (array) $value );
		$known = array_keys( self::types() );
		foreach ( (array) ( $old['alert_events'] ?? array() ) as $type ) {
			$type = sanitize_key( (string) $type );
			if ( '' !== $type && ! in_array( $type, $known, true ) && ! in_array( $type, $value, true ) ) {
				$value[] = $type;
			}
		}
		return $value;
	}

	public static function init() {
		add_action( 'qbls_event', array( __CLASS__, 'on_event' ), 10, 2 );
		add_action( 'qbls_settings_updated', array( __CLASS__, 'on_settings' ), 10, 3 );
	}

	/** True when an alert type is chosen on the Alerts screen. */
	public static function on( $type ) {
		return in_array( $type, (array) QBLS_Settings::get( 'alert_events' ), true );
	}

	public static function on_settings( $new, $old, $scope ) {
		static $logged = false;
		if ( $logged || ! is_user_logged_in() ) {
			return;
		}
		$logged = true;
		QBLS_Log::add( 'settings_changed', array( 'user_id' => get_current_user_id(), 'detail' => 'site' === $scope ? 'Login page design' : 'Settings saved' ) );
	}

	public static function on_event( $event, $row ) {
		switch ( $event ) {
			case 'lockout':
				if ( 'long' === ( $row['method'] ?? '' ) && self::on( 'lockout_long' ) ) {
					self::send( 'lockout_long', 'Address locked out for the long period', $row, 'lockout:' . $row['ip'] );
				}
				break;
			case 'role_admin':
				if ( self::on( 'role_admin' ) ) {
					self::send( 'role_admin', 'New administrator: ' . $row['username'], $row, 'role:' . $row['user_id'], 0 );
				}
				break;
			case 'twofa_disabled':
				if ( self::on( 'twofa_disabled' ) ) {
					self::send( 'twofa_disabled', 'Two-factor turned off for ' . $row['username'], $row, 'tfa:' . $row['user_id'], 0 );
				}
				break;
		}
	}

	/**
	 * Send one alert to every channel that is on. An add-on may hold back repeats through the
	 * qbls_alert_allow filter.
	 *
	 * @param string   $type     Alert type.
	 * @param string   $title    One-line summary.
	 * @param array    $row      Log row.
	 * @param string   $key      What the alert is about (address, user), for holding back repeats.
	 * @param int|null $throttle Minutes to hold back repeats (null = the add-on's setting, 0 = never).
	 */
	public static function send( $type, $title, array $row, $key, $throttle = null ) {
		if ( ! apply_filters( 'qbls_alert_allow', true, $type, (string) $key, $throttle ) ) {
			return;
		}
		self::deliver( $type, $title, $row, false );
	}

	/**
	 * Lines that describe an alert: label => value, empty values left out.
	 *
	 * @param array $row Log row.
	 * @return array
	 */
	public static function fields( array $row ) {
		return array_filter(
			array(
				'When'    => wp_date( 'Y-m-d H:i:s T', (int) ( $row['time'] ?? time() ) ),
				'User'    => $row['username'] ?? '',
				'Address' => trim( ( $row['ip'] ?? '' ) . ( ! empty( $row['country'] ) ? ' (' . $row['country'] . ')' : '' ) ),
				'Device'  => QBLS_Log::device( $row['agent'] ?? '' ),
				'Method'  => ! empty( $row['method'] ) ? QBLS_Log::event_method( $row['event'] ?? '', $row['method'] ) : '',
				'Details' => $row['detail'] ?? '',
			)
		);
	}

	/**
	 * @param bool $wait Wait for responses (used by the test button).
	 * @return array Channel => result text.
	 */
	public static function deliver( $type, $title, array $row, $wait = false ) {
		$site    = wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES );
		$url     = network_home_url( '/' );
		$results = array();
		$fields  = self::fields( $row );

		if ( QBLS_Settings::get( 'alert_email_on' ) ) {
			$to = QBLS_Settings::lines( 'alert_emails' );
			if ( ! $to ) {
				$to = array( get_site_option( 'admin_email' ) ? get_site_option( 'admin_email' ) : get_option( 'admin_email' ) );
			}
			$body = $title . "\n\n";
			foreach ( $fields as $label => $value ) {
				$body .= $label . ': ' . $value . "\n";
			}
			$body .= "\nSite: " . $url . "\nActivity log: " . self::admin_link( 'activity' ) . "\n\nSent by Knockgate. Choose which alerts you get under Knockgate > Alerts.";
			$sent  = wp_mail( $to, '[' . $site . '] ' . $title, $body );
			$results['email'] = $sent ? 'Sent to ' . implode( ', ', $to ) : 'WordPress could not send the email. Check your mail setup.';
		}

		/**
		 * More channels for an alert. Each adds channel => result text to the list.
		 *
		 * @param array  $results Channel => result text.
		 * @param string $type    Alert type.
		 * @param string $title   One-line summary.
		 * @param array  $row     Log row.
		 * @param bool   $wait    Wait for responses (the test button).
		 */
		return (array) apply_filters( 'qbls_alert_channels', $results, $type, $title, $row, (bool) $wait );
	}

	public static function admin_link( $section ) {
		return QBLS_Admin::page_url( $section );
	}

	public static function admin_init() {
		QBLS_Admin::register( 'alerts_test', array( __CLASS__, 'ajax_test' ) );
	}

	public static function ajax_test() {
		$user    = wp_get_current_user();
		$results = self::deliver(
			'test',
			'Test alert',
			array(
				'time'     => time(),
				'username' => $user->user_login,
				'user_id'  => $user->ID,
				'ip'       => QBLS_IP::get(),
				'country'  => QBLS_IP::country(),
				'agent'    => isset( $_SERVER['HTTP_USER_AGENT'] ) ? sanitize_text_field( wp_unslash( $_SERVER['HTTP_USER_AGENT'] ) ) : '',
				'detail'   => 'This is a test from the Alerts screen.',
			),
			true
		);
		if ( ! $results ) {
			return new WP_Error( 'qbls_alerts', 'No alert channel is on. Turn one on and save first.' );
		}
		return array(
			'message' => 'Test sent.',
			'results' => $results,
		);
	}
}
