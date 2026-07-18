/**
 * Editor UI for buddycommunity/search. See feed/index.js for the no-build-step
 * rationale.
 */
( function ( blocks, element, blockEditor, i18n, components ) {
	var el = element.createElement;
	var __ = i18n.__;
	var useBlockProps = blockEditor.useBlockProps;
	var Placeholder = components.Placeholder;

	blocks.registerBlockType( 'buddycommunity/search', {
		edit: function () {
			var blockProps = useBlockProps( { className: 'bc-block-editor-placeholder' } );

			return el(
				'div',
				blockProps,
				el( Placeholder, {
					icon: 'search',
					label: __( 'Community Search', 'buddycommunity' ),
					instructions: __(
						'Shows the BuddyCommunity search page here. This preview is a placeholder only; the live search renders on the published page.',
						'buddycommunity'
					),
				} )
			);
		},
		save: function () {
			return null;
		},
	} );
} )( window.wp.blocks, window.wp.element, window.wp.blockEditor, window.wp.i18n, window.wp.components );
