import { router } from 'expo-router';
import { ActivityIndicator, Image, Pressable, StyleSheet, View } from 'react-native';

import { StatusPicker } from '@/components/collection/StatusPicker';
import { ConfidenceGauge } from '@/components/ui/ConfidenceGauge';
import { Text } from '@/components/ui/Text';
import { Brand } from '@/constants/Colors';
import type { TtmStatus } from '@/lib/api/types';
import { money } from '@/lib/format';
import type { ScanItem } from '@/lib/scanner/useScanQueue';

export function ScanFeedRow({
  item,
  onRetry,
  onChangeStatus,
}: {
  item: ScanItem;
  onRetry: (id: string) => void;
  onChangeStatus: (item: ScanItem, status: TtmStatus) => void;
}) {
  const result = item.result;
  const card = result?.card;

  return (
    <Pressable
      accessibilityRole="button"
      accessibilityLabel={card ? `View ${card.player_name}` : undefined}
      disabled={!card}
      onPress={() => card && router.push({ pathname: '/cards/[id]', params: { id: String(card.id) } })}
      style={styles.row}>
      <Image source={{ uri: item.localUri }} style={styles.thumb} accessibilityIgnoresInvertColors />
      <View style={styles.body}>
        {item.status === 'done' && card ? (
          <>
            <View style={styles.nameRow}>
              <Text numberOfLines={1} style={[styles.player, styles.flexShrink]}>
                {card.player_name}
              </Text>
              {result.other_copies > 0 && <Text style={styles.duplicate}>Duplicate · you have {result.other_copies + 1}</Text>}
            </View>
            <Text numberOfLines={1} style={styles.meta}>
              {card.set_label ?? 'No set match'}
              {card.card_number ? ` #${card.card_number}` : ''}
              {card.parallel !== 'Base' ? ` · ${card.parallel}` : ''}
            </Text>
            <Text numberOfLines={1} style={styles.meta}>
              Raw {money(card.estimated_raw_value)} · Graded {money(card.last_sold_graded_value)}
              {result.set_progress ? ` · Set ${result.set_progress.completion_percentage}%` : ''}
            </Text>
            {card.player?.pending_review && (
              <Text numberOfLines={1} style={styles.meta}>
                New to Knuckleball · added for review
              </Text>
            )}
          </>
        ) : item.status === 'error' ? (
          <>
            <Text style={[styles.player, { color: Brand.danger }]}>{item.upgradeRequired ? 'Free scans used up' : 'Scan failed'}</Text>
            <Text numberOfLines={2} style={styles.meta}>
              {item.error}
            </Text>
          </>
        ) : (
          <>
            <Text style={styles.player}>{item.status === 'uploading' ? 'Identifying card…' : 'Queued'}</Text>
            <Text style={styles.meta}>{item.storageLocation ?? 'No storage location'}</Text>
          </>
        )}
      </View>
      <View style={styles.trailing}>
        {card && <StatusPicker status={card.ttm_status} onChange={(status) => onChangeStatus(item, status)} />}
        {item.status === 'done' && <ConfidenceGauge score={result?.ttm_confidence?.score ?? null} compact onDark />}
        {item.status === 'uploading' && <ActivityIndicator color={Brand.red} />}
        {card && (
          <Pressable
            accessibilityRole="button"
            accessibilityLabel={`Edit ${card.player_name}`}
            onPress={() => router.push({ pathname: '/cards/[id]', params: { id: String(card.id), edit: '1' } })}
            style={styles.retry}>
            <Text style={styles.retryText}>Edit</Text>
          </Pressable>
        )}
        {item.status === 'error' && !item.upgradeRequired && (
          <Pressable accessibilityRole="button" onPress={() => onRetry(item.id)} style={styles.retry}>
            <Text style={styles.retryText}>Retry</Text>
          </Pressable>
        )}
      </View>
    </Pressable>
  );
}

const styles = StyleSheet.create({
  row: { flexDirection: 'row', alignItems: 'center', gap: 10, paddingVertical: 8, paddingHorizontal: 12, borderBottomWidth: StyleSheet.hairlineWidth, borderBottomColor: 'rgba(255,255,255,0.12)' },
  thumb: { width: 40, height: 56, borderRadius: 4, backgroundColor: '#1F2937' },
  body: { flex: 1, minWidth: 0 },
  player: { color: '#fff', fontWeight: '700', fontSize: 14 },
  nameRow: { flexDirection: 'row', alignItems: 'center', gap: 6 },
  flexShrink: { flexShrink: 1 },
  duplicate: { fontSize: 10, fontWeight: '600', color: '#fff', borderWidth: 1, borderColor: 'rgba(255,255,255,0.35)', paddingHorizontal: 6, paddingVertical: 1, borderRadius: 999, overflow: 'hidden' },
  meta: { color: 'rgba(255,255,255,0.7)', fontSize: 12, marginTop: 1 },
  trailing: { alignItems: 'flex-end', justifyContent: 'center', minWidth: 60, gap: 6 },
  retry: { paddingHorizontal: 10, paddingVertical: 4, borderRadius: 999, backgroundColor: 'rgba(255,255,255,0.15)' },
  retryText: { color: '#fff', fontSize: 12, fontWeight: '700' },
});
