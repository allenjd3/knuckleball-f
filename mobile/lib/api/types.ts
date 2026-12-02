/**
 * Response shapes for the Laravel `/api/v1` endpoints. Keep in sync with
 * app/Http/Resources/V1 on the server.
 */

export type TtmStatus = 'unsigned' | 'sent' | 'signed' | 'rts';
export type PackVisibility = 'private' | 'public' | 'collaborative';
export type SetGoalType = 'signed_ttm' | 'base_collection';
export type ConfidenceTier = 'hot' | 'warm' | 'cool' | 'cold';
export type TrendBadge = 'Hot Streak' | 'RTS Warning';

export interface Paginated<T> {
  data: T[];
  links: { first: string | null; last: string | null; prev: string | null; next: string | null };
  meta: { current_page: number; last_page: number; per_page: number; total: number };
}

export interface UserProfile {
  id: number;
  name: string;
  handle: string;
  slug: string;
  email: string;
  profile_photo_url: string;
  profile_url: string;
  is_pro: boolean;
  pro_expires_at: string | null;
  free_scan_limit: number;
  remaining_free_scans: number | null;
  revenuecat_app_user_id: string;
  email_verified: boolean;
  message_privacy: MessagePrivacy;
  has_push_token: boolean;
}

export interface LoginResponse {
  token: string;
  user: UserProfile;
}

export interface PlayerSummary {
  id: number;
  name: string;
  /** Added from a scan and waiting for an admin to publish. */
  pending_review?: boolean;
  slug: string;
  url: string;
  photo_url: string | null;
  team?: string | null;
}

export interface CardSet {
  id: number;
  name: string;
  display_name: string;
  year: number | null;
  brand: string | null;
  sport: string | null;
  sport_label: string | null;
  total_cards: number | null;
  external_set_id: string | null;
  allow_public_contributions: boolean;
  slug: string;
  url: string;
  created_by: number;
  checklist_items_count?: number;
  trackers_count?: number;
}

export interface SetSegments {
  signed: number;
  in_transit: number;
  owned: number;
}

export type SlotStatus = 'signed' | 'in_transit' | 'owned' | 'missing';

export interface SetSlot {
  checklist_item_id: number;
  card_number: string;
  parallel: string;
  player_id: number | null;
  player_name: string;
  status: SlotStatus;
}

export interface SetProgress {
  card_set_id: number;
  goal_type: SetGoalType;
  total: number;
  signed: number;
  in_transit: number;
  owned: number;
  missing: number;
  completion_percentage: number;
  segments: SetSegments;
  slots?: SetSlot[];
}

export interface TrackedSet extends CardSet {
  tracking: { goal_type: SetGoalType; is_public: boolean } | null;
  progress: SetProgress;
}

export interface SetDetail extends TrackedSet {
  can_contribute: boolean;
}

export interface UserCard {
  id: number;
  player_name: string;
  player?: PlayerSummary | null;
  card_set?: CardSet | null;
  set_label: string | null;
  card_number: string | null;
  parallel: string;
  rarity_label: string | null;
  source: 'scanned' | 'manual';
  ttm_status: TtmStatus;
  ttm_status_label: string;
  storage_location: string | null;
  is_featured: boolean;
  is_for_sale_or_trade: boolean;
  trade_sale_note: string | null;
  asking_price: number | null;
  estimated_raw_value: number | null;
  last_sold_graded_value: number | null;
  front_image_url: string | null;
  back_image_url: string | null;
  sent_at: string | null;
  returned_at: string | null;
  created_at: string | null;
}

export interface CollectionPage extends Paginated<UserCard> {
  meta: Paginated<UserCard>['meta'] & { storage_locations: string[] };
}

export interface CollectionFilters {
  ttm_status?: TtmStatus;
  card_set_id?: number;
  storage_location?: string;
  is_for_sale_or_trade?: boolean;
  q?: string;
  page?: number;
}

export type UserCardUpdate = Partial<
  Pick<
    UserCard,
    | 'ttm_status'
    | 'storage_location'
    | 'is_featured'
    | 'is_for_sale_or_trade'
    | 'trade_sale_note'
    | 'asking_price'
    | 'card_number'
    | 'parallel'
    | 'player_name'
    | 'estimated_raw_value'
    | 'last_sold_graded_value'
  > & { set_name: string | null; year: number | null; brand: string | null; sport: string | null }
>;

export interface TtmConfidence {
  player_id: number;
  score: number;
  tier: ConfidenceTier;
  badges: TrendBadge[];
  returns_last_30_days: number;
  returns_last_90_days: number;
  rts_last_60_days: number;
  all_time_returns: number;
  all_time_rts: number;
  all_time_return_rate: number | null;
  median_turnaround_days: number | null;
}

