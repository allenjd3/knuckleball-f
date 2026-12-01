import { useEffect, useState } from 'react';
import { ActivityIndicator, Alert, Pressable, StyleSheet, View } from 'react-native';

import { Text } from '@/components/ui/Text';
import { Brand } from '@/constants/Colors';
import { api } from '@/lib/api';
import type { AddressRequestState } from '@/lib/api/types';

/** Ask editors for a player's mailing address, or add your voice to an open request. */
export function AddressRequest({ playerId }: { playerId: number }) {
  const [state, setState] = useState<AddressRequestState | null>(null);
  const [busy, setBusy] = useState(false);

  useEffect(() => {
    let active = true;
    api.requests
      .addressState(playerId)
      .then((loaded) => {
        if (active) setState(loaded);
      })
      .catch(() => undefined);
    return () => {
      active = false;
    };
  }, [playerId]);

  if (!state?.can_request) return null;

  async function toggle() {
    if (!state) return;
    setBusy(true);
    try {
      if (state.requested_by_me && state.request_id) {
        await api.requests.withdraw(state.request_id);
        setState(await api.requests.addressState(playerId));
      } else {
        setState(await api.requests.address(playerId));
      }
    } catch (error) {
      Alert.alert('Could not update your request', error instanceof Error ? error.message : undefined);
    } finally {
      setBusy(false);
    }
  }

  const wanted = state.has_address ? 'an updated address' : 'an address';
  const label = state.requested_by_me
    ? 'Requested · Withdraw'
    : state.supporters_count > 0
      ? 'I want this too'
      : state.has_address
        ? 'Request an updated address'
        : 'Request an address';

  return (
    <View style={styles.container}>
      <Text style={styles.title}>{state.has_address ? 'Mailing address listed on Knuckleball' : 'No mailing address yet'}</Text>
      {state.supporters_count > 0 && (
        <Text style={styles.count}>
          {state.supporters_count} {state.supporters_count === 1 ? 'member wants' : 'members want'} {wanted}
        </Text>
      )}
      <Pressable accessibilityRole="button" style={styles.button} onPress={toggle} disabled={busy}>
        {busy ? <ActivityIndicator color={Brand.red} /> : <Text style={styles.buttonText}>{label}</Text>}
      </Pressable>
    </View>
  );
}

const styles = StyleSheet.create({
  container: { marginTop: 12, padding: 14, backgroundColor: Brand.surface, borderRadius: 12, borderWidth: 1, borderColor: Brand.border },
  title: { fontSize: 14, fontWeight: '600', color: Brand.ink },
  count: { fontSize: 12, color: Brand.muted, marginTop: 2 },
  button: { marginTop: 10, borderWidth: 1, borderColor: Brand.border, borderRadius: 10, paddingVertical: 11, alignItems: 'center' },
  buttonText: { color: Brand.red, fontWeight: '700' },
});
