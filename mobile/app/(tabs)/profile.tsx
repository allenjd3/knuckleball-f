import { router, useFocusEffect, useLocalSearchParams } from 'expo-router';
import { SymbolView } from 'expo-symbols';
import * as WebBrowser from 'expo-web-browser';
import { useCallback, useState } from 'react';
import { Alert, FlatList, Image, Pressable, RefreshControl, ScrollView, StyleSheet, View } from 'react-native';

import { CollectionCardRow } from '@/components/collection/CollectionCardRow';
import { ListingSheet } from '@/components/collection/ListingSheet';
import { PackGrid } from '@/components/collection/PackGrid';
import { TrackedSetRow } from '@/components/collection/TrackedSetRow';
import { UpgradeCard } from '@/components/profile/UpgradeCard';
import { VerifyEmailCard } from '@/components/profile/VerifyEmailCard';
import { EmptyState } from '@/components/ui/EmptyState';
import { Pill } from '@/components/ui/Pill';
import { Text, TextInput } from '@/components/ui/Text';
import { Brand } from '@/constants/Colors';
import { Fonts } from '@/constants/Fonts';
import { api, ApiError } from '@/lib/api';
import type { Pack, PostalMail, ProfileStats, TrackedSet } from '@/lib/api/types';
import { useAuth } from '@/lib/auth/AuthContext';
import { API_URL } from '@/lib/config';
import { shortDate } from '@/lib/format';
import { useCollection } from '@/lib/useCollection';

type ProfileTab = 'sent' | 'returns' | 'stats' | 'collection' | 'packs';

const TABS: { value: ProfileTab; label: string }[] = [
  { value: 'sent', label: 'Sent Mail' },
  { value: 'returns', label: 'Returns' },
  { value: 'stats', label: 'Stats' },
  { value: 'collection', label: 'My Collection' },
  { value: 'packs', label: 'My Packs' },
];

const NO_FILTERS = {};

/**
 * Mirrors the web profile's five tabs, plus the Pro upgrade flow.
 */
export default function ProfileScreen() {
  const { user, signOut, refreshUser } = useAuth();
  const params = useLocalSearchParams<{ upgrade?: string; tab?: ProfileTab }>();
  // A tab picked by hand wins until a link (e.g. from the More menu) asks for another one.
  const [chosen, setChosen] = useState<{ tab: ProfileTab; forParam?: string } | null>(null);
  const linkedTab: ProfileTab = params.tab && TABS.some((item) => item.value === params.tab) ? params.tab : 'returns';
  const tab: ProfileTab = chosen && chosen.forParam === params.tab ? chosen.tab : linkedTab;
  const setTab = (value: ProfileTab) => setChosen({ tab: value, forParam: params.tab });
  const [upgradeOpened, setShowUpgrade] = useState(false);
  const [unreadMessages, setUnreadMessages] = useState(0);

  useFocusEffect(
    useCallback(() => {
      api.conversations
        .list()
        .then((page) => setUnreadMessages(page.meta.unread_conversations))
        .catch(() => undefined);
    }, []),
  );
  const showUpgrade = upgradeOpened || params.upgrade === '1';

  if (!user) return null;

  return (
    <View style={styles.screen}>
      <View style={styles.header}>
        <Image source={{ uri: user.profile_photo_url }} style={styles.avatar} />
        <View style={{ flex: 1 }}>
          <View style={styles.nameRow}>
            <Text style={styles.name} numberOfLines={1}>
              {user.name}
            </Text>
            {user.is_pro && <Text style={styles.proBadge}>PRO</Text>}
          </View>
          <Text style={styles.handle}>
            @{user.handle}
            {!user.is_pro && user.remaining_free_scans !== null ? ` · ${user.remaining_free_scans}/${user.free_scan_limit} free scans left` : ''}
          </Text>
        </View>
        <View style={styles.headerActions}>
          <Pressable
            accessibilityRole="button"
            accessibilityLabel={unreadMessages ? `Messages, ${unreadMessages} unread` : 'Messages'}
            onPress={() => router.push('/messages')}
            style={styles.messagesButton}>
            <SymbolView name={{ ios: 'bubble.left.and.bubble.right', android: 'forum', web: 'forum' }} tintColor={Brand.ink} size={22} />
            {unreadMessages > 0 && (
              <View style={styles.unreadDot}>
                <Text style={styles.unreadDotText}>{unreadMessages}</Text>
              </View>
            )}
          </Pressable>
          <Pressable accessibilityRole="button" onPress={signOut}>
            <Text style={styles.signOut}>Sign out</Text>
          </Pressable>
        </View>
      </View>

      {!user.email_verified && <VerifyEmailCard email={user.email} onCheck={refreshUser} />}

      {!user.is_pro && !showUpgrade && (
        <Pressable accessibilityRole="button" style={styles.upgradeBanner} onPress={() => setShowUpgrade(true)}>
          <Text style={styles.upgradeBannerText}>Go Pro · $4.99/mo or $39.99/yr →</Text>
        </Pressable>
      )}
      {!user.is_pro && showUpgrade && (
        <UpgradeCard
          onUpgraded={() => {
            setShowUpgrade(false);
            router.setParams({ upgrade: undefined });
            // The RevenueCat webhook updates the server shortly after purchase.
            setTimeout(() => refreshUser(), 3000);
          }}
        />
      )}

      <ScrollView horizontal showsHorizontalScrollIndicator={false} style={styles.tabBar} contentContainerStyle={styles.tabBarContent}>
        {TABS.map((item) => (
          <Pressable
            key={item.value}
            accessibilityRole="tab"
            accessibilityState={{ selected: tab === item.value }}
            onPress={() => setTab(item.value)}
            style={[styles.tab, tab === item.value && styles.tabActive]}>
            <Text style={[styles.tabText, tab === item.value && styles.tabTextActive]}>{item.label}</Text>
          </Pressable>
        ))}
      </ScrollView>

      <View style={{ flex: 1 }}>
        {tab === 'sent' && <MailList status="sent" />}
        {tab === 'returns' && <ReturnsPanel />}
        {tab === 'stats' && <StatsPanel />}
        {tab === 'collection' && <CollectionPanel />}
        {tab === 'packs' && <PacksPanel />}
      </View>
    </View>
  );
}

