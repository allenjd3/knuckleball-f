import { CameraView, useCameraPermissions } from 'expo-camera';
import * as ImagePicker from 'expo-image-picker';
import { useRef, useState } from 'react';
import { ActivityIndicator, Image, KeyboardAvoidingView, Modal, Platform, Pressable, ScrollView, StyleSheet, View } from 'react-native';
import { SafeAreaProvider, SafeAreaView } from 'react-native-safe-area-context';

import { changesBetween, type Form, formFor, SPORTS } from '@/components/collection/CardEditSheet';
import { Chip } from '@/components/ui/Chip';
import { Text, TextInput } from '@/components/ui/Text';
import { Brand } from '@/constants/Colors';
import { Fonts } from '@/constants/Fonts';
import { api } from '@/lib/api';
import type { UserCard } from '@/lib/api/types';

/**
 * Opens when a member marks a card Signed: asks for a photo of the signed card
 * and a check of the card details, then saves it all with the new status.
 */
export function ReturnSheet({ card, onSaved, onClose }: { card: UserCard | null; onSaved: (card: UserCard) => void; onClose: () => void }) {
  return (
    <Modal visible={card !== null} animationType="slide" onRequestClose={onClose}>
      <SafeAreaProvider>{card ? <ReturnForm key={card.id} card={card} onSaved={onSaved} onClose={onClose} /> : null}</SafeAreaProvider>
    </Modal>
  );
}

