/**
 * Bandhan Community — Public JavaScript bundle.
 *
 * Bootstraps Alpine.js with plugins, registers global stores and magic
 * helpers, and exposes shared utilities on window so inline template
 * scripts (bndcFeed, bndcMessages, etc.) can use them without bundling.
 */

import Alpine from 'alpinejs';
import Intersect from '@alpinejs/intersect';
import Collapse from '@alpinejs/collapse';

import { api }       from './utils/api.js';
import { bndcToast }   from './utils/toast.js';
import { timeAgo, formatDate, formatTime } from './utils/time.js';
import { bndcNotificationBell } from './components/notification-bell.js';

// ── Alpine plugins ─────────────────────────────────────────────────────────
Alpine.plugin(Intersect);
Alpine.plugin(Collapse);

// ── Global Alpine magic: $api, $toast ─────────────────────────────────────
Alpine.magic('api',   () => api);
Alpine.magic('toast', () => bndcToast);

// ── Alpine magic: $timeAgo, $formatDate ───────────────────────────────────
Alpine.magic('timeAgo',    () => timeAgo);
Alpine.magic('formatDate', () => formatDate);
Alpine.magic('formatTime', () => formatTime);

// ── Register global components ─────────────────────────────────────────────
// Template: x-data="bndcNotificationBell()"
Alpine.data('bndcNotificationBell', bndcNotificationBell);

// ── Expose on window (used by inline template scripts) ─────────────────────
window.bndcAPI   = api;
window.bndcToast = bndcToast;

// ── Start Alpine ─────────────────────────────────────────────────────────
window.Alpine = Alpine;
Alpine.start();
