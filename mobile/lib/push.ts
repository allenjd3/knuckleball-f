import Constants from 'expo-constants';
import { router } from 'expo-router';
import { useEffect } from 'react';
import * as Device from 'expo-device';
import * as Notifications from 'expo-notifications';
import { Platform } from 'react-native';

Notifications.setNotificationHandler({
  handleNotification: async () => ({
    shouldShowBanner: true,
    shouldShowList: true,
    shouldPlaySound: true,
    shouldSetBadge: false,
  }),
});

/**
 * Ask for notification permission and return this device's Expo push token,
 * or null on simulators / when the member declines.
 */
export async function registerForPushNotifications(): Promise<string | null> {
  if (Platform.OS === 'web' || !Device.isDevice) return null;

  if (Platform.OS === 'android') {
    await Notifications.setNotificationChannelAsync('ttm-returns', {
      name: 'TTM returns',
      importance: Notifications.AndroidImportance.HIGH,
    });
  }

  const existing = await Notifications.getPermissionsAsync();
  const granted = existing.granted || (await Notifications.requestPermissionsAsync()).granted;
  if (!granted) return null;

  const projectId = (Constants.expoConfig?.extra as { eas?: { projectId?: string } } | undefined)?.eas?.projectId;
  const token = await Notifications.getExpoPushTokenAsync(projectId ? { projectId } : undefined);

  return token.data;
}

/**
 * Open the right screen when a member taps a push notification.
 */
export function useNotificationRouting(enabled: boolean): void {
  useEffect(() => {
    if (!enabled || Platform.OS === 'web') return;

    const subscription = Notifications.addNotificationResponseReceivedListener((response) => {
      const data = response.notification.request.content.data as { type?: string; conversation_id?: number };

      if (data.type === 'marketplace' && data.conversation_id) {
        router.push({ pathname: '/messages/[id]', params: { id: String(data.conversation_id) } });
      } else if (data.type === 'information_request') {
        router.push('/requests');
      } else if (data.type === 'listing_match' || data.type === 'ttm_return') {
        router.push('/trends');
      }
    });

    return () => subscription.remove();
  }, [enabled]);
}
