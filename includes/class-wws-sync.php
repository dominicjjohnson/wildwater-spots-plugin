<?php
/**
 * Runs every registered source and upserts the results as posts.
 *
 * Ownership rule: the sync owns `_wws_*` meta. It never touches post content,
 * excerpt, featured image or the editorial `wws_*` fields, and only updates the
 * title while it still matches the name the source originally gave it, so
 * manual edits survive every nightly run.
 *
 * @package WildwaterSpots
 */

defined( 'ABSPATH' ) || exit;

class WWS_Sync {

	const CRON_HOOK = 'wws_nightly_sync';
	const LOCK      = 'wws_sync_lock';

	public static function init() {
		add_action( self::CRON_HOOK, array( __CLASS__, 'run_cron' ) );
	}

	/**
	 * Registered sources, keyed by ID.
	 *
	 * @return WWS_Source[]
	 */
	public static function sources() {
		$sources = array( 'ea_bwq' => new WWS_Source_EA_Bathing() );
		return apply_filters( 'wildwater_spots_sources', $sources );
	}

	public static function source( $id ) {
		$all = self::sources();
		return isset( $all[ $id ] ) ? $all[ $id ] : null;
	}

	/**
	 * (Re)schedule the daily WP-Cron event, or clear it in server-cron mode.
	 *
	 * @param string|null $mode 'wp' or 'server'.
	 */
	public static function schedule( $mode = null ) {
		$mode = $mode ? $mode : WWS_Settings::get( 'cron_mode' );
		wp_clear_scheduled_hook( self::CRON_HOOK );
		if ( 'wp' === $mode ) {
			// 03:15 site time tomorrow.
			$tz   = wp_timezone();
			$next = new DateTime( 'tomorrow 03:15', $tz );
			wp_schedule_event( $next->getTimestamp(), 'daily', self::CRON_HOOK );
		}
	}

	public static function run_cron() {
		self::run();
	}

	/**
	 * Run the sync.
	 *
	 * @param array $args {
	 *     @type string|null   $source Only this source ID.
	 *     @type callable|null $log    fn( string ) for progress.
	 *     @type bool          $force  Ignore the lock.
	 * }
	 * @return array Summary.
	 */
	public static function run( $args = array() ) {
		$args = wp_parse_args(
			$args,
			array(
				'source' => null,
				'log'    => null,
				'force'  => false,
			)
		);
		$log = is_callable( $args['log'] ) ? $args['log'] : function () {};

		if ( ! $args['force'] && get_transient( self::LOCK ) ) {
			$log( 'Another sync is running; skipping. Use --force to override.' );
			return array( 'skipped' => true );
		}
		set_transient( self::LOCK, 1, 30 * MINUTE_IN_SECONDS );
		if ( function_exists( 'set_time_limit' ) ) {
			@set_time_limit( 0 ); // phpcs:ignore WordPress.PHP.NoSilencedErrors
		}

		$start   = microtime( true );
		$summary = array(
			'created'     => 0,
			'updated'     => 0,
			'deactivated' => 0,
			'errors'      => array(),
		);

		wp_defer_term_counting( true );

		foreach ( self::sources() as $source_id => $source ) {
			if ( $args['source'] && $args['source'] !== $source_id ) {
				continue;
			}
			$existing = self::existing_posts( $source_id );
			$meta_map = array();
			foreach ( $existing as $ext_id => $row ) {
				$meta_map[ $ext_id ] = $row['meta'];
			}

			$spots = $source->fetch( $meta_map, $log );
			if ( is_wp_error( $spots ) ) {
				$summary['errors'][] = $source_id . ': ' . $spots->get_error_message();
				$log( 'ERROR ' . $source_id . ': ' . $spots->get_error_message() );
				continue;
			}

			$seen = array();
			foreach ( $spots as $spot ) {
				$ext_id          = (string) $spot['external_id'];
				$seen[ $ext_id ] = true;
				$result          = self::upsert( $source_id, $spot, isset( $existing[ $ext_id ] ) ? $existing[ $ext_id ] : null );
				if ( is_wp_error( $result ) ) {
					$summary['errors'][] = $ext_id . ': ' . $result->get_error_message();
				} elseif ( 'created' === $result ) {
					++$summary['created'];
				} elseif ( 'updated' === $result ) {
					++$summary['updated'];
				}
			}

			// Spots that dropped out of the source keep their page (it may be
			// ranking) but are flagged so the page can say so.
			foreach ( $existing as $ext_id => $row ) {
				if ( ! isset( $seen[ $ext_id ] ) && '0' !== ( $row['meta']['_wws_active'] ?? '' ) ) {
					update_post_meta( $row['id'], '_wws_active', '0' );
					++$summary['deactivated'];
				}
			}
			$log( sprintf( '%s: %d spots processed', $source_id, count( $spots ) ) );
		}

		wp_defer_term_counting( false );
		wws_flush_index();

		$summary['seconds']  = round( microtime( true ) - $start, 1 );
		$summary['finished'] = time();
		update_option( 'wws_last_sync', $summary, false );
		delete_transient( self::LOCK );
		do_action( 'wildwater_spots_synced', $summary );
		return $summary;
	}

