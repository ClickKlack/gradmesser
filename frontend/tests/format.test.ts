import { describe, expect, it } from 'vitest';
import {
  formatClockTime,
  formatDayMonth,
  formatDayMonthShort,
  formatDegrees,
  formatMeanDegrees,
  formatMonthName,
  formatShortDate,
  formatMonthShort,
  formatMonthYear,
  formatSignedDegrees,
  formatLongDate,
  formatCount,
  formatTenths,
  formatWeekdayDayMonth,
} from '../src/format';

describe('formatLongDate', () => {
  it.each([
    ['2027-03-14', '14. März 2027'],
    ['2026-12-31', '31. Dezember 2026'],
    ['2027-01-01', '1. Januar 2027'],
    ['2028-02-29', '29. Februar 2028'],
  ])('formatiert %s als %s', (input, expected) => {
    expect(formatLongDate(input)).toBe(expected);
  });

  it.each(['14.03.2027', '2027-3-14', '', '2027-02-30', '2027-02-29', '2027-13-01'])(
    'lehnt %s ab',
    (input) => {
      expect(() => formatLongDate(input)).toThrow('Ungültiges Datum');
    },
  );
});

describe('Stichtage ohne Jahr', () => {
  it.each([
    ['2026-12-20', '20. Dezember', 'Sonntag, 20. Dezember'],
    ['2028-02-29', '29. Februar', 'Dienstag, 29. Februar'],
    ['2027-01-05', '5. Januar', 'Dienstag, 5. Januar'],
  ])('%s', (iso, short, long) => {
    expect(formatDayMonth(iso)).toBe(short);
    expect(formatWeekdayDayMonth(iso)).toBe(long);
  });

  it.each(['2027-02-29', '20.12.2026'])('lehnt %s ab', (iso) => {
    expect(() => formatDayMonth(iso)).toThrow('Ungültiges Datum');
  });
});

describe('formatTenths', () => {
  it.each([
    [-37, '\u22123,7 °C'],
    [-5, '\u22120,5 °C'],
    [0, '0,0 °C'],
    [60, '6,0 °C'],
    [600, '60,0 °C'],
    [-400, '\u221240,0 °C'],
    [null, '–'],
  ])('%s → %s', (tenths, expected) => {
    expect(formatTenths(tenths)).toBe(expected);
  });
});

describe('formatDegrees', () => {
  it.each([
    [-37, '\u22123,7'],
    [0, '0,0'],
    [5, '0,5'],
    [null, '–'],
  ])('zeigt %s ohne Einheit als %s', (tenths, expected) => {
    expect(formatDegrees(tenths)).toBe(expected);
  });
});

describe('Monate und Kommazahlen', () => {
  it('nennt Monate lang und kurz', () => {
    expect(formatMonthYear(2026, 12)).toBe('Dezember 2026');
    expect(formatMonthYear(1979, 1)).toBe('Januar 1979');
    expect(formatMonthShort(3)).toBe('Mär');
    expect(formatMonthShort(9)).toBe('Sep');
    expect(formatMonthName(7)).toBe('Juli');
    expect(formatMonthName(3)).toBe('März');
  });

  it('schreibt Stichtage kurz mit Jahr', () => {
    expect(formatShortDate('2011-08-20')).toBe('20.08.2011');
    expect(formatShortDate('2024-02-29')).toBe('29.02.2024');
    expect(() => formatShortDate('2025-02-29')).toThrow('Ungültiges Datum');
  });

  it('kürzt Stichtage für Achsen', () => {
    expect(formatDayMonthShort('2026-12-05')).toBe('5.12.');
    expect(formatDayMonthShort('2028-02-29')).toBe('29.2.');
  });

  it.each([
    [11.6667, '1,2'],
    [-5.5, '\u22120,6'],
    [5.5, '0,6'],
    [-5.4, '\u22120,5'],
    [-0.4, '0,0'],
    [null, '–'],
  ])('rundet ein Mittel %s erst bei der Anzeige', (tenths, expected) => {
    expect(formatMeanDegrees(tenths)).toBe(expected);
  });

  it.each([
    [12.4, '+1,2'],
    [-8, '\u22120,8'],
    [0.4, '\u00b10,0'],
    [-0.4, '\u00b10,0'],
    [null, '–'],
  ])('zeigt die Abweichung %s mit Vorzeichen', (tenths, expected) => {
    expect(formatSignedDegrees(tenths)).toBe(expected);
  });
});

describe('formatCount', () => {
  it.each([
    [0, '0'],
    [999, '999'],
    [17167, '17.167'],
    [1234567, '1.234.567'],
  ])('%i wird %s', (value, expected) => {
    expect(formatCount(value)).toBe(expected);
  });
});

describe('formatClockTime', () => {
  it.each([
    ['2026-12-28T19:50:00Z', '20:50'],
    ['2026-06-21T19:50:00Z', '21:50'],
    ['2026-12-31T23:05:00Z', '00:05'],
  ])('%s ist in Berlin %s', (timestamp, expected) => {
    expect(formatClockTime(timestamp)).toBe(expected);
  });

  it('lehnt Unlesbares ab', () => {
    expect(() => formatClockTime('2026-12-28 19:50')).toThrow('Ungültiger Zeitpunkt');
  });
});
