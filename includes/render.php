<?php
/**
 * Fetching, normalising and rendering the site list (shortcode).
 *
 * @package List_Of_Sites
 */

defined( 'ABSPATH' ) || exit;

/**
 * Fetch and decode the remote list, cached in a transient.
 *
 * Remote data is untrusted: the request is SSRF-safe, size-limited and the
 * result is capped. Every value is escaped again at output time.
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
			'timeout'             => 10,
			'redirection'         => 3,
			'limit_response_size' => 2 * MB_IN_BYTES,
			'user-agent'          => 'List-of-Sites/' . IIUM_LOS_VERSION,
			'headers'             => array( 'Accept' => 'application/json' ),
		)
	);

	if ( is_wp_error( $response ) || 200 !== (int) wp_remote_retrieve_response_code( $response ) ) {
		// Remember the failure briefly so a dead endpoint cannot slow every page view.
		set_transient( $cache_key, array(), MINUTE_IN_SECONDS );
		return array();
	}

	$result = json_decode( wp_remote_retrieve_body( $response ), false, 16 );
	$result = is_array( $result ) ? array_slice( $result, 0, 500 ) : array();

	set_transient( $cache_key, $result, IIUM_LOS_CACHE_TTL );
	return $result;
}

/**
 * Plain, single-line text from an untrusted value.
 *
 * @param mixed $value Raw value (string expected).
 * @param int   $words Maximum number of words, 0 for no limit.
 * @return string
 */
function iium_los_clean_text( $value, $words = 0 ) {
	if ( ! is_scalar( $value ) ) {
		return '';
	}
	$text = html_entity_decode( wp_strip_all_tags( (string) $value ), ENT_QUOTES, 'UTF-8' );
	$text = trim( preg_replace( '/\s+/u', ' ', $text ) );
	return $words ? wp_trim_words( $text, $words, '…' ) : $text;
}

/**
 * Safe http(s) URL or empty string.
 *
 * @param mixed $value Raw value.
 * @return string
 */
function iium_los_clean_url( $value ) {
	if ( ! is_string( $value ) || '' === trim( $value ) ) {
		return '';
	}
	return esc_url_raw( trim( $value ), array( 'http', 'https' ) );
}

/**
 * Turn the decoded JSON into a flat list of sites.
 *
 * Two shapes are understood:
 *  1. The IIUM theme endpoint: { name, url, description, last_updated, image? }
 *  2. A standard WordPress REST list (/wp-json/wp/v2/posts?_embed): { title.rendered, link,
 *     excerpt.rendered, modified, _embedded.wp:featuredmedia[0] }, so featured images work.
 *
 * @param array $raw        Decoded JSON.
 * @param bool  $skip_first Skip index 0 of a theme-endpoint list (the main network site).
 * @return array[]
 */