	/**
	 * Existing posts for a source, keyed by external ID, with their `_wws_*` meta.
	 */
	private static function existing_posts( $source_id ) {
		global $wpdb;
		$rows = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT p.ID, p.post_status, m.meta_value AS ext_key
				 FROM {$wpdb->posts} p
				 JOIN {$wpdb->postmeta} m ON m.post_id = p.ID AND m.meta_key = '_wws_key'
				 WHERE p.post_type = %s AND m.meta_value LIKE %s",
				WWS_POST_TYPE,
				$wpdb->esc_like( $source_id . ':' ) . '%'
			)
		);
		$ids = wp_list_pluck( $rows, 'ID' );
		update_meta_cache( 'post', $ids );

		$out = array();
		foreach ( $rows as $row ) {
			$ext_id = substr( $row->ext_key, strlen( $source_id ) + 1 );
			$meta   = array();
			foreach ( get_post_meta( $row->ID ) as $k => $v ) {
				if ( 0 === strpos( $k, '_wws_' ) ) {
					$meta[ $k ] = $v[0];
				}
			}
			$out[ $ext_id ] = array(
				'id'     => (int) $row->ID,
				'status' => $row->post_status,
				'meta'   => $meta,
			);
		}
		return $out;
	}

	/**
	 * Create or update one spot.
	 *
	 * @return string|WP_Error 'created', 'updated' or 'skipped'.
	 */
	private static function upsert( $source_id, array $spot, $existing ) {
		$name = wp_strip_all_tags( $spot['name'] );

		if ( $existing && 'trash' === $existing['status'] ) {
			return 'skipped'; // Someone binned it deliberately; don't resurrect it.
		}

		if ( ! $existing ) {
			$post_id = wp_insert_post(
				array(
					'post_type'   => WWS_POST_TYPE,
					'post_status' => apply_filters( 'wildwater_spots_new_post_status', 'publish', $spot, $source_id ),
					'post_title'  => $name,
					'post_name'   => sanitize_title( $name ),
					'meta_input'  => array(
						'_wws_key'         => $source_id . ':' . $spot['external_id'],
						'_wws_source'      => $source_id,
						'_wws_source_name' => $name,
					),
				),
				true
			);
			if ( is_wp_error( $post_id ) ) {
				return $post_id;
			}
			$result = 'created';
		} else {
			$post_id = $existing['id'];
			$result  = 'updated';
			$prev    = $existing['meta']['_wws_source_name'] ?? '';
			if ( $prev !== $name && get_the_title( $post_id ) === $prev ) {
				wp_update_post(
					array(
						'ID'         => $post_id,
						'post_title' => $name,
					)
				);
				update_post_meta( $post_id, '_wws_source_name', $name );
			}
		}

		foreach ( (array) $spot['meta'] as $key => $value ) {
			update_post_meta( $post_id, $key, $value );
		}
		update_post_meta( $post_id, '_wws_active', '1' );
		update_post_meta( $post_id, '_wws_synced_at', time() );

		// Only set the county if the post has none, so editors can correct it.
		if ( ! empty( $spot['county'] ) && ! has_term( '', WWS_TAX, $post_id ) ) {
			wp_set_object_terms( $post_id, $spot['county'], WWS_TAX );
		}

		// A new reading is a real content change: bump the modified date so
		// sitemaps report a fresh lastmod.
		if ( 'updated' === $result && ! empty( $spot['changed'] ) ) {
			global $wpdb;
			$wpdb->update(
				$wpdb->posts,
				array(
					'post_modified'     => current_time( 'mysql' ),
					'post_modified_gmt' => current_time( 'mysql', true ),
				),
				array( 'ID' => $post_id )
			);
			clean_post_cache( $post_id );
		}

		return $result;
	}
}
