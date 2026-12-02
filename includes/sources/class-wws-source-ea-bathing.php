<?php
/**
 * Environment Agency bathing water quality (England).
 *
 * Data © Environment Agency, Open Government Licence v3.0.
 * https://environment.data.gov.uk/bwq/
 *
 * Nightly cost: one list request, plus one request per site whose latest
 * sample has changed and one per site whose annual profile has changed.
 * The first run fetches everything (~930 requests for ~460 sites).
 *
 * @package WildwaterSpots
 */

defined( 'ABSPATH' ) || exit;

class WWS_Source_EA_Bathing extends WWS_Source {

	const LIST_URL = 'https://environment.data.gov.uk/doc/bathing-water.json?_pageSize=1000&country=http%3A%2F%2Fdata.ordnancesurvey.co.uk%2Fid%2Fcountry%2Fengland';

	/** Profile statements shown on the page, in order. Boilerplate statements are left out. */
	const PROFILE_SECTIONS = array(
		'zoiDescription'                 => 'The catchment',
		'pollutionRiskForecastStatement' => 'Pollution risk forecasts',
		'stwOutfallsStatement'           => 'Sewage treatment works',
		'esoOutfallsStatement'           => 'Storm overflows',
		'streamsRiversStatement'         => 'Streams and rivers',
		'workingWithFarmersStatement'    => 'Farming',
		'phytoplanktonStatement'         => 'Algae',
		'macroAlgaeStatement'            => 'Seaweed',
		'visiblePollutionStatement'      => 'Litter and visible pollution',
		'historyStatement'               => 'Improvements',
	);

	const CLASS_MAP = array(
		'Excellent'  => 'excellent',
		'Good'       => 'good',
		'Sufficient' => 'sufficient',
		'Poor'       => 'poor',
		'Closed'     => 'closed',
	);

	/**
	 * The EA's countyName mixes counties with district and unitary councils
	 * ("Thanet", "South Hams"). Map those to the ceremonial county so county
	 * pages group sensibly. Names not listed are used as-is.
	 */
	const COUNTY_MAP = array(
		'Durham' => 'County Durham',
		'East Riding of Yorks' => 'East Riding of Yorkshire',
		'N E Lincolnshire' => 'Lincolnshire',
		'Redcar & Cleveland' => 'North Yorkshire',
		'Tyne & Wear' => 'Tyne and Wear',
		'Adur' => 'West Sussex',
		'Arun' => 'West Sussex',
		'Babergh' => 'Suffolk',
		'Blackpool' => 'Lancashire',
		'Bournemouth, Christchurch and Poole' => 'Dorset',
		'Bradford' => 'West Yorkshire',
		'Canterbury' => 'Kent',
		'Chichester' => 'West Sussex',
		'City and County of the City of London' => 'London',
		'City of Bristol' => 'Bristol',
		'City of Plymouth' => 'Devon',
		'City of Portsmouth' => 'Hampshire',
		'City of Westminster' => 'London',
		'Colchester' => 'Essex',
		'Cotswold' => 'Gloucestershire',
		'Cumberland' => 'Cumbria',
		'Dover' => 'Kent',
		'East Lindsey' => 'Lincolnshire',
		'East Suffolk' => 'Suffolk',
		'Eastbourne' => 'East Sussex',
		'Fareham' => 'Hampshire',
		'Folkestone and Hythe' => 'Kent',
		'Fylde' => 'Lancashire',
		'Gosport' => 'Hampshire',
		'Great Yarmouth' => 'Norfolk',
		'Hartlepool' => 'County Durham',
		'Hastings' => 'East Sussex',
		'Havant' => 'Hampshire',
		'Leeds' => 'West Yorkshire',
		'Lewes' => 'East Sussex',
		'New Forest' => 'Hampshire',
		'North Devon' => 'Devon',
		'North East Lincolnshire' => 'Lincolnshire',
		'North Norfolk' => 'Norfolk',
		'North Somerset' => 'Somerset',
		'North Tyneside' => 'Tyne and Wear',
		'Nottinghamshire County' => 'Nottinghamshire',
		'Oxford' => 'Oxfordshire',
		'Redcar and Cleveland' => 'North Yorkshire',
		'Rother' => 'East Sussex',
		'Sefton' => 'Merseyside',
		'South Hams' => 'Devon',
		'South Oxfordshire' => 'Oxfordshire',
		'South Tyneside' => 'Tyne and Wear',
		'Southend-on-Sea' => 'Essex',
		'Sunderland' => 'Tyne and Wear',
		'Swale' => 'Kent',
		'Telford and Wrekin' => 'Shropshire',
		'Tendring' => 'Essex',
		'Thanet' => 'Kent',
		'The City of Brighton and Hove' => 'East Sussex',
		'Torbay' => 'Devon',
		'Torridge' => 'Devon',
		'Waverley' => 'Surrey',
		'Wealden' => 'East Sussex',
		'Westmorland and Furness' => 'Cumbria',
		'Wirral' => 'Merseyside',
		'Worthing' => 'West Sussex',
	);

