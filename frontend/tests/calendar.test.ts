import { describe, expect, it } from 'vitest';
import { nextReadingDate, periodStart, previousReadingDate, readingWindow } from '../src/calendar';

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
