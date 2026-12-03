import { File } from 'expo-file-system';
import { Platform } from 'react-native';

import { buildUrl, request } from './client';
import type {
  ChatMessage,
  CollectionFilters,
  ConversationDetail,
  ConversationSummary,
  DuplicateGroup,
  Offer,
  OfferAction,
  CollectionPage,
  LoginResponse,
  MemberSummary,
  MessagePrivacy,
  MessageReportReason,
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
  SocialProvider,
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
  register: (input: { name: string; email: string; password: string; password_confirmation: string; device_name: string }) =>
    request<LoginResponse>('/auth/register', { method: 'POST', body: input }),
  logout: () => request<void>('/auth/logout', { method: 'POST' }),
  providers: () => request<{ data: SocialProvider[] }>('/auth/providers').then((response) => response.data),
  startSocial: (provider: SocialProvider['value']) =>
    request<{ data: { request_id: string; secret: string; url: string } }>(`/auth/social/${provider}/start`, { method: 'POST' }).then((response) => response.data),
  exchangeSocial: (input: { request_id: string; secret: string; code: string; device_name: string }) =>
    request<LoginResponse>('/auth/social-exchange', { method: 'POST', body: input }),
  resendVerification: () => request<void>('/email/verification-notification', { method: 'POST' }),
  me: (signal?: AbortSignal) => request<{ data: UserProfile }>('/me', { signal }).then((response) => response.data),
  registerPushToken: (token: string | null) =>
    request<{ registered: boolean }>('/auth/push-token', { method: 'POST', body: { expo_push_token: token } }),
};

export interface ScanUpload {
  uri: string;
  storageLocation?: string | null;
  autoAddToSet: boolean;
  isSigned: boolean;
  /** Text the phone read off the card, so the server can check its own catalog first. */
  readText?: string[];
}

export const cards = {
  scan: async ({ uri, storageLocation, autoAddToSet, isSigned, readText = [] }: ScanUpload, signal?: AbortSignal) => {
    const form = new FormData();
    // Expo's fetch rejects React Native's { uri, name, type } descriptors, so send real file contents.
    const image = Platform.OS === 'web' ? await (await fetch(uri)).blob() : (new File(uri) as unknown as Blob);
    form.append('image', image, 'card.jpg');
    if (storageLocation) form.append('storage_location', storageLocation);
    form.append('is_signed', isSigned ? '1' : '0');
    form.append('auto_add_to_set', autoAddToSet ? '1' : '0');
    readText.forEach((line) => form.append('read_text[]', line));

    return request<ScanResult>('/cards/scan', { method: 'POST', body: form, signal });
  },
};

export const collection = {
  list: (filters: CollectionFilters = {}) => request<CollectionPage>('/collection', { query: { ...filters } }),
  show: (id: number) => request<{ data: UserCard }>(`/collection/${id}`).then((response) => response.data),
  update: (id: number, changes: UserCardUpdate) =>
    request<{ data: UserCard }>(`/collection/${id}`, { method: 'PATCH', body: changes }).then((response) => response.data),
  remove: (id: number) => request<void>(`/collection/${id}`, { method: 'DELETE' }),
  /** Marks the card signed with an optional photo and corrected details, in one upload. */
  logReturn: async (id: number, { photoUri, changes }: { photoUri: string | null; changes: UserCardUpdate }) => {
    const form = new FormData();
    // Laravel only reads uploaded files on POST, so spoof the PATCH.
    form.append('_method', 'PATCH');
    form.append('ttm_status', 'signed');
    for (const [key, value] of Object.entries(changes)) {
      form.append(key, value === null || value === undefined ? '' : String(value));
    }
    if (photoUri) {
      const image = Platform.OS === 'web' ? await (await fetch(photoUri)).blob() : (new File(photoUri) as unknown as Blob);
      form.append('front_image', image, 'signed-card.jpg');
    }

    return request<{ data: UserCard }>(`/collection/${id}`, { method: 'POST', body: form }).then((response) => response.data);
  },
  exportUrl: () => buildUrl('/collection/export.csv'),
  duplicates: () => request<{ data: DuplicateGroup[] }>('/collection/duplicates').then((response) => response.data),
  listDuplicates: () => request<{ listed: number }>('/collection/duplicates/list', { method: 'POST' }).then((response) => response.listed),
};

export const members = {
  search: (q: string, signal?: AbortSignal) =>
    request<{ data: MemberSummary[] }>('/members', { query: { q }, signal }).then((response) => response.data),
};

export const safety = {
  blocked: () => request<{ data: MemberSummary[] }>('/blocks').then((response) => response.data),
  block: (memberId: number) => request<void>(`/members/${memberId}/block`, { method: 'POST' }),
  unblock: (memberId: number) => request<void>(`/members/${memberId}/block`, { method: 'DELETE' }),
  report: (conversationId: number, report: { reason: MessageReportReason; details: string | null; block: boolean }) =>
    request<{ data: { id: number } }>(`/conversations/${conversationId}/report`, { method: 'POST', body: report }),
  acceptRules: () => request<void>('/me/messaging-rules', { method: 'POST' }),
  setPrivacy: (privacy: MessagePrivacy) =>
    request<{ data: { message_privacy: MessagePrivacy } }>('/me/message-privacy', { method: 'PATCH', body: { message_privacy: privacy } }),
};

export const conversations = {
  list: () =>
    request<Paginated<ConversationSummary> & { meta: { unread_conversations: number } }>('/conversations'),
  startWith: (userId: number) =>
    request<{ data: ConversationSummary }>('/conversations', { method: 'POST', body: { user_id: userId } }).then((response) => response.data),
  startAboutCard: (userCardId: number) =>
    request<{ data: ConversationSummary }>('/conversations', { method: 'POST', body: { user_card_id: userCardId } }).then((response) => response.data),
  show: (id: number) => request<{ data: ConversationDetail }>(`/conversations/${id}`).then((response) => response.data),
  send: (id: number, body: string) =>
    request<{ data: ChatMessage }>(`/conversations/${id}/messages`, { method: 'POST', body: { body } }).then((response) => response.data),
  offer: (id: number, offer: { type: 'cash' | 'trade'; amount?: number | null; trade_note?: string | null }) =>
    request<{ data: Offer }>(`/conversations/${id}/offers`, { method: 'POST', body: offer }).then((response) => response.data),
  respond: (offerId: number, action: OfferAction) =>
    request<{ data: Offer }>(`/offers/${offerId}/${action}`, { method: 'POST' }).then((response) => response.data),
  review: (offerId: number, rating: number, comment?: string) =>
    request<{ data: { id: number; rating: number } }>(`/offers/${offerId}/review`, { method: 'POST', body: { rating, comment: comment ?? null } }),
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
  mail: (status: 'sent' | 'returned' | 'pinned', options: { page?: number; q?: string } = {}) =>
    request<Paginated<PostalMail>>('/me/mail', { query: { status, page: options.page, q: options.q } }),
  togglePin: (mailId: number) =>
    request<{ data: { id: number; is_pinned: boolean } }>(`/me/mail/${mailId}/pin`, { method: 'POST' }).then((response) => response.data),
  stats: () => request<{ data: ProfileStats }>('/me/stats').then((response) => response.data),
};