	/**
	 * Ceremonial county for an EA county/district name.
	 *
	 * @param string $name EA name.
	 * @return string
	 */
	public static function county_for( $name ) {
		$map = apply_filters( 'wildwater_spots_ea_county_map', self::COUNTY_MAP );
		return isset( $map[ $name ] ) ? $map[ $name ] : $name;
	}

	public function id() {
		return 'ea_bwq';
	}

	public function label() {
		return __( 'Environment Agency bathing waters (England)', 'wildwater-spots' );
	}

	/**
	 * Read a linked-data value that may be a plain string or {"_value": ...}.
	 */
	private static function v( $x ) {
		if ( is_array( $x ) && isset( $x['_value'] ) ) {
			return $x['_value'];
		}
		return is_scalar( $x ) ? $x : null;
	}

	private static function https( $url ) {
		return preg_replace( '#^http://#', 'https://', (string) $url );
	}

	public function fetch( array $existing, callable $log ) {
		$list = $this->get_json( self::LIST_URL );
		if ( is_wp_error( $list ) ) {
			return $list;
		}
		$items = isset( $list['result']['items'] ) ? $list['result']['items'] : array();
		if ( ! $items ) {
			return new WP_Error( 'wws_empty', 'EA list returned no sites' );
		}
		$log( sprintf( 'EA: %d bathing waters in list', count( $items ) ) );

		// Work out which samples/profiles are new since the last run.
		$sample_urls  = array();
		$profile_urls = array();
		$sample_src   = array();
		$profile_src  = array();
		foreach ( $items as $item ) {
			$id = isset( $item['eubwidNotation'] ) ? $item['eubwidNotation'] : null;
			if ( ! $id ) {
				continue;
			}
			$prev = isset( $existing[ $id ] ) ? $existing[ $id ] : array();

			$sample = isset( $item['latestSampleAssessment'] ) ? $item['latestSampleAssessment'] : null;
			if ( is_array( $sample ) ) {
				$sample = isset( $sample['_about'] ) ? $sample['_about'] : null;
			}
			if ( $sample && ( empty( $prev['_wws_sample_url'] ) || $prev['_wws_sample_url'] !== $sample ) ) {
				$sample_urls[ $id ] = self::https( $sample ) . '.json';
				$sample_src[ $id ]  = $sample;
			}

			$profile = isset( $item['latestProfile'] ) ? $item['latestProfile'] : null;
			if ( is_array( $profile ) ) {
				$profile = isset( $profile['_about'] ) ? $profile['_about'] : null;
			}
			if ( $profile && ( empty( $prev['_wws_profile_url'] ) || $prev['_wws_profile_url'] !== $profile ) ) {
				$profile_urls[ $id ] = self::https( $profile ) . '.json';
				$profile_src[ $id ]  = $profile;
			}
		}

		$log( sprintf( 'EA: fetching %d new samples, %d new profiles', count( $sample_urls ), count( $profile_urls ) ) );
		$samples = $this->get_json_multi( $sample_urls );
		if ( $this->last_failures ) {
			$log( 'EA samples, failed attempts: ' . wp_json_encode( $this->last_failures ) );
		}
		$profiles = $this->get_json_multi( $profile_urls );
		if ( $this->last_failures ) {
			$log( 'EA profiles, failed attempts: ' . wp_json_encode( $this->last_failures ) );
		}

		$spots = array();
		foreach ( $items as $item ) {
			$id  = isset( $item['eubwidNotation'] ) ? $item['eubwidNotation'] : null;
			$lat = isset( $item['samplingPoint']['lat'] ) ? (float) $item['samplingPoint']['lat'] : null;
			$lon = isset( $item['samplingPoint']['long'] ) ? (float) $item['samplingPoint']['long'] : null;
			if ( ! $id || null === $lat || null === $lon ) {
				continue;
			}
			$name = (string) self::v( $item['name'] ?? '' );

			$type = 'coastal';
			foreach ( (array) ( $item['type'] ?? array() ) as $t ) {
				$t = (string) self::v( $t );
				if ( false !== strpos( $t, 'Transitional' ) ) {
					$type = 'estuary';
				} elseif ( false !== strpos( $t, 'River' ) ) {
					$type = 'river';
				} elseif ( false !== strpos( $t, 'Lake' ) ) {
					$type = 'lake';
				}
			}

			$class_label = self::v( $item['latestComplianceAssessment']['complianceClassification']['name'] ?? null );
			$class_year  = '';
			if ( preg_match( '#/year/(\d{4})#', (string) ( $item['latestComplianceAssessment']['_about'] ?? '' ), $m ) ) {
				$class_year = $m[1];
			}

			$meta = array(
				'_wws_ea_id'               => $id,
				'_wws_lat'                 => $lat,
				'_wws_lon'                 => $lon,
				'_wws_water_type'          => $type,
				'_wws_classification'      => $class_label ? $class_label : '',
				'_wws_classification_year' => $class_year,
				'_wws_status'              => isset( self::CLASS_MAP[ $class_label ] ) ? self::CLASS_MAP[ $class_label ] : 'unknown',
				'_wws_risk_level'          => (string) self::v( $item['latestRiskPrediction']['riskLevel']['name'] ?? '' ),
				'_wws_risk_expires'        => (string) self::v( $item['latestRiskPrediction']['expiresAt'] ?? '' ),
				'_wws_heavy_rain'          => ! empty( $item['waterQualityImpactedByHeavyRain'] ) ? '1' : '0',
				'_wws_undertaker'          => (string) self::v( $item['appointedSewerageUndertaker']['name'] ?? '' ),
				'_wws_source_url'          => 'https://environment.data.gov.uk/bwq/profiles/profile.html?site=' . rawurlencode( $id ),
				'_wws_designated'          => '1',
			);

			$changed = false;
			if ( isset( $sample_urls[ $id ] ) && ! empty( $samples[ $id ]['result']['primaryTopic'] ) ) {
				$topic                       = $samples[ $id ]['result']['primaryTopic'];
				$meta['_wws_sample_url']     = $sample_src[ $id ];
				$meta['_wws_ecoli']          = isset( $topic['escherichiaColiCount'] ) ? (int) self::v( $topic['escherichiaColiCount'] ) : '';
				$meta['_wws_enterococci']    = isset( $topic['intestinalEnterococciCount'] ) ? (int) self::v( $topic['intestinalEnterococciCount'] ) : '';
				$meta['_wws_sample_date']    = (string) self::v( $topic['sampleDateTime']['inXSDDateTime'] ?? '' );
				$changed                     = true;
			}

			$county = isset( $existing[ $id ]['_wws_county_name'] ) ? $existing[ $id ]['_wws_county_name'] : '';
			if ( isset( $profile_urls[ $id ] ) && ! empty( $profiles[ $id ]['result']['primaryTopic'] ) ) {
				$p                          = $profiles[ $id ]['result']['primaryTopic'];
				$meta['_wws_profile_url']   = $profile_src[ $id ];
				$meta['_wws_description']   = (string) self::v( $p['bathingWaterDescription'] ?? '' );
				$meta['_wws_image']         = isset( $p['webResImage'] ) ? self::https( self::v( $p['webResImage'] ) ) : '';
				$meta['_wws_season_start']  = (string) self::v( $p['seasonStartDate'] ?? '' );
				$meta['_wws_season_end']    = (string) self::v( $p['seasonFinishDate'] ?? '' );
				$meta['_wws_profile_year']  = (string) self::v( $p['versionString'] ?? '' );
				$sections                   = array();
				foreach ( self::PROFILE_SECTIONS as $key => $heading ) {
					$text = trim( (string) self::v( $p[ $key ] ?? '' ) );
					if ( '' !== $text ) {
						$sections[] = array(
							'heading' => $heading,
							'text'    => $text,
						);
					}
				}
				$meta['_wws_profile'] = wp_json_encode( $sections );
				$c                    = self::v( $p['countyName'] ?? '' );
				if ( $c ) {
					$county = $c;
				}
			}
			if ( ! $county ) {
				$county = (string) self::v( $item['district'][0]['name'] ?? '' );
			}
			$meta['_wws_county_name'] = $county;

			$spots[] = array(
				'external_id' => $id,
				'name'        => $name,
				'lat'         => $lat,
				'lon'         => $lon,
				'county'      => self::county_for( $county ),
				'meta'        => $meta,
				'changed'     => $changed,
			);
		}

		$failed = count( array_filter( $samples, 'is_null' ) ) + count( array_filter( $profiles, 'is_null' ) );
		if ( $failed ) {
			$log( sprintf( 'EA: %d detail requests failed; they will be retried next run', $failed ) );
		}
		return $spots;
	}

