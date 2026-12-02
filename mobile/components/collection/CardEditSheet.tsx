import { useState } from 'react';
import { ActivityIndicator, Alert, KeyboardAvoidingView, Modal, Platform, Pressable, ScrollView, StyleSheet, View } from 'react-native';
import { SafeAreaProvider, SafeAreaView } from 'react-native-safe-area-context';

import { Chip } from '@/components/ui/Chip';
import { Text, TextInput } from '@/components/ui/Text';
import { Brand } from '@/constants/Colors';
import { Fonts } from '@/constants/Fonts';
import { api } from '@/lib/api';
import type { UserCard, UserCardUpdate } from '@/lib/api/types';

export const SPORTS = ['baseball', 'basketball', 'football', 'hockey', 'soccer', 'wrestling', 'golf', 'tennis', 'racing', 'boxing', 'mma'];

export type Form = Record<'player_name' | 'year' | 'brand' | 'set_name' | 'card_number' | 'parallel' | 'storage_location' | 'estimated_raw_value' | 'last_sold_graded_value', string> & {
  sport: string | null;
};

export function formFor(card: UserCard): Form {
  return {
    player_name: card.player_name,
    year: card.card_set?.year ? String(card.card_set.year) : '',
    brand: card.card_set?.brand ?? '',
    set_name: card.card_set?.name ?? '',
    sport: card.card_set?.sport ?? null,
    card_number: card.card_number ?? '',
    parallel: card.parallel,
    storage_location: card.storage_location ?? '',
    estimated_raw_value: card.estimated_raw_value?.toFixed(2) ?? '',
    last_sold_graded_value: card.last_sold_graded_value?.toFixed(2) ?? '',
  };
}

const NUMERIC = new Set<keyof Form>(['year', 'estimated_raw_value', 'last_sold_graded_value']);

/** Only what the member changed, so untouched details are never re-matched. */
export function changesBetween(before: Form, after: Form): UserCardUpdate {
  const changes: Record<string, string | number | null> = {};
  for (const key of Object.keys(after) as (keyof Form)[]) {
    const value = after[key]?.trim() || null;
    if (value === (before[key]?.trim() || null)) continue;
    changes[key] = value !== null && NUMERIC.has(key) ? Number(value.replace(/^\$/, '')) : value;
  }
  return changes as UserCardUpdate;
}

export function CardEditSheet({
  card,
  visible,
  onSaved,
  onDeleted,
  onClose,
}: {
  card: UserCard;
  visible: boolean;
  onSaved: (card: UserCard) => void;
  onDeleted: () => void;
  onClose: () => void;
}) {
  return (
    <Modal visible={visible} animationType="slide" onRequestClose={onClose}>
      <SafeAreaProvider>
        <CardEditForm key={card.id} card={card} onSaved={onSaved} onDeleted={onDeleted} onClose={onClose} />
      </SafeAreaProvider>
    </Modal>
  );
}

