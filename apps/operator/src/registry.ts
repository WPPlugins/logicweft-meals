/**
 * The Operator App's module registry on `window.LwmealsOps` (docs/hooks.md "Operator App"). The shell prints a small
 * classic script (LogicWeft\Meals\Operator\Registry::bootstrap) that defines the five register functions as queues
 * before any module bundle runs; installRegistry() drains those queues when the app starts and swaps in live
 * functions, so a bundle that registers later still shows. A bad registration is skipped with a console warning: a
 * faulty add-on cannot take the shell down. With nothing registered the app is complete.
 */
import type { ComponentType } from 'react';
import type { StaffDelivery, SubscriberDetail } from './types';

export interface RouteProps {
  /** Opens another app route, e.g. `go('/subscribers/41')`. */
  go: (path: string) => void;
}

export interface OpsRoute {
  id: string;
  /** `/example`; shown under More, opened at `/{app}/x/example`. */
  path: string;
  title: string;
  capability: string;
  component: ComponentType<RouteProps>;
}

export interface DeliveryActionContext {
  /** Reloads the screen after the action changed something. */
  reload: () => void;
}

/** A button on a packing or route card, e.g. "Photo proof". */
export interface DeliveryAction {
  id: string;
  label: string;
  capability?: string;
  /** Only deliveries it applies to; every delivery by default. */
  when?: (delivery: StaffDelivery) => boolean;
  /** May return `{ message }`, shown as the confirmation. */
  run: (delivery: StaffDelivery, context: DeliveryActionContext) => void | { message?: string } | Promise<void | { message?: string }>;
}

export interface SubscriberPanelProps<Data = unknown> {
  subscriber: SubscriberDetail;
  panel: { id: string; title: string; data: Data };
}

export interface SubscriberPanel {
  /** Same id as a panel from `lwmeals_subscription_panels`; that panel's data is passed in. */
  id: string;
  title?: string;
  component: ComponentType<SubscriberPanelProps>;
}

export interface TodayCard {
  id: string;
  capability?: string;
  component: ComponentType<{ date: string }>;
}

/** A print button on Production and Packing. */
export interface PrintAction {
  id: string;
  label: string;
  capability?: string;
  run: (context: { screen: 'production' | 'packing'; date: string; slot: number | null; ids: number[] }) => void;
}

interface Queues {
  routes: unknown[];
  deliveryActions: unknown[];
  subscriberPanels: unknown[];
  todayCards: unknown[];
  printActions: unknown[];
}

export interface OpsGlobal {
  apiVersion?: string;
  __queue?: Queues;
  registerRoute: (route: OpsRoute) => void;
  registerDeliveryAction: (action: DeliveryAction) => void;
  registerSubscriberPanel: (panel: SubscriberPanel) => void;
  registerTodayCard: (card: TodayCard) => void;
  registerPrintAction: (action: PrintAction) => void;
  [extra: string]: unknown;
}

export interface Registry {
  routes(): OpsRoute[];
  deliveryActions(): DeliveryAction[];
  subscriberPanels(): SubscriberPanel[];
  todayCards(): TodayCard[];
  printActions(): PrintAction[];
  subscribe(listener: () => void): () => void;
  version(): number;
}

const ID = /^[a-z][a-z0-9_-]{0,63}$/;
const PATH = /^\/[a-z0-9][a-z0-9/-]*$/;
const CAP = /^[a-z][a-z0-9_]*$/;

const isObject = (value: unknown): value is Record<string, unknown> => typeof value === 'object' && value !== null;
const isComponent = (value: unknown): boolean => typeof value === 'function' || (isObject(value) && '$$typeof' in value);
const optionalCap = (value: Record<string, unknown>): boolean =>
  value.capability === undefined || (typeof value.capability === 'string' && CAP.test(value.capability));
