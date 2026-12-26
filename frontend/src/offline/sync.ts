import { ApiError, type ApiClient } from '../api/client';
import { saveReading, type Comparison, type Reading, type ReadingRequest } from '../api/readings';
import type { Warning } from '../plausibility';
import { recordSaved } from './due-cache';
import { recordRecentReading } from './recent-readings';
import type { OfflineStore, QueuedReading } from './store';

/**
 * Überträgt Einträge aus der Warteschlange (SPEC 5.6).
 *
 * Jeder Eintrag trägt seine client_uuid. Geht die Antwort unterwegs verloren und
 * wird erneut gesendet, liefert der Server das gespeicherte Ergebnis statt eines
 * zweiten Eintrags.
 */

export type Delivery =
  | { kind: 'saved'; reading: Reading; comparison: Comparison }
  | { kind: 'confirm'; warnings: Warning[] }
  | { kind: 'conflict'; server: Reading | null }
  | { kind: 'rejected'; code: string | null }
  /** Kein Netz oder Server gerade nicht bereit: bleibt in der Warteschlange. */
  | { kind: 'offline' }
  /** Gerät nicht mehr angemeldet: bleibt liegen, bis es wieder gekoppelt ist. */
  | { kind: 'signedOut' };

/** Diese Antworten sagen nichts über den Eintrag, später erneut versuchen. */
function isTransient(error: unknown): boolean {
  if (!(error instanceof ApiError)) {
    return true;
  }
  return error.status >= 500 || error.status < 400 || error.status === 408 || error.status === 429;
}

/** Sendet einen Eintrag und hält das Ergebnis in der Warteschlange fest. */
export async function deliver(
  client: ApiClient,
  store: OfflineStore,
  entry: QueuedReading,
): Promise<Delivery> {
  const { readingDate, request } = entry;
  const uuid = request.client_uuid;
  let delivery: Delivery;
  try {
    delivery = await saveReading(client, readingDate, request);
  } catch (error) {
    if (isTransient(error)) {
      return { kind: 'offline' };
    }
    const apiError = error as ApiError;
    if (apiError.status === 401) {
      return { kind: 'signedOut' };
    }
    delivery = { kind: 'rejected', code: apiError.code };
  }
  try {
    if (delivery.kind === 'saved') {
      await store.remove(readingDate, uuid);
      await recordSaved(store, delivery.reading);
      await recordRecentReading(store, delivery.reading);
    } else {
      await store.setState(readingDate, uuid, delivery);
    }
  } catch {
    // Ohne nutzbare IndexedDB zählt allein die Antwort des Servers.
  }
  return delivery;
}

export interface Syncer {
  /** Überträgt alle wartenden Einträge. Läuft schon eine Übertragung, wird auf sie gewartet. */
  run(): Promise<void>;
  /** Meldet Änderungen an der Warteschlange, etwa für den Startbildschirm. */
  subscribe(listener: () => void): () => void;
  /** Eine Übertragung anderswo, etwa im Service Worker, hat etwas geändert. */
  notifyChanged(): void;
  /** Speichert zuerst auf dem Gerät und versucht dann sofort zu übertragen. */
  submit(
    readingDate: string,
    request: ReadingRequest,
    now: Date,
  ): Promise<Delivery | { kind: 'failed' }>;
}

/**
 * @param onOffline wird gerufen, wenn etwas wegen fehlenden Netzes liegen bleibt,
 *   etwa um Background Sync anzumelden
 */
export function createSyncer(
  client: ApiClient,
  store: OfflineStore,
  onOffline: () => void = () => undefined,
): Syncer {
  const listeners = new Set<() => void>();
  let running: Promise<void> | null = null;

  const notify = () => listeners.forEach((listener) => listener());

  /** Liefert, ob sich an der Warteschlange etwas geändert hat. */
  async function runOnce(): Promise<boolean> {
    let changed = false;
    for (const entry of await store.all()) {
      if (entry.state.kind !== 'pending') {
        continue;
      }
      const delivery = await deliver(client, store, entry);
      if (delivery.kind === 'offline') {
        onOffline();
      }
      if (delivery.kind === 'offline' || delivery.kind === 'signedOut') {
        break;
      }
      changed = true;
    }
    return changed;
  }

  return {
    run() {
      running ??= runOnce()
        .then((changed) => {
          if (changed) {
            notify();
          }
        })
        .catch(() => undefined)
        .finally(() => {
          running = null;
        });
      return running;
    },
    subscribe(listener) {
      listeners.add(listener);
      return () => listeners.delete(listener);
    },
    notifyChanged: notify,
    async submit(readingDate, request, now) {
      const entry: QueuedReading = {
        readingDate,
        request,
        queuedAt: now.toISOString(),
        state: { kind: 'pending' },
      };
      let stored = true;
      try {
        await store.put(entry);
      } catch {
        // Ohne IndexedDB, etwa in einem sehr alten Browser, bleibt nur das direkte Senden.
        stored = false;
      }
      const delivery = await deliver(client, store, entry);
      if (stored && delivery.kind === 'offline') {
        onOffline();
      }
      notify();
      if (!stored && (delivery.kind === 'offline' || delivery.kind === 'signedOut')) {
        return { kind: 'failed' };
      }
      return delivery;
    },
  };
}
