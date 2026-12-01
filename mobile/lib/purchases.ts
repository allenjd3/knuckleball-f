import { Platform } from 'react-native';
import Purchases, { PURCHASES_ERROR_CODE, type PurchasesPackage } from 'react-native-purchases';

import { PRO_ENTITLEMENT, REVENUECAT_API_KEY } from '@/lib/config';

let configured = false;

function ensureConfigured(appUserId?: string): boolean {
  if (Platform.OS === 'web' || !REVENUECAT_API_KEY) return false;
  if (!configured) {
    Purchases.configure({ apiKey: REVENUECAT_API_KEY, appUserID: appUserId ?? null });
    configured = true;
  }
  return true;
}

/**
 * Tie App Store / Play Store purchases to the member's server-issued
 * RevenueCat id, so the entitlement webhook can find them.
 */
export async function identifyPurchaser(appUserId: string): Promise<void> {
  if (!ensureConfigured(appUserId)) return;
  await Purchases.logIn(appUserId);
}

export interface ProPackages {
  monthly: PurchasesPackage | null;
  annual: PurchasesPackage | null;
}

export async function getProPackages(): Promise<ProPackages> {
  if (!ensureConfigured()) return { monthly: null, annual: null };
  const offerings = await Purchases.getOfferings();
  return {
    monthly: offerings.current?.monthly ?? null,
    annual: offerings.current?.annual ?? null,
  };
}

export type PurchaseOutcome = 'purchased' | 'cancelled';

export async function purchasePro(pkg: PurchasesPackage): Promise<PurchaseOutcome> {
  ensureConfigured();
  try {
    const { customerInfo } = await Purchases.purchasePackage(pkg);
    return customerInfo.entitlements.active[PRO_ENTITLEMENT] ? 'purchased' : 'cancelled';
  } catch (error) {
    if ((error as { code?: string }).code === PURCHASES_ERROR_CODE.PURCHASE_CANCELLED_ERROR) {
      return 'cancelled';
    }
    throw error;
  }
}

export async function restorePro(): Promise<boolean> {
  if (!ensureConfigured()) return false;
  const info = await Purchases.restorePurchases();
  return Boolean(info.entitlements.active[PRO_ENTITLEMENT]);
}