function MailStatus({ status }: { status: PostalMail['status'] }) {
  if (status === 'rts') {
    return <Text style={styles.failed}>Failed</Text>;
  }

  return <Pill label={status === 'returned' ? 'Returned' : 'Pending'} tone={status === 'returned' ? 'green' : 'amber'} />;
}

function ReturnsPanel() {
  const [returns, setReturns] = useState<PostalMail[]>([]);
  const [pinned, setPinned] = useState<PostalMail[]>([]);
  const [search, setSearch] = useState('');
  const [loading, setLoading] = useState(false);

  const load = useCallback(async () => {
    setLoading(true);
    try {
      const [list, pins] = await Promise.all([
        api.profile.mail('returned', { q: search.trim() || undefined }),
        api.profile.mail('pinned'),
      ]);
      setReturns(list.data);
      setPinned(pins.data);
    } finally {
      setLoading(false);
    }
  }, [search]);

  useFocusEffect(
    useCallback(() => {
      load();
    }, [load]),
  );

  async function togglePin(item: PostalMail) {
    try {
      await api.profile.togglePin(item.id);
      load();
    } catch (error) {
      Alert.alert('Could not pin', error instanceof ApiError ? error.message : undefined);
    }
  }

  return (
    <FlatList
      data={returns}
      keyExtractor={(item) => String(item.id)}
      refreshControl={<RefreshControl refreshing={loading} onRefresh={load} />}
      keyboardShouldPersistTaps="handled"
      ListHeaderComponent={
        <View>
          {pinned.length > 0 && (
            <View style={styles.pinnedSection}>
              <Text style={styles.sectionTitle}>Pinned Returns</Text>
              <ScrollView horizontal showsHorizontalScrollIndicator={false} contentContainerStyle={styles.pinnedRow}>
                {pinned.map((item) => (
                  <Pressable key={item.id} accessibilityRole="link" style={styles.pinnedCard} onPress={() => WebBrowser.openBrowserAsync(item.url)}>
                    {item.photo_url ? (
                      <Image source={{ uri: item.photo_url }} style={styles.pinnedImage} />
                    ) : (
                      <View style={[styles.pinnedImage, styles.pinnedPlaceholder]}>
                        <Text style={styles.pinnedPlaceholderText} numberOfLines={3}>
                          {item.player?.name}
                        </Text>
                      </View>
                    )}
                    <Text numberOfLines={1} style={styles.pinnedName}>
                      {item.player?.name ?? 'Unknown signer'}
                    </Text>
                    <Text style={styles.rowMeta}>{item.turnaround_days != null ? `${item.turnaround_days} days` : shortDate(item.returned_date)}</Text>
                  </Pressable>
                ))}
              </ScrollView>
            </View>
          )}
          <View style={styles.searchWrap}>
            <TextInput
              style={styles.search}
              value={search}
              onChangeText={setSearch}
              placeholder="Search returns by player"
              returnKeyType="search"
              accessibilityLabel="Search returns"
            />
          </View>
        </View>
      }
      renderItem={({ item }) => (
        <View style={styles.row}>
          <Pressable accessibilityRole="link" style={styles.rowLink} onPress={() => WebBrowser.openBrowserAsync(item.url)}>
            <View style={{ flex: 1 }}>
              <Text style={styles.rowTitle}>{item.player?.name ?? 'Unknown signer'}</Text>
              <Text style={styles.rowMeta}>
                Sent {shortDate(item.date_sent)}
                {item.returned_date ? ` · Back ${shortDate(item.returned_date)}` : ''}
                {item.turnaround_days != null ? ` · ${item.turnaround_days} days` : ''}
              </Text>
            </View>
            <MailStatus status={item.status} />
          </Pressable>
          {item.status === 'returned' && (
            <Pressable
              accessibilityRole="button"
              accessibilityLabel={`${item.is_pinned ? 'Unpin' : 'Pin'} ${item.player?.name ?? ''} return`}
              onPress={() => togglePin(item)}
              style={styles.pinButton}>
              <SymbolView
                name={{ ios: item.is_pinned ? 'bookmark.fill' : 'bookmark', android: 'bookmark', web: 'bookmark' }}
                tintColor={item.is_pinned ? Brand.red : '#D1D5DB'}
                size={18}
              />
            </Pressable>
          )}
        </View>
      )}
      ListEmptyComponent={!loading ? <EmptyState title={search ? 'No returns match that search.' : 'No returns logged yet.'} message={search ? undefined : 'Pin up to 6 favorite returns to show them off here.'} /> : undefined}
    />
  );
}

