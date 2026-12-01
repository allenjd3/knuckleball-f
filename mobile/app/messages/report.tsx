import { router, useLocalSearchParams } from 'expo-router';
import { useState } from 'react';
import { Alert, Pressable, ScrollView, StyleSheet } from 'react-native';

import { Text, TextInput } from '@/components/ui/Text';
import { ToggleButton } from '@/components/ui/ToggleButton';
import { Brand } from '@/constants/Colors';
import { api } from '@/lib/api';
import type { MessageReportReason } from '@/lib/api/types';

const REASONS: { value: MessageReportReason; label: string }[] = [
  { value: 'harassment', label: 'Harassment or bullying' },
  { value: 'inappropriate', label: 'Inappropriate or not family friendly' },
  { value: 'scam', label: 'Scam or dishonest deal' },
  { value: 'spam', label: 'Spam' },
  { value: 'other', label: 'Something else' },
];

export default function ReportConversationScreen() {
  const { id, name } = useLocalSearchParams<{ id: string; name?: string }>();
  const [reason, setReason] = useState<MessageReportReason | null>(null);
  const [details, setDetails] = useState('');
  const [block, setBlock] = useState(true);
  const [sending, setSending] = useState(false);

  async function submit() {
    if (!reason || sending) return;
    setSending(true);
    try {
      await api.safety.report(Number(id), { reason, details: details.trim() || null, block });
      Alert.alert('Report sent', 'Thanks. Our team will review this conversation.');
      router.back();
    } catch (error) {
      Alert.alert('Could not send the report', error instanceof Error ? error.message : undefined);
      setSending(false);
    }
  }

  return (
    <ScrollView style={styles.screen} contentContainerStyle={styles.content} keyboardShouldPersistTaps="handled">
      <Text style={styles.intro}>{`Our team will see the recent messages in this conversation. ${name ?? 'The other member'} won't be told who reported it.`}</Text>
      {REASONS.map((item) => {
        const selected = reason === item.value;
        return (
          <Pressable
            key={item.value}
            accessibilityRole="radio"
            accessibilityState={{ checked: selected }}
            onPress={() => setReason(item.value)}
            style={[styles.option, selected && styles.optionSelected]}>
            <Text style={[styles.optionText, selected && styles.optionTextSelected]}>{item.label}</Text>
          </Pressable>
        );
      })}
      <TextInput
        style={styles.input}
        value={details}
        onChangeText={setDetails}
        placeholder="Anything else (optional)"
        placeholderTextColor={Brand.muted}
        multiline
        maxLength={1000}
        accessibilityLabel="Anything else"
      />
      <ToggleButton label={`Also block ${name ?? 'this member'}`} value={block} onChange={setBlock} />
      <Pressable accessibilityRole="button" disabled={!reason || sending} onPress={submit} style={[styles.submit, (!reason || sending) && styles.submitDisabled]}>
        <Text style={styles.submitText}>Send report</Text>
      </Pressable>
    </ScrollView>
  );
}

const styles = StyleSheet.create({
  screen: { flex: 1, backgroundColor: Brand.canvas },
  content: { padding: 16, gap: 10 },
  intro: { fontSize: 14, color: Brand.muted, lineHeight: 20, marginBottom: 4 },
  option: { padding: 14, borderWidth: 1, borderColor: Brand.border, borderRadius: 12, backgroundColor: Brand.surface },
  optionSelected: { borderColor: Brand.red },
  optionText: { fontSize: 15, color: Brand.ink },
  optionTextSelected: { fontWeight: '700', color: Brand.redDark },
  input: { minHeight: 80, padding: 14, borderWidth: 1, borderColor: Brand.border, borderRadius: 12, backgroundColor: Brand.surface, fontSize: 15, color: Brand.ink, textAlignVertical: 'top' },
  submit: { marginTop: 6, padding: 15, borderRadius: 12, backgroundColor: Brand.red, alignItems: 'center' },
  submitDisabled: { opacity: 0.5 },
  submitText: { color: '#fff', fontSize: 16, fontWeight: '700' },
});
