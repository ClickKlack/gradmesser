import { describe, expect, it } from 'vitest';
import { shiftTime } from '../src/capture-time';

describe('shiftTime', () => {
  it.each([
    ['16:42', -5, '16:40'],
    ['16:42', 5, '16:45'],
    ['16:40', -5, '16:35'],
    ['16:40', 5, '16:45'],
    ['16:58', 5, '17:00'],
    ['00:03', -5, '00:00'],
    ['00:00', -5, '00:00'],
    ['23:55', 5, '23:55'],
    ['23:57', 5, '23:55'],
  ])('%s um %i Minuten → %s', (time, minutes, expected) => {
    expect(shiftTime(time, minutes)).toBe(expected);
  });

  it('lehnt ungültige Zeiten ab', () => {
    expect(() => shiftTime('16 Uhr', 5)).toThrow('Ungültige Uhrzeit');
  });
});
