import { beforeEach, describe, expect, it, vi } from 'vitest';

// Minimal browser stand-ins: the client only needs localStorage and window events
const store = new Map();
const listeners = new Map();

beforeEach(() => {
  store.clear();
  listeners.clear();
  vi.resetModules();
  globalThis.localStorage = {
    getItem: (key) => (store.has(key) ? store.get(key) : null),
    setItem: (key, value) => store.set(key, String(value)),
    removeItem: (key) => store.delete(key),
  };
  globalThis.CustomEvent = class CustomEvent {
    constructor(name) {
      this.type = name;
    }
  };
  globalThis.window = {
    dispatchEvent: (event) => (listeners.get(event.type) || []).forEach((fn) => fn(event)),
    addEventListener: (name, fn) => listeners.set(name, [...(listeners.get(name) || []), fn]),
  };
});

const loadClient = async () => {
  const module = await import('./client');
  const { getToken } = await import('@/utils/storage');
  return { ...module, getToken };
};

const handlers = (client) => ({
  ok: client.interceptors.response.handlers[0].fulfilled,
  fail: client.interceptors.response.handlers[0].rejected,
});

describe('API client', () => {
  it('tells the bell to refresh after a successful write, but not after a read', async () => {
    const { default: client } = await loadClient();
    const seen = vi.fn();
    window.addEventListener('notifications:changed', seen);
    const { ok } = handlers(client);

    ok({ config: { method: 'get', url: '/bookings' } });
    expect(seen).not.toHaveBeenCalled();

    ok({ config: { method: 'post', url: '/bookings' } });
    expect(seen).toHaveBeenCalledTimes(1);

    ok({ config: { method: 'patch', url: '/notifications/read-all' } });
    expect(seen).toHaveBeenCalledTimes(1);
  });

  it('signs the user out on a 401 for the current token', async () => {
    const { default: client, UNAUTHORIZED_EVENT, getToken } = await loadClient();
    localStorage.setItem('auth_token', 'new');
    const signedOut = vi.fn();
    window.addEventListener(UNAUTHORIZED_EVENT, signedOut);
    const { fail } = handlers(client);

    const sent = getToken();
    await expect(fail({ response: { status: 401, data: {} }, config: { headers: { Authorization: `Bearer ${sent}` } } })).rejects.toBeTruthy();

    expect(signedOut).toHaveBeenCalledTimes(1);
    expect(getToken()).toBeNull();
  });

  it('ignores a late 401 that belongs to an old token', async () => {
    const { default: client, UNAUTHORIZED_EVENT, getToken } = await loadClient();
    const { setToken } = await import('@/utils/storage');
    setToken('fresh-token');
    const signedOut = vi.fn();
    window.addEventListener(UNAUTHORIZED_EVENT, signedOut);
    const { fail } = handlers(client);

    await expect(fail({ response: { status: 401, data: {} }, config: { headers: { Authorization: 'Bearer old-token' } } })).rejects.toBeTruthy();

    expect(signedOut).not.toHaveBeenCalled();
    expect(getToken()).toBe('fresh-token');
  });

  it('asks for a password change when the API says it is required', async () => {
    const { default: client, PASSWORD_REQUIRED_EVENT } = await loadClient();
    const required = vi.fn();
    window.addEventListener(PASSWORD_REQUIRED_EVENT, required);
    const { fail } = handlers(client);

    await expect(fail({ response: { status: 403, data: { must_change_password: true } }, config: {} })).rejects.toBeTruthy();

    expect(required).toHaveBeenCalledTimes(1);
  });
});
