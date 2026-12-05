<?php
/**
 * Plugin Name:       List of Sites
 * Plugin URI:        https://github.com/adisnabawi/list-of-sites
 * Description:       Display a list of sites (e.g. from a WordPress multisite network) anywhere using a shortcode.
 * Version:           0.2.1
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

define( 'IIUM_LOS_VERSION', '0.2.1' );
define( 'IIUM_LOS_CACHE_TTL', 15 * MINUTE_IN_SECONDS );

/**
 * Table that stores the API URLs.
 */
function iium_los_table_name() {
	global $wpdb;
	return $wpdb->prefix . 'iium_site_list_url';
}

/**
 * Create / upgrade the table. Runs on activation only (not on every page load).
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
 * Upgrade path for sites that had the plugin active before 0.2.0
 * (the table used to be created from the admin page).
 */
function iium_los_maybe_upgrade() {
	if ( get_option( 'iium_los_db_version' ) !== IIUM_LOS_VERSION ) {
		iium_los_activate();
	}
}
add_action( 'admin_init', 'iium_los_maybe_upgrade' );

/**
 * Fetch and decode the remote site list, cached in a transient.
 *
 * @param string $url Remote JSON endpoint.
 * @return array
 */
function iium_los_fetch_sites( $url ) {
	$cache_key = 'iium_los_' . md5( $url );
	$cached    = get_transient( $cache_key );
	if ( false !== $cached ) {
		return $cached;
	}

	// wp_safe_remote_get() refuses local/private network addresses (SSRF protection).
	$response = wp_safe_remote_get(
		$url,
		array(
			'timeout'     => 10,
			'redirection' => 3,
		)
	);

	if ( is_wp_error( $response ) || 200 !== (int) wp_remote_retrieve_response_code( $response ) ) {
		return array();
	}

	$result = json_decode( wp_remote_retrieve_body( $response ) );
	$result = is_array( $result ) ? $result : array();

	set_transient( $cache_key, $result, IIUM_LOS_CACHE_TTL );
	return $result;
}

/**
 * Shortcode: [iium_list_of_sites id="1"]
 *
 * @param array $atts Shortcode attributes.
 * @return string
 */
