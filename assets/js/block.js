/**
 * Lobbit Cookie Consent - Cookie Policy and Privacy Policy blocks.
 *
 * The blocks have no options and save no markup: the server builds the text
 * at every view, and the editor shows the same text as a preview.
 */
( function ( blocks, element, blockEditor, serverSideRender ) {
	'use strict';

	[ 'custcc/cookie-policy', 'custcc/privacy-policy' ].forEach( function ( name ) {
		blocks.registerBlockType( name, {
			edit: function () {
				return element.createElement(
					'div',
					blockEditor.useBlockProps(),
					element.createElement( serverSideRender, { block: name } )
				);
			},
			save: function () {
				return null;
			}
		} );
	} );
} )( window.wp.blocks, window.wp.element, window.wp.blockEditor, window.wp.serverSideRender );
