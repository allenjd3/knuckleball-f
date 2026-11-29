/**
 * Knuckleball brand palette — mirrors the web app's red accent (#D93C3F)
 * and the Tailwind status colors used on the profile.
 */
export const Brand = {
  red: '#D93C3F',
  redDark: '#CB504B',
  ink: '#111827',
  muted: '#6B7280',
  border: '#E5E7EB',
  surface: '#FFFFFF',
  canvas: '#F9FAFB',
  signed: '#22C55E',
  inTransit: '#FBBF24',
  owned: '#94A3B8',
  missing: '#F3F4F6',
  danger: '#DC2626',
} as const;

const tintColorLight = Brand.red;
const tintColorDark = '#fff';

export default {
  light: {
    text: Brand.ink,
    background: Brand.canvas,
    tint: tintColorLight,
    tabIconDefault: '#9CA3AF',
    tabIconSelected: tintColorLight,
  },
  dark: {
    text: '#fff',
    background: '#000',
    tint: tintColorDark,
    tabIconDefault: '#6B7280',
    tabIconSelected: tintColorDark,
  },
};
