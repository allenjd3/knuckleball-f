import Constants from 'expo-constants';
import { Platform } from 'react-native';

type Extra = {
  apiUrl?: string;
  revenueCatIosKey?: string;
  revenueCatAndroidKey?: string;
};

const extra = (Constants.expoConfig?.extra ?? {}) as Extra;

/** Base URL of the Laravel app, e.g. https://knuckleball.app */
export const API_URL = (process.env.EXPO_PUBLIC_API_URL ?? extra.apiUrl ?? 'https://knuckleball.app').replace(/\/$/, '');

export const API_V1 = `${API_URL}/api/v1`;

export const REVENUECAT_API_KEY =
  Platform.select({
    ios: process.env.EXPO_PUBLIC_REVENUECAT_IOS_KEY ?? extra.revenueCatIosKey,
    android: process.env.EXPO_PUBLIC_REVENUECAT_ANDROID_KEY ?? extra.revenueCatAndroidKey,
  }) ?? null;

/** RevenueCat entitlement identifier configured for Knuckleball Pro. */
export const PRO_ENTITLEMENT = 'pro';

export const PRO_PRICING = { monthly: '$4.99/mo', yearly: '$39.99/yr' } as const;

/** Scores at or above this trigger the double-pulse haptic in the scanner. */
export const HOT_SIGNER_SCORE = 80;
