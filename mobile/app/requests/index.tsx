import { router, useFocusEffect } from 'expo-router';
import * as WebBrowser from 'expo-web-browser';
import { useCallback, useState } from 'react';
import { Alert, FlatList, Pressable, RefreshControl, StyleSheet, View } from 'react-native';

import { EmptyState } from '@/components/ui/EmptyState';
import { Pill, type PillTone } from '@/components/ui/Pill';
import { Text } from '@/components/ui/Text';
import { Brand } from '@/constants/Colors';
import { api } from '@/lib/api';
import type { InformationRequest } from '@/lib/api/types';

const TONES: Record<InformationRequest['status'], PillTone> = { open: 'amber', fulfilled: 'green', declined: 'neutral' };

export default function MyRequestsScreen() {
  const [requests, setRequests] = useState<InformationRequest[]>([]);
  const [loading, setLoading] = useState(false);
  const [error, setError] = useState<string | null>(null);

  const load = useCallback(async () => {
    setLoading(true);
    try {
      setRequests((await api.requests.list()).data);
      setError(null);
    } catch (reason) {
      setError(reason instanceof Error ? reason.message : 'Please try again.');
    } finally {
      setLoading(false);
    }
  }, []);

  useFocusEffect(
    useCallback(() => {
      load();
    }, [load]),
  );

  async function withdraw(item: InformationRequest) {
    try {
      await api.requests.withdraw(item.id);
      setRequests((current) => current.filter((entry) => entry.id !== item.id));
    } catch (reason) {
      Alert.alert('Could not withdraw', reason instanceof Error ? reason.message : undefined);
    }
  }

  return (
    <FlatList
      style={styles.screen}
      contentContainerStyle={styles.content}
      data={requests}
      keyExtractor={(item) => String(item.id)}
      refreshControl={<RefreshControl refreshing={loading} onRefresh={load} />}
      ListHeaderComponent={
        <Pressable accessibilityRole="button" style={styles.button} onPress={() => router.push('/requests/new')}>
          <Text style={styles.buttonText}>Request a player</Text>
        </Pressable>
      }
      renderItem={({ item }) => {
        const url = item.player_url;
        return (
          <Pressable accessibilityRole={url ? 'link' : undefined} disabled={!url} onPress={() => url && WebBrowser.openBrowserAsync(url)} style={styles.row}>
            <View style={styles.body}>
              <Text style={styles.name}>{item.name}</Text>
              <Text style={styles.meta}>
                {item.type_label}
                {item.category ? ` · ${item.category}` : ''} · {item.supporters_count} {item.supporters_count === 1 ? 'member' : 'members'}
              </Text>
              {item.decline_reason ? <Text style={styles.meta}>{item.decline_reason}</Text> : null}
            </View>
            <View style={styles.side}>
              <Pill label={item.status_label} tone={TONES[item.status]} />
              {item.status === 'open' && (
                <Pressable accessibilityRole="button" accessibilityLabel={`Withdraw request for ${item.name}`} hitSlop={8} onPress={() => withdraw(item)}>
                  <Text style={styles.withdraw}>Withdraw</Text>
                </Pressable>
              )}
            </View>
          </Pressable>
        );
      }}
      ListEmptyComponent={
        loading ? undefined : error ? (
          <EmptyState title="Could not load your requests." message={error} />
        ) : (
          <EmptyState title="No requests yet." message="Ask for a missing player here, or for an address from a card in your collection." />
        )
      }
    />
  );
}

const styles = StyleSheet.create({
  screen: { flex: 1, backgroundColor: Brand.canvas },
  content: { padding: 16, paddingBottom: 40 },
  button: { backgroundColor: Brand.red, borderRadius: 10, paddingVertical: 14, alignItems: 'center', marginBottom: 12 },
  buttonText: { color: '#fff', fontWeight: '700' },
  row: { flexDirection: 'row', alignItems: 'center', gap: 12, backgroundColor: Brand.surface, borderRadius: 12, borderWidth: 1, borderColor: Brand.border, padding: 14, marginBottom: 8 },
  body: { flex: 1, minWidth: 0 },
  name: { fontSize: 15, fontWeight: '700', color: Brand.ink },
  meta: { fontSize: 12, color: Brand.muted, marginTop: 2 },
  side: { alignItems: 'flex-end', gap: 8 },
  withdraw: { fontSize: 12, fontWeight: '600', color: Brand.muted },
});
