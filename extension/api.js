/**
 * Talks to the portal's extension API (/api/ext/*) with the Sanctum token kept in chrome.storage.local.
 */
export async function settings() {
  const { settings = {} } = await chrome.storage.local.get('settings');
  return settings;
}

export async function saveSettings(patch) {
  const current = await settings();
  await chrome.storage.local.set({ settings: { ...current, ...patch } });
}

export function normaliseBaseUrl(value) {
  const url = new URL(value.trim());
  const local = ['localhost', '127.0.0.1'].includes(url.hostname) || url.hostname.endsWith('.test');
  if (url.protocol !== 'https:' && !(local && url.protocol === 'http:')) {
    throw new Error('Alamat portal harus memakai https://');
  }
  return url.origin;
}

export class ApiError extends Error {
  constructor(message, status) {
    super(message);
    this.status = status;
  }
}

export async function api(path, { method = 'GET', body } = {}) {
  const { baseUrl, token } = await settings();
  if (!baseUrl || !token) throw new ApiError('Belum terhubung ke portal.', 401);

  let response;
  try {
    response = await fetch(`${baseUrl}/api/ext/${path}`, {
      method,
      body,
      headers: { Accept: 'application/json', Authorization: `Bearer ${token}` },
      credentials: 'omit',
    });
  } catch {
    throw new ApiError('Tidak bisa menghubungi portal. Periksa koneksi internet.', 0);
  }

  const json = await response.json().catch(() => ({}));
  if (response.status === 401 || response.status === 403) {
    await saveSettings({ token: null, user: null });
    throw new ApiError('Akses ekstensi berakhir. Hubungkan ulang akun Anda.', response.status);
  }
  if (response.status === 422) {
    const first = Object.values(json.errors ?? {})[0]?.[0];
    throw new ApiError(first ?? json.message ?? 'Data tidak valid.', 422);
  }
  if (response.status === 429) throw new ApiError('Terlalu banyak permintaan. Coba lagi sebentar lagi.', 429);
  if (!response.ok) throw new ApiError(json.message || `Portal menolak permintaan (${response.status}).`, response.status);
  return json.data;
}

export async function connect(baseUrl) {
  const state = crypto.randomUUID().replaceAll('-', '');
  const url = `${baseUrl}/ext/connect?${new URLSearchParams({ redirect_uri: chrome.identity.getRedirectURL(), state })}`;
  const result = await chrome.identity.launchWebAuthFlow({ url, interactive: true });
  const fragment = new URLSearchParams(new URL(result).hash.slice(1));
  if (fragment.get('state') !== state || !fragment.get('token')) throw new Error('Respons portal tidak valid.');

  await saveSettings({ baseUrl, token: fragment.get('token') });
  const user = await api('me');
  await saveSettings({ user });
  return user;
}