	/**
	 * Is today inside this site's bathing season?
	 */
	public static function in_season( $post_id ) {
		$start = get_post_meta( $post_id, '_wws_season_start', true );
		$end   = get_post_meta( $post_id, '_wws_season_end', true );
		$today = current_time( 'm-d' );
		$s     = $start ? substr( $start, 5 ) : '05-15';
		$e     = $end ? substr( $end, 5 ) : '09-30';
		return $today >= $s && $today <= $e;
	}

	public function summary( $post_id ) {
		$name  = get_the_title( $post_id );
		$class = get_post_meta( $post_id, '_wws_classification', true );
		$year  = get_post_meta( $post_id, '_wws_classification_year', true );
		$ecoli = get_post_meta( $post_id, '_wws_ecoli', true );
		$date  = get_post_meta( $post_id, '_wws_sample_date', true );

		$parts = array();
		if ( $class ) {
			/* translators: 1: place, 2: classification, 3: year */
			$parts[] = sprintf( __( '%1$s is rated %2$s for bathing water quality by the Environment Agency (%3$s).', 'wildwater-spots' ), $name, $class, $year );
		}
		if ( '' !== $ecoli && $date ) {
			/* translators: 1: count, 2: date */
			$parts[] = sprintf( __( 'Latest E. coli sample: %1$s cfu/100ml on %2$s.', 'wildwater-spots' ), number_format_i18n( (int) $ecoli ), wws_format_date( $date ) );
		}
		return implode( ' ', $parts );
	}

