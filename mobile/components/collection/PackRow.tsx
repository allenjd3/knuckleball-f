import { Link } from 'expo-router';
import { Pressable, StyleSheet, Text, View } from 'react-native';

import { Brand } from '@/constants/Colors';
import type { Pack } from '@/lib/api/types';
import { capitalize } from '@/lib/format';

export function PackRow({ pack, onCopy }: { pack: Pack; onCopy?: (pack: Pack) => void }) {
  const targets = (pack.players_count ?? 0) + (pack.items_count ?? 0);

  return (
    <View style={styles.row}>
      <Link href={{ pathname: '/packs/[id]', params: { id: String(pack.id) } }} asChild>
        <Pressable accessibilityRole="link" style={styles.body}>
          <Text numberOfLines={1} style={styles.title}>
            {pack.title}
          </Text>
          <Text numberOfLines={1} style={styles.meta}>
            {targets} targets · {capitalize(pack.visibility)}
            {pack.owner && !pack.is_mine ? ` · @${pack.owner.handle}` : ''}
          </Text>
        </Pressable>
      </Link>
      {onCopy && !pack.is_mine && (
        <Pressable accessibilityRole="button" onPress={() => onCopy(pack)} style={styles.copy}>
          <Text style={styles.copyText}>Copy</Text>
        </Pressable>
      )}
    </View>
  );
}

const styles = StyleSheet.create({
  row: { flexDirection: 'row', alignItems: 'center', paddingHorizontal: 14, paddingVertical: 12, backgroundColor: Brand.surface, borderBottomWidth: StyleSheet.hairlineWidth, borderBottomColor: Brand.border },
  body: { flex: 1, minWidth: 0 },
  title: { fontWeight: '700', fontSize: 15, color: Brand.ink },
  meta: { fontSize: 12, color: Brand.muted, marginTop: 2 },
  copy: { borderWidth: 1, borderColor: Brand.red, borderRadius: 999, paddingHorizontal: 12, paddingVertical: 5 },
  copyText: { color: Brand.red, fontWeight: '700', fontSize: 12 },
});
