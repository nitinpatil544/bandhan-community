/**
 * Editor UI for buddycommunity/feed.
 *
 * Plain script (no JSX, no build step) using WordPress's built-in globals.
 * The block is server-rendered (see render.php via block.json's "render"
 * key), so `save` returns null and this file only needs to provide an
 * editor-time placeholder — the real feed only exists on the published page
 * (it requires a logged-in viewer and live REST calls, so a faithful live
 * preview inside the editor iframe isn't meaningful here).
 */
( function ( blocks, element, blockEditor, i18n, components ) {
	var el = element.createElement;
	var __ = i18n.__;
	var useBlockProps = blockEditor.useBlockProps;
	var Placeholder = components.Placeholder;

	blocks.registerBlockType( 'buddycommunity/feed', {
		edit: function () {
			var blockProps = useBlockProps( { className: 'bc-block-editor-placeholder' } );

			return el(
				'div',
				blockProps,
				el( Placeholder, {
					icon: 'admin-comments',
					label: __( 'Community Feed', 'buddycommunity' ),
					instructions: __(
						'Shows the BuddyCommunity activity feed here. Visitors must be logged in to see it — this preview is a placeholder only; the live feed renders on the published page.',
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
