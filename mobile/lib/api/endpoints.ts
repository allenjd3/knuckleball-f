import { buildUrl, request } from './client';
import type {
  CollectionFilters,
  CollectionPage,
  LoginResponse,
  MostLikelyReturn,
  Pack,
  PackItem,
  Paginated,
  PostalMail,
  ProfileStats,
  RecentReturn,
  ScanResult,
  SetDetail,
  SetGoalType,
  TrackedSet,
  CardSet,
  UserCard,
  UserCardUpdate,
  UserProfile,
} from './types';

export const auth = {
  login: (email: string, password: string, deviceName: string, twoFactorCode?: string) =>
    request<LoginResponse>('/auth/login', {
      method: 'POST',
      body: { email, password, device_name: deviceName, two_factor_code: twoFactorCode ?? null },
    }),
  logout: () => request<void>('/auth/logout', { method: 'POST' }),
  me: () => request<{ data: UserProfile }>('/me').then((response) => response.data),
  registerPushToken: (token: string | null) =>
    request<{ registered: boolean }>('/auth/push-token', { method: 'POST', body: { expo_push_token: token } }),
};

export interface ScanUpload {
  uri: string;
  storageLocation?: string | null;
  autoAddToSet: boolean;
}

export const cards = {
  scan: ({ uri, storageLocation, autoAddToSet }: ScanUpload, signal?: AbortSignal) => {
    const form = new FormData();
    // React Native's FormData accepts file descriptors in this shape.
    form.append('image', { uri, name: 'card.jpg', type: 'image/jpeg' } as unknown as Blob);
    if (storageLocation) form.append('storage_location', storageLocation);
    form.append('auto_add_to_set', autoAddToSet ? '1' : '0');

    return request<ScanResult>('/cards/scan', { method: 'POST', body: form, signal });
  },
};

export const collection = {
  list: (filters: CollectionFilters = {}) => request<CollectionPage>('/collection', { query: { ...filters } }),
  update: (id: number, changes: UserCardUpdate) =>
    request<{ data: UserCard }>(`/collection/${id}`, { method: 'PATCH', body: changes }).then((response) => response.data),
  remove: (id: number) => request<void>(`/collection/${id}`, { method: 'DELETE' }),
  exportUrl: () => buildUrl('/collection/export.csv'),
};

export const sets = {
  browse: (query: { q?: string; year?: number } = {}) => request<Paginated<CardSet>>('/sets', { query }),
  mine: () => request<{ data: TrackedSet[] }>('/sets', { query: { mine: true } }).then((response) => response.data),
  show: (id: number) => request<{ data: SetDetail }>(`/sets/${id}`).then((response) => response.data),
  track: (id: number, goalType: SetGoalType = 'signed_ttm', isPublic = true) =>
    request<{ data: { card_set_id: number; goal_type: SetGoalType; is_public: boolean } }>(`/sets/${id}/track`, {
      method: 'POST',
      body: { goal_type: goalType, is_public: isPublic },
    }),
  untrack: (id: number) => request<void>(`/sets/${id}/track`, { method: 'DELETE' }),
  duplicate: (id: number) => request<{ data: CardSet }>(`/sets/${id}/duplicate`, { method: 'POST' }).then((response) => response.data),
};

export const packs = {
  list: (scope: 'mine' | 'browse' = 'mine', q?: string) => request<Paginated<Pack>>('/packs', { query: { scope, q } }),
  show: (id: number) => request<{ data: Pack }>(`/packs/${id}`).then((response) => response.data),
  copy: (id: number) => request<{ data: Pack }>(`/packs/${id}/copy`, { method: 'POST' }).then((response) => response.data),
  addItem: (id: number, item: { player_id?: number; card_set_id?: number; card_number?: string; notes?: string }) =>
    request<{ data: PackItem }>(`/packs/${id}/items`, { method: 'POST', body: item }).then((response) => response.data),
};

export const trends = {
  mostLikelyReturns: (matchMyCollection: boolean) =>
    request<{ data: MostLikelyReturn[] }>('/trends/most-likely-returns', { query: { match_my_collection: matchMyCollection } }).then(
      (response) => response.data,
    ),
  recentReturns: (limit = 30) =>
    request<{ data: RecentReturn[] }>('/trends/recent-returns', { query: { limit } }).then((response) => response.data),
};

export const profile = {
  mail: (status: 'sent' | 'returned', page = 1) => request<Paginated<PostalMail>>('/me/mail', { query: { status, page } }),
  stats: () => request<{ data: ProfileStats }>('/me/stats').then((response) => response.data),
};