const optionalFn = (value: unknown): boolean => value === undefined || typeof value === 'function';
const hasId = (v: Record<string, unknown>): boolean => typeof v.id === 'string' && ID.test(v.id);
const hasLabel = (v: Record<string, unknown>): boolean => typeof v.label === 'string' && v.label.trim() !== '';

const validRoute = (v: unknown): v is OpsRoute =>
  isObject(v) && hasId(v) && typeof v.path === 'string' && PATH.test(v.path) &&
  typeof v.title === 'string' && v.title.trim() !== '' && typeof v.capability === 'string' && CAP.test(v.capability) && isComponent(v.component);

const validAction = (v: unknown): v is DeliveryAction =>
  isObject(v) && hasId(v) && hasLabel(v) && typeof v.run === 'function' && optionalCap(v) && optionalFn(v.when);

const validPanel = (v: unknown): v is SubscriberPanel => isObject(v) && hasId(v) && isComponent(v.component);

const validCard = (v: unknown): v is TodayCard => isObject(v) && hasId(v) && isComponent(v.component) && optionalCap(v);

const validPrint = (v: unknown): v is PrintAction => isObject(v) && hasId(v) && hasLabel(v) && typeof v.run === 'function' && optionalCap(v);

/**
 * Installs the live registry on `host[name]` and returns it. Safe without the bootstrap (tests): the global is
 * created. `extras` (React, components, api) are set on the global for module bundles.
 */
export function installRegistry(
  host: object = window,
  name = 'LwmealsOps',
  extras: Record<string, unknown> = {},
  warn: (message: string) => void = (message) => console.warn(message),
): Registry {
  const target = host as Record<string, OpsGlobal | undefined>;
  const ops = (target[name] ??= {} as OpsGlobal);
  const queued: Queues = { routes: [], deliveryActions: [], subscriberPanels: [], todayCards: [], printActions: [], ...(ops.__queue ?? {}) };

  const maps = {
    routes: new Map<string, OpsRoute>(),
    deliveryActions: new Map<string, DeliveryAction>(),
    subscriberPanels: new Map<string, SubscriberPanel>(),
    todayCards: new Map<string, TodayCard>(),
    printActions: new Map<string, PrintAction>(),
  };
  const listeners = new Set<() => void>();
  let version = 0;
  const changed = () => {
    version++;
    listeners.forEach((listener) => listener());
  };
  function adder<T extends { id: string }>(kind: string, map: Map<string, T>, valid: (value: unknown) => value is T) {
    return (value: unknown): void => {
      if (!valid(value)) {
        warn(`${name}.register${kind}: skipped an invalid registration.`);
        return;
      }
      map.set(value.id, value);
      changed();
    };
  }

  const add = {
    routes: adder('Route', maps.routes, validRoute),
    deliveryActions: adder('DeliveryAction', maps.deliveryActions, validAction),
    subscriberPanels: adder('SubscriberPanel', maps.subscriberPanels, validPanel),
    todayCards: adder('TodayCard', maps.todayCards, validCard),
    printActions: adder('PrintAction', maps.printActions, validPrint),
  };
  (Object.keys(add) as (keyof Queues)[]).forEach((kind) => {
    queued[kind].forEach(add[kind]);
    queued[kind].length = 0;
  });

  Object.assign(ops, extras, {
    __queue: queued,
    registerRoute: add.routes,
    registerDeliveryAction: add.deliveryActions,
    registerSubscriberPanel: add.subscriberPanels,
    registerTodayCard: add.todayCards,
    registerPrintAction: add.printActions,
  });

  return {
    routes: () => [...maps.routes.values()],
    deliveryActions: () => [...maps.deliveryActions.values()],
    subscriberPanels: () => [...maps.subscriberPanels.values()],
    todayCards: () => [...maps.todayCards.values()],
    printActions: () => [...maps.printActions.values()],
    subscribe: (listener) => {
      listeners.add(listener);
      return () => listeners.delete(listener);
    },
    version: () => version,
  };
}
