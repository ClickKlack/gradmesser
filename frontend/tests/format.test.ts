import { describe, expect, it } from 'vitest';
import {
  formatDayMonth,
  formatDegrees,
  formatLongDate,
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
