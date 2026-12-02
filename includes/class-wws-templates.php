<?php
/**
 * Page templates for spots, the listing page and county pages.
 *
 * Block themes get plugin-registered block templates (editable in the Site
 * Editor, using the theme's own header and footer parts). Classic themes get
 * PHP templates that wrap the same blocks in get_header()/get_footer().
 *
 * @package WildwaterSpots
 */

defined( 'ABSPATH' ) || exit;

class WWS_Templates {

	public static function init() {
		add_action( 'init', array( __CLASS__, 'register_block_templates' ), 20 );
		add_filter( 'template_include', array( __CLASS__, 'classic_template' ), 99 );
	}

	/** Block markup for each template's main area. */
	public static function bodies() {
		$title = esc_html( WWS_Settings::get( 'archive_title' ) );
		$intro = esc_html( WWS_Settings::get( 'archive_intro' ) );

		$hero_open  = '<!-- wp:group {"align":"full","className":"wws-archive-hero","style":{"spacing":{"padding":{"top":"2.5rem","bottom":"2.5rem","left":"16px","right":"16px"}}},"layout":{"type":"constrained"}} --><div class="wp-block-group alignfull wws-archive-hero" style="padding-top:2.5rem;padding-right:16px;padding-bottom:2.5rem;padding-left:16px">';
		$hero_close = '</div><!-- /wp:group -->';

		return array(
			'single-' . WWS_POST_TYPE   => '<!-- wp:wildwater/spot-detail {"align":"wide"} /-->',

			'archive-' . WWS_POST_TYPE  => $hero_open
				. '<!-- wp:heading {"level":1} --><h1 class="wp-block-heading">' . $title . '</h1><!-- /wp:heading -->'
				. '<!-- wp:paragraph --><p>' . $intro . '</p><!-- /wp:paragraph -->'
				. $hero_close
				. '<!-- wp:group {"style":{"spacing":{"padding":{"left":"16px","right":"16px","bottom":"3rem"}}},"layout":{"type":"constrained","contentSize":"1200px"}} --><div class="wp-block-group" style="padding-right:16px;padding-bottom:3rem;padding-left:16px">'
				. '<!-- wp:wildwater/spot-map {"scope":"all","height":560} /-->'
				. '<!-- wp:heading --><h2 class="wp-block-heading">' . esc_html__( 'Browse by county', 'wildwater-spots' ) . '</h2><!-- /wp:heading -->'
				. '<!-- wp:tag-cloud {"taxonomy":"' . WWS_TAX . '","className":"wws-counties","smallestFontSize":"0.9rem","largestFontSize":"0.9rem"} /-->'
				. '</div><!-- /wp:group -->',

			'taxonomy-' . WWS_TAX       => $hero_open
				. '<!-- wp:query-title {"type":"archive","showPrefix":false} /-->'
				. '<!-- wp:paragraph --><p>' . esc_html__( 'Latest official water quality for beaches, lakes and rivers in this county.', 'wildwater-spots' ) . '</p><!-- /wp:paragraph -->'
				. '<!-- wp:term-description /-->'
				. $hero_close
				. '<!-- wp:group {"style":{"spacing":{"padding":{"left":"16px","right":"16px","bottom":"3rem"}}},"layout":{"type":"constrained","contentSize":"1200px"}} --><div class="wp-block-group" style="padding-right:16px;padding-bottom:3rem;padding-left:16px">'
				. '<!-- wp:wildwater/spot-map {"scope":"current","showSearch":false,"height":520} /-->'
				. '<!-- wp:paragraph --><p><a href="' . esc_url( get_post_type_archive_link( WWS_POST_TYPE ) ) . '">' . esc_html__( '← All counties', 'wildwater-spots' ) . '</a></p><!-- /wp:paragraph -->'
				. '</div><!-- /wp:group -->',
		);
	}

	public static function register_block_templates() {
		if ( ! function_exists( 'register_block_template' ) || ! wp_is_block_theme() ) {
			return;
		}
		$labels = array(
			'single-' . WWS_POST_TYPE  => array( __( 'Single water spot', 'wildwater-spots' ), __( 'A water spot page with readings, map and notes.', 'wildwater-spots' ) ),
			'archive-' . WWS_POST_TYPE => array( __( 'Water spots listing', 'wildwater-spots' ), __( 'The map of all water spots.', 'wildwater-spots' ) ),
			'taxonomy-' . WWS_TAX      => array( __( 'Water spots by county', 'wildwater-spots' ), __( 'Water spots in one county.', 'wildwater-spots' ) ),
		);
		foreach ( self::bodies() as $slug => $body ) {
			register_block_template(
				'wildwater-spots//' . $slug,
				array(
					'title'       => $labels[ $slug ][0],
					'description' => $labels[ $slug ][1],
					'post_types'  => 0 === strpos( $slug, 'single-' ) ? array( WWS_POST_TYPE ) : array(),
					'content'     => '<!-- wp:template-part {"slug":"header","tagName":"header"} /-->'
						. '<!-- wp:group {"tagName":"main","layout":{"type":"default"}} --><main class="wp-block-group">'
						. $body
						. '</main><!-- /wp:group -->'
						. '<!-- wp:template-part {"slug":"footer","tagName":"footer"} /-->',
				)
			);
		}
	}

	/**
	 * Classic-theme fallback.
	 *
	 * @param string $template Template path.
	 * @return string
	 */
	public static function classic_template( $template ) {
		if ( wp_is_block_theme() ) {
			return $template;
		}
		$slug = null;
		if ( is_singular( WWS_POST_TYPE ) ) {
			$slug = 'single-' . WWS_POST_TYPE;
		} elseif ( is_post_type_archive( WWS_POST_TYPE ) ) {
			$slug = 'archive-' . WWS_POST_TYPE;
		} elseif ( is_tax( WWS_TAX ) ) {
			$slug = 'taxonomy-' . WWS_TAX;
		}
		if ( ! $slug ) {
			return $template;
		}
		// Let a theme override with its own file.
		$theme = locate_template( array( $slug . '.php' ) );
		if ( $theme ) {
			return $theme;
		}
		$GLOBALS['wws_classic_body'] = self::bodies()[ $slug ];
		return WWS_PATH . 'templates/classic.php';
	}
}
