<?php
/**
 * Server render for wildwater/spot-map.
 *
 * The list of spots is rendered as real HTML links, so it works without
 * JavaScript and gives search engines a crawlable path to every spot page.
 * view.js then adds the map, distance search and filtering on top.
 *
 * @var array    $attributes Block attributes.
 * @var string   $content    Inner content (unused).
 * @var WP_Block $block      Block instance.
 *
 * @package WildwaterSpots
 */

defined( 'ABSPATH' ) || exit;

$scope  = isset( $attributes['scope'] ) ? $attributes['scope'] : 'all';
$query  = array();
$params = array();

if ( 'radius' === $scope && isset( $attributes['lat'], $attributes['lon'] ) ) {
	$query  = array(
		'lat'    => (float) $attributes['lat'],
		'lon'    => (float) $attributes['lon'],
		'radius' => (float) $attributes['radius'],
	);
	$params = $query;
} elseif ( 'county' === $scope && ! empty( $attributes['county'] ) ) {
	$query  = array( 'county' => sanitize_title( $attributes['county'] ) );
	$params = $query;
} elseif ( 'current' === $scope && is_tax( WWS_TAX ) ) {
	$term   = get_queried_object();
	$query  = array( 'county' => $term->slug );
	$params = $query;
}

$spots = wws_query_spots( $query );

if ( ! $spots && ! ( defined( 'REST_REQUEST' ) && REST_REQUEST ) ) {
	return;
}

$config = array(
	'params'     => $params,
	'showSearch' => ! empty( $attributes['showSearch'] ),
	'showList'   => ! empty( $attributes['showList'] ),
	'centre'     => isset( $query['lat'] ) ? array( $query['lat'], $query['lon'] ) : null,
	'radius'     => isset( $query['radius'] ) ? $query['radius'] : 0,
);
$height = max( 240, min( 1000, (int) ( $attributes['height'] ?? 460 ) ) );
$uid    = wp_unique_id( 'wws-map-' );

$wrapper = get_block_wrapper_attributes(
	array(
		'class'       => 'wws-map-block',
		'data-config' => wp_json_encode( $config ),
	)
);
?>
<div <?php echo $wrapper; // phpcs:ignore WordPress.Security.EscapeOutput ?>>
	<?php if ( ! empty( $attributes['showSearch'] ) ) : ?>
	<form class="wws-toolbar" role="search" hidden>
		<div class="wws-toolbar__field wws-toolbar__field--grow">
			<label for="<?php echo esc_attr( $uid ); ?>-where"><?php esc_html_e( 'Town or postcode', 'wildwater-spots' ); ?></label>
			<div class="wws-toolbar__row">
				<input id="<?php echo esc_attr( $uid ); ?>-where" type="search" name="where" autocomplete="postal-code" placeholder="<?php esc_attr_e( 'e.g. Brighton or BN1 1AA', 'wildwater-spots' ); ?>">
				<button type="submit" class="wws-btn"><?php esc_html_e( 'Search', 'wildwater-spots' ); ?></button>
				<button type="button" class="wws-btn wws-btn--ghost" data-wws-geo><?php esc_html_e( 'Near me', 'wildwater-spots' ); ?></button>
			</div>
		</div>
		<div class="wws-toolbar__field">
			<label for="<?php echo esc_attr( $uid ); ?>-radius"><?php esc_html_e( 'Within', 'wildwater-spots' ); ?></label>
			<select id="<?php echo esc_attr( $uid ); ?>-radius" name="radius">
				<?php foreach ( array( 5, 10, 25, 50 ) as $r ) : ?>
					<option value="<?php echo (int) $r; ?>" <?php selected( $r, 25 ); ?>><?php echo esc_html( sprintf( _n( '%d mile', '%d miles', $r, 'wildwater-spots' ), $r ) ); ?></option>
				<?php endforeach; ?>
			</select>
		</div>
		<div class="wws-toolbar__field">
			<label for="<?php echo esc_attr( $uid ); ?>-name"><?php esc_html_e( 'Filter by name', 'wildwater-spots' ); ?></label>
			<input id="<?php echo esc_attr( $uid ); ?>-name" type="search" name="name" placeholder="<?php esc_attr_e( 'Beach, lake or river', 'wildwater-spots' ); ?>">
		</div>
	</form>
	<?php endif; ?>

	<div class="wws-map-block__body<?php echo empty( $attributes['showList'] ) ? ' is-map-only' : ''; ?>">
		<div class="wws-map" style="<?php echo esc_attr( '--wws-map-h:' . $height . 'px' ); ?>" aria-label="<?php esc_attr_e( 'Map of water spots', 'wildwater-spots' ); ?>" role="region"></div>

		<?php if ( ! empty( $attributes['showList'] ) ) : ?>
		<div class="wws-list-wrap" style="<?php echo esc_attr( '--wws-map-h:' . $height . 'px' ); ?>">
			<p class="wws-list-status" aria-live="polite"><?php echo esc_html( sprintf( _n( '%d place', '%d places', count( $spots ), 'wildwater-spots' ), count( $spots ) ) ); ?></p>
			<ul class="wws-list">
				<?php foreach ( $spots as $spot ) : $st = wws_status( $spot['status'] ); ?>
				<li class="wws-row">
					<a href="<?php echo esc_url( $spot['url'] ); ?>">
						<span class="wws-dot" style="<?php echo esc_attr( 'background:' . $st['dot'] ); ?>"></span>
						<span class="wws-row__main">
							<span class="wws-row__name"><?php echo esc_html( $spot['name'] ); ?></span>
							<span class="wws-row__meta"><?php echo esc_html( implode( ' · ', array_filter( array( $spot['county'], wws_water_type_label( $spot['type'] ), isset( $spot['distance'] ) ? sprintf( __( '%s miles', 'wildwater-spots' ), $spot['distance'] ) : '' ) ) ) ); ?></span>
						</span>
						<span class="wws-pill" style="<?php echo esc_attr( "color:{$st['text']};background:{$st['bg']}" ); ?>"><?php echo esc_html( $st['label'] ); ?></span>
					</a>
				</li>
				<?php endforeach; ?>
			</ul>
		</div>
		<?php endif; ?>
	</div>
	<p class="wws-attrib"><?php esc_html_e( 'Ratings: Environment Agency annual bathing water classification. Contains public sector information licensed under the Open Government Licence v3.0.', 'wildwater-spots' ); ?></p>
</div>
