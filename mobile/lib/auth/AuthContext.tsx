import * as SecureStore from 'expo-secure-store';
import * as WebBrowser from 'expo-web-browser';
import { createContext, ReactNode, useCallback, useContext, useEffect, useMemo, useState } from 'react';
import { Platform } from 'react-native';

import { api } from '@/lib/api';
import { ApiError, setAuthToken, setUnauthorizedHandler } from '@/lib/api/client';
import type { SocialProvider, UserProfile } from '@/lib/api/types';
import { registerForPushNotifications } from '@/lib/push';
import { identifyPurchaser } from '@/lib/purchases';

const TOKEN_KEY = 'knuckleball.token';

/** How long startup waits on the server before offering a retry. */
const SESSION_CHECK_TIMEOUT_MS = 8000;

interface AuthState {
  /** `offline`: a saved session that couldn't be checked with the server. */
  status: 'loading' | 'signedOut' | 'signedIn' | 'offline';
  user: UserProfile | null;
  signIn: (email: string, password: string, twoFactorCode?: string) => Promise<void>;
  signUp: (name: string, email: string, password: string, passwordConfirmation: string) => Promise<void>;
  /** Resolves to false when the member closes the browser without signing in. */
  signInWith: (provider: SocialProvider['value']) => Promise<boolean>;
  retryConnection: () => Promise<void>;
  signOut: () => Promise<void>;
  refreshUser: () => Promise<UserProfile | null>;
}

const AuthContext = createContext<AuthState | null>(null);

async function readToken(): Promise<string | null> {
  return Platform.OS === 'web' ? null : SecureStore.getItemAsync(TOKEN_KEY);
}

async function writeToken(token: string | null): Promise<void> {
  if (Platform.OS === 'web') return;
  if (token) {
    await SecureStore.setItemAsync(TOKEN_KEY, token);
  } else {
    await SecureStore.deleteItemAsync(TOKEN_KEY);
  }
}

export function AuthProvider({ children }: { children: ReactNode }) {
  const [status, setStatus] = useState<AuthState['status']>('loading');
  const [user, setUser] = useState<UserProfile | null>(null);

  const clearSession = useCallback(async () => {
    setAuthToken(null);
    await writeToken(null);
    setUser(null);
    setStatus('signedOut');
  }, []);

  const onSignedIn = useCallback(async (profile: UserProfile) => {
    setUser(profile);
    setStatus('signedIn');
    // Best effort: neither should block the member from using the app.
    identifyPurchaser(profile.revenuecat_app_user_id).catch(() => undefined);
    registerForPushNotifications()
      .then((token) => (token ? api.auth.registerPushToken(token) : undefined))
      .catch(() => undefined);
  }, []);

  /** Only a rejected token ends the session; being offline keeps it. */
  const checkSession = useCallback(async () => {
    const controller = new AbortController();
    const timer = setTimeout(() => controller.abort(), SESSION_CHECK_TIMEOUT_MS);
    try {
      await onSignedIn(await api.auth.me(controller.signal));
    } catch (error) {
      if (error instanceof ApiError && error.status === 401) {
        await clearSession();
      } else {
        setStatus('offline');
      }
    } finally {
      clearTimeout(timer);
    }
  }, [clearSession, onSignedIn]);

  useEffect(() => {
    setUnauthorizedHandler(() => {
      clearSession();
    });

    (async () => {
      const token = await readToken().catch(() => null);
      if (!token) {
        setStatus('signedOut');
        return;
      }
      setAuthToken(token);
      await checkSession();
    })();

    return () => setUnauthorizedHandler(null);
  }, [checkSession, clearSession]);

  const signIn = useCallback(
    async (email: string, password: string, twoFactorCode?: string) => {
      const deviceName = `${Platform.OS} · Knuckleball app`;
      const { token, user: profile } = await api.auth.login(email, password, deviceName, twoFactorCode);
      setAuthToken(token);
      await writeToken(token);
      await onSignedIn(profile);
    },
    [onSignedIn],
  );

  const signUp = useCallback(
    async (name: string, email: string, password: string, passwordConfirmation: string) => {
      const { token, user: profile } = await api.auth.register({
        name,
        email,
        password,
        password_confirmation: passwordConfirmation,
        device_name: `${Platform.OS} · Knuckleball app`,
      });
      setAuthToken(token);
      await writeToken(token);
      await onSignedIn(profile);
    },
    [onSignedIn],
  );

  const signInWith = useCallback(
    async (provider: SocialProvider['value']) => {
      const attempt = await api.auth.startSocial(provider);
      const result = await WebBrowser.openAuthSessionAsync(attempt.url, 'knuckleball://auth');
      if (result.type !== 'success') return false;

      const query = result.url.split('?')[1]?.split('#')[0] ?? '';
      const params = Object.fromEntries(query.split('&').map((pair: string) => pair.split('=').map((part) => decodeURIComponent(part))));
      if (!params.code) throw new Error(params.error ?? 'Sign-in did not finish. Please try again.');

      const { token, user: profile } = await api.auth.exchangeSocial({
        request_id: attempt.request_id,
        secret: attempt.secret,
        code: params.code,
        device_name: `${Platform.OS} · Knuckleball app`,
      });
      setAuthToken(token);
      await writeToken(token);
      await onSignedIn(profile);
      return true;
    },
    [onSignedIn],
  );

  const signOut = useCallback(async () => {
    try {
      await api.auth.registerPushToken(null);
      await api.auth.logout();
    } catch {
      // The token may already be revoked; sign out locally regardless.
    }
    await clearSession();
  }, [clearSession]);

  const refreshUser = useCallback(async () => {
    try {
      const profile = await api.auth.me();
      setUser(profile);
      return profile;
    } catch {
      return null;
    }
  }, []);

  const value = useMemo(
    () => ({ status, user, signIn, signUp, signInWith, retryConnection: checkSession, signOut, refreshUser }),
    [status, user, signIn, signUp, checkSession, signOut, refreshUser],
  );

  return <AuthContext.Provider value={value}>{children}</AuthContext.Provider>;
}

export function useAuth(): AuthState {
  const context = useContext(AuthContext);
  if (!context) throw new Error('useAuth must be used inside <AuthProvider>');
  return context;
}
