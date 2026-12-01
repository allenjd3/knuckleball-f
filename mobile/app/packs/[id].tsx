import { Stack, router, useLocalSearchParams } from 'expo-router';
import { useEffect, useState } from 'react';
import { ActivityIndicator, Alert, Pressable, ScrollView, StyleSheet, View } from 'react-native';

import { Text } from '@/components/ui/Text';
import { Brand } from '@/constants/Colors';
import { Fonts } from '@/constants/Fonts';
import { api, ApiError } from '@/lib/api';
import type { Pack } from '@/lib/api/types';
import { capitalize } from '@/lib/format';
import { copyPackToProfile } from '@/lib/useCollection';

export default function PackDetailScreen() {
  const { id } = useLocalSearchParams<{ id: string }>();
  const [pack, setPack] = useState<Pack | null>(null);

  useEffect(() => {
    api.packs
      .show(Number(id))
      .then(setPack)
      .catch((error) => Alert.alert('Could not load pack', error instanceof ApiError ? error.message : undefined));
  }, [id]);

  if (!pack) {
    return <ActivityIndicator style={{ marginTop: 40 }} color={Brand.red} />;
  }

  async function copy() {
    if (!pack) return;
    const copied = await copyPackToProfile(pack);
    if (copied) router.replace({ pathname: '/packs/[id]', params: { id: String(copied.id) } });
  }

  return (
    <ScrollView style={styles.screen} contentContainerStyle={styles.content}>
      <Stack.Screen options={{ title: pack.title }} />
      <Text style={styles.title}>{pack.title}</Text>
      <Text style={styles.meta}>
        {capitalize(pack.visibility)}
        {pack.owner ? ` · by @${pack.owner.handle}` : ''}
      </Text>
      {pack.description ? <Text style={styles.description}>{pack.description}</Text> : null}

      {!pack.is_mine && pack.visibility !== 'private' && (
        <Pressable accessibilityRole="button" style={styles.button} onPress={copy}>
          <Text style={styles.buttonText}>Copy Pack to My Profile</Text>
        </Pressable>
      )}

      <Text style={styles.section}>Players</Text>
      {(pack.players ?? []).map((player) => (
        <View key={player.id} style={styles.row}>
          <Text style={styles.rowTitle}>{player.name}</Text>
          {player.note ? <Text style={styles.meta}>{player.note}</Text> : null}
        </View>
      ))}
      {(pack.players ?? []).length === 0 && <Text style={styles.meta}>No players yet.</Text>}

      {(pack.items ?? []).length > 0 && (
        <>
          <Text style={styles.section}>Card targets</Text>
          {(pack.items ?? []).map((item) => (
            <View key={item.id} style={styles.row}>
              <Text style={styles.rowTitle}>
                {item.player?.name ?? 'Any player'}
                {item.card_set ? ` · ${item.card_set.display_name}` : ''}
                {item.card_number ? ` #${item.card_number}` : ''}
              </Text>
              <Text style={styles.meta}>
                {item.notes ? `${item.notes} · ` : ''}added by @{item.added_by?.handle}
              </Text>
            </View>
          ))}
        </>
      )}
    </ScrollView>
  );
}

const styles = StyleSheet.create({
  screen: { flex: 1, backgroundColor: Brand.canvas },
  content: { padding: 16, paddingBottom: 40 },
  title: { fontSize: 24, fontFamily: Fonts.display, letterSpacing: 3, color: Brand.ink },
  meta: { fontSize: 12, color: Brand.muted, marginTop: 2 },
  description: { fontSize: 14, color: Brand.ink, marginTop: 10, lineHeight: 20 },
  button: { marginTop: 16, backgroundColor: Brand.red, borderRadius: 10, paddingVertical: 12, alignItems: 'center' },
  buttonText: { color: '#fff', fontWeight: '700' },
  section: { marginTop: 24, marginBottom: 6, fontSize: 13, fontFamily: Fonts.display, letterSpacing: 3, color: Brand.muted, textTransform: 'uppercase' },
  row: { backgroundColor: Brand.surface, borderRadius: 10, padding: 12, marginTop: 6, borderWidth: 1, borderColor: Brand.border },
  rowTitle: { fontWeight: '600', color: Brand.ink },
});
