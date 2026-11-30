import { Pressable, StyleSheet } from 'react-native';
import { Text } from '@/components/ui/Text';

import { Brand } from '@/constants/Colors';

export function Chip({ label, active, onPress }: { label: string; active: boolean; onPress: () => void }) {
  return (
    <Pressable
      onPress={onPress}
      accessibilityRole="button"
      accessibilityState={{ selected: active }}
      style={[styles.chip, active && styles.chipActive]}>
      <Text style={[styles.text, active && styles.textActive]}>{label}</Text>
    </Pressable>
  );
}

const styles = StyleSheet.create({
  chip: { paddingHorizontal: 12, paddingVertical: 6, borderRadius: 999, borderWidth: 1, borderColor: '#D1D5DB', backgroundColor: Brand.surface },
  chipActive: { backgroundColor: Brand.ink, borderColor: Brand.ink },
  text: { fontSize: 12, color: '#4B5563', fontWeight: '500' },
  textActive: { color: '#fff' },
});
