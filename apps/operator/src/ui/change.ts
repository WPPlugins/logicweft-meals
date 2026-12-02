/**
 * Runs a delivery change through the offline queue and sorts out what came back: done (with the new card), queued
 * (offline), conflict (someone else changed it; the current card is shown), or an error to show.
 */
import { ApiError } from '../api';
import { t, type Config } from '../config';
import type { Outcome } from '../offline/queue';
import type { ChangeResponse, StaffDelivery } from '../types';

export type ChangeResult =
  | { kind: 'done'; delivery: StaffDelivery }
  | { kind: 'queued' }
  | { kind: 'conflict'; delivery: StaffDelivery }
  | { kind: 'error'; message: string };

export async function runChange(config: Config, run: () => Promise<Outcome<unknown>>): Promise<ChangeResult> {
  try {
    const out = await run();
    if (out.queued) return { kind: 'queued' };
    return { kind: 'done', delivery: (out.result as ChangeResponse).delivery };
  } catch (error) {
    if (error instanceof ApiError && error.isConflict && error.data.current) {
      return { kind: 'conflict', delivery: error.data.current as StaffDelivery };
    }
    if (error instanceof ApiError) return { kind: 'error', message: error.message || t(config, 'actionFailed') };
    return { kind: 'error', message: t(config, 'needsConnection') };
  }
}
