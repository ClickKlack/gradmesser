import { beforeEach, describe, expect, it, vi } from 'vitest';
import { ApiError, type ApiClient } from '../src/api/client';
import type { DueStatus } from '../src/api/due';
import { saveReading, type Comparison, type Reading, type SaveOutcome } from '../src/api/readings';
import { readRecentReadings } from '../src/offline/recent-readings';
import { createOfflineStore, type OfflineStore, type QueuedReading } from '../src/offline/store';
import { createSyncer, deliver } from '../src/offline/sync';

vi.mock('../src/api/readings', async (original) => ({
  ...(await original<typeof import('../src/api/readings')>()),
  saveReading: vi.fn(),
}));

const client: ApiClient = { request: vi.fn() };
const comparison: Comparison = {
  previous_year: { year: 2025, current_tenths: null },
  reference_mean: { start_year: 1996, end_year: 2025, mean_tenths: null, n: 0 },
  records: [],
};

function reading(readingDate: string): Reading {
  return {
    reading_date: readingDate,
    read_on: readingDate,
    reading_time: '16:42',
    current_tenths: -37,
    min_tenths: -52,
    max_tenths: 12,
    version: 1,
  };
}

function entry(readingDate: string, uuid = `uuid-${readingDate}`): QueuedReading {
  return {
    readingDate,
    queuedAt: '2026-12-20T15:45:00.000Z',
    state: { kind: 'pending' },
    request: {
      client_uuid: uuid,
      version: null,
      read_on: readingDate,
      reading_time: '16:42',
      current_tenths: -37,
      min_tenths: -52,
      max_tenths: 12,
      confirmed: false,
    },
  };
}

const due: DueStatus = {
  today: '2026-12-20',
  target_time: '17:00',
  open: null,
  missed: [],
  next: '2026-12-25',
  last_reading: null,
  recorded: ['2026-12-15'],
};

let store: OfflineStore;

beforeEach(() => {
  store = createOfflineStore();
  vi.mocked(saveReading).mockReset();
});

describe('deliver', () => {
  it('entfernt einen übertragenen Eintrag und trägt ihn in den gespeicherten Stand ein', async () => {
    vi.mocked(saveReading).mockResolvedValue({
      kind: 'saved',
      reading: reading('2026-12-20'),
      comparison,
    });
    await store.put(entry('2026-12-20'));
    await store.writeCache('due', due);

    const result = await deliver(client, store, entry('2026-12-20'));

    expect(result.kind).toBe('saved');
    expect(saveReading).toHaveBeenCalledWith(client, '2026-12-20', entry('2026-12-20').request);
    expect(await store.all()).toEqual([]);
    const cached = (await store.readCache('due')) as DueStatus;
    expect(cached.recorded).toEqual(['2026-12-15', '2026-12-20']);
    expect(cached.last_reading?.reading_date).toBe('2026-12-20');
  });

  it('trägt einen übertragenen Eintrag in die letzten 24 Monate ein', async () => {
    vi.mocked(saveReading).mockResolvedValue({
      kind: 'saved',
      reading: reading('2026-12-20'),
      comparison,
    });
    await store.writeCache('recent-readings', {
      from: '2025-01-01',
      to: '2026-12-15',
      readings: [],
    });

    await deliver(client, store, entry('2026-12-20'));

    expect(await readRecentReadings(store, '2026-12-20', '2026-12-20')).toEqual([
      { ...reading('2026-12-20'), note: null },
    ]);
  });

  it.each<[SaveOutcome]>([
    [{ kind: 'confirm', warnings: [] }],
    [{ kind: 'conflict', server: null }],
  ])('hält Rückfrage und Konflikt im Eintrag fest', async (outcome) => {
    vi.mocked(saveReading).mockResolvedValue(outcome);
    await store.put(entry('2026-12-20'));

    expect(await deliver(client, store, entry('2026-12-20'))).toEqual(outcome);
    expect((await store.get('2026-12-20'))?.state).toEqual(outcome);
  });

  it.each([
    new TypeError('Failed to fetch'),
    new SyntaxError('HTML statt JSON'),
    new ApiError(500, null),
    new ApiError(503, null),
    new ApiError(408, null),
    new ApiError(429, 'rate_limited'),
    new ApiError(200, 'unexpected_response'),
  ])('lässt den Eintrag bei vorübergehenden Fehlern liegen (%s)', async (error) => {
    vi.mocked(saveReading).mockRejectedValue(error);
    await store.put(entry('2026-12-20'));

    expect(await deliver(client, store, entry('2026-12-20'))).toEqual({ kind: 'offline' });
    expect((await store.get('2026-12-20'))?.state).toEqual({ kind: 'pending' });
  });

  it('lässt den Eintrag liegen, wenn das Gerät abgemeldet ist', async () => {
    vi.mocked(saveReading).mockRejectedValue(new ApiError(401, 'unauthenticated'));
    await store.put(entry('2026-12-20'));

    expect(await deliver(client, store, entry('2026-12-20'))).toEqual({ kind: 'signedOut' });
    expect((await store.get('2026-12-20'))?.state).toEqual({ kind: 'pending' });
  });

  it('markiert einen abgelehnten Eintrag mit dem Fehlercode', async () => {
    vi.mocked(saveReading).mockRejectedValue(new ApiError(422, 'future_date'));
    await store.put(entry('2026-12-20'));

    expect(await deliver(client, store, entry('2026-12-20'))).toEqual({
      kind: 'rejected',
      code: 'future_date',
    });
    expect((await store.get('2026-12-20'))?.state).toEqual({
      kind: 'rejected',
      code: 'future_date',
    });
  });

  it('meldet das Ergebnis des Servers auch ohne nutzbare IndexedDB', async () => {
    vi.mocked(saveReading).mockResolvedValue({
      kind: 'saved',
      reading: reading('2026-12-20'),
      comparison,
    });
    const broken: OfflineStore = {
      ...store,
      remove: () => Promise.reject(new Error('kaputt')),
    };

    expect((await deliver(client, broken, entry('2026-12-20'))).kind).toBe('saved');
  });
});

