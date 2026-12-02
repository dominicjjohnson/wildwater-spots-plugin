<?php
/**
 * Post type (wildwaterspot) and county taxonomy.
 *
 * @package WildwaterSpots
 */

defined( 'ABSPATH' ) || exit;

class WWS_Post_Types {

	public static function init() {
		add_action( 'init', array( __CLASS__, 'register' ), 5 );
		add_action( 'init', array( __CLASS__, 'maybe_flush' ), 99 );
		add_action( 'save_post_' . WWS_POST_TYPE, 'wws_flush_index' );
		add_action( 'deleted_post', 'wws_flush_index' );
		add_action( 'trashed_post', 'wws_flush_index' );
		add_action( 'edited_' . WWS_TAX, 'wws_flush_index' );
		add_filter( 'manage_' . WWS_POST_TYPE . '_posts_columns', array( __CLASS__, 'columns' ) );
		add_action( 'manage_' . WWS_POST_TYPE . '_posts_custom_column', array( __CLASS__, 'column' ), 10, 2 );
	}

	/**
	 * The taxonomy is registered first on purpose: its /{slug}/county/{term}/
	 * rules must come before the post type's attachment rules, which would
	 * otherwise swallow two-segment URLs under the same base.
	 */
	public static function register() {
		$slug = WWS_Settings::get( 'slug' );

		register_taxonomy(
			WWS_TAX,
			WWS_POST_TYPE,
			array(
				'labels'            => array(
					'name'          => __( 'Counties', 'wildwater-spots' ),
					'singular_name' => __( 'County', 'wildwater-spots' ),
					'all_items'     => __( 'All counties', 'wildwater-spots' ),
					'edit_item'     => __( 'Edit county', 'wildwater-spots' ),
					'add_new_item'  => __( 'Add county', 'wildwater-spots' ),
				),
				'public'            => true,
				'hierarchical'      => false,
				'show_in_rest'      => true,
				'show_admin_column' => true,
				'rewrite'           => array(
					'slug'       => $slug . '/county',
					'with_front' => false,
				),
			)
		);

		register_post_type(
			WWS_POST_TYPE,
			array(
				'labels'        => array(
					'name'               => __( 'Water spots', 'wildwater-spots' ),
					'singular_name'      => __( 'Water spot', 'wildwater-spots' ),
					'add_new_item'       => __( 'Add water spot', 'wildwater-spots' ),
					'edit_item'          => __( 'Edit water spot', 'wildwater-spots' ),
					'view_item'          => __( 'View water spot', 'wildwater-spots' ),
					'search_items'       => __( 'Search water spots', 'wildwater-spots' ),
					'not_found'          => __( 'No water spots found', 'wildwater-spots' ),
					'all_items'          => __( 'All water spots', 'wildwater-spots' ),
					'menu_name'          => __( 'Water spots', 'wildwater-spots' ),
				),
				'public'        => true,
				'show_in_rest'  => true,
				'menu_icon'     => 'dashicons-location-alt',
				'menu_position' => 25,
				'has_archive'   => $slug,
				'rewrite'       => array(
					'slug'       => $slug,
					'with_front' => false,
				),
				'supports'      => array( 'title', 'editor', 'excerpt', 'thumbnail', 'revisions' ),
				'taxonomies'    => array( WWS_TAX ),
			)
		);
	}

	/**
	 * Flush rewrite rules once after the slug setting changes.
	 */
	public static function maybe_flush() {
		if ( get_option( 'wws_flush_rewrite' ) ) {
			delete_option( 'wws_flush_rewrite' );
			flush_rewrite_rules();
		}
	}

	public static function columns( $cols ) {
		$new = array();
		foreach ( $cols as $key => $label ) {
			$new[ $key ] = $label;
			if ( 'title' === $key ) {
				$new['wws_status'] = __( 'Status', 'wildwater-spots' );
				$new['wws_sample'] = __( 'Latest sample', 'wildwater-spots' );
			}
		}
		return $new;
	}

	public static function column( $col, $post_id ) {
		if ( 'wws_status' === $col ) {
			$s = wws_status( get_post_meta( $post_id, '_wws_status', true ) );
			printf( '<span style="display:inline-block;width:9px;height:9px;border-radius:50%%;background:%s;margin-right:5px"></span>%s', esc_attr( $s['dot'] ), esc_html( $s['label'] ) );
			if ( '0' === get_post_meta( $post_id, '_wws_active', true ) ) {
				echo ' <em>' . esc_html__( '(no longer in source)', 'wildwater-spots' ) . '</em>';
			}
		}
		if ( 'wws_sample' === $col ) {
			$e = get_post_meta( $post_id, '_wws_ecoli', true );
			$d = get_post_meta( $post_id, '_wws_sample_date', true );
			echo '' !== $e ? esc_html( $e . ' cfu/100ml · ' . wws_format_date( $d ) ) : '—';
		}
	}
}
