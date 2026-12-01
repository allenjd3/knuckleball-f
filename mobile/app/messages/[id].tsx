import { router, Stack, useFocusEffect, useLocalSearchParams } from 'expo-router';
import { SymbolView } from 'expo-symbols';
import { useCallback, useEffect, useMemo, useRef, useState } from 'react';
import { Alert, FlatList, KeyboardAvoidingView, Platform, Pressable, StyleSheet, View } from 'react-native';
import { SafeAreaView } from 'react-native-safe-area-context';

import { MessagingRules } from '@/components/messages/MessagingRules';
import { OfferCard } from '@/components/messages/OfferCard';
import { OfferSheet, type OfferInput } from '@/components/messages/OfferSheet';
import { StatusPill } from '@/components/ui/StatusPill';
import { Text, TextInput } from '@/components/ui/Text';
import { Brand } from '@/constants/Colors';
import { api, ApiError } from '@/lib/api';
import type { ChatMessage, ConversationDetail, Offer, OfferAction } from '@/lib/api/types';
import { money, shortDate } from '@/lib/format';

type TimelineEntry = { kind: 'message'; at: string; item: ChatMessage } | { kind: 'offer'; at: string; item: Offer };

const REFRESH_MS = 10000;

export default function ConversationScreen() {
  const { id } = useLocalSearchParams<{ id: string }>();
  const conversationId = Number(id);
  const [conversation, setConversation] = useState<ConversationDetail | null>(null);
  const [draft, setDraft] = useState('');
  const [offerOpen, setOfferOpen] = useState(false);
  const list = useRef<FlatList<TimelineEntry>>(null);

  const load = useCallback(async () => {
    try {
      setConversation(await api.conversations.show(conversationId));
    } catch (error) {
      Alert.alert('Could not load conversation', error instanceof ApiError ? error.message : undefined);
    }
  }, [conversationId]);

  useFocusEffect(
    useCallback(() => {
      load();
      const timer = setInterval(load, REFRESH_MS);
      return () => clearInterval(timer);
    }, [load]),
  );

  const timeline = useMemo<TimelineEntry[]>(() => {
    if (!conversation) return [];
    return [
      ...conversation.messages.map((item) => ({ kind: 'message' as const, at: item.created_at, item })),
      ...conversation.offers.map((item) => ({ kind: 'offer' as const, at: item.created_at, item })),
    ].sort((a, b) => a.at.localeCompare(b.at));
  }, [conversation]);

  useEffect(() => {
    if (timeline.length) setTimeout(() => list.current?.scrollToEnd({ animated: false }), 50);
  }, [timeline.length]);

  async function run(action: () => Promise<unknown>): Promise<boolean> {
    try {
      await action();
      await load();
      return true;
    } catch (error) {
      Alert.alert('Something went wrong', error instanceof ApiError ? error.message : undefined);
      return false;
    }
  }

  async function send() {
    const body = draft.trim();
    if (!body) return;
    setDraft('');
    const sent = await run(() => api.conversations.send(conversationId, body));
    if (!sent) setDraft(body);
  }

  function toggleBlock() {
    if (!conversation?.other) return;
    const { id: memberId, name } = conversation.other;

    if (conversation.i_blocked) {
      run(() => api.safety.unblock(memberId));
      return;
    }

    Alert.alert(`Block ${name}?`, 'Neither of you will be able to message the other.', [
      { text: 'Cancel', style: 'cancel' },
      { text: 'Block', style: 'destructive', onPress: () => run(() => api.safety.block(memberId)) },
    ]);
  }

  const card = conversation?.card;
  const other = conversation?.other;
  const dealAgreed = conversation?.offers.some((offer) => offer.status === 'accepted' || offer.status === 'completed') ?? false;
  const canOffer = !!card && card.is_for_sale_or_trade && !conversation?.i_own_card;

  return (
    <SafeAreaView edges={['bottom']} style={styles.screen}>
      <Stack.Screen options={{ title: other?.name ?? 'Messages' }} />
      <KeyboardAvoidingView behavior={Platform.OS === 'ios' ? 'padding' : undefined} keyboardVerticalOffset={90} style={styles.screen}>
        {other && (
          <View style={styles.memberBar}>
            <Text numberOfLines={1} style={styles.reputation}>
              @{other.handle} · {other.reputation.label}
            </Text>
            <Pressable
              accessibilityRole="button"
              hitSlop={8}
              onPress={() => router.push({ pathname: '/messages/report', params: { id: String(conversationId), name: other.name } })}>
              <Text style={styles.memberAction}>Report</Text>
            </Pressable>
            <Pressable accessibilityRole="button" hitSlop={8} onPress={toggleBlock}>
              <Text style={styles.memberAction}>{conversation?.i_blocked ? 'Unblock' : 'Block'}</Text>
            </Pressable>
          </View>
        )}
        {card && (
          <View style={styles.cardBar}>
            <View style={styles.cardBody}>
              <Text numberOfLines={1} style={styles.cardTitle}>
                {card.player_name}
              </Text>
              <Text numberOfLines={1} style={styles.cardMeta}>
                {card.set_label ?? 'Card'}
                {card.card_number ? ` #${card.card_number}` : ''}
              </Text>
              {conversation?.provenance && (
                <View style={styles.provenance}>
                  <SymbolView name={{ ios: 'checkmark.seal.fill', android: 'verified', web: 'verified' }} tintColor="#15803D" size={13} />
                  <Text style={styles.provenanceText}>TTM return logged {shortDate(conversation.provenance.returned_date)}</Text>
                </View>
              )}
            </View>
            <View style={styles.cardSide}>
              <StatusPill status={card.ttm_status} />
              {card.is_for_sale_or_trade ? (
                <>
                  <Text style={styles.price}>{card.asking_price != null ? money(card.asking_price) : 'Trade'}</Text>
                  {canOffer && (
                    <Pressable accessibilityRole="button" onPress={() => setOfferOpen(true)}>
                      <Text style={styles.offerLink}>Make an offer</Text>
                    </Pressable>
                  )}
                </>
              ) : (
                <Text style={[styles.cardMeta, dealAgreed && styles.dealAgreed]}>{dealAgreed ? 'Deal agreed' : 'No longer listed'}</Text>
              )}
            </View>
          </View>
        )}

        <FlatList
          ref={list}
          data={timeline}
          keyExtractor={(entry) => `${entry.kind}-${entry.item.id}`}
          contentContainerStyle={styles.timeline}
          renderItem={({ item: entry }) =>
            entry.kind === 'message' ? (
              <View style={[styles.bubbleRow, entry.item.is_mine && styles.bubbleRowMine]}>
                <View style={[styles.bubble, entry.item.is_mine ? styles.bubbleMine : styles.bubbleTheirs]}>
                  <Text style={[styles.bubbleText, entry.item.is_mine && styles.bubbleTextMine]}>{entry.item.body}</Text>
                </View>
              </View>
            ) : (
              <OfferCard
                offer={entry.item}
                otherName={other?.name ?? 'them'}
                onRespond={(offer: Offer, action: OfferAction) => run(() => api.conversations.respond(offer.id, action))}
                onReview={(offer: Offer, rating: number, comment: string) => run(() => api.conversations.review(offer.id, rating, comment))}
              />
            )
          }
          ListEmptyComponent={<Text style={styles.empty}>Say hello to start the conversation.</Text>}
        />

        {conversation?.standing_notice ? (
          <Text style={styles.blocked}>{conversation.standing_notice}</Text>
        ) : conversation?.rules_required ? (
          <MessagingRules onAccept={() => run(() => api.safety.acceptRules())} />
        ) : conversation?.i_blocked ? (
          <Text style={styles.blocked}>{`You blocked ${other?.name ?? 'this member'}. Unblock them to send a message.`}</Text>
        ) : (
          <View style={styles.composer}>
            <TextInput
              style={styles.input}
              value={draft}
              onChangeText={setDraft}
              placeholder="Write a message…"
              multiline
              maxLength={2000}
              accessibilityLabel="Message"
            />
            <Pressable accessibilityRole="button" style={[styles.send, !draft.trim() && styles.sendDisabled]} onPress={send} disabled={!draft.trim()}>
              <Text style={styles.sendText}>Send</Text>
            </Pressable>
          </View>
        )}
      </KeyboardAvoidingView>

      <OfferSheet
        visible={offerOpen}
        askingPrice={card?.asking_price ?? null}
        onClose={() => setOfferOpen(false)}
        onSubmit={(offer: OfferInput) => run(() => api.conversations.offer(conversationId, offer))}
      />
    </SafeAreaView>
  );
}