function MailList({ status }: { status: 'sent' | 'returned' }) {
  const [mail, setMail] = useState<PostalMail[]>([]);
  const [loading, setLoading] = useState(false);

  const load = useCallback(async () => {
    setLoading(true);
    try {
      setMail((await api.profile.mail(status)).data);
    } finally {
      setLoading(false);
    }
  }, [status]);

  useFocusEffect(
    useCallback(() => {
      load();
    }, [load]),
  );

  return (
    <FlatList
      data={mail}
      keyExtractor={(item) => String(item.id)}
      refreshControl={<RefreshControl refreshing={loading} onRefresh={load} />}
      renderItem={({ item }) => (
        <Pressable accessibilityRole="link" style={styles.row} onPress={() => WebBrowser.openBrowserAsync(item.url)}>
          <View style={{ flex: 1 }}>
            <Text style={styles.rowTitle}>{item.player?.name ?? 'Unknown signer'}</Text>
            <Text style={styles.rowMeta}>
              Sent {shortDate(item.date_sent)}
              {item.returned_date ? ` · Back ${shortDate(item.returned_date)}` : ''}
              {item.turnaround_days != null ? ` · ${item.turnaround_days} days` : ''}
            </Text>
          </View>
          <MailStatus status={item.status} />
        </Pressable>
      )}
      ListEmptyComponent={!loading ? <EmptyState title={status === 'sent' ? 'No mail out right now.' : 'No returns logged yet.'} /> : undefined}
    />
  );
}

function StatsPanel() {
  const [stats, setStats] = useState<ProfileStats | null>(null);
  const [loading, setLoading] = useState(false);

  const load = useCallback(async () => {
    setLoading(true);
    try {
      setStats(await api.profile.stats());
    } finally {
      setLoading(false);
    }
  }, []);

  useFocusEffect(
    useCallback(() => {
      load();
    }, [load]),
  );

  const ttm = stats?.ttm;
  const collection = stats?.collection;

  return (
    <ScrollView refreshControl={<RefreshControl refreshing={loading} onRefresh={load} />} contentContainerStyle={{ paddingBottom: 32 }}>
      <View style={styles.statsCard}>
        <Text style={styles.statsHeading}>ALL-TIME STATS</Text>
        <View style={styles.statsGrid}>
          <Stat value={ttm?.total_sends ?? 0} label="Sends" />
          <Stat value={ttm?.total_returns ?? 0} label="Returns" />
          <Stat value={`${ttm?.success_rate ?? 0}%`} label="Success" />
          <Stat value={ttm?.unique_players ?? 0} label="Players" />
        </View>
      </View>
      <View style={styles.summaryGrid}>
        <Summary value={collection?.signed_cards ?? 0} label="Signed Cards" />
        <Summary value={collection?.sets_in_progress ?? 0} label="Sets in Progress" />
        <Summary value={collection?.ready_to_mail ?? 0} label="Ready to Mail" />
        <Summary value={`${collection?.completion_percentage ?? 0}%`} label="Completion" />
      </View>
    </ScrollView>
  );
}

