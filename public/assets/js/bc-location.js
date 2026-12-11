/**
 * bc-location.js — Location / Check-in mixin for bndcFeed + bndcComposerKit (Pro feature).
 *
 * Adds a "Location" toolbar button that opens an inline search box.
 * User types a place name → debounced fetch to /bc/v1/location/search
 * (WP proxy to Nominatim/OpenStreetMap) → dropdown of results → select one.
 *
 * After the activity is created, the location is attached via a separate REST
 * call (same pattern as GIF picker), so it works correctly with the existing
 * submitPost() flow.
 *
 * Config is read from window.bndcLocationConfig (set by wp_add_inline_script) with
 * the .bc-composer-kit element's data attributes as a fallback for bndcComposerKit.
 *
 * @package Bandhan Community
 */
( function () {
	'use strict';

	const DEBOUNCE_MS = 400;

	// ── Apply location mixin to any component base object ────────────────────
	function applyLocationMixin( base ) {

		// ── Extra state ──────────────────────────────────────────────────────
		const locationState = {
			canLocation:       false,
			locationSearchUrl: '',
			locationOpen:      false,
			locationQuery:     '',
			locationResults:   [],
			locationLoading:   false,
			locationError:     '',
			locationDebounce:  null,
			attachedLocation:  null,
		};

		// ── Patch init ───────────────────────────────────────────────────────
		const _baseInit = base.init;
		const locationInit = async function () {
			if ( typeof _baseInit === 'function' ) await _baseInit.call( this );
			// Read from element dataset (bndcComposerKit) with window.bndcLocationConfig fallback (bndcFeed).
			const d   = ( this.$el && this.$el.dataset ) || {};
			const cfg = window.bndcLocationConfig || {};
			this.canLocation       = d.canLocation === '1' || cfg.canLocation === true;
			this.locationSearchUrl = d.locationSearch || cfg.searchUrl || '';
		};

		// ── Patch reset ──────────────────────────────────────────────────────
		const _baseReset = typeof base.resetComposer === 'function' ? base.resetComposer : null;
		const locationReset = function () {
			if ( _baseReset ) _baseReset.call( this );
			this.attachedLocation = null;
			this.locationOpen     = false;
			this.locationResults  = [];
			this.locationQuery    = '';
		};

		// ── Location methods ─────────────────────────────────────────────────
		const locationMethods = {

			toggleLocation() {
				if ( ! this.canLocation ) return;
				this.locationOpen = ! this.locationOpen;
				if ( this.locationOpen ) {
					// Close other panels.
					if ( typeof this.gifOpen   !== 'undefined' ) this.gifOpen   = false;
					if ( typeof this.showEmoji !== 'undefined' ) this.showEmoji = false;
					this.$nextTick( () => {
						const el = document.getElementById( 'bc-location-search' );
						if ( el ) el.focus();
					} );
				}
			},

			handleLocationSearch() {
				if ( this.locationDebounce ) clearTimeout( this.locationDebounce );
				const q = this.locationQuery.trim();
				if ( q.length < 2 ) {
					this.locationResults = [];
					return;
				}
				this.locationDebounce = setTimeout( () => this.searchLocation( q ), DEBOUNCE_MS );
			},

			async searchLocation( q ) {
				if ( ! this.locationSearchUrl ) return;
				this.locationLoading = true;
				this.locationError   = '';
				try {
					const url  = this.locationSearchUrl + '?q=' + encodeURIComponent( q );
					const res  = await fetch( url, { headers: { 'X-WP-Nonce': this.nonce } } );
					const json = await res.json();
					if ( json.success ) {
						this.locationResults = json.data || [];
					} else {
						this.locationError = json.message || 'Search failed.';
					}
				} catch ( e ) {
					this.locationError = 'Network error.';
				} finally {
					this.locationLoading = false;
				}
			},

			pickLocation( place ) {
				this.attachedLocation = place;
				this.locationOpen     = false;
				this.locationQuery    = '';
				this.locationResults  = [];
			},

			removeLocation() {
				this.attachedLocation = null;
			},
		};

		// ── Patch submitPost (only when the component has one) ───────────────
		// bndcProfile uses createPost() instead — guard so we don't crash it.
		const _patchedSubmit = base.submitPost;
		if ( typeof _patchedSubmit === 'function' ) {
			const locationSubmitPost = async function () {
				const location = this.attachedLocation;
				if ( location ) {
					const nonce   = this.nonce;
					const restUrl = this.restUrl;
					const attachAfterCreate = async ( e ) => {
						window.removeEventListener( 'bc-post-created', attachAfterCreate );
						const activity = e.detail;
						if ( ! activity || ! activity.id ) return;
						try {
							await fetch( `${restUrl}/feed/${activity.id}/location`, {
								method:  'POST',
								headers: { 'Content-Type': 'application/json', 'X-WP-Nonce': nonce },
								body:    JSON.stringify( location ),
							} );
						} catch ( err ) {
							// Non-fatal.
						}
					};
					window.addEventListener( 'bc-post-created', attachAfterCreate );
				}
				await _patchedSubmit.call( this );
			};
			base.submitPost = locationSubmitPost;
		}

		// ── Merge into base ──────────────────────────────────────────────────
		Object.assign( base, locationState, locationMethods, { init: locationInit } );
		if ( _baseReset !== null ) base.resetComposer = locationReset;

		return base;
	}

	// ── Wrap a named component factory ────────────────────────────────────────
	function patchTarget( key ) {
		if ( typeof window[ key ] !== 'function' ) return;
		const _orig = window[ key ];
		window[ key ] = function () {
			return applyLocationMixin( _orig() );
		};
	}

	// bandhan-community.js loads as type="module" (ES module), which is ALWAYS
	// deferred — it executes AFTER all classic <script> tags regardless of
	// where they appear in the document.  Classic scripts (like this one)
	// therefore run BEFORE window.bndcFeed / window.bndcComposerKit are defined,
	// so calling patchTarget() synchronously here would silently no-op.
	//
	// The correct hook is 'alpine:init': Alpine 3 dispatches this event
	// (inside the module bundle) immediately before it processes any x-data
	// attributes.  By that point both factories ARE defined, so our wrapper
	// is applied before any component instance is created.
	// bndcFeed + bndcComposerKit: state + methods are injected via PHP.
	// bndcProfile: PHP injection unreliable in inline <script> context — use JS mixin.
	document.addEventListener( 'alpine:init', () => patchTarget( 'bndcProfile' ) );
} )();
