import { router } from 'expo-router';
import { useEffect, useState } from 'react';
import { Alert, FlatList, Image, Pressable, StyleSheet, View } from 'react-native';

import { EmptyState } from '@/components/ui/EmptyState';
import { Text, TextInput } from '@/components/ui/Text';
import { Brand } from '@/constants/Colors';
import { api } from '@/lib/api';
import type { MemberSummary } from '@/lib/api/types';

const SEARCH_DELAY_MS = 300;

export default function NewMessageScreen() {
  const [query, setQuery] = useState('');
  const [members, setMembers] = useState<MemberSummary[]>([]);
  const [searched, setSearched] = useState('');
  const [failed, setFailed] = useState(false);
  const [starting, setStarting] = useState(false);

  const term = query.trim();

  useEffect(() => {
    if (term.length < 2) return;

    const controller = new AbortController();
    const timer = setTimeout(async () => {
      try {
        const found = await api.members.search(term, controller.signal);
        if (controller.signal.aborted) return;
        setMembers(found);
        setFailed(false);
      } catch {
        if (controller.signal.aborted) return;
        setMembers([]);
        setFailed(true);
      }
      setSearched(term);
    }, SEARCH_DELAY_MS);

    return () => {
      clearTimeout(timer);
      controller.abort();
    };
  }, [term]);

  async function start(member: MemberSummary) {
    if (starting) return;
    setStarting(true);
    try {
      const conversation = await api.conversations.startWith(member.id);
      router.replace({ pathname: '/messages/[id]', params: { id: String(conversation.id) } });
    } catch (error) {
      Alert.alert('Could not start the conversation', error instanceof Error ? error.message : undefined);
      setStarting(false);
    }
  }

  const ready = term.length >= 2 && searched === term;

  return (
    <View style={styles.screen}>
      <TextInput
        style={styles.input}
        value={query}
        onChangeText={setQuery}
        placeholder="Search members by name or handle"
        placeholderTextColor={Brand.muted}
        autoCapitalize="none"
        autoCorrect={false}
        autoFocus
        maxLength={60}
        accessibilityLabel="Search members"
      />
      <FlatList
        data={term.length >= 2 ? members : []}
        keyExtractor={(member) => String(member.id)}
        keyboardShouldPersistTaps="handled"
        renderItem={({ item }) => (
          <Pressable accessibilityRole="button" disabled={starting} onPress={() => start(item)} style={styles.row}>
            <Image source={{ uri: item.profile_photo_url }} style={styles.avatar} />
            <View style={styles.body}>
              <Text numberOfLines={1} style={styles.name}>
                {item.name}
              </Text>
              <Text numberOfLines={1} style={styles.handle}>
                @{item.handle}
              </Text>
            </View>
          </Pressable>
        )}
        ListEmptyComponent={
          ready ? (
            failed ? (
              <EmptyState title="Could not search members." message="Check your connection and try again." />
            ) : (
              <EmptyState title="No members match that name." />
            )
          ) : undefined
        }
      />
    </View>
  );
}

const styles = StyleSheet.create({
  screen: { flex: 1, backgroundColor: Brand.canvas },
  input: { margin: 14, paddingHorizontal: 14, paddingVertical: 12, borderWidth: 1, borderColor: Brand.border, borderRadius: 12, backgroundColor: Brand.surface, fontSize: 16, color: Brand.ink },
  row: { flexDirection: 'row', alignItems: 'center', gap: 12, padding: 14, backgroundColor: Brand.surface, borderBottomWidth: StyleSheet.hairlineWidth, borderBottomColor: Brand.border },
  avatar: { width: 40, height: 40, borderRadius: 20, backgroundColor: '#F3F4F6' },
  body: { flex: 1, minWidth: 0 },
  name: { fontSize: 15, fontWeight: '700', color: Brand.ink },
  handle: { fontSize: 13, color: Brand.muted, marginTop: 1 },
});
