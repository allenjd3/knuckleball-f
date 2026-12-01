import Constants from 'expo-constants';
import { router, useFocusEffect, type Href } from 'expo-router';
import { SymbolView, type SymbolViewProps } from 'expo-symbols';
import * as WebBrowser from 'expo-web-browser';
import { useCallback, useState } from 'react';
import { Image, Pressable, ScrollView, StyleSheet, View } from 'react-native';
import { SafeAreaView } from 'react-native-safe-area-context';

import { Pill } from '@/components/ui/Pill';
import { Text } from '@/components/ui/Text';
import { Brand } from '@/constants/Colors';
import { Fonts } from '@/constants/Fonts';
import { api } from '@/lib/api';
import { useAuth } from '@/lib/auth/AuthContext';
import { API_URL, PRO_PRICING } from '@/lib/config';

type MenuItem = {
  label: string;
  icon: SymbolViewProps['name'];
  detail?: string;
  badge?: number;
  pro?: boolean;
  onPress: () => void;
};

const openWeb = (path: string) => () => WebBrowser.openBrowserAsync(`${API_URL}${path}`);
const go = (href: Href) => () => router.push(href);

/**
 * The full menu behind the hamburger: the member up top, then everything
 * Knuckleball offers grouped by what you're doing.
 */
export default function MoreScreen() {
  const { user, signOut } = useAuth();
  const [unreadMessages, setUnreadMessages] = useState(0);

  useFocusEffect(
    useCallback(() => {
      api.conversations
        .list()
        .then((page) => setUnreadMessages(page.meta.unread_conversations))
        .catch(() => undefined);
    }, []),
  );

  if (!user) return null;

  const sections: { title: string; items: MenuItem[] }[] = [
    {
      title: 'My Mail',
      items: [
        { label: 'My Returns', icon: { ios: 'envelope.open', android: 'drafts', web: 'drafts' }, onPress: go('/profile?tab=returns') },
        { label: 'Sent Mail', icon: { ios: 'paperplane', android: 'send', web: 'send' }, onPress: go('/profile?tab=sent') },
        { label: 'Messages', icon: { ios: 'bubble.left.and.bubble.right', android: 'forum', web: 'forum' }, badge: unreadMessages, onPress: go('/messages') },
        { label: 'Stats', icon: { ios: 'chart.bar', android: 'bar_chart', web: 'bar_chart' }, onPress: go('/profile?tab=stats') },
      ],
    },
    {
      title: 'My Cards',
      items: [
        { label: 'Scan Cards', icon: { ios: 'camera.viewfinder', android: 'photo_camera', web: 'photo_camera' }, onPress: go('/') },
        { label: 'My Collection', icon: { ios: 'square.stack.3d.up', android: 'style', web: 'style' }, onPress: go('/collection') },
        { label: 'My Sets', icon: { ios: 'square.grid.3x3', android: 'grid_view', web: 'grid_view' }, onPress: go('/collection?view=sets') },
        { label: 'My Packs', icon: { ios: 'rectangle.stack.person.crop', android: 'recent_actors', web: 'recent_actors' }, onPress: go('/collection?view=packs') },
        { label: 'Export Collection (CSV)', icon: { ios: 'square.and.arrow.down', android: 'download', web: 'download' }, onPress: openWeb('/collection/export.csv') },
      ],
    },
    {
      title: 'Discover',
      items: [
        { label: 'Trends & Hot Signers', icon: { ios: 'flame', android: 'local_fire_department', web: 'local_fire_department' }, onPress: go('/trends') },
        { label: 'Players', icon: { ios: 'person.2', android: 'group', web: 'group' }, onPress: openWeb('/players') },
        { label: 'My Requests', icon: { ios: 'hand.raised', android: 'back_hand', web: 'back_hand' }, onPress: go('/requests') },
        { label: 'Browse Packs', icon: { ios: 'rectangle.stack', android: 'view_carousel', web: 'view_carousel' }, onPress: openWeb('/packs/browse') },
        { label: 'Events & Signings', icon: { ios: 'calendar', android: 'calendar_month', web: 'calendar_month' }, onPress: openWeb('/events') },
        { label: 'Card Shops', icon: { ios: 'storefront', android: 'storefront', web: 'storefront' }, onPress: openWeb('/shops') },
        { label: 'Leaderboard', icon: { ios: 'trophy', android: 'emoji_events', web: 'emoji_events' }, onPress: openWeb('/leaderboard') },
      ],
    },
    {
      title: 'Knuckleball Pro',
      items: [
        { label: 'Print Envelopes & Labels', icon: { ios: 'printer', android: 'print', web: 'print' }, pro: true, onPress: openWeb('/print') },
        { label: 'Watchlist Alerts', icon: { ios: 'bell', android: 'notifications', web: 'notifications' }, onPress: openWeb('/watchlist') },
        user.is_pro
          ? { label: 'Billing & Subscription', icon: { ios: 'creditcard', android: 'credit_card', web: 'credit_card' }, onPress: openWeb('/billing') }
          : { label: 'Upgrade to Pro', detail: `${PRO_PRICING.monthly} or ${PRO_PRICING.yearly}`, icon: { ios: 'star', android: 'star', web: 'star' }, onPress: go('/profile?upgrade=1') },
      ],
    },
    {
      title: 'Account',
      items: [
        { label: 'View Public Profile', icon: { ios: 'person.crop.circle', android: 'account_circle', web: 'account_circle' }, onPress: () => WebBrowser.openBrowserAsync(user.profile_url) },
        { label: 'Settings', icon: { ios: 'gearshape', android: 'settings', web: 'settings' }, onPress: openWeb('/user/profile') },
      ],
    },
  ];

  return (
    <SafeAreaView edges={['top']} style={styles.screen}>
      <ScrollView contentContainerStyle={styles.content}>
        {/* Member */}
        <Pressable accessibilityRole="button" onPress={go('/profile')} style={styles.member}>
          <Image source={{ uri: user.profile_photo_url }} style={styles.avatar} accessibilityLabel={`${user.name}'s photo`} />
          <View style={styles.memberText}>
            <Text style={styles.name} numberOfLines={2}>
              {user.name}
            </Text>
            <Text style={styles.handle}>@{user.handle}</Text>
            <View style={styles.memberMeta}>
              {user.is_pro ? (
                <Pill label="Pro member" tone="red" />
              ) : (
                <Pill label={`${user.remaining_free_scans ?? 0}/${user.free_scan_limit} free scans left`} />
              )}
            </View>
          </View>
          <SymbolView name={{ ios: 'chevron.right', android: 'chevron_right', web: 'chevron_right' }} tintColor="#9CA3AF" size={16} />
        </Pressable>

        {sections.map((section) => (
          <View key={section.title} style={styles.section}>
            <Text style={styles.sectionTitle}>{section.title}</Text>
            <View style={styles.card}>
              {section.items.map((item, index) => (
                <Pressable
                  key={item.label}
                  accessibilityRole="button"
                  accessibilityLabel={item.badge ? `${item.label}, ${item.badge} unread` : item.label}
                  onPress={item.onPress}
                  style={({ pressed }) => [styles.item, index > 0 && styles.itemDivider, pressed && styles.itemPressed]}>
                  <SymbolView name={item.icon} tintColor={Brand.ink} size={20} weight="medium" />
                  <View style={styles.itemText}>
                    <Text style={styles.itemLabel}>{item.label}</Text>
                    {item.detail ? <Text style={styles.itemDetail}>{item.detail}</Text> : null}
                  </View>
                  {item.pro && !user.is_pro ? <Pill label="Pro" tone="red" /> : null}
                  {item.badge ? (
                    <View style={styles.badge}>
                      <Text style={styles.badgeText}>{item.badge}</Text>
                    </View>
                  ) : null}
                  <SymbolView name={{ ios: 'chevron.right', android: 'chevron_right', web: 'chevron_right' }} tintColor="#D1D5DB" size={14} />
                </Pressable>
              ))}
            </View>
          </View>
        ))}

        <Pressable accessibilityRole="button" onPress={signOut} style={styles.signOut}>
          <Text style={styles.signOutText}>Sign out</Text>
        </Pressable>
        <Text style={styles.version}>Knuckleball {Constants.expoConfig?.version ?? ''}</Text>
      </ScrollView>
    </SafeAreaView>
  );
}

