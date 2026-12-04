<?php
/**
 * Custom login address: the sign-in page moves from wp-login.php to an address the site owner picks.
 * wp-login.php and wp-admin then show visitors a "not found" page (or the home page), so bots that look for
 * the usual address find nothing. Links WordPress makes to wp-login.php point to the new address.
 *
 * Forgot the address? define( 'QBLS_DISABLE', true ); in wp-config.php switches every protection off.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class QBLS_Login_URL {

	/** Addresses that can't be used: WordPress paths and the shortcuts WordPress already sends to the login page. */
	const RESERVED = array( 'wp-admin', 'wp-login', 'wp-login-php', 'login', 'admin', 'dashboard', 'wp-content', 'wp-includes', 'wp-json', 'wp-signup', 'wp-activate', 'wp-cron', 'xmlrpc', 'feed', 'comments', 'search', 'page', 'embed', 'trackback', 'sitemap', 'robots' );

	/** @var string '' (normal request), 'serve' (the new address) or 'hide' (wp-login.php asked for directly). */
	private static $mode = '';

	public static function schema() {
		return array(
			'login_slug'   => array(
				'type'     => 'string',
				'default'  => '',
				'sanitize' => array( __CLASS__, 'clean' ),
			),
			'login_hidden' => array( 'type' => 'enum', 'default' => '404', 'options' => array( '404', 'home' ) ),
		);
	}

	/** The new address, or '' when the normal wp-login.php is in use. */
	public static function slug() {
		return self::clean( (string) QBLS_Settings::get( 'login_slug' ) );
	}

	/** Lower case letters, digits, dashes and underscores; '' when the result can't be used. */
	public static function clean( $value ) {
		$slug = strtolower( trim( (string) $value, " \t\n\r\0\x0B/" ) );
		$slug = preg_replace( '/[^a-z0-9_-]+/', '-', $slug );
		$slug = trim( (string) $slug, '-_' );
		if ( strlen( $slug ) < 3 || strlen( $slug ) > 60 || in_array( $slug, self::RESERVED, true ) ) {
			return '';
		}
		return $slug;
	}

	/** Why a requested address can't be used, or '' when it can (or when the field is empty). */
	public static function problem( $value ) {
		$value = trim( (string) $value, " \t\n\r\0\x0B/" );
		if ( '' === $value ) {
			return '';
		}
		$slug = self::clean( $value );
		if ( '' === $slug ) {
			return 'The login address "' . $value . '" can\'t be used: pick 3 to 60 letters, numbers or dashes that are not a WordPress address such as login or admin.';
		}
		$page = get_page_by_path( $slug );
		if ( $page instanceof WP_Post && 'trash' !== $page->post_status ) {
			return 'The login address "' . $slug . '" is already a page on this site. Pick another one.';
		}
		return '';
	}

	/** Full address of the sign-in page. */
	public static function url( $scheme = null ) {
		$slug = self::slug();
		if ( '' === $slug ) {
			return site_url( '', $scheme ? $scheme : 'login' ) . '/wp-login.php';
		}
		if ( get_option( 'permalink_structure' ) ) {
			return user_trailingslashit( home_url( '/', $scheme ) . $slug );
		}
		return home_url( '/', $scheme ) . '?' . $slug;
	}

	public static function init() {
		add_action( 'qbls_settings_updated', array( __CLASS__, 'settings_updated' ), 10, 2 );

		if ( '' === self::slug() || ( defined( 'WP_CLI' ) && WP_CLI ) ) {
			return;
		}

		self::detect();

		add_filter( 'site_url', array( __CLASS__, 'filter_url' ), 100, 3 );
		add_filter( 'network_site_url', array( __CLASS__, 'filter_url' ), 100, 3 );
		add_filter( 'wp_redirect', array( __CLASS__, 'filter_url' ), 100, 1 );
		add_filter( 'site_option_welcome_email', array( __CLASS__, 'filter_text' ) );
		add_action( 'wp_loaded', array( __CLASS__, 'route' ), 1 );
		add_action( 'template_redirect', array( __CLASS__, 'no_login_shortcuts' ), 0 );
	}

	/** Works out what this request is, early, so the other modules see wp-login.php as the current page. */
	private static function detect() {
		$uri  = isset( $_SERVER['REQUEST_URI'] ) ? esc_url_raw( wp_unslash( $_SERVER['REQUEST_URI'] ) ) : '';
		$path = untrailingslashit( rawurldecode( (string) wp_parse_url( $uri, PHP_URL_PATH ) ) );
		$home = untrailingslashit( (string) wp_parse_url( home_url(), PHP_URL_PATH ) );
		$slug = self::slug();

		$pretty = get_option( 'permalink_structure' ) && strtolower( $path ) === strtolower( $home . '/' . $slug );
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- routing on a public query var.
		$plain = ! get_option( 'permalink_structure' ) && $path === $home && isset( $_GET[ $slug ] );

		if ( $pretty || $plain ) {
			self::$mode             = 'serve';
			$GLOBALS['pagenow']     = 'wp-login.php';
			$_SERVER['SCRIPT_NAME'] = $slug;
			return;
		}

		$script = strtolower( basename( $path ) );
		if ( in_array( $script, array( 'wp-signup.php', 'wp-activate.php' ), true ) && ( ! is_multisite() || 'none' === get_site_option( 'registration' ) ) ) {
			self::$mode         = 'hide';
			$GLOBALS['pagenow'] = 'index.php';
			return;
		}

		if ( 'wp-login.php' === ( $GLOBALS['pagenow'] ?? '' ) || false !== stripos( $path, '/wp-login.php' ) ) {
			// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only check of the core action name.
			$action = isset( $_REQUEST['action'] ) ? sanitize_key( wp_unslash( $_REQUEST['action'] ) ) : '';
			if ( 'postpass' !== $action ) {
				self::$mode         = 'logout' === $action ? 'logout' : 'hide';
				$GLOBALS['pagenow'] = 'index.php';
			}
		}
	}

	public static function route() {
		if ( 'serve' === self::$mode ) {
			self::serve();
		}
		if ( 'logout' === self::$mode ) {
			if ( is_user_logged_in() ) {
				$GLOBALS['pagenow'] = 'wp-login.php';
				return;
			}
			self::$mode = 'hide';
		}
		if ( 'hide' === self::$mode ) {
			self::refuse();
		}
		if ( is_admin() && ! is_user_logged_in() && ! wp_doing_ajax() && ! wp_doing_cron() && 'admin-post.php' !== ( $GLOBALS['pagenow'] ?? '' ) ) {
			self::refuse();
		}
	}

	/** Runs wp-login.php at the new address. */
	private static function serve() {
		global $error, $interim_login, $action, $user_login;
		$action = isset( $_REQUEST['action'] ) ? sanitize_key( wp_unslash( $_REQUEST['action'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended, WordPress.WP.GlobalVariablesOverride.Prohibited -- wp-login.php reads it.
		if ( is_user_logged_in() && '' === $action && empty( $_REQUEST['interim-login'] ) && empty( $_REQUEST['reauth'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			wp_safe_redirect( admin_url() );
			exit;
		}
		require_once ABSPATH . 'wp-login.php';
		exit;
	}

	/** wp-login.php or wp-admin asked for by someone who doesn't know the new address. */
	private static function refuse() {
		if ( 'home' === QBLS_Settings::get( 'login_hidden' ) ) {
			wp_safe_redirect( home_url( '/' ) );
			exit;
		}
		if ( is_admin() ) {
			remove_filter( 'wp_redirect', array( __CLASS__, 'filter_url' ), 100 );
			wp_safe_redirect( site_url() . '/wp-login.php' );
			exit;
		}
		self::not_found();
	}

	/** The theme's own "page not found" page, with status 404. */
	private static function not_found() {
		global $wp_query;
		$GLOBALS['pagenow'] = 'index.php';
		add_filter( 'wp_using_themes', '__return_true' );
		wp();
		$wp_query->set_404();
		status_header( 404 );
		nocache_headers();
		$template = get_404_template();
		if ( ! $template ) {
			$template = get_index_template();
		}
		// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- core filter, applied as wp-includes/template-loader.php does.
		$template = (string) apply_filters( 'template_include', $template );
		if ( '' !== $template && is_file( $template ) ) {
			include $template;
		}
		exit;
	}

	/** WordPress sends /login, /admin and /dashboard to the login page; for visitors that would give the new address away. */
	public static function no_login_shortcuts() {
		if ( ! is_user_logged_in() ) {
			remove_action( 'template_redirect', 'wp_redirect_admin_locations', 1000 );
		}
	}

	/** wp-login.php links become links to the new address. */
	public static function filter_url( $url, $path = '', $scheme = null ) {
		if ( ! is_string( $url ) || false === strpos( $url, 'wp-login.php' ) || false !== strpos( $url, 'action=postpass' ) ) {
			return $url;
		}
		if ( is_ssl() ) {
			$scheme = 'https';
		}
		$parts = explode( '?', $url, 2 );
		$base  = self::url( in_array( $scheme, array( 'http', 'https' ), true ) ? $scheme : null );
		if ( empty( $parts[1] ) ) {
			return $base;
		}
		parse_str( $parts[1], $args );
		if ( isset( $args['login'] ) ) {
			$args['login'] = rawurlencode( $args['login'] );
		}
		return add_query_arg( $args, $base );
	}

	public static function filter_text( $text ) {
		return is_string( $text ) ? str_replace( 'wp-login.php', trailingslashit( self::slug() ), $text ) : $text;
	}

	/** A changed address is emailed to the site's admin address, so it is never lost. */
	public static function settings_updated( $new, $old ) {
		if ( ! isset( $new['login_slug'] ) ) {
			return;
		}
		$before = self::clean( (string) ( $old['login_slug'] ?? '' ) );
		$after  = self::clean( (string) $new['login_slug'] );
		if ( $before === $after ) {
			return;
		}
		$site = wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES );
		if ( '' === $after ) {
			$url  = site_url() . '/wp-login.php';
			$body = "The custom login address of {$site} was turned off. Sign in at the normal address:\n\n{$url}\n";
		} else {
			$url  = get_option( 'permalink_structure' ) ? user_trailingslashit( home_url( '/' ) . $after ) : home_url( '/' ) . '?' . $after;
			$body = "The sign-in page of {$site} moved to a new address:\n\n{$url}\n\nBookmark it. wp-login.php and wp-admin no longer show the sign-in page to visitors.\n\nIf you ever lose it, add this line to wp-config.php to switch Knockgate off, then sign in at wp-login.php:\ndefine( 'QBLS_DISABLE', true );\n";
		}
		wp_mail( get_option( 'admin_email' ), '[' . $site . '] New login address', $body );
	}

	public static function admin_data() {
		return array(
			'base'     => get_option( 'permalink_structure' ) ? home_url( '/' ) : home_url( '/' ) . '?',
			'trailing' => get_option( 'permalink_structure' ) && '/' === substr( (string) get_option( 'permalink_structure' ), -1 ) ? '/' : '',
			'standard' => site_url() . '/wp-login.php',
		);
	}
}
