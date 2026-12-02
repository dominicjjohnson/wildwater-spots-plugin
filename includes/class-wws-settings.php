<?php
/**
 * Settings page (Water spots → Settings) and settings accessor.
 *
 * @package WildwaterSpots
 */

defined( 'ABSPATH' ) || exit;

class WWS_Settings {

	const OPTION = 'wws_settings';

	public static function init() {
		add_action( 'admin_menu', array( __CLASS__, 'menu' ) );
		add_action( 'admin_init', array( __CLASS__, 'register' ) );
		add_action( 'update_option_' . self::OPTION, array( __CLASS__, 'on_update' ), 10, 2 );
		add_action( 'admin_post_wws_sync_now', array( __CLASS__, 'sync_now' ) );
	}

	/**
	 * Default settings. Product slots are empty so the open-source plugin
	 * ships unbranded; each site fills in its own.
	 */
	public static function defaults() {
		$empty_product = array(
			'product_id' => '',
			'title'      => '',
			'text'       => '',
			'url'        => '',
			'button'     => '',
		);
		return array(
			'slug'          => 'wild-swimming',
			'archive_title' => __( 'Water quality at beaches, lakes and rivers', 'wildwater-spots' ),
			'archive_intro' => __( 'Latest official water quality readings for open-water locations. Search by town or postcode to find places near you.', 'wildwater-spots' ),
			'disclaimer'    => __( 'Being listed here does not mean swimming is permitted, safe or recommended. Some locations are on private land or have access restrictions; always follow local signage, check current conditions and get permission where needed. Readings are shown as published by the data source and can change quickly, especially after heavy rain.', 'wildwater-spots' ),
			'products_heading' => __( 'Test the water yourself', 'wildwater-spots' ),
			'cron_mode'     => 'wp',
			'products'      => array( $empty_product, $empty_product, $empty_product ),
		);
	}

	/**
	 * Get one setting (or all).
	 *
	 * @param string|null $key Setting key.
	 * @return mixed
	 */
	public static function get( $key = null ) {
		$saved    = get_option( self::OPTION, array() );
		$settings = array_merge( self::defaults(), is_array( $saved ) ? $saved : array() );
		if ( null === $key ) {
			return $settings;
		}
		return isset( $settings[ $key ] ) ? $settings[ $key ] : null;
	}

	public static function menu() {
		add_submenu_page(
			'edit.php?post_type=' . WWS_POST_TYPE,
			__( 'Water spots settings', 'wildwater-spots' ),
			__( 'Settings & sync', 'wildwater-spots' ),
			'manage_options',
			'wws-settings',
			array( __CLASS__, 'render' )
		);
	}

	public static function register() {
		register_setting(
			'wws_settings_group',
			self::OPTION,
			array( 'sanitize_callback' => array( __CLASS__, 'sanitize' ) )
		);
	}

	public static function sanitize( $in ) {
		$d   = self::defaults();
		$out = array();

		$slug        = isset( $in['slug'] ) ? sanitize_title( $in['slug'] ) : '';
		$out['slug'] = $slug ? $slug : $d['slug'];

		$out['archive_title']    = isset( $in['archive_title'] ) ? sanitize_text_field( $in['archive_title'] ) : $d['archive_title'];
		$out['archive_intro']    = isset( $in['archive_intro'] ) ? sanitize_textarea_field( $in['archive_intro'] ) : $d['archive_intro'];
		$out['disclaimer']       = isset( $in['disclaimer'] ) ? sanitize_textarea_field( $in['disclaimer'] ) : $d['disclaimer'];
		$out['products_heading'] = isset( $in['products_heading'] ) ? sanitize_text_field( $in['products_heading'] ) : $d['products_heading'];
		$out['cron_mode']        = ( isset( $in['cron_mode'] ) && 'server' === $in['cron_mode'] ) ? 'server' : 'wp';

		$out['products'] = array();
		for ( $i = 0; $i < 3; $i++ ) {
			$p                 = isset( $in['products'][ $i ] ) ? $in['products'][ $i ] : array();
			$out['products'][] = array(
				'product_id' => isset( $p['product_id'] ) ? absint( $p['product_id'] ) : '',
				'title'      => isset( $p['title'] ) ? sanitize_text_field( $p['title'] ) : '',
				'text'       => isset( $p['text'] ) ? sanitize_textarea_field( $p['text'] ) : '',
				'url'        => isset( $p['url'] ) ? esc_url_raw( $p['url'] ) : '',
				'button'     => isset( $p['button'] ) ? sanitize_text_field( $p['button'] ) : '',
			);
		}
		return $out;
	}

