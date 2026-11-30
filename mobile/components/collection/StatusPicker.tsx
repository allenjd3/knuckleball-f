import { useState } from 'react';
import { Modal, Pressable, StyleSheet, View } from 'react-native';

import { STATUS_LABELS, StatusPill } from '@/components/ui/StatusPill';
import { Text } from '@/components/ui/Text';
import { Brand } from '@/constants/Colors';
import { Fonts } from '@/constants/Fonts';
import type { TtmStatus } from '@/lib/api/types';

const OPTIONS: { value: TtmStatus; hint: string }[] = [
  { value: 'unsigned', hint: 'No autograph yet' },
  { value: 'sent', hint: 'Mailed out, waiting on a return' },
  { value: 'signed', hint: 'Signed, however you got it' },
  { value: 'rts', hint: 'Came back unsigned' },
];

/** A status pill that opens a sheet to pick any status directly. */
export function StatusPicker({ status, onChange }: { status: TtmStatus; onChange: (status: TtmStatus) => void }) {
  const [open, setOpen] = useState(false);

  return (
    <>
      <StatusPill status={status} onPress={() => setOpen(true)} />
      <Modal visible={open} transparent animationType="slide" onRequestClose={() => setOpen(false)}>
        <View style={styles.backdrop}>
          <Pressable style={StyleSheet.absoluteFill} onPress={() => setOpen(false)} accessibilityLabel="Close" />
          <View style={styles.sheet}>
            <Text style={styles.title}>Card status</Text>
            {OPTIONS.map(({ value, hint }) => (
              <Pressable
                key={value}
                accessibilityRole="radio"
                accessibilityState={{ checked: value === status }}
                style={[styles.option, value === status && styles.optionActive]}
                onPress={() => {
                  setOpen(false);
                  if (value !== status) onChange(value);
                }}>
                <Text style={[styles.label, value === status && styles.labelActive]}>{STATUS_LABELS[value]}</Text>
                <Text style={styles.hint}>{hint}</Text>
              </Pressable>
            ))}
          </View>
        </View>
      </Modal>
    </>
  );
}

const styles = StyleSheet.create({
  backdrop: { flex: 1, justifyContent: 'flex-end', backgroundColor: 'rgba(0,0,0,0.45)' },
  sheet: { backgroundColor: Brand.surface, borderTopLeftRadius: 20, borderTopRightRadius: 20, padding: 20, paddingBottom: 36, gap: 8 },
  title: { fontSize: 20, fontFamily: Fonts.display, letterSpacing: 2, color: Brand.ink, marginBottom: 4 },
  option: { borderWidth: 1, borderColor: Brand.border, borderRadius: 10, paddingHorizontal: 14, paddingVertical: 12 },
  optionActive: { borderColor: Brand.red, backgroundColor: '#FEF2F2' },
  label: { fontSize: 15, fontWeight: '600', color: Brand.ink },
  labelActive: { color: Brand.red },
  hint: { fontSize: 12, color: Brand.muted, marginTop: 2 },
});
