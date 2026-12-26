import { describe, expect, it } from 'vitest';
import {
  addDays,
  nextReadingDate,
  periodStart,
  previousReadingDate,
  readingDateForDay,
  readingDateOnOrAfter,
  readingDatesOfMonth,
  shiftMonth,
  readingWindow,
  slotOf,
} from '../src/calendar';

describe('Zeitraum seit dem vorigen Stichtag', () => {
  it.each([
    ['2026-12-25', '2026-12-20', '2026-12-21'],
    ['2026-12-31', '2026-12-25', '2026-12-26'],
    ['2027-01-05', '2026-12-31', '2027-01-01'],
    ['2027-03-05', '2027-02-28', '2027-03-01'],
    ['2028-03-05', '2028-02-29', '2028-03-01'],
    ['2028-02-29', '2028-02-25', '2028-02-26'],
    ['2026-05-05', '2026-04-30', '2026-05-01'],
  ])('%s: voriger Stichtag %s, Zeitraum ab %s', (date, previous, start) => {
    expect(previousReadingDate(date)).toBe(previous);
    expect(periodStart(date)).toBe(start);
  });

  it.each(['2027-02-29', '25.12.2026'])('lehnt %s ab', (date) => {
    expect(() => periodStart(date)).toThrow('Ungültiges Datum');
  });
});

describe('Zeitfenster eines Stichtags', () => {
  it.each([
    ['2026-12-20', '2026-12-18', '2026-12-22'],
    ['2026-12-25', '2026-12-23', '2026-12-28'],
    ['2026-12-31', '2026-12-29', '2027-01-02'],
    ['2026-04-30', '2026-04-28', '2026-05-02'],
    ['2027-02-25', '2027-02-23', '2027-02-26'],
    ['2027-02-28', '2027-02-27', '2027-03-02'],
    ['2028-02-25', '2028-02-23', '2028-02-27'],
    ['2028-02-29', '2028-02-28', '2028-03-02'],
    ['2027-01-05', '2027-01-03', '2027-01-07'],
  ])('%s: %s bis %s, wie im Backend', (date, start, end) => {
    expect(readingWindow(date)).toEqual({ start, end });
  });

  it('findet den nächsten Stichtag über Monats- und Jahresgrenzen', () => {
    expect(nextReadingDate('2026-12-25')).toBe('2026-12-31');
    expect(nextReadingDate('2026-12-31')).toBe('2027-01-05');
    expect(nextReadingDate('2028-02-25')).toBe('2028-02-29');
  });
});

describe('Zuordnung eines Tages', () => {
  it('rechnet Tage über Monats-, Jahres- und Schaltjahrgrenzen', () => {
    expect(addDays('2026-12-20', -30)).toBe('2026-11-20');
    expect(addDays('2026-12-31', 1)).toBe('2027-01-01');
    expect(addDays('2028-03-01', -1)).toBe('2028-02-29');
  });

  it('findet den Stichtag am Tag selbst oder danach', () => {
    expect(readingDateOnOrAfter('2026-12-20')).toBe('2026-12-20');
    expect(readingDateOnOrAfter('2026-12-26')).toBe('2026-12-31');
    expect(readingDateOnOrAfter('2027-02-26')).toBe('2027-02-28');
  });

  it('ordnet jeden Tag dem Stichtag seines Zeitfensters zu', () => {
    expect(readingDateForDay('2026-12-22')).toBe('2026-12-20');
    expect(readingDateForDay('2026-12-23')).toBe('2026-12-25');
    expect(readingDateForDay('2026-12-28')).toBe('2026-12-25');
    expect(readingDateForDay('2026-12-29')).toBe('2026-12-31');
    expect(readingDateForDay('2027-01-02')).toBe('2026-12-31');
    expect(readingDateForDay('2027-01-03')).toBe('2027-01-05');
  });

  it('nennt Monat und Slot wie die Datenbank', () => {
    expect(slotOf('2026-12-05')).toEqual({ month: 12, slot: 1 });
    expect(slotOf('2026-12-25')).toEqual({ month: 12, slot: 5 });
    expect(slotOf('2026-12-31')).toEqual({ month: 12, slot: 6 });
    expect(slotOf('2028-02-29')).toEqual({ month: 2, slot: 6 });
    expect(slotOf('2027-02-28')).toEqual({ month: 2, slot: 6 });
  });
});

describe('Stichtage eines Monats', () => {
  it('nennt sechs Stichtage mit dem Monatsletzten', () => {
    expect(readingDatesOfMonth(2026, 12)).toEqual([
      '2026-12-05',
      '2026-12-10',
      '2026-12-15',
      '2026-12-20',
      '2026-12-25',
      '2026-12-31',
    ]);
    expect(readingDatesOfMonth(1979, 4).at(-1)).toBe('1979-04-30');
  });

  it('kennt den 29. Februar', () => {
    expect(readingDatesOfMonth(2028, 2).at(-1)).toBe('2028-02-29');
    expect(readingDatesOfMonth(2027, 2).at(-1)).toBe('2027-02-28');
  });

  it('blättert über den Jahreswechsel', () => {
    expect(shiftMonth('2026-12', 1)).toBe('2027-01');
    expect(shiftMonth('2027-01', -1)).toBe('2026-12');
    expect(shiftMonth('1979-03', -2)).toBe('1979-01');
  });
});
