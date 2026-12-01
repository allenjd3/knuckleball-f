import { Platform } from 'react-native';

import { TYPEKIT_KIT_URL } from '@/constants/Fonts';

/**
 * On web builds, load the same Adobe Fonts kit as knuckleball.app so
 * Industry Inc and Mundial render. Native builds bundle font files instead.
 */
export function loadWebFonts(): void {
  if (Platform.OS !== 'web' || typeof document === 'undefined') return;
  if (document.querySelector(`link[href="${TYPEKIT_KIT_URL}"]`)) return;

  const link = document.createElement('link');
  link.rel = 'stylesheet';
  link.href = TYPEKIT_KIT_URL;
  document.head.appendChild(link);
}