	public static function on_update( $old, $new ) {
		$old_slug = is_array( $old ) && isset( $old['slug'] ) ? $old['slug'] : '';
		if ( $old_slug !== $new['slug'] ) {
			update_option( 'wws_flush_rewrite', 1 );
		}
		$old_mode = is_array( $old ) && isset( $old['cron_mode'] ) ? $old['cron_mode'] : 'wp';
		if ( $old_mode !== $new['cron_mode'] ) {
			WWS_Sync::schedule( $new['cron_mode'] );
		}
		wws_flush_index();
	}

	/**
	 * Products resolved for display: a WooCommerce product ID fills any blank
	 * title/URL/text from the product itself.
	 *
	 * @return array<int,array<string,string>>
	 */
	public static function products() {
		$out = array();
		foreach ( (array) self::get( 'products' ) as $p ) {
			$image = '';
			$price = '';
			if ( ! empty( $p['product_id'] ) && function_exists( 'wc_get_product' ) ) {
				$product = wc_get_product( $p['product_id'] );
				if ( $product && 'publish' === $product->get_status() ) {
					$p['title'] = $p['title'] ? $p['title'] : $product->get_name();
					$p['url']   = $p['url'] ? $p['url'] : $product->get_permalink();
					$p['text']  = $p['text'] ? $p['text'] : wp_trim_words( wp_strip_all_tags( $product->get_short_description() ), 22 );
					$image      = wp_get_attachment_image_url( $product->get_image_id(), 'woocommerce_thumbnail' );
					$price      = $product->get_price_html();
				}
			}
			if ( empty( $p['title'] ) || empty( $p['url'] ) ) {
				continue;
			}
			$p['image']  = $image ? $image : '';
			$p['price']  = $price;
			$p['button'] = $p['button'] ? $p['button'] : __( 'View kit', 'wildwater-spots' );
			$out[]       = $p;
		}
		return $out;
	}

	public static function sync_now() {
		if ( ! current_user_can( 'manage_options' ) || ! check_admin_referer( 'wws_sync_now' ) ) {
			wp_die( esc_html__( 'Not allowed.', 'wildwater-spots' ) );
		}
		wp_schedule_single_event( time(), WWS_Sync::CRON_HOOK );
		spawn_cron();
		wp_safe_redirect( add_query_arg( 'wws_queued', 1, wp_get_referer() ) );
		exit;
	}

