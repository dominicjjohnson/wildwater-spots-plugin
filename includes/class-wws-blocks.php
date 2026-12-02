<?php
/**
 * Block registration and shared front-end assets.
 *
 * Blocks are written without a build step (plain wp.element in editor.js), so
 * the plugin can be cloned and used as-is.
 *
 * @package WildwaterSpots
 */

defined( 'ABSPATH' ) || exit;

class WWS_Blocks {

	public static function init() {
		add_action( 'init', array( __CLASS__, 'assets' ), 8 );
		add_action( 'init', array( __CLASS__, 'register' ), 10 );
	}

	public static function assets() {
		wp_register_style( 'wws-leaflet', WWS_URL . 'assets/vendor/leaflet/leaflet.css', array(), '1.9.4' );
		wp_register_script( 'wws-leaflet', WWS_URL . 'assets/vendor/leaflet/leaflet.js', array(), '1.9.4', array( 'in_footer' => true ) );

		wp_register_style( 'wws-spots', WWS_URL . 'assets/css/wildwater-spots.css', array( 'wws-leaflet' ), WWS_VERSION . '.' . filemtime( WWS_PATH . 'assets/css/wildwater-spots.css' ) );
		wp_register_script(
			'wws-view',
			WWS_URL . 'assets/js/view.js',
			array( 'wws-leaflet' ),
			WWS_VERSION . '.' . filemtime( WWS_PATH . 'assets/js/view.js' ),
			array(
				'in_footer' => true,
				'strategy'  => 'defer',
			)
		);
		wp_add_inline_script(
			'wws-view',
			'window.wwsConfig = ' . wp_json_encode(
				array(
					'endpoint' => esc_url_raw( rest_url( 'wildwater/v1/spots' ) ),
					'statuses' => wws_statuses(),
					'types'    => wws_water_types(),
					'i18n'     => array(
						'noData'      => __( 'No data', 'wildwater-spots' ),
						'viewDetails' => __( 'View details', 'wildwater-spots' ),
						'milesAway'   => __( '%s miles', 'wildwater-spots' ),
						'notFound'    => __( 'Couldn\'t find that place. Try a town name or full postcode.', 'wildwater-spots' ),
						'geoDenied'   => __( 'Couldn\'t get your location.', 'wildwater-spots' ),
						'results'     => __( '%d places', 'wildwater-spots' ),
						'noResults'   => __( 'No places match. Try a larger distance.', 'wildwater-spots' ),
						'showMore'    => __( 'Show more', 'wildwater-spots' ),
						'near'        => __( 'near %s', 'wildwater-spots' ),
						'yourLocation' => __( 'your location', 'wildwater-spots' ),
					),
				)
			) . ';',
			'before'
		);
	}

	public static function register() {
		register_block_type( WWS_PATH . 'blocks/spot-map' );
		register_block_type( WWS_PATH . 'blocks/spot-detail' );
	}
}
