import { createContext, useCallback, useContext, useEffect, useState } from 'react';
import { ApiError, type Api } from './api';
import type { AdminConfig, T } from './config';

export interface AdminContextValue {
  config: AdminConfig;
  api: Api;
  t: T;
}

export const AdminContext = createContext<AdminContextValue | null>(null);

export function useAdmin(): AdminContextValue {
  const value = useContext(AdminContext);
  if (!value) throw new Error('Admin screens need an AdminContext.');
  return value;
}

export interface Loaded<D> {
  data: D | null;
  error: string;
  loading: boolean;
  reload: () => void;
}

/** Loads data on mount and whenever `key` changes. */
export function useLoad<D>(load: () => Promise<D>, key: string): Loaded<D> {
  const [data, setData] = useState<D | null>(null);
  const [error, setError] = useState('');
  const [loading, setLoading] = useState(true);
  const [tick, setTick] = useState(0);
  useEffect(() => {
    let live = true;
    setLoading(true);
    load()
      .then((d) => {
        if (live) {
          setData(d);
          setError('');
        }
      })
      .catch((e: unknown) => {
        if (live) setError(e instanceof Error ? e.message : String(e));
      })
      .finally(() => {
        if (live) setLoading(false);
      });
    return () => {
      live = false;
    };
    // eslint-disable-next-line react-hooks/exhaustive-deps
  }, [key, tick]);
  const reload = useCallback(() => setTick((n) => n + 1), []);
  return { data, error, loading, reload };
}

/** The message to show for a failed save; conflicts get the shared "someone else changed this" words. */
export function errorText(e: unknown, t: T): string {
  if (e instanceof ApiError && e.isConflict) return t('conflict');
  return e instanceof Error && e.message ? e.message : t('error');
}
