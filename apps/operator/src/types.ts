/** REST shapes the Operator App reads (docs/rest.md, `ops/*`). */

export interface Money {
  amount: string;
  formatted: string;
  currency: string;
}

export interface SlotCard {
  id: number;
  label: string;
  starts: string;
  ends: string;
  weekdays: number[];
  capacity: number;
  left: number | null;
}

export type DeliveryState = 'scheduled' | 'skipped' | 'packed' | 'out' | 'delivered' | 'failed' | 'cancelled';

export type Flag = 'no_fit' | 'slot_full' | 'kitchen_full' | 'adjusted';

export interface MealLine {
  meal_id: number;
  name: string;
  qty: number;
  source: string;
  extra: boolean;
}

export interface Address {
  first_name: string;
  last_name: string;
  phone: string;
  address_1: string;
  address_2: string;
  city: string;
  state: string;
  postcode: string;
  country: string;
  lines: string[];
}

export interface DeliveryCard {
  id: number;
  date: string;
  state: DeliveryState;
  slot: SlotCard | null;
  meals: MealLine[];
  meal_count: number;
  flags: Flag[];
  version: number;
  route_seq: number;
  handled_by: number | null;
  fail_reason: string;
  subscription_id?: number;
  customer?: { name: string; phone: string };
  address?: Address;
  maps_query?: string;
  phone?: string;
  preferences?: { key: string; label: string }[];
  note?: string;
  cash_due?: Money | null;
  cash_collected?: Money | null;
}

/** A delivery with the staff fields (packing, routes). */
export type StaffDelivery = DeliveryCard & Required<Pick<DeliveryCard, 'customer' | 'address' | 'maps_query' | 'preferences' | 'note' | 'cash_due' | 'cash_collected' | 'subscription_id'>>;

export interface ChangeResponse {
  delivery: StaffDelivery;
  changed: boolean;
}

export interface PackingResponse {
  date: string;
  slot: SlotCard | null;
  slots: { slot: SlotCard | null; total: number; packed: number }[];
  deliveries: StaffDelivery[];
}

export interface RoutesResponse {
  date: string;
  stops: (StaffDelivery & { seq: number })[];
}

export interface AlertItem {
  id: string;
  rule: string;
  severity: 'info' | 'warn' | 'danger';
  count: number;
  link: string;
  data: Record<string, unknown>;
}

export interface TodayResponse {
  date: string;
  timezone: string;
  slots: {
    slot: SlotCard | null;
    deliveries: { total: number; scheduled: number; packed: number; out: number; delivered: number; failed: number };
    meals: number;
  }[];
  meals: { total: number; dishes: { meal_id: number; name: string; qty: number }[] };
  payments: { due: number; overdue: number; amount_due: Money };
  subscribers: { new: number; cancelled: number };
  alerts: AlertItem[];
  closed: boolean;
}

export interface Dish {
  meal_id: number;
  name: string;
  qty: number;
  frozen_qty: number | null;
  adjustment: number;
  by_preference: { key: string; label: string; qty: number; frozen_qty: number | null }[];
}

export interface ProductionResponse {
  from: string;
  to: string;
  timezone: string;
  frozen_at: string | null;
  days: { date: string; frozen: boolean; total: number; dishes: Dish[] }[];
  totals: { meal_id: number; name: string; qty: number; adjustment: number }[];
}

export type SubscriptionState = 'pending' | 'active' | 'paused' | 'payment_due' | 'lapsed' | 'cancelled';

export interface SubscriberCard {
  id: number;
  state: SubscriptionState;
  plan: { id: number; name: string };
  slot: SlotCard | null;
  zone: { id: number; name: string } | null;
  address: Address;
  preferences: { key: string; label: string }[];
  started_on: string;
  next_cycle_on: string | null;
  paused: { from: string; until: string } | null;
  pending_plan: { id: number; name: string } | null;
  credit: Money;
  due: { cycle_id: number; state: string; amount: Money; version: number } | null;
  actions: string[];
  version: number;
  customer: { id: number; name: string; email: string; phone: string };
}

export interface CycleCard {
  id: number;
  seq: number;
  starts_on: string;
  ends_on: string;
  state: string;
  amount: Money;
  order: { id: number; number: string; status: string; pay_url: string | null; view_url: string | null } | null;
  payable: boolean;
  version: number;
}

export interface SubscriberDetail extends SubscriberCard {
  timezone: string;
  upcoming: DeliveryCard[];
  cycles: CycleCard[];
  holds: { kind: 'skip' | 'pause'; starts_on: string; ends_on: string; reason: string }[];
  history: { at: string; type: string; data: Record<string, unknown> }[];
  staff_note: string;
  panels: { id: string; title: string; data: unknown }[];
}

export interface SubscribersResponse {
  items: SubscriberCard[];
  total: number;
  pages: number;
  page: number;
  states: Record<string, string>;
}

export interface Check {
  id: string;
  severity: 'block' | 'warn';
  count: number;
  items: Record<string, unknown>[];
}

export interface DayCloseResponse {
  business_date: string;
  date_text: string;
  state: 'open' | 'closed';
  today: string;
  checks: Check[];
  deliveries: { total: number; delivered: number; failed: number; open: number; skipped: number; cancelled: number } | null;
  cash?: {
    deliveries: number;
    expected: Money;
    collected: Money;
    difference: Money;
    balanced: boolean;
    missing: number[];
    out: number[];
    people: { user_id: number; name: string; deliveries: number; expected: Money; collected: Money; counted: Money | null; difference: Money | null }[];
  };
  payments?: {
    received: { count: number; amount: Money };
    outstanding: { count: number; overdue: number; amount: Money };
  };
  summary: { notes?: { text: string; carry_over: { business_date: string; notes: string } | null } } & Record<string, unknown>;
}
