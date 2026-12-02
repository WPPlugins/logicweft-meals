/**
 * Pure helpers for Packing, Routes and Production: state and flag words and tones, call and maps links, grouping by
 * slot, replacing one delivery after a change, moving a stop in the route, and the production adjustment sign.
 */
import type { Tone } from '@logicweft/wc-ops-core-ui/components';
import type { DeliveryCard, DeliveryState, Flag, SlotCard, StaffDelivery, SubscriptionState } from './types';
import type { WordKey } from './words';

export const STATE: Record<DeliveryState, [WordKey, Tone]> = {
  scheduled: ['stScheduled', 'info'],
  skipped: ['stSkipped', 'outline'],
  packed: ['stPacked', 'info-soft'],
  out: ['stOut', 'success'],
  delivered: ['stDelivered', 'success-soft'],
  failed: ['stFailed', 'danger'],
  cancelled: ['stCancelled', 'outline'],
};

export const FLAG: Record<Flag, [WordKey, Tone]> = {
  no_fit: ['flagNoFit', 'danger'],
  slot_full: ['flagSlotFull', 'warn'],
  kitchen_full: ['flagKitchenFull', 'warn'],
  adjusted: ['flagAdjusted', 'info'],
};

export const SUBSCRIPTION: Record<SubscriptionState, [WordKey, Tone]> = {
  pending: ['sbPending', 'info'],
  active: ['sbActive', 'success'],
  paused: ['sbPaused', 'warn'],
  payment_due: ['sbPaymentDue', 'unpaid'],
  lapsed: ['sbLapsed', 'danger-soft'],
  cancelled: ['sbCancelled', 'outline'],
};

/**
 * "Navigate": the device's own maps app with the address, only when staff tap it. Apple devices take `maps:`,
 * everything else the standard `geo:` URI. No map service is called by the plugin.
 */
export function mapsUrl(query: string, userAgent: string = navigator.userAgent): string {
  const q = encodeURIComponent(query);
  return /iPhone|iPad|iPod|Macintosh/.test(userAgent) ? `maps:?q=${q}` : `geo:0,0?q=${q}`;
}

/** A `tel:` link with only the characters a dialler reads. */
export function telUrl(phone: string): string | null {
  const digits = phone.replace(/[^0-9+*#]/g, '');
  return digits.length >= 3 ? `tel:${digits}` : null;
}

export interface SlotGroup<T extends DeliveryCard> {
  key: string;
  slot: SlotCard | null;
  deliveries: T[];
  packed: number;
}

/** Deliveries grouped by slot, in the order they came (the server sorts by slot time). */
export function bySlot<T extends DeliveryCard>(deliveries: T[]): SlotGroup<T>[] {
  const groups = new Map<string, SlotGroup<T>>();
  for (const delivery of deliveries) {
    const key = delivery.slot ? String(delivery.slot.id) : 'none';
    const group = groups.get(key) ?? { key, slot: delivery.slot, deliveries: [], packed: 0 };
    group.deliveries.push(delivery);
    if (delivery.state !== 'scheduled') group.packed++;
    groups.set(key, group);
  }
  return [...groups.values()];
}

/** A list with one delivery replaced by its new card. */
export function withDelivery<T extends DeliveryCard>(list: T[], card: T): T[] {
  return list.map((item) => (item.id === card.id ? { ...item, ...card } : item));
}

/** The ids in route order after moving one stop up (-1) or down (+1). */
export function moveStop(ids: number[], id: number, by: -1 | 1): number[] {
  const from = ids.indexOf(id);
  const to = from + by;
  if (from < 0 || to < 0 || to >= ids.length) return ids;
  const next = [...ids];
  [next[from], next[to]] = [next[to] as number, next[from] as number];
  return next;
}

/** Whether a route card needs cash entered before "Delivered". */
export function needsCash(delivery: StaffDelivery, cashOnDelivery: boolean): boolean {
  return cashOnDelivery && delivery.cash_due !== null && delivery.state !== 'delivered';
}

/** "+3", "-2" or "0". */
export function signed(n: number): string {
  return n > 0 ? `+${n}` : String(n);
}

/** A cash amount the server accepts. */
export function validCash(value: string): boolean {
  return /^\d{1,12}([.,]\d{1,4})?$/.test(value.trim());
}
