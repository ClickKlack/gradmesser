import { describe, expect, it } from 'vitest';
import { berlinClock, formatDuration, formatTargetTime, targetDistance } from '../src/target-time';

describe('berlinClock', () => {
  it.each([
    ['2026-12-20T14:55:00Z', '2026-12-20', '15:55', 955],
    ['2027-07-14T14:55:00Z', '2027-07-14', '16:55', 1015],
    ['2026-12-31T23:00:00Z', '2027-01-01', '00:00', 0],
    ['2027-03-28T01:30:00Z', '2027-03-28', '03:30', 210],
    ['2027-10-31T00:30:00Z', '2027-10-31', '02:30', 150],
  ])('%s ist in Berlin %s %s', (iso, date, time, minutes) => {
    expect(berlinClock(new Date(iso))).toEqual({ date, time, minutes });
  });
});

describe('formatTargetTime', () => {
  it.each([
    ['17:00', '17 Uhr'],
    ['08:00', '8 Uhr'],
    ['16:30', '16:30 Uhr'],
  ])('%s → %s', (time, expected) => {
    expect(formatTargetTime(time)).toBe(expected);
  });

  it('lehnt ungültige Zeiten ab', () => {
    expect(() => formatTargetTime('17 Uhr')).toThrow('Ungültige Uhrzeit');
  });
});

describe('formatDuration', () => {
  it.each([
    [1, '1 Min.'],
    [20, '20 Min.'],
    [60, '1 Std.'],
    [65, '1 Std. 5 Min.'],
    [540, '9 Std.'],
  ])('%i Minuten → %s', (minutes, expected) => {
    expect(formatDuration(minutes)).toBe(expected);
  });
});

describe('targetDistance', () => {
  it('rechnet die Beispiele aus SPEC 13.4', () => {
    expect(targetDistance(15 * 60 + 55, '17:00')).toEqual({
      key: 'targetBefore',
      values: { duration: '1 Std. 5 Min.', target: '17 Uhr' },
    });
    expect(targetDistance(17 * 60 + 20, '17:00')).toEqual({
      key: 'targetAfter',
      values: { duration: '20 Min.', target: '17 Uhr' },
    });
  });

  it('meldet genau den Richtwert und eine Minute davor und danach', () => {
    expect(targetDistance(17 * 60, '17:00')).toEqual({
      key: 'targetExact',
      values: { target: '17 Uhr' },
    });
    expect(targetDistance(16 * 60 + 59, '17:00').values.duration).toBe('1 Min.');
    expect(targetDistance(17 * 60 + 1, '17:00').key).toBe('targetAfter');
  });

  it('nutzt einen geänderten Richtwert', () => {
    expect(targetDistance(16 * 60, '16:30')).toEqual({
      key: 'targetBefore',
      values: { duration: '30 Min.', target: '16:30 Uhr' },
    });
  });
});