function ReturnForm({ card, onSaved, onClose }: { card: UserCard; onSaved: (card: UserCard) => void; onClose: () => void }) {
  const [initial] = useState(() => formFor(card));
  const [form, setForm] = useState(initial);
  const [photoUri, setPhotoUri] = useState<string | null>(null);
  const [shooting, setShooting] = useState(false);
  const [error, setError] = useState<string | null>(null);
  const [busy, setBusy] = useState(false);

  const cameBackInTheMail = card.ttm_status === 'sent';

  const set = (key: keyof Form) => (value: string) => {
    setForm((current) => ({ ...current, [key]: value }));
    setError(null);
  };

  async function save(withDetails: boolean) {
    const changes = withDetails ? changesBetween(initial, form) : {};
    if (Object.values(changes).some((value) => typeof value === 'number' && !Number.isFinite(value))) {
      return setError('Enter numbers only for the year.');
    }

    setBusy(true);
    try {
      onSaved(await api.collection.logReturn(card.id, { photoUri: withDetails ? photoUri : null, changes }));
      onClose();
    } catch (reason) {
      setError(reason instanceof Error ? reason.message : 'Could not save. Please try again.');
      setBusy(false);
    }
  }

  async function chooseFromLibrary() {
    const result = await ImagePicker.launchImageLibraryAsync({ mediaTypes: ['images'], quality: 0.85 });
    if (!result.canceled && result.assets[0]?.uri) {
      setPhotoUri(result.assets[0].uri);
    }
  }

  if (shooting) {
    return <SignedCardCamera onTaken={(uri) => {
          setPhotoUri(uri);
          setShooting(false);
        }} onCancel={() => setShooting(false)} />;
  }

  const field = (key: 'player_name' | 'year' | 'brand' | 'set_name' | 'card_number' | 'parallel', label: string, options: { placeholder?: string; keyboard?: 'number-pad' } = {}) => (
    <View style={styles.field}>
      <Text style={styles.label}>{label}</Text>
      <TextInput
        style={styles.input}
        value={form[key]}
        onChangeText={set(key)}
        placeholder={options.placeholder}
        keyboardType={options.keyboard ?? 'default'}
        accessibilityLabel={label}
      />
    </View>
  );

  return (
    <SafeAreaView style={styles.screen}>
      <View style={styles.header}>
        <Pressable accessibilityRole="button" onPress={onClose} disabled={busy} hitSlop={10}>
          <Text style={styles.cancel}>Cancel</Text>
        </Pressable>
        <Text style={styles.title}>{cameBackInTheMail ? 'Log your return' : 'Signed card'}</Text>
        <View style={styles.headerSpacer} />
      </View>
      <KeyboardAvoidingView behavior={Platform.OS === 'ios' ? 'padding' : undefined} style={{ flex: 1 }}>
        <ScrollView contentContainerStyle={styles.content} keyboardShouldPersistTaps="handled">
          <Text style={styles.intro}>
            {cameBackInTheMail ? `${card.player_name} came through! ` : ''}Add a photo of the signed card and check the details.
          </Text>

          <Text style={styles.label}>Photo of the signed card</Text>
          {photoUri ? (
            <View>
              <Image source={{ uri: photoUri }} style={styles.photo} resizeMode="contain" accessibilityLabel="Photo of the signed card" />
              <View style={styles.photoActions}>
                <Pressable accessibilityRole="button" style={styles.retake} onPress={() => setShooting(true)} disabled={busy}>
                  <Text style={styles.link}>Retake photo</Text>
                </Pressable>
                <Pressable accessibilityRole="button" style={styles.retake} onPress={chooseFromLibrary} disabled={busy}>
                  <Text style={styles.link}>Choose another</Text>
                </Pressable>
              </View>
            </View>
          ) : (
            <View style={styles.photoActions}>
              <Pressable accessibilityRole="button" style={styles.photoPrompt} onPress={() => setShooting(true)} disabled={busy}>
                <Text style={styles.photoPromptTitle}>Take photo</Text>
                <Text style={styles.hint}>Lay the card flat in good light.</Text>
              </Pressable>
              <Pressable accessibilityRole="button" style={styles.photoPrompt} onPress={chooseFromLibrary} disabled={busy}>
                <Text style={styles.photoPromptTitle}>Choose from library</Text>
                <Text style={styles.hint}>Already took one? Pick it here.</Text>
              </Pressable>
            </View>
          )}

          <Text style={styles.section}>Card info</Text>
          {error && <Text style={styles.error}>{error}</Text>}
          {field('player_name', 'Player')}
          <View style={styles.row}>
            {field('year', 'Year', { keyboard: 'number-pad', placeholder: '1985' })}
            {field('brand', 'Brand', { placeholder: 'Topps' })}
          </View>
          {field('set_name', 'Set', { placeholder: 'Base Set' })}
          <Text style={styles.label}>Sport</Text>
          <View style={styles.chips}>
            {[...new Set([...SPORTS, ...(initial.sport ? [initial.sport] : [])])].map((sport) => (
              <Chip
                key={sport}
                label={sport === 'mma' ? 'MMA' : sport.charAt(0).toUpperCase() + sport.slice(1)}
                active={form.sport === sport}
                onPress={() => setForm((current) => ({ ...current, sport }))}
              />
            ))}
          </View>
          <View style={styles.row}>
            {field('card_number', 'Card number')}
            {field('parallel', 'Parallel', { placeholder: 'Base' })}
          </View>

          <Pressable accessibilityRole="button" style={styles.primary} onPress={() => save(true)} disabled={busy}>
            {busy ? <ActivityIndicator color="#fff" /> : <Text style={styles.primaryText}>{cameBackInTheMail ? 'Log return' : 'Mark signed'}</Text>}
          </Pressable>
          <Pressable accessibilityRole="button" style={styles.skip} onPress={() => save(false)} disabled={busy}>
            <Text style={styles.skipText}>Skip for now, just mark it signed</Text>
          </Pressable>
        </ScrollView>
      </KeyboardAvoidingView>
    </SafeAreaView>
  );
}

function SignedCardCamera({ onTaken, onCancel }: { onTaken: (uri: string) => void; onCancel: () => void }) {
  const [permission, requestPermission] = useCameraPermissions();
  const camera = useRef<CameraView>(null);
  const [capturing, setCapturing] = useState(false);

  async function capture() {
    if (!camera.current || capturing) return;
    setCapturing(true);
    try {
      const photo = await camera.current.takePictureAsync({ quality: 0.85, shutterSound: false });
      if (photo?.uri) onTaken(photo.uri);
    } finally {
      setCapturing(false);
    }
  }

  if (!permission) {
    return <View style={styles.cameraScreen} />;
  }

  if (!permission.granted) {
    return (
      <SafeAreaView style={[styles.cameraScreen, styles.center]}>
        <Text style={styles.cameraTitle}>Camera access needed</Text>
        <Text style={styles.cameraText}>Knuckleball uses the camera to photograph your signed card.</Text>
        <Pressable accessibilityRole="button" style={styles.cameraButton} onPress={requestPermission}>
          <Text style={styles.cameraButtonText}>Allow camera</Text>
        </Pressable>
        <Pressable accessibilityRole="button" style={styles.retake} onPress={onCancel}>
          <Text style={styles.cameraText}>Not now</Text>
        </Pressable>
      </SafeAreaView>
    );
  }

  return (
    <View style={styles.cameraScreen}>
      <CameraView ref={camera} style={StyleSheet.absoluteFill} facing="back" animateShutter={false} />
      <SafeAreaView style={styles.cameraControls} edges={['bottom']}>
        <Pressable accessibilityRole="button" onPress={onCancel} hitSlop={10}>
          <Text style={styles.cameraCancel}>Cancel</Text>
        </Pressable>
        <Pressable accessibilityRole="button" accessibilityLabel="Take photo" style={styles.shutter} onPress={capture} disabled={capturing}>
          {capturing ? <ActivityIndicator color={Brand.red} /> : null}
        </Pressable>
        <View style={styles.headerSpacer} />
      </SafeAreaView>
    </View>
  );
}

