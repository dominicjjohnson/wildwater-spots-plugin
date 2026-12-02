<?php
/**
 * Editorial fields on each spot (never touched by the sync), plus a
 * read-only summary of the synced data.
 *
 * @package WildwaterSpots
 */

defined( 'ABSPATH' ) || exit;

class WWS_Meta_Box {

	public static function fields() {
		return array(
			'wws_access'     => __( 'Getting there and access', 'wildwater-spots' ),
			'wws_parking'    => __( 'Parking', 'wildwater-spots' ),
			'wws_facilities' => __( 'Facilities (toilets, cafés, lifeguards…)', 'wildwater-spots' ),
			'wws_safety'     => __( 'Safety notes (currents, tides, cold water…)', 'wildwater-spots' ),
		);
	}

	public static function init() {
		add_action( 'init', array( __CLASS__, 'register_meta' ) );
		add_action( 'add_meta_boxes_' . WWS_POST_TYPE, array( __CLASS__, 'add' ) );
		add_action( 'save_post_' . WWS_POST_TYPE, array( __CLASS__, 'save' ), 10, 2 );
	}

	public static function register_meta() {
		$keys = array_keys( self::fields() );
		$keys[] = 'wws_swim_status';
		foreach ( $keys as $key ) {
			register_post_meta(
				WWS_POST_TYPE,
				$key,
				array(
					'type'          => 'string',
					'single'        => true,
					'show_in_rest'  => true,
					'auth_callback' => function () {
						return current_user_can( 'edit_posts' );
					},
				)
			);
		}
	}

	public static function add() {
		add_meta_box( 'wws-editorial', __( 'Location notes', 'wildwater-spots' ), array( __CLASS__, 'render' ), WWS_POST_TYPE, 'normal', 'high' );
		add_meta_box( 'wws-synced', __( 'Synced data (read-only)', 'wildwater-spots' ), array( __CLASS__, 'render_synced' ), WWS_POST_TYPE, 'side' );
	}

	public static function render( $post ) {
		wp_nonce_field( 'wws_meta', 'wws_meta_nonce' );
		$swim = get_post_meta( $post->ID, 'wws_swim_status', true );
		?>
		<p><label for="wws_swim_status"><strong><?php esc_html_e( 'Swimming status', 'wildwater-spots' ); ?></strong></label><br>
			<select id="wws_swim_status" name="wws_swim_status">
				<option value=""><?php esc_html_e( 'Automatic (from source)', 'wildwater-spots' ); ?></option>
				<option value="designated" <?php selected( $swim, 'designated' ); ?>><?php esc_html_e( 'Designated bathing water', 'wildwater-spots' ); ?></option>
				<option value="permitted" <?php selected( $swim, 'permitted' ); ?>><?php esc_html_e( 'Swimming permitted', 'wildwater-spots' ); ?></option>
				<option value="restricted" <?php selected( $swim, 'restricted' ); ?>><?php esc_html_e( 'Restricted: permission or membership needed', 'wildwater-spots' ); ?></option>
				<option value="prohibited" <?php selected( $swim, 'prohibited' ); ?>><?php esc_html_e( 'No swimming', 'wildwater-spots' ); ?></option>
			</select>
		</p>
		<?php foreach ( self::fields() as $key => $label ) : ?>
			<p><label for="<?php echo esc_attr( $key ); ?>"><strong><?php echo esc_html( $label ); ?></strong></label>
			<textarea id="<?php echo esc_attr( $key ); ?>" name="<?php echo esc_attr( $key ); ?>" rows="3" style="width:100%"><?php echo esc_textarea( get_post_meta( $post->ID, $key, true ) ); ?></textarea></p>
		<?php endforeach; ?>
		<p class="description"><?php esc_html_e( 'Shown in a "Visiting" section on the page. Anything written in the main editor above appears too. The nightly sync never changes these.', 'wildwater-spots' ); ?></p>
		<?php
	}

	public static function render_synced( $post ) {
		$rows = array(
			__( 'Source', 'wildwater-spots' )         => get_post_meta( $post->ID, '_wws_source', true ),
			__( 'Source ID', 'wildwater-spots' )      => get_post_meta( $post->ID, '_wws_ea_id', true ),
			__( 'Classification', 'wildwater-spots' ) => trim( get_post_meta( $post->ID, '_wws_classification', true ) . ' ' . get_post_meta( $post->ID, '_wws_classification_year', true ) ),
			__( 'E. coli', 'wildwater-spots' )        => get_post_meta( $post->ID, '_wws_ecoli', true ),
			__( 'Sampled', 'wildwater-spots' )        => wws_format_date( get_post_meta( $post->ID, '_wws_sample_date', true ) ),
			__( 'Lat, lon', 'wildwater-spots' )       => get_post_meta( $post->ID, '_wws_lat', true ) . ', ' . get_post_meta( $post->ID, '_wws_lon', true ),
			__( 'Last synced', 'wildwater-spots' )    => ( $t = (int) get_post_meta( $post->ID, '_wws_synced_at', true ) ) ? wp_date( 'j M Y H:i', $t ) : '—',
		);
		echo '<table style="width:100%;font-size:12px">';
		foreach ( $rows as $k => $v ) {
			echo '<tr><th style="text-align:left;padding:2px 6px 2px 0">' . esc_html( $k ) . '</th><td>' . esc_html( '' !== (string) $v ? $v : '—' ) . '</td></tr>';
		}
		echo '</table>';
	}

	public static function save( $post_id, $post ) {
		if ( ! isset( $_POST['wws_meta_nonce'] ) || ! wp_verify_nonce( sanitize_key( $_POST['wws_meta_nonce'] ), 'wws_meta' ) ) {
			return;
		}
		if ( ( defined( 'DOING_AUTOSAVE' ) && DOING_AUTOSAVE ) || ! current_user_can( 'edit_post', $post_id ) ) {
			return;
		}
		foreach ( array_keys( self::fields() ) as $key ) {
			if ( isset( $_POST[ $key ] ) ) {
				update_post_meta( $post_id, $key, sanitize_textarea_field( wp_unslash( $_POST[ $key ] ) ) );
			}
		}
		$allowed = array( '', 'designated', 'permitted', 'restricted', 'prohibited' );
		$swim    = isset( $_POST['wws_swim_status'] ) ? sanitize_key( $_POST['wws_swim_status'] ) : '';
		update_post_meta( $post_id, 'wws_swim_status', in_array( $swim, $allowed, true ) ? $swim : '' );
	}
}
