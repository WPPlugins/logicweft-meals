import type { Config } from './config';

/** An error the server answered with; `status` lets the core offline queue tell refusals from network failures. */
export class ApiError extends Error {
  constructor(
    message: string,
    readonly status: number,
    readonly code: string = '',
    readonly data: Record<string, unknown> = {},
  ) {
    super(message);
  }

  /** 409 lwmeals_conflict: someone else changed it; `data.current` holds it as it is now (docs/rest.md). */
  get isConflict(): boolean {
    return this.status === 409 && this.code === 'lwmeals_conflict';
  }
}

export type ApiConfig = Pick<Config, 'restRoot' | 'nonce'>;

export interface RequestInit2 {
  method?: string;
  body?: unknown;
  headers?: Record<string, string>;
}

/** A REST request with the REST nonce, under the REST root. Resolves null for a 304. Network failures reject with a TypeError. */
export async function api<T>(config: ApiConfig, path: string, init: RequestInit2 = {}): Promise<T> {
  const url = new URL(config.restRoot + path.replace(/^\//, ''), window.location.href);
  const response = await fetch(url.toString(), {
    method: init.method ?? 'GET',
    credentials: 'same-origin',
    headers: {
      ...(config.nonce ? { 'X-WP-Nonce': config.nonce } : {}),
      ...(init.body === undefined ? {} : { 'Content-Type': 'application/json' }),
      ...init.headers,
    },
    body: init.body === undefined ? null : JSON.stringify(init.body),
  });
  if (response.status === 304) return null as T;
  const json = (await response.json().catch(() => null)) as
    | ({ message?: string; code?: string; data?: Record<string, unknown> } & Record<string, unknown>)
    | null;
  if (!response.ok) {
    throw new ApiError(json?.message ?? response.statusText, response.status, json?.code ?? '', json?.data ?? {});
  }
  return json as T;
}

/** `lwmeals/v1/<path>`. */
export const ns = (path: string): string => `lwmeals/v1/${path.replace(/^\//, '')}`;
