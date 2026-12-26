import { openDB, type DBSchema, type IDBPDatabase } from 'idb';
import type { Reading, ReadingRequest } from '../api/readings';
import type { Warning } from '../plausibility';

/**
 * Ablesungen und zuletzt bekannte Stände auf dem Gerät (SPEC 5.6).
 *
 * Gespeichert wird immer zuerst hier und erst dann übertragen. So geht ein
 * Eintrag auch dann nicht verloren, wenn das Netz mitten im Senden wegbricht.
 */

/** Stand eines Eintrags in der Warteschlange. */
export type QueueState =
  | { kind: 'pending' }
  | { kind: 'confirm'; warnings: Warning[] }
  | { kind: 'conflict'; server: Reading | null }
  | { kind: 'rejected'; code: string | null };

export interface QueuedReading {
  readingDate: string;
  request: ReadingRequest;
  /** Zeitpunkt des Speicherns auf dem Gerät, ISO 8601 in UTC. */
  queuedAt: string;
  state: QueueState;
}

interface Schema extends DBSchema {
  outbox: { key: string; value: QueuedReading };
  cache: { key: string; value: unknown };
}

export interface OfflineStore {
  /** Legt den Eintrag ab und ersetzt einen älteren zum selben Stichtag. */
  put(entry: QueuedReading): Promise<void>;
  get(readingDate: string): Promise<QueuedReading | undefined>;
  all(): Promise<QueuedReading[]>;
  /** Entfernt den Eintrag nur, wenn er noch zu diesem Vorgang gehört. */
  remove(readingDate: string, clientUuid: string): Promise<void>;
  /** Ändert den Stand nur, wenn der Eintrag noch zu diesem Vorgang gehört. */
  setState(readingDate: string, clientUuid: string, state: QueueState): Promise<void>;
  readCache(key: string): Promise<unknown>;
  writeCache(key: string, value: unknown): Promise<void>;
}

const VERSION = 1;

function open(name: string): Promise<IDBPDatabase<Schema>> {
  return openDB<Schema>(name, VERSION, {
    upgrade(db) {
      db.createObjectStore('outbox', { keyPath: 'readingDate' });
      db.createObjectStore('cache');
    },
  });
}

/**
 * Die Verbindung wird je Vorgang geöffnet und wieder geschlossen. Eine offene
 * Verbindung würde ein späteres Upgrade der Datenbank in einem anderen Tab blockieren.
 */
async function withDb<T>(name: string, work: (db: IDBPDatabase<Schema>) => Promise<T>): Promise<T> {
  const db = await open(name);
  try {
    return await work(db);
  } finally {
    db.close();
  }
}

export function createOfflineStore(name = 'gradmesser'): OfflineStore {
  async function update(
    readingDate: string,
    clientUuid: string,
    change: (entry: QueuedReading) => QueuedReading | null,
  ): Promise<void> {
    await withDb(name, async (db) => {
      const tx = db.transaction('outbox', 'readwrite');
      const entry = await tx.store.get(readingDate);
      if (entry !== undefined && entry.request.client_uuid === clientUuid) {
        const changed = change(entry);
        await (changed === null ? tx.store.delete(readingDate) : tx.store.put(changed));
      }
      await tx.done;
    });
  }

  return {
    put: (entry) => withDb(name, async (db) => void (await db.put('outbox', entry))),
    get: (readingDate) => withDb(name, (db) => db.get('outbox', readingDate)),
    all: () => withDb(name, (db) => db.getAll('outbox')),
    remove: (readingDate, clientUuid) => update(readingDate, clientUuid, () => null),
    setState: (readingDate, clientUuid, state) =>
      update(readingDate, clientUuid, (entry) => ({ ...entry, state })),
    readCache: (key) => withDb(name, (db) => db.get('cache', key)),
    writeCache: (key, value) =>
      withDb(name, async (db) => void (await db.put('cache', value, key))),
  };
}
