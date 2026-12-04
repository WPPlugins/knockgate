<?php
/**
 * Settings: each module declares its own schema; one store keeps the values. Values of settings no
 * module declares right now (an add-on that is switched off) are kept as they are.
 *
 * Values live in the option qbls_settings of the current site. An add-on may supply another place to keep
 * them through the qbls_settings_store filter (an object with read_main(), write_main( $values ) and
 * optionally update_site( $changes )), and may layer extra values on top through qbls_settings_values.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class QBLS_Settings {

	const OPTION = 'qbls_settings';

	/** @var array|null */
	private static $cache = null;

	/** @var array|null */
	private static $schema = null;

	public static function init() {
		$flush = function () {
			self::$cache = null;
		};
		add_action( 'add_option_' . self::OPTION, $flush );
		add_action( 'update_option_' . self::OPTION, $flush );
		add_action( 'switch_blog', $flush );
		add_action( 'qbls_settings_flush', $flush );
	}

	/** Settings that belong to no single module. */
	private static function core_schema() {
		return array(
			'delete_data' => array( 'type' => 'bool', 'default' => 0 ),
		);
	}

	public static function schema() {
		if ( null !== self::$schema ) {
			return self::$schema;
		}
		$schema = self::core_schema();
		foreach ( QBLS::modules() as $class ) {
			if ( class_exists( $class ) && method_exists( $class, 'schema' ) ) {
				$schema = array_merge( $schema, (array) call_user_func( array( $class, 'schema' ) ) );
			}
		}
		self::$schema = (array) apply_filters( 'qbls_schema', $schema );
		return self::$schema;
	}

	public static function defaults() {
		return wp_list_pluck( self::schema(), 'default' );
	}

	/** True when the plugin is network-activated on a multisite install. */
	public static function network_active() {
		if ( ! is_multisite() ) {
			return false;
		}
		$active = get_site_option( 'active_sitewide_plugins', array() );
		return is_array( $active ) && isset( $active[ plugin_basename( QBLS_FILE ) ] );
	}

	/** Another place to keep the settings, supplied by an add-on, or null for the option of this site. */
	private static function store() {
		$store = apply_filters( 'qbls_settings_store', null );
		return is_object( $store ) ? $store : null;
	}

	/** Saved values as stored, without defaults. */
	public static function read_main() {
		$store = self::store();
		$saved = $store ? $store->read_main() : get_option( self::OPTION, array() );
		return is_array( $saved ) ? $saved : array();
	}

	private static function write_main( array $values ) {
		$store = self::store();
		if ( $store ) {
			$store->write_main( $values );
		} else {
			update_option( self::OPTION, $values, true );
		}
	}

	/** Keys of fields marked 'scope' => 'site' (settings an add-on may keep per site). */
	public static function site_keys() {
		$keys = array();
		foreach ( self::schema() as $key => $field ) {
			if ( 'site' === ( $field['scope'] ?? '' ) ) {
				$keys[] = $key;
			}
		}
		return $keys;
	}

	public static function all() {
		if ( null !== self::$cache ) {
			return self::$cache;
		}
		$schema = self::schema();
		$all    = array_merge( self::defaults(), array_intersect_key( self::read_main(), $schema ) );
		$all    = array_merge( $all, array_intersect_key( (array) apply_filters( 'qbls_settings_values', array(), $all ), $schema ) );
		self::$cache = $all;
		return $all;
	}

	public static function get( $key ) {
		$all = self::all();
		return $all[ $key ] ?? null;
	}

	/** True when a secret value is saved. */
	public static function has( $key ) {
		$value = self::get( $key );
		return is_string( $value ) && '' !== $value;
	}

	/**
	 * Merge $changes into the saved settings, sanitize and store.
	 *
	 * @param array  $changes Values from the admin app.
	 * @param string $scope   'main', or 'site' for values an add-on keeps per site.
	 * @return array Stored values.
	 */
	public static function update( array $changes, $scope = 'main' ) {
		$schema = self::schema();
		$store  = self::store();
		if ( 'site' === $scope && $store && method_exists( $store, 'update_site' ) ) {
			list( $new, $old ) = $store->update_site( $changes );
		} else {
			$scope = 'main';
			$old = self::read_main();
			$new = self::sanitize( array_merge( self::defaults(), array_intersect_key( $old, $schema ), $changes ), $old );
			self::write_main( $new + array_diff_key( $old, $schema ) );
		}
		self::$cache = null;
		do_action( 'qbls_settings_updated', $new, $old, $scope );
		return $new;
	}

	/** Replace everything with defaults (secrets kept unless $keep_secrets is false). */
	public static function reset( $keep_secrets = true ) {
		$old = self::read_main();
		$new = self::defaults();
		if ( $keep_secrets ) {
			foreach ( self::schema() as $key => $field ) {
				if ( in_array( $field['type'], array( 'secret', 'secret_text' ), true ) && isset( $old[ $key ] ) ) {
					$new[ $key ] = $old[ $key ];
				}
			}
		}
		self::write_main( self::sanitize( $new, $old ) + array_diff_key( $old, self::schema() ) );
		do_action( 'qbls_settings_reset' );
		self::$cache = null;
	}

	/**
	 * First pass over values that arrive from the admin app: every known key is cleaned for its type, unknown
	 * keys are dropped. update() then applies each field's full rules.
	 *
	 * @param array $input Decoded values.
	 * @return array
	 */
	public static function clean_input( array $input ) {
		$schema = self::schema();
		$out    = array();
		foreach ( $input as $key => $value ) {
			if ( ! is_string( $key ) || ! isset( $schema[ $key ] ) ) {
				continue;
			}
			$field = $schema[ $key ];
			if ( is_array( $value ) ) {
				$out[ $key ] = map_deep( $value, 'sanitize_text_field' );
			} elseif ( is_bool( $value ) || is_int( $value ) || is_float( $value ) ) {
				$out[ $key ] = $value;
			} elseif ( 'css' === $field['type'] ) {
				$out[ $key ] = self::clean_css( (string) $value );
			} elseif ( 'url' === $field['type'] ) {
				$out[ $key ] = esc_url_raw( trim( (string) $value ) );
			} elseif ( 'secret' === $field['type'] ) {
				$out[ $key ] = sanitize_text_field( (string) $value );
			} elseif ( ! empty( $field['html'] ) ) {
				$out[ $key ] = wp_kses_post( (string) $value );
			} else {
				$out[ $key ] = sanitize_textarea_field( (string) $value );
			}
		}
		return $out;
	}

	private static function clean_css( $value ) {
		$css = wp_strip_all_tags( str_replace( array( "\r\n", "\r" ), "\n", (string) $value ) );
		return trim( str_replace( '</', '', $css ) );
	}

	public static function sanitize( array $input, array $old = array() ) {
		$out = array();
		foreach ( self::schema() as $key => $field ) {
			$value = $input[ $key ] ?? $field['default'];
			switch ( $field['type'] ) {
				case 'bool':
					$out[ $key ] = ( true === $value || 1 === $value || '1' === $value || 'true' === $value || 'on' === $value ) ? 1 : 0;
					break;
				case 'int':
				case 'image':
					$min         = $field['min'] ?? 0;
					$max         = $field['max'] ?? PHP_INT_MAX;
					$out[ $key ] = max( $min, min( $max, (int) $value ) );
					break;
				case 'enum':
					$value       = (string) $value;
					$out[ $key ] = in_array( $value, $field['options'], true ) ? $value : $field['default'];
					break;
				case 'list':
					$list = array_values( array_unique( array_filter( array_map( 'sanitize_key', (array) $value ) ) ) );
					if ( isset( $field['options'] ) && is_array( $field['options'] ) ) {
						$list = array_values( array_intersect( $list, $field['options'] ) );
					}
					$out[ $key ] = $list;
					break;
				case 'url':
					$out[ $key ] = esc_url_raw( trim( (string) $value ) );
					break;
				case 'email':
					$out[ $key ] = sanitize_email( (string) $value );
					break;
				case 'emails':
					$emails = array();
					foreach ( preg_split( '/[\s,;]+/', (string) $value ) as $email ) {
						$email = sanitize_email( $email );
						if ( $email && is_email( $email ) ) {
							$emails[] = $email;
						}
					}
					$out[ $key ] = implode( "\n", array_unique( $emails ) );
					break;
				case 'text':
					$out[ $key ] = sanitize_textarea_field( (string) $value );
					break;
				case 'raw':
					$out[ $key ] = trim( str_replace( array( "\r\n", "\r" ), "\n", wp_check_invalid_utf8( (string) $value ) ) );
					break;
				case 'css':
					$out[ $key ] = self::clean_css( (string) $value );
					break;
				case 'color':
					$color       = sanitize_hex_color( trim( (string) $value ) );
					$out[ $key ] = $color ? $color : '';
					break;
				case 'secret':
					$value       = trim( (string) $value );
					$out[ $key ] = '' !== $value ? sanitize_text_field( $value ) : ( $old[ $key ] ?? '' );
					break;
				case 'secret_text':
					$value       = trim( str_replace( array( "\r\n", "\r" ), "\n", (string) $value ) );
					$out[ $key ] = '' !== $value ? sanitize_textarea_field( $value ) : ( $old[ $key ] ?? '' );
					break;
				default:
					$out[ $key ] = sanitize_text_field( (string) $value );
			}
			if ( isset( $field['sanitize'] ) && is_callable( $field['sanitize'] ) ) {
				$out[ $key ] = call_user_func( $field['sanitize'], $out[ $key ], $input, $old );
			}
		}
		return $out;
	}

	/** Values safe to send to the browser: secrets are blanked. */
	public static function for_js() {
		$all = self::all();
		foreach ( self::schema() as $key => $field ) {
			if ( in_array( $field['type'], array( 'secret', 'secret_text' ), true ) ) {
				$all[ $key ] = '';
			}
		}
		return $all;
	}

	/** Export without secrets. */
	public static function export() {
		$out = self::for_js();
		foreach ( self::schema() as $key => $field ) {
			if ( in_array( $field['type'], array( 'secret', 'secret_text' ), true ) ) {
				unset( $out[ $key ] );
			}
		}
		return $out;
	}

	/** Lines of a textarea setting, trimmed, without empty lines and # comments. */
	public static function lines( $key ) {
		$out = array();
		foreach ( preg_split( '/\r\n|\r|\n/', (string) self::get( $key ) ) as $line ) {
			$line = trim( $line );
			if ( '' !== $line && '#' !== $line[0] ) {
				$out[] = $line;
			}
		}
		return $out;
	}

	/** Role names for pickers. */
	public static function role_options() {
		$out = array();
		foreach ( wp_roles()->roles as $role => $info ) {
			$out[ $role ] = translate_user_role( $info['name'] );
		}
		return $out;
	}
}
