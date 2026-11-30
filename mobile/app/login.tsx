import { useState } from 'react';
import { ActivityIndicator, KeyboardAvoidingView, Platform, Pressable, StyleSheet, View } from 'react-native';
import { Text, TextInput } from '@/components/ui/Text';
import { SafeAreaView } from 'react-native-safe-area-context';

import { Brand } from '@/constants/Colors';
import { Fonts } from '@/constants/Fonts';
import { ApiError } from '@/lib/api';
import { useAuth } from '@/lib/auth/AuthContext';

export default function LoginScreen() {
  const { signIn } = useAuth();
  const [email, setEmail] = useState('');
  const [password, setPassword] = useState('');
  const [code, setCode] = useState('');
  const [needsCode, setNeedsCode] = useState(false);
  const [error, setError] = useState<string | null>(null);
  const [submitting, setSubmitting] = useState(false);

  async function submit() {
    setSubmitting(true);
    setError(null);
    try {
      await signIn(email.trim(), password, needsCode ? code.trim() : undefined);
    } catch (caught) {
      if (caught instanceof ApiError && caught.body?.two_factor_required) {
        setNeedsCode(true);
        setError('Enter the code from your authenticator app.');
      } else if (caught instanceof ApiError) {
        setError(Object.values(caught.validationErrors)[0]?.[0] ?? caught.message);
      } else {
        setError('Could not reach Knuckleball. Check your connection and try again.');
      }
    } finally {
      setSubmitting(false);
    }
  }

  return (
    <SafeAreaView style={styles.safe}>
      <KeyboardAvoidingView behavior={Platform.OS === 'ios' ? 'padding' : undefined} style={styles.container}>
        <Text style={styles.logo}>Knuckleball</Text>
        <Text style={styles.tagline}>Scan, track and mail your TTM collection.</Text>

        <View style={styles.form}>
          <TextInput
            style={styles.input}
            placeholder="Email"
            autoCapitalize="none"
            autoComplete="email"
            keyboardType="email-address"
            textContentType="username"
            value={email}
            onChangeText={setEmail}
          />
          <TextInput
            style={styles.input}
            placeholder="Password"
            secureTextEntry
            autoComplete="password"
            textContentType="password"
            value={password}
            onChangeText={setPassword}
            onSubmitEditing={submit}
          />
          {needsCode && (
            <TextInput
              style={styles.input}
              placeholder="Two-factor code"
              keyboardType="number-pad"
              textContentType="oneTimeCode"
              value={code}
              onChangeText={setCode}
            />
          )}
          {error && <Text style={styles.error}>{error}</Text>}
          <Pressable accessibilityRole="button" style={[styles.button, submitting && styles.buttonDisabled]} onPress={submit} disabled={submitting}>
            {submitting ? <ActivityIndicator color="#fff" /> : <Text style={styles.buttonText}>Sign in</Text>}
          </Pressable>
        </View>
        <Text style={styles.footnote}>Use the same account as knuckleball.app.</Text>
      </KeyboardAvoidingView>
    </SafeAreaView>
  );
}

const styles = StyleSheet.create({
  safe: { flex: 1, backgroundColor: Brand.surface },
  container: { flex: 1, justifyContent: 'center', padding: 24 },
  logo: { fontSize: 38, color: Brand.red, fontFamily: Fonts.display, textAlign: 'center' },
  tagline: { fontSize: 14, color: Brand.muted, textAlign: 'center', marginTop: 6 },
  form: { marginTop: 32, gap: 12 },
  input: { borderWidth: 1, borderColor: Brand.border, borderRadius: 10, paddingHorizontal: 14, paddingVertical: 12, fontSize: 16, backgroundColor: '#fff' },
  error: { color: Brand.danger, fontSize: 13 },
  button: { backgroundColor: Brand.red, borderRadius: 10, paddingVertical: 14, alignItems: 'center' },
  buttonDisabled: { opacity: 0.7 },
  buttonText: { color: '#fff', fontWeight: '700', fontSize: 16 },
  footnote: { fontSize: 12, color: Brand.muted, textAlign: 'center', marginTop: 24 },
});
