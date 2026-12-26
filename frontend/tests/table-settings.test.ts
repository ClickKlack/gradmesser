import { describe, expect, it } from 'vitest';
import {
  DEFAULT_TABLE_SETTINGS,
  loadTableSettings,
  saveTableSettings,
  toClipboardText,
  yearsOf,
} from '../src/table-settings';

function memoryStorage(initial: string | null = null): Storage {
  const values = new Map<string, string>();
  if (initial !== null) {
    values.set('gradmesser.tables', initial);
  }
  return {
    get length() {
      return values.size;
    },
    clear: () => values.clear(),
    getItem: (key) => values.get(key) ?? null,
    key: () => null,
    removeItem: (key) => values.delete(key),
    setItem: (key, value) => values.set(key, value),
  };
}

describe('Umschalter der Zahlentabellen', () => {
  it('startet ohne Angabe mit dem Standard', () => {
    expect(loadTableSettings(memoryStorage())).toEqual(DEFAULT_TABLE_SETTINGS);
  });

  it('speichert und liest alle Umschalter je Gerät', () => {
    const storage = memoryStorage();
    const settings = {
      view: 'days',
      metric: 'max',
      statistic: 'median',
      span: 'newer',
      colors: true,
    } as const;

    saveTableSettings(settings, storage);

    expect(loadTableSettings(storage)).toEqual(settings);
  });

  it.each([
    ['kaputtes JSON', '{'],
    ['eine Liste', '[1]'],
    ['null', 'null'],
    ['unbekannte Werte', '{"view":"x","metric":"mean","statistic":"mode","span":1,"colors":"ja"}'],
  ])('fällt bei %s auf den Standard zurück', (_label, stored) => {
    expect(loadTableSettings(memoryStorage(stored))).toEqual(DEFAULT_TABLE_SETTINGS);
  });

  it('nimmt Gültiges und ersetzt nur Ungültiges', () => {
    expect(loadTableSettings(memoryStorage('{"metric":"min","span":"alt"}'))).toEqual({
      ...DEFAULT_TABLE_SETTINGS,
      metric: 'min',
    });
  });

  it('nutzt ohne Angabe den Speicher des Browsers', () => {
    localStorage.clear();
    saveTableSettings({ ...DEFAULT_TABLE_SETTINGS, colors: true });
    expect(loadTableSettings().colors).toBe(true);
    localStorage.clear();
  });
});

describe('yearsOf', () => {
  it('teilt gerade Anzahlen in zwei gleiche Hälften', () => {
    expect(yearsOf('all', 1979, 2026)).toEqual({ from: 1979, to: 2026 });
    expect(yearsOf('older', 1979, 2026)).toEqual({ from: 1979, to: 2002 });
    expect(yearsOf('newer', 1979, 2026)).toEqual({ from: 2003, to: 2026 });
  });

  it('gibt bei ungerader Anzahl der neueren Hälfte das Jahr mehr', () => {
    expect(yearsOf('older', 1979, 2027)).toEqual({ from: 1979, to: 2002 });
    expect(yearsOf('newer', 1979, 2027)).toEqual({ from: 2003, to: 2027 });
  });

  it('lässt bei nur einem Jahr die ältere Hälfte leer', () => {
    expect(yearsOf('newer', 2026, 2026)).toEqual({ from: 2026, to: 2026 });
    expect(yearsOf('older', 2026, 2026)).toEqual({ from: 2026, to: 2025 });
  });
});

describe('toClipboardText', () => {
  it('trennt mit Tabulator, setzt Dezimalkomma und lässt Lücken leer', () => {
    expect(
      toClipboardText([
        ['Monat', 2025, 2026],
        ['Jan', -0.5, null],
        ['Feb', 0, 22.4],
      ]),
    ).toBe('Monat\t2025\t2026\r\nJan\t-0,5\t\r\nFeb\t0\t22,4');
  });
});