function CardEditForm({
  card,
  onSaved,
  onDeleted,
  onClose,
}: {
  card: UserCard;
  onSaved: (card: UserCard) => void;
  onDeleted: () => void;
  onClose: () => void;
}) {
  const [initial] = useState(() => formFor(card));
  const [form, setForm] = useState(initial);
  const [error, setError] = useState<string | null>(null);
  const [busy, setBusy] = useState(false);

  const set = (key: keyof Form) => (value: string) => {
    setForm((current) => ({ ...current, [key]: value }));
    setError(null);
  };

  async function save() {
    const changes = changesBetween(initial, form);
    if (Object.keys(changes).length === 0) return onClose();
    if (Object.values(changes).some((value) => typeof value === 'number' && !Number.isFinite(value))) {
      return setError('Enter numbers only for the year and values.');
    }

    setBusy(true);
    try {
      onSaved(await api.collection.update(card.id, changes));
      onClose();
    } catch (reason) {
      setError(reason instanceof Error ? reason.message : 'Could not save. Please try again.');
    } finally {
      setBusy(false);
    }
  }

  async function remove() {
    setBusy(true);
    try {
      await api.collection.remove(card.id);
      onClose();
      onDeleted();
    } catch (reason) {
      setError(reason instanceof Error ? reason.message : 'Could not delete. Please try again.');
      setBusy(false);
    }
  }

  function confirmRemove() {
    Alert.alert('Delete this card?', 'It will be removed from your collection. This cannot be undone.', [
      { text: 'Cancel', style: 'cancel' },
      { text: 'Delete', style: 'destructive', onPress: remove },
    ]);
  }

  const field = (key: Exclude<keyof Form, 'sport'>, label: string, options: { placeholder?: string; keyboard?: 'number-pad' | 'decimal-pad' } = {}) => (
    <View style={styles.field}>
      <Text style={styles.label}>{label}</Text>
      <TextInput
        style={styles.input}
        value={form[key]}
        onChangeText={set(key)}
        placeholder={options.placeholder}
        keyboardType={options.keyboard ?? 'default'}
        accessibilityLabel={label}
      />
    </View>
  );

  return (
    <SafeAreaView style={styles.screen}>
      <View style={styles.header}>
        <Pressable accessibilityRole="button" onPress={onClose} disabled={busy} hitSlop={10}>
          <Text style={styles.cancel}>Cancel</Text>
        </Pressable>
        <Text style={styles.title}>Edit card</Text>
        <Pressable accessibilityRole="button" onPress={save} disabled={busy} hitSlop={10}>
          {busy ? <ActivityIndicator color={Brand.red} /> : <Text style={styles.save}>Save</Text>}
        </Pressable>
      </View>
      <KeyboardAvoidingView behavior={Platform.OS === 'ios' ? 'padding' : undefined} style={{ flex: 1 }}>
        <ScrollView contentContainerStyle={styles.content} keyboardShouldPersistTaps="handled">
          {error && <Text style={styles.error}>{error}</Text>}
          {field('player_name', 'Player')}
          <View style={styles.row}>
            {field('year', 'Year', { keyboard: 'number-pad', placeholder: '1995' })}
            {field('brand', 'Brand', { placeholder: 'Fleer' })}
          </View>
          {field('set_name', 'Set', { placeholder: 'Fleer' })}
          <Text style={styles.label}>Sport</Text>
          <View style={styles.chips}>
            {[...new Set([...SPORTS, ...(initial.sport ? [initial.sport] : [])])].map((sport) => (
              <Chip
                key={sport}
                label={sport === 'mma' ? 'MMA' : sport.charAt(0).toUpperCase() + sport.slice(1)}
                active={form.sport === sport}
                onPress={() => setForm((current) => ({ ...current, sport }))}
              />
            ))}
          </View>
          <View style={styles.row}>
            {field('card_number', 'Card number')}
            {field('parallel', 'Parallel', { placeholder: 'Base' })}
          </View>
          {field('storage_location', 'Storage location', { placeholder: 'Box 2, Row 1' })}
          <View style={styles.row}>
            {field('estimated_raw_value', 'Raw value ($)', { keyboard: 'decimal-pad' })}
            {field('last_sold_graded_value', 'Graded value ($)', { keyboard: 'decimal-pad' })}
          </View>
          <Text style={styles.hint}>Changing the player, set, number or parallel clears the old values unless you enter new ones.</Text>
          <Pressable accessibilityRole="button" style={styles.primary} onPress={save} disabled={busy}>
            {busy ? <ActivityIndicator color="#fff" /> : <Text style={styles.primaryText}>Save changes</Text>}
          </Pressable>
          <Pressable accessibilityRole="button" style={styles.delete} onPress={confirmRemove} disabled={busy}>
            <Text style={styles.deleteText}>Delete card</Text>
          </Pressable>
        </ScrollView>
      </KeyboardAvoidingView>
    </SafeAreaView>
  );
}

const styles = StyleSheet.create({
  screen: { flex: 1, backgroundColor: Brand.surface },
  header: { flexDirection: 'row', alignItems: 'center', justifyContent: 'space-between', paddingHorizontal: 16, paddingVertical: 12, borderBottomWidth: StyleSheet.hairlineWidth, borderBottomColor: Brand.border },
  title: { fontSize: 18, fontFamily: Fonts.display, letterSpacing: 2, color: Brand.ink },
  cancel: { fontSize: 15, color: Brand.muted },
  save: { fontSize: 15, fontWeight: '700', color: Brand.red },
  content: { padding: 16, paddingBottom: 48 },
  row: { flexDirection: 'row', gap: 12 },
  field: { flex: 1 },
  label: { fontSize: 12, fontWeight: '600', color: Brand.ink, marginTop: 14, marginBottom: 6 },
  input: { borderWidth: 1, borderColor: Brand.border, borderRadius: 10, paddingHorizontal: 12, paddingVertical: 11, fontSize: 16, color: Brand.ink },
  chips: { flexDirection: 'row', flexWrap: 'wrap', gap: 8 },
  hint: { fontSize: 12, color: Brand.muted, marginTop: 10, lineHeight: 17 },
  error: { color: Brand.danger, fontSize: 13 },
  primary: { marginTop: 20, backgroundColor: Brand.red, borderRadius: 10, paddingVertical: 14, alignItems: 'center' },
  primaryText: { color: '#fff', fontWeight: '700', fontSize: 16 },
  delete: { marginTop: 8, paddingVertical: 14, alignItems: 'center' },
  deleteText: { color: Brand.danger, fontWeight: '600' },
});
