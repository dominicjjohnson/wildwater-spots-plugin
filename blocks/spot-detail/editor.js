/* Editor placeholder for wildwater/spot-detail. The block is fully server-rendered on the front end. */
( function ( wp ) {
	var el = wp.element.createElement;
	var __ = wp.i18n.__;
	wp.blocks.registerBlockType( 'wildwater/spot-detail', {
		edit: function () {
			return el( 'div', wp.blockEditor.useBlockProps(),
				el( wp.components.Placeholder, {
					icon: 'location',
					label: __( 'Water spot details', 'wildwater-spots' ),
					instructions: __( 'Shows the spot\'s latest readings, map, notes, pollution sources, nearby spots and product links. Edit the readings source under Water spots → Settings & sync; edit notes on each spot.', 'wildwater-spots' ),
				} )
			);
		},
		save: function () { return null; },
	} );
} )( window.wp );
