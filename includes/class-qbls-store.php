<?php
/**
 * Database tables, activation and deactivation.
 *
 * Tables live under the base prefix, so on multisite one set is shared by the whole network
 * (rows carry a blog_id where it matters).
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class QBLS_Store {

	const DB_VERSION = '1';

	public static function table( $name ) {
		global $wpdb;
		return $wpdb->base_prefix . 'qbls_' . $name;
	}

	public static function install() {
		global $wpdb;
		require_once ABSPATH . 'wp-admin/includes/upgrade.php';
		$charset = $wpdb->get_charset_collate();
		$log     = self::table( 'log' );
		$ips     = self::table( 'ips' );

		dbDelta(
			"CREATE TABLE {$log} (
				id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
				time int(10) unsigned NOT NULL DEFAULT 0,
				blog_id bigint(20) unsigned NOT NULL DEFAULT 0,
				user_id bigint(20) unsigned NOT NULL DEFAULT 0,
				username varchar(191) NOT NULL DEFAULT '',
				ip varchar(45) NOT NULL DEFAULT '',
				country char(2) NOT NULL DEFAULT '',
				event varchar(32) NOT NULL DEFAULT '',
				method varchar(32) NOT NULL DEFAULT '',
				detail varchar(255) NOT NULL DEFAULT '',
				agent varchar(255) NOT NULL DEFAULT '',
				PRIMARY KEY  (id),
				KEY time (time),
				KEY ip_time (ip,time),
				KEY user_time (user_id,time),
				KEY event_time (event,time)
			) {$charset};"
		);
		dbDelta(
			"CREATE TABLE {$ips} (
				ip varchar(45) NOT NULL,
				failures int(10) unsigned NOT NULL DEFAULT 0,
				window_start int(10) unsigned NOT NULL DEFAULT 0,
				locked_until int(10) unsigned NOT NULL DEFAULT 0,
				lockouts int(10) unsigned NOT NULL DEFAULT 0,
				lockout_start int(10) unsigned NOT NULL DEFAULT 0,
				last_user varchar(191) NOT NULL DEFAULT '',
				last_seen int(10) unsigned NOT NULL DEFAULT 0,
				reason varchar(64) NOT NULL DEFAULT '',
				PRIMARY KEY  (ip),
				KEY locked_until (locked_until),
				KEY last_seen (last_seen)
			) {$charset};"
		);
		update_site_option( 'qbls_db_version', self::DB_VERSION );
	}

	public static function maybe_upgrade() {
		if ( get_site_option( 'qbls_db_version' ) !== self::DB_VERSION ) {
			self::install();
		}
	}

	public static function activate() {
		self::install();
	}

	/** Clear every scheduled qbls_* event (on every site of a network when network-deactivated). */
	public static function deactivate( $network_wide = false ) {
		if ( is_multisite() && $network_wide ) {
			foreach ( get_sites( array( 'fields' => 'ids', 'number' => 0 ) ) as $site_id ) {
				switch_to_blog( $site_id );
				self::clear_cron();
				restore_current_blog();
			}
			return;
		}
		self::clear_cron();
	}

	private static function clear_cron() {
		$crons = _get_cron_array();
		if ( ! is_array( $crons ) ) {
			return;
		}
		foreach ( $crons as $hooks ) {
			foreach ( array_keys( (array) $hooks ) as $hook ) {
				if ( 0 === strpos( $hook, 'qbls_' ) ) {
					wp_unschedule_hook( $hook );
				}
			}
		}
	}
}
