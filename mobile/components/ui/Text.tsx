import type { ComponentProps } from 'react';
import { Platform, StyleSheet, Text as NativeText, TextInput as NativeTextInput, type TextProps, type TextStyle } from 'react-native';

import { Fonts } from '@/constants/Fonts';

const BOLD_WEIGHTS = new Set(['500', '600', '700', '800', '900', 'bold']);

function withBrandFont(style: TextProps['style']): TextStyle {
  const flat = (StyleSheet.flatten(style) ?? {}) as TextStyle;

  if (flat.fontFamily) {
    return flat;
  }

  const isBold = flat.fontWeight !== undefined && BOLD_WEIGHTS.has(String(flat.fontWeight));
  const family = isBold ? Fonts.bodyBold : Fonts.body;

  if (!family) {
    return flat;
  }

  // Native custom fonts carry their weight in the file, so drop the synthetic weight.
  return Platform.OS === 'web' ? { ...flat, fontFamily: family } : { ...flat, fontFamily: family, fontWeight: undefined };
}

/** Drop-in replacement for React Native's Text that applies the Mundial body font. */
export function Text({ style, ...props }: ComponentProps<typeof NativeText>) {
  return <NativeText {...props} style={withBrandFont(style)} />;
}

export function TextInput({ style, ...props }: ComponentProps<typeof NativeTextInput>) {
  return <NativeTextInput {...props} style={withBrandFont(style)} />;
}
