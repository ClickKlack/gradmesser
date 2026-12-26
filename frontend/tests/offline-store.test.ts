import { describe, expect, it } from 'vitest';
import { createOfflineStore, type QueuedReading } from '../src/offline/store';

function entry(readingDate: string, uuid: string): QueuedReading {
  return {
    readingDate,
    queuedAt: '2026-12-20T15:45:00.000Z',
    state: { kind: 'pending' },
    request: {
      client_uuid: uuid,
      version: null,
      read_on: null,
      reading_time: null,
      current_tenths: 0,
      min_tenths: null,
      max_tenths: -5,
      confirmed: false,
    },
  };
}

describe('createOfflineStore', () => {
  it('legt Einträge je Stichtag ab und ersetzt einen älteren', async () => {
    const store = createOfflineStore();
    await store.put(entry('2026-12-20', 'a'));
    await store.put(entry('2026-12-15', 'b'));
    await store.put(entry('2026-12-20', 'c'));

    expect((await store.all()).map((item) => item.request.client_uuid)).toEqual(['b', 'c']);
    expect((await store.get('2026-12-20'))?.request.current_tenths).toBe(0);
    expect(await store.get('2026-12-25')).toBeUndefined();
  });

  it('entfernt und ändert nur den Eintrag desselben Vorgangs', async () => {
    const store = createOfflineStore();
    await store.put(entry('2026-12-20', 'neu'));

    await store.remove('2026-12-20', 'alt');
    await store.setState('2026-12-20', 'alt', { kind: 'rejected', code: null });
    expect((await store.get('2026-12-20'))?.state).toEqual({ kind: 'pending' });

    await store.setState('2026-12-20', 'neu', { kind: 'conflict', server: null });
    expect((await store.get('2026-12-20'))?.state).toEqual({ kind: 'conflict', server: null });

    await store.remove('2026-12-20', 'neu');
    expect(await store.all()).toEqual([]);
    await store.remove('2026-12-31', 'neu');
  });

  it('hält zwischengespeicherte Stände getrennt nach Schlüssel', async () => {
    const store = createOfflineStore();
    expect(await store.readCache('due')).toBeUndefined();

    await store.writeCache('due', { today: '2026-12-20' });
    await store.writeCache('ranges', []);

    expect(await store.readCache('due')).toEqual({ today: '2026-12-20' });
    expect(await store.readCache('ranges')).toEqual([]);
  });

  it('trennt Datenbanken mit verschiedenen Namen', async () => {
    await createOfflineStore('eins').put(entry('2026-12-20', 'a'));

    expect(await createOfflineStore('zwei').all()).toEqual([]);
  });
});
