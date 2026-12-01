import { Stack, router, useLocalSearchParams } from 'expo-router';
import * as WebBrowser from 'expo-web-browser';
import { useEffect, useState } from 'react';
import { ActivityIndicator, Alert, Image, Pressable, ScrollView, StyleSheet, View } from 'react-native';

import { CardEditSheet } from '@/components/collection/CardEditSheet';
import { ListingSheet, type ListingInput } from '@/components/collection/ListingSheet';
import { StatusPicker } from '@/components/collection/StatusPicker';
import { AddressRequest } from '@/components/requests/AddressRequest';
import { EmptyState } from '@/components/ui/EmptyState';
import { Text } from '@/components/ui/Text';
import { Brand } from '@/constants/Colors';
import { Fonts } from '@/constants/Fonts';
import { api, ApiError } from '@/lib/api';
import type { UserCard, UserCardUpdate } from '@/lib/api/types';
import { cardTitle, money, shortDate } from '@/lib/format';

export default function CardDetailScreen() {
  const { id, edit } = useLocalSearchParams<{ id: string; edit?: string }>();
  const [card, setCard] = useState<UserCard | null>(null);
  const [error, setError] = useState<string | null>(null);
  const [listing, setListing] = useState(false);
  const [editing, setEditing] = useState(edit === '1');

  useEffect(() => {
    api.collection
      .show(Number(id))
      .then(setCard)
      .catch((reason) => setError(reason instanceof Error ? reason.message : 'Please try again.'));
  }, [id]);

  if (error) {
    return <EmptyState title="Could not load this card." message={error} />;
  }

  if (!card) {
    return <ActivityIndicator style={{ marginTop: 40 }} color={Brand.red} />;
  }

  async function update(changes: UserCardUpdate) {
    if (!card) return;
    try {
      setCard(await api.collection.update(card.id, changes));
    } catch (reason) {
      Alert.alert('Update failed', reason instanceof ApiError ? reason.message : undefined);
    }
  }

  const saveListing = (_: UserCard, input: ListingInput) => update({ is_for_sale_or_trade: true, ...input });
  const unlist = () => update({ is_for_sale_or_trade: false, asking_price: null, trade_sale_note: null });

  const player = card.player;
  const details: [string, string | null][] = [
    ['Set', card.set_label],
    ['Sport', card.card_set?.sport_label ?? null],
    ['Card number', card.card_number ? `#${card.card_number}` : null],
    ['Parallel', card.parallel],
    ['Details', card.rarity_label],
    ['Storage location', card.storage_location],
    ['Sent', card.sent_at ? shortDate(card.sent_at) : null],
    ['Returned', card.returned_at ? shortDate(card.returned_at) : null],
    ['Added', shortDate(card.created_at)],
  ];

  return (
    <ScrollView style={styles.screen} contentContainerStyle={styles.content}>
      <Stack.Screen
        options={{
          title: card.player_name,
          headerRight: () => (
            <Pressable accessibilityRole="button" onPress={() => setEditing(true)} hitSlop={10}>
              <Text style={styles.linkText}>Edit</Text>
            </Pressable>
          ),
        }}
      />

      {card.front_image_url ? (
        <Image source={{ uri: card.front_image_url }} style={styles.image} resizeMode="contain" accessibilityLabel={`Front of ${card.player_name} card`} />
      ) : null}

      <Text style={styles.title}>{card.player_name}</Text>
      <Text style={styles.meta}>{cardTitle(card)}</Text>
      <View style={styles.status}>
        <StatusPicker status={card.ttm_status} onChange={(status) => update({ ttm_status: status })} />
      </View>

      <View style={styles.values}>
        <View style={styles.value}>
          <Text style={styles.valueLabel}>Raw value</Text>
          <Text style={styles.valueAmount}>{money(card.estimated_raw_value)}</Text>
        </View>
        <View style={styles.value}>
          <Text style={styles.valueLabel}>Graded value</Text>
          <Text style={styles.valueAmount}>{money(card.last_sold_graded_value)}</Text>
        </View>
      </View>

      <View style={styles.panel}>
        {details
          .filter(([, value]) => value)
          .map(([label, value]) => (
            <View key={label} style={styles.detail}>
              <Text style={styles.detailLabel}>{label}</Text>
              <Text style={styles.detailValue}>{value}</Text>
            </View>
          ))}
      </View>

      {player ? (
        <AddressRequest key={player.id} playerId={player.id} />
      ) : (
        <View style={[styles.panel, styles.missing]}>
          <Text style={styles.detailLabel}>{card.player_name} isn&apos;t on Knuckleball yet.</Text>
          <Pressable
            accessibilityRole="button"
            onPress={() => router.push({ pathname: '/requests/new', params: { name: card.player_name, sport: card.card_set?.sport ?? '' } })}>
            <Text style={styles.linkText}>Request this player</Text>
          </Pressable>
        </View>
      )}
      <Pressable accessibilityRole="button" style={[styles.button, styles.buttonOutline]} onPress={() => setEditing(true)}>
        <Text style={styles.linkText}>Edit card details</Text>
      </Pressable>
      <Pressable accessibilityRole="button" style={styles.button} onPress={() => setListing(true)}>
        <Text style={styles.buttonText}>{card.is_for_sale_or_trade ? 'Edit listing' : 'List for sale or trade'}</Text>
      </Pressable>
      {player ? (
        <Pressable accessibilityRole="link" style={styles.link} onPress={() => WebBrowser.openBrowserAsync(player.url)}>
          <Text style={styles.linkText}>View player page</Text>
        </Pressable>
      ) : null}

      <CardEditSheet card={card} visible={editing} onSaved={setCard} onDeleted={() => router.back()} onClose={() => setEditing(false)} />
      <ListingSheet card={listing ? card : null} onSave={saveListing} onUnlist={unlist} onClose={() => setListing(false)} />
    </ScrollView>
  );
}

