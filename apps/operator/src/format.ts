/** Times and dates in the store's time zone and the user's locale (stored times are UTC; docs/rest.md sends offsets). */
export interface Zone {
  locale: string;
  timezone: string;
}

const safeZone = (zone: Zone): string | undefined => {
  try {
    new Intl.DateTimeFormat('en', { timeZone: zone.timezone });
    return zone.timezone;
  } catch {
    return undefined;
  }
};

export function timeOf(iso: string, zone: Zone): string {
  const tz = safeZone(zone);
  return new Intl.DateTimeFormat(zone.locale, { hour: 'numeric', minute: '2-digit', ...(tz ? { timeZone: tz } : {}) }).format(new Date(iso));
}

export function dayOf(iso: string, zone: Zone, style: 'long' | 'short' = 'long'): string {
  const tz = safeZone(zone);
  const options: Intl.DateTimeFormatOptions =
    style === 'long' ? { weekday: 'long', day: 'numeric', month: 'long' } : { weekday: 'short', day: 'numeric', month: 'short' };
  return new Intl.DateTimeFormat(zone.locale, { ...options, ...(tz ? { timeZone: tz } : {}) }).format(new Date(iso));
}

/** Y-m-d of an instant in the store's time zone. */
export function ymdOf(date: Date, zone: Zone): string {
  const tz = safeZone(zone);
  const parts = new Intl.DateTimeFormat('en-CA', { year: 'numeric', month: '2-digit', day: '2-digit', ...(tz ? { timeZone: tz } : {}) }).formatToParts(date);
  const get = (type: string) => parts.find((p) => p.type === type)?.value ?? '';
  return `${get('year')}-${get('month')}-${get('day')}`;
}

/** Adds days to a Y-m-d (calendar arithmetic, no time zone). */
export function addDays(ymd: string, days: number): string {
  const [y, m, d] = ymd.split('-').map(Number) as [number, number, number];
  const date = new Date(Date.UTC(y, m - 1, d + days));
  return date.toISOString().slice(0, 10);
}

/** Monday of the week a Y-m-d is in. */
export function weekStart(ymd: string): string {
  const [y, m, d] = ymd.split('-').map(Number) as [number, number, number];
  const weekday = new Date(Date.UTC(y, m - 1, d)).getUTCDay(); // 0 = Sunday.
  return addDays(ymd, -((weekday + 6) % 7));
}

/** A Y-m-d at noon UTC, for formatting a calendar day without crossing midnight in any zone. */
export const noonOf = (ymd: string): string => `${ymd}T12:00:00Z`;

/** A countdown as h:mm:ss or m:ss. */
export function countdown(ms: number): string {
  const total = Math.max(0, Math.round(Math.abs(ms) / 1000));
  const h = Math.floor(total / 3600);
  const m = Math.floor((total % 3600) / 60);
  const s = total % 60;
  const pad = (n: number) => String(n).padStart(2, '0');
  return h > 0 ? `${h}:${pad(m)}:${pad(s)}` : `${m}:${pad(s)}`;
}
