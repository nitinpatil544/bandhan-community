/**
 * Editor UI for buddycommunity/messages. See feed/index.js for the
 * no-build-step rationale.
 */
( function ( blocks, element, blockEditor, i18n, components ) {
	var el = element.createElement;
	var __ = i18n.__;
	var useBlockProps = blockEditor.useBlockProps;
	var Placeholder = components.Placeholder;

	blocks.registerBlockType( 'buddycommunity/messages', {
		edit: function () {
			var blockProps = useBlockProps( { className: 'bc-block-editor-placeholder' } );

			return el(
				'div',
				blockProps,
				el( Placeholder, {
					icon: 'email',
					label: __( 'Messages', 'buddycommunity' ),
					instructions: __(
						'Shows the BuddyCommunity messages inbox here. Visitors must be logged in to see it — this preview is a placeholder only.',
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
