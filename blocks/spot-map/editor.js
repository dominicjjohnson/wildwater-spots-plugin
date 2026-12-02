/* Editor UI for wildwater/spot-map. Plain JS, no build step. */
( function ( wp ) {
	var el = wp.element.createElement;
	var Fragment = wp.element.Fragment;
	var useState = wp.element.useState;
	var __ = wp.i18n.__;
	var be = wp.blockEditor;
	var c = wp.components;
	var useSelect = wp.data.useSelect;
	var ServerSideRender = wp.serverSideRender;

	// postcodes.io returns places in no useful order ("Brighton" → a Cornish
	// hamlet first), so prefer exact name matches, then bigger settlements.
	var PLACE_RANK = { 'City': 1, 'Town': 2, 'Other Settlement': 3, 'Suburban Area': 4, 'Village': 5, 'Hamlet': 6 };
	function bestPlace( list, q ) {
		q = q.toLowerCase();
		return ( list || [] ).slice().sort( function ( a, b ) {
			var ea = ( a.name_1 || '' ).toLowerCase() === q ? 0 : 1;
			var eb = ( b.name_1 || '' ).toLowerCase() === q ? 0 : 1;
			if ( ea !== eb ) return ea - eb;
			return ( PLACE_RANK[ a.local_type ] || 9 ) - ( PLACE_RANK[ b.local_type ] || 9 );
		} )[ 0 ];
	}
	function geocode( q ) {
		q = q.trim();
		var isPostcode = /^[A-Za-z]{1,2}\d[A-Za-z\d]?\s*\d[A-Za-z]{2}$/.test( q );
		var url = isPostcode
			? 'https://api.postcodes.io/postcodes/' + encodeURIComponent( q )
			: 'https://api.postcodes.io/places?limit=20&q=' + encodeURIComponent( q );
		return fetch( url )
			.then( function ( r ) { return r.json(); } )
			.then( function ( d ) {
				var r = isPostcode ? d.result : bestPlace( d.result, q );
				if ( ! r ) throw new Error( 'not found' );
				return {
					lat: r.latitude,
					lon: r.longitude,
					label: isPostcode ? r.postcode : r.name_1 + ( r.county_unitary ? ', ' + r.county_unitary : '' ),
				};
			} );
	}

	function LocationPicker( props ) {
		var a = props.attributes;
		var state = useState( a.locationLabel || '' );
		var q = state[ 0 ], setQ = state[ 1 ];
		var msgState = useState( '' );
		var msg = msgState[ 0 ], setMsg = msgState[ 1 ];

		return el( Fragment, null,
			el( c.TextControl, {
				label: __( 'Town or postcode', 'wildwater-spots' ),
				value: q,
				onChange: setQ,
				help: a.lat != null ? a.locationLabel + ' (' + a.lat.toFixed( 3 ) + ', ' + a.lon.toFixed( 3 ) + ')' : __( 'Not set yet', 'wildwater-spots' ),
			} ),
			el( c.Button, {
				variant: 'secondary',
				onClick: function () {
					setMsg( '' );
					geocode( q ).then( function ( r ) {
						props.setAttributes( { lat: r.lat, lon: r.lon, locationLabel: r.label } );
					} ).catch( function () {
						setMsg( __( 'Place not found', 'wildwater-spots' ) );
					} );
				},
			}, __( 'Set location', 'wildwater-spots' ) ),
			msg && el( 'p', { style: { color: '#b32d2e' } }, msg ),
			el( 'div', { style: { height: 12 } } ),
			el( c.RangeControl, {
				label: __( 'Distance (miles)', 'wildwater-spots' ),
				value: a.radius,
				min: 1,
				max: 100,
				onChange: function ( v ) { props.setAttributes( { radius: v } ); },
			} )
		);
	}

	function CountyPicker( props ) {
		var terms = useSelect( function ( select ) {
			return select( 'core' ).getEntityRecords( 'taxonomy', 'wws_county', { per_page: 100, orderby: 'name', order: 'asc' } );
		}, [] );
		var options = [ { label: __( '— Select —', 'wildwater-spots' ), value: '' } ].concat(
			( terms || [] ).map( function ( t ) { return { label: t.name + ' (' + t.count + ')', value: t.slug }; } )
		);
		return el( c.SelectControl, {
			label: __( 'County', 'wildwater-spots' ),
			value: props.attributes.county,
			options: options,
			onChange: function ( v ) { props.setAttributes( { county: v } ); },
		} );
	}

	wp.blocks.registerBlockType( 'wildwater/spot-map', {
		edit: function ( props ) {
			var a = props.attributes;
			var blockProps = be.useBlockProps();
			return el( 'div', blockProps,
				el( be.InspectorControls, null,
					el( c.PanelBody, { title: __( 'Which spots', 'wildwater-spots' ) },
						el( c.SelectControl, {
							label: __( 'Show', 'wildwater-spots' ),
							value: a.scope,
							options: [
								{ label: __( 'All spots', 'wildwater-spots' ), value: 'all' },
								{ label: __( 'Within a distance of a place', 'wildwater-spots' ), value: 'radius' },
								{ label: __( 'One county', 'wildwater-spots' ), value: 'county' },
								{ label: __( 'County of the page being viewed (county templates)', 'wildwater-spots' ), value: 'current' },
							],
							onChange: function ( v ) { props.setAttributes( { scope: v } ); },
						} ),
						a.scope === 'radius' && el( LocationPicker, props ),
						a.scope === 'county' && el( CountyPicker, props )
					),
					el( c.PanelBody, { title: __( 'Display', 'wildwater-spots' ) },
						el( c.ToggleControl, {
							label: __( 'Show list beside the map', 'wildwater-spots' ),
							checked: a.showList,
							onChange: function ( v ) { props.setAttributes( { showList: v } ); },
						} ),
						el( c.ToggleControl, {
							label: __( 'Let visitors search by town or postcode', 'wildwater-spots' ),
							checked: a.showSearch,
							onChange: function ( v ) { props.setAttributes( { showSearch: v } ); },
						} ),
						el( c.RangeControl, {
							label: __( 'Map height (px)', 'wildwater-spots' ),
							value: a.height,
							min: 240,
							max: 1000,
							step: 20,
							onChange: function ( v ) { props.setAttributes( { height: v } ); },
						} )
					)
				),
				el( ServerSideRender, { block: 'wildwater/spot-map', attributes: a } )
			);
		},
		save: function () { return null; },
	} );
} )( window.wp );
