import * as SecureStore from 'expo-secure-store';
import { createContext, ReactNode, useCallback, useContext, useEffect, useMemo, useState } from 'react';
import { Platform } from 'react-native';

import { api } from '@/lib/api';
import { setAuthToken, setUnauthorizedHandler } from '@/lib/api/client';
import type { UserProfile } from '@/lib/api/types';
import { registerForPushNotifications } from '@/lib/push';
import { identifyPurchaser } from '@/lib/purchases';

const TOKEN_KEY = 'knuckleball.token';

interface AuthState {
  status: 'loading' | 'signedOut' | 'signedIn';
  user: UserProfile | null;
  signIn: (email: string, password: string, twoFactorCode?: string) => Promise<void>;
  signUp: (name: string, email: string, password: string, passwordConfirmation: string) => Promise<void>;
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

  useEffect(() => {
    setUnauthorizedHandler(() => {
      clearSession();
    });

    (async () => {
      const token = await readToken();
      if (!token) {
        setStatus('signedOut');
        return;
      }
      setAuthToken(token);
      try {
        await onSignedIn(await api.auth.me());
      } catch {
        await clearSession();
      }
    })();

    return () => setUnauthorizedHandler(null);
  }, [clearSession, onSignedIn]);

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
    () => ({ status, user, signIn, signUp, signOut, refreshUser }),
    [status, user, signIn, signUp, signOut, refreshUser],
  );

  return <AuthContext.Provider value={value}>{children}</AuthContext.Provider>;
}

export function useAuth(): AuthState {
  const context = useContext(AuthContext);
  if (!context) throw new Error('useAuth must be used inside <AuthProvider>');
  return context;
}