function iium_los_normalize_sites( $raw, $skip_first = true ) {
	$sites = array();

	foreach ( (array) $raw as $key => $item ) {
		if ( ! is_object( $item ) ) {
			continue;
		}

		$is_rest = isset( $item->link, $item->title );

		if ( $is_rest ) {
			$url   = iium_los_clean_url( $item->link );
			$title = is_object( $item->title ) && isset( $item->title->rendered ) ? $item->title->rendered : $item->title;
			$name  = iium_los_clean_text( $title );
			$desc  = is_object( $item->excerpt ?? null ) && isset( $item->excerpt->rendered ) ? iium_los_clean_text( $item->excerpt->rendered, 40 ) : '';
			$date  = isset( $item->modified ) ? iium_los_clean_text( $item->modified ) : '';
			$image = '';
			$media = $item->_embedded->{'wp:featuredmedia'}[0] ?? null;
			if ( is_object( $media ) ) {
				$image = iium_los_clean_url( $media->media_details->sizes->medium_large->source_url ?? ( $media->source_url ?? '' ) );
			}
		} else {
			if ( $skip_first && 0 === $key ) {
				continue;
			}
			$url   = iium_los_clean_url( $item->url ?? '' );
			$name  = iium_los_clean_text( $item->name ?? '' );
			$desc  = iium_los_clean_text( $item->description ?? '', 40 );
			$date  = iium_los_clean_text( $item->last_updated ?? '' );
			$image = '';
			foreach ( array( 'image', 'thumbnail', 'logo' ) as $field ) {
				if ( ! empty( $item->$field ) ) {
					$image = iium_los_clean_url( $item->$field );
					break;
				}
			}
		}

		if ( '' === $url ) {
			continue;
		}

		$host = (string) wp_parse_url( $url, PHP_URL_HOST );
		$host = preg_replace( '/^www\./i', '', $host );
		$path = trim( (string) wp_parse_url( $url, PHP_URL_PATH ), '/' );
		// Show the path too when it identifies the site (e.g. example.edu/library).
		$label = '' !== $path && strlen( $path ) <= 40 ? $host . '/' . $path : $host;

		$sites[] = array(
			'key'         => iium_los_site_key( $url ),
			'name'        => '' !== $name ? $name : $host,
			'url'         => $url,
			'host'        => $host,
			'label'       => $label,
			'description' => $desc,
			'updated'     => $date,
			'image'       => $image,
			'email'       => '',
			'phone'       => '',
			'fit'         => '',
			'desc_custom' => false,
		);
	}

	return $sites;
}

/**
 * Apply the per-site details typed in the admin (name, description, picture address, contact).
 *
 * @param array[] $sites Normalised sites.
 * @return array[]
 */
function iium_los_apply_details( $sites ) {
	$details = iium_los_get_details();
	if ( empty( $details ) ) {
		return $sites;
	}

	foreach ( $sites as $i => $site ) {
		if ( empty( $details[ $site['key'] ] ) || ! is_array( $details[ $site['key'] ] ) ) {
			continue;
		}
		$d = iium_los_sanitize_detail( $details[ $site['key'] ] );
		if ( isset( $d['name'] ) ) {
			$sites[ $i ]['name'] = $d['name'];
		}
		if ( isset( $d['description'] ) ) {
			$sites[ $i ]['description'] = $d['description'];
			$sites[ $i ]['desc_custom'] = true;
		}
		if ( isset( $d['image_url'] ) ) {
			$sites[ $i ]['image'] = $d['image_url'];
		}
		if ( isset( $d['fit'] ) ) {
			$sites[ $i ]['fit'] = $d['fit'];
		}
		if ( isset( $d['email'] ) ) {
			$sites[ $i ]['email'] = $d['email'];
		}
		if ( isset( $d['phone'] ) ) {
			$sites[ $i ]['phone'] = $d['phone'];
		}
	}

	return $sites;
}

/**
 * Sort and limit a normalised list.
 *
 * @param array[] $sites    Sites.
 * @param string  $orderby  default|name|updated.
 * @param int     $limit    0 for all.
 * @return array[]
 */
function iium_los_arrange_sites( $sites, $orderby, $limit ) {
	if ( 'name' === $orderby ) {
		usort(
			$sites,
			static function ( $a, $b ) {
				return strnatcasecmp( $a['name'], $b['name'] );
			}
		);
	} elseif ( 'updated' === $orderby ) {
		usort(
			$sites,
			static function ( $a, $b ) {
				return (int) strtotime( $b['updated'] ) <=> (int) strtotime( $a['updated'] );
			}
		);
	}

	return $limit > 0 ? array_slice( $sites, 0, $limit ) : $sites;
}

/**
 * Example data for the live preview in the admin.
 *
 * @return array[]
 */
