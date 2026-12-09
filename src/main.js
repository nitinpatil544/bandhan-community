/**
 * Bandhan Community — Public JavaScript bundle.
 *
 * Bootstraps Alpine.js with plugins, registers global stores and magic
 * helpers, and exposes shared utilities on window so inline template
 * scripts (bcFeed, bcMessages, etc.) can use them without bundling.
 */

import Alpine from 'alpinejs';
import Intersect from '@alpinejs/intersect';
import Collapse from '@alpinejs/collapse';

import { api }       from './utils/api.js';
import { bcToast }   from './utils/toast.js';
import { timeAgo, formatDate, formatTime } from './utils/time.js';
import { bcNotificationBell } from './components/notification-bell.js';

// ── Alpine plugins ─────────────────────────────────────────────────────────
Alpine.plugin(Intersect);
Alpine.plugin(Collapse);

// ── Global Alpine magic: $api, $toast ─────────────────────────────────────
Alpine.magic('api',   () => api);
Alpine.magic('toast', () => bcToast);

// ── Alpine magic: $timeAgo, $formatDate ───────────────────────────────────
Alpine.magic('timeAgo',    () => timeAgo);
Alpine.magic('formatDate', () => formatDate);
Alpine.magic('formatTime', () => formatTime);

// ── Register global components ─────────────────────────────────────────────
// Template: x-data="bcNotificationBell()"
Alpine.data('bcNotificationBell', bcNotificationBell);

// ── Expose on window (used by inline template scripts) ─────────────────────
window.bcAPI   = api;
window.bcToast = bcToast;

// ── Start Alpine ─────────────────────────────────────────────────────────
window.Alpine = Alpine;
Alpine.start();
