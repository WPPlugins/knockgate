<?php
/**
 * Admin app: one page with a sidebar, sections rendered server-side, settings saved over AJAX.
 * On a network-activated multisite the app lives in Network Admin; single sites get a design-only page
 * when "Let each site design its own login page" is on.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class QBLS_Admin {

	const SLUG = 'knockgate';

	/** @var array name => [ callable, site_allowed ] */
	private static $actions = array();

	/** @var bool Rendering the per-site design page on a network. */
	private static $site_page = false;

	/**
	 * Navigation: group => [ slug => [ label, dashicon, description, feature ] ]. A section with a feature
	 * belongs to the Pro add-on: without it the section shows what it does and which plan has it.
	 */
	public static function nav() {
		if ( self::$site_page ) {
			return (array) apply_filters(
				'qbls_nav',
				array(
					'Design' => array(
						'design' => array( 'Login Page', 'admin-appearance', 'Template, branding and colours of this site\'s sign-in page.' ),
					),
				),
				true
			);
		}
		return (array) apply_filters(
			'qbls_nav',
			array(
				'Monitor' => array(
					'dashboard' => array( 'Dashboard', 'shield-alt', 'Sign-ins, attacks and how well the site is protected.' ),
					'activity'  => array( 'Activity Log', 'list-view', 'Every sign-in, failure, lockout and account change.' ),
					'lockouts'  => array( 'Lockouts', 'lock', 'Addresses that are locked out right now.' ),
					'sessions'  => array( 'Sessions', 'admin-users', 'Who is signed in, from where, and until when.', 'sessions' ),
				),
				'Protect' => array(
					'limits'    => array( 'Login Limits', 'clock', 'Lock out addresses after too many failed attempts.' ),
					'firewall'  => array( 'IP Rules', 'location', 'Allow and block addresses and networks.' ),
					'captcha'   => array( 'CAPTCHA', 'yes-alt', 'Google reCAPTCHA on sign-in forms.' ),
					'twofactor' => array( 'Two-Factor', 'smartphone', 'A second step at sign-in: a code sent by email.' ),
					'passwords' => array( 'Passwords', 'admin-network', 'Minimum length and no common passwords.' ),
					'hardening' => array( 'Hardening', 'shield', 'Login address, XML-RPC, usernames, error messages and sessions.' ),
				),
				'Sign-in' => array(
					'social' => array( 'Social Login', 'groups', 'Sign in with Google, Apple, Microsoft and more.', 'social' ),
					'access' => array( 'Access Links', 'admin-links', 'Expiring, limited-use sign-in links and email links.', 'access' ),
				),
				'Design'  => array(
					'design' => array( 'Login Page', 'admin-appearance', 'Template, branding and colours of the sign-in page.' ),
				),
				'System'  => array(
					'alerts'  => array( 'Alerts', 'megaphone', 'Email alerts for what matters.' ),
					'tools'   => array( 'Tools', 'admin-tools', 'Import, export, reset and emergency access.' ),
					'license' => QBLS::pro_installed()
						? array( 'License', 'admin-network', 'Your Pro license key, plan and sites.' )
						: array( 'Pro Plans', 'star-empty', 'What the Pro add-on adds, plan by plan.' ),
				),
			),
			false
		);
	}

	/** Pro feature a section needs, or '' when the section is always here. */
	public static function section_feature( $slug ) {
		foreach ( self::nav() as $items ) {
			if ( isset( $items[ $slug ] ) ) {
				return (string) ( $items[ $slug ][3] ?? '' );
			}
		}
		return '';
	}

	/** File that renders a section (an add-on may supply its own). */
	public static function section_file( $slug ) {
		$file = QBLS_DIR . 'includes/views/sections/' . $slug . '.php';
		return (string) apply_filters( 'qbls_section_file', $file, $slug );
	}

	public static function cap() {
		return (string) apply_filters( 'qbls_admin_cap', 'manage_options' );
	}

	/**
	 * Register an AJAX handler for action=qbls_action&do=$name.
	 *
	 * @param string   $name     Action name.
	 * @param callable $callback Returns array or WP_Error.
	 * @param bool     $site     Also allowed on the per-site design page (manage_options on that site).
	 */
	public static function register( $name, $callback, $site = false ) {
		self::$actions[ $name ] = array( $callback, (bool) $site );
	}

	public static function init() {
		if ( apply_filters( 'qbls_default_menu', true ) ) {
			add_action( 'admin_menu', array( __CLASS__, 'menu' ) );
			add_filter( 'plugin_action_links_' . plugin_basename( QBLS_FILE ), array( __CLASS__, 'action_links' ) );
		}
		add_filter( 'plugin_row_meta', array( __CLASS__, 'row_meta' ), 10, 2 );
		add_action( 'admin_enqueue_scripts', array( __CLASS__, 'assets' ) );
		add_action( 'wp_ajax_qbls_action', array( __CLASS__, 'ajax' ) );
		add_action( 'admin_notices', array( __CLASS__, 'disabled_notice' ) );
		add_action( 'network_admin_notices', array( __CLASS__, 'disabled_notice' ) );

		$core = array( 'save', 'status', 'dashboard', 'log', 'log_clear', 'lockouts', 'unlock', 'unlock_all', 'lock_ip', 'ip_add', 'ip_info', 'settings_export', 'settings_import', 'settings_reset' );
		foreach ( $core as $name ) {
			self::register( $name, array( __CLASS__, 'do_' . $name ), 'save' === $name );
		}
		foreach ( QBLS::modules() as $class ) {
			if ( class_exists( $class ) && method_exists( $class, 'admin_init' ) ) {
				call_user_func( array( $class, 'admin_init' ) );
			}
		}
	}

	public static function menu() {
		add_menu_page( 'Knockgate', 'Knockgate', self::cap(), self::SLUG, array( __CLASS__, 'render' ), QBLS_UI::menu_icon(), 81 );
	}

	public static function is_site_page() {
		return self::$site_page;
	}

	/** An add-on that shows a reduced screen (a single site's own page) sets this before the layout loads. */
	public static function set_site_page( $on ) {
		self::$site_page = (bool) $on;
	}

	public static function page_url( $section = '' ) {
		$base = (string) apply_filters( 'qbls_admin_base', admin_url( 'admin.php' ) );
		return add_query_arg( 'page', self::SLUG, $base ) . ( $section ? '#/' . $section : '' );
	}

	public static function action_links( $links ) {
		array_unshift( $links, '<a href="' . esc_url( self::page_url( 'dashboard' ) ) . '">Settings</a>' );
		return $links;
	}

	public static function row_meta( $links, $file ) {
		if ( plugin_basename( QBLS_FILE ) === $file ) {
			$links = array_values(
				array_filter(
					$links,
					function ( $link ) {
						return ! ( 0 === strpos( ltrim( $link ), '<a' ) && false !== strpos( $link, QBLS_PLUGIN_URL ) );
					}
				)
			);
			$links[] = '<a href="' . esc_url( QBLS_DOCS_URL ) . '" target="_blank" rel="noopener noreferrer">Documentation</a>';
		}
		return $links;
	}

	public static function disabled_notice() {
		if ( QBLS::disabled() && current_user_can( self::cap() ) ) {
			echo '<div class="notice notice-warning"><p><strong>Knockgate is paused.</strong> ' . esc_html( 'QBLS_DISABLE is set in wp-config.php, so every protection is off. Remove that line to turn protection back on.' ) . '</p></div>';
		}
	}

	public static function assets( $hook ) {
		if ( 'toplevel_page_' . self::SLUG !== $hook ) {
			return;
		}
		self::$site_page = (bool) apply_filters( 'qbls_site_page', false );
		wp_enqueue_media();
		wp_enqueue_style( 'qbls-admin', QBLS_URL . 'assets/admin.css', array( 'dashicons' ), QBLS::asset_ver( 'admin.css' ) );
		wp_enqueue_script( 'qbls-admin', QBLS_URL . 'assets/admin.js', array(), QBLS::asset_ver( 'admin.js' ), true );
		foreach ( array( 'admin-design' ) as $file ) {
			if ( is_file( QBLS_DIR . 'assets/' . $file . '.css' ) ) {
				wp_enqueue_style( 'qbls-' . $file, QBLS_URL . 'assets/' . $file . '.css', array( 'qbls-admin' ), QBLS::asset_ver( $file . '.css' ) );
			}
			if ( is_file( QBLS_DIR . 'assets/' . $file . '.js' ) ) {
				wp_enqueue_script( 'qbls-' . $file, QBLS_URL . 'assets/' . $file . '.js', array( 'qbls-admin' ), QBLS::asset_ver( $file . '.js' ), true );
			}
		}
		$modules = array();
		foreach ( QBLS::modules() as $class ) {
			if ( class_exists( $class ) && method_exists( $class, 'admin_data' ) ) {
				$modules[ $class ] = call_user_func( array( $class, 'admin_data' ) );
			}
		}
		wp_localize_script(
			'qbls-admin',
			'QBLS',
			array(
				'ajax'      => admin_url( 'admin-ajax.php' ),
				'nonce'     => wp_create_nonce( 'qbls_admin' ),
				'sections'  => call_user_func_array( 'array_merge', array_values( self::nav() ) ),
				'home'      => self::$site_page ? 'design' : 'dashboard',
				'sitePage'  => self::$site_page,
				'scope'     => self::$site_page ? 'site' : 'main',
				'loginUrl'  => wp_login_url(),
				'adminUrl'  => admin_url(),
				'preview'   => method_exists( 'QBLS_Design', 'preview_url' ) ? QBLS_Design::preview_url() : '',
				'myIp'      => QBLS_IP::get(),
				'modules'   => $modules,
				'features'  => array_values( array_filter( array_keys( QBLS::PRO_FEATURES ), array( 'QBLS', 'has' ) ) ),
				'plansUrl'  => QBLS::plans_url(),
			)
		);
		do_action( 'qbls_admin_enqueue', self::$site_page );
	}

	public static function render() {
		if ( ! current_user_can( self::cap() ) ) {
			return;
		}
		self::$site_page = false;
		require QBLS_DIR . 'includes/views/layout.php';
	}

	/* ------------------------------------------------------------------ *
	 * AJAX
	 * ------------------------------------------------------------------ */

	/**
	 * A POST value of the admin app as plain text. The nonce and the capability are checked in ajax()
	 * before any handler runs.
	 */
	public static function param( $name, $default = '' ) {
		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- checked in ajax() before any handler runs.
		return isset( $_POST[ $name ] ) ? sanitize_text_field( wp_unslash( $_POST[ $name ] ) ) : $default;
	}

	/** A POST value holding JSON settings, decoded and cleaned for each setting's type; null when unusable. */
	public static function settings_param( $name ) {
		// phpcs:ignore WordPress.Security.NonceVerification.Missing, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- checked in ajax(); the decoded values are cleaned by QBLS_Settings::clean_input() right away.
		$json = isset( $_POST[ $name ] ) ? wp_unslash( $_POST[ $name ] ) : '';
		$data = is_string( $json ) ? json_decode( $json, true ) : null;
		return is_array( $data ) ? $data : null;
	}

	public static function ajax() {
		if ( ! check_ajax_referer( 'qbls_admin', 'nonce', false ) ) {
			wp_send_json_error( array( 'message' => 'Your session expired. Reload the page and try again.' ), 403 );
		}
		$name = sanitize_key( (string) self::param( 'do' ) );
		if ( ! isset( self::$actions[ $name ] ) ) {
			wp_send_json_error( array( 'message' => 'Unknown action.' ), 400 );
		}
		list( $callback, $site_ok ) = self::$actions[ $name ];
		$scope_site                 = 'site' === self::param( 'scope' ) && apply_filters( 'qbls_site_scope', false );
		$allowed                    = current_user_can( self::cap() ) || ( $site_ok && $scope_site && current_user_can( 'manage_options' ) );
		if ( ! $allowed ) {
			wp_send_json_error( array( 'message' => 'You are not allowed to do that.' ), 403 );
		}
		$result = call_user_func( $callback );
		if ( is_wp_error( $result ) ) {
			wp_send_json_error( array( 'message' => $result->get_error_message() ) );
		}
		wp_send_json_success( is_array( $result ) ? $result : array() );
	}

	public static function do_save() {
		$data = self::settings_param( 'settings' );
		if ( null === $data ) {
			return new WP_Error( 'qbls_save', 'Nothing to save.' );
		}
		$data  = QBLS_Settings::clean_input( $data );
		$scope = 'site' === self::param( 'scope' ) && apply_filters( 'qbls_site_scope', false ) ? 'site' : 'main';
		if ( 'site' === $scope && ! current_user_can( self::cap() ) ) {
			$data = array_intersect_key( $data, array_flip( QBLS_Settings::site_keys() ) );
		}
		$notes = array();
		if ( isset( $data['login_slug'] ) && 'main' === $scope ) {
			$problem = QBLS_Login_URL::problem( (string) $data['login_slug'] );
			if ( '' !== $problem ) {
				$data['login_slug'] = (string) QBLS_Settings::get( 'login_slug' );
				$notes[]            = $problem . ' The login address was not changed.';
			}
		}
		$allow = (string) ( $data['ip_allow'] ?? '' );
		$deny  = (string) ( $data['ip_deny'] ?? '' );
		$bad   = array();
		foreach ( array_merge( explode( "\n", $allow ), explode( "\n", $deny ) ) as $line ) {
			$line = trim( $line );
			if ( '' !== $line && '#' !== $line[0] && ! QBLS_IP::valid_rule( $line ) ) {
				$bad[] = $line;
			}
		}
		$me = QBLS_IP::get();
		if ( 'main' === $scope && isset( $data['ip_deny'] ) ) {
			$before = QBLS_Settings::get( 'ip_deny' );
			QBLS_Settings::update( $data, $scope );
			if ( QBLS_IP::is_denied( $me ) && ! QBLS_IP::is_allowed( $me ) ) {
				QBLS_Settings::update( array( 'ip_deny' => $before ) );
				return new WP_Error( 'qbls_self', 'The blocklist would block your own address (' . $me . '), so it was not changed. Everything else was saved.' );
			}
		} else {
			QBLS_Settings::update( $data, $scope );
		}
		if ( $bad ) {
			$notes[] = 'These lines were not valid addresses and were removed: ' . implode( ', ', array_slice( $bad, 0, 5 ) ) . ( count( $bad ) > 5 ? ' and more' : '' ) . '.';
		}
		$message = $notes ? 'Saved. ' . implode( ' ', $notes ) : 'Settings saved.';
		return array(
			'message'  => $message,
			'settings' => QBLS_Settings::for_js(),
		);
	}

	public static function do_status() {
		return array( 'status' => self::status() );
	}

	/** The pill in the top bar. */
	public static function status() {
		if ( QBLS::disabled() ) {
			return array(
				'tone' => 'failed',
				'text' => 'Paused by QBLS_DISABLE',
			);
		}
		$locked = QBLS_Limiter::active_count();
		if ( $locked ) {
			return array(
				'tone' => 'pending',
				'text' => $locked . ' ' . ( 1 === $locked ? 'address' : 'addresses' ) . ' locked out',
			);
		}
		if ( ! QBLS_Settings::get( 'limit_enabled' ) ) {
			return array(
				'tone' => 'failed',
				'text' => 'Login limits are off',
			);
		}
		return array(
			'tone' => 'ok',
			'text' => 'Protected',
		);
	}

	public static function do_dashboard() {
		$midnight = strtotime( wp_date( 'Y-m-d' ) . ' 00:00:00 ' . wp_timezone_string() );
		$midnight = $midnight ? $midnight : time() - DAY_IN_SECONDS;
		$recent   = QBLS_Log::query( array( 'per_page' => 8 ) );
		$coverage = self::twofa_coverage();
		return array(
			'stats'     => array(
				'signins'  => QBLS_Log::count( array( 'login_ok' ), $midnight ),
				'failed'   => QBLS_Log::count( array( 'login_failed', 'twofa_failed', 'captcha_failed', 'social_failed' ), $midnight ),
				'blocked'  => QBLS_Log::count( array( 'lockout', 'ip_blocked' ), time() - 7 * DAY_IN_SECONDS ),
				'locked'   => QBLS_Limiter::active_count(),
				'coverage' => $coverage,
			),
			'chart'     => QBLS_Log::daily( 14 ),
			'recent'    => $recent['rows'],
			'checklist' => self::checklist(),
			'status'    => self::status(),
		);
	}

	/** Share of users (and of administrators) with two-factor turned on. */
	public static function twofa_coverage() {
		global $wpdb;
		$users = count_users();
		$total = (int) $users['total_users'];
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- simple count on usermeta.
		$with = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(DISTINCT user_id) FROM {$wpdb->usermeta} WHERE meta_key = %s AND meta_value NOT IN ('', 'a:0:{}')", 'qbls_2fa_methods' ) );
		$admins       = get_users(
			array(
				'role'   => 'administrator',
				'fields' => 'ID',
				'number' => 500,
			)
		);
		$admins_with  = 0;
		foreach ( $admins as $id ) {
			if ( QBLS_Two_Factor::primary_methods( (int) $id ) || QBLS_Two_Factor::unavailable_methods( (int) $id ) ) {
				++$admins_with;
			}
		}
		return array(
			'users'       => $total,
			'with'        => min( $with, $total ),
			'admins'      => count( $admins ),
			'admins_with' => $admins_with,
		);
	}

	/** Recommendations for the dashboard. */
	public static function checklist() {
		$s     = QBLS_Settings::all();
		$items = array();
		$add   = function ( $tone, $title, $text, $section ) use ( &$items ) {
			$items[] = compact( 'tone', 'title', 'text', 'section' );
		};

		$add( $s['limit_enabled'] ? 'ok' : 'err', 'Failed attempts are limited', $s['limit_enabled'] ? 'After ' . $s['limit_attempts'] . ' failures an address waits ' . $s['limit_lockout'] . ' minutes.' : 'Anyone can guess passwords without limit.', 'limits' );

		$captcha = QBLS_Captcha::active();
		if ( $captcha && QBLS_Captcha::form_enabled( 'login' ) ) {
			$add( 'ok', 'CAPTCHA on sign-in forms', 'Bots have to pass a CAPTCHA to sign in.', 'captcha' );
		} elseif ( $captcha ) {
			$add( 'warn', 'CAPTCHA is not on the login form', 'A CAPTCHA is set up, but the login form is not protected. Tick Login under CAPTCHA.', 'captcha' );
		} else {
			$add( 'warn', 'CAPTCHA on sign-in forms', 'Add a CAPTCHA to stop bots.', 'captcha' );
		}

		$cov      = self::twofa_coverage();
		$required = (array) ( $s['twofa_roles'] ?? array() );
		if ( empty( $s['twofa_enabled'] ) ) {
			$add( 'err', 'Two-factor sign-in is off', 'A stolen password is enough to get in. Turn two-factor on.', 'twofactor' );
		} elseif ( in_array( 'administrator', $required, true ) ) {
			$add( 'ok', 'Administrators need two-factor', 'Every administrator signs in with a second step.', 'twofactor' );
		} elseif ( $cov['admins'] && $cov['admins_with'] === $cov['admins'] ) {
			$add( 'ok', 'Administrators use two-factor', 'All ' . $cov['admins'] . ' administrators have it on.', 'twofactor' );
		} else {
			$add( 'warn', 'Two-factor for administrators', $cov['admins_with'] . ' of ' . $cov['admins'] . ' administrators use it. Require it for the Administrator role.', 'twofactor' );
		}

		$pw = ! empty( $s['pw_policy'] );
		$add( $pw ? 'ok' : 'warn', 'Strong password rules', $pw ? 'New passwords must meet your rules.' : 'Weak passwords are still accepted.', 'passwords' );

		$channel = ! empty( $s['alert_email_on'] ) || ( ! empty( $s['alert_slack_on'] ) && QBLS_Settings::has( 'alert_slack_url' ) ) || ( ! empty( $s['alert_webhook_on'] ) && QBLS_Settings::has( 'alert_webhook_url' ) );
		$events  = (array) ( $s['alert_events'] ?? array() );
		$add( $channel && $events ? 'ok' : 'warn', 'Alerts reach you', $channel && $events ? count( $events ) . ' kinds of alerts are on.' : 'You will not hear about attacks or new administrators.', 'alerts' );

		$suggest = QBLS_IP::suggested_source();
		if ( $suggest !== $s['ip_source'] && 'REMOTE_ADDR' === $s['ip_source'] ) {
			$add( 'err', 'Visitor addresses', 'This site looks like it is behind a proxy or Cloudflare. Every visitor may share one address, so lockouts could hit everyone. Check IP Rules.', 'firewall' );
		} else {
			$add( 'ok', 'Visitor addresses', 'Read from ' . QBLS_IP::sources()[ $s['ip_source'] ] . '.', 'firewall' );
		}

		$moved = '' !== QBLS_Login_URL::slug();
		$add( $moved ? 'ok' : 'warn', 'Login address', $moved ? 'The sign-in page is not at wp-login.php, so bots that look there find nothing.' : 'Bots try wp-login.php first. Move the sign-in page to your own address in Hardening.', 'hardening' );

		$add( ! empty( $s['stop_enumeration'] ) && ! empty( $s['generic_errors'] ) ? 'ok' : 'warn', 'Usernames stay private', ! empty( $s['stop_enumeration'] ) && ! empty( $s['generic_errors'] ) ? 'Author scans, the users API and login errors do not reveal usernames.' : 'Turn on both username protections in Hardening.', 'hardening' );

		if ( get_user_by( 'login', 'admin' ) ) {
			$add( 'warn', 'An account is called "admin"', 'It is the first name attackers try. Create a new administrator with another name and remove this one.', 'hardening' );
		}
		return $items;
	}

	public static function do_log() {
		$args = array(
			'group'    => sanitize_key( (string) self::param( 'group' ) ),
			'search'   => sanitize_text_field( (string) self::param( 'search' ) ),
			'page'     => max( 1, (int) self::param( 'page', 1 ) ),
			'per_page' => 50,
			'user_id'  => (int) self::param( 'user_id', 0 ),
		);
		$result          = QBLS_Log::query( $args );
		$result['page']  = $args['page'];
		$result['multi'] = false;
		return (array) apply_filters( 'qbls_log_result', $result, $args );
	}

	public static function do_log_clear() {
		QBLS_Log::clear();
		return array( 'message' => 'The activity log is empty.' );
	}

	public static function do_lockouts() {
		return array(
			'rows'   => QBLS_Limiter::active(),
			'allow'  => QBLS_IP::rules( 'ip_allow' ),
			'deny'   => QBLS_IP::rules( 'ip_deny' ),
			'status' => self::status(),
		);
	}

	private static function ip_param() {
		return trim( sanitize_text_field( (string) self::param( 'ip' ) ) );
	}

	public static function do_unlock() {
		$ip = self::ip_param();
		QBLS_Limiter::unlock( $ip );
		return array(
			'message' => $ip . ' can sign in again.',
			'status'  => self::status(),
		);
	}

	public static function do_unlock_all() {
		$count = QBLS_Limiter::unlock_all();
		return array(
			'message' => $count ? 'Unlocked ' . $count . ' ' . ( 1 === $count ? 'address' : 'addresses' ) . '.' : 'No address was locked.',
			'status'  => self::status(),
		);
	}

	/** Lock for some hours, or block for good (adds to the blocklist). */
	public static function do_lock_ip() {
		$ip    = self::ip_param();
		$hours = (int) self::param( 'hours', 0 );
		$note  = sanitize_text_field( (string) self::param( 'note' ) );
		if ( ! QBLS_IP::valid_rule( $ip ) || '' === $ip ) {
			return new WP_Error( 'qbls_ip', 'Enter an address such as 203.0.113.7, a range or a network such as 203.0.113.0/24.' );
		}
		$me = QBLS_IP::get();
		if ( QBLS_IP::matches( $me, $ip ) ) {
			return new WP_Error( 'qbls_self', 'That would lock out your own address (' . $me . ').' );
		}
		if ( $hours > 0 ) {
			if ( ! filter_var( $ip, FILTER_VALIDATE_IP ) ) {
				return new WP_Error( 'qbls_ip', 'Ranges and networks can only be blocked permanently (they go on the blocklist).' );
			}
			QBLS_Limiter::lock( QBLS_IP::normalize( $ip ), $hours * 60, $note ? $note : 'Locked by ' . wp_get_current_user()->user_login );
			$message = $ip . ' is locked out for ' . $hours . ' ' . ( 1 === $hours ? 'hour' : 'hours' ) . '.';
		} else {
			$added = QBLS_IP::add_rule( 'ip_deny', $ip, $note ? $note : 'Added ' . wp_date( 'Y-m-d' ) );
			if ( is_wp_error( $added ) ) {
				return $added;
			}
			$message = $ip . ' is on the blocklist.';
		}
		return array(
			'message'  => $message,
			'status'   => self::status(),
			'settings' => QBLS_Settings::for_js(),
		);
	}

	public static function do_ip_add() {
		$list = 'deny' === self::param( 'list' ) ? 'ip_deny' : 'ip_allow';
		$ip   = self::ip_param();
		if ( 'ip_deny' === $list && QBLS_IP::matches( QBLS_IP::get(), $ip ) ) {
			return new WP_Error( 'qbls_self', 'That would block your own address.' );
		}
		$added = QBLS_IP::add_rule( $list, $ip, sanitize_text_field( (string) self::param( 'note' ) ) );
		if ( is_wp_error( $added ) ) {
			return $added;
		}
		if ( 'ip_allow' === $list && filter_var( $ip, FILTER_VALIDATE_IP ) ) {
			QBLS_Limiter::unlock( QBLS_IP::normalize( $ip ) );
		}
		return array(
			'message'  => $ip . ( 'ip_allow' === $list ? ' is on the allowlist.' : ' is on the blocklist.' ),
			'settings' => QBLS_Settings::for_js(),
		);
	}

	public static function do_ip_info() {
		return array(
			'current'    => QBLS_IP::get(),
			'candidates' => QBLS_IP::candidates(),
			'suggested'  => QBLS_IP::suggested_source(),
			'country'    => QBLS_IP::country(),
		);
	}

	public static function do_settings_export() {
		return array(
			'file' => 'knockgate-settings-' . gmdate( 'Y-m-d' ) . '.json',
			'data' => array(
				'plugin'   => 'knockgate',
				'version'  => QBLS_VERSION,
				'exported' => gmdate( 'c' ),
				'settings' => QBLS_Settings::export(),
			),
		);
	}

	public static function do_settings_import() {
		$data = self::settings_param( 'json' );
		if ( null === $data || ! in_array( $data['plugin'] ?? '', array( 'knockgate', 'better-login-security' ), true ) || ! is_array( $data['settings'] ?? null ) ) {
			return new WP_Error( 'qbls_import', 'That file is not a Knockgate settings export.' );
		}
		$settings = QBLS_Settings::clean_input( $data['settings'] );
		foreach ( QBLS_Settings::schema() as $key => $field ) {
			if ( in_array( $field['type'], array( 'secret', 'secret_text' ), true ) ) {
				unset( $settings[ $key ] );
			}
		}
		$me = QBLS_IP::get();
		QBLS_Settings::update( $settings );
		if ( QBLS_IP::is_denied( $me ) && ! QBLS_IP::is_allowed( $me ) ) {
			QBLS_IP::add_rule( 'ip_allow', $me, 'Your address, added during import' );
		}
		return array( 'message' => 'Imported ' . count( $settings ) . ' settings. Reloading.' );
	}

	public static function do_settings_reset() {
		QBLS_Settings::reset( true );
		return array( 'message' => 'Settings are back to their defaults. Reloading.' );
	}
}
