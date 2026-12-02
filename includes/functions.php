<?php
/**
 * Shared helpers: status scale, water types, distance maths and the cached spot index.
 *
 * @package WildwaterSpots
 */

defined( 'ABSPATH' ) || exit;

/**
 * The status scale used for pins, pills and list dots.
 *
 * `dot` is the pin/marker colour, `text`/`bg` are used for pills (text is
 * darkened where needed so it stays readable on the pale background).
 *
 * @return array<string,array<string,string>>
 */
function wws_statuses() {
	$statuses = array(
		'excellent'  => array(
			'label' => __( 'Excellent', 'wildwater-spots' ),
			'dot'   => '#27AE60',
			'text'  => '#1E7D46',
			'bg'    => '#E4F7EC',
		),
		'good'       => array(
			'label' => __( 'Good', 'wildwater-spots' ),
			'dot'   => '#2ECC71',
			'text'  => '#1E8449',
			'bg'    => '#E8F8F0',
		),
		'sufficient' => array(
			'label' => __( 'Sufficient', 'wildwater-spots' ),
			'dot'   => '#F39C12',
			'text'  => '#9A5B00',
			'bg'    => '#FEF3E0',
		),
		'poor'       => array(
			'label' => __( 'Poor', 'wildwater-spots' ),
			'dot'   => '#E74C3C',
			'text'  => '#B03A2E',
			'bg'    => '#FDE8E6',
		),
		'closed'     => array(
			'label' => __( 'Closed', 'wildwater-spots' ),
			'dot'   => '#5D6D7E',
			'text'  => '#3D4B59',
			'bg'    => '#EAEDF0',
		),
		'unknown'    => array(
			'label' => __( 'No data', 'wildwater-spots' ),
			'dot'   => '#BDC3C7',
			'text'  => '#5F6A6A',
			'bg'    => '#F0F0F0',
		),
	);
	return apply_filters( 'wildwater_spots_statuses', $statuses );
}

/**
 * Status config for a key, falling back to "unknown".
 *
 * @param string $key Status key.
 * @return array<string,string>
 */
function wws_status( $key ) {
	$all = wws_statuses();
	return isset( $all[ $key ] ) ? $all[ $key ] : $all['unknown'];
}

/**
 * Human labels for water types.
 *
 * @return array<string,string>
 */
function wws_water_types() {
	return apply_filters(
		'wildwater_spots_water_types',
		array(
			'coastal' => __( 'Coastal', 'wildwater-spots' ),
			'estuary' => __( 'Estuary', 'wildwater-spots' ),
			'river'   => __( 'River', 'wildwater-spots' ),
			'lake'    => __( 'Lake', 'wildwater-spots' ),
		)
	);
}

/**
 * Label for a water type key.
 *
 * @param string $key Water type key.
 * @return string
 */
function wws_water_type_label( $key ) {
	$types = wws_water_types();
	return isset( $types[ $key ] ) ? $types[ $key ] : '';
}

/**
 * Great-circle distance in miles.
 *
 * @param float $lat1 Latitude A.
 * @param float $lon1 Longitude A.
 * @param float $lat2 Latitude B.
 * @param float $lon2 Longitude B.
 * @return float
 */
function wws_distance_miles( $lat1, $lon1, $lat2, $lon2 ) {
	$r    = 3958.8;
	$dlat = deg2rad( $lat2 - $lat1 );
	$dlon = deg2rad( $lon2 - $lon1 );
	$a    = sin( $dlat / 2 ) ** 2 + cos( deg2rad( $lat1 ) ) * cos( deg2rad( $lat2 ) ) * sin( $dlon / 2 ) ** 2;
	return $r * 2 * atan2( sqrt( $a ), sqrt( 1 - $a ) );
}

/**
 * Format an ISO date/time string for display in the site's date format.
 *
 * @param string $iso ISO 8601 date or date-time.
 * @return string
 */
function wws_format_date( $iso ) {
	if ( ! $iso ) {
		return '';
	}
	$ts = strtotime( $iso );
	return $ts ? date_i18n( get_option( 'date_format' ), $ts ) : '';
}