	public static function render() {
		$s    = self::get();
		$last = get_option( 'wws_last_sync' );
		$name = self::OPTION;
		?>
		<div class="wrap">
			<h1><?php esc_html_e( 'Water spots: settings & sync', 'wildwater-spots' ); ?></h1>

			<?php if ( isset( $_GET['wws_queued'] ) ) : // phpcs:ignore WordPress.Security.NonceVerification ?>
				<div class="notice notice-info"><p><?php esc_html_e( 'Sync queued. It runs in the background and can take a few minutes on the first run; refresh this page to see the result.', 'wildwater-spots' ); ?></p></div>
			<?php endif; ?>

			<h2><?php esc_html_e( 'Data sync', 'wildwater-spots' ); ?></h2>
			<table class="widefat striped" style="max-width:820px">
				<tbody>
				<tr><th><?php esc_html_e( 'Last run', 'wildwater-spots' ); ?></th><td>
					<?php
					if ( $last ) {
						echo esc_html( wp_date( 'j M Y H:i', $last['finished'] ) . ' — ' . sprintf( '%d created, %d updated, %d no longer in source, %.0fs', $last['created'], $last['updated'], $last['deactivated'], $last['seconds'] ) );
						if ( ! empty( $last['errors'] ) ) {
							echo '<br><strong>' . esc_html__( 'Errors:', 'wildwater-spots' ) . '</strong> ' . esc_html( implode( ' | ', array_slice( $last['errors'], 0, 5 ) ) );
						}
					} else {
						esc_html_e( 'Never', 'wildwater-spots' );
					}
					?>
				</td></tr>
				<tr><th><?php esc_html_e( 'Next scheduled (WP-Cron)', 'wildwater-spots' ); ?></th><td>
					<?php
					$next = wp_next_scheduled( WWS_Sync::CRON_HOOK );
					echo $next ? esc_html( wp_date( 'j M Y H:i', $next ) ) : esc_html__( 'Not scheduled (server cron mode)', 'wildwater-spots' );
					?>
				</td></tr>
				<tr><th><?php esc_html_e( 'Sources', 'wildwater-spots' ); ?></th><td>
					<?php echo esc_html( implode( ', ', array_map( function ( $src ) { return $src->label(); }, WWS_Sync::sources() ) ) ); ?>
				</td></tr>
				</tbody>
			</table>
			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" style="margin:12px 0 28px">
				<?php wp_nonce_field( 'wws_sync_now' ); ?>
				<input type="hidden" name="action" value="wws_sync_now">
				<?php submit_button( __( 'Sync now', 'wildwater-spots' ), 'secondary', 'submit', false ); ?>
			</form>

			<form method="post" action="options.php">
				<?php settings_fields( 'wws_settings_group' ); ?>
				<h2><?php esc_html_e( 'Pages', 'wildwater-spots' ); ?></h2>
				<table class="form-table" role="presentation">
					<tr><th><label for="wws-slug"><?php esc_html_e( 'URL base', 'wildwater-spots' ); ?></label></th><td>
						<code><?php echo esc_html( home_url( '/' ) ); ?></code><input id="wws-slug" name="<?php echo esc_attr( $name ); ?>[slug]" value="<?php echo esc_attr( $s['slug'] ); ?>" class="regular-text" style="width:14em"><code>/{spot}/</code>
						<p class="description"><?php esc_html_e( 'Changing this after pages are indexed by search engines changes every URL: add redirects from the old base if you do.', 'wildwater-spots' ); ?></p>
					</td></tr>
					<tr><th><label for="wws-at"><?php esc_html_e( 'Listing page title', 'wildwater-spots' ); ?></label></th><td>
						<input id="wws-at" name="<?php echo esc_attr( $name ); ?>[archive_title]" value="<?php echo esc_attr( $s['archive_title'] ); ?>" class="large-text">
						<p class="description"><?php printf( esc_html__( 'Shown at %s. Link this page from your menu.', 'wildwater-spots' ), '<code>' . esc_html( home_url( '/' . $s['slug'] . '/' ) ) . '</code>' ); ?></p>
					</td></tr>
					<tr><th><label for="wws-ai"><?php esc_html_e( 'Listing page intro', 'wildwater-spots' ); ?></label></th><td>
						<textarea id="wws-ai" name="<?php echo esc_attr( $name ); ?>[archive_intro]" rows="3" class="large-text"><?php echo esc_textarea( $s['archive_intro'] ); ?></textarea>
					</td></tr>
					<tr><th><label for="wws-dis"><?php esc_html_e( 'Disclaimer', 'wildwater-spots' ); ?></label></th><td>
						<textarea id="wws-dis" name="<?php echo esc_attr( $name ); ?>[disclaimer]" rows="4" class="large-text"><?php echo esc_textarea( $s['disclaimer'] ); ?></textarea>
						<p class="description"><?php esc_html_e( 'Shown on every spot page.', 'wildwater-spots' ); ?></p>
					</td></tr>
				</table>

				<h2><?php esc_html_e( 'Product links', 'wildwater-spots' ); ?></h2>
				<p><?php esc_html_e( 'Up to three products shown on every spot page. With WooCommerce, enter a product ID and leave the other fields blank to use the product\'s own name, image, price and link.', 'wildwater-spots' ); ?></p>
				<table class="form-table" role="presentation">
					<tr><th><label for="wws-ph"><?php esc_html_e( 'Section heading', 'wildwater-spots' ); ?></label></th><td>
						<input id="wws-ph" name="<?php echo esc_attr( $name ); ?>[products_heading]" value="<?php echo esc_attr( $s['products_heading'] ); ?>" class="regular-text">
					</td></tr>
					<?php foreach ( $s['products'] as $i => $p ) : ?>
					<tr><th><?php echo esc_html( sprintf( __( 'Product %d', 'wildwater-spots' ), $i + 1 ) ); ?></th><td>
						<p><label><?php esc_html_e( 'WooCommerce product ID', 'wildwater-spots' ); ?><br><input type="number" name="<?php echo esc_attr( $name ); ?>[products][<?php echo (int) $i; ?>][product_id]" value="<?php echo esc_attr( $p['product_id'] ); ?>" style="width:8em"></label></p>
						<p><label><?php esc_html_e( 'Title', 'wildwater-spots' ); ?><br><input name="<?php echo esc_attr( $name ); ?>[products][<?php echo (int) $i; ?>][title]" value="<?php echo esc_attr( $p['title'] ); ?>" class="regular-text"></label></p>
						<p><label><?php esc_html_e( 'Short text', 'wildwater-spots' ); ?><br><textarea name="<?php echo esc_attr( $name ); ?>[products][<?php echo (int) $i; ?>][text]" rows="2" class="large-text"><?php echo esc_textarea( $p['text'] ); ?></textarea></label></p>
						<p><label><?php esc_html_e( 'URL', 'wildwater-spots' ); ?><br><input name="<?php echo esc_attr( $name ); ?>[products][<?php echo (int) $i; ?>][url]" value="<?php echo esc_attr( $p['url'] ); ?>" class="regular-text"></label></p>
						<p><label><?php esc_html_e( 'Button label', 'wildwater-spots' ); ?><br><input name="<?php echo esc_attr( $name ); ?>[products][<?php echo (int) $i; ?>][button]" value="<?php echo esc_attr( $p['button'] ); ?>" class="regular-text"></label></p>
					</td></tr>
					<?php endforeach; ?>
				</table>

				<h2><?php esc_html_e( 'Schedule', 'wildwater-spots' ); ?></h2>
				<table class="form-table" role="presentation">
					<tr><th><?php esc_html_e( 'Nightly sync runs via', 'wildwater-spots' ); ?></th><td>
						<label><input type="radio" name="<?php echo esc_attr( $name ); ?>[cron_mode]" value="wp" <?php checked( $s['cron_mode'], 'wp' ); ?>> <?php esc_html_e( 'WP-Cron (daily, triggered by site traffic)', 'wildwater-spots' ); ?></label><br>
						<label><input type="radio" name="<?php echo esc_attr( $name ); ?>[cron_mode]" value="server" <?php checked( $s['cron_mode'], 'server' ); ?>> <?php esc_html_e( 'Server cron job (recommended)', 'wildwater-spots' ); ?></label>
						<p class="description"><?php esc_html_e( 'For a server cron job, add a line like:', 'wildwater-spots' ); ?><br><code>15 3 * * * cd <?php echo esc_html( untrailingslashit( ABSPATH ) ); ?> &amp;&amp; wp wildwater sync --quiet</code></p>
					</td></tr>
				</table>
				<?php submit_button(); ?>
			</form>
		</div>
		<?php
	}
}
