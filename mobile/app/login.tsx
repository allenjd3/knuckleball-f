import { useState } from 'react';
import { ActivityIndicator, KeyboardAvoidingView, Platform, Pressable, StyleSheet, View } from 'react-native';
import { SafeAreaView } from 'react-native-safe-area-context';
import { Link } from 'expo-router';
import { StatusBar } from 'expo-status-bar';
import * as WebBrowser from 'expo-web-browser';

import { SocialButtons } from '@/components/auth/SocialButtons';
import { Text, TextInput } from '@/components/ui/Text';
import { Brand } from '@/constants/Colors';
import { Fonts } from '@/constants/Fonts';
import { ApiError, NetworkError } from '@/lib/api';
import { API_URL } from '@/lib/config';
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
      } else if (caught instanceof NetworkError) {
        setError(caught.message);
      } else {
        setError('Something went wrong. Please try again.');
      }
    } finally {
      setSubmitting(false);
    }
  }

  return (
    <SafeAreaView style={styles.safe}>
      <StatusBar style="light" />
      <KeyboardAvoidingView behavior={Platform.OS === 'ios' ? 'padding' : undefined} style={styles.container}>
        <Text style={styles.logo}>Knuckleball</Text>
        <Text style={styles.tagline}>Scan, track and mail your TTM collection.</Text>

        <SocialButtons onError={setError} />

        <View style={styles.form}>
          <TextInput
            style={styles.input}
            placeholder="Email"
            placeholderTextColor="rgba(255,255,255,0.7)"
            selectionColor="#fff"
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
            placeholderTextColor="rgba(255,255,255,0.7)"
            selectionColor="#fff"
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
              placeholderTextColor="rgba(255,255,255,0.7)"
              selectionColor="#fff"
              keyboardType="number-pad"
              textContentType="oneTimeCode"
              value={code}
              onChangeText={setCode}
            />
          )}
          {error && <Text style={styles.error}>{error}</Text>}
          <Pressable accessibilityRole="button" style={[styles.button, submitting && styles.buttonDisabled]} onPress={submit} disabled={submitting}>
            {submitting ? <ActivityIndicator color={Brand.red} /> : <Text style={styles.buttonText}>Sign in</Text>}
          </Pressable>
        </View>
        <View style={styles.links}>
          <Link href="/register" asChild>
            <Pressable accessibilityRole="link">
              <Text style={styles.linkText}>New here? Create an account</Text>
            </Pressable>
          </Link>
          <Pressable accessibilityRole="link" onPress={() => WebBrowser.openBrowserAsync(`${API_URL}/forgot-password`)}>
            <Text style={styles.linkTextMuted}>Forgot password?</Text>
          </Pressable>
        </View>
        <Text style={styles.footnote}>Use the same account as knuckleball.app.</Text>
        {__DEV__ && <Text style={styles.devServer}>Server: {API_URL}</Text>}
      </KeyboardAvoidingView>
    </SafeAreaView>
  );
}

const styles = StyleSheet.create({
  safe: { flex: 1, backgroundColor: Brand.red },
  container: { flex: 1, justifyContent: 'center', padding: 24 },
  logo: { fontSize: 40, color: '#fff', fontFamily: Fonts.display, textAlign: 'center' },
  tagline: { fontSize: 14, color: 'rgba(255,255,255,0.85)', textAlign: 'center', marginTop: 6 },
  form: { marginTop: 32, gap: 12 },
  input: {
    borderWidth: 1,
    borderColor: 'rgba(255,255,255,0.55)',
    borderRadius: 10,
    paddingHorizontal: 14,
    paddingVertical: 12,
    fontSize: 16,
    color: '#fff',
    backgroundColor: 'rgba(255,255,255,0.12)',
  },
  error: { color: '#fff', fontSize: 13, fontWeight: '600', backgroundColor: 'rgba(0,0,0,0.18)', padding: 10, borderRadius: 8, overflow: 'hidden' },
  button: { backgroundColor: '#fff', borderRadius: 10, paddingVertical: 14, alignItems: 'center' },
  buttonDisabled: { opacity: 0.8 },
  buttonText: { color: Brand.red, fontWeight: '700', fontSize: 16 },
  footnote: { fontSize: 12, color: 'rgba(255,255,255,0.8)', textAlign: 'center', marginTop: 16 },
  links: { alignItems: 'center', gap: 12, marginTop: 20 },
  linkText: { color: '#fff', fontWeight: '700', fontSize: 15, textDecorationLine: 'underline' },
  linkTextMuted: { color: 'rgba(255,255,255,0.85)', fontSize: 14 },
  devServer: { fontSize: 11, color: 'rgba(255,255,255,0.65)', textAlign: 'center', marginTop: 8 },
});
