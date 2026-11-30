import { Pressable, StyleSheet } from 'react-native';
import { Text } from '@/components/ui/Text';

import type { TtmStatus } from '@/lib/api/types';

export const STATUS_LABELS: Record<TtmStatus, string> = {
  unsigned: 'Unsigned',
  sent: 'In the Mail',
  signed: 'Autographed',
  rts: 'Return to Sender',
};

const STATUS_COLORS: Record<TtmStatus, { background: string; text: string }> = {
  unsigned: { background: '#F1F5F9', text: '#334155' },
  sent: { background: '#FEF3C7', text: '#92400E' },
  signed: { background: '#DCFCE7', text: '#166534' },
  rts: { background: '#FEE2E2', text: '#B91C1C' },
};

export function StatusPill({ status, onPress }: { status: TtmStatus; onPress?: () => void }) {
  const colors = STATUS_COLORS[status];

  return (
    <Pressable
      onPress={onPress}
      disabled={!onPress}
      accessibilityRole={onPress ? 'button' : 'text'}
      accessibilityHint={onPress ? 'Moves the card to the next TTM status' : undefined}
      style={[styles.pill, { backgroundColor: colors.background }]}>
      <Text style={[styles.text, { color: colors.text }]}>{STATUS_LABELS[status]}</Text>
    </Pressable>
  );
}

const styles = StyleSheet.create({
  pill: { paddingHorizontal: 8, paddingVertical: 3, borderRadius: 999 },
  text: { fontSize: 11, fontWeight: '700' },
});
