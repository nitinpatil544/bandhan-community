/**
 * Editor UI for bandhan-community/groups.
 *
 * Plain script (no JSX, no build step) — see feed/index.js for the full
 * rationale. Server-rendered via render.php, so `save` returns null.
 */
( function ( blocks, element, blockEditor, i18n, components ) {
	var el = element.createElement;
	var __ = i18n.__;
	var useBlockProps = blockEditor.useBlockProps;
	var Placeholder = components.Placeholder;

	blocks.registerBlockType( 'bandhan-community/groups', {
		edit: function () {
			var blockProps = useBlockProps( { className: 'bc-block-editor-placeholder' } );

			return el(
				'div',
				blockProps,
				el( Placeholder, {
					icon: 'groups',
					label: __( 'Community Groups', 'bandhan-community' ),
					instructions: __(
						'Shows the Bandhan Community groups directory here. This preview is a placeholder only; the live directory renders on the published page.',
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
