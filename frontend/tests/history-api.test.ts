import { describe, expect, it, vi } from 'vitest';
import { ApiError, type ApiClient } from '../src/api/client';
import {
  deleteReading,
  fetchReadingDetail,
  fetchReadings,
  isReadingDetail,
  type Figure,
  type ReadingDetail,
} from '../src/api/history';

const reading = {
  reading_date: '2026-12-20',
  read_on: '2026-12-20',
  reading_time: '16:42',
  current_tenths: -37,
  min_tenths: null,
  max_tenths: 0,
  version: 2,
  note: null,
};
const figure: Figure = {
  value: -37,
  previous_year: 12,
  reference: {
    start_year: 1996,
    end_year: 2025,
    mean_tenths: 11.5,
    median_tenths: 10,
    p10_tenths: -3,
    p90_tenths: null,
    n: 30,
  },
  rank: { warm: 39, n: 41 },
  warmest: { tenths: 98, years: [2015] },
  coldest: { tenths: -120, years: [1996, 2010] },
};
const detail: ReadingDetail = {
  reading_date: '2026-12-20',
  reading,
  period: { start: '2026-12-16', end: '2026-12-20', previous_missing: false },
  station: null,
  figures: {
    current: figure,
    min: { ...figure, value: null, rank: null },
    max: { ...figure, warmest: null, coldest: null },
  },
  years: [
    {
      year: 2025,
      reading_date: '2025-12-20',
      current_tenths: 12,
      min_tenths: null,
      max_tenths: 30,
    },
  ],
};

function client(result: unknown, fails = false): ApiClient & { request: ReturnType<typeof vi.fn> } {
  return {
    request: fails ? vi.fn().mockRejectedValue(result) : vi.fn().mockResolvedValue(result),
  };
}

describe('fetchReadingDetail', () => {
  it('lädt einen Stichtag mit Vergleich', async () => {
    const api = client(detail);

    await expect(fetchReadingDetail(api, '2026-12-20')).resolves.toEqual(detail);
    expect(api.request).toHaveBeenCalledWith('GET', '/readings/2026-12-20');
  });

  const station = {
    station_id: '00042',
    station_name: 'Musterstadt-Süd',
    current: { station_tenths: 42, difference_tenths: 8 },
    min: { station_tenths: -5, difference_tenths: null },
    max: { station_tenths: null, difference_tenths: null },
  };

  it('nimmt einen Stichtag mit Wetterstation', () => {
    expect(isReadingDetail({ ...detail, station })).toBe(true);
  });

  it.each([
    ['ohne Station', { ...detail, station: undefined }],
    ['Station ohne Messgröße', { ...detail, station: { ...station, max: undefined } }],
    [
      'Unterschied mit Komma',
      { ...detail, station: { ...station, min: { station_tenths: 1, difference_tenths: 0.5 } } },
    ],
    ['Station ohne ID', { ...detail, station: { ...station, station_id: null } }],
  ])('verwirft einen Stichtag %s', (_label, data) => {
    expect(isReadingDetail(data)).toBe(false);
  });

  it('nimmt einen Stichtag ohne Ablesung', () => {
    expect(isReadingDetail({ ...detail, reading: null, years: [] })).toBe(true);
  });

  it.each([
    ['kein Objekt', null],
    ['Liste', []],
    ['ohne Zeitraum', { ...detail, period: null }],
    ['falsches Datum', { ...detail, reading_date: '20.12.2026' }],
    ['Bemerkung als Zahl', { ...detail, reading: { ...reading, note: 3 } }],
    ['Ablesung ohne Version', { ...detail, reading: { ...reading, version: null } }],
    [
      'Kommazahl als Wert',
      { ...detail, figures: { ...detail.figures, current: { ...figure, value: 1.5 } } },
    ],
    ['fehlende Messgröße', { ...detail, figures: { current: figure, min: figure } }],
    [
      'Rang ohne n',
      { ...detail, figures: { ...detail.figures, current: { ...figure, rank: { warm: 1 } } } },
    ],
    [
      'Rekord ohne Jahre',
      { ...detail, figures: { ...detail.figures, max: { ...figure, warmest: { tenths: 1 } } } },
    ],
    [
      'Rekord als Text',
      { ...detail, figures: { ...detail.figures, max: { ...figure, coldest: 'x' } } },
    ],
    [
      'Mittel als Text',
      {
        ...detail,
        figures: {
          ...detail.figures,
          min: { ...figure, reference: { ...figure.reference, mean_tenths: '1' } },
        },
      },
    ],
    [
      'Quantil als Text',
      {
        ...detail,
        figures: {
          ...detail.figures,
          max: { ...figure, reference: { ...figure.reference, p90_tenths: '4' } },
        },
      },
    ],
    [
      'ohne Quantil',
      {
        ...detail,
        figures: {
          ...detail.figures,
          current: { ...figure, reference: { ...figure.reference, p10_tenths: undefined } },
        },
      },
    ],
    ['Jahr ohne Datum', { ...detail, years: [{ year: 2025 }] }],
    ['Jahre fehlen', { ...detail, years: null }],
    ['Lücke nicht als Ja/Nein', { ...detail, period: { ...detail.period, previous_missing: 1 } }],
  ])('verwirft eine Antwort: %s', async (_label, data) => {
    await expect(fetchReadingDetail(client(data), '2026-12-20')).rejects.toMatchObject({
      code: 'unexpected_response',
    });
  });
});

describe('fetchReadings', () => {
  it('lädt die Ablesungen eines Zeitraums', async () => {
    const api = client({ readings: [reading, { ...reading, note: 'Schatten' }] });

    await expect(fetchReadings(api, '2026-12-01', '2026-12-31')).resolves.toHaveLength(2);
    expect(api.request).toHaveBeenCalledWith('GET', '/readings?from=2026-12-01&to=2026-12-31');
  });

  it.each([[null], [{}], [{ readings: [{ ...reading, note: undefined }] }], [{ readings: [1] }]])(
    'verwirft eine unerwartete Antwort %#',
    async (data) => {
      await expect(fetchReadings(client(data), '2026-12-01', '2026-12-31')).rejects.toMatchObject({
        code: 'unexpected_response',
      });
    },
  );
});

describe('deleteReading', () => {
  it('löscht mit der Version', async () => {
    const api = client({ deleted: true });

    await expect(deleteReading(api, '2026-12-20', 2)).resolves.toEqual({ kind: 'deleted' });
    expect(api.request).toHaveBeenCalledWith('DELETE', '/readings/2026-12-20', { version: 2 });
  });

  it('meldet Konflikt und fehlende Ablesung als Ergebnis', async () => {
    await expect(
      deleteReading(client(new ApiError(409, 'conflict'), true), '2026-12-20', 1),
    ).resolves.toEqual({ kind: 'conflict' });
    await expect(
      deleteReading(client(new ApiError(404, 'not_found'), true), '2026-12-20', 1),
    ).resolves.toEqual({ kind: 'notFound' });
  });

  it('reicht andere Fehler weiter', async () => {
    const error = new ApiError(403, 'forbidden');

    await expect(deleteReading(client(error, true), '2026-12-20', 1)).rejects.toBe(error);
  });
});
