import { useFonts } from 'expo-font';
import { DefaultTheme, Stack, ThemeProvider } from 'expo-router';
import * as SplashScreen from 'expo-splash-screen';
import { useEffect } from 'react';
import 'react-native-reanimated';

import { brandFontFiles } from '@/assets/fonts/brand';
import { ConnectionScreen } from '@/components/ConnectionScreen';
import { Brand } from '@/constants/Colors';
import { Fonts } from '@/constants/Fonts';
import { useNotificationRouting } from '@/lib/push';
import { loadWebFonts } from '@/lib/webFonts';
import { AuthProvider, useAuth } from '@/lib/auth/AuthContext';

export {
  // Catch any errors thrown by the Layout component.
  ErrorBoundary,
} from 'expo-router';

export const unstable_settings = {
  anchor: '(tabs)',
};

SplashScreen.preventAutoHideAsync();
loadWebFonts();

const theme = {
  ...DefaultTheme,
  colors: { ...DefaultTheme.colors, primary: Brand.red, background: Brand.canvas },
};

export default function RootLayout() {
  const [loaded, error] = useFonts({
    SpaceMono: require('../assets/fonts/SpaceMono-Regular.ttf'),
    ...brandFontFiles,
  });

  useEffect(() => {
    if (error) throw error;
  }, [error]);

  if (!loaded) {
    return null;
  }

  return (
    <AuthProvider>
      <RootLayoutNav />
    </AuthProvider>
  );
}

function RootLayoutNav() {
  const { status } = useAuth();

  useEffect(() => {
    if (status !== 'loading') {
      SplashScreen.hideAsync();
    }
  }, [status]);

  useNotificationRouting(status === 'signedIn');

  if (status === 'loading') {
    return null;
  }

  if (status === 'offline') {
    return <ConnectionScreen />;
  }

  return (
    <ThemeProvider value={theme}>
      <Stack
        screenOptions={{
          headerTitleStyle: { fontFamily: Fonts.display },
          headerBackButtonDisplayMode: 'minimal',
          // iOS 26 headers are see-through by default, which hides the top of each screen.
          headerTransparent: false,
          headerStyle: { backgroundColor: Brand.surface },
        }}>
        <Stack.Protected guard={status === 'signedIn'}>
          <Stack.Screen name="(tabs)" options={{ headerShown: false }} />
          <Stack.Screen name="cards/[id]" options={{ title: 'Card' }} />
          <Stack.Screen name="sets/[id]" options={{ title: 'Set Checklist' }} />
          <Stack.Screen name="packs/[id]" options={{ title: 'Pack' }} />
          <Stack.Screen name="messages/index" options={{ title: 'Messages' }} />
          <Stack.Screen name="messages/settings" options={{ title: 'Message Settings' }} />
          <Stack.Screen name="messages/report" options={{ title: 'Report' }} />
          <Stack.Screen name="messages/new" options={{ title: 'New Message' }} />
          <Stack.Screen name="messages/[id]" options={{ title: 'Messages' }} />
        </Stack.Protected>
        <Stack.Protected guard={status !== 'signedIn'}>
          <Stack.Screen name="login" options={{ headerShown: false }} />
          <Stack.Screen name="register" options={{ headerShown: false }} />
        </Stack.Protected>
      </Stack>
    </ThemeProvider>
  );
}
