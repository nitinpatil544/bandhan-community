/**
 * Bandhan Community — auth popup (login / register) Alpine component.
 *
 * Standalone classic script (no build step), mirroring theme-toggle.js. It
 * registers the `bndcAuth` Alpine component on the `alpine:init` event fired by
 * the main bundle, and talks to admin-ajax for login / registration.
 *
 * Config is provided by wp_localize_script as `window.bndcAuth`.
 */
(function () {
	'use strict';

	var CFG = window.bndcAuth || {};
	var I18N = CFG.i18n || {};

	/**
	 * POST form-encoded data to admin-ajax and return the parsed JSON.
	 *
	 * @param {string} action admin-ajax action name.
	 * @param {Object} data   Key/value payload.
	 * @returns {Promise<Object>}
	 */
	function post(action, data) {
		var body = new URLSearchParams();
		body.append('action', action);
		body.append('nonce', CFG.nonce || '');
		body.append('redirect_to', CFG.redirect || '');
		Object.keys(data).forEach(function (k) {
			if (data[k] === true) {
				body.append(k, '1');
			} else if (Array.isArray(data[k])) {
				// Multi-value fields (e.g. bndc_pf[3][]) — one entry per value
				// so PHP receives a proper array.
				data[k].forEach(function (v) { body.append(k, v); });
			} else if (data[k] !== false && data[k] != null) {
				body.append(k, data[k]);
			}
		});

		return fetch(CFG.ajaxUrl, {
			method: 'POST',
			credentials: 'same-origin',
			headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
			body: body.toString()
		}).then(function (res) {
			return res.json().catch(function () {
				return { success: false, data: { message: I18N.genericError } };
			});
		});
	}

	function component(opts) {
		opts = opts || {};
		return {
			open: !!opts.open,
			wall: !!opts.wall,
			tab: opts.tab || 'login',
			busy: false,
			showPass: false,
			alert: '',
			alertType: 'error',
			login: { log: '', pwd: '', remember: false },
			reg: { user_login: '', user_email: '', user_pass: '' },
			// Ticked state of the Terms checkbox. Only rendered when the admin
			// requires consent; the server enforces it regardless of this.
			consent: false,
			require2fa: false,   // second step: show the 2FA code field
			twofa: '',           // the entered 6-digit / backup code
			twofaVia: 'app',     // 'app' | 'email' — how the code is delivered

			/**
			 * Password strength for the Register form's progress bar.
			 * Returns { score: 0-5, percent: 0-100, label, className }.
			 */
			passwordStrength: function () {
				var pwd = this.reg.user_pass || '';
				if (!pwd) {
					return { score: 0, percent: 0, label: '', className: '' };
				}

				var score = 0;
				if (pwd.length >= 6) score++;
				if (pwd.length >= 10) score++;
				if (/[a-z]/.test(pwd) && /[A-Z]/.test(pwd)) score++;
				if (/\d/.test(pwd)) score++;
				if (/[^A-Za-z0-9]/.test(pwd)) score++;

				var label, className;
				if (score <= 2) {
					label = I18N.passwordWeak || 'Weak';
					className = 'is-weak';
				} else if (score === 3) {
					label = I18N.passwordMedium || 'Medium';
					className = 'is-medium';
				} else {
					label = I18N.passwordStrong || 'Strong';
					className = 'is-strong';
				}

				return { score: score, percent: Math.round((score / 5) * 100), label: label, className: className };
			},

			openTab: function (tab) {
				this.tab = tab === 'register' ? 'register' : 'login';
				this.alert = '';
				this.open = true;
			},

			close: function () {
				if (this.wall) {
					return;
				}
				this.open = false;
				this.alert = '';
			},

			notify: function (message, type) {
				this.alert = message || '';
				this.alertType = type || 'error';
			},

			submitLogin: function () {
				var self = this;
				if (self.busy) {
					return;
				}
				if (!self.login.log || !self.login.pwd) {
					self.notify(I18N.fillFields, 'error');
					return;
				}
				self.busy = true;
				self.notify('', 'info');

				post('bndc_login', {
					log: self.login.log,
					pwd: self.login.pwd,
					rememberme: self.login.remember,
					bndc_2fa_code: self.require2fa ? self.twofa : ''
				}).then(function (r) {
					if (r && r.success) {
						self.notify((r.data && r.data.message) || '', 'success');
						self.go(r.data && r.data.redirect);
						return;
					}
					self.busy = false;
					// Password was right but a second factor is needed: reveal
					// the 2FA field and keep the username/password so the next
					// submit carries the code.
					if (r && r.data && r.data.require_2fa) {
						self.require2fa = true;
						if (r.data.via) { self.twofaVia = r.data.via; }
						self.notify((r.data && r.data.message) || '', r.data.invalid_2fa ? 'error' : 'info');
						return;
					}
					self.notify((r && r.data && r.data.message) || I18N.genericError, 'error');
				}).catch(function () {
					self.busy = false;
					self.notify(I18N.genericError, 'error');
				});
			},

			submitRegister: function () {
				var self = this;
				if (self.busy) {
					return;
				}
				if (!self.reg.user_login || !self.reg.user_email || !self.reg.user_pass) {
					self.notify(I18N.fillFields, 'error');
					return;
				}
				if (self.passwordStrength().score <= 2) {
					self.notify(I18N.passwordTooWeak || 'Your password is too weak.', 'error');
					return;
				}
				self.busy = true;
				self.notify('', 'info');

				var payload = {
					user_login: self.reg.user_login,
					user_email: self.reg.user_email,
					user_pass: self.reg.user_pass
				};

				if (self.consent) {
					payload.bndc_legal_consent = '1';
				}

				// Custom profile fields rendered into the register form by the
				// Profile Fields engine (name="bndc_pf[{id}]" / "bndc_pf[{id}][]").
				// Serialised into the same admin-ajax payload; the server
				// validates them before creating the account.
				var pfInputs = document.querySelectorAll('#bc-auth-register-fields [name^="bndc_pf["]');
				Array.prototype.forEach.call(pfInputs, function (el) {
					if ((el.type === 'checkbox' || el.type === 'radio') && !el.checked) {
						return;
					}
					if (el.multiple && el.selectedOptions) {
						payload[el.name] = Array.prototype.map.call(el.selectedOptions, function (opt) {
							return opt.value;
						});
						return;
					}
					if (el.name.slice(-2) === '[]') {
						payload[el.name] = payload[el.name] || [];
						payload[el.name].push(el.value);
						return;
					}
					payload[el.name] = el.value;
				});

				post('bndc_register', payload).then(function (r) {
					if (r && r.success) {
						// Account is held for admin approval — show the message,
						// switch back to the login tab, do NOT redirect.
						if (r.data && r.data.pending) {
							self.busy = false;
							self.reg = { user_login: '', user_email: '', user_pass: '' };
							self.consent = false;
							self.tab = 'login';
							self.notify((r.data && r.data.message) || '', 'success');
							return;
						}
						self.notify((r.data && r.data.message) || '', 'success');
						self.go(r.data && r.data.redirect);
					} else {
						self.busy = false;
						self.notify((r && r.data && r.data.message) || I18N.genericError, 'error');
					}
				}).catch(function () {
					self.busy = false;
					self.notify(I18N.genericError, 'error');
				});
			},

			go: function (url) {
				window.location.href = url || CFG.redirect || window.location.href;
			}
		};
	}

	// Register with Alpine when it initialises (the main bundle starts Alpine).
	document.addEventListener('alpine:init', function () {
		if (window.Alpine && typeof window.Alpine.data === 'function') {
			window.Alpine.data('bndcAuth', component);
		}
	});

	// Let any element with [data-bc-auth] open the popup (e.g. "Log in" buttons).
	// data-bc-auth="register" opens the register tab.
	document.addEventListener('click', function (e) {
		var trigger = e.target.closest ? e.target.closest('[data-bc-auth]') : null;
		if (!trigger) {
			return;
		}
		e.preventDefault();
		var tab = trigger.getAttribute('data-bc-auth') || 'login';
		window.dispatchEvent(new CustomEvent('bc-auth-open', { detail: tab }));
	});
})();
