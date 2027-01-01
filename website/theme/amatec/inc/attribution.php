<?php
/**
 * Enquiry source — where each contact form message and each Cal.com booking
 * came from (channel, source, medium, campaign, landing page, referrer, ad
 * click ids). The browser part is assets/js/attribution.js, which only keeps
 * first/last touch in a cookie after the visitor accepts Analytics cookies.
 *
 * Privacy rules enforced here (the browser is never trusted):
 *  - only whitelisted fields are kept, each cut to a short length;
 *  - any value that looks like an email address or a phone number is dropped;
 *  - the source record never holds a name, email or phone number. It is tied
 *    to the enquiry only by the WordPress message id or the Cal.com booking id.
 *
 * Saved in WordPress (Contact Messages → Source column, Booking sources list)
 * and pushed to the n8n webhook "Amatec website: enquiry source", which writes
 * marketing_analytics.amatec_enquiry_source. The webhook URL is a secret, so
 * it lives in the database (Settings → General), never in the theme.
 *
 * @package AMATEC
 */

if ( ! defined( 'ABSPATH' ) ) { exit; }

/**
 * Clean one touch (first or last) sent by the browser.
 *
 * @param mixed $t Raw touch.
 * @return array
 */
function amatec_clean_touch( $t ) {
	$out = array();
	if ( ! is_array( $t ) ) {
		return $out;
	}
	$fields = array(
		'ch'  => 30, 'src' => 80, 'med' => 60, 'cmp' => 100, 'trm' => 100, 'cnt' => 100,
		'ai'  => 30, 'lp' => 150, 'ref' => 150, 'ck' => 20, 'cv' => 120,
	);
	$channels = array( 'paid', 'email', 'ai_assistant', 'organic_search', 'social', 'campaign', 'referral', 'internal', 'direct' );
	foreach ( $fields as $k => $max ) {
		$v = isset( $t[ $k ] ) && is_scalar( $t[ $k ] ) ? trim( sanitize_text_field( (string) $t[ $k ] ) ) : '';
		if ( '' === $v || false !== strpos( $v, '@' ) ) {
			continue;
		}
		// utm style fields must not look like a phone number.
		if ( in_array( $k, array( 'src', 'med', 'cmp', 'trm', 'cnt' ), true ) && preg_match( '/\d{9,}/', $v ) ) {
			continue;
		}
		$out[ $k ] = function_exists( 'mb_substr' ) ? mb_substr( $v, 0, $max ) : substr( $v, 0, $max );
	}
	if ( isset( $out['ch'] ) && ! in_array( $out['ch'], $channels, true ) ) {
		unset( $out['ch'] );
	}
	if ( isset( $out['ck'] ) && ! in_array( $out['ck'], array( 'gclid', 'gbraid', 'wbraid', 'msclkid', 'fbclid', 'li_fat_id', 'ttclid', 'twclid' ), true ) ) {
		unset( $out['ck'], $out['cv'] );
	}
	return $out;
}

/**
 * Clean the whole source object from the browser.
 *
 * @param mixed $src Raw source: consent, ft, lt, page.
 * @return array
 */
function amatec_clean_source( $src ) {
	$src = is_array( $src ) ? $src : array();
	$page = isset( $src['page'] ) && is_scalar( $src['page'] ) ? sanitize_text_field( (string) $src['page'] ) : '';
	return array(
		'consent' => ( isset( $src['consent'] ) && 'yes' === $src['consent'] ) ? 'yes' : 'no',
		'ft'      => amatec_clean_touch( isset( $src['ft'] ) ? $src['ft'] : null ),
		'lt'      => amatec_clean_touch( isset( $src['lt'] ) ? $src['lt'] : null ),
		'page'    => substr( $page, 0, 150 ),
	);
}

/**
 * One line for humans: "ChatGPT (first visit: Google search)".
 *
 * @param array $s Clean source.
 * @return string
 */
function amatec_source_summary( array $s ) {
	$label = function ( $t ) {
		if ( empty( $t['ch'] ) ) {
			return '';
		}
		$names = array(
			'paid' => 'Paid', 'email' => 'Email', 'ai_assistant' => 'AI assistant', 'organic_search' => 'Organic search',
			'social' => 'Social', 'campaign' => 'Campaign', 'referral' => 'Referral', 'internal' => 'Own site', 'direct' => 'Direct',
		);
		$text = $names[ $t['ch'] ];
		$bit  = ! empty( $t['ai'] ) ? $t['ai'] : ( ! empty( $t['src'] ) ? $t['src'] : '' );
		if ( $bit && '(direct)' !== $bit ) {
			$text .= ' / ' . $bit;
		}
		if ( ! empty( $t['cmp'] ) ) {
			$text .= ' / ' . $t['cmp'];
		}
		return $text;
	};
	$last  = $label( $s['lt'] );
	$first = $label( $s['ft'] );
	if ( ! $last && ! $first ) {
		return 'Not known' . ( 'no' === $s['consent'] ? ' (visitor did not accept analytics cookies)' : '' );
	}
	$out = $last ? $last : $first;
	if ( $first && $first !== $last ) {
		$out .= ' (first visit: ' . $first . ')';
	}
	if ( 'no' === $s['consent'] ) {
		$out .= ' [no cookie consent: this page view only]';
	}
	return $out;
}

