<?php
/**
 * Server render for wildwater/spot-detail: the whole spot page body.
 *
 * Everything that matters for search (name, county, rating, reading, date,
 * description, nearby links) is plain HTML. JavaScript only draws the map.
 *
 * @var array    $attributes Block attributes.
 * @var string   $content    Inner content (unused).
 * @var WP_Block $block      Block instance.
 *
 * @package WildwaterSpots
 */

defined( 'ABSPATH' ) || exit;

$post_id = isset( $block->context['postId'] ) ? (int) $block->context['postId'] : get_the_ID();
if ( ! $post_id || WWS_POST_TYPE !== get_post_type( $post_id ) ) {
	return;
}

// The page body includes post content; guard against the block being placed inside it.
if ( ! empty( $GLOBALS['wws_rendering_detail'] ) ) {
	return;
}
$GLOBALS['wws_rendering_detail'] = true;

$source   = WWS_Sync::source( get_post_meta( $post_id, '_wws_source', true ) );
$title    = get_the_title( $post_id );
$lat      = (float) get_post_meta( $post_id, '_wws_lat', true );
$lon      = (float) get_post_meta( $post_id, '_wws_lon', true );
$status   = get_post_meta( $post_id, '_wws_status', true );
$status   = $status ? $status : 'unknown';
$st       = wws_status( $status );
$type     = wws_water_type_label( get_post_meta( $post_id, '_wws_water_type', true ) );
$terms    = get_the_terms( $post_id, WWS_TAX );
$county   = ( $terms && ! is_wp_error( $terms ) ) ? $terms[0] : null;
$active   = '0' !== get_post_meta( $post_id, '_wws_active', true );
$desc     = get_post_meta( $post_id, '_wws_description', true );
$image    = get_post_meta( $post_id, '_wws_image', true );
$profile  = json_decode( (string) get_post_meta( $post_id, '_wws_profile', true ), true );
$src_url  = get_post_meta( $post_id, '_wws_source_url', true );
$synced   = (int) get_post_meta( $post_id, '_wws_synced_at', true );
$heavy    = '1' === get_post_meta( $post_id, '_wws_heavy_rain', true );
$designed = '1' === get_post_meta( $post_id, '_wws_designated', true );
$nearby   = wws_query_spots(
	array(
		'lat'     => $lat,
		'lon'     => $lon,
		'radius'  => 40,
		'exclude' => $post_id,
		'limit'   => 6,
	)
);
$slug     = WWS_Settings::get( 'slug' );

$swim_labels = array(
	'designated' => __( 'Designated bathing water', 'wildwater-spots' ),
	'permitted'  => __( 'Swimming permitted', 'wildwater-spots' ),
	'restricted' => __( 'Restricted: permission or membership needed', 'wildwater-spots' ),
	'prohibited' => __( 'No swimming', 'wildwater-spots' ),
);
$swim = get_post_meta( $post_id, 'wws_swim_status', true );
if ( ! $swim && $designed ) {
	$swim = 'designated';
}

$editorial = array(
	'wws_access'     => __( 'Getting there and access', 'wildwater-spots' ),
	'wws_parking'    => __( 'Parking', 'wildwater-spots' ),
	'wws_facilities' => __( 'Facilities', 'wildwater-spots' ),
	'wws_safety'     => __( 'Safety notes', 'wildwater-spots' ),
);

$post        = get_post( $post_id );
$has_content = '' !== trim( wp_strip_all_tags( $post->post_content ) );

$mini = array(
	'lat'    => $lat,
	'lon'    => $lon,
	'name'   => $title,
	'status' => $status,
	'nearby' => array_map(
		function ( $s ) {
			return array_intersect_key( $s, array_flip( array( 'name', 'url', 'lat', 'lon', 'status', 'ecoli' ) ) );
		},
		$nearby
	),
);

