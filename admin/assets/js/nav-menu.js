/**
 * Settings → Menus: reorder, add and remove rows.
 *
 * Order is the order of the rows in the DOM. Nothing here stores a position —
 * on submit the field names are renumbered to match what is on screen, and the
 * server reads the rows back in the order they arrive. That keeps this file
 * small and means there is no second source of truth that could drift from what
 * the admin sees.
 */
( function () {
	'use strict';

	var form = document.getElementById( 'bc-nav-menu-form' );
	if ( ! form || ! window.bcNavMenu ) { return; }

	var cfg = window.bcNavMenu;

	function rows( list ) {
		return list.querySelectorAll( '[data-row]' );
	}

	function limitFor( location ) {
		return 'header' === location ? cfg.maxHeader : cfg.maxSidebar;
	}

	/** Rewrite name="bc_nav[loc][N][field]" so N follows on-screen order. */
	function renumber( section ) {
		var location = section.getAttribute( 'data-list' );
		var list     = section.querySelector( '[data-rows]' );

		Array.prototype.forEach.call( rows( list ), function ( row, i ) {
			Array.prototype.forEach.call( row.querySelectorAll( '[name]' ), function ( el ) {
				el.name = el.name.replace(
					/^bc_nav\[[^\]]+\]\[[^\]]+\]/,
					'bc_nav[' + location + '][' + i + ']'
				);
			} );
		} );
	}

	/** Disable the move buttons that would do nothing. */
	function syncButtons( list ) {
		var all = rows( list );

		Array.prototype.forEach.call( all, function ( row, i ) {
			var up   = row.querySelector( '[data-move="up"]' );
			var down = row.querySelector( '[data-move="down"]' );

			if ( up )   { up.disabled   = 0 === i; }
			if ( down ) { down.disabled = all.length - 1 === i; }
		} );
	}

	function counts( section ) {
		var location = section.getAttribute( 'data-list' );
		var list     = section.querySelector( '[data-rows]' );
		var add      = section.querySelector( '[data-add]' );

		// Hidden rows do not take a slot on screen, but they still count against
		// the stored limit — the server enforces the same number.
		add.disabled = rows( list ).length >= limitFor( location );
		add.title    = add.disabled ? cfg.i18n.tooMany : '';
	}

	function refresh( section ) {
		var list = section.querySelector( '[data-rows]' );
		syncButtons( list );
		counts( section );
	}

	form.addEventListener( 'click', function ( e ) {
		var target  = e.target.closest( '[data-move], [data-add], [data-remove]' );
		if ( ! target ) { return; }

		var section = target.closest( '[data-list]' );
		if ( ! section ) { return; }

		var list = section.querySelector( '[data-rows]' );

		if ( target.hasAttribute( 'data-move' ) ) {
			var row = target.closest( '[data-row]' );

			if ( 'up' === target.getAttribute( 'data-move' ) && row.previousElementSibling ) {
				list.insertBefore( row, row.previousElementSibling );
			} else if ( 'down' === target.getAttribute( 'data-move' ) && row.nextElementSibling ) {
				list.insertBefore( row.nextElementSibling, row );
			}

			// Keep the control the admin just used under their finger.
			target.focus();
			refresh( section );
			return;
		}

		if ( target.hasAttribute( 'data-add' ) ) {
			var location = section.getAttribute( 'data-list' );
			var tpl      = section.querySelector( 'template[data-template]' );

			if ( rows( list ).length >= limitFor( location ) ) { return; }

			var holder       = document.createElement( 'div' );
			holder.innerHTML = tpl.innerHTML.replace( /__INDEX__/g, String( rows( list ).length ) );

			var fresh = holder.firstElementChild;
			list.appendChild( fresh );
			refresh( section );

			var first = fresh.querySelector( 'input[type="text"]' );
			if ( first ) { first.focus(); }
			return;
		}

		if ( target.hasAttribute( 'data-remove' ) ) {
			if ( ! window.confirm( cfg.i18n.confirmDel ) ) { return; }

			target.closest( '[data-row]' ).remove();
			refresh( section );
		}
	} );

	// Renumber on submit so the on-screen order is what the server receives.
	form.addEventListener( 'submit', function ( e ) {
		var submitter = e.submitter;

		// The reset button asks first, and sends nothing worth renumbering.
		if ( submitter && submitter.hasAttribute( 'data-confirm' ) ) {
			if ( ! window.confirm( submitter.getAttribute( 'data-confirm' ) ) ) {
				e.preventDefault();
				return;
			}
		}

		Array.prototype.forEach.call( form.querySelectorAll( '[data-list]' ), renumber );
	} );

	Array.prototype.forEach.call( form.querySelectorAll( '[data-list]' ), refresh );
}() );
