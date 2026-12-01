import { StyleSheet, View, type ViewStyle } from 'react-native';

import { Text } from '@/components/ui/Text';

/**
 * Soft bordered pill, matching the status badges on knuckleball.app
 * (e.g. bg-green-50 text-green-700 border-green-200).
 */
export const PILL_TONES = {
  neutral: { background: '#F9FAFB', text: '#4B5563', border: '#E5E7EB' },
  green: { background: '#F0FDF4', text: '#15803D', border: '#BBF7D0' },
  amber: { background: '#FFFBEB', text: '#B45309', border: '#FDE68A' },
  red: { background: '#FEF2F2', text: '#D93C3F', border: '#FECACA' },
} as const;

export type PillTone = keyof typeof PILL_TONES;

export function Pill({ label, tone = 'neutral', style }: { label: string; tone?: PillTone; style?: ViewStyle }) {
  const colors = PILL_TONES[tone];

  return (
    <View style={[styles.pill, { backgroundColor: colors.background, borderColor: colors.border }, style]}>
      <Text style={[styles.text, { color: colors.text }]}>{label}</Text>
    </View>
  );
}

const styles = StyleSheet.create({
  pill: { alignSelf: 'flex-start', paddingHorizontal: 8, paddingVertical: 2, borderRadius: 999, borderWidth: 1 },
  text: { fontSize: 11, fontWeight: '500' },
});
