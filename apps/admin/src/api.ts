import type { AdminConfig } from './config';

/** A REST error (`WP_Error`): `code` is `lwmeals_*` or `rest_*`, `message` is already translated. */
export class ApiError extends Error {
  constructor(
    message: string,
    public readonly code: string,
    public readonly status: number,
    public readonly data: Record<string, unknown> = {},
  ) {
    super(message);
  }

  get isConflict(): boolean {
    return this.code === 'lwmeals_conflict';
  }

  /** Field => error code (`400 lwmeals_bad_request`, docs/rest.md conventions). */
  get fields(): Record<string, string> {
    const errors = this.data.fields;
    return errors && typeof errors === 'object' ? (errors as Record<string, string>) : {};
  }
}

export type Query = Record<string, string | number | undefined>;

export interface Api {
  get<T>(path: string, query?: Query): Promise<T>;
  send<T>(method: 'POST' | 'PUT' | 'DELETE', path: string, body: unknown): Promise<T>;
}

/** Builds a route URL from the REST root, with pretty permalinks (`/wp-json/…/`) or without (`?rest_route=…/`). */
export function routeUrl(root: string, path: string, query?: Query): string {
  const clean = path.replace(/^\//, '');
  const u = new URL(root, document.baseURI);
  const plain = u.searchParams.get('rest_route');
  if (plain !== null) {
    u.searchParams.set('rest_route', `${plain.replace(/\/?$/, '/')}${clean}`);
  } else {
    u.pathname = `${u.pathname.replace(/\/?$/, '/')}${clean}`;
  }
  Object.entries(query ?? {}).forEach(([k, v]) => {
    if (v !== undefined && v !== '') u.searchParams.set(k, String(v));
  });
  return /^https?:/.test(root) ? u.toString() : `${u.pathname}${u.search}`;
}

export function createApi(config: Pick<AdminConfig, 'restRoot' | 'nonce'>, fetcher: typeof fetch = fetch): Api {
  const request = async <T>(method: string, path: string, query?: Query, body?: unknown): Promise<T> => {
    const response = await fetcher(routeUrl(config.restRoot, path, query), {
      method,
      credentials: 'same-origin',
      headers: {
        'X-WP-Nonce': config.nonce,
        Accept: 'application/json',
        ...(body === undefined ? {} : { 'Content-Type': 'application/json' }),
      },
      ...(body === undefined ? {} : { body: JSON.stringify(body) }),
    });
    const json: unknown = await response.json().catch(() => null);
    if (!response.ok) {
      const err = (json ?? {}) as { code?: string; message?: string; data?: Record<string, unknown> };
      throw new ApiError(err.message ?? response.statusText, err.code ?? 'lwmeals_error', response.status, err.data ?? {});
    }
    return json as T;
  };
  return {
    get: (path, query) => request('GET', path, query),
    send: (method, path, body) => request(method, path, undefined, body),
  };
}
