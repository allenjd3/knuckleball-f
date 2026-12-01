import { useState } from 'react';
import { Alert, Pressable, StyleSheet, View } from 'react-native';

import { Text } from '@/components/ui/Text';
import { Brand } from '@/constants/Colors';
import { api } from '@/lib/api';

export function VerifyEmailCard({ email, onCheck }: { email: string; onCheck: () => Promise<unknown> }) {
  const [busy, setBusy] = useState(false);

  async function run(action: () => Promise<unknown>, done?: string) {
    if (busy) return;
    setBusy(true);
    try {
      await action();
      if (done) Alert.alert('Email sent', done);
    } catch (error) {
      Alert.alert('Something went wrong', error instanceof Error ? error.message : undefined);
    } finally {
      setBusy(false);
    }
  }

  return (
    <View style={styles.card}>
      <Text style={styles.title}>Confirm your email</Text>
      <Text style={styles.body}>{`Tap the link we sent to ${email} to see addresses, scan, post and message.`}</Text>
      <View style={styles.actions}>
        <Pressable accessibilityRole="button" disabled={busy} hitSlop={8} onPress={() => run(onCheck)}>
          <Text style={styles.link}>{"I've confirmed"}</Text>
        </Pressable>
        <Pressable accessibilityRole="button" disabled={busy} hitSlop={8} onPress={() => run(api.auth.resendVerification, `We sent a new link to ${email}.`)}>
          <Text style={styles.link}>Send again</Text>
        </Pressable>
      </View>
    </View>
  );
}

const styles = StyleSheet.create({
  card: { margin: 14, padding: 16, gap: 6, borderRadius: 14, backgroundColor: '#FFFBEB', borderWidth: 1, borderColor: '#FDE68A' },
  title: { fontSize: 16, fontWeight: '700', color: Brand.ink },
  body: { fontSize: 14, lineHeight: 20, color: Brand.ink },
  actions: { flexDirection: 'row', gap: 22, marginTop: 4 },
  link: { fontSize: 14, fontWeight: '700', color: Brand.redDark },
});