export interface Recognition {
  player_name: string | null;
  year: number | null;
  brand: string | null;
  set_name: string | null;
  external_set_id: string | null;
  card_number: string | null;
  parallel: string;
  rarity_label: string | null;
  confidence: number | null;
  provider: string;
}

export interface Pricing {
  estimated_raw_value: number | null;
  psa_10: number | null;
  bgs_9_5: number | null;
  annual_sales_volume: number | null;
  provider: string;
}

export interface ScanResult {
  card: UserCard;
  recognition: Recognition;
  pricing: Pricing | null;
  ttm_confidence: TtmConfidence | null;
  set_progress: SetProgress | null;
  other_copies: number;
  remaining_free_scans: number | null;
}

export interface MostLikelyReturn {
  player: PlayerSummary;
  confidence: TtmConfidence;
  unsigned_cards_count: number;
}

export interface RecentReturn {
  id: number;
  status: 'returned' | 'rts';
  player: PlayerSummary | null;
  collector: { name: string | null; handle: string | null };
  date_sent: string | null;
  returned_date: string | null;
  turnaround_days: number | null;
  score: number;
  badges: TrendBadge[];
}

export interface PackItem {
  id: number;
  player?: PlayerSummary | null;
  card_set?: CardSet | null;
  card_number: string | null;
  notes: string | null;
  added_by?: { id: number; name: string; handle: string };
  created_at: string | null;
}

export interface Pack {
  id: number;
  title: string;
  description: string | null;
  visibility: PackVisibility;
  slug: string;
  url: string;
  cover_image_url: string | null;
  copied_from_pack_id: number | null;
  owner?: { id: number; name: string; handle: string };
  is_mine: boolean;
  players_count?: number;
  items_count?: number;
  players?: (PlayerSummary & { note: string | null })[];
  items?: PackItem[];
  created_at: string | null;
}

export interface PostalMail {
  id: number;
  player: PlayerSummary | null;
  status: 'sent' | 'returned' | 'rts';
  date_sent: string | null;
  returned_date: string | null;
  turnaround_days: number | null;
  comment: string | null;
  url: string;
  is_pinned: boolean;
  photo_url: string | null;
}

export interface ProfileStats {
  ttm: {
    total_sends: number;
    total_returns: number;
    success_rate: number;
    unique_players: number;
    [key: string]: unknown;
  };
  collection: {
    signed_cards: number;
    ready_to_mail: number;
    in_the_mail: number;
    total_cards: number;
    sets_in_progress: number;
    completion_percentage: number;
  };
  pinned_returns: PostalMail[];
}

export type OfferStatus = 'pending' | 'accepted' | 'declined' | 'withdrawn' | 'completed';
export type OfferAction = 'accept' | 'decline' | 'withdraw' | 'complete';

export interface Reputation {
  completed_deals: number;
  reviews_count: number;
  average_rating: number | null;
  label: string;
}

export interface SocialProvider {
  value: 'google' | 'apple';
  label: string;
}

export type MessagePrivacy = 'everyone' | 'following' | 'no_one';
export type MessageReportReason = 'harassment' | 'inappropriate' | 'scam' | 'spam' | 'other';

export interface MemberSummary {
  id: number;
  name: string;
  handle: string;
  profile_photo_url: string;
}

export interface ChatMessage {
  id: number;
  body: string;
  is_mine: boolean;
  sender: { id: number; name?: string };
  created_at: string;
}

export interface Offer {
  id: number;
  type: 'cash' | 'trade';
  amount: number | null;
  trade_note: string | null;
  summary: string;
  status: OfferStatus;
  from_me: boolean;
  to_me: boolean;
  from?: { id: number; name: string; handle: string };
  created_at: string;
  my_review?: { rating: number; comment: string | null } | null;
}

export interface ConversationSummary {
  id: number;
  i_blocked: boolean;
  standing_notice: string | null;
  rules_required: boolean;
  i_own_card: boolean;
  other: { id: number; name: string; handle: string; profile_photo_url: string; reputation: Reputation } | null;
  card?: UserCard | null;
  provenance?: { postal_mail_id: number; returned_date: string } | null;
  latest_message?: ChatMessage | null;
  unread_count: number;
  last_message_at: string | null;
}

export interface ConversationDetail extends ConversationSummary {
  messages: ChatMessage[];
  offers: Offer[];
}

export interface DuplicateGroup {
  keep: UserCard;
  spares: UserCard[];
}
