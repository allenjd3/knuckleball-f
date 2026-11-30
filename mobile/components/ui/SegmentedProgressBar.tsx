import { StyleSheet, View } from 'react-native';

import { Text } from '@/components/ui/Text';
import { Brand } from '@/constants/Colors';
import type { SetProgress } from '@/lib/api/types';

/** Green = signed, amber = in transit, slate = owned unsigned. */
export function SegmentedProgressBar({ progress, showLegend = false }: { progress: SetProgress; showLegend?: boolean }) {
  const { segments } = progress;

  return (
    <View>
      <View
        style={styles.track}
        accessible
        accessibilityLabel={`${progress.signed} signed, ${progress.in_transit} in transit, ${progress.owned} owned unsigned, of ${progress.total}`}>
        <View style={{ width: `${segments.signed}%`, backgroundColor: Brand.signed }} />
        <View style={{ width: `${segments.in_transit}%`, backgroundColor: Brand.inTransit }} />
        <View style={{ width: `${segments.owned}%`, backgroundColor: Brand.owned }} />
      </View>
      {showLegend && (
        <View style={styles.legend}>
          <Legend color={Brand.signed} label={`Signed ${progress.signed}`} />
          <Legend color={Brand.inTransit} label={`In Transit ${progress.in_transit}`} />
          <Legend color={Brand.owned} label={`Owned ${progress.owned}`} />
        </View>
      )}
    </View>
  );
}

function Legend({ color, label }: { color: string; label: string }) {
  return (
    <View style={styles.legendItem}>
      <View style={[styles.swatch, { backgroundColor: color }]} />
      <Text style={styles.legendText}>{label}</Text>
    </View>
  );
}

const styles = StyleSheet.create({
  track: { flexDirection: 'row', height: 10, borderRadius: 5, overflow: 'hidden', backgroundColor: Brand.missing },
  legend: { flexDirection: 'row', gap: 12, marginTop: 6 },
  legendItem: { flexDirection: 'row', alignItems: 'center', gap: 4 },
  swatch: { width: 8, height: 8, borderRadius: 2 },
  legendText: { fontSize: 11, color: Brand.muted },
});