	public function render_readings( $post_id ) {
		$status    = get_post_meta( $post_id, '_wws_status', true );
		$status    = $status ? $status : 'unknown';
		$cfg       = wws_status( $status );
		$class     = get_post_meta( $post_id, '_wws_classification', true );
		$year      = get_post_meta( $post_id, '_wws_classification_year', true );
		$ecoli     = get_post_meta( $post_id, '_wws_ecoli', true );
		$entero    = get_post_meta( $post_id, '_wws_enterococci', true );
		$date      = get_post_meta( $post_id, '_wws_sample_date', true );
		$risk      = get_post_meta( $post_id, '_wws_risk_level', true );
		$risk_exp  = get_post_meta( $post_id, '_wws_risk_expires', true );
		$in_season = self::in_season( $post_id );
		$sample_st = '' !== $ecoli ? self::band_for_count( (int) $ecoli ) : null;

		$meanings = array(
			'excellent'  => __( 'This bathing water meets the Excellent standard, the highest of the four classifications. Even so, water quality can drop for a day or two after heavy rain.', 'wildwater-spots' ),
			'good'       => __( 'This bathing water meets the Good standard. Water quality is generally good, but can drop for a day or two after heavy rain.', 'wildwater-spots' ),
			'sufficient' => __( 'This bathing water meets only the minimum Sufficient standard. Check for advisories and recent rainfall before going in.', 'wildwater-spots' ),
			'poor'       => __( 'This bathing water is classified Poor and has a permanent advice against bathing. There is an elevated risk of stomach upsets and other illness.', 'wildwater-spots' ),
			'closed'     => __( 'This bathing water is closed and is not currently being classified.', 'wildwater-spots' ),
			'unknown'    => __( 'No recent classification is available for this bathing water.', 'wildwater-spots' ),
		);

		ob_start();
		?>
		<section class="wws-card wws-readings" aria-labelledby="wws-readings-h">
			<h2 id="wws-readings-h" class="wws-card__title"><?php esc_html_e( 'Latest water quality', 'wildwater-spots' ); ?></h2>

			<?php if ( ! $in_season ) : ?>
				<p class="wws-notice wws-notice--info">
					<?php
					$end = get_post_meta( $post_id, '_wws_season_end', true );
					/* translators: %s: season end date */
					echo esc_html( sprintf( __( 'The bathing season is over (it ended %s). Sampling restarts in May; the figures below are from the last sample of the season.', 'wildwater-spots' ), $end ? wws_format_date( $end ) : __( '30 September', 'wildwater-spots' ) ) );
					?>
				</p>
			<?php elseif ( 'increased' === $risk && $risk_exp && strtotime( $risk_exp ) > time() ) : ?>
				<p class="wws-notice wws-notice--warn">
					<strong><?php esc_html_e( 'Pollution risk warning:', 'wildwater-spots' ); ?></strong>
					<?php esc_html_e( 'The Environment Agency forecasts an increased risk of reduced water quality here today, usually because of recent rain. Bathing is advised against while the warning is in place.', 'wildwater-spots' ); ?>
				</p>
			<?php endif; ?>

			<div class="wws-readings__grid">
				<div class="wws-stat">
					<div class="wws-stat__label"><?php esc_html_e( 'Annual classification', 'wildwater-spots' ); ?></div>
					<div class="wws-stat__value"><span class="wws-pill wws-pill--lg" style="<?php echo esc_attr( "color:{$cfg['text']};background:{$cfg['bg']}" ); ?>"><span class="wws-dot" style="<?php echo esc_attr( 'background:' . $cfg['dot'] ); ?>"></span><?php echo esc_html( $class ? $class : $cfg['label'] ); ?></span></div>
					<div class="wws-stat__meta"><?php echo esc_html( $year ? sprintf( __( 'Environment Agency, %s', 'wildwater-spots' ), $year ) : __( 'Environment Agency', 'wildwater-spots' ) ); ?></div>
				</div>
				<div class="wws-stat">
					<div class="wws-stat__label"><?php esc_html_e( 'Latest E. coli sample', 'wildwater-spots' ); ?></div>
					<div class="wws-stat__value wws-mono"><?php echo '' !== $ecoli ? esc_html( number_format_i18n( (int) $ecoli ) ) . ' <small>cfu/100ml</small>' : esc_html__( 'No data', 'wildwater-spots' ); ?></div>
					<div class="wws-stat__meta"><?php echo $date ? esc_html( sprintf( __( 'Sampled %s', 'wildwater-spots' ), wws_format_date( $date ) ) ) : ''; ?></div>
				</div>
				<?php if ( '' !== $entero ) : ?>
				<div class="wws-stat">
					<div class="wws-stat__label"><?php esc_html_e( 'Intestinal enterococci', 'wildwater-spots' ); ?></div>
					<div class="wws-stat__value wws-mono"><?php echo esc_html( number_format_i18n( (int) $entero ) ); ?> <small>cfu/100ml</small></div>
					<div class="wws-stat__meta"><?php esc_html_e( 'Same sample', 'wildwater-spots' ); ?></div>
				</div>
				<?php endif; ?>
			</div>

			<p class="wws-readings__meaning"><?php echo esc_html( $meanings[ $status ] ?? $meanings['unknown'] ); ?></p>
			<p class="wws-small"><?php esc_html_e( 'The annual classification is the Environment Agency\'s statistical rating based on up to four bathing seasons of samples. A single sample can be much higher or lower than the classification suggests.', 'wildwater-spots' ); ?></p>

			<h3 class="wws-h3"><?php esc_html_e( 'Reading a single E. coli sample', 'wildwater-spots' ); ?></h3>
			<table class="wws-bands">
				<caption class="screen-reader-text"><?php esc_html_e( 'Rough guide bands for a single E. coli sample', 'wildwater-spots' ); ?></caption>
				<tbody>
				<?php
				$bands = array(
					'excellent'  => '≤ 250 cfu/100ml',
					'good'       => '≤ 500 cfu/100ml',
					'sufficient' => '≤ 1,000 cfu/100ml',
					'poor'       => '> 1,000 cfu/100ml',
				);
				foreach ( $bands as $key => $range ) :
					$b  = wws_status( $key );
					$hl = $sample_st === $key;
					?>
					<tr<?php echo $hl ? ' class="is-current" style="' . esc_attr( 'background:' . $b['bg'] ) . '"' : ''; ?>>
						<th scope="row" style="<?php echo esc_attr( 'color:' . $b['text'] ); ?>"><?php echo esc_html( $b['label'] ); ?><?php echo $hl ? ' <span class="wws-small">' . esc_html__( '(latest sample)', 'wildwater-spots' ) . '</span>' : ''; ?></th>
						<td><?php echo esc_html( $range ); ?></td>
					</tr>
				<?php endforeach; ?>
				</tbody>
			</table>
			<p class="wws-small"><?php esc_html_e( 'A rough guide for one sample. It is not how the annual classification is calculated.', 'wildwater-spots' ); ?></p>
		</section>
		<?php
		return ob_get_clean();
	}

	private static function band_for_count( $v ) {
		if ( $v <= 250 ) {
			return 'excellent';
		}
		if ( $v <= 500 ) {
			return 'good';
		}
		if ( $v <= 1000 ) {
			return 'sufficient';
		}
		return 'poor';
	}
}
