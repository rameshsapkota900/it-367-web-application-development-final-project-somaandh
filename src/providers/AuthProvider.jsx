import { useCallback, useEffect, useMemo, useRef, useState } from 'react';
import { AuthContext } from './auth-context';
import { UNAUTHORIZED_EVENT, PASSWORD_REQUIRED_EVENT } from '@/api/client';
import { getToken, clearToken } from '@/utils/storage';
import * as authService from '@/services/auth.service';

const HYDRATE_ATTEMPTS = 3;
const HYDRATE_RETRY_MS = 1200;

export default function AuthProvider({ children }) {
  const initialToken = useRef(getToken());
  const [token, setToken] = useState(initialToken.current);
  const [user, setUser] = useState(null);
  const [isLoading, setIsLoading] = useState(Boolean(initialToken.current));
  const skipHydration = useRef(false);

  // Hydrate the user from GET /user when a token already exists (e.g. after refresh).
  useEffect(() => {
    if (!token) {
      setIsLoading(false);
      return undefined;
    }

    if (skipHydration.current) {
      skipHydration.current = false;
      setIsLoading(false);
      return undefined;
    }

    let active = true;
    setIsLoading(true);

    // Only a rejected token ends the session. A network blip or a server hiccup on
    // refresh is retried a few times, so a student on weak Wi-Fi is not signed out.
    const load = async () => {
      for (let attempt = 0; attempt < HYDRATE_ATTEMPTS; attempt += 1) {
        try {
          const profile = await authService.fetchProfile();
          if (active) setUser(profile);
          return;
        } catch (error) {
          const status = error?.response?.status;
          if (status === 401 || status === 403 || attempt === HYDRATE_ATTEMPTS - 1) throw error;
          await new Promise((resolve) => setTimeout(resolve, HYDRATE_RETRY_MS * (attempt + 1)));
          if (!active) return;
        }
      }
    };

    load()
      .catch(() => {
        if (!active) return;
        clearToken();
        setToken(null);
        setUser(null);
      })
      .finally(() => {
        if (active) setIsLoading(false);
      });

    return () => {
      active = false;
    };
  }, [token]);

  // The API client reports expired sessions and pending password changes.
  useEffect(() => {
    const signedOut = () => {
      setToken(null);
      setUser(null);
      setIsLoading(false);
    };
    const passwordRequired = () => setUser((current) => (current ? { ...current, must_change_password: true } : current));
    window.addEventListener(UNAUTHORIZED_EVENT, signedOut);
    window.addEventListener(PASSWORD_REQUIRED_EVENT, passwordRequired);
    return () => {
      window.removeEventListener(UNAUTHORIZED_EVENT, signedOut);
      window.removeEventListener(PASSWORD_REQUIRED_EVENT, passwordRequired);
    };
  }, []);

  const startSession = useCallback((profile) => {
    skipHydration.current = true;
    setToken(getToken());
    setUser(profile);
    setIsLoading(false);
    return profile;
  }, []);

  const login = useCallback(async (credentials) => startSession(await authService.login(credentials)), [startSession]);
  const register = useCallback(async (payload) => startSession(await authService.register(payload)), [startSession]);

  const endSession = useCallback(() => {
    setToken(null);
    setUser(null);
    setIsLoading(false);
  }, []);

  const logout = useCallback(async () => {
    try {
      await authService.logout();
    } catch {
      // The local session ends even if the server cannot be reached
    } finally {
      endSession();
    }
  }, [endSession]);

  const logoutEverywhere = useCallback(async () => {
    await authService.logoutAll();
    endSession();
  }, [endSession]);

  const changePassword = useCallback(async (payload) => {
    const profile = await authService.changePassword(payload);
    setUser(profile);
    return profile;
  }, []);

  const updateProfile = useCallback(async (payload) => {
    const profile = await authService.updateProfile(payload);
    setUser(profile);
    return profile;
  }, []);

  const value = useMemo(
    () => ({ user, token, isLoading, login, register, logout, logoutEverywhere, changePassword, updateProfile }),
    [user, token, isLoading, login, register, logout, logoutEverywhere, changePassword, updateProfile],
  );

  return <AuthContext.Provider value={value}>{children}</AuthContext.Provider>;
}
