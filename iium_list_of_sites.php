<?php
/**
 * Plugin Name:       List of Sites
 * Plugin URI:        https://github.com/adisnabawi/list-of-sites
 * Description:       Show a polished, customisable directory of sites (a multisite network, a division list or any WordPress site) anywhere with a shortcode.
 * Version:           0.3.0
 * Requires at least: 6.5
 * Tested up to:      7.1
 * Requires PHP:      7.4
 * Author:            Adis Nabawi, Azizan
 * Author URI:        https://www.linkedin.com/in/adisazizan/
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       list_of_sites_adis
 */

defined( 'ABSPATH' ) || exit;

define( 'IIUM_LOS_VERSION', '0.3.0' );
define( 'IIUM_LOS_FILE', __FILE__ );
define( 'IIUM_LOS_CACHE_TTL', 15 * MINUTE_IN_SECONDS );

require_once __DIR__ . '/includes/settings.php';
require_once __DIR__ . '/includes/render.php';
if ( is_admin() ) {
	require_once __DIR__ . '/includes/admin.php';
}

/**
 * Table that stores the API URLs.
 */
function iium_los_table_name() {
	global $wpdb;
	return $wpdb->prefix . 'iium_site_list_url';
}

/**
 * Create / upgrade the table. Runs on activation and after an update.
 */
function iium_los_activate() {
	global $wpdb;
	$table_name      = iium_los_table_name();
	$charset_collate = $wpdb->get_charset_collate();

	$sql = "CREATE TABLE $table_name (
	id mediumint(9) NOT NULL AUTO_INCREMENT,
	time datetime DEFAULT '1970-01-01 00:00:00' NOT NULL,
	url varchar(255) DEFAULT '' NOT NULL,
	PRIMARY KEY  (id)
	) $charset_collate;";

	require_once ABSPATH . 'wp-admin/includes/upgrade.php';
	dbDelta( $sql );
	update_option( 'iium_los_db_version', IIUM_LOS_VERSION, false );
}
register_activation_hook( __FILE__, 'iium_los_activate' );

/**
 * Upgrade path for sites that had an older version active.
 */
function iium_los_maybe_upgrade() {
	if ( get_option( 'iium_los_db_version' ) !== IIUM_LOS_VERSION ) {
		iium_los_activate();
	}
}
add_action( 'admin_init', 'iium_los_maybe_upgrade' );

/**
 * Front end: register only. The assets load when the shortcode is used.
 */
function iium_los_register_assets() {
	$url = plugin_dir_url( IIUM_LOS_FILE );
	wp_register_style( 'iium-list-of-sites', $url . 'css/iiumlistsite.css', array(), IIUM_LOS_VERSION );
	wp_register_script(
		'iium-list-of-sites',
		$url . 'js/front.js',
		array(),
		IIUM_LOS_VERSION,
		array(
			'in_footer' => true,
			'strategy'  => 'defer',
		)
	);
}
add_action( 'wp_enqueue_scripts', 'iium_los_register_assets' );
