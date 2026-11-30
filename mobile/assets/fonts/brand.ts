/**
 * Knuckleball brand font files for the native (iOS / Android) builds.
 *
 * The website loads Industry Inc and Mundial from an Adobe Fonts (Typekit)
 * kit, which only licenses web use. To ship them in the app, add font files
 * licensed for app embedding to this folder and register them here, e.g.:
 *
 *   'IndustryInc-Base': require('./IndustryInc-Base.otf'),
 *   'Mundial-Regular': require('./Mundial-Regular.otf'),
 *   'Mundial-DemiBold': require('./Mundial-DemiBold.otf'),
 *
 * Any family left out falls back to the platform's system font.
 */
export const brandFontFiles: Record<string, number> = {};
