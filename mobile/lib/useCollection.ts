import { useCallback, useState } from 'react';
import { Alert } from 'react-native';

import { api, ApiError } from '@/lib/api';
import type { CollectionFilters, Pack, TtmStatus, UserCard } from '@/lib/api/types';

/** Collection list state with optimistic status / for-sale updates. */
export function useCollection(filters: CollectionFilters) {
  const [cards, setCards] = useState<UserCard[]>([]);
  const [locations, setLocations] = useState<string[]>([]);
  const [loading, setLoading] = useState(false);

  const load = useCallback(async () => {
    setLoading(true);
    try {
      const page = await api.collection.list(filters);
      setCards(page.data);
      setLocations(page.meta.storage_locations);
    } catch (error) {
      Alert.alert('Could not load your collection', error instanceof ApiError ? error.message : undefined);
    } finally {
      setLoading(false);
    }
  }, [filters]);

  const patch = useCallback(async (card: UserCard, changes: Partial<UserCard>) => {
    setCards((current) => current.map((item) => (item.id === card.id ? { ...item, ...changes } : item)));
    try {
      const updated = await api.collection.update(card.id, changes);
      setCards((current) => current.map((item) => (item.id === card.id ? updated : item)));
    } catch (error) {
      setCards((current) => current.map((item) => (item.id === card.id ? card : item)));
      Alert.alert('Update failed', error instanceof ApiError ? error.message : undefined);
    }
  }, []);

  const [listingCard, setListingCard] = useState<UserCard | null>(null);

  const [returningCard, setReturningCard] = useState<UserCard | null>(null);

  /** Marking a card Signed opens the return sheet for a photo and card info first. */
  const changeStatus = useCallback(
    (card: UserCard, status: TtmStatus) => {
      if (status === 'signed' && card.ttm_status !== 'signed') {
        setReturningCard(card);
      } else {
        patch(card, { ttm_status: status });
      }
    },
    [patch],
  );

  const saveReturn = useCallback((updated: UserCard) => {
    setCards((current) => current.map((item) => (item.id === updated.id ? updated : item)));
  }, []);

  const unlist = useCallback(
    (card: UserCard) => patch(card, { is_for_sale_or_trade: false, asking_price: null, trade_sale_note: null }),
    [patch],
  );

  /** Switching a card on opens the listing sheet; switching it off unlists it. */
  const toggleForSale = useCallback(
    (card: UserCard, value: boolean) => {
      if (value) {
        setListingCard(card);
      } else {
        unlist(card);
      }
    },
    [unlist],
  );

  const saveListing = useCallback(
    (card: UserCard, listing: { asking_price: number | null; trade_sale_note: string | null }) =>
      patch(card, { is_for_sale_or_trade: true, ...listing }),
    [patch],
  );

  return {
    cards,
    locations,
    loading,
    load,
    changeStatus,
    toggleForSale,
    unlist,
    saveListing,
    listingCard,
    editListing: setListingCard,
    closeListing: () => setListingCard(null),
    returningCard,
    saveReturn,
    closeReturn: () => setReturningCard(null),
  };
}

export async function copyPackToProfile(pack: Pack): Promise<Pack | null> {
  try {
    const copy = await api.packs.copy(pack.id);
    Alert.alert('Pack copied', `“${copy.title}” is now on your profile.`);
    return copy;
  } catch (error) {
    Alert.alert('Could not copy pack', error instanceof ApiError ? error.message : undefined);
    return null;
  }
}
