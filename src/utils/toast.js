/**
 * Toast notification system.
 *
 * Usage (in Alpine components or vanilla JS):
 *   window.bcToast.success('Post published!');
 *   window.bcToast.error('Something went wrong.');
 *   window.bcToast.info('3 new notifications.');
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

export const bcToast = {
  success: (msg, duration) => show(msg, 'success', duration),
  error:   (msg, duration) => show(msg, 'error', duration),
  info:    (msg, duration) => show(msg, 'info', duration),
  warning: (msg, duration) => show(msg, 'warning', duration),
};
