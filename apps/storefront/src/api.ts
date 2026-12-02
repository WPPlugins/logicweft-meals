import { config } from './config';
import type {
  CoverageResponse,
  MenuResponse,
  PicksWeek,
  PlansResponse,
  SubscriptionCard,
  SubscriptionDetail,
} from './types';

export class ApiError extends Error {
  constructor(
    message: string,
    public readonly code: string,
    public readonly status: number,
    public readonly data: Record<string, unknown> = {},
  ) {
    super(message);
  }
}

const entities: Record<string, string> = { '&amp;': '&', '&lt;': '<', '&gt;': '>', '&quot;': '"', '&#039;': "'", '&#39;': "'" };

/** Server messages are escaped for HTML; the app shows them as text. */
export function plain(text: string): string {
  return text.replace(/&(amp|lt|gt|quot|#0?39);/g, (m) => entities[m] ?? m);
}

async function parse<T>(response: Response): Promise<T> {
  const body = (await response.json().catch(() => ({}))) as { code?: string; message?: string; data?: Record<string, unknown> };
  if (!response.ok) {
    throw new ApiError(plain(body.message ?? response.statusText), body.code ?? 'error', response.status, body.data ?? {});
  }
  return body as T;
}

export function url(route: string, params: Record<string, string> = {}): string {
  const base = config().rest;
  const query = new URLSearchParams(params).toString();
  if (base.includes('?')) return `${base}${route}${query ? `&${query}` : ''}`;
  return `${base}${route}${query ? `?${query}` : ''}`;
}

/** WordPress's REST nonce: with the login cookie but without it, WordPress answers as a guest. */
function headers(json = false): Record<string, string> {
  const out: Record<string, string> = {};
  const { restNonce } = config();
  if (restNonce) out['X-WP-Nonce'] = restNonce;
  if (json) out['Content-Type'] = 'application/json';
  return out;
}

async function get<T>(route: string, params: Record<string, string> = {}): Promise<T> {
  return parse<T>(await fetch(url(route, params), { credentials: 'same-origin', headers: headers() }));
}

async function send<T>(method: string, route: string, body: unknown, extra: Record<string, string> = {}): Promise<T> {
  return parse<T>(
    await fetch(url(route), {
      method,
      credentials: 'same-origin',
      headers: { ...headers(true), ...extra },
      body: JSON.stringify(body),
    }),
  );
}

let freshNonce = '';

/** The page's nonce for `public/cart`, or a fresher one fetched after the page's had expired. */
function publicNonce(): string {
  return freshNonce || config().nonce;
}

export const api = {
  plans: () => get<PlansResponse>('public/plans'),
  coverage: (postcode: string, country: string, plan: number) =>
    get<CoverageResponse>('public/coverage', { postcode, country, plan: String(plan) }),
  menu: (plan: number, week = '') => get<MenuResponse>('public/menu', week ? { plan: String(plan), week } : { plan: String(plan) }),
  cart: async (body: { plan: number; postcode: string; country: string; slot_id: number; start_on: string; preferences: string[] }) => {
    try {
      return await send<{ cart_item_key: string; checkout_url: string }>('POST', 'public/cart', body, { 'X-Lwmeals-Nonce': publicNonce() });
    } catch (error) {
      // A page cache can serve this page after its nonce expired: take a fresh one and try once more.
      if (!(error instanceof ApiError) || error.code !== 'lwmeals_bad_nonce') throw error;
      freshNonce = (await get<{ nonce: string }>('public/nonce')).nonce;
      return send<{ cart_item_key: string; checkout_url: string }>('POST', 'public/cart', body, { 'X-Lwmeals-Nonce': freshNonce });
    }
  },
  subscriptions: () => get<{ timezone: string; subscriptions: SubscriptionCard[] }>('me/subscriptions'),
  subscription: (id: number) => get<SubscriptionDetail>(`me/subscriptions/${id}`),
  picks: (id: number, week: string) => get<PicksWeek>(`me/subscriptions/${id}/picks`, { week }),
  savePicks: (
    id: number,
    body: { week: string; version: number; draft: boolean; days: Array<{ date: string; picks: Array<{ meal_id: number; qty: number }>; extras: Array<{ meal_id: number; qty: number }> }> },
  ) => send<PicksWeek>('PUT', `me/subscriptions/${id}/picks`, body),
  skip: (id: number, date: string, version: number) => send<SubscriptionCard>('POST', `me/subscriptions/${id}/skips`, { date, version }),
  unskip: async (id: number, date: string, version: number) =>
    parse<SubscriptionCard>(
      await fetch(url(`me/subscriptions/${id}/skips/${date}`, { version: String(version) }), { method: 'DELETE', credentials: 'same-origin', headers: headers() }),
    ),
  pause: (id: number, from: string, until: string, version: number) => send<SubscriptionCard>('POST', `me/subscriptions/${id}/pause`, { from, until, version }),
  resume: (id: number, version: number) => send<SubscriptionCard>('POST', `me/subscriptions/${id}/resume`, { version }),
  restart: (id: number, version: number) => send<SubscriptionCard>('POST', `me/subscriptions/${id}/restart`, { version }),
  changePlan: (id: number, plan_id: number, version: number) => send<SubscriptionCard>('POST', `me/subscriptions/${id}/plan`, { plan_id, version }),
  cancel: (id: number, reason: string, version: number) => send<SubscriptionCard>('POST', `me/subscriptions/${id}/cancel`, { reason, version }),
  details: (id: number, body: { slot_id?: number; preferences?: string[]; version: number }) =>
    send<SubscriptionCard>('PUT', `me/subscriptions/${id}/details`, body),
};
