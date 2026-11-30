import { API_URL, API_V1 } from '@/lib/config';

const REQUEST_TIMEOUT_MS = 20000;

type Json = Record<string, unknown> | unknown[];

/** The server couldn't be reached at all (offline, wrong address, timed out). */
export class NetworkError extends Error {
  constructor(public readonly serverUrl: string) {
    super(`Couldn't reach Knuckleball at ${serverUrl}. Check your connection and try again.`);
    this.name = 'NetworkError';
  }
}

export class ApiError extends Error {
  constructor(
    public readonly status: number,
    message: string,
    public readonly body: Record<string, unknown> | null = null,
  ) {
    super(message);
    this.name = 'ApiError';
  }

  /** The server asked the member to upgrade to Pro (scan cap or Pro-only feature). */
  get upgradeRequired(): boolean {
    return this.body?.upgrade_required === true;
  }

  get validationErrors(): Record<string, string[]> {
    return (this.body?.errors as Record<string, string[]>) ?? {};
  }
}

let authToken: string | null = null;
let onUnauthorized: (() => void) | null = null;

export function setAuthToken(token: string | null): void {
  authToken = token;
}

export function getAuthToken(): string | null {
  return authToken;
}

export function setUnauthorizedHandler(handler: (() => void) | null): void {
  onUnauthorized = handler;
}

export type Query = Record<string, string | number | boolean | undefined | null>;

export function buildUrl(path: string, query?: Query): string {
  const url = `${API_V1}${path.startsWith('/') ? path : `/${path}`}`;
  if (!query) return url;

  const params = Object.entries(query)
    .filter(([, value]) => value !== undefined && value !== null && value !== '')
    .map(([key, value]) => `${encodeURIComponent(key)}=${encodeURIComponent(typeof value === 'boolean' ? (value ? '1' : '0') : String(value))}`);

  return params.length ? `${url}?${params.join('&')}` : url;
}

interface RequestOptions {
  method?: 'GET' | 'POST' | 'PATCH' | 'DELETE';
  query?: Query;
  body?: Json | FormData;
  signal?: AbortSignal;
}

export async function request<T>(path: string, { method = 'GET', query, body, signal }: RequestOptions = {}): Promise<T> {
  const headers: Record<string, string> = { Accept: 'application/json' };
  if (authToken) headers.Authorization = `Bearer ${authToken}`;

  let payload: BodyInit | undefined;
  if (body instanceof FormData) {
    payload = body;
  } else if (body !== undefined) {
    headers['Content-Type'] = 'application/json';
    payload = JSON.stringify(body);
  }

  const controller = new AbortController();
  const timer = setTimeout(() => controller.abort(), REQUEST_TIMEOUT_MS);
  signal?.addEventListener('abort', () => controller.abort());

  let response: Response;
  try {
    response = await fetch(buildUrl(path, query), { method, headers, body: payload, signal: controller.signal });
  } catch {
    throw new NetworkError(API_URL);
  } finally {
    clearTimeout(timer);
  }

  if (response.status === 204) {
    return undefined as T;
  }

  const text = await response.text();
  let data: Record<string, unknown> | null = null;
  try {
    data = text ? (JSON.parse(text) as Record<string, unknown>) : null;
  } catch {
    data = null;
  }

  if (!response.ok) {
    if (response.status === 401) onUnauthorized?.();
    const message = typeof data?.message === 'string' ? data.message : `Request failed (${response.status})`;
    throw new ApiError(response.status, message, data);
  }

  return data as T;
}
