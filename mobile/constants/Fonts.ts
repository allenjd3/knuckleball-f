import { Platform } from 'react-native';

import { brandFontFiles } from '@/assets/fonts/brand';

const isWeb = Platform.OS === 'web';

function nativeFamily(name: string): string | undefined {
  return name in brandFontFiles ? name : undefined;
}

/**
 * Brand typography: Industry Inc for headings, Mundial for body copy.
 * On web the Typekit family names are used; natively, only families that
 * are bundled in assets/fonts/brand.ts are applied.
 */
export const Fonts = {
  display: isWeb ? 'industry-inc-base, sans-serif' : nativeFamily('IndustryInc-Base'),
  body: isWeb ? 'mundial, sans-serif' : nativeFamily('Mundial-Regular'),
  bodyBold: isWeb ? 'mundial, sans-serif' : (nativeFamily('Mundial-DemiBold') ?? nativeFamily('Mundial-Regular')),
} as const;

/** Typekit kit used by knuckleball.app (web builds only). */
export const TYPEKIT_KIT_URL = 'https://use.typekit.net/hfy1qol.css';
