/* Shows a plain placeholder for Farm Share Manager's blocks in the editor. The real page renders on the server. */
( function ( wp ) {
	[ [ 'boxday/signup', 'Farm Share Manager sign-up' ], [ 'boxday/member', 'Farm Share Manager member page' ], [ 'boxday/this-week', "Farm Share Manager this week's box" ] ].forEach( function ( block ) {
		wp.blocks.registerBlockType( block[ 0 ], {
			edit: function () {
				return wp.element.createElement( 'p', { style: { padding: '16px', background: '#f6f7f7', border: '1px solid #dcdcde' } }, block[ 1 ] );
			},
			save: function () {
				return null;
			}
		} );
	} );
}( window.wp ) );