const styles = StyleSheet.create({
  screen: { flex: 1, backgroundColor: Brand.canvas },
  memberBar: { flexDirection: 'row', alignItems: 'center', gap: 16, paddingHorizontal: 16, paddingTop: 10 },
  memberAction: { fontSize: 13, fontWeight: '700', color: Brand.muted },
  blocked: { padding: 18, textAlign: 'center', fontSize: 14, color: Brand.muted },
  reputation: { flex: 1, fontSize: 12, color: Brand.muted },
  cardBar: { flexDirection: 'row', gap: 10, margin: 12, marginBottom: 4, padding: 12, borderRadius: 12, backgroundColor: Brand.surface, borderWidth: 1, borderColor: Brand.border },
  cardBody: { flex: 1, minWidth: 0 },
  cardTitle: { fontSize: 15, fontWeight: '700', color: Brand.ink },
  cardMeta: { fontSize: 12, color: Brand.muted, marginTop: 2 },
  provenance: { flexDirection: 'row', alignItems: 'center', gap: 4, marginTop: 4 },
  provenanceText: { fontSize: 11, fontWeight: '700', color: '#15803D' },
  cardSide: { alignItems: 'flex-end', gap: 4 },
  price: { fontSize: 16, fontWeight: '700', color: Brand.ink },
  offerLink: { fontSize: 12, fontWeight: '700', color: Brand.redDark },
  dealAgreed: { color: '#15803D', fontWeight: '700' },
  timeline: { padding: 12, gap: 6 },
  bubbleRow: { flexDirection: 'row', justifyContent: 'flex-start' },
  bubbleRowMine: { justifyContent: 'flex-end' },
  bubble: { maxWidth: '80%', borderRadius: 18, paddingHorizontal: 14, paddingVertical: 9 },
  bubbleMine: { backgroundColor: Brand.red, borderBottomRightRadius: 4 },
  bubbleTheirs: { backgroundColor: '#F3F4F6', borderBottomLeftRadius: 4 },
  bubbleText: { fontSize: 15, color: Brand.ink, lineHeight: 20 },
  bubbleTextMine: { color: '#fff' },
  empty: { textAlign: 'center', color: Brand.muted, marginTop: 24 },
  composer: { flexDirection: 'row', alignItems: 'flex-end', gap: 8, padding: 10, backgroundColor: Brand.surface, borderTopWidth: StyleSheet.hairlineWidth, borderTopColor: Brand.border },
  input: { flex: 1, maxHeight: 120, borderWidth: 1, borderColor: Brand.border, borderRadius: 18, paddingHorizontal: 14, paddingVertical: 9, fontSize: 15, color: Brand.ink },
  send: { backgroundColor: Brand.red, borderRadius: 18, paddingHorizontal: 16, paddingVertical: 10 },
  sendDisabled: { opacity: 0.5 },
  sendText: { color: '#fff', fontWeight: '700' },
});