function iium_list_sites_plugin( $atts ) {
	global $wpdb;

	$a = shortcode_atts( array( 'id' => 1 ), $atts, 'iium_list_of_sites' );

	$table_name = iium_los_table_name();
	// Table name is internal (prefix + constant), the id is prepared.
	$url = $wpdb->get_var( $wpdb->prepare( "SELECT url FROM {$table_name} WHERE id = %d", absint( $a['id'] ) ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared

	if ( empty( $url ) ) {
		return '';
	}

	wp_enqueue_style( 'iium-list-of-sites' );

	$sites = iium_los_fetch_sites( $url );

	$content = '<div class="row iium-list-of-sites">';
	foreach ( $sites as $key => $site ) {
		// Index 0 is the main/network site and is intentionally skipped.
		if ( 0 === $key || ! is_object( $site ) || empty( $site->url ) ) {
			continue;
		}

		$name         = isset( $site->name ) ? $site->name : '';
		$description  = isset( $site->description ) ? $site->description : '';
		$last_updated = isset( $site->last_updated ) ? $site->last_updated : '';

		// Everything coming from the remote endpoint is untrusted: escape all of it.
		$content .= '<div class="col-md-4">';
		$content .= '<div class="card iiumcard">';
		$content .= '<div class="card-body">';
		$content .= '<h5>' . esc_html( $name ) . '</h5>';
		$content .= '<p>' . esc_html( $description ) . '</p>';
		$content .= '<a href="' . esc_url( $site->url ) . '" class="btn btn-success iiumcolor">' . esc_html__( 'Go to Site', 'list_of_sites_adis' ) . '</a>';
		if ( $last_updated ) {
			$content .= '<br><br><p class="text-right"><small>' . esc_html__( 'Last updated:', 'list_of_sites_adis' ) . ' <i>' . esc_html( $last_updated ) . '</i></small></p>';
		}
		$content .= '</div></div></div>';
	}
	$content .= '</div>';

	return $content;
}
add_shortcode( 'iium_list_of_sites', 'iium_list_sites_plugin' );

/**
 * Front-end: register only; the style is enqueued when the shortcode is used.
 */
function iiumlistsites_styles() {
	wp_register_style( 'iium-list-of-sites', plugin_dir_url( __FILE__ ) . 'css/iiumlistsite.css', array(), IIUM_LOS_VERSION );
}
add_action( 'wp_enqueue_scripts', 'iiumlistsites_styles' );

/**
 * Admin: load assets only on this plugin's page.
 *
 * @param string $hook Current admin page hook.
 */
function iiumlistsites_styles_script( $hook ) {
	if ( 'toplevel_page_iium-list-of-sites' !== $hook ) {
		return;
	}
	wp_enqueue_style( 'iium-list-of-sites-admin', plugin_dir_url( __FILE__ ) . 'css/iiumlistsite.css', array(), IIUM_LOS_VERSION );
	wp_enqueue_script(
		'iium-list-of-sites-admin',
		plugin_dir_url( __FILE__ ) . 'js/iiumlistsite.js',
		array(),
		IIUM_LOS_VERSION,
		array(
			'in_footer' => true,
			'strategy'  => 'defer',
		)
	);
}
add_action( 'admin_enqueue_scripts', 'iiumlistsites_styles_script' );

/**
 * Admin menu.
 */
function iium_list_of_sites_menu() {
	add_menu_page(
		__( 'List of Sites', 'list_of_sites_adis' ),
		__( 'List Sites', 'list_of_sites_adis' ),
		'manage_options',
		'iium-list-of-sites',
		'iium_list_of_sites_main',
		'dashicons-list-view'
	);
}
add_action( 'admin_menu', 'iium_list_of_sites_menu' );

/**
 * Redirect back to the admin page with a status flag.
 *
 * @param string $status Status key.
 */
function iium_los_redirect( $status ) {
	wp_safe_redirect(
		add_query_arg(
			array(
				'page'            => 'iium-list-of-sites',
				'iium_los_notice' => $status,
			),
			admin_url( 'admin.php' )
		)
	);
	exit;
}

/**
 * Handle "add URL" (admin-post.php, nonce + capability checked).
 */
function iium_los_handle_add() {
	if ( ! current_user_can( 'manage_options' ) ) {
		wp_die( esc_html__( 'You are not allowed to do this.', 'list_of_sites_adis' ), 403 );
	}
	check_admin_referer( 'iium_los_add' );

	$raw = isset( $_POST['apiUrl'] ) && is_string( $_POST['apiUrl'] ) ? wp_unslash( $_POST['apiUrl'] ) : '';
	$url = '' !== $raw ? esc_url_raw( trim( $raw ), array( 'http', 'https' ) ) : '';

	if ( empty( $url ) || ! wp_http_validate_url( $url ) ) {
		iium_los_redirect( 'invalid' );
	}

	global $wpdb;
	$inserted = $wpdb->insert(
		iium_los_table_name(),
		array(
			'url'  => $url,
			'time' => current_time( 'mysql' ),
		),
		array( '%s', '%s' )
	);

	iium_los_redirect( $inserted ? 'added' : 'error' );
}
add_action( 'admin_post_iium_los_add', 'iium_los_handle_add' );

/**
 * Handle "delete URL" (admin-post.php, nonce + capability checked).
 */
function iium_los_handle_delete() {
	if ( ! current_user_can( 'manage_options' ) ) {
		wp_die( esc_html__( 'You are not allowed to do this.', 'list_of_sites_adis' ), 403 );
	}

	$id = isset( $_POST['deleteAPI'] ) && is_scalar( $_POST['deleteAPI'] ) ? absint( $_POST['deleteAPI'] ) : 0;
	check_admin_referer( 'iium_los_delete_' . $id );

	global $wpdb;
	$table_name = iium_los_table_name();
	$url        = $wpdb->get_var( $wpdb->prepare( "SELECT url FROM {$table_name} WHERE id = %d", $id ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
	$deleted    = $wpdb->delete( $table_name, array( 'id' => $id ), array( '%d' ) );

	if ( $url ) {
		delete_transient( 'iium_los_' . md5( $url ) );
	}

	iium_los_redirect( $deleted ? 'deleted' : 'error' );
}
add_action( 'admin_post_iium_los_delete', 'iium_los_handle_delete' );

/**
 * Admin page.
 */
function iium_list_of_sites_main() {
	if ( ! current_user_can( 'manage_options' ) ) {
		return;
	}

	global $wpdb;
	$table_name = iium_los_table_name();
	$all        = $wpdb->get_results( "SELECT id, url FROM {$table_name} ORDER BY id ASC" ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared

	$notices = array(
		'added'   => array( 'success', __( 'Shortcode added successfully.', 'list_of_sites_adis' ) ),
		'deleted' => array( 'success', __( 'Shortcode deleted.', 'list_of_sites_adis' ) ),
		'invalid' => array( 'error', __( 'Please enter a valid http(s) URL.', 'list_of_sites_adis' ) ),
		'error'   => array( 'error', __( 'Database operation failed.', 'list_of_sites_adis' ) ),
	);
	$notice  = isset( $_GET['iium_los_notice'] ) ? sanitize_key( wp_unslash( $_GET['iium_los_notice'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
	$action  = admin_url( 'admin-post.php' );
	?>
	<div class="wrap">
		<h1><?php esc_html_e( 'Listing of sites in page', 'list_of_sites_adis' ); ?></h1>

		<?php if ( isset( $notices[ $notice ] ) ) : ?>
			<div class="notice notice-<?php echo esc_attr( $notices[ $notice ][0] ); ?> is-dismissible"><p><?php echo esc_html( $notices[ $notice ][1] ); ?></p></div>
		<?php endif; ?>

		<table class="iiumlistingform">
			<tr>
				<th><?php esc_html_e( 'URL', 'list_of_sites_adis' ); ?></th>
				<th><?php esc_html_e( 'Short Code', 'list_of_sites_adis' ); ?></th>
				<th><?php esc_html_e( 'Action', 'list_of_sites_adis' ); ?></th>
			</tr>
			<?php foreach ( (array) $all as $li ) : ?>
				<?php $id = (int) $li->id; ?>
				<tr>
					<td><input type="text" value="<?php echo esc_attr( $li->url ); ?>" disabled></td>
					<td><input type="text" value="<?php echo esc_attr( '[iium_list_of_sites id=' . $id . ']' ); ?>" id="clipiium-<?php echo esc_attr( $id ); ?>" readonly></td>
					<td class="center">
						<button type="button" class="clipiiumbtn" data-copy-target="clipiium-<?php echo esc_attr( $id ); ?>"><?php esc_html_e( 'Copy Short Code', 'list_of_sites_adis' ); ?></button>
						<form action="<?php echo esc_url( $action ); ?>" method="post" class="iium-los-delete-form">
							<input type="hidden" name="action" value="iium_los_delete">
							<input type="hidden" name="deleteAPI" value="<?php echo esc_attr( $id ); ?>">
							<?php wp_nonce_field( 'iium_los_delete_' . $id ); ?>
							<input type="submit" class="deleteiiumlist" value="<?php esc_attr_e( 'Delete', 'list_of_sites_adis' ); ?>">
						</form>
					</td>
				</tr>
			<?php endforeach; ?>
		</table>

		<form action="<?php echo esc_url( $action ); ?>" method="post">
			<p><label for="iium-los-api-url"><?php esc_html_e( 'Please enter API URL:', 'list_of_sites_adis' ); ?></label></p>
			<input type="hidden" name="action" value="iium_los_add">
			<?php wp_nonce_field( 'iium_los_add' ); ?>
			<input type="url" id="iium-los-api-url" class="regular-text" placeholder="https://example.com/wp-json/iium-wp-theme/v1/sites/" name="apiUrl" required>
			<input type="submit" class="button button-primary" value="<?php esc_attr_e( 'Save', 'list_of_sites_adis' ); ?>">
		</form>
	</div>
	<?php
}
