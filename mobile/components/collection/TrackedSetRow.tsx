import { Link } from 'expo-router';
import { Pressable, StyleSheet, View } from 'react-native';
import { Text } from '@/components/ui/Text';

import { SegmentedProgressBar } from '@/components/ui/SegmentedProgressBar';
import { Brand } from '@/constants/Colors';
import type { TrackedSet } from '@/lib/api/types';

export function TrackedSetRow({ set }: { set: TrackedSet }) {
  return (
    <Link href={{ pathname: '/sets/[id]', params: { id: String(set.id) } }} asChild>
      <Pressable accessibilityRole="link" style={styles.card}>
        <View style={styles.header}>
          <Text numberOfLines={1} style={styles.title}>
            {set.display_name}
          </Text>
          <Text style={styles.count}>
            {set.progress.signed}/{set.progress.total} · {set.progress.completion_percentage}%
          </Text>
        </View>
        <SegmentedProgressBar progress={set.progress} />
      </Pressable>
    </Link>
  );
}

const styles = StyleSheet.create({
  card: { backgroundColor: Brand.surface, borderRadius: 12, borderWidth: 1, borderColor: Brand.border, padding: 14, marginHorizontal: 12, marginTop: 10, gap: 8 },
  header: { flexDirection: 'row', justifyContent: 'space-between', gap: 8 },
  title: { flex: 1, fontWeight: '700', fontSize: 14, color: Brand.ink },
  count: { fontSize: 12, color: Brand.muted },
});
