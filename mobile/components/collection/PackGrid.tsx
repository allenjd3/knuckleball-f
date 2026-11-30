import { SymbolView } from 'expo-symbols';
import { Link } from 'expo-router';
import type { ReactElement } from 'react';
import { FlatList, Image, Pressable, RefreshControl, StyleSheet, View } from 'react-native';

import { Text } from '@/components/ui/Text';
import { Brand } from '@/constants/Colors';
import type { Pack } from '@/lib/api/types';

/**
 * Three-column pack cover grid, matching the profile Packs tab on knuckleball.app.
 */
export function PackGrid({
  packs,
  loading,
  onRefresh,
  onCopy,
  header,
  action,
  empty,
}: {
  packs: Pack[];
  loading: boolean;
  onRefresh: () => void;
  onCopy?: (pack: Pack) => void;
  header?: ReactElement;
  action?: { label: string; onPress: () => void };
  empty?: ReactElement;
}) {
  return (
    <FlatList
      data={packs}
      keyExtractor={(pack) => String(pack.id)}
      numColumns={3}
      columnWrapperStyle={styles.row}
      contentContainerStyle={styles.content}
      refreshControl={<RefreshControl refreshing={loading} onRefresh={onRefresh} />}
      ListHeaderComponent={
        <View>
          {header}
          <View style={styles.countRow}>
            <Text style={styles.count}>
              {packs.length} {packs.length === 1 ? 'Pack' : 'Packs'}
            </Text>
            {action && (
              <Pressable accessibilityRole="link" onPress={action.onPress}>
                <Text style={styles.action}>{action.label}</Text>
              </Pressable>
            )}
          </View>
        </View>
      }
      renderItem={({ item }) => <PackCard pack={item} onCopy={onCopy} />}
      ListEmptyComponent={loading ? undefined : empty}
    />
  );
}

function PackCard({ pack, onCopy }: { pack: Pack; onCopy?: (pack: Pack) => void }) {
  const players = pack.players_count ?? 0;

  return (
    <View style={styles.cell}>
      <Link href={{ pathname: '/packs/[id]', params: { id: String(pack.id) } }} asChild>
        <Pressable accessibilityRole="link" accessibilityLabel={`${pack.title}, ${players} players`}>
          <View style={styles.cover}>
            {pack.cover_image_url ? (
              <Image source={{ uri: pack.cover_image_url }} style={styles.coverImage} resizeMode="cover" />
            ) : (
              <View style={styles.placeholder}>
                <SymbolView name={{ ios: 'rectangle.stack.person.crop', android: 'recent_actors', web: 'recent_actors' }} tintColor="#9CA3AF" size={28} />
                <Text style={styles.placeholderText} numberOfLines={3}>
                  {pack.title}
                </Text>
              </View>
            )}
          </View>
          <Text style={styles.name} numberOfLines={1}>
            {pack.title}
          </Text>
          <Text style={styles.meta}>
            {players} {players === 1 ? 'player' : 'players'}
          </Text>
        </Pressable>
      </Link>
      {onCopy && !pack.is_mine && (
        <Pressable accessibilityRole="button" onPress={() => onCopy(pack)}>
          <Text style={styles.copy}>Copy to my profile</Text>
        </Pressable>
      )}
    </View>
  );
}

const styles = StyleSheet.create({
  content: { paddingHorizontal: 16, paddingBottom: 32 },
  row: { gap: 12 },
  countRow: { flexDirection: 'row', justifyContent: 'space-between', alignItems: 'center', paddingTop: 20, paddingBottom: 16 },
  count: { fontSize: 15, color: Brand.muted, letterSpacing: 3, textTransform: 'uppercase', fontWeight: '500' },
  action: { fontSize: 15, color: Brand.muted, textDecorationLine: 'underline' },
  cell: { flex: 1 / 3, marginBottom: 20 },
  cover: { aspectRatio: 2 / 3, borderRadius: 8, overflow: 'hidden', backgroundColor: '#F3F4F6' },
  coverImage: { width: '100%', height: '100%' },
  placeholder: { flex: 1, alignItems: 'center', justifyContent: 'center', padding: 8, gap: 6 },
  placeholderText: { fontSize: 13, color: '#9CA3AF', textAlign: 'center' },
  name: { fontSize: 14, fontWeight: '500', color: Brand.ink, marginTop: 6 },
  meta: { fontSize: 13, color: '#9CA3AF', marginTop: 1 },
  copy: { fontSize: 12, color: '#9CA3AF', textDecorationLine: 'underline', marginTop: 2 },
});
