/**
 * Notification bell widget — used in theme headers.
 *
 * Usage in PHP template:
 *   <div x-data="bndcNotificationBell()" x-init="init()">...</div>
 *
 * Or via the [bndc_notification_bell] shortcode.
 */

import { api } from '../utils/api.js';

export function bndcNotificationBell() {
  return {
    count: 0,
    open:  false,
    items: [],
    loading: false,

    // Live-update config, supplied by the server via bndcData so the admin
    // setting reaches the bundle without a rebuild.
    //
    // Compared against '0'/'' rather than false: wp_localize_script casts
    // every value to a string, so a disabled setting arrives as the string
    // "0" — which is truthy, and `!== false` would have left live updates
    // switched on for exactly the sites that asked for them off.
    live:   !['0', '', 'false'].includes(String(window.bndcData?.notifLive ?? '1')),
    fastMs: Math.max(5, parseInt(window.bndcData?.notifLiveInterval, 10) || 10) * 1000,
    slowMs: 60_000,

    _timer: null,
    _debounce: null,
    _inFlight: false,
    _version: null,

    async init() {
      if (!window.bndcData?.isLoggedIn) return;
      await this.fetchCount();

      if (!this.live) {
        // Previous behaviour, untouched: one fixed 60s poll.
        this._timer = setInterval(() => this.fetchCount(), this.slowMs);
        return;
      }

      this.schedule();

      // A hidden tab used to poll exactly as hard as a focused one. Back off
      // when hidden, and catch up immediately on return instead of waiting
      // out the remainder of an interval.
      document.addEventListener('visibilitychange', () => {
        this.schedule();
        if (!document.hidden) this.refresh();
      });

      // The Pro service worker already broadcasts this on every push; until
      // now nothing listened. When it fires we are as current as the server,
      // so this is the instant path and polling is only the safety net.
      document.addEventListener('bc:push-received', () => this.refresh());

      window.addEventListener('pagehide', () => this.teardown(), { once: true });
    },

    teardown() {
      clearInterval(this._timer);
      clearTimeout(this._debounce);
      this._timer = null;
    },

    // One interval, rescheduled rather than stacked.
    schedule() {
      clearInterval(this._timer);
      this._timer = setInterval(() => this.check(), document.hidden ? this.slowMs : this.fastMs);
    },

    // Cheap "did anything change?" probe. Escalates to a real fetch only when
    // the counter moved, so a quiet tab never re-renders.
    async check() {
      if (this._inFlight) return;
      try {
        const json = await api.get('notifications/version');
        if (!json.success) return;
        const v = json.data?.version ?? 0;
        if (this._version !== null && v === this._version) return;
        this._version = v;
        this.refresh();
      } catch (_) {}
    },

    // Both the push path and the polling path funnel through here, so they
    // cannot drift into different behaviour. Debounced so a burst of events
    // costs one request rather than one each.
    refresh() {
      clearTimeout(this._debounce);
      this._debounce = setTimeout(() => this.fetchCount(), 500);
    },

    async fetchCount() {
      if (this._inFlight) return;
      this._inFlight = true;
      try {
        const json = await api.get('notifications/unread-count');
        if (json.success) this.count = json.data?.count ?? 0;
        // Keep an open dropdown current, but never while it is mid-load —
        // replacing the list under someone reading it is worse than stale.
        if (this.open && !this.loading) await this.fetchItems();
      } catch (_) {} finally {
        this._inFlight = false;
      }
    },

    async toggle() {
      this.open = !this.open;
      if (this.open && this.items.length === 0) {
        await this.fetchItems();
      }
    },

    async fetchItems() {
      this.loading = true;
      try {
        const json = await api.get('notifications', { per_page: 10 });
        if (json.success) this.items = json.data;
      } catch (_) {} finally {
        this.loading = false;
      }
    },

    async markRead(notif) {
      if (notif.is_read) return;
      try {
        await api.put(`notifications/${notif.id}/read`);
        notif.is_read = true;
        this.count = Math.max(0, this.count - 1);
      } catch (_) {}
    },

    async markAllRead() {
      try {
        await api.put('notifications/read-all');
        this.items.forEach(n => { n.is_read = true; });
        this.count = 0;
      } catch (_) {}
    },
  };
}
