/**
 * Front end for the Wildwater Spots blocks: draws Leaflet maps and adds the
 * town/postcode distance search and name filter to the map block.
 * The server-rendered list stays usable if this script never runs.
 */
( function () {
	'use strict';

	var CFG = window.wwsConfig || {};
	var STATUSES = CFG.statuses || {};
	var I18N = CFG.i18n || {};
	var ENGLAND = [ [ 49.8, -6.6 ], [ 55.9, 1.9 ] ];
	var TILE = 'https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png';
	var TILE_ATTR = '&copy; <a href="https://www.openstreetmap.org/copyright">OpenStreetMap</a> contributors';

	function status( key ) {
		return STATUSES[ key ] || STATUSES.unknown || { label: '', dot: '#BDC3C7', text: '#555', bg: '#eee' };
	}
	function esc( s ) {
		return String( s == null ? '' : s ).replace( /[&<>"']/g, function ( c ) {
			return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[ c ];
		} );
	}
	function fmt( tpl, v ) {
		return String( tpl || '' ).replace( /%[sd]/, v );
	}
	function pin( color, big ) {
		var s = big ? 34 : 26;
		return L.divIcon( {
			className: 'wws-pin',
			html: '<span style="width:' + s + 'px;height:' + s + 'px;background:' + color + '"></span>',
			iconSize: [ s, s ],
			iconAnchor: [ s / 2, s ],
			popupAnchor: [ 0, -s - 2 ],
		} );
	}
	function tiles( map ) {
		L.tileLayer( TILE, { attribution: TILE_ATTR, maxZoom: 18 } ).addTo( map );
	}
	function miles( lat1, lon1, lat2, lon2 ) {
		var r = 3958.8, toR = Math.PI / 180;
		var dLat = ( lat2 - lat1 ) * toR, dLon = ( lon2 - lon1 ) * toR;
		var a = Math.sin( dLat / 2 ) * Math.sin( dLat / 2 ) + Math.cos( lat1 * toR ) * Math.cos( lat2 * toR ) * Math.sin( dLon / 2 ) * Math.sin( dLon / 2 );
		return r * 2 * Math.atan2( Math.sqrt( a ), Math.sqrt( 1 - a ) );
	}
	function popupHtml( s ) {
		var st = status( s.status );
		var reading = s.ecoli != null ? '<span class="wws-mono">' + esc( s.ecoli ) + ' cfu/100ml</span> ' : '';
		return '<div class="wws-popup"><strong>' + esc( s.name ) + '</strong>' +
			'<div class="wws-popup__row">' + reading +
			'<span class="wws-pill" style="color:' + st.text + ';background:' + st.bg + '">' + esc( st.label ) + '</span></div>' +
			( s.url ? '<a href="' + esc( s.url ) + '">' + esc( I18N.viewDetails ) + ' →</a>' : '' ) + '</div>';
	}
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
		var isOutcode = /^[A-Za-z]{1,2}\d[A-Za-z\d]?$/.test( q );
		var url = isPostcode
			? 'https://api.postcodes.io/postcodes/' + encodeURIComponent( q )
			: isOutcode
				? 'https://api.postcodes.io/outcodes/' + encodeURIComponent( q )
				: 'https://api.postcodes.io/places?limit=20&q=' + encodeURIComponent( q );
		return fetch( url ).then( function ( r ) { return r.json(); } ).then( function ( d ) {
			var r = Array.isArray( d.result ) ? bestPlace( d.result, q ) : d.result;
			if ( ! r || r.latitude == null ) throw new Error( 'not found' );
			var label = r.name_1 ? r.name_1 + ( r.county_unitary ? ', ' + r.county_unitary : '' ) : ( r.postcode || r.outcode || q );
			return { lat: r.latitude, lon: r.longitude, label: label };
		} );
	}

	/* ---------- Mini map on a spot page ---------- */
	function initMini( el ) {
		var d;
		try { d = JSON.parse( el.getAttribute( 'data-wws-mini' ) ); } catch ( e ) { return; }
		var map = L.map( el, { scrollWheelZoom: false } ).setView( [ d.lat, d.lon ], 12 );
		tiles( map );
		( d.nearby || [] ).forEach( function ( n ) {
			L.marker( [ n.lat, n.lon ], { icon: pin( status( n.status ).dot ) } ).addTo( map ).bindPopup( popupHtml( n ) );
		} );
		L.marker( [ d.lat, d.lon ], { icon: pin( status( d.status ).dot, true ), zIndexOffset: 1000 } ).addTo( map )
			.bindTooltip( esc( d.name ), { direction: 'top', offset: [ 0, -34 ] } );
	}

	/* ---------- Map block ---------- */
	function initBlock( root ) {
		var cfg;
		try { cfg = JSON.parse( root.getAttribute( 'data-config' ) ) || {}; } catch ( e ) { cfg = {}; }
		var mapEl = root.querySelector( '.wws-map' );
		var listEl = root.querySelector( '.wws-list' );
		var statusEl = root.querySelector( '.wws-list-status' );
		var form = root.querySelector( '.wws-toolbar' );
		var PAGE = 40;

		var map = L.map( mapEl, { scrollWheelZoom: false } );
		map.fitBounds( ENGLAND );
		tiles( map );
		var layer = L.layerGroup().addTo( map );
		var circle = null;
		var markers = {};

		var all = [];
		var state = { centre: null, centreLabel: '', radius: 25, name: '', shown: PAGE };

		var qs = new URLSearchParams();
		Object.keys( cfg.params || {} ).forEach( function ( k ) { qs.set( k, cfg.params[ k ] ); } );
		fetch( CFG.endpoint + ( qs.toString() ? '?' + qs.toString() : '' ) )
			.then( function ( r ) { return r.json(); } )
			.then( function ( d ) {
				all = d.spots || [];
				if ( cfg.centre ) {
					state.centre = { lat: cfg.centre[ 0 ], lon: cfg.centre[ 1 ] };
					state.radius = cfg.radius || 0;
				}
				render( true );
			} );

		function filtered() {
			var name = state.name.toLowerCase();
			var out = [];
			all.forEach( function ( s ) {
				var item = Object.assign( {}, s );
				if ( state.centre ) {
					item.distance = Math.round( miles( state.centre.lat, state.centre.lon, s.lat, s.lon ) * 10 ) / 10;
					if ( state.radius && item.distance > state.radius ) return;
				}
				if ( name && item.name.toLowerCase().indexOf( name ) === -1 ) return;
				out.push( item );
			} );
			if ( state.centre ) out.sort( function ( a, b ) { return a.distance - b.distance; } );
			return out;
		}

		function render( fit ) {
			var spots = filtered();
			layer.clearLayers();
			markers = {};
			spots.forEach( function ( s ) {
				markers[ s.id ] = L.marker( [ s.lat, s.lon ], { icon: pin( status( s.status ).dot ) } )
					.bindPopup( popupHtml( s ) ).addTo( layer );
			} );

			if ( circle ) { map.removeLayer( circle ); circle = null; }
			if ( state.centre && state.radius ) {
				circle = L.circle( [ state.centre.lat, state.centre.lon ], {
					radius: state.radius * 1609.34, color: '#1A6EA8', weight: 1, fillOpacity: 0.05,
				} ).addTo( map );
			}
			if ( fit ) {
				if ( circle ) map.fitBounds( circle.getBounds(), { padding: [ 10, 10 ] } );
				else if ( spots.length ) map.fitBounds( L.latLngBounds( spots.map( function ( s ) { return [ s.lat, s.lon ]; } ) ), { padding: [ 24, 24 ], maxZoom: 12 } );
			}

			if ( statusEl ) {
				statusEl.textContent = spots.length
					? fmt( I18N.results, spots.length ) + ( state.centreLabel ? ' ' + fmt( I18N.near, state.centreLabel ) : '' )
					: I18N.noResults;
			}
			if ( listEl ) renderList( spots );
		}

		function renderList( spots ) {
			var html = spots.slice( 0, state.shown ).map( function ( s ) {
				var st = status( s.status );
				var meta = [ s.county, ( CFG.types || {} )[ s.type ], s.distance != null ? fmt( I18N.milesAway, s.distance ) : '' ].filter( Boolean ).join( ' · ' );
				return '<li class="wws-row" data-id="' + s.id + '"><a href="' + esc( s.url ) + '">' +
					'<span class="wws-dot" style="background:' + st.dot + '"></span>' +
					'<span class="wws-row__main"><span class="wws-row__name">' + esc( s.name ) + '</span>' +
					'<span class="wws-row__meta">' + esc( meta ) + '</span></span>' +
					'<span class="wws-pill" style="color:' + st.text + ';background:' + st.bg + '">' + esc( st.label ) + '</span></a></li>';
			} ).join( '' );
			if ( spots.length > state.shown ) {
				html += '<li class="wws-more"><button type="button" class="wws-btn wws-btn--ghost">' + esc( I18N.showMore ) + '</button></li>';
			}
			listEl.innerHTML = html;
		}

		if ( listEl ) {
			listEl.addEventListener( 'click', function ( e ) {
				if ( e.target.closest( '.wws-more' ) ) {
					state.shown += PAGE;
					render( false );
				}
			} );
			// Hovering a row highlights its pin.
			listEl.addEventListener( 'mouseover', function ( e ) {
				var row = e.target.closest( '.wws-row' );
				var m = row && markers[ row.getAttribute( 'data-id' ) ];
				if ( m ) m.openPopup();
			} );
		}

		if ( form && cfg.showSearch ) {
			form.hidden = false;
			var where = form.querySelector( '[name=where]' );
			var radius = form.querySelector( '[name=radius]' );
			var nameIn = form.querySelector( '[name=name]' );
			var msg = document.createElement( 'p' );
			msg.className = 'wws-toolbar__msg';
			msg.setAttribute( 'role', 'status' );
			form.appendChild( msg );

			if ( cfg.radius ) {
				radius.value = String( [ 5, 10, 25, 50 ].indexOf( cfg.radius ) > -1 ? cfg.radius : 25 );
			}
			form.addEventListener( 'submit', function ( e ) {
				e.preventDefault();
				msg.textContent = '';
				if ( ! where.value.trim() ) {
					state.centre = cfg.centre ? { lat: cfg.centre[ 0 ], lon: cfg.centre[ 1 ] } : null;
					state.centreLabel = '';
					state.shown = PAGE;
					return render( true );
				}
				geocode( where.value ).then( function ( r ) {
					state.centre = r;
					state.centreLabel = r.label;
					state.radius = parseFloat( radius.value );
					state.shown = PAGE;
					render( true );
				} ).catch( function () { msg.textContent = I18N.notFound; } );
			} );
			form.querySelector( '[data-wws-geo]' ).addEventListener( 'click', function () {
				msg.textContent = '';
				if ( ! navigator.geolocation ) { msg.textContent = I18N.geoDenied; return; }
				navigator.geolocation.getCurrentPosition( function ( p ) {
					state.centre = { lat: p.coords.latitude, lon: p.coords.longitude };
					state.centreLabel = I18N.yourLocation;
					state.radius = parseFloat( radius.value );
					state.shown = PAGE;
					where.value = '';
					render( true );
				}, function () { msg.textContent = I18N.geoDenied; }, { timeout: 10000 } );
			} );
			radius.addEventListener( 'change', function () {
				if ( ! state.centre ) return;
				state.radius = parseFloat( radius.value );
				state.shown = PAGE;
				render( true );
			} );
			var t;
			nameIn.addEventListener( 'input', function () {
				clearTimeout( t );
				t = setTimeout( function () {
					state.name = nameIn.value.trim();
					state.shown = PAGE;
					render( false );
				}, 150 );
			} );
		}
	}

	function boot() {
		if ( typeof L === 'undefined' ) return;
		document.querySelectorAll( '.wws-map-block' ).forEach( initBlock );
		document.querySelectorAll( '[data-wws-mini]' ).forEach( initMini );
	}
	if ( document.readyState === 'loading' ) document.addEventListener( 'DOMContentLoaded', boot );
	else boot();
} )();
