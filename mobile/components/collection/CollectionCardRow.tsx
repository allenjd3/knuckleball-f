import { router } from 'expo-router';
import { Image, Pressable, StyleSheet, View } from 'react-native';

import { StatusPicker } from '@/components/collection/StatusPicker';
import { Pill } from '@/components/ui/Pill';
import { StatusPill } from '@/components/ui/StatusPill';
import { ToggleButton } from '@/components/ui/ToggleButton';
import { Text } from '@/components/ui/Text';
import { Brand } from '@/constants/Colors';
import type { TtmStatus, UserCard } from '@/lib/api/types';
import { cardTitle, money } from '@/lib/format';

export function CollectionCardRow({
  card,
  onChangeStatus,
  onToggleForSale,
  onEditListing,
}: {
  card: UserCard;
  onChangeStatus?: (card: UserCard, status: TtmStatus) => void;
  onToggleForSale?: (card: UserCard, value: boolean) => void;
  onEditListing?: (card: UserCard) => void;
}) {
  const open = () => router.push({ pathname: '/cards/[id]', params: { id: String(card.id) } });

  return (
    <View style={styles.row}>
      <Pressable onPress={open} accessible={false}>
        {card.front_image_url ? (
          <Image source={{ uri: card.front_image_url }} style={styles.thumb} />
        ) : (
          <View style={[styles.thumb, styles.thumbPlaceholder]} />
        )}
      </Pressable>
      <View style={styles.body}>
        <Pressable accessibilityRole="button" accessibilityLabel={`View ${card.player_name}`} onPress={open}>
          <Text numberOfLines={1} style={styles.name}>
            {card.player_name}
          </Text>
          <Text numberOfLines={1} style={styles.meta}>
            {cardTitle(card)}
          </Text>
          <Text numberOfLines={1} style={styles.meta}>
            {card.storage_location ? `${card.storage_location} · ` : ''}Raw {money(card.estimated_raw_value)}
          </Text>
        </Pressable>
        {card.is_for_sale_or_trade && (
          <Pressable
            accessibilityRole="button"
            accessibilityLabel="Edit sale or trade listing"
            disabled={!onEditListing}
            onPress={() => onEditListing?.(card)}
            style={styles.listing}>
            <Pill label={card.asking_price != null ? money(card.asking_price) : 'For Trade'} />
            {card.trade_sale_note ? (
              <Text style={styles.listingNote} numberOfLines={1}>
                {card.trade_sale_note}
              </Text>
            ) : null}
          </Pressable>
        )}
      </View>
      <View style={styles.actions}>
        {onChangeStatus ? (
          <StatusPicker status={card.ttm_status} onChange={(status) => onChangeStatus(card, status)} />
        ) : (
          <StatusPill status={card.ttm_status} />
        )}
        {onToggleForSale && (
          <ToggleButton
            label={card.is_for_sale_or_trade ? 'Listed' : 'Sale/Trade'}
            value={card.is_for_sale_or_trade}
            onChange={(value) => onToggleForSale(card, value)}
            accessibilityLabel={`For sale or trade: ${card.player_name}`}
          />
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
  listing: { flexDirection: 'row', alignItems: 'center', gap: 6, marginTop: 4, alignSelf: 'flex-start', maxWidth: '100%' },
  listingNote: { flexShrink: 1, fontSize: 11, color: Brand.muted },

});
