import type { OfflineStore } from '../offline/store';
import type { Syncer } from '../offline/sync';

/**
 * Logik des Service Workers, getrennt von den Browser-Typen des Workers, damit
 * sie im Unittest läuft.
 */

export const SYNC_TAG = 'gradmesser-sync';
export const SYNCED_MESSAGE = 'gradmesser-synced';

export interface SyncEventLike {
  tag: string;
  waitUntil(promise: Promise<unknown>): void;
}

export interface ClientLike {
  postMessage(message: unknown): void;
}

/** workbox-window schickt diese Nachricht, wenn die App das Update übernimmt. */
export function handleMessage(data: unknown, skipWaiting: () => void): void {
  if (
    typeof data === 'object' &&
    data !== null &&
    (data as { type?: unknown }).type === 'SKIP_WAITING'
  ) {
    skipWaiting();
  }
}

/**
 * Überträgt alle wartenden Einträge. Ein Fehler lässt den Browser es später
 * erneut versuchen, solange noch etwas wartet.
 */
export async function deliverAll(syncer: Syncer, store: OfflineStore): Promise<void> {
  await syncer.run();
  const waiting = (await store.all()).filter((entry) => entry.state.kind === 'pending');
  if (waiting.length > 0) {
    throw new Error('Noch nicht alle Ablesungen übertragen');
  }
}

/** Background Sync: Übertragen auch bei geschlossener App (SPEC 5.6). */
export function handleSync(
  event: SyncEventLike,
  deliver: () => Promise<void>,
  clients: () => Promise<readonly ClientLike[]>,
): void {
  if (event.tag !== SYNC_TAG) {
    return;
  }
  event.waitUntil(
    deliver().finally(async () => {
      // Offene Seiten zeigen danach den neuen Stand.
      for (const client of await clients()) {
        client.postMessage({ type: SYNCED_MESSAGE });
      }
    }),
  );
}
