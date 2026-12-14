<?php
/**
 * Runs when the plugin is deleted from Plugins > Installed Plugins.
 * Removes the plugin table, its option and cached responses.
 */

defined( 'WP_UNINSTALL_PLUGIN' ) || exit;

global $wpdb;

$iium_los_table = $wpdb->prefix . 'iium_site_list_url';

// Clear cached remote responses.
$iium_los_urls = $wpdb->get_col( "SELECT url FROM {$iium_los_table}" ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
foreach ( (array) $iium_los_urls as $iium_los_url ) {
	delete_transient( 'iium_los_' . md5( $iium_los_url ) );
}

$wpdb->query( "DROP TABLE IF EXISTS {$iium_los_table}" ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
delete_option( 'iium_los_db_version' );
delete_option( 'iium_los_settings' );
delete_option( 'iium_los_images' );
delete_option( 'iium_los_details' );
