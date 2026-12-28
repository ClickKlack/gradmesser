import { describe, expect, it, vi } from 'vitest';
import type { ApiClient } from '../src/api/client';
import { fetchDecades, fetchMonthOverYears, fetchSeasons } from '../src/api/periods';
import { decadeData, monthOverYearsData, seasonData } from './support/period-data';
import { patch } from './support/trend-data';

function client(result: unknown): ApiClient & { request: ReturnType<typeof vi.fn> } {
  return { request: vi.fn().mockResolvedValue(result) };
}

const rejected = { code: 'unexpected_response' };

describe('Monate, Jahreszeiten und Jahrzehnte über die Schnittstelle', () => {
  it('liest einen Monat über alle Jahre', async () => {
    const api = client(monthOverYearsData());

    await expect(fetchMonthOverYears(api, 7)).resolves.toEqual(monthOverYearsData());
    expect(api.request).toHaveBeenCalledWith('GET', '/statistics/months?month=7');
  });

  it.each([
    ['ohne Monat', () => ({ ...monthOverYearsData(), month: '7' })],
    ['ohne Messgröße', () => ({ ...monthOverYearsData(), max: null })],
    [
      'mit kaputtem Jahr',
      () => {
        const data = monthOverYearsData();
        patch(data.current.years[0], { running: 'nein' });
        return data;
      },
    ],
    [
      'mit kaputtem Rang',
      () => {
        const data = monthOverYearsData();
        patch(data.max.ranking[0], { mean_tenths: null });
        return data;
      },
    ],
    [
      'mit kaputter Übersicht',
      () => {
        const data = monthOverYearsData();
        patch(data.min.summary, { min_tenths: 1.5 });
        return data;
      },
    ],
    [
      'mit Station, aber ohne ihre Werte',
      () => ({ ...monthOverYearsData(), station: { station_id: '00042', station_name: null } }),
    ],
    [
      'mit Stationswerten, aber ohne Station',
      () => {
        const data = monthOverYearsData();
        patch(data.max.years[0], { station_mean_tenths: 12.5, station_n: 2 });
        return data;
      },
    ],
    ['mit kaputter Station', () => ({ ...monthOverYearsData(), station: { station_id: 42 } })],
  ])('lehnt einen Monat %s ab', async (_, broken) => {
    await expect(fetchMonthOverYears(client(broken()), 7)).rejects.toMatchObject(rejected);
  });

  it('liest einen Monat mit Wetterstation', async () => {
    const data = monthOverYearsData();
    data.station = { station_id: '00042', station_name: 'Musterstadt-Süd' };
    for (const field of ['current', 'min', 'max'] as const) {
      for (const year of data[field].years) {
        patch(year, { station_mean_tenths: year.year === 1979 ? null : 87.5, station_n: 2 });
      }
    }

    await expect(fetchMonthOverYears(client(data), 7)).resolves.toEqual(data);
    patch(data.current.years[0], { station_n: 'zwei' });
    await expect(fetchMonthOverYears(client(data), 7)).rejects.toMatchObject(rejected);
  });

  it('liest die Jahreszeiten', async () => {
    const api = client(seasonData());

    await expect(fetchSeasons(api)).resolves.toEqual(seasonData());
    expect(api.request).toHaveBeenCalledWith('GET', '/statistics/seasons');
  });

  it.each([
    ['ohne Schwellwert', () => ({ ...seasonData(), season_threshold: null })],
    [
      'ohne Herbst',
      () => ({ ...seasonData(), seasons: { ...seasonData().seasons, autumn: undefined } }),
    ],
    [
      'mit Abweichung als Text',
      () => {
        const data = seasonData();
        patch(data.seasons.summer.max.years[1], { anomaly_tenths: '1' });
        return data;
      },
    ],
  ])('lehnt Jahreszeiten %s ab', async (_, broken) => {
    await expect(fetchSeasons(client(broken()))).rejects.toMatchObject(rejected);
  });

  it('liest die Jahrzehnte', async () => {
    const api = client(decadeData());

    await expect(fetchDecades(api)).resolves.toEqual(decadeData());
    expect(api.request).toHaveBeenCalledWith('GET', '/statistics/decades');
  });

  it.each([
    ['ohne Liste', () => ({ ...decadeData(), decades: {} })],
    [
      'ohne Erwartung',
      () => {
        const data = decadeData();
        patch(data.decades[0], { expected: null });
        return data;
      },
    ],
    [
      'mit kaputter Streuung',
      () => {
        const data = decadeData();
        patch(data.decades[1]?.min, { standard_deviation_tenths: 'viel' });
        return data;
      },
    ],
  ])('lehnt Jahrzehnte %s ab', async (_, broken) => {
    await expect(fetchDecades(client(broken()))).rejects.toMatchObject(rejected);
  });
});
