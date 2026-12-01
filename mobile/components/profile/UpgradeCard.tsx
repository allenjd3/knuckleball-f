import { SymbolView } from 'expo-symbols';
import { useEffect, useState } from 'react';
import { ActivityIndicator, Alert, Pressable, StyleSheet, View } from 'react-native';

import { Text } from '@/components/ui/Text';
import { Brand } from '@/constants/Colors';
import { Fonts } from '@/constants/Fonts';
import { PRO_PRICING } from '@/lib/config';
import { getProPackages, purchasePro, restorePro, type ProPackages } from '@/lib/purchases';

const PERKS = [
  'Unlimited card scans (free tier: 50 / month)',
  'Most Likely Returns — the TTM Confidence ranking',
  'Push alerts when players you collect start signing',
  'List cards For Sale / Trade on player pages',
];

export function UpgradeCard({ onUpgraded }: { onUpgraded: () => void }) {
  const [packages, setPackages] = useState<ProPackages | null>(null);
  const [busy, setBusy] = useState<string | null>(null);

  useEffect(() => {
    getProPackages()
      .then(setPackages)
      .catch(() => setPackages({ monthly: null, annual: null }));
  }, []);

  async function buy(kind: 'monthly' | 'annual') {
    const pkg = packages?.[kind];
    if (!pkg) {
      Alert.alert('Not available', 'In-app purchases are not configured for this build.');
      return;
    }
    setBusy(kind);
    try {
      if ((await purchasePro(pkg)) === 'purchased') {
        Alert.alert('Welcome to Knuckleball Pro!', 'Your Pro features are unlocking now.');
        onUpgraded();
      }
    } catch (error) {
      Alert.alert('Purchase failed', error instanceof Error ? error.message : undefined);
    } finally {
      setBusy(null);
    }
  }

  async function restore() {
    setBusy('restore');
    try {
      const restored = await restorePro();
      Alert.alert(restored ? 'Purchases restored' : 'No Pro purchase found');
      if (restored) onUpgraded();
    } finally {
      setBusy(null);
    }
  }

  return (
    <View style={styles.card}>
      <Text style={styles.badge}>KNUCKLEBALL PRO</Text>
      {PERKS.map((perk) => (
        <View key={perk} style={styles.perkRow}>
          <SymbolView name={{ ios: 'checkmark', android: 'check', web: 'check' }} tintColor="#fff" size={14} />
          <Text style={styles.perk}>{perk}</Text>
        </View>
      ))}
      {packages === null ? (
        <ActivityIndicator color="#fff" style={{ marginTop: 16 }} />
      ) : (
        <View style={styles.buttons}>
          <Pressable accessibilityRole="button" style={styles.button} onPress={() => buy('annual')} disabled={busy !== null}>
            <Text style={styles.buttonText}>{busy === 'annual' ? 'Processing…' : `${packages.annual?.product.priceString ?? '$39.99'}/yr · Best value`}</Text>
          </Pressable>
          <Pressable accessibilityRole="button" style={[styles.button, styles.buttonGhost]} onPress={() => buy('monthly')} disabled={busy !== null}>
            <Text style={[styles.buttonText, styles.buttonGhostText]}>
              {busy === 'monthly' ? 'Processing…' : `${packages.monthly?.product.priceString ?? PRO_PRICING.monthly.replace('/mo', '')}/mo`}
            </Text>
          </Pressable>
          <Pressable accessibilityRole="button" onPress={restore} disabled={busy !== null}>
            <Text style={styles.restore}>Restore purchases</Text>
          </Pressable>
        </View>
      )}
    </View>
  );
}

const styles = StyleSheet.create({
  card: { backgroundColor: Brand.red, borderRadius: 16, padding: 18, margin: 12 },
  badge: { color: '#fff', fontFamily: Fonts.display, letterSpacing: 3, fontSize: 15, marginBottom: 10 },
  perkRow: { flexDirection: 'row', alignItems: 'center', gap: 8, marginTop: 4 },
  perk: { flex: 1, color: 'rgba(255,255,255,0.92)', fontSize: 13 },
  buttons: { marginTop: 16, gap: 8 },
  button: { backgroundColor: '#fff', borderRadius: 999, paddingVertical: 12, alignItems: 'center' },
  buttonText: { color: Brand.red, fontWeight: '800' },
  buttonGhost: { backgroundColor: 'transparent', borderWidth: 1, borderColor: '#fff' },
  buttonGhostText: { color: '#fff' },
  restore: { color: 'rgba(255,255,255,0.8)', textAlign: 'center', marginTop: 4, fontSize: 12, textDecorationLine: 'underline' },
});
