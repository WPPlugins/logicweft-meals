interface WpI18n {
  __: (text: string, domain: string) => string;
  _n: (single: string, plural: string, n: number, domain: string) => string;
  sprintf: (format: string, ...args: unknown[]) => string;
}

function i18n(): WpI18n | undefined {
  return (window as unknown as { wp?: { i18n?: WpI18n } }).wp?.i18n;
}

/** WordPress's `__()` (script translations of the `lwmeals-storefront` handle); the text itself without it. */
export function __(text: string, domain: 'logicweft-meals'): string {
  return i18n()?.__(text, domain) ?? text;
}

/** WordPress's `_n()`. */
export function _n(single: string, plural: string, n: number, domain: 'logicweft-meals'): string {
  return i18n()?._n(single, plural, n, domain) ?? (n === 1 ? single : plural);
}

/** `%s` / `%d` / `%1$s` replacement, like WordPress's sprintf. */
export function sprintf(format: string, ...args: Array<string | number>): string {
  const wp = i18n();
  if (wp) return wp.sprintf(format, ...args);
  let i = 0;
  return format.replace(/%(\d+\$)?[sd]/g, (_m, pos: string | undefined) => String(pos ? args[parseInt(pos, 10) - 1] : args[i++]));
}
