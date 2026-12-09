/**
 * Editor UI for bandhan-community/members. See feed/index.js for the
 * no-build-step rationale — this file follows the same plain-script pattern.
 */
( function ( blocks, element, blockEditor, i18n, components ) {
	var el = element.createElement;
	var __ = i18n.__;
	var useBlockProps = blockEditor.useBlockProps;
	var Placeholder = components.Placeholder;

	blocks.registerBlockType( 'bandhan-community/members', {
		edit: function () {
			var blockProps = useBlockProps( { className: 'bc-block-editor-placeholder' } );

			return el(
				'div',
				blockProps,
				el( Placeholder, {
					icon: 'admin-users',
					label: __( 'Community Members', 'bandhan-community' ),
					instructions: __(
						'Shows the Bandhan Community members directory here. This preview is a placeholder only; the live directory renders on the published page.',
						'bandhan-community'
					),
				} )
			);
		},
		save: function () {
			return null;
		},
	} );
} )( window.wp.blocks, window.wp.element, window.wp.blockEditor, window.wp.i18n, window.wp.components );