function CollectionPanel() {
  const { cards, loading, load, changeStatus, toggleForSale, unlist, saveListing, listingCard, editListing, closeListing } = useCollection(NO_FILTERS);
  const [sets, setSets] = useState<TrackedSet[]>([]);

  useFocusEffect(
    useCallback(() => {
      load();
      api.sets.mine().then(setSets).catch(() => undefined);
    }, [load]),
  );

  return (
    <>
      <FlatList
        data={cards}
        keyExtractor={(card) => String(card.id)}
        refreshControl={<RefreshControl refreshing={loading} onRefresh={load} />}
        ListHeaderComponent={
          <View>
            <View style={styles.collectionHeader}>
              <Text style={styles.sectionTitle}>My Sets</Text>
              <Pressable accessibilityRole="button" onPress={() => WebBrowser.openBrowserAsync(`${API_URL}/collection/export.csv`)}>
                <Text style={styles.link}>Export CSV</Text>
              </Pressable>
            </View>
            {sets.map((set) => (
              <TrackedSetRow key={set.id} set={set} />
            ))}
            <Text style={[styles.sectionTitle, { marginTop: 18 }]}>All Cards</Text>
          </View>
        }
        renderItem={({ item }) => <CollectionCardRow card={item} onChangeStatus={changeStatus} onToggleForSale={toggleForSale} onEditListing={editListing} />}
        ListEmptyComponent={!loading ? <EmptyState title="No cards yet." /> : undefined}
      />
      <ListingSheet card={listingCard} onSave={saveListing} onUnlist={unlist} onClose={closeListing} />
    </>
  );
}

