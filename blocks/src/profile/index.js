/**
 * Editor UI for buddycommunity/profile. See feed/index.js for the
 * no-build-step rationale.
 *
 * The one real setting here is "which member" — implemented as a
 * ComboboxControl that searches WordPress's own core REST endpoint
 * (wp/v2/users) as the admin types, storing just the numeric user ID as the
 * block attribute. No new BuddyCommunity REST endpoint was needed for this,
 * since every BuddyCommunity profile maps 1:1 to a WordPress user.
 *
 * If the current admin/editor can't query wp/v2/users (some roles below
 * Administrator don't have the `list_users` capability the endpoint
 * requires), the search silently returns no results and the field is left
 * at "current visitor's own profile" (userId 0) — the block still works,
 * it just can't target a specific member from this account.
 */
( function ( blocks, element, blockEditor, i18n, components, apiFetch ) {
	var el = element.createElement;
	var __ = i18n.__;
	var useState = element.useState;
	var useEffect = element.useEffect;
	var useBlockProps = blockEditor.useBlockProps;
	var InspectorControls = blockEditor.InspectorControls;
	var Placeholder = components.Placeholder;
	var PanelBody = components.PanelBody;
	var ComboboxControl = components.ComboboxControl;

	blocks.registerBlockType( 'buddycommunity/profile', {
		edit: function ( props ) {
			var attributes = props.attributes;
			var setAttributes = props.setAttributes;
			var blockProps = useBlockProps( { className: 'bc-block-editor-placeholder' } );

			var stateOptions = useState( [] );
			var options = stateOptions[ 0 ];
			var setOptions = stateOptions[ 1 ];

			var stateLabel = useState( '' );
			var selectedLabel = stateLabel[ 0 ];
			var setSelectedLabel = stateLabel[ 1 ];

			// Seed the combobox with the currently-selected member's name
			// (once) so the field doesn't show a blank value after reload.
			useEffect( function () {
				if ( ! attributes.userId ) {
					return;
				}
				apiFetch( { path: '/wp/v2/users/' + attributes.userId + '?context=edit' } )
					.then( function ( user ) {
						setSelectedLabel( user.name );
						setOptions( [ { value: user.id, label: user.name } ] );
					} )
					.catch( function () {
						// Not found, or this account can't read it — leave as-is.
					} );
				// eslint-disable-next-line
			}, [] );

			function onSearch( search ) {
				if ( ! search ) {
					return;
				}
				apiFetch( { path: '/wp/v2/users?search=' + encodeURIComponent( search ) + '&per_page=20&context=edit' } )
					.then( function ( users ) {
						setOptions(
							users.map( function ( user ) {
								return { value: user.id, label: user.name };
							} )
						);
					} )
					.catch( function () {
						setOptions( [] );
					} );
			}

			return el(
				element.Fragment,
				{},
				el(
					InspectorControls,
					{},
					el(
						PanelBody,
						{ title: __( 'Settings', 'buddycommunity' ) },
						el( ComboboxControl, {
							label: __( 'Member', 'buddycommunity' ),
							help: __( 'Leave empty to always show the current visitor’s own profile.', 'buddycommunity' ),
							value: attributes.userId || null,
							options: options,
							onFilterValueChange: onSearch,
							onChange: function ( value ) {
								setAttributes( { userId: value ? parseInt( value, 10 ) : 0 } );
							},
						} )
					)
				),
				el(
					'div',
					blockProps,
					el( Placeholder, {
						icon: 'id-alt',
						label: __( 'Member Profile', 'buddycommunity' ),
						instructions: attributes.userId
							? __( 'Shows the profile of: ', 'buddycommunity' ) + ( selectedLabel || ( '#' + attributes.userId ) )
							: __(
									'Shows the current visitor’s own profile here. Pick a specific member in the sidebar to always show theirs instead.',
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
} )( window.wp.blocks, window.wp.element, window.wp.blockEditor, window.wp.i18n, window.wp.components, window.wp.apiFetch );
