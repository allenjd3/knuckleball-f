import { StatusBar } from 'expo-status-bar';
import { useState } from 'react';
import { ActivityIndicator, Pressable, StyleSheet, View } from 'react-native';

import { Text } from '@/components/ui/Text';
import { Brand } from '@/constants/Colors';
import { Fonts } from '@/constants/Fonts';
import { useAuth } from '@/lib/auth/AuthContext';

/** Shown at launch when a saved session can't be checked with the server. */
export function ConnectionScreen() {
  const { retryConnection, signOut } = useAuth();
  const [busy, setBusy] = useState(false);

  async function run(action: () => Promise<void>) {
    setBusy(true);
    try {
      await action();
    } finally {
      setBusy(false);
    }
  }

  return (
    <View style={styles.screen}>
      <StatusBar style="light" />
      <Text style={styles.logo}>Knuckleball</Text>
      <Text style={styles.title}>Can&apos;t connect right now</Text>
      <Text style={styles.message}>Check your connection and try again. You&apos;re still signed in.</Text>
      <Pressable accessibilityRole="button" style={styles.button} onPress={() => run(retryConnection)} disabled={busy}>
        {busy ? <ActivityIndicator color={Brand.red} /> : <Text style={styles.buttonText}>Retry</Text>}
      </Pressable>
      <Pressable accessibilityRole="button" style={styles.link} onPress={() => run(signOut)} disabled={busy}>
        <Text style={styles.linkText}>Sign out</Text>
      </Pressable>
    </View>
  );
}

const styles = StyleSheet.create({
  screen: { flex: 1, justifyContent: 'center', padding: 24, backgroundColor: Brand.red },
  logo: { color: '#fff', fontSize: 40, fontFamily: Fonts.display, textAlign: 'center', letterSpacing: 2 },
  title: { color: '#fff', fontSize: 18, fontWeight: '700', textAlign: 'center', marginTop: 24 },
  message: { color: 'rgba(255,255,255,0.85)', fontSize: 14, lineHeight: 20, textAlign: 'center', marginTop: 8 },
  button: { backgroundColor: '#fff', borderRadius: 12, paddingVertical: 15, alignItems: 'center', marginTop: 24 },
  buttonText: { color: Brand.red, fontSize: 16, fontWeight: '700' },
  link: { alignItems: 'center', paddingVertical: 16 },
  linkText: { color: '#fff', fontSize: 14, fontWeight: '600' },
});
