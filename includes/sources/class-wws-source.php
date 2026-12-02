<?php
/**
 * Base class for a data source.
 *
 * To add a source: extend this class, then add an instance through the
 * `wildwater_spots_sources` filter:
 *
 *     add_filter( 'wildwater_spots_sources', function ( $sources ) {
 *         $sources['my_source'] = new My_Source();
 *         return $sources;
 *     } );
 *
 * @package WildwaterSpots
 */

defined( 'ABSPATH' ) || exit;

abstract class WWS_Source {

	/** Unique, stable ID. Stored on every post this source creates. */
	abstract public function id();

	/** Human-readable name for the admin screen. */
	abstract public function label();

	/**
	 * Fetch the current list of spots.
	 *
	 * @param array    $existing Map of external ID => post meta array (single values)
	 *                           for spots this source already created, so a source
	 *                           can skip re-fetching detail it already has.
	 * @param callable $log      fn( string $message ) for progress output.
	 * @return array<int,array>|WP_Error List of spots, each:
	 *     - external_id (string, required, stable)
	 *     - name        (string, required)
	 *     - lat, lon    (float, required)
	 *     - county      (string, optional)
	 *     - meta        (array of `_wws_*` keys => values to store; omit a key to leave it unchanged)
	 *     - changed     (bool, optional: true when the reading is new, to bump the page's modified date)
	 */
	abstract public function fetch( array $existing, callable $log );

	/**
	 * Render this source's readings section on a spot page.
	 *
	 * @param int $post_id Post ID.
	 * @return string HTML.
	 */
	abstract public function render_readings( $post_id );

	/**
	 * One-sentence summary for meta descriptions.
	 *
	 * @param int $post_id Post ID.
	 * @return string
	 */
	public function summary( $post_id ) {
		return '';
	}

	/**
	 * GET a URL and decode JSON.
	 *
	 * @param string $url URL.
	 * @return array|WP_Error
	 */
	protected function get_json( $url ) {
		$res = wp_remote_get(
			$url,
			array(
				'timeout' => 30,
				'headers' => array( 'Accept' => 'application/json' ),
			)
		);
		if ( is_wp_error( $res ) ) {
			return $res;
		}
		$code = wp_remote_retrieve_response_code( $res );
		if ( $code >= 400 ) {
			return new WP_Error( 'wws_http', sprintf( 'HTTP %d from %s', $code, $url ) );
		}
		$data = json_decode( wp_remote_retrieve_body( $res ), true );
		if ( ! is_array( $data ) ) {
			return new WP_Error( 'wws_json', 'Invalid JSON from ' . $url );
		}
		return $data;
	}

	/**
	 * GET many URLs in parallel batches.
	 *
	 * Small batches with a pause between them: the EA API rate-limits under
	 * rapid bursts.
	 *
	 * @param array<string,string> $urls  Key => URL.
	 * @param int                  $batch Concurrent requests per batch.
	 * @return array<string,array|null> Key => decoded JSON, or null on failure.
	 */
	protected function get_json_multi( array $urls, $batch = 8 ) {
		$out = array();
		if ( ! class_exists( '\WpOrg\Requests\Requests' ) ) {
			foreach ( $urls as $key => $url ) {
				$data        = $this->get_json( $url );
				$out[ $key ] = is_wp_error( $data ) ? null : $data;
			}
			return $out;
		}

		$options = array(
			'timeout'   => 30,
			'useragent' => 'WildwaterSpots/' . WWS_VERSION . '; ' . home_url(),
			'verify'    => ABSPATH . WPINC . '/certificates/ca-bundle.crt',
		);

		// Retry rounds: failures (usually throttling) are retried in smaller
		// batches after a growing pause.
		$rounds  = array(
			array( $batch, 0 ),
			array( 4, 10 ),
			array( 2, 30 ),
			array( 1, 60 ),
		);
		$pending = $urls;
		$this->last_failures = array();
		foreach ( $rounds as $round ) {
			list( $size, $pause ) = $round;
			if ( ! $pending ) {
				break;
			}
			if ( $pause ) {
				sleep( $pause );
			}
			$failed = array();
			foreach ( array_chunk( $pending, $size, true ) as $chunk ) {
				$requests = array();
				foreach ( $chunk as $key => $url ) {
					$requests[ $key ] = array(
						'url'     => $url,
						'type'    => 'GET',
						'headers' => array( 'Accept' => 'application/json' ),
					);
				}
				$responses = \WpOrg\Requests\Requests::request_multiple( $requests, $options );
				$throttled = false;
				foreach ( $chunk as $key => $url ) {
					$r    = isset( $responses[ $key ] ) ? $responses[ $key ] : null;
					$ok   = $r instanceof \WpOrg\Requests\Response && $r->status_code < 400;
					$data = $ok ? json_decode( $r->body, true ) : null;
					if ( is_array( $data ) ) {
						$out[ $key ] = $data;
					} else {
						$failed[ $key ] = $url;
						$why            = $r instanceof \WpOrg\Requests\Response ? 'HTTP ' . $r->status_code : ( $r instanceof \Exception ? $r->getMessage() : 'no response' );
						$this->last_failures[ $why ] = isset( $this->last_failures[ $why ] ) ? $this->last_failures[ $why ] + 1 : 1;
						if ( $r instanceof \WpOrg\Requests\Response && in_array( $r->status_code, array( 429, 503 ), true ) ) {
							$throttled = true;
						}
					}
				}
				// Back off harder as soon as the server says we're going too fast.
				usleep( $throttled ? 3000000 : 300000 );
			}
			$pending = $failed;
		}
		foreach ( $pending as $key => $url ) {
			$out[ $key ] = null;
		}
		return $out;
	}

	/** Failure reasons => counts from the last get_json_multi() call (every attempt). */
	public $last_failures = array();
}
