/**
 * Delivery changes that survive a Wi-Fi drop (docs/spec.md "Behaviour requirements"): packing ticks, "out",
 * "delivered" and "failed" run at once when online; offline, or when the request cannot reach the server, they are
 * queued in IndexedDB with an op id and the delivery version the user saw, and replayed in order when the connection
 * returns, through the core's runner and replay. The server answers a replay it already has with `changed: false`
 * (the delivery is at that state), so nothing is applied twice; one it refuses (409 someone else changed it, 422) is
 * dropped and reported. Anything that takes capacity (a manager's change to picks, skips or pauses) and the route
 * order are never queued: they go through api() directly and fail offline with a message.
 */
import { replay, runner, type QueuedOp, type QueueStore, type ReplayResult } from '@logicweft/wc-ops-core-ui';
import { api, ns, type ApiConfig } from '../api';
import { uuid } from '../uuid';

export interface OpsQueueOptions {
  config: ApiConfig;
  store: QueueStore;
  online?: () => boolean;
  newId?: () => string;
  now?: () => number;
  send?: (op: QueuedOp) => Promise<unknown>;
}

export interface Outcome<T = unknown> {
  queued: boolean;
  opId: string;
  result?: T;
}

/** The delivery an op is about: `lwmeals/v1/ops/deliveries/41/state` → 41. */
export const DELIVERY_PATH = /^lwmeals\/v1\/ops\/deliveries\/(\d+)\/(state|delivered|failed)$/;

/** Paths the queue may hold; anything else must reach the server now. */
export const QUEUEABLE = [DELIVERY_PATH];

export function isQueueable(path: string): boolean {
  return QUEUEABLE.some((pattern) => pattern.test(path));
}

export class OpsQueue {
  private readonly listeners = new Set<() => void>();
  private pendingIds: ReadonlySet<number> = new Set<number>();
  private pendingCount = 0;
  private replaying: Promise<ReplayResult> | null = null;

  constructor(private readonly options: OpsQueueOptions) {}

  private online(): boolean {
    return this.options.online ? this.options.online() : navigator.onLine;
  }

  private send = (op: QueuedOp): Promise<unknown> =>
    this.options.send ? this.options.send(op) : api(this.options.config, op.request.path, { method: op.request.method, body: op.request.body });

  /** Runs a queueable write now or queues it. A server refusal (an error with a status) is thrown, never queued. */
  async run<T>(path: string, body: Record<string, unknown>): Promise<Outcome<T>> {
    if (!isQueueable(path)) throw new Error(`${path} is not queueable.`);
    const opId = this.options.newId ? this.options.newId() : uuid();
    const run = runner({
      store: this.options.store,
      send: this.send,
      online: () => this.online(),
      newId: () => opId,
      ...(this.options.now ? { now: this.options.now } : {}),
    });
    const result = await run({ path, method: 'POST', body: { ...body, op_id: opId } });
    const queued = typeof result === 'object' && result !== null && (result as { queued?: unknown }).queued === true;
    if (queued) await this.refresh();
    return { queued, opId, ...(queued ? {} : { result: result as T }) };
  }

  /** Packed, not packed, or out. */
  state(deliveryId: number, to: 'scheduled' | 'packed' | 'out', version: number) {
    return this.run(ns(`ops/deliveries/${deliveryId}/state`), { to, version });
  }

  /** Delivered, with the cash collected when cash is due. */
  delivered(deliveryId: number, version: number, extra: Record<string, unknown> = {}) {
    return this.run(ns(`ops/deliveries/${deliveryId}/delivered`), { version, ...extra });
  }

  /** A failed delivery. */
  failed(deliveryId: number, version: number, reason: string) {
    return this.run(ns(`ops/deliveries/${deliveryId}/failed`), { version, reason });
  }

  /** Sends what is queued, oldest first (once at a time). Refused ops are dropped and returned. */
  sync(): Promise<ReplayResult> {
    this.replaying ??= replay(this.options.store, this.send).finally(() => {
      this.replaying = null;
      return this.refresh();
    });
    return this.replaying;
  }

  /** Delivery ids with a change waiting to sync. */
  pending(): ReadonlySet<number> {
    return this.pendingIds;
  }

  /** Every op waiting. */
  size(): number {
    return this.pendingCount;
  }

  async refresh(): Promise<void> {
    const ops = await this.options.store.all();
    const ids = new Set<number>();
    for (const op of ops) {
      const match = DELIVERY_PATH.exec(op.request.path);
      if (match) ids.add(Number(match[1]));
    }
    this.pendingIds = ids;
    this.pendingCount = ops.length;
    this.listeners.forEach((listener) => listener());
  }

  subscribe(listener: () => void): () => void {
    this.listeners.add(listener);
    return () => this.listeners.delete(listener);
  }

  /** Log out: nothing queued may replay under the next user. */
  async clear(): Promise<void> {
    await this.options.store.clear();
    await this.refresh();
  }
}
