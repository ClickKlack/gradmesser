import type { ApiClient } from '../api/client';
import { fetchReadings, isStoredReading, type StoredReading } from '../api/history';
import type { Reading } from '../api/readings';
import { shiftMonth } from '../calendar';
import type { OfflineStore } from './store';

/** Offline lesbar sind mindestens die letzten 24 Monate (SPEC 5.6). */
export const RECENT_MONTHS = 24;
const KEY = 'recent-readings';

/** Zuletzt geholte Ablesungen von $from bis $to, beide einschließlich. */
export interface RecentReadings {
  from: string;
  to: string;
  readings: StoredReading[];
}

function isRecentReadings(value: unknown): value is RecentReadings {
  if (typeof value !== 'object' || value === null) {
    return false;
  }
  const { from, to, readings } = value as Record<string, unknown>;
  return (
    typeof from === 'string' &&
    typeof to === 'string' &&
    Array.isArray(readings) &&
    readings.every(isStoredReading)
  );
}

/** Der laufende Monat und die 23 davor, vom Monatsersten bis heute. */
export function recentRange(today: string): { from: string; to: string } {
  return { from: `${shiftMonth(today.slice(0, 7), 1 - RECENT_MONTHS)}-01`, to: today };
}

/** Holt die letzten 24 Monate vom Server und legt sie auf dem Gerät ab. */
export async function refreshRecentReadings(
  client: ApiClient,
  store: OfflineStore,
  today: string,
): Promise<void> {
  const range = recentRange(today);
  const readings = await fetchReadings(client, range.from, range.to);
  await store.writeCache(KEY, { ...range, readings });
}

/**
 * Gespeicherte Ablesungen von $from bis $to, oder null, wenn das Gerät für
 * diesen Zeitraum nichts Vollständiges hat. Eine halbe Liste sähe aus, als
 * fehlten Ablesungen.
 */
export async function readRecentReadings(
  store: OfflineStore,
  from: string,
  to: string,
): Promise<StoredReading[] | null> {
  const cached = await store.readCache(KEY);
  if (!isRecentReadings(cached) || from < cached.from || from > to) {
    return null;
  }
  return cached.readings.filter(
    (reading) => reading.reading_date >= from && reading.reading_date <= to,
  );
}

/** Ob das Gerät überhaupt einen Stand der letzten Monate hat. */
export async function hasRecentReadings(store: OfflineStore): Promise<boolean> {
  return isRecentReadings(await store.readCache(KEY));
}

/**
 * Trägt eine übertragene Ablesung nach, damit sie ohne Netz gleich zu sehen
 * ist. Die Bemerkung bleibt, denn die Erfassung schickt keine mit.
 */
export async function recordRecentReading(store: OfflineStore, reading: Reading): Promise<void> {
  const cached = await store.readCache(KEY);
  if (!isRecentReadings(cached) || reading.reading_date < cached.from) {
    return;
  }
  const existing = cached.readings.find((entry) => entry.reading_date === reading.reading_date);
  const others = cached.readings.filter((entry) => entry.reading_date !== reading.reading_date);
  const readings = [...others, { ...reading, note: existing?.note ?? null }].sort((a, b) =>
    a.reading_date.localeCompare(b.reading_date),
  );
  await store.writeCache(KEY, {
    ...cached,
    to: reading.reading_date > cached.to ? reading.reading_date : cached.to,
    readings,
  });
}
