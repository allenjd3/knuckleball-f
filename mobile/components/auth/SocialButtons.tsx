import { useEffect, useState } from 'react';
import { Pressable, StyleSheet, View } from 'react-native';

import { Text } from '@/components/ui/Text';
import { api } from '@/lib/api';
import type { SocialProvider } from '@/lib/api/types';
import { useAuth } from '@/lib/auth/AuthContext';

/** Only shows the providers the server has set up. */
export function SocialButtons({ onError }: { onError: (message: string | null) => void }) {
  const { signInWith } = useAuth();
  const [providers, setProviders] = useState<SocialProvider[]>([]);
  const [busy, setBusy] = useState(false);

  useEffect(() => {
    let active = true;
    api.auth
      .providers()
      .then((found) => active && setProviders(found))
      .catch(() => undefined);
    return () => {
      active = false;
    };
  }, []);

  async function start(provider: SocialProvider) {
    if (busy) return;
    setBusy(true);
    onError(null);
    try {
      await signInWith(provider.value);
    } catch (error) {
      onError(error instanceof Error ? error.message : 'Something went wrong. Please try again.');
    } finally {
      setBusy(false);
    }
  }

  if (!providers.length) return null;

  return (
    <View style={styles.container}>
      {providers.map((provider) => (
        <Pressable
          key={provider.value}
          accessibilityRole="button"
          disabled={busy}
          onPress={() => start(provider)}
          style={[styles.button, provider.value === 'apple' && styles.apple, busy && styles.busy]}>
          <Text style={[styles.text, provider.value === 'apple' && styles.appleText]}>Continue with {provider.label}</Text>
        </Pressable>
      ))}
      <Text style={styles.or}>or use your email</Text>
    </View>
  );
}

const styles = StyleSheet.create({
  container: { marginTop: 24, gap: 10 },
  button: { backgroundColor: '#fff', borderRadius: 10, paddingVertical: 14, alignItems: 'center' },
  apple: { backgroundColor: '#000' },
  busy: { opacity: 0.6 },
  text: { color: '#1F2937', fontWeight: '700', fontSize: 16 },
  appleText: { color: '#fff' },
  or: { color: 'rgba(255,255,255,0.85)', fontSize: 13, textAlign: 'center', marginTop: 2 },
});
