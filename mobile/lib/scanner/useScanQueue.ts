import * as Haptics from 'expo-haptics';
import { ImageManipulator, SaveFormat } from 'expo-image-manipulator';
import { useCallback, useEffect, useRef, useState } from 'react';

import { api, ApiError } from '@/lib/api';
import type { ScanResult } from '@/lib/api/types';
import { HOT_SIGNER_SCORE } from '@/lib/config';

export type ScanItemStatus = 'queued' | 'uploading' | 'done' | 'error';

export interface ScanItem {
  id: string;
  localUri: string;
  status: ScanItemStatus;
  storageLocation: string | null;
  autoAddToSet: boolean;
  result?: ScanResult;
  error?: string;
  upgradeRequired?: boolean;
  capturedAt: number;
}

const MAX_CONCURRENT_UPLOADS = 2;
const TARGET_WIDTH = 1024;

/** Resize to a 1024px-wide JPEG so uploads stay fast on cellular. */
export async function prepareCardImage(uri: string): Promise<string> {
  const context = ImageManipulator.manipulate(uri);
  context.resize({ width: TARGET_WIDTH, height: null });
  const image = await context.renderAsync();
  const saved = await image.saveAsync({ format: SaveFormat.JPEG, compress: 0.8 });
  return saved.uri;
}

async function celebrate(result: ScanResult): Promise<void> {
  if ((result.ttm_confidence?.score ?? 0) >= HOT_SIGNER_SCORE) {
    await Haptics.notificationAsync(Haptics.NotificationFeedbackType.Success);
    setTimeout(() => {
      Haptics.notificationAsync(Haptics.NotificationFeedbackType.Success).catch(() => undefined);
    }, 180);
    return;
  }
  await Haptics.impactAsync(Haptics.ImpactFeedbackStyle.Light);
}

/**
 * Non-blocking upload queue: the camera keeps shooting while cards resize,
 * upload and come back with recognition, pricing and TTM confidence.
 */
export function useScanQueue(onRemainingScans?: (remaining: number | null) => void) {
  const [items, setItems] = useState<ScanItem[]>([]);
  const inFlight = useRef(new Set<string>());
  const paused = useRef(false);

  const update = useCallback((id: string, changes: Partial<ScanItem>) => {
    setItems((current) => current.map((item) => (item.id === id ? { ...item, ...changes } : item)));
  }, []);

  const process = useCallback(
    async (item: ScanItem) => {
      inFlight.current.add(item.id);
      update(item.id, { status: 'uploading', error: undefined });
      try {
        const uri = await prepareCardImage(item.localUri);
        const result = await api.cards.scan({ uri, storageLocation: item.storageLocation, autoAddToSet: item.autoAddToSet });
        update(item.id, { status: 'done', result });
        onRemainingScans?.(result.remaining_free_scans);
        celebrate(result).catch(() => undefined);
      } catch (error) {
        const upgradeRequired = error instanceof ApiError && error.upgradeRequired;
        if (upgradeRequired) paused.current = true;
        update(item.id, {
          status: 'error',
          error: error instanceof Error ? error.message : 'Upload failed',
          upgradeRequired,
        });
        Haptics.notificationAsync(Haptics.NotificationFeedbackType.Error).catch(() => undefined);
      } finally {
        inFlight.current.delete(item.id);
      }
    },
    [onRemainingScans, update],
  );

  useEffect(() => {
    if (paused.current) return;
    const slots = MAX_CONCURRENT_UPLOADS - inFlight.current.size;
    if (slots <= 0) return;

    items
      .filter((item) => item.status === 'queued' && !inFlight.current.has(item.id))
      .slice(-slots)
      .forEach((item) => {
        process(item);
      });
  }, [items, process]);

  const enqueue = useCallback((localUri: string, storageLocation: string | null, autoAddToSet: boolean) => {
    const item: ScanItem = {
      id: `${Date.now()}-${Math.random().toString(36).slice(2, 8)}`,
      localUri,
      status: 'queued',
      storageLocation,
      autoAddToSet,
      capturedAt: Date.now(),
    };
    setItems((current) => [item, ...current]);
  }, []);

  const retry = useCallback(
    (id: string) => {
      paused.current = false;
      update(id, { status: 'queued', error: undefined, upgradeRequired: false });
    },
    [update],
  );

  const clearFinished = useCallback(() => {
    setItems((current) => current.filter((item) => item.status !== 'done'));
  }, []);

  const stats = {
    pending: items.filter((item) => item.status === 'queued' || item.status === 'uploading').length,
    done: items.filter((item) => item.status === 'done').length,
    failed: items.filter((item) => item.status === 'error').length,
  };

  return { items, stats, enqueue, retry, clearFinished };
}
