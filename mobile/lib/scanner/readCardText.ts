const MAX_LINES = 200;
const MAX_LINE_LENGTH = 300;
const TIMEOUT_MS = 3000;

type TextExtractor = { isSupported: boolean; extractTextFromImage: (uri: string) => Promise<string[]> };

let extractor: TextExtractor | null | undefined;

/** Loaded lazily so an app build without the native module skips text reading instead of crashing. */
function loadExtractor(): TextExtractor | null {
  if (extractor === undefined) {
    try {
      // eslint-disable-next-line @typescript-eslint/no-require-imports
      const module = require('expo-text-extractor') as TextExtractor;
      extractor = module.isSupported ? module : null;
    } catch {
      extractor = null;
    }
  }
  return extractor;
}

/**
 * Reads the text printed on a card with the phone's own text recognition, so
 * Knuckleball can identify repeat cards from its catalog without a paid lookup.
 * Never throws: no text just means the server identifies the card as before.
 */
export async function readCardText(uri: string): Promise<string[]> {
  const textExtractor = loadExtractor();
  if (!textExtractor) return [];

  try {
    const lines = await Promise.race([
      textExtractor.extractTextFromImage(uri),
      new Promise<string[]>((resolve) => setTimeout(() => resolve([]), TIMEOUT_MS)),
    ]);
    return lines
      .map((line) => line.trim().slice(0, MAX_LINE_LENGTH))
      .filter(Boolean)
      .slice(0, MAX_LINES);
  } catch {
    return [];
  }
}
