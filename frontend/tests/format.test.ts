import { describe, expect, it } from 'vitest';
import { formatLongDate } from '../src/format';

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
