/**
 * Editor UI for buddycommunity/forum. See feed/index.js for the no-build-step
 * rationale. Unlike the Profile block's member picker, there's no existing
 * REST endpoint to search individual forums by name, so this exposes the
 * shortcode's own "forum_id" as a plain number field for now (0 = all
 * forums) — a searchable picker (matching the Group Tiers admin picker
 * pattern from earlier work) is a reasonable follow-up if this block sees
 * heavy use.
 */
( function ( blocks, element, blockEditor, i18n, components ) {
	var el = element.createElement;
	var __ = i18n.__;
	var useBlockProps = blockEditor.useBlockProps;
	var InspectorControls = blockEditor.InspectorControls;
	var Placeholder = components.Placeholder;
	var PanelBody = components.PanelBody;
	var TextControl = components.TextControl;

	blocks.registerBlockType( 'buddycommunity/forum', {
		edit: function ( props ) {
			var attributes = props.attributes;
			var setAttributes = props.setAttributes;
			var blockProps = useBlockProps( { className: 'bc-block-editor-placeholder' } );

			return el(
				element.Fragment,
				{},
				el(
					InspectorControls,
					{},
					el(
						PanelBody,
						{ title: __( 'Settings', 'buddycommunity' ) },
						el( TextControl, {
							label: __( 'Forum ID', 'buddycommunity' ),
							help: __( '0 shows all forums.', 'buddycommunity' ),
							type: 'number',
							min: 0,
							value: attributes.forumId,
							onChange: function ( value ) {
								setAttributes( { forumId: value ? parseInt( value, 10 ) : 0 } );
							},
						} )
					)
				),
				el(
					'div',
					blockProps,
					el( Placeholder, {
						icon: 'megaphone',
						label: __( 'Forum', 'buddycommunity' ),
						instructions: attributes.forumId
							? __( 'Shows forum #', 'buddycommunity' ) + attributes.forumId
							: __(
									'Shows all BuddyCommunity forums here. Set a Forum ID in the sidebar to scope this to one forum.',
									'buddycommunity'
							  ),
					} )
				)
			);
		},
		save: function () {
			return null;
		},
	} );
} )( window.wp.blocks, window.wp.element, window.wp.blockEditor, window.wp.i18n, window.wp.components );
