import { StyleSheet, View } from 'react-native';

import { Text } from '@/components/ui/Text';
import { Brand } from '@/constants/Colors';

export function confidenceColor(score: number): string {
  if (score >= 80) return Brand.signed;
  if (score >= 50) return Brand.inTransit;
  if (score > 0) return Brand.owned;
  return Brand.border;
}

/**
 * Compact horizontal gauge for the 0–100 TTM Confidence Score.
 */
export function ConfidenceGauge({
  score,
  compact = false,
  onDark = false,
}: {
  score: number | null | undefined;
  compact?: boolean;
  onDark?: boolean;
}) {
  const value = Math.max(0, Math.min(100, score ?? 0));
  const color = confidenceColor(value);

  return (
    <View style={styles.wrapper} accessibilityRole="progressbar" accessibilityLabel={`TTM confidence ${value} out of 100`}>
      {!compact && <Text style={styles.label}>TTM</Text>}
      <View style={[styles.track, compact && styles.trackCompact, onDark && styles.trackOnDark]}>
        <View style={[styles.fill, { width: `${value}%`, backgroundColor: color }]} />
      </View>
      <Text style={[styles.score, { color: value >= 80 ? Brand.signed : onDark ? '#fff' : Brand.ink }]}>{score == null ? '—' : value}</Text>
    </View>
  );
}

const styles = StyleSheet.create({
  wrapper: { flexDirection: 'row', alignItems: 'center', gap: 6 },
  label: { fontSize: 10, fontWeight: '700', color: Brand.muted, letterSpacing: 1 },
  track: { width: 72, height: 6, borderRadius: 3, backgroundColor: Brand.missing, overflow: 'hidden' },
  trackCompact: { width: 44 },
  trackOnDark: { backgroundColor: 'rgba(255,255,255,0.2)' },
  fill: { height: '100%', borderRadius: 3 },
  score: { fontSize: 13, fontWeight: '800', minWidth: 24, textAlign: 'right', fontVariant: ['tabular-nums'] },
});
