import { describe, expect, it } from 'vitest';
import type { DueStatus } from '../src/api/due';
import type { Reading } from '../src/api/readings';
import {
  cacheDue,
  cacheRanges,
  readCachedDue,
  readCachedRanges,
  recordSaved,
} from '../src/offline/due-cache';
import { createOfflineStore } from '../src/offline/store';

const due: DueStatus = {
  today: '2026-12-20',
  target_time: '17:00',
  open: null,
  missed: [],
  next: '2026-12-25',
  last_reading: {
    reading_date: '2026-12-15',
    read_on: null,
    reading_time: null,
    current_tenths: 0,
    min_tenths: null,
    max_tenths: 10,
  },
  recorded: ['2026-12-10', '2026-12-15'],
};

function reading(readingDate: string): Reading {
  return {
    reading_date: readingDate,
    read_on: readingDate,
    reading_time: '17:00',
    current_tenths: -5,
    min_tenths: -20,
    max_tenths: 30,
    version: 3,
  };
}

describe('due-cache', () => {
  it('liest nur gültige Stände zurück', async () => {
    const store = createOfflineStore();
    expect(await readCachedDue(store)).toBeNull();
    expect(await readCachedRanges(store)).toBeNull();

    await store.writeCache('due', { today: 'kaputt' });
    await store.writeCache('ranges', 'kaputt');
    expect(await readCachedDue(store)).toBeNull();
    expect(await readCachedRanges(store)).toBeNull();

    await cacheDue(store, due);
    await cacheRanges(store, [{ month: 1, slot: 6, current: null, min: [-5, 0], max: null }]);
    expect(await readCachedDue(store)).toEqual(due);
    expect(await readCachedRanges(store)).toHaveLength(1);
  });

  it('trägt eine neuere Ablesung als erfasst und als letzte ein', async () => {
    const store = createOfflineStore();
    await cacheDue(store, due);

    await recordSaved(store, reading('2026-12-20'));

    const cached = await readCachedDue(store);
    expect(cached?.recorded).toEqual(['2026-12-10', '2026-12-15', '2026-12-20']);
    expect(cached?.last_reading).toEqual({
      reading_date: '2026-12-20',
      read_on: '2026-12-20',
      reading_time: '17:00',
      current_tenths: -5,
      min_tenths: -20,
      max_tenths: 30,
    });
  });

  it('behält bei einer älteren Ablesung die letzte und ordnet ein', async () => {
    const store = createOfflineStore();
    await cacheDue(store, { ...due, recorded: ['2026-12-15'] });

    await recordSaved(store, reading('2026-12-10'));
    await recordSaved(store, reading('2026-12-10'));

    const cached = await readCachedDue(store);
    expect(cached?.recorded).toEqual(['2026-12-10', '2026-12-15']);
    expect(cached?.last_reading?.reading_date).toBe('2026-12-15');
  });

  it('ersetzt die letzte Ablesung bei einer Änderung am selben Tag', async () => {
    const store = createOfflineStore();
    await cacheDue(store, { ...due, last_reading: null });
    await recordSaved(store, reading('2026-12-15'));

    expect((await readCachedDue(store))?.last_reading?.current_tenths).toBe(-5);

    await recordSaved(store, { ...reading('2026-12-15'), current_tenths: 7 });
    expect((await readCachedDue(store))?.last_reading?.current_tenths).toBe(7);
  });

  it('lässt einen fehlenden Stand unverändert', async () => {
    const store = createOfflineStore();

    await recordSaved(store, reading('2026-12-20'));

    expect(await readCachedDue(store)).toBeNull();
  });
});