const styles = StyleSheet.create({
  screen: { flex: 1, backgroundColor: Brand.surface },
  header: { flexDirection: 'row', alignItems: 'center', justifyContent: 'space-between', paddingHorizontal: 16, paddingVertical: 12, borderBottomWidth: StyleSheet.hairlineWidth, borderBottomColor: Brand.border },
  headerSpacer: { width: 50 },
  title: { fontSize: 18, fontFamily: Fonts.display, letterSpacing: 2, color: Brand.ink },
  cancel: { fontSize: 15, color: Brand.muted, width: 50 },
  content: { padding: 16, paddingBottom: 48 },
  intro: { fontSize: 15, color: Brand.ink, lineHeight: 21 },
  section: { fontSize: 16, fontFamily: Fonts.display, letterSpacing: 1.5, color: Brand.ink, marginTop: 24 },
  row: { flexDirection: 'row', gap: 12 },
  field: { flex: 1 },
  label: { fontSize: 12, fontWeight: '600', color: Brand.ink, marginTop: 14, marginBottom: 6 },
  input: { borderWidth: 1, borderColor: Brand.border, borderRadius: 10, paddingHorizontal: 12, paddingVertical: 11, fontSize: 16, color: Brand.ink },
  chips: { flexDirection: 'row', flexWrap: 'wrap', gap: 8 },
  photoActions: { flexDirection: 'row', gap: 10, justifyContent: 'center' },
  photoPrompt: { flex: 1, paddingHorizontal: 8, borderWidth: 1.5, borderStyle: 'dashed', borderColor: Brand.red, borderRadius: 12, paddingVertical: 28, alignItems: 'center', backgroundColor: '#FEF2F2' },
  photoPromptTitle: { fontSize: 15, textAlign: 'center', fontWeight: '700', color: Brand.red },
  photo: { width: '100%', height: 300, borderRadius: 12, backgroundColor: Brand.missing },
  retake: { paddingVertical: 10, alignItems: 'center' },
  link: { color: Brand.red, fontWeight: '600' },
  hint: { fontSize: 12, color: Brand.muted, marginTop: 4, textAlign: 'center' },
  error: { color: Brand.danger, fontSize: 13, marginTop: 8 },
  primary: { marginTop: 24, backgroundColor: Brand.red, borderRadius: 10, paddingVertical: 14, alignItems: 'center' },
  primaryText: { color: '#fff', fontWeight: '700', fontSize: 16 },
  skip: { marginTop: 8, paddingVertical: 14, alignItems: 'center' },
  skipText: { color: Brand.muted, fontWeight: '600' },
  cameraScreen: { flex: 1, backgroundColor: '#000' },
  center: { alignItems: 'center', justifyContent: 'center', padding: 24 },
  cameraTitle: { color: '#fff', fontSize: 22, fontFamily: Fonts.display, letterSpacing: 2 },
  cameraText: { color: 'rgba(255,255,255,0.7)', textAlign: 'center', marginTop: 8 },
  cameraButton: { marginTop: 20, backgroundColor: Brand.red, borderRadius: 999, paddingHorizontal: 24, paddingVertical: 12 },
  cameraButtonText: { color: '#fff', fontWeight: '700' },
  cameraCancel: { color: '#fff', fontWeight: '700', width: 50 },
  cameraControls: { position: 'absolute', left: 0, right: 0, bottom: 0, flexDirection: 'row', alignItems: 'center', justifyContent: 'space-between', paddingHorizontal: 24, paddingBottom: 24 },
  shutter: { width: 72, height: 72, borderRadius: 36, backgroundColor: '#fff', borderWidth: 4, borderColor: 'rgba(255,255,255,0.5)', alignItems: 'center', justifyContent: 'center' },
});
