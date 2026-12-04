<?php
/**
 * Client address detection and IP rules (allowlist and blocklist).
 *
 * Rule formats, one per line: 203.0.113.7, 203.0.113.0/24, 2001:db8::/32, 203.0.113.*, 203.0.113.10-203.0.113.50.
 * Text after a # is a note.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class QBLS_IP {

	/** @var string|null */
	private static $ip = null;

	public static function sources() {
		return array(
			'REMOTE_ADDR'           => 'Direct connection (REMOTE_ADDR)',
			'HTTP_CF_CONNECTING_IP' => 'Cloudflare (CF-Connecting-IP)',
			'HTTP_X_FORWARDED_FOR'  => 'Proxy or load balancer (X-Forwarded-For)',
			'HTTP_X_REAL_IP'        => 'Nginx proxy (X-Real-IP)',
			'HTTP_TRUE_CLIENT_IP'   => 'Akamai or Cloudflare Enterprise (True-Client-IP)',
			'HTTP_X_CLUSTER_CLIENT_IP' => 'Rackspace or cluster (X-Cluster-Client-IP)',
		);
	}

	public static function schema() {
		return array(
			'ip_source' => array( 'type' => 'enum', 'default' => 'REMOTE_ADDR', 'options' => array_keys( self::sources() ) ),
			'ip_allow'  => array( 'type' => 'raw', 'default' => '', 'sanitize' => array( __CLASS__, 'sanitize_rules' ) ),
			'ip_deny'   => array( 'type' => 'raw', 'default' => '', 'sanitize' => array( __CLASS__, 'sanitize_rules' ) ),
		);
	}

	/** The visitor's address, from the configured source, falling back to REMOTE_ADDR. */
	public static function get() {
		if ( null !== self::$ip ) {
			return self::$ip;
		}
		$source = QBLS_Settings::get( 'ip_source' );
		$ip     = self::from_header( $source ? $source : 'REMOTE_ADDR' );
		if ( '' === $ip && 'REMOTE_ADDR' !== $source ) {
			$ip = self::from_header( 'REMOTE_ADDR' );
		}
		self::$ip = '' !== $ip ? $ip : '0.0.0.0';
		return self::$ip;
	}

	/** First valid address in a server variable ('' when none). */
	public static function from_header( $name ) {
		if ( empty( $_SERVER[ $name ] ) ) {
			return '';
		}
		$raw = sanitize_text_field( wp_unslash( $_SERVER[ $name ] ) );
		foreach ( explode( ',', $raw ) as $part ) {
			$part = trim( $part );
			if ( preg_match( '/^\[?([0-9a-f:.]+)\]?(?::\d+)?$/i', $part, $m ) && filter_var( $m[1], FILTER_VALIDATE_IP ) ) {
				return self::normalize( $m[1] );
			}
			if ( filter_var( $part, FILTER_VALIDATE_IP ) ) {
				return self::normalize( $part );
			}
		}
		return '';
	}

	/** What each source reports right now, for the settings screen. */
	public static function candidates() {
		$out = array();
		foreach ( array_keys( self::sources() ) as $name ) {
			$out[ $name ] = self::from_header( $name );
		}
		return $out;
	}

	/** Suggest a source when the site is clearly behind a proxy. */
	public static function suggested_source() {
		$c = self::candidates();
		if ( $c['HTTP_CF_CONNECTING_IP'] ) {
			return 'HTTP_CF_CONNECTING_IP';
		}
		if ( $c['REMOTE_ADDR'] && self::is_private( $c['REMOTE_ADDR'] ) ) {
			foreach ( array( 'HTTP_X_REAL_IP', 'HTTP_X_FORWARDED_FOR', 'HTTP_TRUE_CLIENT_IP', 'HTTP_X_CLUSTER_CLIENT_IP' ) as $name ) {
				if ( $c[ $name ] && ! self::is_private( $c[ $name ] ) ) {
					return $name;
				}
			}
		}
		return 'REMOTE_ADDR';
	}

	public static function normalize( $ip ) {
		$packed = @inet_pton( $ip ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- invalid input returns false.
		if ( false === $packed ) {
			return '';
		}
		if ( 16 === strlen( $packed ) && 0 === strpos( $packed, str_repeat( "\0", 10 ) . "\xff\xff" ) ) {
			return inet_ntop( substr( $packed, 12 ) );
		}
		return inet_ntop( $packed );
	}

	public static function is_private( $ip ) {
		return false === filter_var( $ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE );
	}

	/** Two-letter country code from Cloudflare's CF-IPCountry header ('' when not behind Cloudflare). */
	public static function country() {
		if ( empty( $_SERVER['HTTP_CF_IPCOUNTRY'] ) ) {
			return '';
		}
		$code = strtoupper( sanitize_text_field( wp_unslash( $_SERVER['HTTP_CF_IPCOUNTRY'] ) ) );
		return preg_match( '/^[A-Z]{2}$/', $code ) && ! in_array( $code, array( 'XX', 'T1' ), true ) ? $code : '';
	}

	/**
	 * Does $ip match one rule line?
	 *
	 * @param string $ip   Address.
	 * @param string $rule Rule (notes already removed).
	 */
	public static function matches( $ip, $rule ) {
		$rule = trim( $rule );
		if ( '' === $rule || '' === $ip ) {
			return false;
		}
		$addr = @inet_pton( $ip ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
		if ( false === $addr ) {
			return false;
		}
		if ( false !== strpos( $rule, '/' ) ) {
			list( $net, $bits ) = array_pad( explode( '/', $rule, 2 ), 2, '' );
			$net_addr           = @inet_pton( trim( $net ) ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
			if ( false === $net_addr || strlen( $net_addr ) !== strlen( $addr ) || ! ctype_digit( trim( $bits ) ) ) {
				return false;
			}
			$bits = (int) $bits;
			if ( $bits > strlen( $addr ) * 8 ) {
				return false;
			}
			$bytes = intdiv( $bits, 8 );
			if ( substr( $addr, 0, $bytes ) !== substr( $net_addr, 0, $bytes ) ) {
				return false;
			}
			$rest = $bits % 8;
			if ( 0 === $rest ) {
				return true;
			}
			$mask = chr( ( 0xff << ( 8 - $rest ) ) & 0xff );
			return ( $addr[ $bytes ] & $mask ) === ( $net_addr[ $bytes ] & $mask );
		}
		if ( false !== strpos( $rule, '-' ) ) {
			list( $from, $to ) = array_map( 'trim', explode( '-', $rule, 2 ) );
			$from              = @inet_pton( $from ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
			$to                = @inet_pton( $to ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
			if ( false === $from || false === $to || strlen( $from ) !== strlen( $addr ) || strlen( $to ) !== strlen( $addr ) ) {
				return false;
			}
			return strcmp( $addr, $from ) >= 0 && strcmp( $addr, $to ) <= 0;
		}
		if ( false !== strpos( $rule, '*' ) ) {
			$pattern = '/^' . str_replace( '\*', '[0-9]{1,3}', preg_quote( $rule, '/' ) ) . '$/';
			return 4 === strlen( $addr ) && 1 === preg_match( $pattern, $ip );
		}
		return self::normalize( $rule ) === self::normalize( $ip );
	}

	/** Rule lines of a list setting, notes removed. */
	public static function rules( $key ) {
		$out = array();
		foreach ( QBLS_Settings::lines( $key ) as $line ) {
			$line = trim( preg_replace( '/#.*$/', '', $line ) );
			if ( '' !== $line ) {
				$out[] = $line;
			}
		}
		return $out;
	}

	public static function in_list( $ip, $key ) {
		foreach ( self::rules( $key ) as $rule ) {
			if ( self::matches( $ip, $rule ) ) {
				return true;
			}
		}
		return false;
	}

	public static function is_allowed( $ip = null ) {
		return self::in_list( null === $ip ? self::get() : $ip, 'ip_allow' );
	}

	public static function is_denied( $ip = null ) {
		return self::in_list( null === $ip ? self::get() : $ip, 'ip_deny' );
	}

	/**
	 * True when an add-on's country rules turn this visitor away. This plugin has no country rules of its
	 * own, so the answer is no unless the qbls_country_blocked filter says otherwise.
	 */
	public static function country_blocked() {
		return (bool) apply_filters( 'qbls_country_blocked', false, self::country() );
	}

	/** True when a rule line is valid. */
	public static function valid_rule( $rule ) {
		$rule = trim( preg_replace( '/#.*$/', '', $rule ) );
		if ( '' === $rule ) {
			return true;
		}
		if ( false !== strpos( $rule, '/' ) ) {
			list( $net, $bits ) = array_pad( explode( '/', $rule, 2 ), 2, '' );
			$packed             = @inet_pton( trim( $net ) ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
			return false !== $packed && ctype_digit( trim( $bits ) ) && (int) $bits <= strlen( $packed ) * 8;
		}
		if ( false !== strpos( $rule, '-' ) ) {
			list( $from, $to ) = array_map( 'trim', explode( '-', $rule, 2 ) );
			return false !== filter_var( $from, FILTER_VALIDATE_IP ) && false !== filter_var( $to, FILTER_VALIDATE_IP );
		}
		if ( false !== strpos( $rule, '*' ) ) {
			return 1 === preg_match( '/^(\d{1,3}|\*)(\.(\d{1,3}|\*)){3}$/', $rule );
		}
		return false !== filter_var( $rule, FILTER_VALIDATE_IP );
	}

	/** Keep valid lines and notes, drop invalid ones. */
	public static function sanitize_rules( $value ) {
		$out = array();
		foreach ( explode( "\n", (string) $value ) as $line ) {
			$line = sanitize_text_field( $line );
			if ( '' === $line ) {
				continue;
			}
			if ( '#' === $line[0] || self::valid_rule( $line ) ) {
				$out[] = $line;
			}
		}
		return implode( "\n", array_unique( $out ) );
	}

	/** Add a rule to a list setting (allowlist or blocklist). */
	public static function add_rule( $key, $rule, $note = '' ) {
		$rule = trim( $rule );
		if ( ! self::valid_rule( $rule ) || '' === $rule ) {
			return new WP_Error( 'qbls_ip', 'That is not a valid address, range or network.' );
		}
		foreach ( self::rules( $key ) as $existing ) {
			if ( $existing === $rule ) {
				return true;
			}
		}
		$current = trim( (string) QBLS_Settings::get( $key ) );
		$line    = $rule . ( $note ? ' # ' . sanitize_text_field( $note ) : '' );
		QBLS_Settings::update( array( $key => ( '' === $current ? '' : $current . "\n" ) . $line ) );
		return true;
	}
}
