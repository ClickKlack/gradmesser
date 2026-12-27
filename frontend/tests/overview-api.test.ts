import { describe, expect, it, vi } from 'vitest';
import type { ApiClient } from '../src/api/client';
import { fetchOverview } from '../src/api/overview';
import { overviewData } from './support/analysis-data';
import { patch } from './support/trend-data';

function client(result: unknown): ApiClient & { request: ReturnType<typeof vi.fn> } {
  return { request: vi.fn().mockResolvedValue(result) };
}

describe('Übersicht über die Schnittstelle', () => {
  it('lädt Monatsabweichungen und Jahresmittel bisher', async () => {
    const api = client(overviewData());

    await expect(fetchOverview(api)).resolves.toEqual(overviewData());
    expect(api.request).toHaveBeenCalledWith('GET', '/statistics/overview');
  });

  it.each([
    ['kein Objekt', () => null],
    ['ohne Zeitraum', () => ({ ...overviewData(), reference_period: undefined })],
    ['mit kaputtem Zeitraum', () => ({ ...overviewData(), reference_period: { start_year: 1 } })],
    ['ohne Monate', () => ({ ...overviewData(), months: null })],
    ['ohne Jahresmittel', () => ({ ...overviewData(), year_to_date: null })],
    ['mit kaputten Jahren', () => ({ ...overviewData(), years: ['2025'] })],
    [
      'mit fehlender Jahreszeile',
      () => {
        const data = overviewData();
        data.months.min.pop();
        return data;
      },
    ],
    [
      'mit elf Monaten',
      () => {
        const data = overviewData();
        data.months.max[0]?.pop();
        return data;
      },
    ],
    [
      'mit kaputter Zelle',
      () => {
        const data = overviewData();
        patch(data.months.current[0]?.[0], { n: 'x' });
        return data;
      },
    ],
    [
      'mit kaputtem Vorjahr',
      () => ({
        ...overviewData(),
        year_to_date: { ...overviewData().year_to_date, previous_year: 'x' },
      }),
    ],
    [
      'mit kaputtem Jahresmittel',
      () => {
        const data = overviewData();
        patch(data.year_to_date.min, { paired_n: null });
        return data;
      },
    ],
  ])('lehnt eine Antwort %s ab', async (_name, broken) => {
    await expect(fetchOverview(client(broken()))).rejects.toMatchObject({
      code: 'unexpected_response',
    });
  });
});
