import { useFocusEffect } from 'expo-router';
import { useCallback, useState } from 'react';
import { FlatList, Image, RefreshControl, StyleSheet, View } from 'react-native';

import { Chip } from '@/components/ui/Chip';
import { ConfidenceGauge } from '@/components/ui/ConfidenceGauge';
import { EmptyState } from '@/components/ui/EmptyState';
import { ProUpsell } from '@/components/ui/ProUpsell';
import { SegmentedControl } from '@/components/ui/SegmentedControl';
import { Text } from '@/components/ui/Text';
import { Brand } from '@/constants/Colors';
import { api, ApiError } from '@/lib/api';
import type { MostLikelyReturn, PlayerSummary, RecentReturn, TrendBadge } from '@/lib/api/types';
import { useAuth } from '@/lib/auth/AuthContext';

type Mode = 'recent' | 'likely';

export default function TrendsScreen() {
  const { user } = useAuth();
  const isPro = user?.is_pro ?? false;
  const [mode, setMode] = useState<Mode>('recent');
  const [readyToMailOnly, setReadyToMailOnly] = useState(false);
  const [recent, setRecent] = useState<RecentReturn[]>([]);
  const [likely, setLikely] = useState<MostLikelyReturn[]>([]);
  const [loading, setLoading] = useState(false);
  const [error, setError] = useState<string | null>(null);

  const load = useCallback(async () => {
    setLoading(true);
    setError(null);
    try {
      if (mode === 'recent') {
        setRecent(await api.trends.recentReturns());
      } else if (isPro) {
        setLikely(await api.trends.mostLikelyReturns(readyToMailOnly));
      }
    } catch (caught) {
      setError(caught instanceof ApiError ? caught.message : 'Could not load trends.');
    } finally {
      setLoading(false);
    }
  }, [mode, readyToMailOnly, isPro]);

  useFocusEffect(
    useCallback(() => {
      load();
    }, [load]),
  );

  const showUpsell = mode === 'likely' && !isPro;

  return (
    <View style={styles.screen}>
      <View style={styles.controls}>
        <SegmentedControl<Mode>
          value={mode}
          onChange={setMode}
          options={[
            { value: 'recent', label: 'Recent Returns' },
            { value: 'likely', label: 'Most Likely (Pro)' },
          ]}
        />
        {mode === 'likely' && isPro && (
          <View style={styles.filterRow}>
            <Chip label="Cards I Own & Ready to Mail" active={readyToMailOnly} onPress={() => setReadyToMailOnly((value) => !value)} />
          </View>
        )}
      </View>

      {showUpsell ? (
        <ProUpsell
          title="Most Likely Returns"
          message="Our TTM Confidence algorithm ranks who's signing right now from thousands of logged returns — and can match it against the unsigned cards in your collection."
        />
      ) : mode === 'recent' ? (
        <FlatList
          data={recent}
          keyExtractor={(item) => String(item.id)}
          refreshControl={<RefreshControl refreshing={loading} onRefresh={load} />}
          renderItem={({ item }) => <RecentReturnRow item={item} />}
          ListEmptyComponent={!loading ? <EmptyState title={error ?? 'No returns logged yet.'} /> : undefined}
        />
      ) : (
        <FlatList
          data={likely}
          keyExtractor={(item) => String(item.player.id)}
          refreshControl={<RefreshControl refreshing={loading} onRefresh={load} />}
          renderItem={({ item, index }) => <LikelyRow item={item} rank={index + 1} />}
          ListEmptyComponent={
            !loading ? (
              <EmptyState
                title={error ?? (readyToMailOnly ? 'No hot signers match your unsigned cards yet.' : 'No active signers right now.')}
                message={readyToMailOnly ? 'Scan more cards into your collection to find matches.' : undefined}
              />
            ) : undefined
          }
        />
      )}
    </View>
  );
}