/**
 * Flatten a clean source for the database webhook.
 *
 * @param string $kind form|booking.
 * @param string $ref  Message id or booking uid.
 * @param array  $s    Clean source.
 * @param array  $more Extra keys (booking_start, event_slug).
 * @return array
 */
function amatec_source_record( $kind, $ref, array $s, array $more = array() ) {
	$rec = array(
		'type'     => 'source',
		'site'     => home_url( '/' ),
		'kind'     => $kind,
		'ref'      => (string) $ref,
		'received' => gmdate( 'c' ),
		'consent'  => $s['consent'],
		'page'     => $s['page'],
		'summary'  => amatec_source_summary( $s ),
	);
	foreach ( array( 'ft', 'lt' ) as $w ) {
		foreach ( array( 'ch', 'src', 'med', 'cmp', 'trm', 'cnt', 'ai', 'lp', 'ref', 'ck', 'cv' ) as $k ) {
			$rec[ $w . '_' . $k ] = isset( $s[ $w ][ $k ] ) ? $s[ $w ][ $k ] : '';
		}
	}
	return array_merge( $rec, $more );
}

/**
 * POST one source record to the n8n webhook (sent|failed|not_set).
 *
 * @param array $rec Record from amatec_source_record().
 * @return string
 */
function amatec_send_source( array $rec ) {
	$url = trim( (string) get_option( 'amatec_source_webhook', '' ) );
	if ( '' === $url ) {
		return 'not_set';
	}
	$response = wp_remote_post( $url, array(
		'timeout' => 6,
		'headers' => array( 'Content-Type' => 'application/json' ),
		'body'    => wp_json_encode( $rec ),
	) );
	$code = is_wp_error( $response ) ? 0 : (int) wp_remote_retrieve_response_code( $response );
	return ( $code >= 200 && $code < 300 ) ? 'sent' : 'failed';
}

/**
 * Save the source of a contact message (called from amatec_handle_contact).
 *
 * @param int   $post_id Message id.
 * @param mixed $raw     Raw source from the browser.
 * @return array { summary, clean }
 */
/**
 * Choices for the optional "How did you find us?" question. Stored as the label.
 *
 * @return array value => label
 */
function amatec_heard_options() {
	return array(
		'google'      => 'Google search',
		'ai'          => 'ChatGPT or another AI tool',
		'zoho'        => 'Zoho Marketplace',
		'linkedin'    => 'LinkedIn',
		'upwork'      => 'Upwork or Fiverr',
		'referral'    => 'Referral or a friend',
		'other'       => 'Other',
	);
}

function amatec_clean_heard( $v ) {
	$v   = is_string( $v ) ? trim( $v ) : '';
	$opt = amatec_heard_options();
	return isset( $opt[ $v ] ) ? $opt[ $v ] : '';
}

function amatec_save_message_source( $post_id, $raw, $heard = '' ) {
	$clean   = amatec_clean_source( $raw );
	$heard   = amatec_clean_heard( $heard );
	$summary = amatec_source_summary( $clean );
	if ( '' !== $heard ) {
		$summary .= ' | They said: ' . $heard;
	}
	if ( $post_id && ! is_wp_error( $post_id ) ) {
		update_post_meta( $post_id, 'cf_source', $summary );
		update_post_meta( $post_id, 'cf_source_json', wp_json_encode( $clean ) );
		if ( '' !== $heard ) {
			update_post_meta( $post_id, 'cf_heard', $heard );
		}
		$status = amatec_send_source( amatec_source_record( 'form', (string) $post_id, $clean, array( 'heard' => $heard ) ) );
		update_post_meta( $post_id, 'cf_source_sync', $status );
	}
	return array( 'summary' => $summary, 'clean' => $clean );
}

/* ------------------------------------------------------------------
 * Booking sources: /wp-json/amatec/v1/booking-source
 * Called by attribution.js on the page Cal.com sends people back to.
 * ------------------------------------------------------------------ */
function amatec_register_booking_source_cpt() {
	register_post_type( 'amatec_booking_src', array(
		'labels' => array(
			'name'          => __( 'Booking sources', 'amatec' ),
			'singular_name' => __( 'Booking source', 'amatec' ),
			'menu_name'     => __( 'Booking sources', 'amatec' ),
		),
		'public'          => false,
		'show_ui'         => true,
		'show_in_menu'    => true,
		'menu_icon'       => 'dashicons-calendar-alt',
		'menu_position'   => 28,
		'supports'        => array( 'title' ),
		'capability_type' => 'post',
		'capabilities'    => array( 'create_posts' => 'do_not_allow' ),
		'map_meta_cap'    => true,
	) );
}
add_action( 'init', 'amatec_register_booking_source_cpt' );

