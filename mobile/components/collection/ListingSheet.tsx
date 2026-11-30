import { useState } from 'react';
import { ActivityIndicator, KeyboardAvoidingView, Modal, Platform, Pressable, StyleSheet, View } from 'react-native';

import { Text, TextInput } from '@/components/ui/Text';
import { Brand } from '@/constants/Colors';
import { Fonts } from '@/constants/Fonts';
import type { UserCard } from '@/lib/api/types';

export interface ListingInput {
  asking_price: number | null;
  trade_sale_note: string | null;
}

/**
 * Bottom sheet for listing a card for sale or trade with a price and note.
 */
export function ListingSheet({
  card,
  onSave,
  onUnlist,
  onClose,
}: {
  card: UserCard | null;
  onSave: (card: UserCard, listing: ListingInput) => Promise<void>;
  onUnlist: (card: UserCard) => Promise<void>;
  onClose: () => void;
}) {
  return (
    <Modal visible={card !== null} transparent animationType="slide" onRequestClose={onClose}>
      {card && <ListingForm key={card.id} card={card} onSave={onSave} onUnlist={onUnlist} onClose={onClose} />}
    </Modal>
  );
}

function ListingForm({
  card,
  onSave,
  onUnlist,
  onClose,
}: {
  card: UserCard;
  onSave: (card: UserCard, listing: ListingInput) => Promise<void>;
  onUnlist: (card: UserCard) => Promise<void>;
  onClose: () => void;
}) {
  const [price, setPrice] = useState(card.asking_price != null ? card.asking_price.toFixed(2) : '');
  const [note, setNote] = useState(card.trade_sale_note ?? '');
  const [error, setError] = useState<string | null>(null);
  const [saving, setSaving] = useState(false);

  async function save() {
    const trimmed = price.trim().replace(/^\$/, '');
    const amount = trimmed === '' ? null : Number(trimmed);

    if (amount !== null && (!Number.isFinite(amount) || amount < 0 || amount > 999999.99)) {
      setError('Enter a price like 12.50, or leave it blank for trade only.');
      return;
    }

    setSaving(true);
    try {
      await onSave(card, { asking_price: amount, trade_sale_note: note.trim() || null });
      onClose();
    } finally {
      setSaving(false);
    }
  }

  async function unlist() {
    setSaving(true);
    try {
      await onUnlist(card);
      onClose();
    } finally {
      setSaving(false);
    }
  }

  return (
    <KeyboardAvoidingView behavior={Platform.OS === 'ios' ? 'padding' : undefined} style={styles.backdrop}>
      <Pressable style={StyleSheet.absoluteFill} onPress={onClose} accessibilityLabel="Close" />
      <View style={styles.sheet}>
        <Text style={styles.title}>{card.is_for_sale_or_trade ? 'Edit listing' : 'List for sale or trade'}</Text>
        <Text style={styles.subtitle} numberOfLines={1}>
          {card.player_name}
          {card.set_label ? ` · ${card.set_label}` : ''}
          {card.card_number ? ` #${card.card_number}` : ''}
        </Text>

        <Text style={styles.label}>Asking price</Text>
        <View style={styles.priceRow}>
          <Text style={styles.currency}>$</Text>
          <TextInput
            style={[styles.input, styles.priceInput]}
            value={price}
            onChangeText={(value) => {
              setPrice(value);
              setError(null);
            }}
            placeholder="Leave blank for trade only"
            keyboardType="decimal-pad"
            accessibilityLabel="Asking price in dollars"
          />
        </View>

        <Text style={styles.label}>Note</Text>
        <TextInput
          style={styles.input}
          value={note}
          onChangeText={setNote}
          placeholder="e.g. Open to Orioles trades"
          maxLength={255}
          accessibilityLabel="Listing note"
        />

        {error && <Text style={styles.error}>{error}</Text>}
        <Text style={styles.hint}>Pro members&apos; listings appear on the player&apos;s page under Available from Members.</Text>

        <Pressable accessibilityRole="button" style={styles.primary} onPress={save} disabled={saving}>
          {saving ? <ActivityIndicator color="#fff" /> : <Text style={styles.primaryText}>Save listing</Text>}
        </Pressable>
        {card.is_for_sale_or_trade ? (
          <Pressable accessibilityRole="button" style={styles.secondary} onPress={unlist} disabled={saving}>
            <Text style={styles.secondaryText}>Remove listing</Text>
          </Pressable>
        ) : (
          <Pressable accessibilityRole="button" style={styles.secondary} onPress={onClose} disabled={saving}>
            <Text style={styles.secondaryText}>Cancel</Text>
          </Pressable>
        )}
      </View>
    </KeyboardAvoidingView>
  );
}

const styles = StyleSheet.create({
  backdrop: { flex: 1, justifyContent: 'flex-end', backgroundColor: 'rgba(0,0,0,0.45)' },
  sheet: { backgroundColor: Brand.surface, borderTopLeftRadius: 20, borderTopRightRadius: 20, padding: 20, paddingBottom: 36 },
  title: { fontSize: 20, fontFamily: Fonts.display, letterSpacing: 2, color: Brand.ink },
  subtitle: { fontSize: 13, color: Brand.muted, marginTop: 4 },
  label: { fontSize: 12, fontWeight: '600', color: Brand.ink, marginTop: 16, marginBottom: 6 },
  priceRow: { flexDirection: 'row', alignItems: 'center', gap: 8 },
  currency: { fontSize: 18, fontWeight: '600', color: Brand.ink },
  input: { borderWidth: 1, borderColor: Brand.border, borderRadius: 10, paddingHorizontal: 12, paddingVertical: 11, fontSize: 16, color: Brand.ink },
  priceInput: { flex: 1 },
  error: { color: Brand.danger, fontSize: 13, marginTop: 10 },
  hint: { fontSize: 12, color: Brand.muted, marginTop: 12, lineHeight: 17 },
  primary: { backgroundColor: Brand.red, borderRadius: 10, paddingVertical: 14, alignItems: 'center', marginTop: 18 },
  primaryText: { color: '#fff', fontWeight: '700', fontSize: 16 },
  secondary: { paddingVertical: 12, alignItems: 'center', marginTop: 4 },
  secondaryText: { color: Brand.muted, fontWeight: '600', fontSize: 15 },
});
