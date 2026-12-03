import axios from 'axios';
import { getToken, clearToken } from '@/utils/storage';

export const UNAUTHORIZED_EVENT = 'auth:unauthorized';
export const PASSWORD_REQUIRED_EVENT = 'auth:password-required';

// The env value must include the /api prefix (see .env.example).
const baseURL = (import.meta.env.VITE_API_BASE_URL || 'http://localhost:8000/api').replace(/\/$/, '');

const client = axios.create({
  baseURL,
  headers: { Accept: 'application/json' },
});

client.interceptors.request.use((config) => {
  const token = getToken();
  if (token) {
    config.headers.Authorization = `Bearer ${token}`;
  }
  return config;
});

const emit = (name) => {
  if (typeof window !== 'undefined') window.dispatchEvent(new CustomEvent(name));
};

client.interceptors.response.use(
  (response) => {
    // A booking, cancellation, check-in ... usually creates a notice: let the bell look right away
    const method = String(response.config?.method || 'get').toLowerCase();
    if (method !== 'get' && !String(response.config?.url || '').includes('notifications')) {
      emit('notifications:changed');
    }
    return response;
  },
  (error) => {
    const status = error.response?.status;
    const data = error.response?.data;

    // 401: token expired or revoked. 403 "deactivated": the account was switched off.
    const deactivated = status === 403 && /deactivated/i.test(data?.message || '') && Boolean(getToken());

    // Only a 401 for the token that is still current may sign the user out; a late
    // answer for an old token (after a quick re-login) must not wipe the new session.
    const sentToken = String(error.config?.headers?.Authorization || '').replace(/^Bearer\s+/i, '');
    const stale = Boolean(sentToken) && sentToken !== getToken();

    if ((status === 401 || deactivated) && !stale) {
      clearToken();
      emit(UNAUTHORIZED_EVENT);
    }
    if (status === 403 && data?.must_change_password) {
      emit(PASSWORD_REQUIRED_EVENT);
    }
    return Promise.reject(error);
  },
);

export default client;
