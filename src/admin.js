/**
 * Bandhan Community — Admin JavaScript bundle.
 *
 * Plain DOM scripting (no Alpine in admin). Data is localized as `bndcAdminData`
 * via wp_localize_script. Written without ES-module-only syntax so it runs
 * whether the browser loads it as a module or a classic <script>.
 */

// ── Helpers ─────────────────────────────────────────────────────────────────
function bndcGet(path, key, fallback) {
  return (window.bndcAdminData && (key ? window.bndcAdminData[path]?.[key] : window.bndcAdminData[path])) ?? fallback;
}

function bndcConfirm() {
  return window.confirm(bndcGet('i18n', 'confirm', 'Are you sure?'));
}

/**
 * After a report is actioned, drop its row and decrement the pending counters
 * (header pill + "Pending" tab pill) so the UI reflects reality without a reload.
 */
function bndcRemoveReportRow(row) {
  if (!row) return;
  row.remove();

  document.querySelectorAll('.bc-pill--count, .bc-filter-tab--active .bc-pill').forEach((pill) => {
    const n = parseInt(pill.textContent.trim(), 10);
    if (!Number.isNaN(n)) {
      const next = Math.max(0, n - 1);
      if (next === 0) pill.remove();
      else pill.textContent = String(next);
    }
  });

  // If the table is now empty, reload so the empty-state card renders.
  if (!document.querySelector('.bc-admin-table tbody tr')) {
    window.location.reload();
  }
}

// ── Settings page ───────────────────────────────────────────────────────────
function initSettings() {
  const form = document.querySelector('#bc-settings-form');
  if (!form) return;

  form.addEventListener('submit', async (e) => {
    e.preventDefault();
    const btn = form.querySelector('[type=submit]');
    const notice = document.querySelector('#bc-settings-notice');

    btn.disabled = true;
    btn.textContent = bndcGet('i18n', 'saving', 'Saving…');

    try {
      const data = Object.fromEntries(new FormData(form));
      const res = await fetch(bndcGet('restUrl', null, '') + '/settings', {
        method: 'POST',
        credentials: 'same-origin',
        headers: { 'Content-Type': 'application/json', 'X-WP-Nonce': bndcGet('nonce', null, '') },
        body: JSON.stringify(data),
      });
      const json = await res.json();
      if (notice) {
        notice.className = json.success ? 'notice notice-success is-dismissible' : 'notice notice-error';
        notice.querySelector('p').textContent = json.success
          ? bndcGet('i18n', 'saved', 'Settings saved.')
          : (json.message ?? bndcGet('i18n', 'error', 'An error occurred.'));
        notice.style.display = '';
      }
    } catch (_) {
      if (notice) {
        notice.className = 'notice notice-error';
        notice.querySelector('p').textContent = bndcGet('i18n', 'error', 'An error occurred.');
        notice.style.display = '';
      }
    } finally {
      btn.disabled = false;
      btn.textContent = bndcGet('i18n', 'save', 'Save Settings');
    }
  });
}

// ── Moderation queue — quick actions ─────────────────────────────────────────
function initModerationQueue() {
  document.querySelectorAll('[data-bc-mod-action]').forEach((btn) => {
    btn.addEventListener('click', async () => {
      const reportId = btn.dataset.reportId;
      const action = btn.dataset.bcModAction;
      if (!reportId || !action) return;
      if (!bndcConfirm()) return;

      // Disable every action button in this row while the request is in flight.
      const row = btn.closest('tr');
      const rowButtons = row ? row.querySelectorAll('[data-bc-mod-action]') : [btn];
      rowButtons.forEach((b) => { b.disabled = true; });
      const original = btn.textContent;
      btn.textContent = bndcGet('i18n', 'working', 'Working…');

      try {
        const res = await fetch(`${bndcGet('restUrl', null, '')}/reports/${reportId}`, {
          method: 'POST', // EDITABLE route; POST avoids PUT preflight/proxy quirks.
          credentials: 'same-origin',
          headers: { 'Content-Type': 'application/json', 'X-WP-Nonce': bndcGet('nonce', null, '') },
          body: JSON.stringify({ action }),
        });

        let json = null;
        try { json = await res.json(); } catch (_) { /* non-JSON body */ }

        const ok = res.ok && (json === null || json.success !== false);
        if (!ok) {
          const message = (json && (json.message || json.data?.message)) || `Request failed (HTTP ${res.status}).`;
          window.alert(message);
          rowButtons.forEach((b) => { b.disabled = false; });
          btn.textContent = original;
          return;
        }

        // Success — remove the row and update the counters.
        bndcRemoveReportRow(row);
      } catch (err) {
        window.alert(bndcGet('i18n', 'error', 'An error occurred.') + ' ' + (err?.message ?? ''));
        rowButtons.forEach((b) => { b.disabled = false; });
        btn.textContent = original;
      }
    });
  });
}

// ── Dashboard stats refresh ──────────────────────────────────────────────────
function initDashboardStats() {
  const container = document.querySelector('#bc-dashboard-stats');
  if (!container) return;

  fetch(`${bndcGet('restUrl', null, '')}/admin/stats`, {
    credentials: 'same-origin',
    headers: { 'X-WP-Nonce': bndcGet('nonce', null, '') },
  })
    .then((r) => r.json())
    .then((json) => {
      if (!json.success) return;
      Object.entries(json.data).forEach(([key, val]) => {
        const el = container.querySelector(`[data-stat="${key}"]`);
        if (el) el.textContent = val.toLocaleString();
      });
    })
    .catch(() => {});
}

// ── Boot ─────────────────────────────────────────────────────────────────────
function bndcBootAdmin() {
  initSettings();
  initModerationQueue();
  initDashboardStats();
}

if (document.readyState === 'loading') {
  document.addEventListener('DOMContentLoaded', bndcBootAdmin);
} else {
  // Module scripts / late injection: DOM is already parsed, run immediately.
  bndcBootAdmin();
}
