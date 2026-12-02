import { useFocusEffect, useLocalSearchParams } from 'expo-router';
import * as WebBrowser from 'expo-web-browser';
import { useCallback, useMemo, useState } from 'react';
import { Alert, FlatList, Pressable, RefreshControl, ScrollView, StyleSheet, View } from 'react-native';

import { CollectionCardRow } from '@/components/collection/CollectionCardRow';
import { ListingSheet } from '@/components/collection/ListingSheet';
import { ReturnSheet } from '@/components/collection/ReturnSheet';
import { PackGrid } from '@/components/collection/PackGrid';
import { TrackedSetRow } from '@/components/collection/TrackedSetRow';
import { Chip } from '@/components/ui/Chip';
import { EmptyState } from '@/components/ui/EmptyState';
import { SegmentedControl } from '@/components/ui/SegmentedControl';
import { Text } from '@/components/ui/Text';
import { Brand } from '@/constants/Colors';
import { api } from '@/lib/api';
import { API_URL } from '@/lib/config';
import type { CollectionFilters, Pack, TrackedSet, TtmStatus } from '@/lib/api/types';
import { copyPackToProfile, useCollection } from '@/lib/useCollection';

type View_ = 'cards' | 'sets' | 'packs';
type CardFilter = 'all' | TtmStatus | 'for_sale';

const CARD_FILTERS: { value: CardFilter; label: string }[] = [
  { value: 'all', label: 'All' },
  { value: 'unsigned', label: 'Unsigned' },
  { value: 'sent', label: 'In the Mail' },
  { value: 'signed', label: 'Autographed' },
  { value: 'for_sale', label: 'For Sale/Trade' },
];

