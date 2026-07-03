/**
 * BuddyCommunity — Theme toggle (light / dark / device).
 *
 * Standalone, dependency-free script (no build step). It injects a floating
 * button that cycles through three modes:
 *   light  → always light
 *   dark   → always dark
 *   device → follow the visitor's browser / OS preference
 *
 * The choice is saved in localStorage. When the visitor has not chosen, the
 * site's default mode (window.bcTheme.mode, set by the admin) is used. The
 * initial theme is applied in <head> by an inline script (Assets::print_theme_init)
 * so there is no flash of the wrong theme.
 */
( function () {
	'use strict';

	var STORAGE_KEY = 'bc-theme';
	var root = document.documentElement;
	var MODES = [ 'light', 'dark', 'device' ];

	function siteDefault() {
		return ( window.bcTheme && window.bcTheme.mode ) || 'device';
	}

	function stored() {
		try {
			return localStorage.getItem( STORAGE_KEY );
		} catch ( e ) {
			return null;
		}
	}

	function save( value ) {
		try {
			localStorage.setItem( STORAGE_KEY, value );
		} catch ( e ) {}
	}

	/** The current MODE (light | dark | device): explicit choice, else site default. */
	function currentMode() {
		var s = stored();
		if ( s === 'light' || s === 'dark' || s === 'device' ) {
			return s;
		}
		var d = siteDefault();
		return MODES.indexOf( d ) !== -1 ? d : 'device';
	}

	function systemPrefersDark() {
		return window.matchMedia &&
			window.matchMedia( '(prefers-color-scheme: dark)' ).matches;
	}

	/** Apply a MODE: set/remove data-theme and update the button. */
	function apply( mode ) {
		if ( mode === 'light' || mode === 'dark' ) {
			root.setAttribute( 'data-theme', mode );
		} else {
			root.removeAttribute( 'data-theme' );
		}
		save( mode );
		updateButton( mode );
	}

	function updateButton( mode ) {
		var btn = document.querySelector( '.bc-theme-toggle' );
		if ( ! btn ) {
			return;
		}
		btn.setAttribute( 'data-mode', mode );
		var labels = {
			light: 'Theme: light (click for dark)',
			dark: 'Theme: dark (click for device)',
			device: 'Theme: device (click for light)',
		};
		btn.setAttribute( 'aria-label', labels[ mode ] || 'Toggle theme' );
		btn.setAttribute( 'title', labels[ mode ] || 'Toggle theme' );
	}

	function cycle() {
		var next = MODES[ ( MODES.indexOf( currentMode() ) + 1 ) % MODES.length ];
		apply( next );
	}

	function build() {
		if ( document.querySelector( '.bc-theme-toggle' ) ) {
			return;
		}
		var btn = document.createElement( 'button' );
		btn.type = 'button';
		btn.className = 'bc-theme-toggle';
		btn.innerHTML =
			'<svg class="bc-theme-toggle__sun" viewBox="0 0 24 24" fill="none" ' +
			'stroke="currentColor" stroke-width="2" stroke-linecap="round" ' +
			'stroke-linejoin="round" aria-hidden="true">' +
			'<circle cx="12" cy="12" r="4"></circle>' +
			'<path d="M12 2v2M12 20v2M4.93 4.93l1.41 1.41M17.66 17.66l1.41 1.41' +
			'M2 12h2M20 12h2M6.34 17.66l-1.41 1.41M19.07 4.93l-1.41 1.41"></path>' +
			'</svg>' +
			'<svg class="bc-theme-toggle__moon" viewBox="0 0 24 24" fill="none" ' +
			'stroke="currentColor" stroke-width="2" stroke-linecap="round" ' +
			'stroke-linejoin="round" aria-hidden="true">' +
			'<path d="M21 12.79A9 9 0 1 1 11.21 3 7 7 0 0 0 21 12.79z"></path>' +
			'</svg>' +
			'<svg class="bc-theme-toggle__device" viewBox="0 0 24 24" fill="none" ' +
			'stroke="currentColor" stroke-width="2" stroke-linecap="round" ' +
			'stroke-linejoin="round" aria-hidden="true">' +
			'<rect x="2" y="4" width="20" height="13" rx="2"></rect>' +
			'<path d="M8 21h8M12 17v4"></path>' +
			'</svg>';
		btn.addEventListener( 'click', cycle );

		// Prefer a header slot (e.g. the dashboard top bar) so the toggle lives
		// in the header; otherwise fall back to a floating button on the body.
		var slot = document.querySelector( '[data-bc-theme-slot]' );
		if ( slot ) {
			btn.classList.add( 'bc-theme-toggle--inline' );
			slot.appendChild( btn );
		} else {
			document.body.appendChild( btn );
		}

		// Re-assert the resolved theme (in case the no-flash head script was
		// missed), without forcing a saved choice for first-time visitors.
		var mode = currentMode();
		if ( mode === 'light' || mode === 'dark' ) {
			root.setAttribute( 'data-theme', mode );
		} else {
			root.removeAttribute( 'data-theme' );
		}
		updateButton( mode );
	}

	// Re-render when the OS theme changes while in device mode.
	if ( window.matchMedia ) {
		var mq = window.matchMedia( '(prefers-color-scheme: dark)' );
		var onChange = function () {
			if ( currentMode() === 'device' ) {
				updateButton( 'device' );
			}
		};
		if ( mq.addEventListener ) {
			mq.addEventListener( 'change', onChange );
		} else if ( mq.addListener ) {
			mq.addListener( onChange );
		}
	}

	if ( document.readyState === 'loading' ) {
		document.addEventListener( 'DOMContentLoaded', build );
	} else {
		build();
	}
} )();
