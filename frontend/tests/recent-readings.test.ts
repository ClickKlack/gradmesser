import { beforeEach, describe, expect, it, vi } from 'vitest';
import type { ApiClient } from '../src/api/client';
import type { StoredReading } from '../src/api/history';
import type { Reading } from '../src/api/readings';
import {
  hasRecentReadings,
  readRecentReadings,
  recentRange,
  recordRecentReading,
  refreshRecentReadings,
} from '../src/offline/recent-readings';
import { createOfflineStore, type OfflineStore } from '../src/offline/store';

function stored(readingDate: string, extra: Partial<StoredReading> = {}): StoredReading {
  return {
    reading_date: readingDate,
    read_on: null,
    reading_time: null,
    current_tenths: 0,
    min_tenths: -12,
    max_tenths: null,
    version: 1,
    note: null,
    ...extra,
  };
}

/** Ablesung, wie die Erfassung sie zurückbekommt: ohne Bemerkung. */
function saved(readingDate: string, extra: Partial<Reading> = {}): Reading {
  return {
    reading_date: readingDate,
    read_on: null,
    reading_time: null,
    current_tenths: 0,
    min_tenths: -12,
    max_tenths: null,
    version: 1,
    ...extra,
  };
}

let store: OfflineStore;

beforeEach(() => {
  store = createOfflineStore();
});

describe('recentRange', () => {
  it('umfasst den laufenden Monat und die 23 davor', () => {
    expect(recentRange('2026-12-26')).toEqual({ from: '2025-01-01', to: '2026-12-26' });
    expect(recentRange('2027-01-05')).toEqual({ from: '2025-02-01', to: '2027-01-05' });
    expect(recentRange('2028-02-29')).toEqual({ from: '2026-03-01', to: '2028-02-29' });
  });
});

describe('Ablesungen der letzten 24 Monate', () => {
  async function fill(readings: StoredReading[]): Promise<void> {
    const client: ApiClient = { request: vi.fn().mockResolvedValue({ readings }) };
    await refreshRecentReadings(client, store, '2026-12-26');
    expect(client.request).toHaveBeenCalledWith('GET', '/readings?from=2025-01-01&to=2026-12-26');
  }

  it('holt sie vom Server und liefert einen Monat daraus', async () => {
    await fill([stored('2024-12-31'), stored('2025-01-05'), stored('2026-12-20')]);

    expect(await readRecentReadings(store, '2026-12-05', '2026-12-31')).toEqual([
      stored('2026-12-20'),
    ]);
    expect(await readRecentReadings(store, '2025-01-05', '2025-01-31')).toEqual([
      stored('2025-01-05'),
    ]);
    expect(await hasRecentReadings(store)).toBe(true);
  });

  it('liefert nichts für Monate vor dem gespeicherten Zeitraum', async () => {
    await fill([stored('2025-01-05')]);

    expect(await readRecentReadings(store, '2024-12-05', '2024-12-31')).toBeNull();
  });

  it('liefert einen leeren Monat als leere Liste, nicht als fehlend', async () => {
    await fill([]);

    expect(await readRecentReadings(store, '2026-03-05', '2026-03-31')).toEqual([]);
  });

  it('liefert nichts ohne oder mit kaputtem Stand', async () => {
    expect(await readRecentReadings(store, '2026-12-05', '2026-12-31')).toBeNull();
    expect(await hasRecentReadings(store)).toBe(false);

    await store.writeCache('recent-readings', { from: '2025-01-01', to: 3, readings: [] });
    expect(await hasRecentReadings(store)).toBe(false);
    await store.writeCache('recent-readings', {
      from: '2025-01-01',
      to: '2026-12-26',
      readings: [1],
    });
    expect(await hasRecentReadings(store)).toBe(false);
    await store.writeCache('recent-readings', 'kaputt');
    expect(await readRecentReadings(store, '2026-12-05', '2026-12-31')).toBeNull();
  });

  it('verweigert einen verdrehten Zeitraum', async () => {
    await fill([stored('2026-12-20')]);

    expect(await readRecentReadings(store, '2026-12-31', '2026-12-05')).toBeNull();
  });

  it('gibt Fehler beim Holen weiter und behält den alten Stand', async () => {
    await fill([stored('2026-12-20')]);
    const broken: ApiClient = { request: vi.fn().mockRejectedValue(new Error('offline')) };

    await expect(refreshRecentReadings(broken, store, '2026-12-27')).rejects.toThrow('offline');
    expect(await readRecentReadings(store, '2026-12-05', '2026-12-31')).toHaveLength(1);
  });
});

describe('recordRecentReading', () => {
  beforeEach(async () => {
    await store.writeCache('recent-readings', {
      from: '2025-01-01',
      to: '2026-12-20',
      readings: [stored('2026-12-15', { note: 'Thermometer im Schatten' }), stored('2026-12-20')],
    });
  });

  it('trägt eine neue Ablesung sortiert nach und verlängert den Zeitraum', async () => {
    const reading = saved('2026-12-25', { current_tenths: 41 });

    await recordRecentReading(store, reading);

    const december = await readRecentReadings(store, '2026-12-05', '2026-12-31');
    expect(december?.map((entry) => entry.reading_date)).toEqual([
      '2026-12-15',
      '2026-12-20',
      '2026-12-25',
    ]);
    expect(december?.[2]).toEqual(stored('2026-12-25', { current_tenths: 41 }));
  });

  it('ersetzt eine geänderte Ablesung und behält ihre Bemerkung', async () => {
    const changed = saved('2026-12-15', { current_tenths: 7, version: 2 });

    await recordRecentReading(store, changed);

    const december = await readRecentReadings(store, '2026-12-15', '2026-12-15');
    expect(december).toEqual([
      stored('2026-12-15', { current_tenths: 7, version: 2, note: 'Thermometer im Schatten' }),
    ]);
  });

  it('übergeht Ablesungen vor dem Zeitraum und Geräte ohne Stand', async () => {
    const old = saved('2024-12-31');
    await recordRecentReading(store, old);
    expect(await readRecentReadings(store, '2025-01-01', '2026-12-31')).toHaveLength(2);

    const empty = createOfflineStore('leer');
    await recordRecentReading(empty, old);
    expect(await hasRecentReadings(empty)).toBe(false);
  });
});
