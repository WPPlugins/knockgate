<?php
/**
 * Removes the plugin's data, only when Tools > "Delete all data when the plugin is deleted" is on.
 *
 * @package Better_Login_Security
 */

if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}

$qbls_main = is_multisite() ? get_site_option( 'qbls_settings' ) : false;
$qbls_site = get_option( 'qbls_settings' );
$qbls_wipe = ( is_array( $qbls_main ) && ! empty( $qbls_main['delete_data'] ) ) || ( is_array( $qbls_site ) && ! empty( $qbls_site['delete_data'] ) );
if ( ! $qbls_wipe ) {
	return;
}

global $wpdb;

/**
 * Deletes this plugin's options and transients from the current site.
 */
function qbls_uninstall_site() {
	global $wpdb;
	// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Removing the plugin's own rows on uninstall.
	$wpdb->query(
		$wpdb->prepare(
			"DELETE FROM {$wpdb->options} WHERE option_name LIKE %s OR option_name LIKE %s OR option_name LIKE %s",
			$wpdb->esc_like( 'qbls_' ) . '%',
			$wpdb->esc_like( '_transient_qbls_' ) . '%',
			$wpdb->esc_like( '_transient_timeout_qbls_' ) . '%'
		)
	);
	$qbls_crons = _get_cron_array();
	if ( is_array( $qbls_crons ) ) {
		foreach ( $qbls_crons as $qbls_hooks ) {
			foreach ( array_keys( (array) $qbls_hooks ) as $qbls_hook ) {
				if ( 0 === strpos( $qbls_hook, 'qbls_' ) ) {
					wp_unschedule_hook( $qbls_hook );
				}
			}
		}
	}
	$qbls_uploads = wp_upload_dir( null, false );
	$qbls_folder  = trailingslashit( $qbls_uploads['basedir'] ) . 'knockgate';
	if ( is_dir( $qbls_folder ) ) {
		require_once ABSPATH . 'wp-admin/includes/class-wp-filesystem-base.php';
		require_once ABSPATH . 'wp-admin/includes/class-wp-filesystem-direct.php';
		$qbls_fs = new WP_Filesystem_Direct( null );
		$qbls_fs->rmdir( $qbls_folder, true );
	}
	wp_cache_flush();
}

if ( is_multisite() ) {
	$qbls_sites = get_sites(
		array(
			'fields' => 'ids',
			'number' => 0,
		)
	);
	foreach ( $qbls_sites as $qbls_blog ) {
		switch_to_blog( (int) $qbls_blog );
		qbls_uninstall_site();
		restore_current_blog();
	}
	// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Removing the plugin's own network rows on uninstall.
	$wpdb->query(
		$wpdb->prepare(
			"DELETE FROM {$wpdb->sitemeta} WHERE meta_key LIKE %s OR meta_key LIKE %s OR meta_key LIKE %s",
			$wpdb->esc_like( 'qbls_' ) . '%',
			$wpdb->esc_like( '_site_transient_qbls_' ) . '%',
			$wpdb->esc_like( '_site_transient_timeout_qbls_' ) . '%'
		)
	);
} else {
	qbls_uninstall_site();
}

// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Removing the plugin's own user meta on uninstall.
$wpdb->query( $wpdb->prepare( "DELETE FROM {$wpdb->usermeta} WHERE meta_key LIKE %s", $wpdb->esc_like( 'qbls_' ) . '%' ) );

// phpcs:disable WordPress.DB.DirectDatabaseQuery.SchemaChange, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Dropping the plugin's own tables on uninstall.
$wpdb->query( "DROP TABLE IF EXISTS {$wpdb->base_prefix}qbls_log" );
$wpdb->query( "DROP TABLE IF EXISTS {$wpdb->base_prefix}qbls_ips" );
$wpdb->query( "DROP TABLE IF EXISTS {$wpdb->base_prefix}qbls_access" );
// phpcs:enable
