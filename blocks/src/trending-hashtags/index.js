/**
 * Editor UI for buddycommunity/trending-hashtags. See feed/index.js for the
 * no-build-step rationale. This block has one real setting ("count"), shown
 * as a RangeControl in the block's Inspector sidebar.
 */
( function ( blocks, element, blockEditor, i18n, components ) {
	var el = element.createElement;
	var __ = i18n.__;
	var useBlockProps = blockEditor.useBlockProps;
	var InspectorControls = blockEditor.InspectorControls;
	var Placeholder = components.Placeholder;
	var PanelBody = components.PanelBody;
	var RangeControl = components.RangeControl;

	blocks.registerBlockType( 'buddycommunity/trending-hashtags', {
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
						el( RangeControl, {
							label: __( 'Number of hashtags', 'buddycommunity' ),
							value: attributes.count,
							onChange: function ( value ) {
								setAttributes( { count: value } );
							},
							min: 1,
							max: 50,
						} )
					)
				),
				el(
					'div',
					blockProps,
					el( Placeholder, {
						icon: 'tag',
						label: __( 'Trending Hashtags', 'buddycommunity' ),
						instructions: __(
							'Shows the top trending hashtags here. This preview is a placeholder only; the live list renders on the published page.',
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
