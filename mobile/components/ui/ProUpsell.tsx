import { router } from 'expo-router';
import { Pressable, StyleSheet, View } from 'react-native';
import { Text } from '@/components/ui/Text';

import { Brand } from '@/constants/Colors';
import { Fonts } from '@/constants/Fonts';
import { PRO_PRICING } from '@/lib/config';

export function ProUpsell({ title, message }: { title: string; message: string }) {
  return (
    <View style={styles.card}>
      <Text style={styles.badge}>PRO</Text>
      <Text style={styles.title}>{title}</Text>
      <Text style={styles.message}>{message}</Text>
      <Pressable accessibilityRole="button" style={styles.button} onPress={() => router.push('/profile?upgrade=1')}>
        <Text style={styles.buttonText}>
          Upgrade · {PRO_PRICING.monthly} or {PRO_PRICING.yearly}
        </Text>
      </Pressable>
    </View>
  );
}

const styles = StyleSheet.create({
  card: { margin: 16, padding: 20, borderRadius: 16, backgroundColor: Brand.red },
  badge: { alignSelf: 'flex-start', color: Brand.red, backgroundColor: '#fff', fontWeight: '900', fontSize: 10, letterSpacing: 1, paddingHorizontal: 8, paddingVertical: 2, borderRadius: 999, overflow: 'hidden' },
  title: { color: '#fff', fontSize: 22, fontFamily: Fonts.display, letterSpacing: 2, marginTop: 10 },
  message: { color: 'rgba(255,255,255,0.85)', fontSize: 14, marginTop: 6, lineHeight: 20 },
  button: { marginTop: 16, backgroundColor: '#fff', borderRadius: 999, paddingVertical: 12, alignItems: 'center' },
  buttonText: { color: Brand.red, fontWeight: '800', fontSize: 14 },
});
