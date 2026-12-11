/**
 * Bandhan Community — header dropdowns for messages & notifications.
 *
 * Standalone classic script (no build step), like theme-toggle.js / bc-auth.js.
 * Registers two Alpine components on the `alpine:init` event fired by the main
 * bundle:
 *
 *   bndcMessagesMenu()       — unread message badge + recent conversations panel
 *   bndcNotificationsMenu()  — unread notification badge + recent notifications
 *
 * Behaviour (per product decision):
 *   - The unread badge polls its count endpoint every ~30s (configurable).
 *   - Polling pauses while the browser tab is hidden, and runs once on return.
 *   - The dropdown list is (re)fetched each time the panel is opened.
 *   - Mark-as-read (single) and Mark-all-read actions update the badge live.
 *
 * Config comes from wp_localize_script as window.bndcHeader.
 */
(function () {
	'use strict';

	var CFG = window.bndcHeader || {};
	var I18N = CFG.i18n || {};
	var REST = (CFG.restUrl || '').replace(/\/$/, '');
	var NONCE = CFG.nonce || '';
	var INTERVAL = Math.max(10000, parseInt(CFG.pollInterval, 10) || 30000);
	var SOUND_ON = !!CFG.soundEnabled;
	var _audioCtx = null;

	/**
	 * Play a short two-tone "ding" using the Web Audio API (no audio file needed).
	 * Honours the effective sound setting and fails silently when blocked.
	 */
	function playChime() {
		if (!SOUND_ON) { return; }
		try {
			var Ctx = window.AudioContext || window.webkitAudioContext;
			if (!Ctx) { return; }
			_audioCtx = _audioCtx || new Ctx();
			if (_audioCtx.state === 'suspended') { _audioCtx.resume(); }
			var t0 = _audioCtx.currentTime;
			[{ f: 880, at: 0 }, { f: 1174.66, at: 0.12 }].forEach(function (n) {
				var osc = _audioCtx.createOscillator();
				var gain = _audioCtx.createGain();
				osc.type = 'sine';
				osc.frequency.value = n.f;
				gain.gain.setValueAtTime(0.0001, t0 + n.at);
				gain.gain.exponentialRampToValueAtTime(0.18, t0 + n.at + 0.02);
				gain.gain.exponentialRampToValueAtTime(0.0001, t0 + n.at + 0.20);
				osc.connect(gain);
				gain.connect(_audioCtx.destination);
				osc.start(t0 + n.at);
				osc.stop(t0 + n.at + 0.22);
			});
		} catch (e) { /* audio unavailable / blocked */ }
	}

	/**
	 * Fetch helper that always sends the REST nonce and parses JSON.
	 *
	 * @param {string} path   Path appended to the REST base.
	 * @param {Object} [opts] fetch options.
	 * @returns {Promise<Object|null>}
	 */
	function api(path, opts) {
		opts = opts || {};
		opts.headers = Object.assign({ 'X-WP-Nonce': NONCE }, opts.headers || {});
		opts.credentials = 'same-origin';
		return fetch(REST + path, opts)
			.then(function (r) { return r.json(); })
			.catch(function () { return null; });
	}

	/** Relative "time ago" string from an ISO / MySQL datetime. */
	/**
	 * Parse a server timestamp as UTC.
	 *
	 * The API returns "YYYY-MM-DD HH:MM:SS" with no zone. Safari treats that
	 * bare form as local time, which would put the watermark hours out and
	 * either suppress every toast or replay old ones.
	 */
	function utcMs(value) {
		var ms = Date.parse(String(value || '').replace(' ', 'T') + 'Z');
		return isNaN(ms) ? 0 : ms;
	}

	function timeAgo(value) {
		if (!value) { return ''; }
		var then = new Date(String(value).replace(' ', 'T'));
		var secs = Math.floor((Date.now() - then.getTime()) / 1000);
		if (isNaN(secs)) { return ''; }
		if (secs < 60) { return I18N.now || 'just now'; }
		var mins = Math.floor(secs / 60);
		if (mins < 60) { return mins + 'm'; }
		var hrs = Math.floor(mins / 60);
		if (hrs < 24) { return hrs + 'h'; }
		var days = Math.floor(hrs / 24);
		if (days < 7) { return days + 'd'; }
		return then.toLocaleDateString();
	}

	/**
	 * Shared dropdown-menu factory.
	 *
	 * @param {Object} c Per-menu configuration.
	 * @param {string} c.countPath  Endpoint returning { data: { count } }.
	 * @param {string} c.listPath   Endpoint returning { data: [ items ] }.
	 * @param {string} c.viewAllUrl Link target for "View all".
	 * @param {Function} c.unreadOf Given an item, return its unread weight.
	 * @param {Function} c.markOne  Given an item, return a Promise that marks it read.
	 * @param {Function} [c.markAll] Optional: mark everything read.
	 */
	function menu(c) {
		return {
			open: false,
			count: 0,
			items: [],
			loading: false,
			_timer: null,
			_primed: false,
			_toastPrimed: false,
			// Watermark is a timestamp, not an id: a repeat notification
			// refreshes the existing row rather than inserting a new one, so
			// its id is unchanged and only created_at moves.
			_lastSeenAt: 0,
			_notifVersion: null,

			init: function () {
				var self = this;
				self.fetchCount();
				self._timer = setInterval(function () {
					if (!document.hidden) { self.fetchCount(); }
				}, INTERVAL);
				document.addEventListener('visibilitychange', function () {
					if (!document.hidden) { self.fetchCount(); }
				});
				// The Pro service worker already broadcasts this on every push,
				// and until now nothing listened. When it fires we are exactly
				// as current as the server, so this is the instant path and the
				// interval above is only a fallback.
				document.addEventListener('bc:push-received', function () {
					self.fetchCount();
				});
				window.addEventListener('pagehide', function () {
					clearInterval(self._timer);
					self._timer = null;
				}, { once: true });
			},

			fetchCount: function () {
				var self = this;
				return api(c.countPath).then(function (r) {
					if (r && r.success) {
						var newCount = (r.data && r.data.count) || 0;
						// Chime only when the unread count rises after the first
						// (baseline) fetch, so we don't ring on initial page load.
						var rose = self._primed && newCount > self.count;
						if (rose) {
							playChime();
						}
						self.count = newCount;
						self._primed = true;

						// Same baseline rule for toasts: the first fetch only
						// records where we started, so opening a page with a
						// backlog of unread items does not fire a stack of
						// popups for things the member already knew about.
						if (c.toasts) {
							if (!self._toastPrimed) {
								self.primeToasts();
							} else {
								// The unread count is not a sufficient trigger:
								// a refreshed notification was already unread,
								// so the count does not move. The version
								// counter changes for any notification activity.
								self.checkVersion(rose);
							}
						}
					}
				});
			},

			// Record the newest id without showing anything.
			primeToasts: function () {
				var self = this;
				self._toastPrimed = true;
				return api(c.listPath).then(function (r) {
					if (r && r.success && Array.isArray(r.data)) {
						self._lastSeenAt = r.data.reduce(function (max, n) {
							return Math.max(max, utcMs(n.created_at));
						}, 0);
					}
				});
			},

			// One cheap read to decide whether anything happened at all.
			checkVersion: function (rose) {
				var self = this;
				return api('/notifications/version').then(function (r) {
					if (!r || !r.success) return;
					var v = (r.data && r.data.version) || 0;
					var changed = self._notifVersion !== null && v !== self._notifVersion;
					self._notifVersion = v;
					if (changed || rose) self.toastNew();
				}).catch(function () {
					if (rose) self.toastNew();
				});
			},

			// Show a card for anything newer than the last id we saw. Capped so
			// a burst cannot bury the screen, and skipped entirely while the
			// dropdown is open — the member is already looking at the list.
			toastNew: function () {
				var self = this;
				if (self.open || !window.bndcToast || !window.bndcToast.notification) return;

				return api(c.listPath).then(function (r) {
					if (!r || !r.success || !Array.isArray(r.data)) return;

					// Advance the watermark past everything seen, including
					// types that are not allowed to pop up — otherwise a
					// filtered-out notification would be re-evaluated on every
					// later poll and could surface once its category was
					// re-enabled, long after the fact.
					var seen = r.data.filter(function (n) {
						return utcMs(n.created_at) > self._lastSeenAt;
					});

					var allowed = window.bndcHeader && window.bndcHeader.toastTypes;
					var fresh = seen.filter(function (n) {
						if (n.is_read) return false;
						// No list configured at all: show everything, matching
						// the server-side "never configured" default.
						if (!Array.isArray(allowed)) return true;
						return allowed.indexOf(n.type) !== -1;
					});

					self._lastSeenAt = seen.reduce(function (max, n) {
						return Math.max(max, utcMs(n.created_at));
					}, self._lastSeenAt);

					if (!fresh.length) return;

					// Oldest first so the newest ends up nearest the corner,
					// and never more than three at once.
					fresh.slice(0, 3).reverse().forEach(function (n, i) {
						setTimeout(function () { window.bndcToast.notification(n); }, i * 150);
					});
				});
			},

			toggle: function () {
				this.open = !this.open;
				if (this.open) {
					this.loadList();
				}
			},

			loadList: function () {
				var self = this;
				self.loading = true;
				return api(c.listPath).then(function (r) {
					self.loading = false;
					if (r && r.success && Array.isArray(r.data)) {
						self.items = r.data;
					}
				});
			},

			timeAgo: timeAgo,

			isUnread: function (item) {
				return c.unreadOf(item) > 0;
			},

			markRead: function (item) {
				var self = this;
				if (c.unreadOf(item) <= 0) {
					self.navigate(item);
					return;
				}
				var weight = c.unreadOf(item);
				c.markOne(item).then(function () {
					c.clearUnread(item);
					self.count = Math.max(0, self.count - weight);
					self.navigate(item);
				});
			},

			markAllRead: function () {
				var self = this;
				if (typeof c.markAll === 'function') {
					c.markAll(self.items).then(function () {
						self.items.forEach(function (it) { c.clearUnread(it); });
						self.count = 0;
					});
				}
			},

			navigate: function (item) {
				if (c.urlOf) {
					var url = c.urlOf(item);
					if (url) { window.location.href = url; }
				}
			},

			viewAll: function () {
				if (c.viewAllUrl) { window.location.href = c.viewAllUrl; }
			}
		};
	}

	// ---- Notifications menu ------------------------------------------------
	function notificationsMenu() {
		return menu({
			countPath: '/notifications/unread-count',
			listPath: '/notifications?per_page=10',
			// Only notifications pop a card. Messages already have their own
			// unread treatment, and toasting both would double up on a reply.
			toasts: true,
			viewAllUrl: CFG.notificationsUrl,
			// Clicking a notification goes to its related page.
			urlOf: function (n) { return n.link || CFG.notificationsUrl; },
			unreadOf: function (n) { return n.is_read ? 0 : 1; },
			clearUnread: function (n) { n.is_read = true; },
			markOne: function (n) {
				return api('/notifications/' + n.id + '/read', { method: 'PUT' });
			},
			markAll: function () {
				return api('/notifications/read-all', { method: 'POST' });
			}
		});
	}

	// ---- Messages menu -----------------------------------------------------
	function messagesMenu() {
		return menu({
			countPath: '/messages/unread-count',
			listPath: '/messages?per_page=10',
			viewAllUrl: CFG.messagesUrl,
			// Open the specific conversation that was clicked.
			urlOf: function (conv) {
				var base = CFG.messagesUrl || '';
				if (!conv || !conv.id) { return base; }
				return base + (base.indexOf('?') === -1 ? '?' : '&') + 'conversation=' + conv.id;
			},
			unreadOf: function (conv) { return parseInt(conv.unread_count, 10) || 0; },
			clearUnread: function (conv) { conv.unread_count = 0; },
			markOne: function (conv) {
				return api('/messages/' + conv.id + '/read', { method: 'PUT' });
			},
			markAll: function (items) {
				var unread = (items || []).filter(function (c) {
					return (parseInt(c.unread_count, 10) || 0) > 0;
				});
				return Promise.all(unread.map(function (c) {
					return api('/messages/' + c.id + '/read', { method: 'PUT' });
				}));
			}
		});
	}

	document.addEventListener('alpine:init', function () {
		if (!window.Alpine || typeof window.Alpine.data !== 'function') { return; }
		window.Alpine.data('bndcNotificationsMenu', notificationsMenu);
		window.Alpine.data('bndcMessagesMenu', messagesMenu);
	});

	// ---- Mobile popover positioning ----------------------------------------
	// Below 860px, .bc-dash-pop (messages / notifications / the account menu)
	// switches to position:fixed with a static top offset based on the
	// topbar's assumed height, plus extra space reserved for the WP admin bar
	// when logged in (see dashboard.css). That static reservation is correct
	// at scroll position 0, but WordPress renders #wpadminbar as
	// position:absolute below 600px, so it scrolls away with the page —
	// once the user has scrolled past it, the CSS is still holding open a
	// gap for a bar that's no longer on screen, and the dropdown appears
	// too far below the header.
	//
	// Measuring the topbar's *live* bottom edge instead of assuming a height
	// sidesteps this entirely: .bc-dash-topbar is position:sticky, so its
	// on-screen bottom edge is always correct — admin bar visible or
	// scrolled away, logged in or not — without needing to know why.
	var MOBILE_POP_QUERY = '(max-width: 860px)';

	function positionOpenPopovers() {
		if (!window.matchMedia || !window.matchMedia(MOBILE_POP_QUERY).matches) {
			return;
		}
		var topbar = document.querySelector('.bc-dash-topbar');
		if (!topbar) { return; }
		var top = topbar.getBoundingClientRect().bottom + 8;
		document.querySelectorAll('.bc-dash-pop').forEach(function (pop) {
			if (getComputedStyle(pop).display !== 'none') {
				pop.style.top = top + 'px';
			}
		});
	}

	// A click is what opens/closes every .bc-dash-pop (Alpine's x-show runs
	// synchronously on click), so re-measuring right after — on the next
	// frame, once Alpine has updated `display` — catches every open/close
	// without hooking into each menu's own Alpine component individually.
	document.addEventListener('click', function () {
		requestAnimationFrame(positionOpenPopovers);
	});
	window.addEventListener('resize', positionOpenPopovers);
	window.addEventListener('orientationchange', positionOpenPopovers);

	// Also re-measure while actively scrolling with the panel still open:
	// mobile browsers resize their *visual* viewport as the address bar
	// collapses/expands during scroll (position:fixed is anchored to that
	// visual viewport), so a value measured once at open-time can drift a
	// few pixels until the scroll settles. rAF-throttled so this stays cheap
	// even on fast momentum scrolling.
	var scrollQueued = false;
	window.addEventListener('scroll', function () {
		if (scrollQueued) { return; }
		scrollQueued = true;
		requestAnimationFrame(function () {
			scrollQueued = false;
			positionOpenPopovers();
		});
	}, { passive: true });

	// iOS/Android also fire this as the address bar animates, independent of
	// a scroll event actually being dispatched.
	if (window.visualViewport) {
		window.visualViewport.addEventListener('resize', positionOpenPopovers);
		window.visualViewport.addEventListener('scroll', positionOpenPopovers);
	}
})();
