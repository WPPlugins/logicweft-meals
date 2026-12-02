/**
 * The core offline queue's store (`QueueStore`, wc-ops-core ADR-001 §6) over IndexedDB. The core leaves the
 * database to the plugin; Meals keeps one tiny object store instead of shipping Dexie, which keeps the first load
 * small. Without IndexedDB (private mode on some browsers) it falls back to the core's memory queue.
 */
import { memoryQueue, type QueuedOp, type QueueStore } from '@logicweft/wc-ops-core-ui';

export const DB_NAME = 'lwmeals-operator';
export const STORE = 'queue';

function request<T>(req: IDBRequest<T>): Promise<T> {
  return new Promise((resolve, reject) => {
    req.onsuccess = () => resolve(req.result);
    req.onerror = () => reject(req.error);
  });
}

export function openDb(factory: IDBFactory, name = DB_NAME): Promise<IDBDatabase> {
  return new Promise((resolve, reject) => {
    const open = factory.open(name, 1);
    open.onupgradeneeded = () => {
      const store = open.result.createObjectStore(STORE, { keyPath: 'opId' });
      store.createIndex('queuedAt', 'queuedAt');
    };
    open.onsuccess = () => resolve(open.result);
    open.onerror = () => reject(open.error);
  });
}

export function idbQueue(factory: IDBFactory | undefined = globalThis.indexedDB, name = DB_NAME): QueueStore {
  if (!factory) return memoryQueue();
  let db: Promise<IDBDatabase> | null = null;
  const fallback = memoryQueue();
  let failed = false;
  const store = async (mode: IDBTransactionMode): Promise<IDBObjectStore | null> => {
    if (failed) return null;
    try {
      db ??= openDb(factory, name);
      return (await db).transaction(STORE, mode).objectStore(STORE);
    } catch {
      failed = true;
      return null;
    }
  };
  return {
    add: async (op) => {
      const s = await store('readwrite');
      if (!s) return fallback.add(op);
      await request(s.put(op));
    },
    all: async () => {
      const s = await store('readonly');
      if (!s) return fallback.all();
      return (await request(s.index('queuedAt').getAll())) as QueuedOp[];
    },
    remove: async (opId) => {
      const s = await store('readwrite');
      if (!s) return fallback.remove(opId);
      await request(s.delete(opId));
    },
    clear: async () => {
      const s = await store('readwrite');
      if (!s) return fallback.clear();
      await request(s.clear());
    },
  };
}
