/**
 * Editor UI for buddycommunity/notifications-bell. See feed/index.js for the
 * no-build-step rationale.
 */
( function ( blocks, element, blockEditor, i18n, components ) {
	var el = element.createElement;
	var __ = i18n.__;
	var useBlockProps = blockEditor.useBlockProps;
	var Placeholder = components.Placeholder;

	blocks.registerBlockType( 'buddycommunity/notifications-bell', {
		edit: function () {
			var blockProps = useBlockProps( { className: 'bc-block-editor-placeholder' } );

			return el(
				'div',
				blockProps,
				el( Placeholder, {
					icon: 'bell',
					label: __( 'Notification Bell', 'buddycommunity' ),
					instructions: __(
						'Shows a live notification bell for logged-in members. Nothing is shown to logged-out visitors, on this page or the published one.',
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
