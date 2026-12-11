/**
 * Toast notification system.
 *
 * Usage (in Alpine components or vanilla JS):
 *   window.bndcToast.success('Post published!');
 *   window.bndcToast.error('Something went wrong.');
 *   window.bndcToast.info('3 new notifications.');
 */

const DURATION = 4000;

function createContainer() {
  const existing = document.getElementById('bc-toast-container');
  if (existing) return existing;

  const el = document.createElement('div');
  el.id = 'bc-toast-container';
  el.setAttribute('aria-live', 'polite');
  el.setAttribute('aria-atomic', 'false');
  el.style.cssText = [
    'position:fixed',
    'bottom:var(--bc-space-5,20px)',
    'right:var(--bc-space-5,20px)',
    'z-index:99999',
    'display:flex',
    'flex-direction:column',
    'gap:var(--bc-space-2,8px)',
    'pointer-events:none',
  ].join(';');
  document.body.appendChild(el);
  return el;
}

function show(message, type = 'info', duration = DURATION) {
  const container = createContainer();

  const toast = document.createElement('div');
  toast.className = `bc-toast bc-toast--${type}`;
  toast.setAttribute('role', 'status');
  toast.style.pointerEvents = 'auto';
  toast.textContent = message;

  container.appendChild(toast);

  // Animate in.
  requestAnimationFrame(() => {
    toast.classList.add('bc-toast--visible');
  });

  const dismiss = () => {
    toast.classList.remove('bc-toast--visible');
    toast.classList.add('bc-toast--leaving');
    toast.addEventListener('transitionend', () => toast.remove(), { once: true });
  };

  const timer = setTimeout(dismiss, duration);
  toast.addEventListener('click', () => { clearTimeout(timer); dismiss(); });
}

/**
 * Type → sprite icon, mirroring notifIcon() on the notifications page so a
 * toast and the list entry it previews never show different icons.
 */
const ICONS = {
  activity_liked: 'heart',     comment_added: 'comment',
  activity_reshared: 'share',  forum_reply: 'comment',
  friend_request: 'user',      friend_accepted: 'check',
  group_new_member: 'users',   group_invite: 'users',
  group_deleted: 'users',      group_removed: 'users',
  new_message: 'mail',         post_removed: 'flag',
};

/** Tone name, matching the .bc-notif-tone--* classes already in the CSS. */
const TONES = {
  activity_liked: 'like',      comment_added: 'comment',
  forum_reply: 'comment',      activity_reshared: 'success',
  friend_request: 'success',   friend_accepted: 'success',
  group_new_member: 'success', group_invite: 'success',
  new_message: 'info',         post_removed: 'warn',
  group_removed: 'warn',       group_deleted: 'warn',
};

function iconFor(type) {
  if (type && type.indexOf('event_') === 0) return 'calendar';
  return ICONS[type] || 'bell';
}

function toneFor(type) {
  if (type && type.indexOf('event_') === 0) return 'info';
  return TONES[type] || 'neutral';
}

/** Short relative time. Kept local so a toast never waits on another module. */
function timeAgo(iso) {
  const then = Date.parse(String(iso || '').replace(' ', 'T') + 'Z');
  if (isNaN(then)) return '';
  const secs = Math.max(0, Math.round((Date.now() - then) / 1000));
  if (secs < 60)   return `${secs} seconds ago`;
  const mins = Math.round(secs / 60);
  if (mins < 60)   return mins === 1 ? '1 minute ago' : `${mins} minutes ago`;
  const hrs = Math.round(mins / 60);
  if (hrs < 24)    return hrs === 1 ? '1 hour ago' : `${hrs} hours ago`;
  const days = Math.round(hrs / 24);
  return days === 1 ? '1 day ago' : `${days} days ago`;
}

/**
 * Rich notification card: avatar with a type badge, the message, a relative
 * timestamp and a dismiss control.
 *
 * Built with DOM methods rather than innerHTML — the message is server-side
 * text that may contain a member's display name, and a name containing markup
 * must never be able to inject into the page.
 *
 * @param {Object} n Formatted notification from the REST API.
 */
function showNotification(n, duration = 6000) {
  const container = createContainer();

  const card = document.createElement('div');
  card.className = 'bc-toast bc-toast--notif bc-notif-tone--' + toneFor(n.type);
  card.setAttribute('role', 'status');
  card.style.pointerEvents = 'auto';

  // Avatar + type badge.
  const media = document.createElement('span');
  media.className = 'bc-toast-notif__media';
  if (n.actor_avatar) {
    const img = document.createElement('img');
    img.className = 'bc-toast-notif__avatar';
    img.src = n.actor_avatar;
    img.alt = '';
    img.width = 40;
    img.height = 40;
    img.loading = 'lazy';
    media.appendChild(img);
  }
  const badge = document.createElement('span');
  badge.className = 'bc-toast-notif__type';
  badge.setAttribute('aria-hidden', 'true');
  badge.innerHTML = '<svg width="11" height="11"><use href="#bc-icon-' + iconFor(n.type) + '"></use></svg>';
  media.appendChild(badge);

  const body = document.createElement('span');
  body.className = 'bc-toast-notif__body';
  const msg = document.createElement('span');
  msg.className = 'bc-toast-notif__msg';
  msg.textContent = n.message || '';
  const when = document.createElement('span');
  when.className = 'bc-toast-notif__time';
  when.textContent = timeAgo(n.created_at);
  body.appendChild(msg);
  body.appendChild(when);

  const close = document.createElement('button');
  close.type = 'button';
  close.className = 'bc-toast-notif__close';
  close.setAttribute('aria-label', 'Dismiss');
  close.textContent = '×';

  card.appendChild(media);
  card.appendChild(body);
  card.appendChild(close);
  container.appendChild(card);

  requestAnimationFrame(() => card.classList.add('bc-toast--visible'));

  const dismiss = () => {
    card.classList.remove('bc-toast--visible');
    card.classList.add('bc-toast--leaving');
    card.addEventListener('transitionend', () => card.remove(), { once: true });
  };

  const timer = setTimeout(dismiss, duration);

  close.addEventListener('click', (e) => {
    e.stopPropagation();          // dismissing must not also navigate
    clearTimeout(timer);
    dismiss();
  });

  if (n.link) {
    card.style.cursor = 'pointer';
    card.addEventListener('click', () => { window.location.href = n.link; });
  }
}

export const bndcToast = {
  success: (msg, duration) => show(msg, 'success', duration),
  error:   (msg, duration) => show(msg, 'error', duration),
  info:    (msg, duration) => show(msg, 'info', duration),
  warning: (msg, duration) => show(msg, 'warning', duration),
  notification: (n, duration) => showNotification(n, duration),
};
