/**
 * bc-tags.js — @mention autocomplete mixin for bndcFeed + bndcComposerKit (Pro feature).
 *
 * Detects when a user types "@" followed by letters in the composer textarea
 * and shows a floating dropdown of matching members. Selecting a member
 * inserts "@username" at the cursor position.
 *
 * The actual tag storage (bndc_activity_tags table + notification) happens
 * server-side in TagsModule::process_tags(), which runs on bndc_after_activity_posted.
 * The JS only handles the UX autocomplete — no extra REST call at post time.
 *
 * Config is loaded from window.bndcTagsConfig (set by wp_localize_script):
 *   { searchUrl: '...', nonce: '...' }
 *
 * @package Bandhan Community
 */
( function () {
	'use strict';

	// ── Constants ─────────────────────────────────────────────────────────────
	const MENTION_PATTERN = /@([a-zA-Z0-9_\-.]*)$/;   // @word at end of typed text up to cursor
	const DEBOUNCE_MS     = 300;
	const MIN_CHARS       = 1;

	// ── Apply tags mixin to any component base object ─────────────────────────
	function applyTagsMixin( base ) {

		// ── Config ───────────────────────────────────────────────────────────
		const cfg = window.bndcTagsConfig || {};

		// ── Extra state ──────────────────────────────────────────────────────
		const tagState = {
			mentionOpen:     false,
			mentionQuery:    '',
			mentionResults:  [],
			mentionLoading:  false,
			mentionIndex:    0,   // keyboard-highlighted item
			mentionDebounce: null,
			// Track cursor position to replace the @trigger correctly.
			_mentionStart:   -1,
		};

		// ── Patch init ───────────────────────────────────────────────────────
		const _baseInit = base.init;
		const tagInit = async function () {
			if ( typeof _baseInit === 'function' ) await _baseInit.call( this );
			// Wire textarea keyup after Alpine has mounted the element.
			this.$nextTick( () => this._bindMentionEvents() );
		};

		// ── Mention methods ──────────────────────────────────────────────────
		const tagMethods = {

			/**
			 * Bind mention-detection events to the composer textarea.
			 * Called once from init() after Alpine mounts.
			 */
			_bindMentionEvents() {
				const ta = this.$refs && this.$refs.composerText;
				if ( ! ta ) return;

				ta.addEventListener( 'keydown', ( e ) => this._mentionKeydown( e ) );
				ta.addEventListener( 'input',   ()  => this._detectMention()      );
				ta.addEventListener( 'click',   ()  => this._detectMention()      );
			},

			/**
			 * Check whether the text just before the cursor matches /@\w*$/.
			 * Opens / closes the dropdown accordingly.
			 */
			_detectMention() {
				const ta  = this.$refs && this.$refs.composerText;
				if ( ! ta ) return;

				const textBeforeCursor = ta.value.slice( 0, ta.selectionStart );
				const match            = textBeforeCursor.match( MENTION_PATTERN );

				if ( ! match ) {
					this.closeMention();
					return;
				}

				const query = match[1];
				this._mentionStart = ta.selectionStart - match[0].length; // position of '@'

				if ( query.length < MIN_CHARS ) {
					this.closeMention();
					return;
				}

				if ( query === this.mentionQuery && this.mentionOpen ) {
					return; // Same query — no re-fetch needed.
				}

				this.mentionQuery = query;
				this._fetchMentions( query );
			},

			/**
			 * Debounced fetch from /bc/v1/tags/users.
			 */
			_fetchMentions( q ) {
				if ( this.mentionDebounce ) clearTimeout( this.mentionDebounce );
				this.mentionDebounce = setTimeout( async () => {
					if ( ! cfg.searchUrl ) return;
					this.mentionLoading = true;
					try {
						const url = cfg.searchUrl + '?q=' + encodeURIComponent( q ) + '&limit=8';
						const res = await fetch( url, { headers: { 'X-WP-Nonce': cfg.nonce } } );
						const json = await res.json();
						if ( json.success && json.data.length ) {
							this.mentionResults = json.data;
							this.mentionIndex   = 0;
							this.mentionOpen    = true;
						} else {
							this.closeMention();
						}
					} catch ( err ) {
						this.closeMention();
					} finally {
						this.mentionLoading = false;
					}
				}, DEBOUNCE_MS );
			},

			/**
			 * Keyboard navigation inside the dropdown.
			 */
			_mentionKeydown( e ) {
				if ( ! this.mentionOpen ) return;

				if ( e.key === 'ArrowDown' ) {
					e.preventDefault();
					this.mentionIndex = ( this.mentionIndex + 1 ) % this.mentionResults.length;
				} else if ( e.key === 'ArrowUp' ) {
					e.preventDefault();
					this.mentionIndex = ( this.mentionIndex - 1 + this.mentionResults.length ) % this.mentionResults.length;
				} else if ( e.key === 'Enter' || e.key === 'Tab' ) {
					if ( this.mentionResults[ this.mentionIndex ] ) {
						e.preventDefault();
						this.insertMention( this.mentionResults[ this.mentionIndex ] );
					}
				} else if ( e.key === 'Escape' ) {
					this.closeMention();
				}
			},

			/**
			 * Insert the selected user's @username into the textarea.
			 * Replaces the "@partial" trigger that opened the dropdown.
			 */
			insertMention( user ) {
				const ta = this.$refs && this.$refs.composerText;
				if ( ! ta ) return;

				const before  = ta.value.slice( 0, this._mentionStart );
				const after   = ta.value.slice( ta.selectionStart );
				const insert  = '@' + user.username + ' ';

				this.newPostContent = before + insert + after;

				this.$nextTick( () => {
					const pos = ( before + insert ).length;
					ta.focus();
					ta.setSelectionRange( pos, pos );
				} );

				this.closeMention();
			},

			/**
			 * Close and reset the mention dropdown.
			 */
			closeMention() {
				this.mentionOpen    = false;
				this.mentionResults = [];
				this.mentionQuery   = '';
				this.mentionIndex   = 0;
			},
		};

		// ── Merge into base ──────────────────────────────────────────────────
		Object.assign( base, tagState, tagMethods, { init: tagInit } );

		return base;
	}

	// ── Wrap a named component factory ────────────────────────────────────────
	function patchTarget( key ) {
		if ( typeof window[ key ] !== 'function' ) return;
		const _orig = window[ key ];
		window[ key ] = function () {
			return applyTagsMixin( _orig() );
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

	// ── Comment-box @mention autocomplete (delegated) ─────────────────────────
	//
	// Comment and reply inputs are rendered inside Alpine x-for loops, so the
	// $refs-based composer approach above can't reach them. This controller is
	// pure DOM instead: one floating dropdown appended to <body>, event
	// delegation on the document, and insertion via input.value + a synthetic
	// 'input' event so Alpine's x-model stays in sync. It never touches the
	// composer flow.
	function initCommentMentions() {
		const cfg = window.bndcTagsConfig || {};
		if ( ! cfg.searchUrl || ! cfg.commentsEnabled ) return;

		// Comment + reply inputs (feed, profile, group) and the lightbox form.
		const SELECTOR = '.bc-comment-composer .bc-input, .bc-lb-comment-form .bc-input';

		let dd       = null;  // dropdown element (lazy-created)
		let active   = null;  // input the dropdown is attached to
		let results  = [];
		let index    = 0;
		let start    = -1;    // index of the '@' that opened the dropdown
		let query    = '';
		let debounce = null;

		const escHtml = ( s ) => String( s ?? '' )
			.replace( /&/g, '&amp;' ).replace( /</g, '&lt;' ).replace( />/g, '&gt;' )
			.replace( /"/g, '&quot;' ).replace( /'/g, '&#39;' );

		function ensureDropdown() {
			if ( dd ) return dd;
			dd = document.createElement( 'div' );
			dd.className = 'bc-mention-dropdown bc-mention-dropdown--comments';
			dd.setAttribute( 'role', 'listbox' );
			dd.style.display = 'none';
			document.body.appendChild( dd );
			// mousedown (not click) so selection happens before the input blurs.
			dd.addEventListener( 'mousedown', ( e ) => {
				const btn = e.target.closest( '[data-idx]' );
				if ( btn ) {
					e.preventDefault();
					select( results[ Number( btn.dataset.idx ) ] );
				}
			} );
			return dd;
		}

		function render() {
			ensureDropdown().innerHTML = results.map( ( u, i ) =>
				'<button type="button" class="bc-mention-item' + ( i === index ? ' is-active' : '' ) + '"' +
					' data-idx="' + i + '" role="option" aria-selected="' + ( i === index ) + '">' +
					'<img src="' + escHtml( u.avatar ) + '" alt="" class="bc-mention-item__avatar" width="28" height="28" loading="lazy">' +
					'<span class="bc-mention-item__name">' + escHtml( u.name ) + '</span>' +
					'<span class="bc-mention-item__username">@' + escHtml( u.username ) + '</span>' +
				'</button>'
			).join( '' );
		}

		function position() {
			if ( ! active || ! dd ) return;
			const r = active.getBoundingClientRect();
			dd.style.left     = r.left + 'px';
			dd.style.top      = ( r.bottom + 4 ) + 'px';
			dd.style.minWidth = Math.min( r.width, 320 ) + 'px';
			// Flip above the input when there's no room below.
			requestAnimationFrame( () => {
				const h = dd.offsetHeight;
				if ( r.bottom + 4 + h > window.innerHeight ) {
					dd.style.top = Math.max( 4, r.top - h - 4 ) + 'px';
				}
			} );
		}

		const isOpen = () => dd && dd.style.display !== 'none';

		function open() {
			ensureDropdown().style.display = 'block';
			position();
		}

		function close() {
			if ( dd ) dd.style.display = 'none';
			results = [];
			index   = 0;
			query   = '';
			active  = null;
		}

		function detect( input ) {
			const text  = input.value.slice( 0, input.selectionStart );
			const match = text.match( MENTION_PATTERN );
			if ( ! match ) { close(); return; }

			start = input.selectionStart - match[0].length;
			const q = match[1];
			if ( q.length < MIN_CHARS ) { close(); return; }
			if ( q === query && isOpen() && input === active ) return;

			query = q;
			if ( debounce ) clearTimeout( debounce );
			debounce = setTimeout( async () => {
				try {
					const res  = await fetch(
						cfg.searchUrl + '?q=' + encodeURIComponent( q ) + '&limit=8',
						{ headers: { 'X-WP-Nonce': cfg.nonce } }
					);
					const json = await res.json();
					// Only show if the user is still in the same input.
					if ( json.success && json.data.length && document.activeElement === input ) {
						results = json.data;
						index   = 0;
						active  = input;
						render();
						open();
					} else {
						close();
					}
				} catch ( err ) {
					close();
				}
			}, DEBOUNCE_MS );
		}

		function select( user ) {
			if ( ! user || ! active ) return;
			const input  = active;
			const before = input.value.slice( 0, start );
			const after  = input.value.slice( input.selectionStart );
			const insert = '@' + user.username + ' ';

			input.value = before + insert + after;
			// Sync Alpine's x-model binding.
			input.dispatchEvent( new Event( 'input', { bubbles: true } ) );

			const pos = ( before + insert ).length;
			input.focus();
			input.setSelectionRange( pos, pos );
			close();
		}

		document.addEventListener( 'input', ( e ) => {
			const t = e.target;
			if ( t && t.matches && t.matches( SELECTOR ) ) detect( t );
		} );

		// Capture phase: runs BEFORE Alpine's own keydown handlers on the input,
		// so Enter selects the highlighted member instead of submitting the comment.
		document.addEventListener( 'keydown', ( e ) => {
			if ( ! isOpen() || e.target !== active ) return;
			if ( e.key === 'ArrowDown' ) {
				e.preventDefault(); e.stopPropagation();
				index = ( index + 1 ) % results.length;
				render();
			} else if ( e.key === 'ArrowUp' ) {
				e.preventDefault(); e.stopPropagation();
				index = ( index - 1 + results.length ) % results.length;
				render();
			} else if ( e.key === 'Enter' || e.key === 'Tab' ) {
				e.preventDefault(); e.stopPropagation();
				select( results[ index ] );
			} else if ( e.key === 'Escape' ) {
				e.stopPropagation();
				close();
			}
		}, true );

		// Close when the input loses focus (delay lets dropdown mousedown land first).
		document.addEventListener( 'focusout', ( e ) => {
			if ( e.target === active ) {
				setTimeout( () => { if ( document.activeElement !== active ) close(); }, 150 );
			}
		} );

		// Keep the dropdown glued to the input while scrolling/resizing.
		window.addEventListener( 'scroll', () => { if ( isOpen() ) position(); }, true );
		window.addEventListener( 'resize', () => { if ( isOpen() ) position(); } );
	}

	if ( document.readyState === 'loading' ) {
		document.addEventListener( 'DOMContentLoaded', initCommentMentions );
	} else {
		initCommentMentions();
	}
} )();
