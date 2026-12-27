import { describe, expect, it, vi } from 'vitest';
import type { ApiClient } from '../src/api/client';
import { fetchCompleteness } from '../src/api/completeness';
import { fetchTrend } from '../src/api/trend';
import { completenessData, patch, trendData } from './support/trend-data';

function client(result: unknown): ApiClient & { request: ReturnType<typeof vi.fn> } {
  return { request: vi.fn().mockResolvedValue(result) };
}

describe('Trend und Vollständigkeit über die Schnittstelle', () => {
  it('liest den Trend', async () => {
    const api = client(trendData());

    await expect(fetchTrend(api)).resolves.toEqual(trendData());
    expect(api.request).toHaveBeenCalledWith('GET', '/statistics/trend');
  });

  it.each([
    ['ohne Messgröße', () => ({ ...trendData(), max: undefined })],
    ['ohne Zeitraum', () => ({ ...trendData(), reference_period: null })],
    [
      'Jahr ohne Abweichung',
      () => {
        const data = trendData();
        patch(data.current.years[0], { anomaly_tenths: 'x' });
        return data;
      },
    ],
    [
      'kaputte Linie',
      () => {
        const data = trendData();
        patch(data.max.trends[1], { line: { from_year: 1 } });
        return data;
      },
    ],
    [
      'Trend ohne Steigung',
      () => {
        const data = trendData();
        patch(data.min.trends[0], { slope_tenths_per_decade: '1' });
        return data;
      },
    ],
  ])('lehnt einen Trend %s ab', async (_, broken) => {
    await expect(fetchTrend(client(broken()))).rejects.toMatchObject({
      code: 'unexpected_response',
    });
  });

  it('liest die Vollständigkeit', async () => {
    const api = client(completenessData());

    await expect(fetchCompleteness(api)).resolves.toEqual(completenessData());
    expect(api.request).toHaveBeenCalledWith('GET', '/statistics/completeness');
  });

  it.each([
    ['ohne Jahre', () => ({ ...completenessData(), years: null })],
    [
      'mit kaputter Lücke',
      () => {
        const data = completenessData();
        patch(data.years[1], { missing: ['28.02.'] });
        return data;
      },
    ],
    [
      'ohne Anzahl je Messgröße',
      () => {
        const data = completenessData();
        patch(data.years[0], { max: { n: 1 } });
        return data;
      },
    ],
  ])('lehnt eine Vollständigkeit %s ab', async (_, broken) => {
    await expect(fetchCompleteness(client(broken()))).rejects.toMatchObject({
      code: 'unexpected_response',
    });
  });
});