export default function CollectionScreen() {
  const params = useLocalSearchParams<{ view?: View_ }>();
  const [chosen, setChosen] = useState<{ view: View_; forParam?: string } | null>(null);
  const linkedView: View_ = params.view === 'sets' || params.view === 'packs' ? params.view : 'cards';
  const view: View_ = chosen && chosen.forParam === params.view ? chosen.view : linkedView;
  const setView = (value: View_) => setChosen({ view: value, forParam: params.view });
  const [cardFilter, setCardFilter] = useState<CardFilter>('all');
  const [location, setLocation] = useState<string | null>(null);

  const filters = useMemo<CollectionFilters>(
    () => ({
      ttm_status: cardFilter !== 'all' && cardFilter !== 'for_sale' ? cardFilter : undefined,
      is_for_sale_or_trade: cardFilter === 'for_sale' ? true : undefined,
      storage_location: location ?? undefined,
    }),
    [cardFilter, location],
  );

  const {
    cards,
    locations,
    loading,
    load,
    changeStatus,
    toggleForSale,
    unlist,
    saveListing,
    listingCard,
    editListing,
    closeListing,
    returningCard,
    saveReturn,
    closeReturn,
  } = useCollection(filters);

  const [sets, setSets] = useState<TrackedSet[]>([]);
  const [spareCount, setSpareCount] = useState(0);

  const loadDuplicates = useCallback(() => {
    api.collection
      .duplicates()
      .then((groups) => setSpareCount(groups.reduce((total, group) => total + group.spares.filter((card) => !card.is_for_sale_or_trade).length, 0)))
      .catch(() => undefined);
  }, []);

  async function listDuplicates() {
    const listed = await api.collection.listDuplicates();
    setSpareCount(0);
    Alert.alert('Listed for trade', `${listed} duplicate ${listed === 1 ? 'card is' : 'cards are'} now open to trades. Your best copy of each stays in your collection.`);
    load();
  }
  const [packScope, setPackScope] = useState<'mine' | 'browse'>('mine');
  const [packs, setPacks] = useState<Pack[]>([]);
  const [secondaryLoading, setSecondaryLoading] = useState(false);

  const loadSecondary = useCallback(async () => {
    setSecondaryLoading(true);
    try {
      if (view === 'sets') setSets(await api.sets.mine());
      if (view === 'packs') setPacks((await api.packs.list(packScope)).data);
    } finally {
      setSecondaryLoading(false);
    }
  }, [packScope, view]);

  useFocusEffect(
    useCallback(() => {
      if (view === 'cards') {
        load();
        loadDuplicates();
      } else {
        loadSecondary();
      }
    }, [load, loadDuplicates, loadSecondary, view]),
  );

  return (
    <View style={styles.screen}>
      <View style={styles.controls}>
        <SegmentedControl<View_>
          value={view}
          onChange={setView}
          options={[
            { value: 'cards', label: 'My Collection' },
            { value: 'sets', label: 'My Sets' },
            { value: 'packs', label: 'My Packs' },
          ]}
        />
      </View>

      {view === 'cards' && (
        <FlatList
          data={cards}
          keyExtractor={(card) => String(card.id)}
          refreshControl={<RefreshControl refreshing={loading} onRefresh={load} />}
          ListHeaderComponent={
            <View>
              {spareCount > 0 && (
                <View style={styles.duplicates}>
                  <View style={{ flex: 1 }}>
                    <Text style={styles.duplicatesTitle}>
                      You have {spareCount} duplicate {spareCount === 1 ? 'card' : 'cards'}
                    </Text>
                    <Text style={styles.duplicatesText}>List the extras for trade. We keep your best copy of each.</Text>
                  </View>
                  <Pressable accessibilityRole="button" style={styles.duplicatesButton} onPress={listDuplicates}>
                    <Text style={styles.duplicatesButtonText}>List extras</Text>
                  </Pressable>
                </View>
              )}
              <ScrollView horizontal showsHorizontalScrollIndicator={false} contentContainerStyle={styles.chips}>
                {CARD_FILTERS.map((filter) => (
                  <Chip key={filter.value} label={filter.label} active={cardFilter === filter.value} onPress={() => setCardFilter(filter.value)} />
                ))}
              </ScrollView>
              {locations.length > 0 && (
                <ScrollView horizontal showsHorizontalScrollIndicator={false} contentContainerStyle={styles.chips}>
                  <Chip label="Any location" active={location === null} onPress={() => setLocation(null)} />
                  {locations.map((name) => (
                    <Chip key={name} label={name} active={location === name} onPress={() => setLocation(name)} />
                  ))}
                </ScrollView>
              )}
            </View>
          }
          renderItem={({ item }) => <CollectionCardRow card={item} onChangeStatus={changeStatus} onToggleForSale={toggleForSale} onEditListing={editListing} />}
          ListEmptyComponent={!loading ? <EmptyState title="No cards here yet." message="Scan cards on the Scan tab to build your collection." /> : undefined}
        />
      )}
      <ListingSheet card={listingCard} onSave={saveListing} onUnlist={unlist} onClose={closeListing} />
      <ReturnSheet card={returningCard} onSaved={saveReturn} onClose={closeReturn} />

      {view === 'sets' && (
        <FlatList
          data={sets}
          keyExtractor={(set) => String(set.id)}
          refreshControl={<RefreshControl refreshing={secondaryLoading} onRefresh={loadSecondary} />}
          renderItem={({ item }) => <TrackedSetRow set={item} />}
          contentContainerStyle={{ paddingBottom: 24 }}
          ListEmptyComponent={
            !secondaryLoading ? <EmptyState title="No tracked sets yet." message="Scanning a card with Auto-Add to Set on starts tracking its set." /> : undefined
          }
        />
      )}

      {view === 'packs' && (
        <PackGrid
          packs={packs}
          loading={secondaryLoading}
          onRefresh={loadSecondary}
          onCopy={copyPackToProfile}
          header={
            <View style={[styles.chips, styles.packChips]}>
              <Chip label="My Packs" active={packScope === 'mine'} onPress={() => setPackScope('mine')} />
              <Chip label="Browse Community" active={packScope === 'browse'} onPress={() => setPackScope('browse')} />
            </View>
          }
          action={packScope === 'mine' ? { label: 'Manage', onPress: () => WebBrowser.openBrowserAsync(`${API_URL}/packs`) } : undefined}
          empty={<EmptyState title={packScope === 'mine' ? 'No packs yet.' : 'No community packs found.'} />}
        />
      )}
    </View>
  );
}

const styles = StyleSheet.create({
  screen: { flex: 1, backgroundColor: Brand.canvas },
  controls: { padding: 12, backgroundColor: Brand.surface, borderBottomWidth: StyleSheet.hairlineWidth, borderBottomColor: Brand.border },
  chips: { flexDirection: 'row', gap: 8, paddingHorizontal: 12, paddingVertical: 10 },
  duplicates: { flexDirection: 'row', alignItems: 'center', gap: 10, margin: 12, marginBottom: 0, padding: 12, borderRadius: 16, backgroundColor: Brand.surface, borderWidth: 1, borderColor: '#F3F4F6' },
  duplicatesTitle: { fontSize: 14, fontWeight: '700', color: Brand.ink },
  duplicatesText: { fontSize: 12, color: Brand.muted, marginTop: 2 },
  duplicatesButton: { backgroundColor: Brand.red, borderRadius: 8, paddingHorizontal: 12, paddingVertical: 8 },
  duplicatesButtonText: { color: '#fff', fontWeight: '700', fontSize: 13 },
  packChips: { paddingHorizontal: 0, paddingBottom: 0, paddingTop: 12 },
});