/**
 * All published spots as a light array, cached until the next sync or edit.
 *
 * Used by the REST endpoint, the map block's server-rendered list and the
 * "nearby" section, so 400+ spots cost one query per cache rebuild.
 *
 * @return array<int,array<string,mixed>>
 */
function wws_get_index() {
	$cached = get_transient( 'wws_index' );
	if ( is_array( $cached ) ) {
		return $cached;
	}

	$ids = get_posts(
		array(
			'post_type'              => WWS_POST_TYPE,
			'post_status'            => 'publish',
			'posts_per_page'         => -1,
			'fields'                 => 'ids',
			'orderby'                => 'title',
			'order'                  => 'ASC',
			'no_found_rows'          => true,
			'update_post_term_cache' => false,
		)
	);
	update_meta_cache( 'post', $ids );
	update_object_term_cache( $ids, WWS_POST_TYPE );

	$index = array();
	foreach ( $ids as $id ) {
		$lat = get_post_meta( $id, '_wws_lat', true );
		$lon = get_post_meta( $id, '_wws_lon', true );
		if ( '' === $lat || '' === $lon ) {
			continue;
		}
		$terms   = get_the_terms( $id, WWS_TAX );
		$term    = ( $terms && ! is_wp_error( $terms ) ) ? $terms[0] : null;
		$ecoli   = get_post_meta( $id, '_wws_ecoli', true );
		$index[] = array(
			'id'         => $id,
			'name'       => html_entity_decode( get_the_title( $id ), ENT_QUOTES, 'UTF-8' ),
			'url'        => get_permalink( $id ),
			'lat'        => (float) $lat,
			'lon'        => (float) $lon,
			'county'     => $term ? $term->name : '',
			'countySlug' => $term ? $term->slug : '',
			'type'       => (string) get_post_meta( $id, '_wws_water_type', true ),
			'status'     => get_post_meta( $id, '_wws_status', true ) ? get_post_meta( $id, '_wws_status', true ) : 'unknown',
			'ecoli'      => '' === $ecoli ? null : (int) $ecoli,
			'sampleDate' => (string) get_post_meta( $id, '_wws_sample_date', true ),
			'active'     => '0' !== get_post_meta( $id, '_wws_active', true ),
		);
	}

	set_transient( 'wws_index', $index, DAY_IN_SECONDS );
	return $index;
}

/**
 * Drop the cached index (after a sync or an edit).
 */
function wws_flush_index() {
	delete_transient( 'wws_index' );
}

/**
 * Filter the index by scope.
 *
 * @param array $args {
 *     @type float  $lat    Centre latitude (radius scope).
 *     @type float  $lon    Centre longitude (radius scope).
 *     @type float  $radius Radius in miles; 0 = no radius filter.
 *     @type string $county County term slug.
 *     @type int    $exclude Post ID to leave out.
 *     @type int    $limit  Max results; 0 = all.
 * }
 * @return array<int,array<string,mixed>> Spots, with `distance` when a centre is given (sorted nearest first).
 */
function wws_query_spots( $args = array() ) {
	$args = wp_parse_args(
		$args,
		array(
			'lat'     => null,
			'lon'     => null,
			'radius'  => 0,
			'county'  => '',
			'exclude' => 0,
			'limit'   => 0,
		)
	);

	$has_centre = is_numeric( $args['lat'] ) && is_numeric( $args['lon'] );
	$out        = array();
	foreach ( wws_get_index() as $spot ) {
		if ( $args['exclude'] && (int) $args['exclude'] === $spot['id'] ) {
			continue;
		}
		if ( $args['county'] && $args['county'] !== $spot['countySlug'] ) {
			continue;
		}
		if ( $has_centre ) {
			$spot['distance'] = round( wws_distance_miles( (float) $args['lat'], (float) $args['lon'], $spot['lat'], $spot['lon'] ), 1 );
			if ( $args['radius'] > 0 && $spot['distance'] > (float) $args['radius'] ) {
				continue;
			}
		}
		$out[] = $spot;
	}

	if ( $has_centre ) {
		usort(
			$out,
			function ( $a, $b ) {
				return $a['distance'] <=> $b['distance'];
			}
		);
	}
	if ( $args['limit'] > 0 ) {
		$out = array_slice( $out, 0, (int) $args['limit'] );
	}
	return $out;
}
