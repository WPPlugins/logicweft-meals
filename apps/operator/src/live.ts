/**
 * Live updates by polling (docs/spec.md: every 15 seconds on visible screens, no external websocket). The core's
 * FeedPoller asks `ops/feed` with `If-None-Match`, so an unchanged store costs a 304; Meals waits `pollMs` (15 s)
 * while the app is visible instead of the core's 3 s, and a minute while it is hidden. Any event bumps the live
 * version, and the screen on show refetches its data.
 */
import { FeedPoller, HIDDEN_MS, VISIBLE_MS, type FeedEvent, type FeedPage } from '@logicweft/wc-ops-core-ui';
import { api, ns, type ApiConfig } from './api';

export const HIDDEN_POLL_MS = 60_000;

/** The core's wait, stretched to Meals's: visible → pollMs, hidden → a minute, back-off kept. */
export function pollDelay(coreMs: number, pollMs: number): number {
  if (coreMs === VISIBLE_MS) return pollMs;
  if (coreMs === HIDDEN_MS) return HIDDEN_POLL_MS;
  if (coreMs === 0) return 0;
  return Math.max(coreMs, pollMs);
}

export interface LiveOptions {
  config: ApiConfig & { pollMs: number };
  onEvents: (events: FeedEvent[], reset: boolean) => void;
  visible?: () => boolean;
}

export function startLive(options: LiveOptions): FeedPoller {
  const visible = options.visible ?? (() => document.visibilityState === 'visible');
  const poller = new FeedPoller({
    fetch: (since, etag) =>
      api<FeedPage | null>(options.config, `${ns('ops/feed')}?since=${since}`, { headers: { 'If-None-Match': etag } }),
    onEvents: options.onEvents,
    visible,
    schedule: (run, ms) => setTimeout(run, pollDelay(ms, options.config.pollMs)),
    cancel: (handle) => clearTimeout(handle as ReturnType<typeof setTimeout>),
  });
  poller.start(0);
  return poller;
}