const styles = StyleSheet.create({
  screen: { flex: 1, backgroundColor: Brand.canvas },
  content: { padding: 16, paddingBottom: 32, gap: 20 },
  member: { flexDirection: 'row', alignItems: 'center', gap: 16, padding: 18, borderRadius: 16, backgroundColor: Brand.surface, borderWidth: 1, borderColor: '#F3F4F6' },
  avatar: { width: 76, height: 76, borderRadius: 38, backgroundColor: '#F3F4F6', borderWidth: 3, borderColor: Brand.red },
  memberText: { flex: 1, minWidth: 0 },
  name: { fontSize: 22, fontFamily: Fonts.display, letterSpacing: 3, color: Brand.ink },
  handle: { fontSize: 13, color: Brand.muted, marginTop: 2 },
  memberMeta: { flexDirection: 'row', marginTop: 8 },
  section: { gap: 8 },
  sectionTitle: { fontSize: 13, fontFamily: Fonts.display, letterSpacing: 3, color: Brand.muted, textTransform: 'uppercase', paddingHorizontal: 4 },
  card: { backgroundColor: Brand.surface, borderRadius: 16, borderWidth: 1, borderColor: '#F3F4F6', overflow: 'hidden' },
  item: { flexDirection: 'row', alignItems: 'center', gap: 12, paddingHorizontal: 16, paddingVertical: 14 },
  itemDivider: { borderTopWidth: StyleSheet.hairlineWidth, borderTopColor: Brand.border },
  itemPressed: { backgroundColor: '#F9FAFB' },
  itemText: { flex: 1 },
  itemLabel: { fontSize: 15, fontWeight: '600', color: Brand.ink },
  itemDetail: { fontSize: 12, color: Brand.muted, marginTop: 1 },
  badge: { minWidth: 20, height: 20, paddingHorizontal: 6, borderRadius: 10, backgroundColor: Brand.red, alignItems: 'center', justifyContent: 'center' },
  badgeText: { color: '#fff', fontSize: 11, fontWeight: '700' },
  signOut: { alignItems: 'center', paddingVertical: 14, borderRadius: 16, backgroundColor: Brand.surface, borderWidth: 1, borderColor: '#F3F4F6' },
  signOutText: { color: Brand.red, fontWeight: '700', fontSize: 15 },
  version: { textAlign: 'center', fontSize: 12, color: '#9CA3AF' },
});
