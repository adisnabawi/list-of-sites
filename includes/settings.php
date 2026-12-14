<?php
/**
 * Settings, sanitising and small helpers shared by the front end and the admin.
 *
 * @package List_Of_Sites
 */

defined( 'ABSPATH' ) || exit;

/**
 * Default appearance / behaviour. Every key can be overridden per shortcode.
 *
 * @return array
 */
function iium_los_defaults() {
	return array(
		'layout'           => 'grid',
		'columns'          => 3,
		'card_style'       => 'elevated',
		'accent'           => '#0f6e6c',
		'radius'           => 14,
		'show_image'       => 1,
		'image_ratio'      => '16-9',
		'image_fit'        => 'cover',
		'placeholder_id'   => 0,
		'show_host'        => 1,
		'show_description' => 'all',
		'show_updated'     => 1,
		'show_button'      => 1,
		'button_text'      => '',
		'new_tab'          => 1,
		'show_search'      => 0,
		'show_contact'     => 1,
		'heading'          => '',
		'intro'            => '',
		'search_placeholder' => '',
		'no_results'       => '',
		'updated_label'    => '',
		'orderby'          => 'default',
		'limit'            => 0,
		'skip_first'       => 1,
	);
}

/**
 * Allowed values for the "choice" settings.
 *
 * @return array
 */
function iium_los_choices() {
	return array(
		'layout'      => array( 'grid', 'list' ),
		'columns'     => array( 2, 3, 4 ),
		'card_style'  => array( 'elevated', 'outline', 'flat' ),
		'image_ratio' => array( '16-9', '3-2', '4-3', '1-1' ),
		'image_fit'   => array( 'cover', 'contain' ),
		'orderby'     => array( 'default', 'name', 'updated' ),
	);
}

/**
 * Loose boolean parser for shortcode values ("yes", "1", "true", "on").
 *
 * @param mixed $value Raw value.
 * @return int 1 or 0.
 */
function iium_los_bool( $value ) {
	if ( ! is_scalar( $value ) ) {
		return 0;
	}
	return in_array( strtolower( trim( (string) $value ) ), array( '1', 'yes', 'true', 'on' ), true ) ? 1 : 0;
}

/**
 * Validate a settings array. Missing or invalid keys fall back to $base.
 * Used for the admin form, the stored option and shortcode overrides.
 *
 * @param mixed      $input Untrusted input.
 * @param array|null $base  Values to fall back to (defaults when null).
 * @return array
 */
function iium_los_sanitize_settings( $input, $base = null ) {
	$base  = is_array( $base ) ? $base : iium_los_defaults();
	$input = is_array( $input ) ? $input : array();
	$out   = $base;

	foreach ( iium_los_choices() as $key => $allowed ) {
		if ( isset( $input[ $key ] ) && is_scalar( $input[ $key ] ) ) {
			$value = is_int( $allowed[0] ) ? (int) $input[ $key ] : sanitize_key( str_replace( ':', '-', (string) $input[ $key ] ) );
			if ( in_array( $value, $allowed, true ) ) {
				$out[ $key ] = $value;
			}
		}
	}

	foreach ( array( 'show_image', 'show_host', 'show_updated', 'show_button', 'show_contact', 'new_tab', 'show_search', 'skip_first' ) as $key ) {
		if ( array_key_exists( $key, $input ) ) {
			$out[ $key ] = iium_los_bool( $input[ $key ] );
		}
	}

	// Descriptions: all | custom (only the ones typed under Site details) | none. Old on/off values still work.
	if ( isset( $input['show_description'] ) && is_scalar( $input['show_description'] ) ) {
		$mode = strtolower( trim( (string) $input['show_description'] ) );
		if ( in_array( $mode, array( '1', 'yes', 'true', 'on', 'all' ), true ) ) {
			$out['show_description'] = 'all';
		} elseif ( in_array( $mode, array( '0', 'no', 'false', 'off', 'none', '' ), true ) ) {
			$out['show_description'] = 'none';
		} elseif ( 'custom' === $mode ) {
			$out['show_description'] = 'custom';
		}
	}
	if ( ! in_array( $out['show_description'], array( 'all', 'custom', 'none' ), true ) ) {
		$out['show_description'] = in_array( $out['show_description'], array( 0, '0', false ), true ) ? 'none' : 'all'; // Legacy stored value.
	}

	if ( isset( $input['accent'] ) && is_string( $input['accent'] ) ) {
		$hex = sanitize_hex_color( trim( $input['accent'] ) );
		if ( $hex ) {
			$out['accent'] = strtolower( $hex );
		}
	}

	if ( isset( $input['radius'] ) && is_scalar( $input['radius'] ) ) {
		$out['radius'] = max( 0, min( 32, (int) $input['radius'] ) );
	}
	if ( isset( $input['limit'] ) && is_scalar( $input['limit'] ) ) {
		$out['limit'] = max( 0, min( 500, (int) $input['limit'] ) );
	}

	foreach ( array(
		'button_text'        => 40,
		'heading'            => 100,
		'intro'              => 300,
		'search_placeholder' => 60,
		'no_results'         => 120,
		'updated_label'      => 30,
	) as $key => $max ) {
		if ( isset( $input[ $key ] ) && is_scalar( $input[ $key ] ) ) {
			$out[ $key ] = mb_substr( sanitize_text_field( (string) $input[ $key ] ), 0, $max );
		}
	}

	if ( isset( $input['placeholder_id'] ) && is_scalar( $input['placeholder_id'] ) ) {
		$id                    = absint( $input['placeholder_id'] );
		$out['placeholder_id'] = ( $id && wp_attachment_is_image( $id ) ) ? $id : 0;
	}

	return $out;
}

