/**
 * bc-tags.js — @mention autocomplete mixin for bcFeed + bcComposerKit (Pro feature).
 *
 * Detects when a user types "@" followed by letters in the composer textarea
 * and shows a floating dropdown of matching members. Selecting a member
 * inserts "@username" at the cursor position.
 *
 * The actual tag storage (bc_activity_tags table + notification) happens
 * server-side in TagsModule::process_tags(), which runs on bc_after_activity_posted.
 * The JS only handles the UX autocomplete — no extra REST call at post time.
 *
 * Config is loaded from window.bcTagsConfig (set by wp_localize_script):
 *   { searchUrl: '...', nonce: '...' }
 *
 * @package BuddyCommunity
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
		const cfg = window.bcTagsConfig || {};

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

	// buddycommunity.js loads as type="module" (ES module), which is ALWAYS
	// deferred — it executes AFTER all classic <script> tags regardless of
	// where they appear in the document.  Classic scripts (like this one)
	// therefore run BEFORE window.bcFeed / window.bcComposerKit are defined,
	// so calling patchTarget() synchronously here would silently no-op.
	//
	// The correct hook is 'alpine:init': Alpine 3 dispatches this event
	// (inside the module bundle) immediately before it processes any x-data
	// attributes.  By that point both factories ARE defined, so our wrapper
	// is applied before any component instance is created.
	// bcFeed + bcComposerKit: state + methods are injected via PHP.
	// bcProfile: PHP injection unreliable in inline <script> context — use JS mixin.
	document.addEventListener( 'alpine:init', () => patchTarget( 'bcProfile' ) );
} )();
