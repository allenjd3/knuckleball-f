import { CameraView, useCameraPermissions } from 'expo-camera';
import * as Haptics from 'expo-haptics';
import { router, useFocusEffect } from 'expo-router';
import { SymbolView } from 'expo-symbols';
import { useCallback, useRef, useState } from 'react';
import { Alert, FlatList, Modal, Pressable, StyleSheet, View } from 'react-native';
import { SafeAreaView } from 'react-native-safe-area-context';

import { ScanFeedRow } from '@/components/scanner/ScanFeedRow';
import { Text, TextInput } from '@/components/ui/Text';
import { ToggleButton } from '@/components/ui/ToggleButton';
import { Brand } from '@/constants/Colors';
import { Fonts } from '@/constants/Fonts';
import { useAuth } from '@/lib/auth/AuthContext';
import { useScanQueue } from '@/lib/scanner/useScanQueue';

/**
 * Rapid-fire desk scanner: shoot card after card while uploads run in the
 * background and results stream into the feed below the viewfinder.
 */
export default function ScannerScreen() {
  const { user, refreshUser } = useAuth();
  const [permission, requestPermission] = useCameraPermissions();
  const camera = useRef<CameraView>(null);
  const [capturing, setCapturing] = useState(false);
  const [storageLocation, setStorageLocation] = useState<string | null>(null);
  const [editingLocation, setEditingLocation] = useState(false);
  const [locationDraft, setLocationDraft] = useState('');
  const [autoAddToSet, setAutoAddToSet] = useState(true);
  const [isSigned, setIsSigned] = useState(false);
  const [remainingScans, setRemainingScans] = useState<number | null>(user?.remaining_free_scans ?? null);

  const onRemainingScans = useCallback(
    (remaining: number | null) => {
      setRemainingScans(remaining);
      if (remaining === 0) refreshUser();
    },
    [refreshUser],
  );

  const { items, stats, enqueue, retry, changeStatus, refreshCards, clearFinished } = useScanQueue(onRemainingScans);

  useFocusEffect(
    useCallback(() => {
      refreshCards();
    }, [refreshCards]),
  );

  const capture = useCallback(async () => {
    if (!camera.current || capturing) return;
    setCapturing(true);
    try {
      Haptics.selectionAsync().catch(() => undefined);
      const photo = await camera.current.takePictureAsync({ quality: 0.85, shutterSound: false });
      if (photo?.uri) enqueue(photo.uri, storageLocation, autoAddToSet, isSigned);
    } catch {
      Haptics.notificationAsync(Haptics.NotificationFeedbackType.Error).catch(() => undefined);
      Alert.alert('Camera not ready', 'Give the camera a moment to focus, then try again.');
    } finally {
      setCapturing(false);
    }
  }, [autoAddToSet, capturing, enqueue, isSigned, storageLocation]);

  if (!permission) {
    return <View style={styles.black} />;
  }

  if (!permission.granted) {
    return (
      <SafeAreaView style={[styles.black, styles.center]}>
        <Text style={styles.permissionTitle}>Camera access needed</Text>
        <Text style={styles.permissionText}>Knuckleball uses the camera to identify cards as you scan them.</Text>
        <Pressable accessibilityRole="button" style={styles.permissionButton} onPress={requestPermission}>
          <Text style={styles.permissionButtonText}>Allow camera</Text>
        </Pressable>
      </SafeAreaView>
    );
  }

  const outOfScans = remainingScans === 0 && !user?.is_pro;

  return (
    <View style={styles.black}>
      <CameraView ref={camera} style={StyleSheet.absoluteFill} facing="back" animateShutter={false} />

      <SafeAreaView edges={['top']} style={styles.topBar}>
        <Pressable
          accessibilityRole="button"
          accessibilityLabel="Set storage location for this session"
          style={[styles.pill, storageLocation ? styles.pillLocked : null]}
          onPress={() => {
            setLocationDraft(storageLocation ?? '');
            setEditingLocation(true);
          }}>
          {storageLocation && <SymbolView name={{ ios: 'lock.fill', android: 'lock', web: 'lock' }} tintColor="#fff" size={14} />}
          <Text style={styles.pillText} numberOfLines={1}>
            {storageLocation ?? 'Set storage location'}
          </Text>
        </Pressable>
        <View style={styles.toggle}>
          <ToggleButton label="Auto-Add to Set" value={autoAddToSet} onChange={setAutoAddToSet} onDark />
          <ToggleButton label="Signed" value={isSigned} onChange={setIsSigned} onDark accessibilityLabel="Scanning signed cards" />
        </View>
      </SafeAreaView>

      <View style={styles.statusRow} pointerEvents="none">
        <Text style={styles.statusText}>
          {stats.pending > 0 ? `${stats.pending} uploading · ` : ''}
          {stats.done} scanned
          {!user?.is_pro && remainingScans !== null ? ` · ${remainingScans} free left` : ''}
        </Text>
      </View>

      <View style={styles.shutterRow}>
        {outOfScans ? (
          <Pressable accessibilityRole="button" style={styles.upgrade} onPress={() => router.push('/profile?upgrade=1')}>
            <Text style={styles.upgradeText}>Free scans used — Go Pro for unlimited</Text>
          </Pressable>
        ) : (
          <Pressable
            accessibilityRole="button"
            accessibilityLabel="Scan card"
            onPress={capture}
            style={({ pressed }) => [styles.shutter, pressed && { transform: [{ scale: 0.94 }] }]}>
            <View style={styles.shutterInner} />
          </Pressable>
        )}
      </View>

      <View style={styles.feed}>
        <View style={styles.feedHeader}>
          <Text style={styles.feedTitle}>Live feed</Text>
          {stats.done > 0 && (
            <Pressable accessibilityRole="button" onPress={clearFinished}>
              <Text style={styles.feedAction}>Clear done</Text>
            </Pressable>
          )}
        </View>
        <FlatList
          data={items}
          keyExtractor={(item) => item.id}
          renderItem={({ item }) => <ScanFeedRow item={item} onRetry={retry} onChangeStatus={changeStatus} />}
          ListEmptyComponent={<Text style={styles.feedEmpty}>Line up a card and tap the shutter. Keep going — uploads run in the background.</Text>}
        />
      </View>

      <Modal visible={editingLocation} transparent animationType="fade" onRequestClose={() => setEditingLocation(false)}>
        <View style={styles.modalBackdrop}>
          <View style={styles.modalCard}>
            <Text style={styles.modalTitle}>Storage location</Text>
            <Text style={styles.modalHint}>Every card scanned this session is filed here, e.g. “Box 2, Row 1”.</Text>
            <TextInput autoFocus style={styles.modalInput} value={locationDraft} onChangeText={setLocationDraft} placeholder="Box 2, Row 1" />
            <View style={styles.modalActions}>
              <Pressable
                onPress={() => {
                  setStorageLocation(null);
                  setEditingLocation(false);
                }}>
                <Text style={styles.modalSecondary}>Clear</Text>
              </Pressable>
              <Pressable
                onPress={() => {
                  setStorageLocation(locationDraft.trim() || null);
                  setEditingLocation(false);
                }}>
                <Text style={styles.modalPrimary}>Lock location</Text>
              </Pressable>
            </View>
          </View>
        </View>
      </Modal>
    </View>
  );
}

