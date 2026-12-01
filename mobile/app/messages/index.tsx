import { Link, Stack, useFocusEffect } from 'expo-router';
import { SymbolView } from 'expo-symbols';
import { useCallback, useState } from 'react';
import { FlatList, Image, Pressable, RefreshControl, StyleSheet, View } from 'react-native';

import { EmptyState } from '@/components/ui/EmptyState';
import { Text } from '@/components/ui/Text';
import { Brand } from '@/constants/Colors';
import { api } from '@/lib/api';
import type { ConversationSummary } from '@/lib/api/types';

export default function MessagesInboxScreen() {
  const [conversations, setConversations] = useState<ConversationSummary[]>([]);
  const [loading, setLoading] = useState(false);

  const load = useCallback(async () => {
    setLoading(true);
    try {
      setConversations((await api.conversations.list()).data);
    } finally {
      setLoading(false);
    }
  }, []);

  useFocusEffect(
    useCallback(() => {
      load();
    }, [load]),
  );

  return (
    <>
      <Stack.Screen options={{ headerRight: NewMessageButton }} />
      <FlatList
        style={styles.screen}
        data={conversations}
        keyExtractor={(item) => String(item.id)}
        refreshControl={<RefreshControl refreshing={loading} onRefresh={load} />}
        renderItem={({ item }) => <InboxRow conversation={item} />}
        ListEmptyComponent={
          loading ? undefined : (
            <EmptyState
              title="No conversations yet."
              message="Tap the pencil to find a member and say hello."
            />
          )
        }
      />
    </>
  );
}

function NewMessageButton() {
  return (
    <View style={styles.actions}>
      <Link href="/messages/settings" asChild>
        <Pressable accessibilityRole="link" accessibilityLabel="Message settings" hitSlop={8}>
          <SymbolView name={{ ios: 'gearshape', android: 'settings', web: 'settings' }} tintColor={Brand.ink} size={24} />
        </Pressable>
      </Link>
      <Link href="/messages/new" asChild>
        <Pressable accessibilityRole="link" accessibilityLabel="New message" hitSlop={8}>
          <SymbolView name={{ ios: 'square.and.pencil', android: 'edit_square', web: 'edit_square' }} tintColor={Brand.red} size={24} />
        </Pressable>
      </Link>
    </View>
  );
}

function InboxRow({ conversation }: { conversation: ConversationSummary }) {
  const unread = conversation.unread_count > 0;
  const card = conversation.card;

  return (
    <Link href={{ pathname: '/messages/[id]', params: { id: String(conversation.id) } }} asChild>
      <Pressable accessibilityRole="link" style={styles.row}>
        <Image source={{ uri: conversation.other?.profile_photo_url }} style={styles.avatar} />
        <View style={styles.body}>
          <Text numberOfLines={1} style={[styles.name, unread && styles.unreadText]}>
            {conversation.other?.name ?? 'Member'}
          </Text>
          {card ? (
            <Text numberOfLines={1} style={styles.card}>
              {card.player_name}
              {card.set_label ? ` · ${card.set_label}` : ''}
              {card.card_number ? ` #${card.card_number}` : ''}
            </Text>
          ) : null}
          <Text numberOfLines={1} style={[styles.preview, unread && styles.unreadText]}>
            {conversation.latest_message
              ? `${conversation.latest_message.is_mine ? 'You: ' : ''}${conversation.latest_message.body}`
              : 'No messages yet'}
          </Text>
        </View>
        {unread ? (
          <View style={styles.badge}>
            <Text style={styles.badgeText}>{conversation.unread_count}</Text>
          </View>
        ) : null}
      </Pressable>
    </Link>
  );
}

const styles = StyleSheet.create({
  actions: { flexDirection: 'row', alignItems: 'center', gap: 20 },
  screen: { flex: 1, backgroundColor: Brand.canvas },
  row: { flexDirection: 'row', alignItems: 'center', gap: 12, padding: 14, backgroundColor: Brand.surface, borderBottomWidth: StyleSheet.hairlineWidth, borderBottomColor: Brand.border },
  avatar: { width: 44, height: 44, borderRadius: 22, backgroundColor: '#F3F4F6' },
  body: { flex: 1, minWidth: 0 },
  name: { fontSize: 15, fontWeight: '500', color: Brand.ink },
  card: { fontSize: 12, color: Brand.redDark, marginTop: 1 },
  preview: { fontSize: 13, color: Brand.muted, marginTop: 2 },
  unreadText: { color: Brand.ink, fontWeight: '700' },
  badge: { minWidth: 22, height: 22, paddingHorizontal: 6, borderRadius: 11, backgroundColor: Brand.red, alignItems: 'center', justifyContent: 'center' },
  badgeText: { color: '#fff', fontSize: 12, fontWeight: '700' },
});
