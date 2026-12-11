/**
 * bc-gif.js — GIF Picker mixin for bndcFeed + bndcComposerKit (Pro feature).
 *
 * Merges additional state + methods into both bndcFeed (main feed modal) and
 * bndcComposerKit (group/single composer) so the GIF picker works in all contexts.
 *
 * How it works:
 *  1. GifModule PHP exposes window.bndcGifConfig (canGif, searchUrl, trendUrl) via
 *     wp_add_inline_script. The .bc-composer-kit element also carries data-can-gif
 *     etc. as a fallback for bndcComposerKit's dataset read.
 *  2. On alpine:init this script wraps both window.bndcFeed and window.bndcComposerKit
 *     so every instance already has GIF state before Alpine initialises any x-data.
 *  3. The GIF button's :class="{ 'is-active': gifOpen || attachedGif }" therefore
 *     never throws a ReferenceError regardless of which component owns the toolbar.
 *  4. User picks a GIF → attachedGif is set → preview shown in composer.
 *  5. On submitPost(), the GIF is attached to the new activity via REST.
 *
 * @package Bandhan Community
 */
( function () {
	'use strict';

	// ── Apply GIF mixin to any component base object ──────────────────────────
	function applyGifMixin( base ) {

		// ── Extra state ──────────────────────────────────────────────────────
		const gifState = {
			canGif:       false,
			gifSearchUrl: '',
			gifTrendUrl:  '',
			gifOpen:      false,
			gifTab:       'trending',   // 'trending' | 'search'
			gifQuery:     '',
			gifResults:   [],
			gifLoading:   false,
			gifError:     '',
			gifDebounce:  null,
			attachedGif:  null,
		};

		// ── Patch init ───────────────────────────────────────────────────────
		const _baseInit  = base.init;
		const gifInit = async function () {
			if ( typeof _baseInit === 'function' ) await _baseInit.call( this );
			// Read from element dataset (bndcComposerKit) with window.bndcGifConfig fallback (bndcFeed).
			const d   = ( this.$el && this.$el.dataset ) || {};
			const cfg = window.bndcGifConfig || {};
			this.canGif       = d.canGif === '1' || cfg.canGif === true;
			this.gifSearchUrl = d.gifSearch || cfg.searchUrl || '';
			this.gifTrendUrl  = d.gifTrend  || cfg.trendUrl  || '';
		};

		// ── Patch reset ──────────────────────────────────────────────────────
		const _baseReset = typeof base.resetComposer === 'function' ? base.resetComposer : null;
		const gifReset = function () {
			if ( _baseReset ) _baseReset.call( this );
			this.attachedGif = null;
			this.gifOpen     = false;
			this.gifResults  = [];
			this.gifQuery    = '';
			this.gifTab      = 'trending';
		};

		// ── GIF methods ──────────────────────────────────────────────────────
		const gifMethods = {
			/**
			 * Toggle the GIF picker panel.
			 */
			toggleGif() {
				if ( ! this.canGif ) return;
				this.gifOpen = ! this.gifOpen;
				if ( this.gifOpen ) {
					// Close other panels.
					if ( typeof this.locationOpen !== 'undefined' ) this.locationOpen = false;
					if ( typeof this.showEmoji    !== 'undefined' ) this.showEmoji    = false;
					if ( this.gifResults.length === 0 ) this.loadTrending();
				}
			},

			/**
			 * Load trending GIFs from Giphy (cached server-side 15 min).
			 */
			async loadTrending() {
				if ( ! this.gifTrendUrl ) return;
				this.gifLoading = true;
				this.gifError   = '';
				try {
					const res  = await fetch( this.gifTrendUrl, {
						headers: { 'X-WP-Nonce': this.nonce },
					} );
					const json = await res.json();
					if ( json.success ) {
						this.gifResults = json.data || [];
						this.gifTab     = 'trending';
					} else {
						this.gifError = json.message || 'Could not load GIFs.';
					}
				} catch ( e ) {
					this.gifError = 'Network error.';
				} finally {
					this.gifLoading = false;
				}
			},

			/**
			 * Debounced search: fires 400 ms after the user stops typing.
			 */
			handleGifSearch() {
				if ( this.gifDebounce ) clearTimeout( this.gifDebounce );
				const q = this.gifQuery.trim();
				if ( q.length < 2 ) {
					if ( q.length === 0 ) this.loadTrending();
					return;
				}
				this.gifDebounce = setTimeout( () => this.searchGifs( q ), 400 );
			},

			/**
			 * Fetch search results from Giphy (cached 5 min server-side).
			 */
			async searchGifs( q ) {
				if ( ! this.gifSearchUrl ) return;
				this.gifLoading = true;
				this.gifError   = '';
				try {
					const url  = this.gifSearchUrl + '?q=' + encodeURIComponent( q ) + '&limit=24';
					const res  = await fetch( url, {
						headers: { 'X-WP-Nonce': this.nonce },
					} );
					const json = await res.json();
					if ( json.success ) {
						this.gifResults = json.data || [];
						this.gifTab     = 'search';
					} else {
						this.gifError = json.message || 'Search failed.';
					}
				} catch ( e ) {
					this.gifError = 'Network error.';
				} finally {
					this.gifLoading = false;
				}
			},

			/**
			 * Select a GIF and attach it to the composer.
			 */
			pickGif( gif ) {
				this.attachedGif = gif;
				this.gifOpen     = false;
				this.postBg      = '';  // Clear background color if set.
			},

			/**
			 * Remove the attached GIF.
			 */
			removeGif() {
				this.attachedGif = null;
			},
		};

		// ── Patch submitPost (only when the component has one) ───────────────
		// bndcProfile uses createPost() instead — guard so we don't crash it.
		const _patchedSubmit = base.submitPost;
		if ( typeof _patchedSubmit === 'function' ) {
			const gifSubmitPost = async function () {
				const gif = this.attachedGif;
				if ( gif ) {
					const nonce   = this.nonce;
					const restUrl = this.restUrl;
					const attachAfterCreate = async ( e ) => {
						window.removeEventListener( 'bc-post-created', attachAfterCreate );
						const activity = e.detail;
						if ( ! activity || ! activity.id ) return;
						try {
							await fetch( `${restUrl}/feed/${activity.id}/gif`, {
								method:  'POST',
								headers: {
									'Content-Type': 'application/json',
									'X-WP-Nonce':   nonce,
								},
								body: JSON.stringify( gif ),
							} );
						} catch ( err ) {
							// Non-fatal: GIF attachment failed silently.
						}
					};
					window.addEventListener( 'bc-post-created', attachAfterCreate );
				}
				await _patchedSubmit.call( this );
			};
			base.submitPost = gifSubmitPost;
		}

		// ── Merge into base ──────────────────────────────────────────────────
		Object.assign( base, gifState, gifMethods, { init: gifInit } );
		if ( _baseReset !== null ) base.resetComposer = gifReset;

		return base;
	}

	// ── Wrap a named component factory ────────────────────────────────────────
	function patchTarget( key ) {
		if ( typeof window[ key ] !== 'function' ) return;
		const _orig = window[ key ];
		window[ key ] = function () {
			return applyGifMixin( _orig() );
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
