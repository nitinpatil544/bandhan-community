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
	if ( ! form || ! window.bndcNavMenu ) { return; }

	var cfg = window.bndcNavMenu;

	function rows( list ) {
		return list.querySelectorAll( '[data-row]' );
	}

	function limitFor( location ) {
		return 'header' === location ? cfg.maxHeader : cfg.maxSidebar;
	}

	/** Rewrite name="bndc_nav[loc][N][field]" so N follows on-screen order. */
	function renumber( section ) {
		var location = section.getAttribute( 'data-list' );
		var list     = section.querySelector( '[data-rows]' );

		Array.prototype.forEach.call( rows( list ), function ( row, i ) {
			Array.prototype.forEach.call( row.querySelectorAll( '[name]' ), function ( el ) {
				el.name = el.name.replace(
					/^bndc_nav\[[^\]]+\]\[[^\]]+\]/,
					'bndc_nav[' + location + '][' + i + ']'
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

	/** "3 / 6" badge; turns amber when the menu is full. */
	function badge( section ) {
		var location = section.getAttribute( 'data-list' );
		var total    = rows( section.querySelector( '[data-rows]' ) ).length;
		var max      = limitFor( location );
		var el       = section.querySelector( '[data-count]' );

		if ( ! el ) { return; }
		el.textContent = total + ' / ' + max;
		el.classList.toggle( 'is-full', total >= max );
	}

	/** Header preview: the visible items in their current order. */
	function preview( section ) {
		var bar = section.querySelector( '[data-preview]' );
		if ( ! bar ) { return; }

		bar.textContent = '';

		Array.prototype.forEach.call( rows( section.querySelector( '[data-rows]' ) ), function ( row ) {
			var hide = row.querySelector( '[data-hide]' );
			if ( hide && hide.checked ) { return; }

			var src  = row.querySelector( '[data-label]' );
			var text = src ? ( 'INPUT' === src.tagName ? src.value : src.textContent ).trim() : '';
			var chip = document.createElement( 'span' );

			chip.className   = 'bc-nav-chip';
			chip.textContent = text || cfg.i18n.untitled;
			bar.appendChild( chip );
		} );

		if ( ! bar.firstChild ) {
			var none = document.createElement( 'span' );
			none.className   = 'bc-nav-preview__empty';
			none.textContent = cfg.i18n.empty;
			bar.appendChild( none );
		}
	}

	function refresh( section ) {
		var list = section.querySelector( '[data-rows]' );
		syncButtons( list );
		counts( section );
		badge( section );
		preview( section );
	}

	/** Reordering changes no input, so tell the page's unsaved-changes tracker. */
	function touched() {
		form.dispatchEvent( new Event( 'change', { bubbles: true } ) );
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
			touched();
			return;
		}

		if ( target.hasAttribute( 'data-add' ) ) {
			var location = section.getAttribute( 'data-list' );
			var tpl      = section.querySelector( 'template[data-template]' );

			if ( rows( list ).length >= limitFor( location ) ) { return; }

			var holder       = document.createElement( 'div' );
			holder.innerHTML = tpl.innerHTML.replace( /__INDEX__/g, String( rows( list ).length ) );

			var fresh = holder.firstElementChild;
			fresh.classList.add( 'is-new' );
			list.appendChild( fresh );
			refresh( section );
			touched();

			var first = fresh.querySelector( 'input[type="text"]' );
			if ( first ) { first.focus(); }
			return;
		}

		if ( target.hasAttribute( 'data-remove' ) ) {
			if ( ! window.confirm( cfg.i18n.confirmDel ) ) { return; }

			target.closest( '[data-row]' ).remove();
			refresh( section );
			touched();
		}
	} );

	// Hide toggle dims the row; typing a label updates the preview.
	form.addEventListener( 'change', function ( e ) {
		var hide = e.target.closest ? e.target.closest( '[data-hide]' ) : null;
		if ( hide ) {
			hide.closest( '[data-row]' ).classList.toggle( 'is-hidden', hide.checked );
		}
	} );

	form.addEventListener( 'input', function ( e ) {
		if ( e.target.hasAttribute && e.target.hasAttribute( 'data-label' ) ) {
			preview( e.target.closest( '[data-list]' ) );
		}
	} );
	form.addEventListener( 'change', function ( e ) {
		var section = e.target.closest ? e.target.closest( '[data-list]' ) : null;
		if ( section ) { preview( section ); }
	} );

	// Drag to reorder. Only the grip starts a drag, so selecting text in the
	// fields still works; the up/down buttons stay for keyboard users.
	var dragRow = null;

	function clearMarks( list ) {
		Array.prototype.forEach.call( list.querySelectorAll( '.is-drop-before, .is-drop-after' ), function ( r ) {
			r.classList.remove( 'is-drop-before', 'is-drop-after' );
		} );
	}

	form.addEventListener( 'mousedown', function ( e ) {
		var grip = e.target.closest ? e.target.closest( '[data-grip]' ) : null;
		if ( grip ) { grip.closest( '[data-row]' ).draggable = true; }
	} );

	form.addEventListener( 'dragstart', function ( e ) {
		var row = e.target.closest ? e.target.closest( '[data-row]' ) : null;
		if ( ! row || ! row.draggable ) { return; }

		dragRow = row;
		row.classList.add( 'is-dragging' );
		e.dataTransfer.effectAllowed = 'move';
		e.dataTransfer.setData( 'text/plain', '' ); // Firefox needs data to start a drag.
	} );

	form.addEventListener( 'dragover', function ( e ) {
		if ( ! dragRow ) { return; }

		var over = e.target.closest ? e.target.closest( '[data-row]' ) : null;
		var list = dragRow.parentNode;

		// Stay inside the list the drag started in; header and sidebar do not mix.
		if ( ! over || over === dragRow || over.parentNode !== list ) { return; }

		e.preventDefault();
		var box   = over.getBoundingClientRect();
		var after = e.clientY > box.top + box.height / 2;

		clearMarks( list );
		over.classList.add( after ? 'is-drop-after' : 'is-drop-before' );
	} );

	form.addEventListener( 'drop', function ( e ) {
		if ( ! dragRow ) { return; }

		var list = dragRow.parentNode;
		var mark = list.querySelector( '.is-drop-before, .is-drop-after' );
		if ( ! mark ) { return; }

		e.preventDefault();
		if ( mark.classList.contains( 'is-drop-after' ) ) {
			list.insertBefore( dragRow, mark.nextElementSibling );
		} else {
			list.insertBefore( dragRow, mark );
		}

		refresh( list.closest( '[data-list]' ) );
		touched();
	} );

	form.addEventListener( 'dragend', function () {
		if ( ! dragRow ) { return; }

		dragRow.classList.remove( 'is-dragging' );
		dragRow.draggable = false;
		clearMarks( dragRow.parentNode );
		dragRow = null;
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
