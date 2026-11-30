import { useFocusEffect } from 'expo-router';
import * as WebBrowser from 'expo-web-browser';
import { useCallback, useMemo, useState } from 'react';
import { FlatList, RefreshControl, ScrollView, StyleSheet, View } from 'react-native';

import { CollectionCardRow } from '@/components/collection/CollectionCardRow';
import { ListingSheet } from '@/components/collection/ListingSheet';
import { PackGrid } from '@/components/collection/PackGrid';
import { TrackedSetRow } from '@/components/collection/TrackedSetRow';
import { Chip } from '@/components/ui/Chip';
import { EmptyState } from '@/components/ui/EmptyState';
import { SegmentedControl } from '@/components/ui/SegmentedControl';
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
  const [view, setView] = useState<View_>('cards');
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

  const { cards, locations, loading, load, advance, toggleForSale, unlist, saveListing, listingCard, editListing, closeListing } = useCollection(filters);

  const [sets, setSets] = useState<TrackedSet[]>([]);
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
      } else {
        loadSecondary();
      }
    }, [load, loadSecondary, view]),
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
          renderItem={({ item }) => <CollectionCardRow card={item} onAdvance={advance} onToggleForSale={toggleForSale} onEditListing={editListing} />}
          ListEmptyComponent={!loading ? <EmptyState title="No cards here yet." message="Scan cards on the Scan tab to build your collection." /> : undefined}
        />
      )}
      <ListingSheet card={listingCard} onSave={saveListing} onUnlist={unlist} onClose={closeListing} />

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
  packChips: { paddingHorizontal: 0, paddingBottom: 0, paddingTop: 12 },
});
