import { Image, StyleSheet, Switch, View } from 'react-native';

import { StatusPill } from '@/components/ui/StatusPill';
import { Text } from '@/components/ui/Text';
import { Brand } from '@/constants/Colors';
import type { TtmStatus, UserCard } from '@/lib/api/types';
import { cardTitle, money } from '@/lib/format';

const NEXT_STATUS: Record<TtmStatus, TtmStatus> = {
  unsigned: 'sent',
  sent: 'signed',
  signed: 'signed',
  rts: 'sent',
};

export function nextStatus(status: TtmStatus): TtmStatus {
  return NEXT_STATUS[status];
}

export function CollectionCardRow({
  card,
  onAdvance,
  onToggleForSale,
}: {
  card: UserCard;
  onAdvance?: (card: UserCard) => void;
  onToggleForSale?: (card: UserCard, value: boolean) => void;
}) {
  return (
    <View style={styles.row}>
      {card.front_image_url ? (
        <Image source={{ uri: card.front_image_url }} style={styles.thumb} />
      ) : (
        <View style={[styles.thumb, styles.thumbPlaceholder]} />
      )}
      <View style={styles.body}>
        <Text numberOfLines={1} style={styles.name}>
          {card.player_name}
        </Text>
        <Text numberOfLines={1} style={styles.meta}>
          {cardTitle(card)}
        </Text>
        <Text numberOfLines={1} style={styles.meta}>
          {card.storage_location ? `📦 ${card.storage_location} · ` : ''}Raw {money(card.estimated_raw_value)}
          {card.is_for_sale_or_trade && card.asking_price != null ? ` · Asking ${money(card.asking_price)}` : ''}
        </Text>
      </View>
      <View style={styles.actions}>
        <StatusPill status={card.ttm_status} onPress={onAdvance && card.ttm_status !== 'signed' ? () => onAdvance(card) : undefined} />
        {onToggleForSale && (
          <View style={styles.saleToggle}>
            <Text style={styles.saleLabel}>Sale/Trade</Text>
            <Switch
              value={card.is_for_sale_or_trade}
              onValueChange={(value) => onToggleForSale(card, value)}
              trackColor={{ true: Brand.red, false: '#D1D5DB' }}
              style={styles.switch}
              accessibilityLabel={`For sale or trade: ${card.player_name}`}
            />
          </View>
        )}
      </View>
    </View>
  );
}

const styles = StyleSheet.create({
  row: { flexDirection: 'row', alignItems: 'center', gap: 10, paddingHorizontal: 14, paddingVertical: 10, backgroundColor: Brand.surface, borderBottomWidth: StyleSheet.hairlineWidth, borderBottomColor: Brand.border },
  thumb: { width: 44, height: 60, borderRadius: 4, backgroundColor: '#F3F4F6' },
  thumbPlaceholder: { borderWidth: 1, borderColor: Brand.border },
  body: { flex: 1, minWidth: 0 },
  name: { fontWeight: '700', fontSize: 14, color: Brand.ink },
  meta: { fontSize: 12, color: Brand.muted, marginTop: 1 },
  actions: { alignItems: 'flex-end', gap: 4 },
  saleToggle: { flexDirection: 'row', alignItems: 'center', gap: 4 },
  saleLabel: { fontSize: 10, color: Brand.muted },
  switch: { transform: [{ scale: 0.75 }] },
});
