import { useState } from 'react';
import { KeyboardAvoidingView, Modal, Platform, Pressable, StyleSheet, View } from 'react-native';

import { SegmentedControl } from '@/components/ui/SegmentedControl';
import { Text, TextInput } from '@/components/ui/Text';
import { Brand } from '@/constants/Colors';
import { Fonts } from '@/constants/Fonts';

export interface OfferInput {
  type: 'cash' | 'trade';
  amount: number | null;
  trade_note: string | null;
}

export function OfferSheet({ visible, askingPrice, onSubmit, onClose }: { visible: boolean; askingPrice: number | null; onSubmit: (offer: OfferInput) => Promise<boolean>; onClose: () => void }) {
  return (
    <Modal visible={visible} transparent animationType="slide" onRequestClose={onClose}>
      {visible && <OfferForm askingPrice={askingPrice} onSubmit={onSubmit} onClose={onClose} />}
    </Modal>
  );
}

function OfferForm({ askingPrice, onSubmit, onClose }: { askingPrice: number | null; onSubmit: (offer: OfferInput) => Promise<boolean>; onClose: () => void }) {
  const [type, setType] = useState<'cash' | 'trade'>(askingPrice != null ? 'cash' : 'trade');
  const [amount, setAmount] = useState(askingPrice != null ? askingPrice.toFixed(2) : '');
  const [note, setNote] = useState('');
  const [error, setError] = useState<string | null>(null);
  const [sending, setSending] = useState(false);

  async function submit() {
    const value = Number(amount.replace(/^\$/, ''));

    if (type === 'cash' && (!Number.isFinite(value) || value <= 0)) {
      setError('Enter the amount you want to offer.');
      return;
    }

    if (type === 'trade' && note.trim() === '') {
      setError('Describe what you would trade.');
      return;
    }

    setSending(true);
    const sent = await onSubmit({ type, amount: type === 'cash' ? value : null, trade_note: note.trim() || null });
    setSending(false);
    if (sent) onClose();
  }

  return (
    <KeyboardAvoidingView behavior={Platform.OS === 'ios' ? 'padding' : undefined} style={styles.backdrop}>
      <Pressable style={StyleSheet.absoluteFill} onPress={onClose} accessibilityLabel="Close" />
      <View style={styles.sheet}>
        <Text style={styles.title}>Make an offer</Text>
        <View style={styles.section}>
          <SegmentedControl<'cash' | 'trade'>
            value={type}
            onChange={(value) => {
              setType(value);
              setError(null);
            }}
            options={[
              { value: 'cash', label: 'Cash' },
              { value: 'trade', label: 'Trade' },
            ]}
          />
        </View>
        {type === 'cash' && (
          <>
            <Text style={styles.label}>Amount</Text>
            <View style={styles.priceRow}>
              <Text style={styles.currency}>$</Text>
              <TextInput style={[styles.input, { flex: 1 }]} value={amount} onChangeText={setAmount} keyboardType="decimal-pad" accessibilityLabel="Offer amount in dollars" />
            </View>
          </>
        )}
        <Text style={styles.label}>{type === 'trade' ? 'What would you trade?' : 'Note (optional)'}</Text>
        <TextInput
          style={styles.input}
          value={note}
          onChangeText={setNote}
          maxLength={500}
          placeholder={type === 'trade' ? 'e.g. 1990 Upper Deck Griffey #156' : 'e.g. Shipping in a toploader'}
          accessibilityLabel="Offer note"
        />
        {error && <Text style={styles.error}>{error}</Text>}
        <Pressable accessibilityRole="button" style={styles.primary} onPress={submit} disabled={sending}>
          <Text style={styles.primaryText}>{sending ? 'Sending…' : 'Send offer'}</Text>
        </Pressable>
        <Pressable accessibilityRole="button" style={styles.secondary} onPress={onClose}>
          <Text style={styles.secondaryText}>Cancel</Text>
        </Pressable>
      </View>
    </KeyboardAvoidingView>
  );
}

const styles = StyleSheet.create({
  backdrop: { flex: 1, justifyContent: 'flex-end', backgroundColor: 'rgba(0,0,0,0.45)' },
  sheet: { backgroundColor: Brand.surface, borderTopLeftRadius: 20, borderTopRightRadius: 20, padding: 20, paddingBottom: 36 },
  title: { fontSize: 20, fontFamily: Fonts.display, letterSpacing: 2, color: Brand.ink },
  section: { marginTop: 14 },
  label: { fontSize: 12, fontWeight: '600', color: Brand.ink, marginTop: 16, marginBottom: 6 },
  priceRow: { flexDirection: 'row', alignItems: 'center', gap: 8 },
  currency: { fontSize: 18, fontWeight: '600', color: Brand.ink },
  input: { borderWidth: 1, borderColor: Brand.border, borderRadius: 10, paddingHorizontal: 12, paddingVertical: 11, fontSize: 16, color: Brand.ink },
  error: { color: Brand.danger, fontSize: 13, marginTop: 10 },
  primary: { backgroundColor: Brand.red, borderRadius: 10, paddingVertical: 14, alignItems: 'center', marginTop: 18 },
  primaryText: { color: '#fff', fontWeight: '700', fontSize: 16 },
  secondary: { paddingVertical: 12, alignItems: 'center', marginTop: 4 },
  secondaryText: { color: Brand.muted, fontWeight: '600', fontSize: 15 },
});