const styles = StyleSheet.create({
  screen: { flex: 1, backgroundColor: Brand.canvas },
  content: { padding: 16, paddingBottom: 40 },
  image: { width: '100%', height: 340, borderRadius: 12, marginBottom: 16, backgroundColor: Brand.missing },
  title: { fontSize: 24, fontFamily: Fonts.display, letterSpacing: 2, color: Brand.ink },
  meta: { fontSize: 13, color: Brand.muted, marginTop: 2 },
  status: { marginTop: 10 },
  values: { flexDirection: 'row', gap: 10, marginTop: 16 },
  value: { flex: 1, backgroundColor: Brand.surface, borderRadius: 12, borderWidth: 1, borderColor: Brand.border, padding: 14 },
  valueLabel: { fontSize: 12, color: Brand.muted },
  valueAmount: { fontSize: 22, fontWeight: '700', color: Brand.ink, marginTop: 2 },
  panel: { marginTop: 12, backgroundColor: Brand.surface, borderRadius: 12, borderWidth: 1, borderColor: Brand.border, paddingHorizontal: 14, paddingVertical: 4 },
  missing: { paddingVertical: 14, gap: 8 },
  detail: { flexDirection: 'row', justifyContent: 'space-between', gap: 16, paddingVertical: 10 },
  detailLabel: { fontSize: 13, color: Brand.muted },
  detailValue: { flexShrink: 1, fontSize: 13, fontWeight: '600', color: Brand.ink, textAlign: 'right' },
  button: { marginTop: 16, backgroundColor: Brand.red, borderRadius: 10, paddingVertical: 14, alignItems: 'center' },
  buttonOutline: { backgroundColor: Brand.surface, borderWidth: 1, borderColor: Brand.border },
  buttonText: { color: '#fff', fontWeight: '700' },
  link: { paddingVertical: 14, alignItems: 'center' },
  linkText: { color: Brand.red, fontWeight: '600' },
});
