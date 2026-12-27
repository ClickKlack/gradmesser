import { describe, expect, it, vi } from 'vitest';
import type { ApiClient } from '../src/api/client';
import { fetchPeriodComparison, fetchYearComparison } from '../src/api/comparison';
import { periodComparisonData, yearComparisonData } from './support/comparison-data';
import { patch } from './support/trend-data';

function client(result: unknown): ApiClient & { request: ReturnType<typeof vi.fn> } {
  return { request: vi.fn().mockResolvedValue(result) };
}

const rejected = { code: 'unexpected_response' };

describe('Vergleiche über die Schnittstelle', () => {
  it('fragt Jahre in der gewählten Reihenfolge ab', async () => {
    const api = client(yearComparisonData());

    await expect(fetchYearComparison(api, [2027, 2026, 1979])).resolves.toEqual(
      yearComparisonData(),
    );
    expect(api.request).toHaveBeenCalledWith(
      'GET',
      '/statistics/compare-years?years=2027,2026,1979',
    );
  });

  it.each([
    ['ohne Jahre', () => ({ ...yearComparisonData(), years: ['2027'] })],
    ['ohne Zeitraum', () => ({ ...yearComparisonData(), reference_period: {} })],
    ['ohne Messgröße', () => ({ ...yearComparisonData(), min: undefined })],
    [
      'mit kaputter Zelle',
      () => {
        const data = yearComparisonData();
        patch(data.current.months[0]?.years[0], { difference_tenths: 'x' });
        return data;
      },
    ],
    [
      'mit kaputtem Monat',
      () => {
        const data = yearComparisonData();
        patch(data.max.months[3], { reference_mean_tenths: '1' });
        return data;
      },
    ],
    [
      'mit kaputter Jahreszeile',
      () => {
        const data = yearComparisonData();
        patch(data.max.year[1], { running: null });
        return data;
      },
    ],
  ])('lehnt einen Jahresvergleich %s ab', async (_, broken) => {
    await expect(fetchYearComparison(client(broken()), [2027, 2026])).rejects.toMatchObject(
      rejected,
    );
  });

  it('fragt zwei Spannen ab', async () => {
    const api = client(periodComparisonData());

    await expect(
      fetchPeriodComparison(
        api,
        { start_year: 1979, end_year: 1988 },
        { start_year: 2016, end_year: 2025 },
      ),
    ).resolves.toEqual(periodComparisonData());
    expect(api.request).toHaveBeenCalledWith(
      'GET',
      '/statistics/compare-periods?a=1979-1988&b=2016-2025',
    );
  });

  it.each([
    ['ohne Spanne B', () => ({ ...periodComparisonData(), b: null })],
    [
      'mit Monat ohne Nummer',
      () => {
        const data = periodComparisonData();
        patch(data.current.months[0], { month: 'Jan' });
        return data;
      },
    ],
    [
      'mit kaputter Streuung',
      () => {
        const data = periodComparisonData();
        patch(data.min.year.b, { standard_deviation_tenths: 'hoch' });
        return data;
      },
    ],
    [
      'mit kaputter Differenz',
      () => {
        const data = periodComparisonData();
        patch(data.max.year, { difference_median_tenths: undefined });
        return data;
      },
    ],
  ])('lehnt einen Zeitraumvergleich %s ab', async (_, broken) => {
    const span = { start_year: 1979, end_year: 1988 };
    await expect(fetchPeriodComparison(client(broken()), span, span)).rejects.toMatchObject(
      rejected,
    );
  });
});
