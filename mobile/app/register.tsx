import { router } from 'expo-router';
import { StatusBar } from 'expo-status-bar';
import { useState } from 'react';
import { ActivityIndicator, KeyboardAvoidingView, Platform, Pressable, ScrollView, StyleSheet, View } from 'react-native';
import { SafeAreaView } from 'react-native-safe-area-context';

import { SocialButtons } from '@/components/auth/SocialButtons';
import { Text, TextInput } from '@/components/ui/Text';
import { Brand } from '@/constants/Colors';
import { Fonts } from '@/constants/Fonts';
import { ApiError, NetworkError } from '@/lib/api';
import { useAuth } from '@/lib/auth/AuthContext';

export default function RegisterScreen() {
  const { signUp } = useAuth();
  const [name, setName] = useState('');
  const [email, setEmail] = useState('');
  const [password, setPassword] = useState('');
  const [confirmation, setConfirmation] = useState('');
  const [errors, setErrors] = useState<Record<string, string>>({});
  const [error, setError] = useState<string | null>(null);
  const [submitting, setSubmitting] = useState(false);

  async function submit() {
    setError(null);
    setErrors({});

    if (password !== confirmation) {
      setErrors({ password: "Those passwords don't match." });
      return;
    }

    setSubmitting(true);
    try {
      await signUp(name.trim(), email.trim(), password, confirmation);
    } catch (caught) {
      if (caught instanceof ApiError && Object.keys(caught.validationErrors).length) {
        setErrors(Object.fromEntries(Object.entries(caught.validationErrors).map(([field, messages]) => [field, messages[0]])));
      } else if (caught instanceof ApiError && caught.status === 429) {
        setError('Too many sign-ups from this network. Please try again later.');
      } else if (caught instanceof ApiError || caught instanceof NetworkError) {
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
      <KeyboardAvoidingView behavior={Platform.OS === 'ios' ? 'padding' : undefined} style={{ flex: 1 }}>
        <ScrollView contentContainerStyle={styles.container} keyboardShouldPersistTaps="handled">
          <Text style={styles.logo}>Knuckleball</Text>
          <Text style={styles.tagline}>Create your free account. Your login works on knuckleball.app too.</Text>

          <SocialButtons onError={setError} />

          <View style={styles.form}>
            <Field label="Name" error={errors.name}>
              <TextInput style={styles.input} placeholder="Your name" placeholderTextColor="rgba(255,255,255,0.7)" selectionColor="#fff" autoComplete="name" textContentType="name" value={name} onChangeText={setName} />
            </Field>
            <Field label="Email" error={errors.email}>
              <TextInput
                style={styles.input}
                placeholder="you@example.com"
                placeholderTextColor="rgba(255,255,255,0.7)"
                selectionColor="#fff"
                autoCapitalize="none"
                autoComplete="email"
                keyboardType="email-address"
                textContentType="emailAddress"
                value={email}
                onChangeText={setEmail}
              />
            </Field>
            <Field label="Password" error={errors.password}>
              <TextInput style={styles.input} placeholder="8 or more, with a number" placeholderTextColor="rgba(255,255,255,0.7)" selectionColor="#fff" secureTextEntry autoComplete="new-password" textContentType="newPassword" value={password} onChangeText={setPassword} />
            </Field>
            <Field label="Confirm password">
              <TextInput style={styles.input} placeholder="Type it again" placeholderTextColor="rgba(255,255,255,0.7)" selectionColor="#fff" secureTextEntry autoComplete="new-password" textContentType="newPassword" value={confirmation} onChangeText={setConfirmation} onSubmitEditing={submit} />
            </Field>

            {error && <Text style={styles.error}>{error}</Text>}

            <Pressable accessibilityRole="button" style={[styles.button, submitting && styles.buttonDisabled]} onPress={submit} disabled={submitting}>
              {submitting ? <ActivityIndicator color={Brand.red} /> : <Text style={styles.buttonText}>Create account</Text>}
            </Pressable>
          </View>

          <Pressable
            accessibilityRole="link"
            style={styles.signInLink}
            onPress={() => (router.canGoBack() ? router.back() : router.replace('/login'))}>
            <Text style={styles.linkText}>Already have an account? Sign in</Text>
          </Pressable>
        </ScrollView>
      </KeyboardAvoidingView>
    </SafeAreaView>
  );
}

function Field({ label, error, children }: { label: string; error?: string; children: React.ReactNode }) {
  return (
    <View style={styles.field}>
      <Text style={styles.label}>{label}</Text>
      {children}
      {error ? <Text style={styles.fieldError}>{error}</Text> : null}
    </View>
  );
}

const styles = StyleSheet.create({
  safe: { flex: 1, backgroundColor: Brand.red },
  container: { flexGrow: 1, justifyContent: 'center', padding: 24 },
  logo: { fontSize: 40, color: '#fff', fontFamily: Fonts.display, textAlign: 'center' },
  tagline: { fontSize: 14, color: 'rgba(255,255,255,0.85)', textAlign: 'center', marginTop: 6 },
  form: { marginTop: 28, gap: 14 },
  field: { gap: 6 },
  label: { fontSize: 13, fontWeight: '600', color: '#fff' },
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
  fieldError: { color: '#fff', fontSize: 12, fontWeight: '600' },
  error: { color: '#fff', fontSize: 13, fontWeight: '600', backgroundColor: 'rgba(0,0,0,0.18)', padding: 10, borderRadius: 8, overflow: 'hidden' },
  button: { backgroundColor: '#fff', borderRadius: 10, paddingVertical: 14, alignItems: 'center', marginTop: 4 },
  buttonDisabled: { opacity: 0.8 },
  buttonText: { color: Brand.red, fontWeight: '700', fontSize: 16 },
  signInLink: { alignItems: 'center', marginTop: 20 },
  linkText: { color: '#fff', fontWeight: '700', fontSize: 15, textDecorationLine: 'underline' },
});
