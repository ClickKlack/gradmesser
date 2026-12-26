import { isDueStatus, type DueStatus } from '../api/due';
import type { Reading } from '../api/readings';
import { isRangeTable, type RangeTable } from '../api/ranges';
import type { OfflineStore } from './store';

/**
 * Zuletzt vom Server geholte Stände, damit Startbildschirm und Plausibilität
 * auch ohne Netz arbeiten (SPEC 5.6).
 */

const DUE = 'due';
const RANGES = 'ranges';

export async function readCachedDue(store: OfflineStore): Promise<DueStatus | null> {
  const cached = await store.readCache(DUE);
  return isDueStatus(cached) ? cached : null;
}

export function cacheDue(store: OfflineStore, due: DueStatus): Promise<void> {
  return store.writeCache(DUE, due);
}

export async function readCachedRanges(store: OfflineStore): Promise<RangeTable | null> {
  const cached = await store.readCache(RANGES);
  return isRangeTable(cached) ? cached : null;
}

export function cacheRanges(store: OfflineStore, ranges: RangeTable): Promise<void> {
  return store.writeCache(RANGES, ranges);
}

/**
 * Trägt eine übertragene Ablesung in den gespeicherten Stand ein. Sonst zeigte
 * der Startbildschirm ohne Netz den Stichtag wieder als offen.
 */
export async function recordSaved(store: OfflineStore, reading: Reading): Promise<void> {
  const due = await readCachedDue(store);
  if (due === null) {
    return;
  }
  const recorded = due.recorded.includes(reading.reading_date)
    ? due.recorded
    : [...due.recorded, reading.reading_date].sort();
  const last = due.last_reading;
  const lastReading = {
    reading_date: reading.reading_date,
    read_on: reading.read_on,
    reading_time: reading.reading_time,
    current_tenths: reading.current_tenths,
    min_tenths: reading.min_tenths,
    max_tenths: reading.max_tenths,
  };
  await cacheDue(store, {
    ...due,
    recorded,
    last_reading: last === null || last.reading_date <= reading.reading_date ? lastReading : last,
  });
}
