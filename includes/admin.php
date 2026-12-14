<?php
/**
 * Admin screens and form handlers.
 *
 * Every state-changing request goes through admin-post.php with a capability
 * check and a nonce. Nothing is written from a GET request.
 *
 * @package List_Of_Sites
 */

defined( 'ABSPATH' ) || exit;

const IIUM_LOS_MAX_SOURCES = 50;

/* -------------------------------------------------------------------------
 * Menu, assets, icon
 * ---------------------------------------------------------------------- */

/**
 * Monochrome menu icon (data URI so it works without an extra request).
 *
 * @return string
 */
function iium_los_menu_icon() {
	$svg = '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 20 20"><g fill="#a7aaad"><rect x="1.5" y="2" width="7.5" height="7.5" rx="2"/><rect x="11" y="2" width="7.5" height="7.5" rx="2"/><rect x="1.5" y="11.5" width="7.5" height="7.5" rx="2"/><rect x="11" y="11.5" width="7.5" height="7.5" rx="2"/></g></svg>';
	return 'data:image/svg+xml;base64,' . base64_encode( $svg ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode
}

/**
 * Colour logo for the page header (bundled file, inlined).
 *
 * @return string
 */
function iium_los_logo_svg() {
	$file = plugin_dir_path( IIUM_LOS_FILE ) . 'assets/icon.svg';
	$svg  = is_readable( $file ) ? file_get_contents( $file ) : ''; // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents
	return $svg ? $svg : '';
}

function iium_list_of_sites_menu() {
	add_menu_page(
		__( 'List of Sites', 'list_of_sites_adis' ),
		__( 'List Sites', 'list_of_sites_adis' ),
		'manage_options',
		'iium-list-of-sites',
		'iium_list_of_sites_main',
		iium_los_menu_icon(),
		58
	);
}
add_action( 'admin_menu', 'iium_list_of_sites_menu' );

/**
 * Load assets only on this plugin's page.
 *
 * @param string $hook Current admin page hook.
 */
function iium_los_admin_assets( $hook ) {
	if ( 'toplevel_page_iium-list-of-sites' !== $hook ) {
		return;
	}
	$url = plugin_dir_url( IIUM_LOS_FILE );

	wp_enqueue_media();
	wp_enqueue_style( 'iium-list-of-sites', $url . 'css/iiumlistsite.css', array(), IIUM_LOS_VERSION );
	wp_enqueue_style( 'iium-list-of-sites-admin', $url . 'css/admin.css', array( 'iium-list-of-sites' ), IIUM_LOS_VERSION );
	wp_enqueue_script( 'iium-list-of-sites-admin', $url . 'js/admin.js', array(), IIUM_LOS_VERSION, true );
	wp_localize_script(
		'iium-list-of-sites-admin',
		'iiumLosAdmin',
		array(
			'copied'       => __( 'Copied!', 'list_of_sites_adis' ),
			'copyFailed'   => __( 'Copy failed', 'list_of_sites_adis' ),
			'confirmDel'   => __( 'Delete this source? Pages using its shortcode will show nothing.', 'list_of_sites_adis' ),
			'defaultBtn'   => __( 'Visit site', 'list_of_sites_adis' ),
			'chooseImage'  => __( 'Choose picture', 'list_of_sites_adis' ),
			'useImage'     => __( 'Use this picture', 'list_of_sites_adis' ),
			'changeImage'  => __( 'Change', 'list_of_sites_adis' ),
			'countFormat'  => __( '%d sites', 'list_of_sites_adis' ),
		)
	);
}
add_action( 'admin_enqueue_scripts', 'iium_los_admin_assets' );

/* -------------------------------------------------------------------------
 * Helpers
 * ---------------------------------------------------------------------- */

/**
 * URL of one of this plugin's admin tabs.
 *
 * @param string $tab   Tab key.
 * @param array  $extra Extra query args.
 * @return string
 */
function iium_los_admin_url( $tab = 'sources', $extra = array() ) {
	return add_query_arg(
		array_merge(
			array(
				'page' => 'iium-list-of-sites',
				'tab'  => $tab,
			),
			$extra
		),
		admin_url( 'admin.php' )
	);
}

/**
 * Redirect back to a tab with a status flag.
 *
 * @param string $status Status key.
 * @param string $tab    Tab key.
 * @param array  $extra  Extra query args.
 */
function iium_los_redirect( $status, $tab = 'sources', $extra = array() ) {
	wp_safe_redirect( iium_los_admin_url( $tab, array_merge( $extra, array( 'iium_los_notice' => $status ) ) ) );
	exit;
}

/**
 * Capability gate for all handlers.
 */
function iium_los_require_admin() {
	if ( ! current_user_can( 'manage_options' ) ) {
		wp_die( esc_html__( 'You are not allowed to do this.', 'list_of_sites_adis' ), 403 );
	}
}

/**
 * One source row by ID, or null.
 *
 * @param int $id Source ID.
 * @return object|null
 */
function iium_los_get_source( $id ) {
	global $wpdb;
	$table = iium_los_table_name();
	return $wpdb->get_row( $wpdb->prepare( "SELECT id, url FROM {$table} WHERE id = %d", absint( $id ) ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
}

/**
 * All sources.
 *
 * @return object[]
 */
function iium_los_get_sources() {
	global $wpdb;
	$table = iium_los_table_name();
	return (array) $wpdb->get_results( "SELECT id, url FROM {$table} ORDER BY id ASC" ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
}

/* -------------------------------------------------------------------------
 * Handlers (admin-post.php)
 * ---------------------------------------------------------------------- */

function iium_los_handle_add() {
	iium_los_require_admin();
	check_admin_referer( 'iium_los_add' );

	$url = isset( $_POST['apiUrl'] ) && is_string( $_POST['apiUrl'] )
		? esc_url_raw( wp_unslash( $_POST['apiUrl'] ), array( 'http', 'https' ) )
		: '';

	if ( empty( $url ) || strlen( $url ) > 255 || ! wp_http_validate_url( $url ) ) {
		iium_los_redirect( 'invalid' );
	}

	global $wpdb;
	$table = iium_los_table_name();

	if ( count( iium_los_get_sources() ) >= IIUM_LOS_MAX_SOURCES ) {
		iium_los_redirect( 'limit' );
	}
	if ( $wpdb->get_var( $wpdb->prepare( "SELECT id FROM {$table} WHERE url = %s", $url ) ) ) { // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		iium_los_redirect( 'duplicate' );
	}

	$inserted = $wpdb->insert(
		$table,
		array(
			'url'  => $url,
			'time' => current_time( 'mysql' ),
		),
		array( '%s', '%s' )
	);

	iium_los_redirect( $inserted ? 'added' : 'error' );
}
add_action( 'admin_post_iium_los_add', 'iium_los_handle_add' );

function iium_los_handle_delete() {
	iium_los_require_admin();

	$id = isset( $_POST['sourceId'] ) && is_scalar( $_POST['sourceId'] ) ? absint( $_POST['sourceId'] ) : 0;
	check_admin_referer( 'iium_los_delete_' . $id );

	global $wpdb;
	$source  = iium_los_get_source( $id );
	$deleted = $wpdb->delete( iium_los_table_name(), array( 'id' => $id ), array( '%d' ) );

	if ( $source ) {
		delete_transient( 'iium_los_' . md5( $source->url ) );
	}

	iium_los_redirect( $deleted ? 'deleted' : 'error' );
}
add_action( 'admin_post_iium_los_delete', 'iium_los_handle_delete' );

function iium_los_handle_refresh() {
	iium_los_require_admin();

	$id = isset( $_POST['sourceId'] ) && is_scalar( $_POST['sourceId'] ) ? absint( $_POST['sourceId'] ) : 0;
	check_admin_referer( 'iium_los_refresh_' . $id );

	$source = iium_los_get_source( $id );
	if ( $source ) {
		delete_transient( 'iium_los_' . md5( $source->url ) );
	}

	iium_los_redirect( $source ? 'refreshed' : 'error' );
}
add_action( 'admin_post_iium_los_refresh', 'iium_los_handle_refresh' );

function iium_los_handle_save_settings() {
	iium_los_require_admin();
	check_admin_referer( 'iium_los_save_settings' );

	if ( isset( $_POST['iium_los_reset'] ) ) {
		delete_option( 'iium_los_settings' );
		iium_los_redirect( 'reset', 'appearance' );
	}

	$input = isset( $_POST['iium_los'] ) && is_array( $_POST['iium_los'] ) ? wp_unslash( $_POST['iium_los'] ) : array(); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- sanitised field by field below.
	update_option( 'iium_los_settings', iium_los_sanitize_settings( $input, iium_los_defaults() ), false );

	iium_los_redirect( 'saved', 'appearance' );
}
add_action( 'admin_post_iium_los_save_settings', 'iium_los_handle_save_settings' );

function iium_los_handle_save_images() {
	iium_los_require_admin();
	check_admin_referer( 'iium_los_save_images' );

	$posted  = isset( $_POST['images'] ) && is_array( $_POST['images'] ) ? wp_unslash( $_POST['images'] ) : array(); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- keys and values validated below.
	$fields  = isset( $_POST['details'] ) && is_array( $_POST['details'] ) ? wp_unslash( $_POST['details'] ) : array(); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- sanitised by iium_los_sanitize_detail().
	$images  = iium_los_get_images();
	$details = iium_los_get_details();

	foreach ( $posted as $key => $value ) {
		if ( ! is_string( $key ) || ! preg_match( '/^[a-f0-9]{32}$/', $key ) || ! is_scalar( $value ) ) {
			continue;
		}
		$id = absint( $value );
		if ( $id && wp_attachment_is_image( $id ) && current_user_can( 'read_post', $id ) ) {
			$images[ $key ] = $id;
		} else {
			unset( $images[ $key ] );
		}
	}

	foreach ( $fields as $key => $value ) {
		if ( ! is_string( $key ) || ! preg_match( '/^[a-f0-9]{32}$/', $key ) ) {
			continue;
		}
		$clean = iium_los_sanitize_detail( $value );
		if ( empty( $clean ) ) {
			unset( $details[ $key ] );
		} else {
			$details[ $key ] = $clean;
		}
	}

	update_option( 'iium_los_images', $images, false );
	update_option( 'iium_los_details', $details, false );

	$source = isset( $_POST['source'] ) && is_scalar( $_POST['source'] ) ? absint( $_POST['source'] ) : 0;
	iium_los_redirect( 'images_saved', 'images', $source ? array( 'source' => $source ) : array() );
}
add_action( 'admin_post_iium_los_save_images', 'iium_los_handle_save_images' );

/* -------------------------------------------------------------------------
 * Form controls
 * ---------------------------------------------------------------------- */

/**
 * Segmented radio control.
 */
function iium_los_ctl_seg( $name, $options, $value ) {
	echo '<div class="los-seg" role="radiogroup">';
	foreach ( $options as $val => $label ) {
		printf(
			'<label class="los-seg__opt"><input type="radio" name="%1$s" value="%2$s"%3$s><span>%4$s</span></label>',
			esc_attr( $name ),
			esc_attr( $val ),
			checked( (string) $value, (string) $val, false ),
			esc_html( $label )
		);
	}
	echo '</div>';
}

/**
 * On/off switch (the hidden input makes "off" reach the server).
 */
function iium_los_ctl_switch( $name, $value, $label ) {
	printf(
		'<label class="los-switch"><input type="hidden" name="%1$s" value="0"><input type="checkbox" name="%1$s" value="1"%2$s><span class="los-switch__track" aria-hidden="true"></span><span class="los-switch__label">%3$s</span></label>',
		esc_attr( $name ),
		checked( (int) $value, 1, false ),
		esc_html( $label )
	);
}

/**
 * Field wrapper with label and help text.
 */
function iium_los_field_open( $label, $help = '' ) {
	echo '<div class="los-field"><div class="los-field__label">' . esc_html( $label ) . '</div><div class="los-field__ctl">';
	if ( '' !== $help ) {
		echo '<span class="los-field__help" hidden>' . esc_html( $help ) . '</span>';
	}
}

function iium_los_field_close( $help = '' ) {
	echo '</div>';
	if ( '' !== $help ) {
		echo '<p class="los-field__hint">' . esc_html( $help ) . '</p>';
	}
	echo '</div>';
}

/* -------------------------------------------------------------------------
 * Page
 * ---------------------------------------------------------------------- */

function iium_list_of_sites_main() {
	if ( ! current_user_can( 'manage_options' ) ) {
		return;
	}

	$tabs = array(
		'sources'    => array( __( 'Sources', 'list_of_sites_adis' ), 'dashicons-admin-links' ),
		'appearance' => array( __( 'Appearance', 'list_of_sites_adis' ), 'dashicons-admin-customizer' ),
		'images'     => array( __( 'Site details', 'list_of_sites_adis' ), 'dashicons-format-gallery' ),
		'help'       => array( __( 'Help & examples', 'list_of_sites_adis' ), 'dashicons-editor-help' ),
	);
	$tab  = isset( $_GET['tab'] ) ? sanitize_key( wp_unslash( $_GET['tab'] ) ) : 'sources'; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
	$tab  = isset( $tabs[ $tab ] ) ? $tab : 'sources';

	$notices = array(
		'added'        => array( 'success', __( 'Source added. Copy its shortcode into any page.', 'list_of_sites_adis' ) ),
		'deleted'      => array( 'success', __( 'Source deleted.', 'list_of_sites_adis' ) ),
		'refreshed'    => array( 'success', __( 'Cache cleared. The list will be fetched again on the next page view.', 'list_of_sites_adis' ) ),
		'saved'        => array( 'success', __( 'Appearance saved.', 'list_of_sites_adis' ) ),
		'reset'        => array( 'success', __( 'Appearance reset to the defaults.', 'list_of_sites_adis' ) ),
		'images_saved' => array( 'success', __( 'Site details saved.', 'list_of_sites_adis' ) ),
		'invalid'      => array( 'error', __( 'Please enter a valid http(s) URL (255 characters at most).', 'list_of_sites_adis' ) ),
		'duplicate'    => array( 'warning', __( 'That URL is already in the list.', 'list_of_sites_adis' ) ),
		'limit'        => array( 'error', __( 'You reached the maximum number of sources. Delete one first.', 'list_of_sites_adis' ) ),
		'error'        => array( 'error', __( 'The operation failed.', 'list_of_sites_adis' ) ),
	);
	$notice  = isset( $_GET['iium_los_notice'] ) ? sanitize_key( wp_unslash( $_GET['iium_los_notice'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
	?>
	<div class="wrap los-admin">
		<header class="los-hero">
			<span class="los-hero__logo"><?php echo iium_los_logo_svg(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- bundled static file. ?></span>
			<div class="los-hero__text">
				<h1><?php esc_html_e( 'List of Sites', 'list_of_sites_adis' ); ?></h1>
				<p><?php esc_html_e( 'A customisable directory of sites with pictures, search and a live preview.', 'list_of_sites_adis' ); ?></p>
			</div>
			<span class="los-hero__ver">v<?php echo esc_html( IIUM_LOS_VERSION ); ?></span>
		</header>

		<nav class="los-tabs" aria-label="<?php esc_attr_e( 'List of Sites sections', 'list_of_sites_adis' ); ?>">
			<?php foreach ( $tabs as $key => $t ) : ?>
				<a href="<?php echo esc_url( iium_los_admin_url( $key ) ); ?>" class="los-tab<?php echo $key === $tab ? ' is-active' : ''; ?>"<?php echo $key === $tab ? ' aria-current="page"' : ''; ?>>
					<span class="dashicons <?php echo esc_attr( $t[1] ); ?>" aria-hidden="true"></span><?php echo esc_html( $t[0] ); ?>
				</a>
			<?php endforeach; ?>
		</nav>

		<?php if ( isset( $notices[ $notice ] ) ) : ?>
			<div class="notice notice-<?php echo esc_attr( $notices[ $notice ][0] ); ?> inline is-dismissible"><p><?php echo esc_html( $notices[ $notice ][1] ); ?></p></div>
		<?php endif; ?>

		<?php
		switch ( $tab ) {
			case 'appearance':
				iium_los_tab_appearance();
				break;
			case 'images':
				iium_los_tab_images();
				break;
			case 'help':
				iium_los_tab_help();
				break;
			default:
				iium_los_tab_sources();
		}
		?>
	</div>
	<?php
}

/* -------------------------------------------------------------------------
 * Tab: Sources
 * ---------------------------------------------------------------------- */

function iium_los_tab_sources() {
	$sources = iium_los_get_sources();
	$action  = admin_url( 'admin-post.php' );
	?>
	<section class="los-panel">
		<div class="los-panel__head">
			<h2><?php esc_html_e( 'Sources', 'list_of_sites_adis' ); ?></h2>
			<p><?php esc_html_e( 'Each source is a JSON address. It gets a shortcode you can paste into any page or post.', 'list_of_sites_adis' ); ?></p>
		</div>

		<?php if ( empty( $sources ) ) : ?>
			<div class="los-empty-state">
				<span class="dashicons dashicons-admin-links" aria-hidden="true"></span>
				<p><?php esc_html_e( 'No sources yet. Add your first JSON address below.', 'list_of_sites_adis' ); ?></p>
			</div>
		<?php else : ?>
			<ul class="los-sources">
				<?php
				foreach ( $sources as $source ) :
					$id     = (int) $source->id;
					$cached = get_transient( 'iium_los_' . md5( $source->url ) );
					$count  = is_array( $cached ) ? count( iium_los_normalize_sites( $cached ) ) : null;
					?>
					<li class="los-source">
						<div class="los-source__main">
							<span class="los-source__id">#<?php echo esc_html( $id ); ?></span>
							<div>
								<a class="los-source__url" href="<?php echo esc_url( $source->url ); ?>" target="_blank" rel="noopener noreferrer"><?php echo esc_html( $source->url ); ?></a>
								<span class="los-source__meta">
									<?php
									echo null === $count
										? esc_html__( 'Not fetched yet', 'list_of_sites_adis' )
										/* translators: %d: number of sites in the cached list */
										: esc_html( sprintf( _n( '%d site cached', '%d sites cached', $count, 'list_of_sites_adis' ), $count ) );
									?>
								</span>
							</div>
						</div>
						<div class="los-source__code">
							<input type="text" id="los-code-<?php echo esc_attr( $id ); ?>" value="<?php echo esc_attr( '[iium_list_of_sites id=' . $id . ']' ); ?>" readonly aria-label="<?php esc_attr_e( 'Shortcode', 'list_of_sites_adis' ); ?>">
							<button type="button" class="button los-copy" data-copy-target="los-code-<?php echo esc_attr( $id ); ?>"><?php esc_html_e( 'Copy', 'list_of_sites_adis' ); ?></button>
						</div>
						<div class="los-source__actions">
							<a class="button" href="<?php echo esc_url( iium_los_admin_url( 'images', array( 'source' => $id ) ) ); ?>"><?php esc_html_e( 'Details', 'list_of_sites_adis' ); ?></a>
							<form action="<?php echo esc_url( $action ); ?>" method="post">
								<input type="hidden" name="action" value="iium_los_refresh">
								<input type="hidden" name="sourceId" value="<?php echo esc_attr( $id ); ?>">
								<?php wp_nonce_field( 'iium_los_refresh_' . $id ); ?>
								<button type="submit" class="button"><?php esc_html_e( 'Refresh', 'list_of_sites_adis' ); ?></button>
							</form>
							<form action="<?php echo esc_url( $action ); ?>" method="post" class="los-delete-form">
								<input type="hidden" name="action" value="iium_los_delete">
								<input type="hidden" name="sourceId" value="<?php echo esc_attr( $id ); ?>">
								<?php wp_nonce_field( 'iium_los_delete_' . $id ); ?>
								<button type="submit" class="button los-danger"><?php esc_html_e( 'Delete', 'list_of_sites_adis' ); ?></button>
							</form>
						</div>
					</li>
				<?php endforeach; ?>
			</ul>
		<?php endif; ?>
	</section>

	<?php
	// Example of the list: real data from the chosen source (cached), or sample data.
	$pick    = isset( $_GET['preview'] ) ? absint( $_GET['preview'] ) : 0; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
	$example = null;
	foreach ( $sources as $source ) {
		if ( (int) $source->id === $pick ) {
			$example = $source;
		}
	}
	if ( null === $example && ! empty( $sources ) ) {
		$example = $sources[0];
	}
	$example_sites = $example ? iium_los_arrange_sites( iium_los_apply_details( iium_los_normalize_sites( iium_los_fetch_sites( $example->url ), true ) ), 'default', 6 ) : array();
	$is_sample     = empty( $example_sites );
	?>
	<section class="los-panel">
		<div class="los-panel__head los-panel__head--row">
			<div>
				<h2><?php esc_html_e( 'Example', 'list_of_sites_adis' ); ?></h2>
				<p>
					<?php
					echo $is_sample
						? esc_html__( 'Sample data. Add a source to see your own sites here, styled with your Appearance settings.', 'list_of_sites_adis' )
						/* translators: %d: source number */
						: esc_html( sprintf( __( 'How source #%d looks on a page (first six sites), using your saved Appearance settings.', 'list_of_sites_adis' ), (int) $example->id ) );
					?>
				</p>
			</div>
			<div class="los-panel__tools">
				<?php if ( count( $sources ) > 1 ) : ?>
					<form method="get">
						<input type="hidden" name="page" value="iium-list-of-sites">
						<input type="hidden" name="tab" value="sources">
						<label class="los-sr" for="los-preview-source"><?php esc_html_e( 'Source to preview', 'list_of_sites_adis' ); ?></label>
						<select name="preview" id="los-preview-source" onchange="this.form.submit()">
							<?php foreach ( $sources as $source ) : ?>
								<option value="<?php echo esc_attr( $source->id ); ?>"<?php selected( (int) $source->id, (int) $example->id ); ?>>#<?php echo esc_html( $source->id ); ?></option>
							<?php endforeach; ?>
						</select>
					</form>
				<?php endif; ?>
				<a class="button" href="<?php echo esc_url( iium_los_admin_url( 'appearance' ) ); ?>"><?php esc_html_e( 'Customise', 'list_of_sites_adis' ); ?></a>
			</div>
		</div>
		<div class="los-example">
			<?php echo iium_los_render( $is_sample ? iium_los_sample_sites() : $example_sites, iium_los_get_settings(), array( 'preview' => $is_sample ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in iium_los_render(). ?>
		</div>
	</section>

	<section class="los-panel">
		<div class="los-panel__head">
			<h2><?php esc_html_e( 'Add a source', 'list_of_sites_adis' ); ?></h2>
			<p><?php esc_html_e( 'Use a network list from the IIUM theme, or any WordPress site’s posts or pages (featured images are picked up automatically).', 'list_of_sites_adis' ); ?></p>
		</div>
		<form action="<?php echo esc_url( $action ); ?>" method="post" class="los-addform">
			<input type="hidden" name="action" value="iium_los_add">
			<?php wp_nonce_field( 'iium_los_add' ); ?>
			<label class="los-sr" for="los-api-url"><?php esc_html_e( 'JSON address', 'list_of_sites_adis' ); ?></label>
			<input type="url" id="los-api-url" name="apiUrl" maxlength="255" required placeholder="https://example.com/wp-json/iium-wp-theme/v1/sites/">
			<button type="submit" class="button button-primary"><?php esc_html_e( 'Add source', 'list_of_sites_adis' ); ?></button>
		</form>
		<p class="los-quick">
			<strong><?php esc_html_e( 'Example:', 'list_of_sites_adis' ); ?></strong>
			<code>https://division.iium.edu.my/wp-json/wp/v2/posts?per_page=100&amp;_embed=wp:featuredmedia</code>
			<button type="button" class="button button-small" data-fill="los-api-url" data-value="https://division.iium.edu.my/wp-json/wp/v2/posts?per_page=100&amp;_embed=wp:featuredmedia"><?php esc_html_e( 'Use this', 'list_of_sites_adis' ); ?></button>
		</p>
	</section>
	<?php
}

/* -------------------------------------------------------------------------
 * Tab: Appearance
 * ---------------------------------------------------------------------- */

function iium_los_tab_appearance() {
	$s       = iium_los_get_settings();
	$action  = admin_url( 'admin-post.php' );
	$ph_id   = (int) $s['placeholder_id'];
	$ph_url  = $ph_id ? wp_get_attachment_image_url( $ph_id, 'thumbnail' ) : '';
	$presets = array( '#0f6e6c', '#1f7a3d', '#1d4ed8', '#0e2a45', '#b45309', '#9f1239', '#6d28d9' );
	?>
	<form action="<?php echo esc_url( $action ); ?>" method="post" class="los-appearance" id="los-settings-form">
		<input type="hidden" name="action" value="iium_los_save_settings">
		<?php wp_nonce_field( 'iium_los_save_settings' ); ?>

		<div class="los-appearance__controls">
			<section class="los-panel">
				<h2><?php esc_html_e( 'Layout', 'list_of_sites_adis' ); ?></h2>
				<?php
				iium_los_field_open( __( 'View', 'list_of_sites_adis' ) );
				iium_los_ctl_seg(
					'iium_los[layout]',
					array(
						'grid' => __( 'Grid', 'list_of_sites_adis' ),
						'list' => __( 'List', 'list_of_sites_adis' ),
					),
					$s['layout']
				);
				iium_los_field_close();

				iium_los_field_open( __( 'Columns', 'list_of_sites_adis' ) );
				iium_los_ctl_seg( 'iium_los[columns]', array( 2 => '2', 3 => '3', 4 => '4' ), $s['columns'] );
				iium_los_field_close( __( 'Columns adapt to the space available, so phones always get one.', 'list_of_sites_adis' ) );

				iium_los_field_open( __( 'Card style', 'list_of_sites_adis' ) );
				iium_los_ctl_seg(
					'iium_los[card_style]',
					array(
						'elevated' => __( 'Elevated', 'list_of_sites_adis' ),
						'outline'  => __( 'Outline', 'list_of_sites_adis' ),
						'flat'     => __( 'Flat', 'list_of_sites_adis' ),
					),
					$s['card_style']
				);
				iium_los_field_close();
				?>
				<div class="los-field">
					<div class="los-field__label"><label for="los-radius"><?php esc_html_e( 'Corner roundness', 'list_of_sites_adis' ); ?></label></div>
					<div class="los-field__ctl los-range">
						<input type="range" id="los-radius" name="iium_los[radius]" min="0" max="32" step="1" value="<?php echo esc_attr( $s['radius'] ); ?>">
						<output for="los-radius"><?php echo esc_html( $s['radius'] ); ?>px</output>
					</div>
				</div>
			</section>

			<section class="los-panel">
				<h2><?php esc_html_e( 'Colour', 'list_of_sites_adis' ); ?></h2>
				<div class="los-field">
					<div class="los-field__label"><label for="los-accent"><?php esc_html_e( 'Accent colour', 'list_of_sites_adis' ); ?></label></div>
					<div class="los-field__ctl los-color">
						<input type="color" id="los-accent" name="iium_los[accent]" value="<?php echo esc_attr( $s['accent'] ); ?>">
						<div class="los-swatches">
							<?php foreach ( $presets as $hex ) : ?>
								<button type="button" class="los-swatch" data-color="<?php echo esc_attr( $hex ); ?>" style="background:<?php echo esc_attr( $hex ); ?>" aria-label="<?php echo esc_attr( $hex ); ?>"></button>
							<?php endforeach; ?>
						</div>
					</div>
					<p class="los-field__hint"><?php esc_html_e( 'The button text colour switches between white and dark automatically so it stays readable.', 'list_of_sites_adis' ); ?></p>
				</div>
			</section>

			<section class="los-panel">
				<h2><?php esc_html_e( 'Pictures', 'list_of_sites_adis' ); ?></h2>
				<?php
				iium_los_field_open( __( 'Show pictures', 'list_of_sites_adis' ) );
				iium_los_ctl_switch( 'iium_los[show_image]', $s['show_image'], __( 'Show a picture on each card', 'list_of_sites_adis' ) );
				iium_los_field_close();

				iium_los_field_open( __( 'Shape', 'list_of_sites_adis' ) );
				iium_los_ctl_seg(
					'iium_los[image_ratio]',
					array(
						'16-9' => '16:9',
						'3-2'  => '3:2',
						'4-3'  => '4:3',
						'1-1'  => '1:1',
					),
					$s['image_ratio']
				);
				iium_los_field_close();

				iium_los_field_open( __( 'Fit', 'list_of_sites_adis' ) );
				iium_los_ctl_seg(
					'iium_los[image_fit]',
					array(
						'cover'   => __( 'Fill (crop)', 'list_of_sites_adis' ),
						'contain' => __( 'Whole picture', 'list_of_sites_adis' ),
					),
					$s['image_fit']
				);
				iium_los_field_close( __( 'Use “Whole picture” for logos so nothing gets cropped.', 'list_of_sites_adis' ) );
				?>
				<div class="los-field">
					<div class="los-field__label"><?php esc_html_e( 'Default picture', 'list_of_sites_adis' ); ?></div>
					<div class="los-field__ctl los-picker" data-picker>
						<span class="los-picker__thumb" data-picker-thumb><?php echo $ph_url ? '<img src="' . esc_url( $ph_url ) . '" alt="">' : '<span class="dashicons dashicons-format-image" aria-hidden="true"></span>'; ?></span>
						<input type="hidden" name="iium_los[placeholder_id]" value="<?php echo esc_attr( $ph_id ); ?>" data-picker-input>
						<button type="button" class="button" data-picker-choose><?php echo $ph_id ? esc_html__( 'Change', 'list_of_sites_adis' ) : esc_html__( 'Choose picture', 'list_of_sites_adis' ); ?></button>
						<button type="button" class="button-link los-danger-link" data-picker-remove<?php echo $ph_id ? '' : ' hidden'; ?>><?php esc_html_e( 'Remove', 'list_of_sites_adis' ); ?></button>
					</div>
					<p class="los-field__hint"><?php esc_html_e( 'Shown for sites that have no picture. Without one, coloured initials are used. Set a picture for a single site under “Site pictures”.', 'list_of_sites_adis' ); ?></p>
				</div>
			</section>

			<section class="los-panel">
				<h2><?php esc_html_e( 'Content', 'list_of_sites_adis' ); ?></h2>
				<div class="los-switches">
					<?php
					iium_los_ctl_switch( 'iium_los[show_host]', $s['show_host'], __( 'Show the web address', 'list_of_sites_adis' ) );
					iium_los_ctl_switch( 'iium_los[show_updated]', $s['show_updated'], __( 'Show the last updated date', 'list_of_sites_adis' ) );
					iium_los_ctl_switch( 'iium_los[show_button]', $s['show_button'], __( 'Show the button', 'list_of_sites_adis' ) );
					iium_los_ctl_switch( 'iium_los[show_contact]', $s['show_contact'], __( 'Show email and phone (set under Site details)', 'list_of_sites_adis' ) );
					iium_los_ctl_switch( 'iium_los[show_search]', $s['show_search'], __( 'Show a search box above the list', 'list_of_sites_adis' ) );
					iium_los_ctl_switch( 'iium_los[new_tab]', $s['new_tab'], __( 'Open sites in a new tab', 'list_of_sites_adis' ) );
					?>
				</div>
				<?php
				iium_los_field_open( __( 'Description', 'list_of_sites_adis' ) );
				iium_los_ctl_seg(
					'iium_los[show_description]',
					array(
						'all'    => __( 'All', 'list_of_sites_adis' ),
						'custom' => __( 'Only ones I write', 'list_of_sites_adis' ),
						'none'   => __( 'None', 'list_of_sites_adis' ),
					),
					$s['show_description']
				);
				iium_los_field_close( __( '“Only ones I write” shows a description on a card only when you typed one under Site details. The source’s own text is hidden.', 'list_of_sites_adis' ) );
				?>
				<div class="los-field">
					<div class="los-field__label"><label for="los-button-text"><?php esc_html_e( 'Button text', 'list_of_sites_adis' ); ?></label></div>
					<div class="los-field__ctl"><input type="text" id="los-button-text" name="iium_los[button_text]" maxlength="40" value="<?php echo esc_attr( $s['button_text'] ); ?>" placeholder="<?php esc_attr_e( 'Visit site', 'list_of_sites_adis' ); ?>"></div>
				</div>
			</section>

			<section class="los-panel">
				<h2><?php esc_html_e( 'Your own words', 'list_of_sites_adis' ); ?></h2>
				<?php
				$texts = array(
					array( 'heading', __( 'Heading', 'list_of_sites_adis' ), 100, '', __( 'Shown above the list. Leave empty for none.', 'list_of_sites_adis' ) ),
					array( 'intro', __( 'Intro text', 'list_of_sites_adis' ), 300, '', __( 'A sentence under the heading.', 'list_of_sites_adis' ) ),
					array( 'search_placeholder', __( 'Search box hint', 'list_of_sites_adis' ), 60, __( 'Search sites…', 'list_of_sites_adis' ), '' ),
					array( 'no_results', __( 'No results message', 'list_of_sites_adis' ), 120, __( 'No sites match your search.', 'list_of_sites_adis' ), '' ),
					array( 'updated_label', __( 'Date label', 'list_of_sites_adis' ), 30, __( 'Updated', 'list_of_sites_adis' ), __( 'Shown before the date, e.g. “Updated 3 Jan 2026”.', 'list_of_sites_adis' ) ),
				);
				foreach ( $texts as $t ) :
					?>
					<div class="los-field">
						<div class="los-field__label"><label for="los-t-<?php echo esc_attr( $t[0] ); ?>"><?php echo esc_html( $t[1] ); ?></label></div>
						<div class="los-field__ctl"><input type="text" class="los-wide" id="los-t-<?php echo esc_attr( $t[0] ); ?>" name="iium_los[<?php echo esc_attr( $t[0] ); ?>]" maxlength="<?php echo esc_attr( $t[2] ); ?>" value="<?php echo esc_attr( $s[ $t[0] ] ); ?>" placeholder="<?php echo esc_attr( $t[3] ); ?>" data-default="<?php echo esc_attr( $t[3] ); ?>"></div>
						<?php if ( '' !== $t[4] ) : ?>
							<p class="los-field__hint"><?php echo esc_html( $t[4] ); ?></p>
						<?php endif; ?>
					</div>
				<?php endforeach; ?>
			</section>

			<section class="los-panel">
				<h2><?php esc_html_e( 'Order & amount', 'list_of_sites_adis' ); ?></h2>
				<?php
				iium_los_field_open( __( 'Sort by', 'list_of_sites_adis' ) );
				iium_los_ctl_seg(
					'iium_los[orderby]',
					array(
						'default' => __( 'Source order', 'list_of_sites_adis' ),
						'name'    => __( 'Name A–Z', 'list_of_sites_adis' ),
						'updated' => __( 'Recently updated', 'list_of_sites_adis' ),
					),
					$s['orderby']
				);
				iium_los_field_close();
				?>
				<div class="los-field">
					<div class="los-field__label"><label for="los-limit"><?php esc_html_e( 'Maximum sites', 'list_of_sites_adis' ); ?></label></div>
					<div class="los-field__ctl"><input type="number" id="los-limit" name="iium_los[limit]" min="0" max="500" value="<?php echo esc_attr( $s['limit'] ); ?>" class="small-text"> <span class="description"><?php esc_html_e( '0 shows all.', 'list_of_sites_adis' ); ?></span></div>
				</div>
				<?php iium_los_ctl_switch( 'iium_los[skip_first]', $s['skip_first'], __( 'Skip the first item of a theme list (the main network site)', 'list_of_sites_adis' ) ); ?>
			</section>

			<div class="los-savebar">
				<button type="submit" class="button button-primary button-hero"><?php esc_html_e( 'Save appearance', 'list_of_sites_adis' ); ?></button>
				<button type="submit" name="iium_los_reset" value="1" class="button-link los-danger-link" onclick="return window.confirm('<?php echo esc_js( __( 'Reset all appearance settings to the defaults?', 'list_of_sites_adis' ) ); ?>');"><?php esc_html_e( 'Reset to defaults', 'list_of_sites_adis' ); ?></button>
			</div>
		</div>

		<aside class="los-appearance__preview">
			<div class="los-panel los-preview-panel">
				<div class="los-panel__head">
					<h2><?php esc_html_e( 'Live preview', 'list_of_sites_adis' ); ?></h2>
					<p><?php esc_html_e( 'Sample data. Your changes show here instantly; save to apply them to your pages.', 'list_of_sites_adis' ); ?></p>
				</div>
				<div class="los-preview" id="los-preview" data-default-label="<?php esc_attr_e( 'Visit site', 'list_of_sites_adis' ); ?>">
					<?php echo iium_los_render( iium_los_sample_sites(), $s, array( 'preview' => true ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in iium_los_render(). ?>
				</div>
			</div>
		</aside>
	</form>
	<?php
}

/* -------------------------------------------------------------------------
 * Tab: Site pictures
 * ---------------------------------------------------------------------- */

function iium_los_tab_images() {
	$sources = iium_los_get_sources();
	$action  = admin_url( 'admin-post.php' );
	$wanted  = isset( $_GET['source'] ) ? absint( $_GET['source'] ) : 0; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
	$current = null;
	foreach ( $sources as $source ) {
		if ( (int) $source->id === $wanted ) {
			$current = $source;
		}
	}
	if ( null === $current && ! empty( $sources ) ) {
		$current = $sources[0];
	}
	?>
	<section class="los-panel">
		<div class="los-panel__head">
			<h2><?php esc_html_e( 'Site details', 'list_of_sites_adis' ); ?></h2>
			<p><?php esc_html_e( 'Give each site a picture and your own words. Anything you fill in here replaces what the source provides; leave a field empty to keep the source’s version.', 'list_of_sites_adis' ); ?></p>
		</div>

		<?php if ( ! $current ) : ?>
			<div class="los-empty-state">
				<span class="dashicons dashicons-format-gallery" aria-hidden="true"></span>
				<p><?php esc_html_e( 'Add a source first, then come back to edit its sites.', 'list_of_sites_adis' ); ?></p>
				<a class="button button-primary" href="<?php echo esc_url( iium_los_admin_url( 'sources' ) ); ?>"><?php esc_html_e( 'Go to Sources', 'list_of_sites_adis' ); ?></a>
			</div>
		<?php else : ?>
			<?php if ( count( $sources ) > 1 ) : ?>
				<form method="get" class="los-sourcepick">
					<input type="hidden" name="page" value="iium-list-of-sites">
					<input type="hidden" name="tab" value="images">
					<label for="los-source"><?php esc_html_e( 'Source', 'list_of_sites_adis' ); ?></label>
					<select name="source" id="los-source" onchange="this.form.submit()">
						<?php foreach ( $sources as $source ) : ?>
							<option value="<?php echo esc_attr( $source->id ); ?>"<?php selected( (int) $source->id, (int) $current->id ); ?>>#<?php echo esc_html( $source->id . ' — ' . $source->url ); ?></option>
						<?php endforeach; ?>
					</select>
				</form>
			<?php endif; ?>

			<?php
			$sites   = iium_los_normalize_sites( iium_los_fetch_sites( $current->url ), true );
			$images  = iium_los_get_images();
			$details = iium_los_get_details();
			?>

			<?php if ( empty( $sites ) ) : ?>
				<div class="los-empty-state">
					<span class="dashicons dashicons-warning" aria-hidden="true"></span>
					<p><?php esc_html_e( 'This source returned no sites. Check the address on the Sources tab.', 'list_of_sites_adis' ); ?></p>
				</div>
			<?php else : ?>
				<form action="<?php echo esc_url( $action ); ?>" method="post">
					<input type="hidden" name="action" value="iium_los_save_images">
					<input type="hidden" name="source" value="<?php echo esc_attr( $current->id ); ?>">
					<?php wp_nonce_field( 'iium_los_save_images' ); ?>

					<ul class="los-imagegrid">
						<?php
						foreach ( $sites as $site ) :
							$key   = $site['key'];
							$att   = isset( $images[ $key ] ) ? absint( $images[ $key ] ) : 0;
							$d     = isset( $details[ $key ] ) && is_array( $details[ $key ] ) ? iium_los_sanitize_detail( $details[ $key ] ) : array();
							$thumb = $att ? wp_get_attachment_image_url( $att, 'medium' ) : '';
							$shown = $thumb ? $thumb : ( isset( $d['image_url'] ) ? $d['image_url'] : $site['image'] );
							$base  = 'details[' . $key . ']';
							?>
							<li class="los-imgcard" data-picker>
								<div class="los-imgcard__top">
									<div class="los-imgcard__thumb" data-picker-thumb data-fallback="<?php echo esc_url( isset( $d['image_url'] ) ? $d['image_url'] : $site['image'] ); ?>">
										<?php if ( $shown ) : ?>
											<img src="<?php echo esc_url( $shown ); ?>" alt="" loading="lazy" referrerpolicy="no-referrer">
										<?php else : ?>
											<span class="dashicons dashicons-format-image" aria-hidden="true"></span>
										<?php endif; ?>
									</div>
									<div class="los-imgcard__body">
										<strong><?php echo esc_html( $site['name'] ); ?></strong>
										<span><?php echo esc_html( $site['label'] ); ?></span>
										<input type="hidden" name="images[<?php echo esc_attr( $key ); ?>]" value="<?php echo esc_attr( $att ); ?>" data-picker-input>
										<div class="los-imgcard__actions">
											<button type="button" class="button button-small" data-picker-choose><?php echo $att ? esc_html__( 'Change picture', 'list_of_sites_adis' ) : esc_html__( 'Choose from library', 'list_of_sites_adis' ); ?></button>
											<button type="button" class="button-link los-danger-link" data-picker-remove<?php echo $att ? '' : ' hidden'; ?>><?php esc_html_e( 'Remove', 'list_of_sites_adis' ); ?></button>
										</div>
									</div>
								</div>
								<div class="los-imgcard__fields">
									<label>
										<span><?php esc_html_e( 'Picture address (optional)', 'list_of_sites_adis' ); ?></span>
										<input type="url" name="<?php echo esc_attr( $base ); ?>[image_url]" value="<?php echo esc_attr( isset( $d['image_url'] ) ? $d['image_url'] : '' ); ?>" maxlength="500" placeholder="https://…/logo.png">
									</label>
									<label>
										<span><?php esc_html_e( 'Picture fit', 'list_of_sites_adis' ); ?></span>
										<select name="<?php echo esc_attr( $base ); ?>[fit]">
											<option value=""<?php selected( isset( $d['fit'] ) ? $d['fit'] : '', '' ); ?>><?php esc_html_e( 'Same as the list', 'list_of_sites_adis' ); ?></option>
											<option value="cover"<?php selected( isset( $d['fit'] ) ? $d['fit'] : '', 'cover' ); ?>><?php esc_html_e( 'Photo: fill the space', 'list_of_sites_adis' ); ?></option>
											<option value="contain"<?php selected( isset( $d['fit'] ) ? $d['fit'] : '', 'contain' ); ?>><?php esc_html_e( 'Logo: show the whole picture', 'list_of_sites_adis' ); ?></option>
										</select>
									</label>
									<label>
										<span><?php esc_html_e( 'Name', 'list_of_sites_adis' ); ?></span>
										<input type="text" name="<?php echo esc_attr( $base ); ?>[name]" value="<?php echo esc_attr( isset( $d['name'] ) ? $d['name'] : '' ); ?>" maxlength="120" placeholder="<?php echo esc_attr( $site['name'] ); ?>">
									</label>
									<label>
										<span><?php esc_html_e( 'Description (shown on the card)', 'list_of_sites_adis' ); ?></span>
										<textarea name="<?php echo esc_attr( $base ); ?>[description]" rows="3" maxlength="300" placeholder="<?php echo esc_attr( $site['description'] ? wp_trim_words( $site['description'], 8, '…' ) : __( 'A short sentence about this site', 'list_of_sites_adis' ) ); ?>"><?php echo esc_textarea( isset( $d['description'] ) ? $d['description'] : '' ); ?></textarea>
									</label>
									<div class="los-imgcard__row">
										<label>
											<span><?php esc_html_e( 'Contact email', 'list_of_sites_adis' ); ?></span>
											<input type="email" name="<?php echo esc_attr( $base ); ?>[email]" value="<?php echo esc_attr( isset( $d['email'] ) ? $d['email'] : '' ); ?>" maxlength="100" placeholder="name@example.edu">
										</label>
										<label>
											<span><?php esc_html_e( 'Contact phone', 'list_of_sites_adis' ); ?></span>
											<input type="tel" name="<?php echo esc_attr( $base ); ?>[phone]" value="<?php echo esc_attr( isset( $d['phone'] ) ? $d['phone'] : '' ); ?>" maxlength="30" placeholder="+60 3 …">
										</label>
									</div>
								</div>
							</li>
						<?php endforeach; ?>
					</ul>

					<div class="los-savebar">
						<button type="submit" class="button button-primary button-hero"><?php esc_html_e( 'Save site details', 'list_of_sites_adis' ); ?></button>
					</div>
				</form>
			<?php endif; ?>
		<?php endif; ?>
	</section>
	<?php
}

/* -------------------------------------------------------------------------
 * Tab: Help
 * ---------------------------------------------------------------------- */

function iium_los_tab_help() {
	$rows = array(
		array( 'id', '1', __( 'Which source to show.', 'list_of_sites_adis' ) ),
		array( 'layout', 'grid | list', __( 'Cards in a grid or one per row.', 'list_of_sites_adis' ) ),
		array( 'columns', '2 | 3 | 4', __( 'Grid columns on wide screens.', 'list_of_sites_adis' ) ),
		array( 'style', 'elevated | outline | flat', __( 'Card look.', 'list_of_sites_adis' ) ),
		array( 'accent', '#0f6e6c', __( 'Accent colour (hex).', 'list_of_sites_adis' ) ),
		array( 'radius', '0–32', __( 'Corner roundness in pixels.', 'list_of_sites_adis' ) ),
		array( 'image', 'yes | no', __( 'Show pictures.', 'list_of_sites_adis' ) ),
		array( 'ratio', '16:9 | 3:2 | 4:3 | 1:1', __( 'Picture shape.', 'list_of_sites_adis' ) ),
		array( 'fit', 'cover | contain', __( 'Crop to fill, or show the whole picture.', 'list_of_sites_adis' ) ),
		array( 'host', 'yes | no', __( 'Show the web address.', 'list_of_sites_adis' ) ),
		array( 'description', 'yes | custom | no', __( 'Show all descriptions, only the ones written under Site details, or none.', 'list_of_sites_adis' ) ),
		array( 'updated', 'yes | no', __( 'Show the last updated date.', 'list_of_sites_adis' ) ),
		array( 'button', 'yes | no', __( 'Show the button.', 'list_of_sites_adis' ) ),
		array( 'button_text', 'Open', __( 'Button label.', 'list_of_sites_adis' ) ),
		array( 'new_tab', 'yes | no', __( 'Open links in a new tab.', 'list_of_sites_adis' ) ),
		array( 'search', 'yes | no', __( 'Search box above the list.', 'list_of_sites_adis' ) ),
		array( 'contact', 'yes | no', __( 'Show email and phone from Site details.', 'list_of_sites_adis' ) ),
		array( 'heading', 'Our divisions', __( 'Heading above the list.', 'list_of_sites_adis' ) ),
		array( 'intro', 'Pick a division…', __( 'Sentence under the heading.', 'list_of_sites_adis' ) ),
		array( 'placeholder', 'Find a division…', __( 'Search box hint.', 'list_of_sites_adis' ) ),
		array( 'orderby', 'default | name | updated', __( 'Sort order.', 'list_of_sites_adis' ) ),
		array( 'limit', '12', __( 'Maximum number of sites (0 = all).', 'list_of_sites_adis' ) ),
		array( 'class', 'my-class', __( 'Extra CSS class on the wrapper.', 'list_of_sites_adis' ) ),
	);
	?>
	<section class="los-panel">
		<div class="los-panel__head">
			<h2><?php esc_html_e( 'Shortcode options', 'list_of_sites_adis' ); ?></h2>
			<p><?php esc_html_e( 'Everything on the Appearance tab is the default for every shortcode. Add an option to one shortcode to override it just there.', 'list_of_sites_adis' ); ?></p>
		</div>
		<table class="los-table">
			<thead><tr><th><?php esc_html_e( 'Option', 'list_of_sites_adis' ); ?></th><th><?php esc_html_e( 'Values', 'list_of_sites_adis' ); ?></th><th><?php esc_html_e( 'What it does', 'list_of_sites_adis' ); ?></th></tr></thead>
			<tbody>
				<?php foreach ( $rows as $row ) : ?>
					<tr><td><code><?php echo esc_html( $row[0] ); ?></code></td><td><?php echo esc_html( $row[1] ); ?></td><td><?php echo esc_html( $row[2] ); ?></td></tr>
				<?php endforeach; ?>
			</tbody>
		</table>
	</section>

	<section class="los-panel">
		<div class="los-panel__head">
			<h2><?php esc_html_e( 'Examples', 'list_of_sites_adis' ); ?></h2>
		</div>
		<p><strong><?php esc_html_e( 'IIUM divisions directory with logos and search', 'list_of_sites_adis' ); ?></strong></p>
		<p><?php esc_html_e( 'Add the source below, then use the shortcode.', 'list_of_sites_adis' ); ?></p>
		<pre class="los-code">https://division.iium.edu.my/wp-json/wp/v2/posts?per_page=100&amp;_embed=wp:featuredmedia</pre>
		<pre class="los-code">[iium_list_of_sites id=1 fit="contain" ratio="3:2" description="no" search="yes" orderby="name"]</pre>
		<p><strong><?php esc_html_e( 'Compact list for a sidebar page', 'list_of_sites_adis' ); ?></strong></p>
		<pre class="los-code">[iium_list_of_sites id=1 layout="list" image="no" updated="no" limit="8"]</pre>
		<h3><?php esc_html_e( 'Supported data', 'list_of_sites_adis' ); ?></h3>
		<ul class="los-bullets">
			<li><?php esc_html_e( 'IIUM theme list (/wp-json/iium-wp-theme/v1/sites/): name, url, description, last_updated. An optional image, thumbnail or logo field becomes the picture. The first item (the main site) is skipped.', 'list_of_sites_adis' ); ?></li>
			<li><?php esc_html_e( 'Any WordPress REST list (/wp-json/wp/v2/posts or pages with _embed=wp:featuredmedia): the title, link, excerpt, modified date and featured image are used.', 'list_of_sites_adis' ); ?></li>
		</ul>
	</section>
	<?php
}
