import { describe, expect, it, vi } from 'vitest';
import type { ApiClient } from '../src/api/client';
import { fetchDistribution } from '../src/api/distribution';
import { fetchHeatmap } from '../src/api/heatmap';
import { distributionData, heatmapData } from './support/analysis-data';
import { patch } from './support/trend-data';

function client(result: unknown): ApiClient & { request: ReturnType<typeof vi.fn> } {
  return { request: vi.fn().mockResolvedValue(result) };
}

const rejected = { code: 'unexpected_response' };

describe('Heatmap über die Schnittstelle', () => {
  it('lädt Jahre mit Werten und Abweichungen', async () => {
    const api = client(heatmapData());

    await expect(fetchHeatmap(api)).resolves.toEqual(heatmapData());
    expect(api.request).toHaveBeenCalledWith('GET', '/statistics/heatmap');
  });

  it.each([
    ['kein Objekt', () => null],
    ['ohne Zeitraum', () => ({ ...heatmapData(), reference_period: null })],
    ['mit kaputtem Zeitraum', () => ({ ...heatmapData(), reference_period: { start_year: 'x' } })],
    ['mit kaputtem Jahr', () => ({ ...heatmapData(), years: [{ year: 2026 }] })],
    ['ohne Messgröße', () => ({ ...heatmapData(), max: undefined })],
    [
      'mit Zeile ohne 72 Werte',
      () => {
        const data = heatmapData();
        data.current.values[0]?.pop();
        return data;
      },
    ],
    [
      'mit Wert als Kommazahl',
      () => {
        const data = heatmapData();
        data.min.values[1]?.splice(0, 1, 1.5);
        return data;
      },
    ],
    [
      'mit Abweichung als Text',
      () => {
        const data = heatmapData();
        patch(data.max, { anomalies: [data.max.anomalies[0], ['x']] });
        return data;
      },
    ],
    [
      'mit fehlender Zeile',
      () => {
        const data = heatmapData();
        data.current.anomalies.pop();
        return data;
      },
    ],
    [
      'mit überzähliger Zeile',
      () => {
        const data = heatmapData();
        data.current.values.push(Array.from({ length: 72 }, () => null));
        return data;
      },
    ],
  ])('lehnt eine Antwort %s ab', async (_name, broken) => {
    await expect(fetchHeatmap(client(broken()))).rejects.toMatchObject(rejected);
  });
});

describe('Verteilung über die Schnittstelle', () => {
  it('lädt Kennzahlen und Histogramm je Monat', async () => {
    const api = client(distributionData());

    await expect(fetchDistribution(api)).resolves.toEqual(distributionData());
    expect(api.request).toHaveBeenCalledWith('GET', '/statistics/distribution');
  });

  it.each([
    ['kein Objekt', () => 'x'],
    ['ohne Klassenbreite', () => ({ ...distributionData(), bin_tenths: 1.5 })],
    ['ohne Messgröße', () => ({ ...distributionData(), current: {} })],
    [
      'mit kaputtem Monat',
      () => {
        const data = distributionData();
        patch(data.min.months[0], { median_tenths: 'x' });
        return data;
      },
    ],
    [
      'mit kaputter Klasse',
      () => {
        const data = distributionData();
        patch(data.max.months[0], { histogram: [{ from_tenths: 0 }] });
        return data;
      },
    ],
  ])('lehnt eine Antwort %s ab', async (_name, broken) => {
    await expect(fetchDistribution(client(broken()))).rejects.toMatchObject(rejected);
  });
});
