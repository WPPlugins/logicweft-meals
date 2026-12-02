import { config } from './config';

/** A local Y-m-d as a weekday and date in the site's language ("Tuesday 9 December"). */
export function day(date: string, options: Intl.DateTimeFormatOptions = { weekday: 'long', day: 'numeric', month: 'long' }): string {
  const [y, m, d] = date.split('-').map((n) => parseInt(n, 10));
  const at = new Date(Date.UTC(y ?? 1970, (m ?? 1) - 1, d ?? 1, 12));
  return new Intl.DateTimeFormat(config().locale, { ...options, timeZone: 'UTC' }).format(at);
}

/** The site's time zone when the browser knows it, so cut-offs read the same as the delivery dates they belong to. */
function siteZone(): string | undefined {
  try {
    new Intl.DateTimeFormat('en', { timeZone: config().timezone });
    return config().timezone;
  } catch {
    return undefined;
  }
}

/** A moment in the business's time zone ("Saturday 28 November, 11:59 pm"), wherever the customer's device is. */
export function moment(iso: string | null): string {
  if (!iso) return '';
  const zone = siteZone();
  return new Intl.DateTimeFormat(config().locale, { weekday: 'long', day: 'numeric', month: 'long', hour: 'numeric', minute: '2-digit', ...(zone ? { timeZone: zone } : {}) }).format(new Date(iso));
}

/** Y-m-d plus some days. */
export function addDays(date: string, days: number): string {
  const [y, m, d] = date.split('-').map((n) => parseInt(n, 10));
  const at = new Date(Date.UTC(y ?? 1970, (m ?? 1) - 1, (d ?? 1) + days, 12));
  return at.toISOString().slice(0, 10);
}

/** A human label for a key without one ("no_nuts" → "No nuts"). */
export function humanize(key: string): string {
  const text = key.replace(/_/g, ' ');
  return text.charAt(0).toUpperCase() + text.slice(1);
}
