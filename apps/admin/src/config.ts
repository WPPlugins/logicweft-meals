/** What PHP puts on the page (`window.LwmealsAdmin`, Menus\Admin\Screens::config). */
export type ScreenId = 'plans' | 'menus' | 'kitchen-days' | 'zones' | 'slots' | 'settings';

export interface AdminConfig {
  screen: ScreenId;
  restRoot: string;
  /** REST nonce (`wp_rest`), sent as X-WP-Nonce. */
  nonce: string;
  /** BCP 47 locale for dates (`determine_locale()`). */
  locale: string;
  /** ISO weekday menu weeks start on (setting `week_starts_on`, 1 = Monday). */
  weekStart: number;
  /** Today in the site's time zone, `Y-m-d`. */
  today: string;
  timezone: string;
  /** Links to the other Meals screens. */
  links: Record<ScreenId, string>;
  /** Add a new product (meal or plan). */
  newProduct: string;
  /** Key => label lists: allergens, diet labels, the business's food preferences. */
  lists: { allergens: Record<string, string>; diet_labels: Record<string, string>; preferences: Record<string, string> };
  /** Every word the screens show, translated by PHP (AdminStrings). */
  labels: Record<string, string>;
}

declare global {
  interface Window {
    LwmealsAdmin?: AdminConfig;
  }
}

export function readConfig(): AdminConfig | null {
  const config = window.LwmealsAdmin;
  return config && typeof config.restRoot === 'string' ? config : null;
}

/** A translated word; the key itself when PHP sent none (a test keeps the two lists equal). */
export function makeT(labels: Record<string, string>) {
  return (key: string, ...args: (string | number)[]): string => {
    let i = 0;
    return (labels[key] ?? key).replace(/%(\d+\$)?[sd]/g, (match, pos?: string) => {
      const index = pos ? Number(pos.slice(0, -1)) - 1 : i++;
      const value = args[index];
      return value === undefined ? match : String(value);
    });
  };
}

export type T = ReturnType<typeof makeT>;
