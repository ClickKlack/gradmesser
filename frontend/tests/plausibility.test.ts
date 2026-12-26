import { describe, expect, it } from 'vitest';
import type { SlotRange } from '../src/api/ranges';
import { isWarning, localWarnings, rangeWarnings, warningText } from '../src/plausibility';

const none = { field: null, limit_tenths: null };

describe('localWarnings', () => {
  it('erkennt das Beispiel aus SPEC 5.3', () => {
    expect(localWarnings({ current: 96, min: 10, max: 49 })).toEqual([
      { code: 'current_above_max', ...none },
    ]);
  });

  it('erkennt Werte unter dem Tiefstwert und vertauschte Werte', () => {
    expect(localWarnings({ current: 40, min: 80, max: 10 }).map((w) => w.code)).toEqual([
      'current_above_max',
      'current_below_min',
      'min_above_max',
    ]);
  });

  it('lässt gleiche Werte und Lücken durch', () => {
    expect(localWarnings({ current: 30, min: 30, max: 30 })).toEqual([]);
    expect(localWarnings({ current: 96, min: null, max: null })).toEqual([]);
    expect(localWarnings({ current: null, min: 80, max: 10 })).toHaveLength(1);
  });
});

describe('warningText', () => {
  const values = { current: 96, min: -12, max: 49 };

  it.each([
    [
      'current_above_max',
      'Jetzt sind es 9,6 Grad, der höchste Wert ist aber nur 4,9 Grad. Stimmt das?',
    ],
    [
      'current_below_min',
      'Jetzt sind es 9,6 Grad, der tiefste Wert ist aber \u22121,2 Grad. Stimmt das?',
    ],
    ['min_above_max', 'Der tiefste Wert liegt über dem höchsten. Vielleicht vertauscht?'],
    ['above_known_range', 'So warm war es an einem 20. Dezember noch nie. Stimmt das?'],
    ['below_known_range', 'So kalt war es an einem 20. Dezember noch nie. Stimmt das?'],
    ['neu', 'Ein Wert wirkt ungewöhnlich. Stimmt das?'],
  ])('%s', (code, text) => {
    expect(warningText({ code, ...none }, values, '2026-12-20')).toBe(text);
  });

  // Mehrere Messwerte können zugleich auffallen; jede Rückfrage nennt deshalb ihren.
  it.each([
    [
      { code: 'above_known_range', field: 'max', limit_tenths: 150 },
      'Höchster Wert 4,9 Grad: So warm war es an einem 20. Dezember noch nie, bisher nie über 15,0 Grad. Stimmt das?',
    ],
    [
      { code: 'above_known_range', field: 'current', limit_tenths: 0 },
      'Abgelesen 9,6 Grad: So warm war es an einem 20. Dezember noch nie, bisher nie über 0,0 Grad. Stimmt das?',
    ],
    [
      { code: 'below_known_range', field: 'min', limit_tenths: 52 },
      'Tiefster Wert \u22121,2 Grad: So kalt war es an einem 20. Dezember noch nie, bisher nie unter 5,2 Grad. Stimmt das?',
    ],
  ])('nennt Messwert, Wert und bisherige Grenze: %o', (warning, text) => {
    expect(warningText(warning, values, '2026-12-20')).toBe(text);
  });

  it('fragt ohne Messwert oder Grenze allgemein nach dem Stichtag', () => {
    expect(
      warningText(
        { code: 'above_known_range', field: 'max', limit_tenths: null },
        values,
        '2026-12-20',
      ),
    ).toBe('So warm war es an einem 20. Dezember noch nie. Stimmt das?');
    expect(
      warningText(
        { code: 'below_known_range', field: 'mittel', limit_tenths: 10 },
        values,
        '2026-12-20',
      ),
    ).toBe('So kalt war es an einem 20. Dezember noch nie. Stimmt das?');
    expect(
      warningText(
        { code: 'above_known_range', field: 'max', limit_tenths: 10 },
        { current: null, min: null, max: null },
        '2026-12-20',
      ),
    ).toBe('So warm war es an einem 20. Dezember noch nie. Stimmt das?');
  });

  it('kommt auch mit fehlenden Werten aus', () => {
    expect(
      warningText(
        { code: 'current_above_max', ...none },
        { current: null, min: null, max: null },
        '2026-12-20',
      ),
    ).toContain('0,0 Grad');
    expect(
      warningText(
        { code: 'current_below_min', ...none },
        { current: null, min: null, max: null },
        '2026-12-20',
      ),
    ).toContain('0,0 Grad');
  });
});

describe('isWarning', () => {
  it.each([
    [{ code: 'x', field: null, limit_tenths: null }, true],
    [{ code: 'x', field: 'min', limit_tenths: -30 }, true],
    [null, false],
    [{ code: 1, field: null, limit_tenths: null }, false],
    [{ code: 'x', field: 2, limit_tenths: null }, false],
    [{ code: 'x', field: null, limit_tenths: 1.5 }, false],
  ])('%j → %s', (value, expected) => {
    expect(isWarning(value)).toBe(expected);
  });
});

describe('rangeWarnings', () => {
  const range: SlotRange = { month: 12, slot: 4, current: [-80, 90], min: [-120, 40], max: null };
  const values = { current: 0, min: 0, max: 0 };

  it('meldet Werte mehr als 5 °C außerhalb der bisherigen Spanne', () => {
    expect(rangeWarnings({ ...values, current: 141, min: -171 }, range)).toEqual([
      { code: 'above_known_range', field: 'current', limit_tenths: 90 },
      { code: 'below_known_range', field: 'min', limit_tenths: -120 },
    ]);
  });

  it('lässt genau 5 °C außerhalb noch durch', () => {
    expect(rangeWarnings({ ...values, current: 140, min: -170 }, range)).toEqual([]);
  });

  it('prüft nichts ohne Spanne oder ohne Wert', () => {
    expect(rangeWarnings({ current: null, min: null, max: 999 }, range)).toEqual([]);
    expect(rangeWarnings({ ...values, current: 999 }, undefined)).toEqual([]);
  });
});
