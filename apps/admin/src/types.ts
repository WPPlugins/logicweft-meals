/** Shapes of the admin routes (docs/rest.md "Admin"). */
export interface Money {
  amount: string;
  formatted: string;
  currency: string;
}

export interface PlanRules {
  plan_id: number;
  kind: 'choose' | 'fixed';
  cycle_length: 'week' | 'month';
  meals_per_delivery: number;
  /** ISO weekdays, 1 = Monday … 7 = Sunday. */
  delivery_days: number[];
  cutoff_mode: 'week' | 'delivery';
  cutoff_days: number;
  cutoff_time: string;
  default_rule: 'chef' | 'repeat';
  skip_policy: 'reduce' | 'credit';
  delivery_value: string | null;
  extras: boolean;
  active: boolean;
  /** 0 = the plan has no rules row yet (starting rules from settings). */
  version: number;
  applies_from?: string | null;
}

export interface PlanRow {
  id: number;
  name: string;
  status: string;
  price: Money;
  edit_url: string;
  view_url: string;
  has_rules: boolean;
  rules: PlanRules;
  first_delivery: { date: string; cutoff_at: string } | null;
}

export interface PlansPayload {
  plans: PlanRow[];
  new_url: string;
  timezone: string;
}

export interface MealCard {
  id: number;
  name: string;
  image: { src: string; srcset: string; alt: string } | null;
  description: string;
  allergens: string[];
  diet_labels: string[];
  unsuitable_for: string[];
  price: Money;
  status: string;
  default: boolean;
  extra: boolean;
}

export interface MealsPayload {
  items: MealCard[];
  total: number;
  new_url: string;
}

export interface MenuItemRow {
  meal_id: number;
  /** `Y-m-d`, or null for every delivery day of the week. */
  delivery_date: string | null;
  is_default: boolean;
  default_rank: number;
  extra: boolean;
  sort: number;
  meal?: MealCard;
}

export interface MenuWeek {
  week_start: string;
  menu: { id: number; plan_id: number; week_start: string; status: 'draft' | 'published'; published_at: string | null; version: number } | null;
  days: { date: string; closed: boolean; reason: string; capacity: number; taken: number; cutoff_at: string | null }[];
  items: MenuItemRow[];
  /** Delivery dates without an included dish (publishing is refused until filled). */
  missing: string[];
}

export interface MenusPayload {
  plan_id: number;
  rules: PlanRules;
  from: string;
  timezone: string;
  weeks: MenuWeek[];
}

export interface KitchenDay {
  date: string;
  capacity: number;
  taken: number;
  closed: boolean;
  reason: string;
  version: number;
}

export interface KitchenDaysPayload {
  default_capacity: number;
  timezone: string;
  today: string;
  days: KitchenDay[];
}

export interface Slot {
  id: number;
  label: string;
  starts: string;
  ends: string;
  weekdays: number[];
  capacity: number;
  active: boolean;
  sort: number;
  version: number;
}

export interface SlotsPayload {
  slots: Slot[];
  default_capacity: number;
  timezone: string;
}

export interface Zone {
  id: number;
  name: string;
  postcodes: string[];
  fee: string;
  min_order: string;
  active: boolean;
  sort: number;
  version: number;
}

export interface ZonesPayload {
  zones: Zone[];
  currency: { code: string; symbol: string; decimals: number };
}

export interface SettingChoice {
  value: string;
  label: string;
}

export interface SettingField {
  key: string;
  type: string;
  tab: string;
  label: string;
  help?: string;
  min?: number | string;
  max?: number | string;
  empty?: boolean;
  choices?: SettingChoice[];
}

export interface SettingsPayload {
  tabs: { id: string; label: string }[];
  fields: SettingField[];
  values: Record<string, unknown>;
  version: string;
}
