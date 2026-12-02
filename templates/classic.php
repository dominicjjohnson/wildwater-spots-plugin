<?php
/**
 * Classic-theme wrapper for Wildwater Spots pages.
 *
 * @package WildwaterSpots
 */

defined( 'ABSPATH' ) || exit;

get_header();
?>
<main id="primary" class="site-main wws-classic">
	<?php
	if ( have_posts() && is_singular() ) {
		the_post();
	}
	echo do_blocks( $GLOBALS['wws_classic_body'] ); // phpcs:ignore WordPress.Security.EscapeOutput
	?>
</main>
<?php
get_footer();
