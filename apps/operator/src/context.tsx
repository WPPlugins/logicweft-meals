import { createContext, useCallback, useContext, useEffect, useRef, useState, useSyncExternalStore } from 'react';
import { api, ApiError, type RequestInit2 } from './api';
import type { Config } from './config';
import type { OpsQueue } from './offline/queue';
import type { Registry } from './registry';

export interface AppContextValue {
  config: Config;
  queue: OpsQueue;
  registry: Registry;
  /** Bumps when the feed reports a change. */
  live: number;
  online: boolean;
  go: (path: string) => void;
}

export const AppContext = createContext<AppContextValue | null>(null);

export function useApp(): AppContextValue {
  const value = useContext(AppContext);
  if (!value) throw new Error('useApp needs <AppContext.Provider>.');
  return value;
}

export function useOnline(): boolean {
  return useSyncExternalStore(
    (notify) => {
      window.addEventListener('online', notify);
      window.addEventListener('offline', notify);
      return () => {
        window.removeEventListener('online', notify);
        window.removeEventListener('offline', notify);
      };
    },
    () => navigator.onLine,
  );
}

export function usePending(queue: OpsQueue): ReadonlySet<number> {
  return useSyncExternalStore(
    (notify) => queue.subscribe(notify),
    () => queue.pending(),
  );
}

export function useRegistry<T>(registry: Registry, read: (registry: Registry) => T[]): T[] {
  useSyncExternalStore(registry.subscribe, registry.version);
  return read(registry);
}

/** Safety-net refetch while visible, in case an event was missed. */
export const SAFETY_MS = 60_000;

export interface Resource<T> {
  data: T | null;
  error: ApiError | Error | null;
  loading: boolean;
  reload: () => void;
  /** Replaces the data (after a write answered with the new state, or a 409 with `current`). */
  set: (data: T) => void;
}

/**
 * GETs a path, then again whenever the feed reports a change, the connection returns or a minute passes while the
 * screen is visible. Keeps the last data on a failed refetch, so a Wi-Fi drop leaves the screen usable.
 */
export function useResource<T>(path: string | null): Resource<T> {
  const { config, live, online } = useApp();
  const [data, setData] = useState<T | null>(null);
  const [error, setError] = useState<ApiError | Error | null>(null);
  const [loading, setLoading] = useState<boolean>(path !== null);
  const [tick, setTick] = useState(0);
  const latest = useRef(0);

  useEffect(() => {
    setData(null);
  }, [path]);

  useEffect(() => {
    if (path === null) return;
    const id = ++latest.current;
    setLoading(true);
    api<T>(config, path)
      .then((value) => {
        if (id !== latest.current) return;
        setData(value);
        setError(null);
      })
      .catch((reason: unknown) => {
        if (id !== latest.current) return;
        setError(reason instanceof Error ? reason : new Error(String(reason)));
      })
      .finally(() => {
        if (id === latest.current) setLoading(false);
      });
  }, [config, path, live, online, tick]);

  useEffect(() => {
    if (path === null) return;
    const timer = setInterval(() => {
      if (document.visibilityState === 'visible') setTick((n) => n + 1);
    }, SAFETY_MS);
    return () => clearInterval(timer);
  }, [path]);

  const reload = useCallback(() => setTick((n) => n + 1), []);
  return { data, error, loading, reload, set: setData };
}

/** A write through the REST API (never queued). */
export function useSend() {
  const { config } = useApp();
  return useCallback(<T,>(path: string, init: RequestInit2) => api<T>(config, path, init), [config]);
}

/** How many changes wait to sync, handovers included. */
export function usePendingCount(queue: OpsQueue): number {
  return useSyncExternalStore(
    (notify) => queue.subscribe(notify),
    () => queue.size(),
  );
}
