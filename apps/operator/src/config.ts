import type { ServerScreen } from '@logicweft/wc-ops-core-ui';
import { WORDS, type WordKey } from './words';

/** `LWMEALS_OPERATOR`, printed by the shell (core keys plus LogicWeft\Meals\Operator\App::config()). */
export interface Config {
  siteUrl: string;
  restRoot: string;
  nonce: string;
  appPath: string;
  appUrl: string;
  swUrl: string | null;
  version: string;
  screens: ServerScreen[];
  user: { id: number; name: string; role: string };
  caps: string[];
  logoutUrl: string;
  adminUrl: string | null;
  printUrl: string;
  printAction: string;
  printNonce: string;
  locale: string;
  timezone: string;
  today: string;
  weekStartsOn: number;
  currency: string;
  cashOnDelivery: boolean;
  menusUrl: string | null;
  /** Food preference labels by key (the business's list). */
  preferences: Record<string, string>;
  /** Cancellation reasons by key. */
  cancelReasons: Record<string, string>;
  pollMs: number;
  registryGlobal: string;
  /** Words, translated on the server in the user's locale. */
  strings: Partial<Record<WordKey, string>>;
}

export const CAP = {
  manageSettings: 'lwmeals_manage_settings',
  manageMenus: 'lwmeals_manage_menus',
  viewSubscriptions: 'lwmeals_view_subscriptions',
  manageSubscriptions: 'lwmeals_manage_subscriptions',
  viewProduction: 'lwmeals_view_production',
  pack: 'lwmeals_pack',
  deliver: 'lwmeals_deliver',
  closeDay: 'lwmeals_close_day',
  useApp: 'lwmeals_use_operator_app',
} as const;

export function readConfig(host: object = window): Config {
  const config = (host as { LWMEALS_OPERATOR?: Config }).LWMEALS_OPERATOR;
  if (!config) throw new Error('LWMEALS_OPERATOR is missing.');
  return config;
}

export function can(config: Pick<Config, 'caps'>, cap: string): boolean {
  return config.caps.includes(cap);
}

/** A translated word (the English default when the server sent none), with %s / %d / %1$s replaced in order. */
export function t(config: Pick<Config, 'strings'>, key: WordKey, ...args: (string | number)[]): string {
  return format(config.strings[key] ?? WORDS[key], args);
}

export function format(template: string, args: readonly (string | number)[]): string {
  let next = 0;
  return template.replace(/%(?:(\d+)\$)?([sd])/g, (_match, position: string | undefined) => {
    const index = position ? Number(position) - 1 : next++;
    return String(args[index] ?? '');
  });
}

/** The app route of a URL path: `/meals-app/subscribers/41` → `/subscribers/41`; the app root → `/`. */
export function routeOf(pathname: string, appPath: string): string {
  if (!pathname.startsWith(appPath)) return '/';
  const rest = pathname.slice(appPath.length).replace(/\/+$/, '');
  return `/${rest}`;
}

/** The print view's URL (Printing\PrintPage on admin-post.php). */
export function printUrl(config: Pick<Config, 'printUrl' | 'printAction' | 'printNonce'>, params: Record<string, string>): string {
  const url = new URL(config.printUrl, window.location.href);
  url.searchParams.set('action', config.printAction);
  url.searchParams.set('_wpnonce', config.printNonce);
  for (const [key, value] of Object.entries(params)) if (value !== '') url.searchParams.set(key, value);
  return url.toString();
}
