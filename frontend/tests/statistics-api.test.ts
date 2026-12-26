import { describe, expect, it, vi } from 'vitest';
import type { ApiClient } from '../src/api/client';
import {
  fetchMonthStatistics,
  fetchYearStatistics,
  isMonthStatistics,
  isYearStatistics,
} from '../src/api/statistics';
import { month, monthField, year } from './support/statistics-data';

function client(result: unknown): ApiClient & { request: ReturnType<typeof vi.fn> } {
  return { request: vi.fn().mockResolvedValue(result) };
}

describe('fetchMonthStatistics', () => {
  it('lädt einen Monat', async () => {
    const api = client(month);

    await expect(fetchMonthStatistics(api, 2026, 12)).resolves.toEqual(month);
    expect(api.request).toHaveBeenCalledWith('GET', '/statistics/month?year=2026&month=12');
  });

  it.each([
    ['kein Objekt', null],
    ['ohne Referenz', { ...month, reference_period: null }],
    ['läuft nicht als Ja/Nein', { ...month, running: 'nein' }],
    ['Stichtag mit Kommawert', { ...month, slots: [{ ...month.slots[0], current_tenths: 1.5 }] }],
    ['Stichtag ohne Datum', { ...month, slots: [{ ...month.slots[0], reading_date: 'x' }] }],
    ['Referenz als Text', { ...month, slots: [{ ...month.slots[0], reference_min_tenths: '1' }] }],
    ['fehlende Messgröße', { ...month, summary: { current: monthField, min: monthField } }],
    [
      'ohne Vorjahr',
      { ...month, summary: { ...month.summary, max: { ...monthField, previous_year: null } } },
    ],
    ['Anzahl fehlt', { ...month, summary: { ...month.summary, max: { ...monthField, n: null } } }],
    [
      'belastbar fehlt',
      { ...month, summary: { ...month.summary, max: { ...monthField, reliable: 1 } } },
    ],
  ])('verwirft eine Antwort: %s', async (_label, data) => {
    expect(isMonthStatistics(data)).toBe(false);
    await expect(fetchMonthStatistics(client(data), 2026, 12)).rejects.toMatchObject({
      code: 'unexpected_response',
    });
  });
});

describe('fetchYearStatistics', () => {
  it('lädt ein Jahr', async () => {
    const api = client(year);

    await expect(fetchYearStatistics(api, 2026)).resolves.toEqual(year);
    expect(api.request).toHaveBeenCalledWith('GET', '/statistics/year?year=2026');
  });

  const field = year.summary.current;
  const slot = year.slots[2];
  it.each([
    ['ohne Monate', { ...year, months: null }],
    ['Band unvollständig', { ...year, slots: [{ ...slot, band_max: { p10: 1, median: 2 } }] }],
    ['Band als Text', { ...year, slots: [{ ...slot, band_min: 'x' }] }],
    ['Stichtag ohne Monat', { ...year, slots: [{ ...slot, month: null }] }],
    ['Monat ohne Nummer', { ...year, months: [{ ...year.months[0], month: 'Jan' }] }],
    [
      'Monat ohne Üblich',
      { ...year, months: [{ ...year.months[0], current: { ...field, reliable: true } }] },
    ],
    [
      'Rekorddatum kaputt',
      { ...year, summary: { ...year.summary, max: { ...field, warmest_dates: ['x'] } } },
    ],
    [
      'Vorjahr als Text',
      { ...year, summary: { ...year.summary, max: { ...field, previous_year_mean_tenths: '1' } } },
    ],
    ['Liste statt Objekt', []],
  ])('verwirft eine Antwort: %s', async (_label, data) => {
    expect(isYearStatistics(data)).toBe(false);
    await expect(fetchYearStatistics(client(data), 2026)).rejects.toMatchObject({
      code: 'unexpected_response',
    });
  });
});
