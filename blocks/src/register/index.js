/**
 * Editor UI for buddycommunity/register. See feed/index.js for the
 * no-build-step rationale.
 */
( function ( blocks, element, blockEditor, i18n, components ) {
	var el = element.createElement;
	var __ = i18n.__;
	var useBlockProps = blockEditor.useBlockProps;
	var Placeholder = components.Placeholder;

	blocks.registerBlockType( 'buddycommunity/register', {
		edit: function () {
			var blockProps = useBlockProps( { className: 'bc-block-editor-placeholder' } );

			return el(
				'div',
				blockProps,
				el( Placeholder, {
					icon: 'plus-alt',
					label: __( 'Registration Form', 'buddycommunity' ),
					instructions: __(
						'Shows the BuddyCommunity registration card here. Hidden automatically for visitors who are already logged in.',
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
