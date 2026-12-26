import { describe, expect, it } from 'vitest';
import type { DueStatus } from '../src/api/due';
import { deriveDue } from '../src/due-local';
import type { QueuedReading } from '../src/offline/store';

const base: DueStatus = {
  today: '2026-12-20',
  target_time: '17:00',
  open: { reading_date: '2026-12-20', state: 'today', window_end: '2026-12-22' },
  missed: [],
  next: '2026-12-20',
  last_reading: {
    reading_date: '2026-12-15',
    read_on: '2026-12-15',
    reading_time: '17:00',
    current_tenths: 10,
    min_tenths: 0,
    max_tenths: 20,
  },
  recorded: ['2026-11-20', '2026-11-25', '2026-11-30', '2026-12-05', '2026-12-10', '2026-12-15'],
};

function queued(readingDate: string, current: number | null = -37): QueuedReading {
  return {
    readingDate,
    queuedAt: '2026-12-20T15:45:00.000Z',
    state: { kind: 'pending' },
    request: {
      client_uuid: `uuid-${readingDate}`,
      version: null,
      read_on: null,
      reading_time: null,
      current_tenths: current,
      min_tenths: -52,
      max_tenths: null,
      confirmed: false,
    },
  };
}

describe('deriveDue', () => {
  it('rechnet wie der Server, solange nichts wartet', () => {
    const due = deriveDue(base, '2026-12-20', []);

    expect(due.open).toEqual({
      reading_date: '2026-12-20',
      state: 'today',
      window_end: '2026-12-22',
    });
    expect(due.missed).toEqual([]);
    expect(due.next).toBe('2026-12-20');
    expect(due.last_reading).toEqual(base.last_reading);
    expect(due.lastReadingPending).toBe(false);
  });

  it('zählt einen wartenden Eintrag als erfasst und zeigt ihn als letzten', () => {
    const due = deriveDue(base, '2026-12-20', [queued('2026-12-20')]);

    expect(due.open).toBeNull();
    expect(due.next).toBe('2026-12-25');
    expect(due.last_reading).toMatchObject({ reading_date: '2026-12-20', current_tenths: -37 });
    expect(due.lastReadingPending).toBe(true);
  });

  it('behält eine neuere Ablesung des Servers als letzte', () => {
    const due = deriveDue(base, '2026-12-20', [queued('2026-12-10')]);

    expect(due.last_reading?.reading_date).toBe('2026-12-15');
    expect(due.lastReadingPending).toBe(false);
  });

  it('nimmt bei mehreren wartenden Einträgen den spätesten', () => {
    const due = deriveDue({ ...base, last_reading: null }, '2026-12-20', [
      queued('2026-12-20', 5),
      queued('2026-12-15', 1),
    ]);

    expect(due.last_reading).toMatchObject({ reading_date: '2026-12-20', current_tenths: 5 });
  });

  it('rechnet ohne Netz mit einem späteren Tag weiter', () => {
    const due = deriveDue(base, '2026-12-27', []);

    expect(due.today).toBe('2026-12-27');
    expect(due.open).toEqual({
      reading_date: '2026-12-25',
      state: 'late',
      window_end: '2026-12-28',
    });
    expect(due.missed).toEqual(['2026-12-20']);
  });

  it('bietet ab der Mitte vor dem Stichtag die frühe Eingabe an', () => {
    const due = deriveDue(
      { ...base, recorded: [...base.recorded, '2026-12-20'] },
      '2026-12-23',
      [],
    );

    expect(due.open).toEqual({
      reading_date: '2026-12-25',
      state: 'early',
      window_end: '2026-12-28',
    });
  });

  it('nennt nur Stichtage der letzten 30 Tage als verpasst, über den Jahreswechsel', () => {
    const due = deriveDue({ ...base, recorded: [] }, '2027-01-05', []);

    expect(due.missed).toEqual([
      '2026-12-10',
      '2026-12-15',
      '2026-12-20',
      '2026-12-25',
      '2026-12-31',
    ]);
    expect(due.open?.reading_date).toBe('2027-01-05');
  });

  it('kennt das Monatsende im Februar eines Schaltjahrs', () => {
    const due = deriveDue({ ...base, recorded: [] }, '2028-02-28', []);

    expect(due.open).toEqual({
      reading_date: '2028-02-29',
      state: 'early',
      window_end: '2028-03-02',
    });
  });
});
