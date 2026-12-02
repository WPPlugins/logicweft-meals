/** The shapes of docs/rest.md (public and me/* routes). */
export interface Money {
  amount: string;
  formatted: string;
  currency: string;
}

export interface Image {
  src: string;
  srcset: string;
  alt: string;
}

export interface PlanCard {
  id: number;
  name: string;
  image: Image | null;
  description?: string;
  kind: 'choose' | 'fixed';
  cycle_length: 'week' | 'month';
  meals_per_delivery: number;
  delivery_days: number[];
  price: Money;
  price_per_meal?: Money;
  diet_labels?: string[];
  cutoff: { mode: 'week' | 'delivery'; days: number; time: string };
  extras: boolean;
  first_delivery?: { date: string; cutoff_at: string | null; price: Money } | null;
}

export interface Labels {
  allergens: Record<string, string>;
  diet_labels: Record<string, string>;
  preferences: Record<string, string>;
}

export interface PlansResponse {
  timezone: string;
  ready: boolean;
  plans: PlanCard[];
  labels: Labels;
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

export interface CoverageResponse {
  covered: boolean | null;
  zone: { id: number; name: string; fee: Money; min_order: Money } | null;
  slots: SlotCard[];
  first_delivery: { date: string; cutoff_at: string | null; dates: string[] } | null;
}

export interface MealCard {
  id: number;
  name: string;
  image: Image | null;
  description: string;
  allergens: string[];
  diet_labels: string[];
  unsuitable_for: string[];
  price: Money;
  default: boolean;
  extra: boolean;
  date: string | null;
}

export interface MenuResponse {
  plan_id: number;
  week_start: string;
  published: boolean;
  days: Array<{ date: string; closed: boolean; reason: string; items: MealCard[] }>;
  extras: MealCard[];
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
}

export type Action = 'pick' | 'skip' | 'pause' | 'resume' | 'change_plan' | 'cancel' | 'restart' | 'pay';

export interface SubscriptionCard {
  id: number;
  state: string;
  state_label: string;
  plan: PlanCard | null;
  slot: SlotCard | null;
  zone: { id: number; name: string } | null;
  address: Address;
  preferences: string[];
  started_on: string;
  next_cycle_on: string | null;
  paused: { from: string; until: string } | null;
  pending_plan: PlanCard | null;
  credit: Money;
  due: { cycle_id: number; amount: Money; pay_url: string; cutoff_at: string | null } | null;
  actions: Action[];
  version: number;
}

export interface DeliveryCard {
  id: number | null;
  date: string;
  state: string;
  slot: SlotCard | null;
  meals: Array<{ meal_id: number; name: string; qty: number; source: string; extra: boolean }>;
  cutoff_at: string | null;
  locked: boolean;
  skipped: boolean;
  paused: boolean;
  closed: boolean;
  flags: string[];
  version: number | null;
}

export interface CycleCard {
  id: number;
  seq: number;
  starts_on: string;
  ends_on: string;
  state: string;
  state_label: string;
  amount: Money;
  credit_applied: Money;
  skipped_value: Money;
  order: { id: number; number: string; status: string; pay_url: string | null; view_url: string } | null;
  extras_order: { id: number; number: string; status: string; pay_url: string | null; view_url: string } | null;
  cutoff_at: string | null;
  version: number;
}

export interface SubscriptionDetail extends SubscriptionCard {
  upcoming: DeliveryCard[];
  cycles: CycleCard[];
  history: Array<{ at: string | null; type: string; message: string }>;
  timezone: string;
}

export interface PickLine {
  meal_id: number;
  qty: number;
  source?: string;
}

export interface PicksDay {
  date: string;
  closed: boolean;
  skipped: boolean;
  cutoff_at: string | null;
  locked: boolean;
  picks: PickLine[];
  extras: Array<{ meal_id: number; qty: number; price?: Money }>;
  offered: number[];
  offered_extras: number[];
}

export interface PicksWeek {
  week_start: string;
  cutoff_at: string | null;
  locked: boolean;
  published: boolean;
  required_per_delivery: number;
  plan_kind: 'choose' | 'fixed';
  extras_on: boolean;
  days: PicksDay[];
  menu: MealCard[];
  extras_menu: MealCard[];
  timezone: string;
  version: number;
}

export interface StorefrontConfig {
  editor: boolean;
  rest: string;
  nonce: string;
  restNonce: string;
  timezone: string;
  locale: string;
  currency: string;
  country: string;
  loggedIn: boolean;
  accountUrl: string;
  loginUrl: string;
  checkoutUrl: string;
  requireSlot: boolean;
  preferences: Record<string, string>;
  cancelReasons: Record<string, string>;
}
