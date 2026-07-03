/**
 * Notification bell widget — used in theme headers.
 *
 * Usage in PHP template:
 *   <div x-data="bcNotificationBell()" x-init="init()">...</div>
 *
 * Or via the [bc_notification_bell] shortcode.
 */

import { api } from '../utils/api.js';

export function bcNotificationBell() {
  return {
    count: 0,
    open:  false,
    items: [],
    loading: false,

    async init() {
      if (!window.bcData?.isLoggedIn) return;
      await this.fetchCount();
      // Poll every 60s for new notifications.
      setInterval(() => this.fetchCount(), 60_000);
    },

    async fetchCount() {
      try {
        const json = await api.get('notifications/unread-count');
        if (json.success) this.count = json.data?.count ?? 0;
      } catch (_) {}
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