function iium_los_sample_sites() {
	$samples = array(
		array( __( 'Faculty of Engineering', 'list_of_sites_adis' ), 'engineering.example.edu', __( 'Programmes, research groups and student resources.', 'list_of_sites_adis' ) ),
		array( __( 'Central Library', 'list_of_sites_adis' ), 'library.example.edu', __( 'Catalogue, databases and study spaces for the whole community.', 'list_of_sites_adis' ) ),
		array( __( 'Research Centre', 'list_of_sites_adis' ), 'research.example.edu', __( 'Funding, publications and collaboration opportunities.', 'list_of_sites_adis' ) ),
		array( __( 'Student Affairs', 'list_of_sites_adis' ), 'students.example.edu', __( 'Clubs, welfare, accommodation and campus life.', 'list_of_sites_adis' ) ),
		array( __( 'Alumni Network', 'list_of_sites_adis' ), 'alumni.example.edu', __( 'Stay connected with events, news and mentoring.', 'list_of_sites_adis' ) ),
		array( __( 'Information Technology', 'list_of_sites_adis' ), 'it.example.edu', __( 'Systems, support and digital services.', 'list_of_sites_adis' ) ),
	);

	$sites = array();
	foreach ( $samples as $i => $sample ) {
		$sites[] = array(
			'key'         => 'sample' . $i,
			'name'        => $sample[0],
			'url'         => '#',
			'host'        => $sample[1],
			'label'       => $sample[1],
			'description' => $sample[2],
			'updated'     => gmdate( 'Y-m-d H:i:s', time() - ( $i + 1 ) * 3 * DAY_IN_SECONDS ),
			'image'       => '',
			'desc_custom' => $i < 2,
			'email'       => $i < 3 ? 'info@' . $sample[1] : '',
			'phone'       => 0 === $i ? '+60 3 1234 5678' : '',
		);
	}
	return $sites;
}

/**
 * Picture for one card: chosen image > image from the JSON > default image > initials.
 *
 * @param array $site   Normalised site.
 * @param array $s      Settings.
 * @param array $images Per-site pictures (key => attachment ID).
 * @return string HTML (already escaped).
 */
function iium_los_media_html( $site, $s, $images ) {
	$id = isset( $images[ $site['key'] ] ) ? absint( $images[ $site['key'] ] ) : 0;
	if ( $id && wp_attachment_is_image( $id ) ) {
		return wp_get_attachment_image( $id, 'medium_large', false, array( 'class' => 'los-card__img', 'alt' => '' ) );
	}

	if ( '' !== $site['image'] ) {
		return '<img class="los-card__img" src="' . esc_url( $site['image'] ) . '" alt="" loading="lazy" decoding="async" referrerpolicy="no-referrer">';
	}

	if ( ! empty( $s['placeholder_id'] ) && wp_attachment_is_image( (int) $s['placeholder_id'] ) ) {
		return wp_get_attachment_image( (int) $s['placeholder_id'], 'medium_large', false, array( 'class' => 'los-card__img', 'alt' => '' ) );
	}

	$words    = preg_split( '/\s+/u', trim( $site['name'] ) );
	$initials = '';
	foreach ( array_slice( array_filter( (array) $words ), 0, 2 ) as $word ) {
		$initials .= mb_strtoupper( mb_substr( $word, 0, 1 ) );
	}
	$hue = abs( crc32( $site['name'] ) ) % 360;

	return '<span class="los-card__ph" style="--los-hue:' . (int) $hue . '" aria-hidden="true">' . esc_html( $initials ) . '</span>';
}

/**
 * Small inline icons (decorative).
 *
 * @param string $name mail|phone|search|close.
 * @return string
 */
function iium_los_icon( $name ) {
	$paths = array(
		'mail'   => '<rect x="3" y="5" width="18" height="14" rx="2"/><path d="m3 7 9 6 9-6"/>',
		'phone'  => '<path d="M5 4h4l2 5-2.5 1.5a11 11 0 0 0 5 5L15 13l5 2v4a2 2 0 0 1-2 2A16 16 0 0 1 3 6a2 2 0 0 1 2-2z"/>',
		'search' => '<circle cx="11" cy="11" r="7"/><path d="m20 20-3.5-3.5"/>',
		'close'  => '<path d="M6 6l12 12M18 6 6 18"/>',
	);
	return '<svg class="los-icon" viewBox="0 0 24 24" width="18" height="18" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false">' . $paths[ $name ] . '</svg>';
}

