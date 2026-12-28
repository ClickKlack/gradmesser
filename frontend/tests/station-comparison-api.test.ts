import { describe, expect, it, vi } from 'vitest';
import type { ApiClient } from '../src/api/client';
import { fetchStationComparison, isStationComparison } from '../src/api/station-comparison';
import { comparisonData, comparisonSlot } from './support/station-comparison-data';

function client(result: unknown): ApiClient & { request: ReturnType<typeof vi.fn> } {
  return { request: vi.fn().mockResolvedValue(result) };
}

describe('Schnittstelle des Stationsvergleichs', () => {
  it('lädt ein Jahr', async () => {
    const api = client(comparisonData());

    await expect(fetchStationComparison(api, 2026)).resolves.toEqual(comparisonData());
    expect(api.request).toHaveBeenCalledWith('GET', '/statistics/station?year=2026');
  });

  it('nimmt „keine Station“ an', () => {
    expect(isStationComparison({ station: null, year: 2026 })).toBe(true);
  });

  const data = comparisonData();
  const full = data.station === null ? null : data;
  it.each([
    ['kein Objekt', null],
    ['ohne Jahr', { station: null }],
    ['Station kaputt', { ...full, station: { station_id: 42 } }],
    ['Stichtag ohne Datum', { ...full, slots: [{ ...comparisonSlot(0), reading_date: 'x' }] }],
    ['Zeitraum als Text', { ...full, slots: [{ ...comparisonSlot(0), previous_missing: 'ja' }] }],
    [
      'Abweichung mit Komma',
      { ...full, slots: [{ ...comparisonSlot(0), anomaly_max_tenths: 1.5 }] },
    ],
    ['Monat ohne Nummer', { ...full, months: [{ ...full?.months[0], month: 'Jan' }] }],
    [
      'Monat ohne n',
      { ...full, months: [{ ...full?.months[0], min: { mean_tenths: 1, median_tenths: 1 } }] },
    ],
    ['Jahr kaputt', { ...full, years: [{ ...full?.years[0], max: null }] }],
    ['ohne größte', { ...full, largest: null }],
    [
      'größte unvollständig',
      { ...full, largest: { ...full?.largest, current: [{ reading_date: '2026-01-05' }] } },
    ],
  ])('verwirft eine Antwort: %s', async (_label, answer) => {
    expect(isStationComparison(answer)).toBe(false);
    await expect(fetchStationComparison(client(answer), 2026)).rejects.toMatchObject({
      code: 'unexpected_response',
    });
  });
});