function PacksPanel() {
  const [packs, setPacks] = useState<Pack[]>([]);
  const [loading, setLoading] = useState(false);

  const load = useCallback(async () => {
    setLoading(true);
    try {
      setPacks((await api.packs.list('mine')).data);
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
    <PackGrid
      packs={packs}
      loading={loading}
      onRefresh={load}
      action={{ label: 'Manage', onPress: () => WebBrowser.openBrowserAsync(`${API_URL}/packs`) }}
      empty={<EmptyState title="No packs yet." message="Browse community packs on the Collection tab and copy them here." />}
    />
  );
}

function Stat({ value, label }: { value: number | string; label: string }) {
  return (
    <View style={styles.stat}>
      <Text style={styles.statValue}>{value}</Text>
      <Text style={styles.statLabel}>{label}</Text>
    </View>
  );
}

function Summary({ value, label }: { value: number | string; label: string }) {
  return (
    <View style={styles.summary}>
      <Text style={styles.summaryValue}>{value}</Text>
      <Text style={styles.summaryLabel}>{label}</Text>
    </View>
  );
}

const styles = StyleSheet.create({
  screen: { flex: 1, backgroundColor: Brand.canvas },
  header: { flexDirection: 'row', alignItems: 'center', gap: 12, padding: 16, backgroundColor: Brand.surface },
  avatar: { width: 52, height: 52, borderRadius: 26, backgroundColor: '#F3F4F6' },
  nameRow: { flexDirection: 'row', alignItems: 'center', gap: 6 },
  name: { fontSize: 20, fontFamily: Fonts.display, letterSpacing: 3, color: Brand.ink, flexShrink: 1 },
  proBadge: { backgroundColor: Brand.red, color: '#fff', fontWeight: '900', fontSize: 10, paddingHorizontal: 6, paddingVertical: 2, borderRadius: 999, overflow: 'hidden' },
  handle: { fontSize: 12, color: Brand.muted, marginTop: 2 },
  signOut: { color: Brand.muted, fontSize: 13 },
  headerActions: { alignItems: 'flex-end', gap: 8 },
  messagesButton: { padding: 4 },
  unreadDot: { position: 'absolute', top: -4, right: -6, minWidth: 18, height: 18, paddingHorizontal: 4, borderRadius: 9, backgroundColor: Brand.red, alignItems: 'center', justifyContent: 'center' },
  unreadDotText: { color: '#fff', fontSize: 10, fontWeight: '700' },
  upgradeBanner: { backgroundColor: Brand.red, paddingVertical: 10, alignItems: 'center' },
  upgradeBannerText: { color: '#fff', fontWeight: '800' },
  tabBar: { flexGrow: 0, backgroundColor: Brand.surface, borderBottomWidth: StyleSheet.hairlineWidth, borderBottomColor: Brand.border },
  tabBarContent: { paddingHorizontal: 8 },
  tab: { paddingHorizontal: 12, paddingVertical: 12, borderBottomWidth: 2, borderBottomColor: 'transparent' },
  tabActive: { borderBottomColor: Brand.redDark },
  tabText: { color: '#9CA3AF', fontSize: 14 },
  tabTextActive: { color: Brand.redDark, fontWeight: '700' },
  row: { flexDirection: 'row', alignItems: 'center', gap: 10, padding: 14, backgroundColor: Brand.surface, borderBottomWidth: StyleSheet.hairlineWidth, borderBottomColor: Brand.border },
  rowTitle: { fontWeight: '700', color: Brand.ink, fontSize: 14 },
  rowMeta: { fontSize: 12, color: Brand.muted, marginTop: 2 },
  failed: { fontSize: 12, fontWeight: '600', color: '#EF4444' },
  rowLink: { flex: 1, flexDirection: 'row', alignItems: 'center', gap: 10 },
  pinButton: { padding: 6 },
  searchWrap: { padding: 12, paddingBottom: 8 },
  search: { borderWidth: 1, borderColor: Brand.border, borderRadius: 10, paddingHorizontal: 12, paddingVertical: 9, fontSize: 14, color: Brand.ink, backgroundColor: Brand.surface },
  pinnedSection: { paddingTop: 4 },
  pinnedRow: { gap: 12, paddingHorizontal: 12, paddingBottom: 4 },
  pinnedCard: { width: 96 },
  pinnedImage: { width: 96, height: 144, borderRadius: 8, backgroundColor: '#F3F4F6' },
  pinnedPlaceholder: { alignItems: 'center', justifyContent: 'center', padding: 6 },
  pinnedPlaceholderText: { fontSize: 12, color: '#9CA3AF', textAlign: 'center' },
  pinnedName: { fontSize: 13, fontWeight: '500', color: Brand.ink, marginTop: 5 },
  statsCard: { margin: 12, padding: 18, borderRadius: 16, backgroundColor: Brand.red },
  statsHeading: { color: '#fff', fontWeight: '700', letterSpacing: 2, fontSize: 11 },
  statsGrid: { flexDirection: 'row', flexWrap: 'wrap', marginTop: 14 },
  stat: { width: '50%', marginBottom: 12 },
  statValue: { color: '#fff', fontSize: 32, fontWeight: '900' },
  statLabel: { color: 'rgba(255,255,255,0.7)', fontSize: 10, fontWeight: '700', letterSpacing: 1.5, textTransform: 'uppercase' },
  summaryGrid: { flexDirection: 'row', flexWrap: 'wrap', paddingHorizontal: 6 },
  summary: { width: '50%', padding: 6 },
  summaryValue: { fontSize: 22, fontWeight: '900', color: Brand.ink, backgroundColor: Brand.surface, paddingTop: 12, paddingHorizontal: 12, borderTopLeftRadius: 12, borderTopRightRadius: 12, borderWidth: 1, borderBottomWidth: 0, borderColor: Brand.border },
  summaryLabel: { fontSize: 10, fontWeight: '700', letterSpacing: 1.2, color: Brand.muted, backgroundColor: Brand.surface, paddingBottom: 12, paddingHorizontal: 12, textTransform: 'uppercase', borderBottomLeftRadius: 12, borderBottomRightRadius: 12, borderWidth: 1, borderTopWidth: 0, borderColor: Brand.border },
  sectionTitle: { fontSize: 13, fontFamily: Fonts.display, letterSpacing: 3, color: Brand.muted, textTransform: 'uppercase', paddingHorizontal: 12, marginTop: 12, marginBottom: 4 },

  collectionHeader: { flexDirection: 'row', justifyContent: 'space-between', alignItems: 'center', paddingRight: 12 },
  link: { color: Brand.red, fontWeight: '700', fontSize: 13, marginTop: 8 },
});
