/**
 * Bandhan Community REST API client.
 *
 * Wraps fetch with nonce auth, consistent error handling,
 * and the bndcData globals injected by wp_localize_script.
 */

const config = () => window.bndcData ?? {};

export async function apiFetch(path, options = {}) {
  const { restUrl, nonce } = config();
  const url = path.startsWith('http') ? path : `${restUrl}/${path.replace(/^\//, '')}`;

  const headers = {
    'X-WP-Nonce': nonce,
    ...options.headers,
  };

  if (options.body && typeof options.body === 'object' && !(options.body instanceof FormData)) {
    options.body = JSON.stringify(options.body);
    headers['Content-Type'] = 'application/json';
  }

  const res = await fetch(url, { ...options, headers });

  if (!res.ok) {
    const err = await res.json().catch(() => ({}));
    throw new Error(err.message ?? `HTTP ${res.status}`);
  }

  return res.json();
}

export const api = {
  get:    (path, params) => {
    const qs = params ? '?' + new URLSearchParams(params) : '';
    return apiFetch(path + qs);
  },
  post:   (path, body) => apiFetch(path, { method: 'POST', body }),
  put:    (path, body) => apiFetch(path, { method: 'PUT', body }),
  delete: (path)       => apiFetch(path, { method: 'DELETE' }),
};
