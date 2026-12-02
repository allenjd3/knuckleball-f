import { Stack, router, useLocalSearchParams } from 'expo-router';
import { useCallback, useEffect, useState } from 'react';
import { ActivityIndicator, Alert, Pressable, ScrollView, StyleSheet, View } from 'react-native';

import { SegmentedProgressBar } from '@/components/ui/SegmentedProgressBar';
import { Text } from '@/components/ui/Text';
import { Brand } from '@/constants/Colors';
import { Fonts } from '@/constants/Fonts';
import { api, ApiError } from '@/lib/api';
import type { SetDetail, SlotStatus } from '@/lib/api/types';

const SLOT_COLORS: Record<SlotStatus, { background: string; text: string }> = {
  signed: { background: Brand.signed, text: '#fff' },
  in_transit: { background: Brand.inTransit, text: '#451A03' },
  owned: { background: Brand.owned, text: '#fff' },
  missing: { background: Brand.missing, text: '#9CA3AF' },
};

export default function SetDetailScreen() {
  const { id } = useLocalSearchParams<{ id: string }>();
  const [set, setSet] = useState<SetDetail | null>(null);
  const [selected, setSelected] = useState<string | null>(null);
  const [version, setVersion] = useState(0);
  const load = useCallback(() => setVersion((current) => current + 1), []);

  useEffect(() => {
    let active = true;
    api.sets
      .show(Number(id))
      .then((detail) => {
        if (active) setSet(detail);
      })
      .catch((error) => Alert.alert('Could not load set', error instanceof ApiError ? error.message : undefined));

    return () => {
      active = false;
    };
  }, [id, version]);

  if (!set) {
    return <ActivityIndicator style={{ marginTop: 40 }} color={Brand.red} />;
  }

  const slots = set.progress.slots ?? [];
  const selectedSlot = slots.find((slot) => `${slot.checklist_item_id}` === selected);

  async function toggleTracking() {
    if (!set) return;
    if (set.tracking) {
      await api.sets.untrack(set.id);
    } else {
      await api.sets.track(set.id);
    }
    load();
  }

  async function duplicate() {
    if (!set) return;
    try {
      const copy = await api.sets.duplicate(set.id);
      router.replace({ pathname: '/sets/[id]', params: { id: String(copy.id) } });
    } catch (error) {
      Alert.alert('Could not duplicate set', error instanceof ApiError ? error.message : undefined);
    }
  }

  return (
    <ScrollView style={styles.screen} contentContainerStyle={styles.content}>
      <Stack.Screen options={{ title: set.display_name }} />
      <Text style={styles.title}>{set.display_name}</Text>
      <Text style={styles.subtitle}>
        {set.progress.total} cards · {set.progress.completion_percentage}% complete
        {set.trackers_count ? ` · ${set.trackers_count} collectors tracking` : ''}
      </Text>

      <View style={styles.section}>
        <SegmentedProgressBar progress={set.progress} showLegend />
      </View>

      <View style={styles.actions}>
        <Pressable accessibilityRole="button" style={[styles.button, set.tracking ? styles.buttonSecondary : null]} onPress={toggleTracking}>
          <Text style={[styles.buttonText, set.tracking ? styles.buttonTextSecondary : null]}>{set.tracking ? 'Tracking' : 'Track Set'}</Text>
        </Pressable>
        <Pressable accessibilityRole="button" style={[styles.button, styles.buttonSecondary]} onPress={duplicate}>
          <Text style={[styles.buttonText, styles.buttonTextSecondary]}>Duplicate Blank</Text>
        </Pressable>
      </View>

      {selectedSlot && (
        <View style={styles.slotDetail}>
          <Text style={styles.slotDetailTitle}>
            #{selectedSlot.card_number} {selectedSlot.player_name}
          </Text>
          <Text style={styles.subtitle}>
            {selectedSlot.parallel} · {selectedSlot.status.replace('_', ' ')}
          </Text>
        </View>
      )}

      {slots.length === 0 ? (
        <Text style={styles.subtitle}>No checklist yet — scanned cards will start filling it in.</Text>
      ) : (
        <View style={styles.grid}>
          {slots.map((slot) => {
            const colors = SLOT_COLORS[slot.status];
            return (
              <Pressable
                key={slot.checklist_item_id}
                accessibilityLabel={`Card ${slot.card_number}, ${slot.player_name}, ${slot.status.replace('_', ' ')}`}
                onPress={() => setSelected(String(slot.checklist_item_id))}
                style={[styles.slot, { backgroundColor: colors.background }]}>
                <Text numberOfLines={1} style={[styles.slotText, { color: colors.text }]}>
                  {slot.card_number}
                </Text>
              </Pressable>
            );
          })}
        </View>
      )}
    </ScrollView>
  );
}

const styles = StyleSheet.create({
  screen: { flex: 1, backgroundColor: Brand.canvas },
  content: { padding: 16, paddingBottom: 40 },
  title: { fontSize: 24, fontFamily: Fonts.display, letterSpacing: 3, color: Brand.ink },
  subtitle: { fontSize: 13, color: Brand.muted, marginTop: 4 },
  section: { marginTop: 16 },
  actions: { flexDirection: 'row', gap: 10, marginTop: 16 },
  button: { flex: 1, backgroundColor: Brand.red, borderRadius: 10, paddingVertical: 11, alignItems: 'center', borderWidth: 1, borderColor: Brand.red },
  buttonSecondary: { backgroundColor: Brand.surface, borderColor: Brand.border },
  buttonText: { color: '#fff', fontWeight: '700' },
  buttonTextSecondary: { color: Brand.ink },
  slotDetail: { marginTop: 16, padding: 12, borderRadius: 10, backgroundColor: Brand.surface, borderWidth: 1, borderColor: Brand.border },
  slotDetailTitle: { fontWeight: '700', color: Brand.ink },
  grid: { flexDirection: 'row', flexWrap: 'wrap', gap: 4, marginTop: 16 },
  slot: { width: 44, height: 44, borderRadius: 6, alignItems: 'center', justifyContent: 'center' },
  slotText: { fontSize: 11, fontWeight: '700' },
});