/**
 * Render the list.
 *
 * @param array[] $sites Normalised sites.
 * @param array   $s     Sanitised settings.
 * @param array   $args  preview (bool), class (string).
 * @return string
 */
function iium_los_render( $sites, $s, $args = array() ) {
	$args    = wp_parse_args(
		$args,
		array(
			'preview' => false,
			'class'   => '',
		)
	);
	$preview = (bool) $args['preview'];
	$uid     = 'los-' . wp_unique_id();
	$images  = iium_los_get_images();
	$label   = '' !== $s['button_text'] ? $s['button_text'] : __( 'Visit site', 'list_of_sites_adis' );
	$updated = '' !== $s['updated_label'] ? $s['updated_label'] : __( 'Updated', 'list_of_sites_adis' );
	$holder  = '' !== $s['search_placeholder'] ? $s['search_placeholder'] : __( 'Search sites…', 'list_of_sites_adis' );
	$none    = '' !== $s['no_results'] ? $s['no_results'] : __( 'No sites match your search.', 'list_of_sites_adis' );
	$total   = count( $sites );

	$classes = array( 'los' );
	foreach ( preg_split( '/\s+/', (string) $args['class'] ) as $extra ) {
		if ( '' !== $extra ) {
			$classes[] = sanitize_html_class( $extra );
		}
	}

	$attrs = array(
		'class'                 => implode( ' ', $classes ),
		'data-layout'           => $s['layout'],
		'data-columns'          => (string) $s['columns'],
		'data-style'            => $s['card_style'],
		'data-ratio'            => $s['image_ratio'],
		'data-fit'              => $s['image_fit'],
		'data-show-image'       => (string) $s['show_image'],
		'data-show-host'        => (string) $s['show_host'],
		'data-show-description' => (string) $s['show_description'],
		'data-show-updated'     => (string) $s['show_updated'],
		'data-show-button'      => (string) $s['show_button'],
		'data-show-search'      => (string) $s['show_search'],
		'data-show-contact'     => (string) $s['show_contact'],
		'style'                 => sprintf( '--los-accent:%s;--los-on-accent:%s;--los-radius:%dpx', $s['accent'], iium_los_on_color( $s['accent'] ), $s['radius'] ),
	);

	$html = '<div';
	foreach ( $attrs as $name => $value ) {
		$html .= ' ' . $name . '="' . esc_attr( $value ) . '"';
	}
	$html .= '>';

	if ( $preview || '' !== $s['heading'] || '' !== $s['intro'] ) {
		$html .= '<header class="los-head" data-los-head' . ( ! $preview && '' === $s['heading'] && '' === $s['intro'] ? ' hidden' : '' ) . '>'
			. '<h2 class="los-head__title" data-los-heading' . ( '' === $s['heading'] ? ' hidden' : '' ) . '>' . esc_html( $s['heading'] ) . '</h2>'
			. '<p class="los-head__intro" data-los-intro' . ( '' === $s['intro'] ? ' hidden' : '' ) . '>' . esc_html( $s['intro'] ) . '</p>'
			. '</header>';
	}

	if ( empty( $sites ) ) {
		return $html . '<p class="los-empty">' . esc_html__( 'No sites to display right now.', 'list_of_sites_adis' ) . '</p></div>';
	}

	if ( $preview || $s['show_search'] ) {
		$html .= '<div class="los-toolbar">'
			. '<div class="los-searchbox">'
			. iium_los_icon( 'search' )
			. '<label class="los-sr" for="' . esc_attr( $uid ) . '-q">' . esc_html__( 'Search sites', 'list_of_sites_adis' ) . '</label>'
			. '<input type="search" class="los-search" id="' . esc_attr( $uid ) . '-q" placeholder="' . esc_attr( $holder ) . '" autocomplete="off" data-los-search>'
			. '<button type="button" class="los-clear" data-los-clear aria-label="' . esc_attr__( 'Clear search', 'list_of_sites_adis' ) . '" hidden>' . iium_los_icon( 'close' ) . '</button>'
			. '</div>'
			. '<span class="los-count" role="status" aria-live="polite" data-los-count'
			. ' data-total="' . (int) $total . '"'
			. ' data-fmt-all="' . esc_attr__( '{total} sites', 'list_of_sites_adis' ) . '"'
			. ' data-fmt-some="' . esc_attr__( '{n} of {total} sites', 'list_of_sites_adis' ) . '">'
			. esc_html( str_replace( '{total}', (string) $total, __( '{total} sites', 'list_of_sites_adis' ) ) )
			. '</span>'
			. '</div>';
	}

	$html .= '<ul class="los__grid">';
	foreach ( $sites as $site ) {
		$new_tab = $s['new_tab'] && '#' !== $site['url'];
		$target  = $new_tab ? ' target="_blank" rel="noopener noreferrer"' : '';
		$address = isset( $site['label'] ) && '' !== $site['label'] ? $site['label'] : $site['host'];

		$show_desc = '' !== $site['description'] && ( 'all' === $s['show_description'] || ( 'custom' === $s['show_description'] && ! empty( $site['desc_custom'] ) ) );
		$haystack  = $site['name'] . ' ' . $address . ( $show_desc ? ' ' . $site['description'] : '' );
		$search   = function_exists( 'mb_strtolower' ) ? mb_strtolower( $haystack ) : strtolower( $haystack ); // Only what visitors can see is searchable.

		$html .= '<li class="los__item" data-los-text="' . esc_attr( $search ) . '"><article class="los-card">';

		if ( $preview || $s['show_image'] ) {
			$fit   = isset( $site['fit'] ) && '' !== $site['fit'] ? ' data-fit="' . esc_attr( $site['fit'] ) . '"' : '';
			$html .= '<div class="los-card__media"' . $fit . '>' . iium_los_media_html( $site, $s, $images ) . '</div>';
		}

		$html .= '<div class="los-card__body">';
		$html .= '<h3 class="los-card__title"><a class="los-card__link" href="' . esc_url( $site['url'] ) . '"' . $target . '>' . esc_html( $site['name'] );
		if ( $new_tab ) {
			$html .= '<span class="los-sr"> ' . esc_html__( '(opens in a new tab)', 'list_of_sites_adis' ) . '</span>';
		}
		$html .= '</a></h3>';

		if ( ( $preview || $s['show_host'] ) && '' !== $address ) {
			$html .= '<p class="los-card__host">' . esc_html( $address ) . '</p>';
		}
		if ( '' !== $site['description'] && ( $preview || $show_desc ) ) {
			$html .= '<p class="los-card__desc"' . ( ! empty( $site['desc_custom'] ) ? ' data-custom' : '' ) . '>' . esc_html( $site['description'] ) . '</p>';
		}

		if ( ( $preview || $s['show_contact'] ) && ( '' !== $site['email'] || '' !== $site['phone'] ) ) {
			$html .= '<ul class="los-card__contact">';
			if ( '' !== $site['email'] ) {
				$html .= '<li><a class="los-chip" href="' . esc_url( 'mailto:' . $site['email'], array( 'mailto' ) ) . '" title="' . esc_attr__( 'Send an email', 'list_of_sites_adis' ) . '">' . iium_los_icon( 'mail' ) . '<span>' . esc_html( $site['email'] ) . '</span></a></li>';
			}
			if ( '' !== $site['phone'] ) {
				$tel   = preg_replace( '/[^0-9+]/', '', $site['phone'] );
				$html .= '<li><a class="los-chip" href="' . esc_url( 'tel:' . $tel, array( 'tel' ) ) . '" title="' . esc_attr__( 'Call', 'list_of_sites_adis' ) . '">' . iium_los_icon( 'phone' ) . '<span>' . esc_html( $site['phone'] ) . '</span></a></li>';
			}
			$html .= '</ul>';
		}

		$date = '';
		if ( ( $preview || $s['show_updated'] ) && '' !== $site['updated'] && false !== strtotime( $site['updated'] ) ) {
			$date = '<span class="los-card__date"><span data-los-date-label>' . esc_html( $updated ) . '</span> ' . esc_html( wp_date( get_option( 'date_format' ), strtotime( $site['updated'] ) ) ) . '</span>';
		}
		$button = '';
		if ( $preview || $s['show_button'] ) {
			$button = '<span class="los-btn"><span class="los-btn__label">' . esc_html( $label ) . '</span><span class="los-btn__arrow" aria-hidden="true">→</span></span>';
		}
		if ( '' !== $date || '' !== $button ) {
			$html .= '<div class="los-card__foot">' . $date . $button . '</div>';
		}

		$html .= '</div></article></li>';
	}
	$html .= '</ul>';
	$html .= '<div class="los-none" data-los-none hidden><p data-los-none-text>' . esc_html( $none ) . '</p><button type="button" class="los-none__btn" data-los-clear>' . esc_html__( 'Clear search', 'list_of_sites_adis' ) . '</button></div>';
	$html .= '</div>';

	return $html;
}

