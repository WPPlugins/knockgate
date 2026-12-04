<?php
/**
 * Plugin Name:       Knockgate - Hidden Login, 2FA & Login Protection
 * Plugin URI:        https://quintaphon.com/wordpress/knockgate/
 * Description:       Login protection that stays simple: limit failed attempts, a custom login address, allow and block lists, Google reCAPTCHA, two-factor sign-in by email code, password rules, login activity, email alerts, hardening and a login page designer.
 * Version:           1.1.1
 * Requires at least: 5.8
 * Requires PHP:      7.4
 * Author:            Quintaphon Services
 * Author URI:        https://quintaphon.com/
 * License:           GPLv2 or later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       knockgate
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( defined( 'QBLS_VERSION' ) ) {
	return;
}

define( 'QBLS_VERSION', '1.1.1' );
define( 'QBLS_FILE', __FILE__ );
define( 'QBLS_DIR', plugin_dir_path( __FILE__ ) );
define( 'QBLS_URL', plugin_dir_url( __FILE__ ) );
define( 'QBLS_PLUGIN_URL', 'https://quintaphon.com/wordpress/knockgate/' );
define( 'QBLS_DOCS_URL', 'https://quintaphon.com/docs/wordpress/knockgate/' );
define( 'QBLS_ACCOUNT_URL', 'https://quintaphon.com/account/' );
define( 'QBLS_DONATE_URL', 'https://buymeacoffee.com/quintaphon' );

/**
 * Small shared helpers.
 */
final class QBLS {

	/** Modules of this plugin, in init order. Add-ons add theirs through the qbls_modules filter. */
	const MODULES = array(
		'QBLS_Login_URL',
		'QBLS_IP',
		'QBLS_Log',
		'QBLS_Limiter',
		'QBLS_Hardening',
		'QBLS_Passwords',
		'QBLS_Captcha',
		'QBLS_Two_Factor',
		'QBLS_Design',
		'QBLS_Alerts',
		'QBLS_Profile',
	);

	/**
	 * Features of the Pro add-on and the lowest plan that has each one. Used to label the cards that
	 * describe them; this plugin contains none of their code.
	 */
	const PRO_FEATURES = array(
		'designs'       => 'basic',
		'fonts'         => 'basic',
		'totp'          => 'basic',
		'backup_codes'  => 'basic',
		'trusted'       => 'basic',
		'captcha_more'  => 'basic',
		'pw_advanced'   => 'basic',
		'log_long'      => 'basic',
		'country'       => 'professional',
		'site_block'    => 'professional',
		'alerts_more'   => 'professional',
		'sessions'      => 'professional',
		'new_device'    => 'professional',
		'captcha_forms' => 'professional',
		'force_pw'      => 'professional',
		'require_app'   => 'professional',
		'social'        => 'business',
		'access'        => 'business',
		'network'       => 'business',
	);

	/** @var array|null */
	private static $modules = null;

	/**
	 * Emergency switch: define( 'QBLS_DISABLE', true ); in wp-config.php turns every protection off
	 * (the admin screen still loads, so settings can be fixed).
	 */
	public static function disabled() {
		return defined( 'QBLS_DISABLE' ) && QBLS_DISABLE;
	}

	/** Every module class in use: this plugin's, then any an add-on registers. */
	public static function modules() {
		if ( null === self::$modules ) {
			$list          = (array) apply_filters( 'qbls_modules', self::MODULES );
			self::$modules = array_values( array_unique( array_filter( $list, 'is_string' ) ) );
		}
		return self::$modules;
	}

	/** True when an add-on provides this feature (see PRO_FEATURES). */
	public static function has( $feature ) {
		return (bool) apply_filters( 'qbls_has', false, (string) $feature );
	}

	/** True when the Pro add-on is installed and running. */
	public static function pro_installed() {
		return defined( 'QBLS_PRO_VERSION' );
	}

	/** Display name of the lowest plan that has a feature. */
	public static function plan_name( $feature ) {
		$plan = self::PRO_FEATURES[ $feature ] ?? 'basic';
		return ucfirst( $plan );
	}

	/** Address of the plans on quintaphon.com. */
	public static function plans_url() {
		return QBLS_PLUGIN_URL . '#pricing';
	}

	/** Asset version: plugin version plus file time, so browsers never keep an outdated copy. */
	public static function asset_ver( $file ) {
		$path = QBLS_DIR . 'assets/' . $file;
		return QBLS_VERSION . '.' . ( is_file( $path ) ? filemtime( $path ) : '0' );
	}

	/** Sign-in page address with query arguments (the custom login address when one is set). */
	public static function login_url( $args = array() ) {
		$url = class_exists( 'QBLS_Login_URL' ) && ! self::disabled() ? QBLS_Login_URL::url( 'login' ) : site_url( 'wp-login.php', 'login' );
		return $args ? add_query_arg( $args, $url ) : $url;
	}

	public static function module_exists( $class ) {
		return class_exists( $class );
	}
}

require_once QBLS_DIR . 'includes/class-qbls-settings.php';
require_once QBLS_DIR . 'includes/class-qbls-store.php';
require_once QBLS_DIR . 'includes/class-qbls-login-url.php';
require_once QBLS_DIR . 'includes/class-qbls-ip.php';
require_once QBLS_DIR . 'includes/class-qbls-log.php';
require_once QBLS_DIR . 'includes/class-qbls-limiter.php';
require_once QBLS_DIR . 'includes/class-qbls-hardening.php';
require_once QBLS_DIR . 'includes/class-qbls-alerts.php';
require_once QBLS_DIR . 'includes/class-qbls-passwords.php';
require_once QBLS_DIR . 'includes/class-qbls-two-factor.php';
require_once QBLS_DIR . 'includes/class-qbls-profile.php';
require_once QBLS_DIR . 'includes/class-qbls-captcha.php';
require_once QBLS_DIR . 'includes/class-qbls-design.php';
require_once QBLS_DIR . 'includes/class-qbls-ui.php';
require_once QBLS_DIR . 'includes/class-qbls-admin.php';

QBLS_Settings::init();

add_action(
	'plugins_loaded',
	function () {
		QBLS_Store::maybe_upgrade();
		if ( ! QBLS::disabled() ) {
			foreach ( QBLS::modules() as $qbls_class ) {
				if ( class_exists( $qbls_class ) && method_exists( $qbls_class, 'init' ) ) {
					call_user_func( array( $qbls_class, 'init' ) );
				}
			}
		}
		if ( is_admin() ) {
			QBLS_Admin::init();
		}
	},
	5
);

register_activation_hook( __FILE__, array( 'QBLS_Store', 'activate' ) );
register_deactivation_hook( __FILE__, array( 'QBLS_Store', 'deactivate' ) );