function PlayerAvatar({ player }: { player: PlayerSummary | null }) {
  return player?.photo_url ? (
    <Image source={{ uri: player.photo_url }} style={styles.avatar} />
  ) : (
    <View style={[styles.avatar, styles.avatarPlaceholder]}>
      <Text style={styles.avatarInitial}>{player?.name?.[0] ?? '?'}</Text>
    </View>
  );
}

function Badges({ badges }: { badges: TrendBadge[] }) {
  return (
    <View style={styles.badges}>
      {badges.map((badge) => (
        <Text key={badge} style={[styles.badge, badge === 'Hot Streak' ? styles.badgeHot : styles.badgeWarn]}>
          {badge === 'Hot Streak' ? '🔥 Hot Streak' : '⚠️ RTS Warning'}
        </Text>
      ))}
    </View>
  );
}

function RecentReturnRow({ item }: { item: RecentReturn }) {
  return (
    <View style={styles.row}>
      <PlayerAvatar player={item.player} />
      <View style={styles.rowBody}>
        <Text style={styles.name} numberOfLines={1}>
          {item.player?.name ?? 'Unknown player'}
        </Text>
        <Text style={styles.meta} numberOfLines={1}>
          {item.status === 'rts' ? 'Return to sender' : `Returned in ${item.turnaround_days ?? '?'} days`} · @{item.collector.handle}
        </Text>
        <Badges badges={item.badges} />
      </View>
      <ConfidenceGauge score={item.score} compact />
    </View>
  );
}

function LikelyRow({ item, rank }: { item: MostLikelyReturn; rank: number }) {
  const { confidence } = item;
  return (
    <View style={styles.row}>
      <Text style={styles.rank}>{rank}</Text>
      <PlayerAvatar player={item.player} />
      <View style={styles.rowBody}>
        <Text style={styles.name} numberOfLines={1}>
          {item.player.name}
        </Text>
        <Text style={styles.meta} numberOfLines={1}>
          {confidence.returns_last_90_days} returns / 90d
          {confidence.median_turnaround_days != null ? ` · ~${Math.round(confidence.median_turnaround_days)}d turnaround` : ''}
        </Text>
        {item.unsigned_cards_count > 0 && <Text style={styles.ready}>📬 {item.unsigned_cards_count} of your cards ready to mail</Text>}
        <Badges badges={confidence.badges} />
      </View>
      <ConfidenceGauge score={confidence.score} compact />
    </View>
  );
}

const styles = StyleSheet.create({
  screen: { flex: 1, backgroundColor: Brand.canvas },
  controls: { padding: 12, gap: 10, backgroundColor: Brand.surface, borderBottomWidth: StyleSheet.hairlineWidth, borderBottomColor: Brand.border },
  filterRow: { flexDirection: 'row' },
  row: { flexDirection: 'row', alignItems: 'center', gap: 10, paddingHorizontal: 14, paddingVertical: 12, backgroundColor: Brand.surface, borderBottomWidth: StyleSheet.hairlineWidth, borderBottomColor: Brand.border },
  rank: { width: 20, textAlign: 'center', fontWeight: '900', color: Brand.muted },
  avatar: { width: 40, height: 40, borderRadius: 20 },
  avatarPlaceholder: { backgroundColor: '#F3F4F6', alignItems: 'center', justifyContent: 'center' },
  avatarInitial: { color: Brand.muted, fontWeight: '800' },
  rowBody: { flex: 1, minWidth: 0 },
  name: { fontWeight: '700', fontSize: 15, color: Brand.ink },
  meta: { fontSize: 12, color: Brand.muted, marginTop: 2 },
  ready: { fontSize: 12, color: Brand.ink, fontWeight: '600', marginTop: 3 },
  badges: { flexDirection: 'row', gap: 6, marginTop: 4 },
  badge: { fontSize: 10, fontWeight: '800', paddingHorizontal: 6, paddingVertical: 2, borderRadius: 999, overflow: 'hidden' },
  badgeHot: { backgroundColor: '#FEE2E2', color: Brand.red },
  badgeWarn: { backgroundColor: '#FEF3C7', color: '#92400E' },
});