const styles = StyleSheet.create({
  black: { flex: 1, backgroundColor: '#000' },
  center: { alignItems: 'center', justifyContent: 'center', padding: 32 },
  permissionTitle: { color: '#fff', fontSize: 22, fontFamily: Fonts.display, letterSpacing: 2 },
  permissionText: { color: 'rgba(255,255,255,0.7)', textAlign: 'center', marginTop: 8 },
  permissionButton: { marginTop: 20, backgroundColor: Brand.red, borderRadius: 999, paddingHorizontal: 24, paddingVertical: 12 },
  permissionButtonText: { color: '#fff', fontWeight: '700' },
  topBar: { flexDirection: 'row', gap: 8, paddingHorizontal: 12, paddingTop: 8 },
  pill: { flexShrink: 1, flexDirection: 'row', alignItems: 'center', gap: 6, backgroundColor: 'rgba(0,0,0,0.55)', borderRadius: 999, paddingHorizontal: 14, paddingVertical: 8, marginTop: 4 },
  pillLocked: { backgroundColor: 'rgba(0,0,0,0.55)', borderWidth: 1, borderColor: 'rgba(255,255,255,0.35)' },
  pillText: { color: '#fff', fontWeight: '700', fontSize: 13 },
  toggle: { marginLeft: 'auto', marginTop: 4, alignItems: 'flex-end', gap: 6 },
  statusRow: { position: 'absolute', top: '44%', left: 0, right: 0, alignItems: 'center' },
  statusText: { color: '#fff', backgroundColor: 'rgba(0,0,0,0.45)', paddingHorizontal: 12, paddingVertical: 4, borderRadius: 999, overflow: 'hidden', fontSize: 12, fontWeight: '600' },
  shutterRow: { position: 'absolute', bottom: '38%', left: 0, right: 0, alignItems: 'center' },
  shutter: { width: 76, height: 76, borderRadius: 38, borderWidth: 4, borderColor: '#fff', alignItems: 'center', justifyContent: 'center' },
  shutterInner: { width: 58, height: 58, borderRadius: 29, backgroundColor: '#fff' },
  upgrade: { backgroundColor: Brand.red, borderRadius: 999, paddingHorizontal: 20, paddingVertical: 12 },
  upgradeText: { color: '#fff', fontWeight: '800' },
  feed: { position: 'absolute', left: 0, right: 0, bottom: 0, height: '34%', backgroundColor: 'rgba(17,24,39,0.92)', borderTopLeftRadius: 16, borderTopRightRadius: 16 },
  feedHeader: { flexDirection: 'row', justifyContent: 'space-between', alignItems: 'center', paddingHorizontal: 12, paddingTop: 10, paddingBottom: 4 },
  feedTitle: { color: 'rgba(255,255,255,0.6)', fontSize: 13, fontFamily: Fonts.display, letterSpacing: 3, textTransform: 'uppercase' },
  feedAction: { color: '#fff', fontSize: 12, fontWeight: '700' },
  feedEmpty: { color: 'rgba(255,255,255,0.6)', fontSize: 13, padding: 16, textAlign: 'center' },
  modalBackdrop: { flex: 1, backgroundColor: 'rgba(0,0,0,0.5)', justifyContent: 'center', padding: 24 },
  modalCard: { backgroundColor: '#fff', borderRadius: 16, padding: 20 },
  modalTitle: { fontSize: 18, fontFamily: Fonts.display, letterSpacing: 2 },
  modalHint: { fontSize: 13, color: Brand.muted, marginTop: 4 },
  modalInput: { borderWidth: 1, borderColor: Brand.border, borderRadius: 10, paddingHorizontal: 12, paddingVertical: 10, marginTop: 14, fontSize: 16 },
  modalActions: { flexDirection: 'row', justifyContent: 'flex-end', gap: 24, marginTop: 18 },
  modalSecondary: { color: Brand.muted, fontWeight: '600', fontSize: 15 },
  modalPrimary: { color: Brand.red, fontWeight: '800', fontSize: 15 },
});
