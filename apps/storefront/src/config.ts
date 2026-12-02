import type { StorefrontConfig } from './types';

const fallback: StorefrontConfig = {
  editor: false,
  rest: '/wp-json/lwmeals/v1/',
  nonce: '',
  restNonce: '',
  timezone: 'UTC',
  locale: 'en',
  currency: 'GBP',
  country: 'GB',
  loggedIn: false,
  accountUrl: '/my-account/meal-plan/',
  loginUrl: '/my-account/',
  checkoutUrl: '/checkout/',
  requireSlot: true,
  preferences: {},
  cancelReasons: {},
};

/** `window.LwmealsStorefront` (Woo\Storefront::config()), with safe defaults for tests. */
export function config(): StorefrontConfig {
  const fromPage = (window as unknown as { LwmealsStorefront?: Partial<StorefrontConfig> }).LwmealsStorefront;
  return { ...fallback, ...(fromPage ?? {}) };
}
