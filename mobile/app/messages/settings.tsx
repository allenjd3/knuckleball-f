import { useFocusEffect } from 'expo-router';
import { useCallback, useState } from 'react';
import { Alert, Pressable, ScrollView, StyleSheet, View } from 'react-native';

import { SegmentedControl } from '@/components/ui/SegmentedControl';
import { Text } from '@/components/ui/Text';
import { Brand } from '@/constants/Colors';
import { api } from '@/lib/api';
import type { MemberSummary, MessagePrivacy } from '@/lib/api/types';

export default function MessageSettingsScreen() {
  const [privacy, setPrivacy] = useState<MessagePrivacy | null>(null);
  const [blocked, setBlocked] = useState<MemberSummary[]>([]);

  useFocusEffect(
    useCallback(() => {
      let active = true;
      Promise.all([api.auth.me(), api.safety.blocked()])
        .then(([me, members]) => {
          if (!active) return;
          setPrivacy(me.message_privacy);
          setBlocked(members);
        })
        .catch((error) => active && Alert.alert('Could not load settings', error instanceof Error ? error.message : undefined));
      return () => {
        active = false;
      };
    }, []),
  );

  async function changePrivacy(next: MessagePrivacy) {
    const previous = privacy;
    setPrivacy(next);
    try {
      await api.safety.setPrivacy(next);
    } catch (error) {
      setPrivacy(previous);
      Alert.alert('Could not save', error instanceof Error ? error.message : undefined);
    }
  }

  async function unblock(member: MemberSummary) {
    try {
      await api.safety.unblock(member.id);
      setBlocked((members) => members.filter((item) => item.id !== member.id));
    } catch (error) {
      Alert.alert('Could not unblock', error instanceof Error ? error.message : undefined);
    }
  }

  return (
    <ScrollView style={styles.screen} contentContainerStyle={styles.content}>
      <Text style={styles.heading}>Who can message me</Text>
      {privacy && (
        <SegmentedControl<MessagePrivacy>
          value={privacy}
          onChange={changePrivacy}
          options={[
            { value: 'everyone', label: 'Everyone' },
            { value: 'following', label: 'I follow' },
            { value: 'no_one', label: 'No one' },
          ]}
        />
      )}
      <Text style={styles.hint}>Members can still reply to you and ask about cards you list for sale or trade.</Text>

      <Text style={styles.heading}>Blocked members</Text>
      {blocked.length === 0 ? (
        <Text style={styles.hint}>{"You haven't blocked anyone."}</Text>
      ) : (
        blocked.map((member) => (
          <View key={member.id} style={styles.row}>
            <Text numberOfLines={1} style={styles.name}>
              {member.name} <Text style={styles.hint}>@{member.handle}</Text>
            </Text>
            <Pressable accessibilityRole="button" accessibilityLabel={`Unblock ${member.name}`} hitSlop={8} onPress={() => unblock(member)}>
              <Text style={styles.link}>Unblock</Text>
            </Pressable>
          </View>
        ))
      )}
    </ScrollView>
  );
}

const styles = StyleSheet.create({
  screen: { flex: 1, backgroundColor: Brand.canvas },
  content: { padding: 16, gap: 10 },
  heading: { fontSize: 16, fontWeight: '700', color: Brand.ink, marginTop: 8 },
  hint: { fontSize: 13, color: Brand.muted, lineHeight: 18 },
  row: { flexDirection: 'row', alignItems: 'center', gap: 12, paddingVertical: 12, borderBottomWidth: StyleSheet.hairlineWidth, borderBottomColor: Brand.border },
  name: { flex: 1, fontSize: 15, color: Brand.ink },
  link: { fontSize: 14, fontWeight: '700', color: Brand.redDark },
});