function amatec_register_booking_source_route() {
	register_rest_route( 'amatec/v1', '/booking-source', array(
		'methods'             => 'POST',
		'callback'            => 'amatec_handle_booking_source',
		'permission_callback' => '__return_true',
	) );
}
add_action( 'rest_api_init', 'amatec_register_booking_source_route' );

function amatec_handle_booking_source( WP_REST_Request $request ) {
	$p = $request->get_json_params();
	if ( empty( $p ) || ! is_array( $p ) ) {
		$raw = $request->get_body();
		$p   = $raw ? json_decode( $raw, true ) : array();
	}
	if ( ! is_array( $p ) ) {
		return new WP_REST_Response( array( 'ok' => false ), 400 );
	}

	// A light limit so the endpoint cannot be used to fill the database.
	$ip  = isset( $_SERVER['REMOTE_ADDR'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ) ) : '';
	$key = 'amatec_bsrc_' . md5( $ip );
	$n   = (int) get_transient( $key );
	if ( $n >= 10 ) {
		return new WP_REST_Response( array( 'ok' => false ), 429 );
	}
	set_transient( $key, $n + 1, HOUR_IN_SECONDS );

	$uid   = isset( $p['uid'] ) && is_scalar( $p['uid'] ) && preg_match( '/^[A-Za-z0-9]{8,40}$/', (string) $p['uid'] ) ? (string) $p['uid'] : '';
	$slug  = isset( $p['slug'] ) && is_scalar( $p['slug'] ) && preg_match( '/^[a-z0-9-]{1,60}$/', (string) $p['slug'] ) ? (string) $p['slug'] : '';
	$start = '';
	if ( isset( $p['start'] ) && is_scalar( $p['start'] ) ) {
		$ts = strtotime( (string) $p['start'] );
		if ( $ts ) {
			$start = gmdate( 'c', $ts );
		}
	}
	if ( '' === $uid && '' === $start ) {
		return new WP_REST_Response( array( 'ok' => false, 'reason' => 'no booking reference' ), 422 );
	}
	$clean = amatec_clean_source( isset( $p['src'] ) ? $p['src'] : array() );
	$ref   = '' !== $uid ? $uid : $slug . '@' . $start;

	$post_id = wp_insert_post( array(
		'post_type'   => 'amatec_booking_src',
		'post_status' => 'private',
		'post_title'  => sprintf( '%s — %s', $ref, amatec_source_summary( $clean ) ),
	), true );
	$status = amatec_send_source( amatec_source_record( 'booking', $ref, $clean, array(
		'booking_uid'   => $uid,
		'booking_start' => $start,
		'event_slug'    => $slug,
	) ) );
	if ( ! is_wp_error( $post_id ) ) {
		update_post_meta( $post_id, 'bk_uid', $uid );
		update_post_meta( $post_id, 'bk_start', $start );
		update_post_meta( $post_id, 'bk_slug', $slug );
		update_post_meta( $post_id, 'bk_source_json', wp_json_encode( $clean ) );
		update_post_meta( $post_id, 'bk_sync', $status );
	}
	return new WP_REST_Response( array( 'ok' => true ), 200 );
}

/* ------------------------------------------------------------------
 * Settings → General: the source webhook URL field.
 * ------------------------------------------------------------------ */
function amatec_source_webhook_setting() {
	register_setting( 'general', 'amatec_source_webhook', array(
		'type'              => 'string',
		'sanitize_callback' => 'esc_url_raw',
		'default'           => '',
	) );
	add_settings_field( 'amatec_source_webhook', __( 'Enquiry source webhook', 'amatec' ), 'amatec_source_webhook_field', 'general' );
}
add_action( 'admin_init', 'amatec_source_webhook_setting' );

function amatec_source_webhook_field() {
	printf(
		'<input type="url" class="regular-text code" id="amatec_source_webhook" name="amatec_source_webhook" value="%s" placeholder="https://n8n.amatec.in/webhook/...">',
		esc_attr( get_option( 'amatec_source_webhook', '' ) )
	);
	echo '<p class="description">' . esc_html__( 'The n8n webhook that saves where each enquiry and booking came from (no names, emails or phone numbers). Leave empty to keep the source in WordPress only.', 'amatec' ) . '</p>';
}

/* ------------------------------------------------------------------
 * Contact Messages list: Source column.
 * ------------------------------------------------------------------ */
function amatec_message_source_columns( $columns ) {
	$out = array();
	foreach ( $columns as $key => $label ) {
		$out[ $key ] = $label;
		if ( 'title' === $key ) {
			$out['cf_source'] = __( 'Source', 'amatec' );
		}
	}
	return $out;
}
add_filter( 'manage_amatec_message_posts_columns', 'amatec_message_source_columns' );

function amatec_message_source_column( $column, $post_id ) {
	if ( 'cf_source' !== $column ) {
		return;
	}
	$v = get_post_meta( $post_id, 'cf_source', true );
	echo esc_html( $v ? $v : __( 'Not tracked', 'amatec' ) );
}
add_action( 'manage_amatec_message_posts_custom_column', 'amatec_message_source_column', 10, 2 );
