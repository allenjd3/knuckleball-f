import { SymbolView } from 'expo-symbols';
import { Pressable, StyleSheet } from 'react-native';

import { Text } from '@/components/ui/Text';
import { Brand } from '@/constants/Colors';

/**
 * A quiet on/off control in the site's style: an outlined pill that turns
 * a soft red with a check mark when on.
 */
export function ToggleButton({
  label,
  value,
  onChange,
  onDark = false,
  accessibilityLabel,
}: {
  label: string;
  value: boolean;
  onChange: (value: boolean) => void;
  onDark?: boolean;
  accessibilityLabel?: string;
}) {
  const offColor = onDark ? '#fff' : '#4B5563';

  return (
    <Pressable
      accessibilityRole="switch"
      accessibilityState={{ checked: value }}
      accessibilityLabel={accessibilityLabel ?? label}
      onPress={() => onChange(!value)}
      style={[styles.button, onDark && styles.buttonOnDark, value && styles.buttonOn]}>
      {value && <SymbolView name={{ ios: 'checkmark', android: 'check', web: 'check' }} tintColor={Brand.red} size={12} />}
      <Text style={[styles.label, { color: value ? Brand.red : offColor }]}>{label}</Text>
    </Pressable>
  );
}

const styles = StyleSheet.create({
  button: { flexDirection: 'row', alignItems: 'center', gap: 4, paddingHorizontal: 10, paddingVertical: 5, borderRadius: 999, borderWidth: 1, borderColor: '#D1D5DB', backgroundColor: '#fff' },
  buttonOnDark: { backgroundColor: 'rgba(0,0,0,0.55)', borderColor: 'rgba(255,255,255,0.35)' },
  buttonOn: { backgroundColor: '#FEF2F2', borderColor: '#FECACA' },
  label: { fontSize: 12, fontWeight: '600' },
});