/**
 * Shortcode: [iium_list_of_sites id="1" layout="grid" columns="3" ...]
 *
 * @param array|string $atts Shortcode attributes.
 * @return string
 */
function iium_list_sites_plugin( $atts ) {
	global $wpdb;

	$a = shortcode_atts(
		array(
			'id'          => 1,
			'layout'      => '',
			'columns'     => '',
			'style'       => '',
			'accent'      => '',
			'radius'      => '',
			'ratio'       => '',
			'fit'         => '',
			'image'       => '',
			'host'        => '',
			'description' => '',
			'updated'     => '',
			'button'      => '',
			'button_text' => '',
			'new_tab'     => '',
			'search'      => '',
			'contact'     => '',
			'heading'     => '',
			'intro'       => '',
			'placeholder' => '',
			'orderby'     => '',
			'limit'       => '',
			'class'       => '',
		),
		$atts,
		'iium_list_of_sites'
	);

	$map      = array(
		'layout'      => 'layout',
		'columns'     => 'columns',
		'style'       => 'card_style',
		'accent'      => 'accent',
		'radius'      => 'radius',
		'ratio'       => 'image_ratio',
		'fit'         => 'image_fit',
		'image'       => 'show_image',
		'host'        => 'show_host',
		'description' => 'show_description',
		'updated'     => 'show_updated',
		'button'      => 'show_button',
		'button_text' => 'button_text',
		'new_tab'     => 'new_tab',
		'search'      => 'show_search',
		'contact'     => 'show_contact',
		'heading'     => 'heading',
		'intro'       => 'intro',
		'placeholder' => 'search_placeholder',
		'orderby'     => 'orderby',
		'limit'       => 'limit',
	);
	$override = array();
	foreach ( $map as $attr => $setting ) {
		if ( '' !== $a[ $attr ] ) {
			$override[ $setting ] = $a[ $attr ];
		}
	}
	$s = iium_los_sanitize_settings( $override, iium_los_get_settings() );

	$table_name = iium_los_table_name();
	// Table name is internal (prefix + constant), the id is prepared.
	$url = $wpdb->get_var( $wpdb->prepare( "SELECT url FROM {$table_name} WHERE id = %d", absint( $a['id'] ) ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared

	if ( empty( $url ) ) {
		// Only editors see why nothing shows; visitors get no output.
		return current_user_can( 'manage_options' )
			? '<p class="los-empty">' . esc_html__( 'List of Sites: no source found for this shortcode id.', 'list_of_sites_adis' ) . '</p>'
			: '';
	}

	wp_enqueue_style( 'iium-list-of-sites' );
	if ( $s['show_search'] ) {
		wp_enqueue_script( 'iium-list-of-sites' );
	}

	$sites = iium_los_normalize_sites( iium_los_fetch_sites( $url ), (bool) $s['skip_first'] );
	$sites = iium_los_apply_details( $sites );
	$sites = iium_los_arrange_sites( $sites, $s['orderby'], $s['limit'] );

	return iium_los_render( $sites, $s, array( 'class' => $a['class'] ) );
}
add_shortcode( 'iium_list_of_sites', 'iium_list_sites_plugin' );