describe('createSyncer', () => {
  it('überträgt alle wartenden Einträge und meldet die Änderung', async () => {
    vi.mocked(saveReading).mockImplementation(async (_client, date) => ({
      kind: 'saved',
      reading: reading(date),
      comparison,
    }));
    await store.put(entry('2026-12-15'));
    await store.put(entry('2026-12-20'));
    await store.put({ ...entry('2026-12-10'), state: { kind: 'conflict', server: null } });
    const syncer = createSyncer(client, store);
    const listener = vi.fn();
    syncer.subscribe(listener);

    await syncer.run();

    expect(vi.mocked(saveReading).mock.calls.map((call) => call[1])).toEqual([
      '2026-12-15',
      '2026-12-20',
    ]);
    expect((await store.all()).map((item) => item.readingDate)).toEqual(['2026-12-10']);
    expect(listener).toHaveBeenCalledTimes(1);
  });

  it('hört ohne Netz beim ersten Eintrag auf und meldet keine Änderung', async () => {
    vi.mocked(saveReading).mockRejectedValue(new TypeError('offline'));
    await store.put(entry('2026-12-15'));
    await store.put(entry('2026-12-20'));
    const syncer = createSyncer(client, store);
    const listener = vi.fn();
    syncer.subscribe(listener);

    await syncer.run();

    expect(saveReading).toHaveBeenCalledTimes(1);
    expect(await store.all()).toHaveLength(2);
    expect(listener).not.toHaveBeenCalled();
  });

  it('meldet liegen gebliebene Einträge für Background Sync an', async () => {
    vi.mocked(saveReading).mockRejectedValue(new TypeError('offline'));
    await store.put(entry('2026-12-20'));
    const onOffline = vi.fn();

    await createSyncer(client, store, onOffline).run();
    expect(onOffline).toHaveBeenCalledTimes(1);

    await createSyncer(client, store, onOffline).submit(
      '2026-12-15',
      entry('2026-12-15').request,
      new Date(),
    );
    expect(onOffline).toHaveBeenCalledTimes(2);
  });

  it('meldet keinen Background Sync, wenn das Gerät nichts gespeichert hat', async () => {
    vi.mocked(saveReading).mockRejectedValue(new TypeError('offline'));
    const onOffline = vi.fn();
    const broken: OfflineStore = { ...store, put: () => Promise.reject(new Error('kaputt')) };

    await createSyncer(client, broken, onOffline).submit(
      '2026-12-20',
      entry('2026-12-20').request,
      new Date(),
    );

    expect(onOffline).not.toHaveBeenCalled();
  });

  it('gibt Änderungen von anderswo an die Zuhörer weiter', () => {
    const syncer = createSyncer(client, store);
    const listener = vi.fn();
    syncer.subscribe(listener);

    syncer.notifyChanged();

    expect(listener).toHaveBeenCalledTimes(1);
  });

  it('startet keine zweite Übertragung, solange eine läuft', async () => {
    let finish: () => void = () => undefined;
    vi.mocked(saveReading).mockReturnValue(
      new Promise((resolve) => {
        finish = () => resolve({ kind: 'saved', reading: reading('2026-12-20'), comparison });
      }),
    );
    await store.put(entry('2026-12-20'));
    const syncer = createSyncer(client, store);

    const first = syncer.run();
    const second = syncer.run();
    await vi.waitFor(() => expect(saveReading).toHaveBeenCalled());
    finish();
    await Promise.all([first, second]);

    expect(first).toBe(second);
    expect(saveReading).toHaveBeenCalledTimes(1);
  });

  it('übersteht einen Fehler beim Lesen der Warteschlange', async () => {
    const broken: OfflineStore = { ...store, all: () => Promise.reject(new Error('kaputt')) };

    await expect(createSyncer(client, broken).run()).resolves.toBeUndefined();
  });

  it('meldet sich auf Wunsch wieder ab', async () => {
    vi.mocked(saveReading).mockResolvedValue({
      kind: 'saved',
      reading: reading('2026-12-20'),
      comparison,
    });
    const syncer = createSyncer(client, store);
    const listener = vi.fn();
    const unsubscribe = syncer.subscribe(listener);
    unsubscribe();

    await syncer.submit('2026-12-20', entry('2026-12-20').request, new Date());

    expect(listener).not.toHaveBeenCalled();
  });

  describe('submit', () => {
    it('speichert zuerst auf dem Gerät, dann beim Server', async () => {
      const seen: QueuedReading[][] = [];
      vi.mocked(saveReading).mockImplementation(async (_client, date) => {
        seen.push(await store.all());
        return { kind: 'saved', reading: reading(date), comparison };
      });
      const syncer = createSyncer(client, store);
      const listener = vi.fn();
      syncer.subscribe(listener);

      const result = await syncer.submit(
        '2026-12-20',
        entry('2026-12-20').request,
        new Date('2026-12-20T15:45:00Z'),
      );

      expect(result.kind).toBe('saved');
      expect(seen[0]).toEqual([entry('2026-12-20')]);
      expect(await store.all()).toEqual([]);
      expect(listener).toHaveBeenCalledTimes(1);
    });

    it('behält den Eintrag ohne Netz', async () => {
      vi.mocked(saveReading).mockRejectedValue(new TypeError('offline'));

      const result = await createSyncer(client, store).submit(
        '2026-12-20',
        entry('2026-12-20').request,
        new Date('2026-12-20T15:45:00Z'),
      );

      expect(result).toEqual({ kind: 'offline' });
      expect(await store.all()).toEqual([entry('2026-12-20')]);
    });

    it('meldet einen Fehler, wenn weder Gerät noch Server speichern können', async () => {
      vi.mocked(saveReading).mockRejectedValue(new TypeError('offline'));
      const broken: OfflineStore = { ...store, put: () => Promise.reject(new Error('kaputt')) };

      const syncer = createSyncer(client, broken);
      const request = entry('2026-12-20').request;
      expect(await syncer.submit('2026-12-20', request, new Date())).toEqual({ kind: 'failed' });

      vi.mocked(saveReading).mockRejectedValue(new ApiError(401, 'unauthenticated'));
      expect(await syncer.submit('2026-12-20', request, new Date())).toEqual({ kind: 'failed' });
    });

    it('sendet auch ohne IndexedDB direkt an den Server', async () => {
      vi.mocked(saveReading).mockResolvedValue({ kind: 'confirm', warnings: [] });
      const broken: OfflineStore = {
        ...store,
        put: () => Promise.reject(new Error('kaputt')),
        setState: () => Promise.reject(new Error('kaputt')),
      };

      const result = await createSyncer(client, broken).submit(
        '2026-12-20',
        entry('2026-12-20').request,
        new Date(),
      );

      expect(result).toEqual({ kind: 'confirm', warnings: [] });
    });
  });
});