/**
 * Stored settings merged over the defaults.
 *
 * @return array
 */
function iium_los_get_settings() {
	return iium_los_sanitize_settings( get_option( 'iium_los_settings', array() ) );
}

/**
 * Per-site pictures chosen in the media library: site key => attachment ID.
 *
 * @return array
 */
function iium_los_get_images() {
	$images = get_option( 'iium_los_images', array() );
	return is_array( $images ) ? $images : array();
}

/**
 * Stable key for a site URL (used to attach a picture to a site).
 *
 * @param string $url Site URL.
 * @return string
 */
function iium_los_site_key( $url ) {
	return md5( untrailingslashit( strtolower( trim( (string) $url ) ) ) );
}

/**
 * Text colour (white or near-black) with the best contrast on the accent colour.
 *
 * @param string $hex Hex colour, 3 or 6 digits.
 * @return string
 */
function iium_los_on_color( $hex ) {
	$hex = ltrim( (string) $hex, '#' );
	if ( 3 === strlen( $hex ) ) {
		$hex = $hex[0] . $hex[0] . $hex[1] . $hex[1] . $hex[2] . $hex[2];
	}
	if ( 6 !== strlen( $hex ) || ! ctype_xdigit( $hex ) ) {
		return '#ffffff';
	}

	$lum = 0;
	foreach ( array( 0.2126, 0.7152, 0.0722 ) as $i => $weight ) {
		$c    = hexdec( substr( $hex, $i * 2, 2 ) ) / 255;
		$c    = $c <= 0.03928 ? $c / 12.92 : pow( ( $c + 0.055 ) / 1.055, 2.4 );
		$lum += $weight * $c;
	}

	$white = 1.05 / ( $lum + 0.05 );
	$dark  = ( $lum + 0.05 ) / 0.06;
	return $white >= $dark ? '#ffffff' : '#111827';
}

/**
 * Per-site details typed in the admin: key => array( name, description, image_url, email, phone ).
 *
 * @return array
 */
function iium_los_get_details() {
	$details = get_option( 'iium_los_details', array() );
	return is_array( $details ) ? $details : array();
}

/**
 * Validate one site's details. Empty values are dropped.
 *
 * @param mixed $input Untrusted input.
 * @return array
 */
function iium_los_sanitize_detail( $input ) {
	$input = is_array( $input ) ? $input : array();
	$out   = array();

	$text = array(
		'name'        => 120,
		'description' => 300,
	);
	foreach ( $text as $key => $max ) {
		if ( isset( $input[ $key ] ) && is_scalar( $input[ $key ] ) ) {
			$value = mb_substr( sanitize_text_field( (string) $input[ $key ] ), 0, $max );
			if ( '' !== $value ) {
				$out[ $key ] = $value;
			}
		}
	}

	if ( isset( $input['image_url'] ) && is_string( $input['image_url'] ) ) {
		$url = esc_url_raw( trim( $input['image_url'] ), array( 'http', 'https' ) );
		if ( $url && strlen( $url ) <= 500 ) {
			$out['image_url'] = $url;
		}
	}

	if ( isset( $input['fit'] ) && is_string( $input['fit'] ) && in_array( $input['fit'], array( 'cover', 'contain' ), true ) ) {
		$out['fit'] = $input['fit'];
	}

	if ( isset( $input['email'] ) && is_string( $input['email'] ) ) {
		$email = sanitize_email( trim( $input['email'] ) );
		if ( $email && is_email( $email ) ) {
			$out['email'] = $email;
		}
	}

	if ( isset( $input['phone'] ) && is_string( $input['phone'] ) ) {
		$phone = trim( preg_replace( '/[^0-9+()\-. ]/', '', $input['phone'] ) );
		if ( preg_match( '/\d{5,}/', preg_replace( '/\D/', '', $phone ) ) ) {
			$out['phone'] = mb_substr( $phone, 0, 30 );
		}
	}

	return $out;
}
