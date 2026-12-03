import { beforeEach, describe, expect, it, vi } from 'vitest';

vi.mock('@/api/client', () => ({
  default: { post: vi.fn(), get: vi.fn() },
}));
vi.mock('@/utils/storage', () => ({
  getToken: vi.fn(),
  setToken: vi.fn(),
  clearToken: vi.fn(),
}));

import client from '@/api/client';
import { setToken, clearToken } from '@/utils/storage';
import { login, register, fetchProfile, logout } from '@/services/auth.service';

beforeEach(() => {
  vi.clearAllMocks();
});

describe('auth service', () => {
  it('stores the Sanctum token and returns the user on login', async () => {
    const user = { id: 1, name: 'Ana', role: 'student' };
    client.post.mockResolvedValue({ data: { token: '1|secret', user } });

    await expect(login({ email: 'a@b.com', password: 'secret123' })).resolves.toEqual(user);
    expect(client.post).toHaveBeenCalledWith('/login', { email: 'a@b.com', password: 'secret123' });
    expect(setToken).toHaveBeenCalledWith('1|secret');
  });

  it('sends only name, email and password on registration (no phone number)', async () => {
    client.post.mockResolvedValue({ data: { token: '2|secret', user: { id: 2 } } });

    await register({ name: 'Ana', email: 'a@b.com', password: 'secret123' });

    expect(client.post).toHaveBeenCalledWith('/register', {
      name: 'Ana',
      email: 'a@b.com',
      password: 'secret123',
    });
  });

  it('unwraps the nested JsonResource from GET /user', async () => {
    client.get.mockResolvedValue({ data: { data: { id: 1, role: 'staff' } } });
    await expect(fetchProfile()).resolves.toEqual({ id: 1, role: 'staff' });
  });

  it('clears the local token even if server logout fails', async () => {
    client.post.mockRejectedValue(new Error('offline'));
    await expect(logout()).rejects.toThrow('offline');
    expect(clearToken).toHaveBeenCalled();
  });
});
