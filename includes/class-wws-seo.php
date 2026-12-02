<?php
/**
 * Search-engine output for spot pages: schema.org JSON-LD, and generated
 * titles/meta descriptions that only apply when an editor hasn't written one.
 *
 * Works with Yoast SEO when present (and Yoast then includes the post type
 * and counties in its XML sitemap automatically); otherwise outputs its own
 * meta description and relies on the core WordPress sitemap.
 *
 * @package WildwaterSpots
 */

defined( 'ABSPATH' ) || exit;

class WWS_SEO {

	public static function init() {
		add_action( 'wp_head', array( __CLASS__, 'json_ld' ), 20 );
		// Wait until every plugin is loaded: this one loads before Yoast alphabetically.
		add_action( 'plugins_loaded', array( __CLASS__, 'integrations' ) );
	}

	public static function integrations() {
		if ( defined( 'WPSEO_VERSION' ) ) {
			add_filter( 'wpseo_title', array( __CLASS__, 'yoast_title' ) );
			add_filter( 'wpseo_opengraph_title', array( __CLASS__, 'yoast_title' ) );
			add_filter( 'wpseo_metadesc', array( __CLASS__, 'yoast_desc' ) );
			add_filter( 'wpseo_opengraph_desc', array( __CLASS__, 'yoast_desc' ) );
			add_action( 'wpseo_add_opengraph_images', array( __CLASS__, 'yoast_image' ) );
		} else {
			add_filter( 'document_title_parts', array( __CLASS__, 'core_title' ) );
			add_action( 'wp_head', array( __CLASS__, 'core_desc' ), 1 );
		}
	}

	private static function spot_id() {
		return is_singular( WWS_POST_TYPE ) ? get_queried_object_id() : 0;
	}

	/** Default <title> text for a spot, e.g. "Spittal water quality – Northumberland". */
	public static function title( $post_id ) {
		$terms  = get_the_terms( $post_id, WWS_TAX );
		$county = ( $terms && ! is_wp_error( $terms ) ) ? $terms[0]->name : '';
		/* translators: %s: place */
		$t = sprintf( __( '%s water quality', 'wildwater-spots' ), get_the_title( $post_id ) );
		return $county ? $t . ' – ' . $county : $t;
	}

	public static function description( $post_id ) {
		if ( has_excerpt( $post_id ) ) {
			return wp_strip_all_tags( get_the_excerpt( $post_id ) );
		}
		$source = WWS_Sync::source( get_post_meta( $post_id, '_wws_source', true ) );
		$text   = $source ? $source->summary( $post_id ) : '';
		if ( ! $text ) {
			$text = wp_trim_words( (string) get_post_meta( $post_id, '_wws_description', true ), 30 );
		}
		return $text;
	}

	/** Titles for the listing and county pages (Yoast's defaults read "Water spots Archive"). */
	private static function archive_title() {
		if ( is_post_type_archive( WWS_POST_TYPE ) ) {
			return WWS_Settings::get( 'archive_title' );
		}
		if ( is_tax( WWS_TAX ) ) {
			/* translators: %s: county */
			return sprintf( __( '%s water quality: beaches, lakes and rivers', 'wildwater-spots' ), single_term_title( '', false ) );
		}
		return '';
	}

	public static function yoast_title( $title ) {
		$archive = self::archive_title();
		if ( $archive ) {
			return $archive . ' | ' . get_bloginfo( 'name' );
		}
		$id = self::spot_id();
		if ( ! $id || ! class_exists( 'WPSEO_Meta' ) ) {
			return $title;
		}
		if ( '' !== WPSEO_Meta::get_value( 'title', $id ) ) {
			return $title; // Editor set one.
		}
		return self::title( $id ) . ' | ' . get_bloginfo( 'name' );
	}

	public static function yoast_desc( $desc ) {
		$id = self::spot_id();
		if ( ! $id || ( class_exists( 'WPSEO_Meta' ) && '' !== WPSEO_Meta::get_value( 'metadesc', $id ) ) ) {
			return $desc;
		}
		$generated = self::description( $id );
		return $generated ? $generated : $desc;
	}

	public static function yoast_image( $container ) {
		$id = self::spot_id();
		if ( $id && ! has_post_thumbnail( $id ) ) {
			$img = get_post_meta( $id, '_wws_image', true );
			if ( $img ) {
				$container->add_image( $img );
			}
		}
	}

	public static function core_title( $parts ) {
		$archive = self::archive_title();
		if ( $archive ) {
			$parts['title'] = $archive;
			return $parts;
		}
		$id = self::spot_id();
		if ( $id ) {
			$parts['title'] = self::title( $id );
		}
		return $parts;
	}

	public static function core_desc() {
		$id = self::spot_id();
		if ( $id ) {
			$d = self::description( $id );
			if ( $d ) {
				echo '<meta name="description" content="' . esc_attr( $d ) . '">' . "\n";
			}
		}
	}

	public static function json_ld() {
		$id = self::spot_id();
		if ( ! $id ) {
			return;
		}
		$types = array(
			'coastal' => 'Beach',
			'estuary' => 'BodyOfWater',
			'river'   => 'RiverBodyOfWater',
			'lake'    => 'LakeBodyOfWater',
		);
		$wt     = get_post_meta( $id, '_wws_water_type', true );
		$terms  = get_the_terms( $id, WWS_TAX );
		$county = ( $terms && ! is_wp_error( $terms ) ) ? $terms[0]->name : '';
		$image  = has_post_thumbnail( $id ) ? get_the_post_thumbnail_url( $id, 'large' ) : get_post_meta( $id, '_wws_image', true );

		$data = array(
			'@context'    => 'https://schema.org',
			'@type'       => isset( $types[ $wt ] ) ? $types[ $wt ] : 'Place',
			'name'        => get_the_title( $id ),
			'url'         => get_permalink( $id ),
			'description' => self::description( $id ),
			'geo'         => array(
				'@type'     => 'GeoCoordinates',
				'latitude'  => (float) get_post_meta( $id, '_wws_lat', true ),
				'longitude' => (float) get_post_meta( $id, '_wws_lon', true ),
			),
			'address'     => array_filter(
				array(
					'@type'          => 'PostalAddress',
					'addressRegion'  => $county,
					'addressCountry' => 'GB',
				)
			),
		);
		if ( $image ) {
			$data['image'] = $image;
		}
		$class = get_post_meta( $id, '_wws_classification', true );
		if ( $class ) {
			$data['additionalProperty'] = array(
				array(
					'@type' => 'PropertyValue',
					'name'  => 'Bathing water classification',
					'value' => $class,
				),
			);
			$ecoli = get_post_meta( $id, '_wws_ecoli', true );
			if ( '' !== $ecoli ) {
				$data['additionalProperty'][] = array(
					'@type'    => 'PropertyValue',
					'name'     => 'E. coli (latest sample)',
					'value'    => (int) $ecoli,
					'unitText' => 'cfu/100ml',
				);
			}
		}
		$data = apply_filters( 'wildwater_spots_json_ld', $data, $id );
		echo '<script type="application/ld+json">' . wp_json_encode( $data, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE ) . "</script>\n";
	}
}
