import { router, useLocalSearchParams } from 'expo-router';
import { useEffect, useState } from 'react';
import { ActivityIndicator, KeyboardAvoidingView, Platform, Pressable, ScrollView, StyleSheet, View } from 'react-native';

import { Chip } from '@/components/ui/Chip';
import { Text, TextInput } from '@/components/ui/Text';
import { Brand } from '@/constants/Colors';
import { api } from '@/lib/api';
import type { Category } from '@/lib/api/types';

export default function RequestPlayerScreen() {
  const params = useLocalSearchParams<{ name?: string; sport?: string }>();
  const [name, setName] = useState(params.name ?? '');
  const [team, setTeam] = useState('');
  const [note, setNote] = useState('');
  const [categories, setCategories] = useState<Category[]>([]);
  const [categoryId, setCategoryId] = useState<number | null>(null);
  const [error, setError] = useState<string | null>(null);
  const [busy, setBusy] = useState(false);

  useEffect(() => {
    let active = true;
    api.requests
      .list()
      .then(({ meta }) => {
        if (!active) return;
        setCategories(meta.categories);
        const match = meta.categories.find((category) => category.name.toLowerCase() === params.sport?.toLowerCase());
        if (match) setCategoryId((current) => current ?? match.id);
      })
      .catch((reason) => {
        if (active) setError(reason instanceof Error ? reason.message : 'Could not load categories.');
      });
    return () => {
      active = false;
    };
  }, [params.sport]);

  async function submit() {
    if (!name.trim()) return setError("Enter the player's name.");
    if (!categoryId) return setError('Choose a category.');

    setBusy(true);
    setError(null);
    try {
      await api.requests.player({ player_name: name.trim(), category_id: categoryId, team_name: team.trim() || null, note: note.trim() || null });
      router.replace('/requests');
    } catch (reason) {
      setError(reason instanceof Error ? reason.message : 'Please try again.');
      setBusy(false);
    }
  }

  return (
    <KeyboardAvoidingView behavior={Platform.OS === 'ios' ? 'padding' : undefined} keyboardVerticalOffset={90} style={styles.screen}>
      <ScrollView contentContainerStyle={styles.content} keyboardShouldPersistTaps="handled">
        <Text style={styles.intro}>Can&apos;t find someone? Ask our editors to add them. We&apos;ll let you know when they do.</Text>
        <Text style={styles.label}>Player name</Text>
        <TextInput style={styles.input} value={name} onChangeText={setName} maxLength={120} accessibilityLabel="Player name" />
        <Text style={styles.label}>Category</Text>
        <View style={styles.chips}>
          {categories.map((category) => (
            <Chip key={category.id} label={category.name} active={category.id === categoryId} onPress={() => setCategoryId(category.id)} />
          ))}
        </View>
        <Text style={styles.label}>Team (optional)</Text>
        <TextInput style={styles.input} value={team} onChangeText={setTeam} maxLength={120} accessibilityLabel="Team" />
        <Text style={styles.label}>Anything that helps (optional)</Text>
        <TextInput style={[styles.input, styles.note]} value={note} onChangeText={setNote} maxLength={280} multiline accessibilityLabel="Note for editors" />
        <Text style={styles.hint}>Only editors see this. Please don&apos;t include home addresses.</Text>
        {error && <Text style={styles.error}>{error}</Text>}
        <Pressable accessibilityRole="button" style={styles.button} onPress={submit} disabled={busy}>
          {busy ? <ActivityIndicator color="#fff" /> : <Text style={styles.buttonText}>Send request</Text>}
        </Pressable>
      </ScrollView>
    </KeyboardAvoidingView>
  );
}

const styles = StyleSheet.create({
  screen: { flex: 1, backgroundColor: Brand.surface },
  content: { padding: 16, paddingBottom: 40 },
  intro: { fontSize: 14, color: Brand.muted, lineHeight: 20 },
  label: { fontSize: 12, fontWeight: '600', color: Brand.ink, marginTop: 16, marginBottom: 6 },
  input: { borderWidth: 1, borderColor: Brand.border, borderRadius: 10, paddingHorizontal: 12, paddingVertical: 11, fontSize: 16, color: Brand.ink },
  note: { minHeight: 80, textAlignVertical: 'top' },
  chips: { flexDirection: 'row', flexWrap: 'wrap', gap: 8 },
  hint: { fontSize: 12, color: Brand.muted, marginTop: 6 },
  error: { color: Brand.danger, fontSize: 13, marginTop: 12 },
  button: { backgroundColor: Brand.red, borderRadius: 10, paddingVertical: 14, alignItems: 'center', marginTop: 18 },
  buttonText: { color: '#fff', fontWeight: '700', fontSize: 16 },
});
