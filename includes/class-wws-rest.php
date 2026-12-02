<?php
/**
 * Public REST endpoint used by the map block.
 *
 * GET /wp-json/wildwater/v1/spots[?lat=&lon=&radius=&county=]
 *
 * @package WildwaterSpots
 */

defined( 'ABSPATH' ) || exit;

class WWS_Rest {

	public static function init() {
		add_action( 'rest_api_init', array( __CLASS__, 'routes' ) );
	}

	public static function routes() {
		register_rest_route(
			'wildwater/v1',
			'/spots',
			array(
				'methods'             => 'GET',
				'permission_callback' => '__return_true',
				'callback'            => array( __CLASS__, 'spots' ),
				'args'                => array(
					'lat'    => array( 'type' => 'number' ),
					'lon'    => array( 'type' => 'number' ),
					'radius' => array(
						'type'    => 'number',
						'default' => 0,
					),
					'county' => array(
						'type'              => 'string',
						'sanitize_callback' => 'sanitize_title',
					),
				),
			)
		);
	}

	public static function spots( WP_REST_Request $req ) {
		$spots = wws_query_spots(
			array(
				'lat'    => $req->get_param( 'lat' ),
				'lon'    => $req->get_param( 'lon' ),
				'radius' => (float) $req->get_param( 'radius' ),
				'county' => (string) $req->get_param( 'county' ),
			)
		);
		$res = rest_ensure_response(
			array(
				'spots' => $spots,
				'count' => count( $spots ),
			)
		);
		$res->header( 'Cache-Control', 'public, max-age=900' );
		return $res;
	}
}
