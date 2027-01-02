/* global wp, itcabmcBlock */
( function ( wordpress, copy ) {
	'use strict';

	const { hooks, element, blocks, blockEditor, components } = wordpress;
	const el = element.createElement;
	const marker = 'itc-protect';

	hooks.addFilter( 'editor.BlockEdit', 'itcabmc/protect-block', ( BlockEdit ) => {
		return function ProtectedBlock( props ) {
			const edit = el( BlockEdit, props );
			if ( ! props.isSelected || ! blocks.hasBlockSupport( props.name, 'customClassName', true ) ) {
				return edit;
			}
			const classes = props.attributes.className;
			if ( classes !== undefined && typeof classes !== 'string' ) {
				return edit;
			}
			const names = ( classes || '' ).split( /\s+/ ).filter( Boolean );
			return el( element.Fragment, null, edit,
				el( blockEditor.InspectorControls, null,
					el( components.PanelBody, { title: 'ITC Abilities MCP', initialOpen: false },
						el( components.ToggleControl, {
							label: copy.label,
							help: copy.help,
							checked: names.includes( marker ),
							onChange: ( checked ) => {
								const next = names.filter( ( name ) => name !== marker );
								if ( checked ) {
									next.push( marker );
								}
								props.setAttributes( { className: next.join( ' ' ) || undefined } );
							},
						} )
					)
				)
			);
		};
	} );
} )( wp, itcabmcBlock );
