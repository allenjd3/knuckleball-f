import { Pressable, StyleSheet, View } from 'react-native';

import { Text } from '@/components/ui/Text';
import { Brand } from '@/constants/Colors';

const RULES = [
  'Be kind. No harassment, threats, hate or adult content.',
  'Text only. No images, outside links, phone numbers, emails or other apps.',
  'No scams, spam or pressure. Never ask for passwords, codes, gift cards or crypto.',
  'Never ask members for their age, school or other personal details.',
  'Report anything that feels wrong. Breaking these rules can end your messaging.',
];

export function MessagingRules({ onAccept }: { onAccept: () => void }) {
  return (
    <View style={styles.container}>
      <Text style={styles.title}>Messaging rules</Text>
      {RULES.map((rule) => (
        <Text key={rule} style={styles.rule}>
          {`\u2022 ${rule}`}
        </Text>
      ))}
      <Pressable accessibilityRole="button" onPress={onAccept} style={styles.button}>
        <Text style={styles.buttonText}>{"I'm 13 or older and I agree"}</Text>
      </Pressable>
    </View>
  );
}

const styles = StyleSheet.create({
  container: { padding: 16, gap: 6, backgroundColor: Brand.surface, borderTopWidth: StyleSheet.hairlineWidth, borderTopColor: Brand.border },
  title: { fontSize: 16, fontWeight: '700', color: Brand.ink },
  rule: { fontSize: 13, lineHeight: 18, color: Brand.muted },
  button: { marginTop: 8, padding: 14, borderRadius: 12, backgroundColor: Brand.red, alignItems: 'center' },
  buttonText: { color: '#fff', fontSize: 15, fontWeight: '700' },
});