$wrapper = get_block_wrapper_attributes( array( 'class' => 'wws-spot' ) );
?>
<article <?php echo $wrapper; // phpcs:ignore WordPress.Security.EscapeOutput ?>>

	<header class="wws-hero">
		<nav class="wws-crumbs" aria-label="<?php esc_attr_e( 'Breadcrumb', 'wildwater-spots' ); ?>">
			<a href="<?php echo esc_url( get_post_type_archive_link( WWS_POST_TYPE ) ); ?>"><?php echo esc_html( WWS_Settings::get( 'archive_title' ) ); ?></a>
			<?php if ( $county ) : ?>
				<span aria-hidden="true">›</span> <a href="<?php echo esc_url( get_term_link( $county ) ); ?>"><?php echo esc_html( $county->name ); ?></a>
			<?php endif; ?>
		</nav>
		<h1 class="wws-hero__title">
			<?php
			/* translators: %s: place name */
			echo esc_html( sprintf( __( '%s water quality', 'wildwater-spots' ), $title ) );
			?>
		</h1>
		<div class="wws-hero__meta">
			<span class="wws-pill wws-pill--lg" style="<?php echo esc_attr( "color:{$st['text']};background:{$st['bg']}" ); ?>"><span class="wws-dot" style="<?php echo esc_attr( 'background:' . $st['dot'] ); ?>"></span><?php echo esc_html( $st['label'] ); ?></span>
			<span><?php echo esc_html( implode( ' · ', array_filter( array( $county ? $county->name : '', $type ) ) ) ); ?></span>
			<?php if ( $swim && isset( $swim_labels[ $swim ] ) ) : ?>
				<span class="wws-tag wws-tag--<?php echo esc_attr( $swim ); ?>"><?php echo esc_html( $swim_labels[ $swim ] ); ?></span>
			<?php endif; ?>
		</div>
	</header>

	<?php if ( ! $active ) : ?>
		<p class="wws-notice wws-notice--warn"><?php esc_html_e( 'This location is no longer in the source\'s current list, so the readings below are not being updated.', 'wildwater-spots' ); ?></p>
	<?php endif; ?>

	<div class="wws-layout">
		<div class="wws-layout__main">

			<?php echo $source ? $source->render_readings( $post_id ) : ''; // phpcs:ignore WordPress.Security.EscapeOutput ?>

			<?php if ( $has_content ) : ?>
			<section class="wws-card wws-prose">
				<?php echo apply_filters( 'the_content', $post->post_content ); // phpcs:ignore WordPress.Security.EscapeOutput ?>
			</section>
			<?php endif; ?>

			<?php
			$notes = array();
			foreach ( $editorial as $key => $label ) {
				$v = trim( (string) get_post_meta( $post_id, $key, true ) );
				if ( '' !== $v ) {
					$notes[ $label ] = $v;
				}
			}
			if ( $notes ) :
				?>
			<section class="wws-card" aria-labelledby="wws-visit-h">
				<h2 id="wws-visit-h" class="wws-card__title"><?php echo esc_html( sprintf( __( 'Visiting %s', 'wildwater-spots' ), $title ) ); ?></h2>
				<dl class="wws-notes">
					<?php foreach ( $notes as $label => $text ) : ?>
						<dt><?php echo esc_html( $label ); ?></dt>
						<dd><?php echo wp_kses_post( wpautop( $text ) ); ?></dd>
					<?php endforeach; ?>
				</dl>
			</section>
			<?php endif; ?>

			<?php if ( $desc || $image || $profile ) : ?>
			<section class="wws-card" aria-labelledby="wws-about-h">
				<h2 id="wws-about-h" class="wws-card__title"><?php echo esc_html( sprintf( __( 'About %s', 'wildwater-spots' ), $title ) ); ?></h2>
				<?php if ( $image ) : ?>
					<figure class="wws-figure">
						<img src="<?php echo esc_url( $image ); ?>" alt="<?php echo esc_attr( sprintf( __( 'View of %s', 'wildwater-spots' ), $title ) ); ?>" loading="lazy" decoding="async">
						<figcaption><?php esc_html_e( 'Photo: Environment Agency bathing water profile', 'wildwater-spots' ); ?></figcaption>
					</figure>
				<?php endif; ?>
				<?php if ( $desc ) : ?>
					<p class="wws-lead"><?php echo esc_html( $desc ); ?></p>
				<?php endif; ?>
				<?php if ( $heavy ) : ?>
					<p><?php esc_html_e( 'The Environment Agency notes that water quality here can be affected by heavy rain. Avoid swimming for a day or two after a downpour.', 'wildwater-spots' ); ?></p>
				<?php endif; ?>

				<?php if ( is_array( $profile ) && $profile ) : ?>
					<h3 class="wws-h3"><?php esc_html_e( 'What affects water quality here', 'wildwater-spots' ); ?></h3>
					<div class="wws-accordion">
						<?php foreach ( $profile as $i => $section ) : ?>
							<details<?php echo 0 === $i ? ' open' : ''; ?>>
								<summary><?php echo esc_html( $section['heading'] ); ?></summary>
								<?php echo wp_kses_post( wpautop( esc_html( $section['text'] ) ) ); ?>
							</details>
						<?php endforeach; ?>
					</div>
				<?php endif; ?>
			</section>
			<?php endif; ?>

			<?php if ( $nearby ) : ?>
			<section class="wws-card" aria-labelledby="wws-nearby-h">
				<h2 id="wws-nearby-h" class="wws-card__title"><?php echo esc_html( sprintf( __( 'Water quality near %s', 'wildwater-spots' ), $title ) ); ?></h2>
				<ul class="wws-list wws-list--plain">
					<?php foreach ( $nearby as $n ) : $ns = wws_status( $n['status'] ); ?>
					<li class="wws-row">
						<a href="<?php echo esc_url( $n['url'] ); ?>">
							<span class="wws-dot" style="<?php echo esc_attr( 'background:' . $ns['dot'] ); ?>"></span>
							<span class="wws-row__main">
								<span class="wws-row__name"><?php echo esc_html( $n['name'] ); ?></span>
								<span class="wws-row__meta"><?php echo esc_html( sprintf( __( '%s miles away', 'wildwater-spots' ), $n['distance'] ) ); ?></span>
							</span>
							<span class="wws-pill" style="<?php echo esc_attr( "color:{$ns['text']};background:{$ns['bg']}" ); ?>"><?php echo esc_html( $ns['label'] ); ?></span>
						</a>
					</li>
					<?php endforeach; ?>
				</ul>
				<?php if ( $county ) : ?>
					<p><a class="wws-link" href="<?php echo esc_url( get_term_link( $county ) ); ?>"><?php echo esc_html( sprintf( __( 'All water spots in %s', 'wildwater-spots' ), $county->name ) ); ?> →</a></p>
				<?php endif; ?>
			</section>
			<?php endif; ?>

			<footer class="wws-source">
				<?php if ( $src_url ) : ?>
					<p><?php esc_html_e( 'Source:', 'wildwater-spots' ); ?> <a href="<?php echo esc_url( $src_url ); ?>" rel="noopener" target="_blank"><?php esc_html_e( 'Environment Agency bathing water profile', 'wildwater-spots' ); ?></a>. <?php esc_html_e( 'Contains public sector information licensed under the Open Government Licence v3.0.', 'wildwater-spots' ); ?></p>
				<?php endif; ?>
				<?php if ( $synced ) : ?>
					<p><?php echo esc_html( sprintf( __( 'Data last checked %s.', 'wildwater-spots' ), wp_date( get_option( 'date_format' ) . ' H:i', $synced ) ) ); ?></p>
				<?php endif; ?>
			</footer>
		</div>

		<aside class="wws-layout__side">
			<div class="wws-card wws-card--flush">
				<div class="wws-map wws-map--mini" data-wws-mini="<?php echo esc_attr( wp_json_encode( $mini ) ); ?>" role="region" aria-label="<?php echo esc_attr( sprintf( __( 'Map of %s', 'wildwater-spots' ), $title ) ); ?>"></div>
				<p class="wws-map-links">
					<a href="<?php echo esc_url( 'https://www.google.com/maps/dir/?api=1&destination=' . $lat . ',' . $lon ); ?>" target="_blank" rel="noopener"><?php esc_html_e( 'Directions', 'wildwater-spots' ); ?></a>
					<a href="<?php echo esc_url( 'https://www.openstreetmap.org/?mlat=' . $lat . '&mlon=' . $lon . '#map=15/' . $lat . '/' . $lon ); ?>" target="_blank" rel="noopener"><?php esc_html_e( 'Larger map', 'wildwater-spots' ); ?></a>
				</p>
			</div>

			<?php
			$products = WWS_Settings::products();
			if ( $products ) :
				?>
			<section class="wws-products" aria-labelledby="wws-products-h">
				<h2 id="wws-products-h" class="wws-products__title"><?php echo esc_html( WWS_Settings::get( 'products_heading' ) ); ?></h2>
				<?php foreach ( $products as $p ) : ?>
					<div class="wws-product">
						<?php if ( $p['image'] ) : ?>
							<img src="<?php echo esc_url( $p['image'] ); ?>" alt="" loading="lazy" width="72" height="72">
						<?php endif; ?>
						<div class="wws-product__body">
							<h3 class="wws-product__name"><?php echo esc_html( $p['title'] ); ?></h3>
							<?php if ( $p['text'] ) : ?><p><?php echo esc_html( $p['text'] ); ?></p><?php endif; ?>
							<?php if ( $p['price'] ) : ?><p class="wws-product__price"><?php echo wp_kses_post( $p['price'] ); ?></p><?php endif; ?>
							<a class="wws-btn wws-btn--cta" href="<?php echo esc_url( $p['url'] ); ?>"><?php echo esc_html( $p['button'] ); ?> →</a>
						</div>
					</div>
				<?php endforeach; ?>
			</section>
			<?php endif; ?>

			<?php $disclaimer = WWS_Settings::get( 'disclaimer' ); ?>
			<?php if ( $disclaimer ) : ?>
				<aside class="wws-disclaimer" aria-label="<?php esc_attr_e( 'Disclaimer', 'wildwater-spots' ); ?>">
					<strong><?php esc_html_e( 'Please note', 'wildwater-spots' ); ?></strong>
					<?php echo wp_kses_post( wpautop( esc_html( $disclaimer ) ) ); ?>
				</aside>
			<?php endif; ?>
		</aside>
	</div>
</article>
<?php
$GLOBALS['wws_rendering_detail'] = false;
