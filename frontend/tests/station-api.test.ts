import { describe, expect, it, vi } from 'vitest';
import { ApiError, type ApiClient } from '../src/api/client';
import { fetchStation, saveStation } from '../src/api/station';

const loaded = {
  station_id: '00042',
  station_name: 'Musterstadt-Süd',
  weather_report_id: 'P0042',
  pending: false,
  historical_loaded_on: '2027-03-14',
  daily: 17167,
  first_daily: '1979-01-01',
  last_daily: '2027-03-13',
  hourly: 67506,
};

function client(result: unknown): ApiClient & { request: ReturnType<typeof vi.fn> } {
  return { request: vi.fn().mockResolvedValue(result) };
}

describe('Schnittstelle der Wetterstation', () => {
  it('liest die eingetragene Station', async () => {
    const api = client(loaded);

    await expect(fetchStation(api)).resolves.toEqual(loaded);
    expect(api.request).toHaveBeenCalledWith('GET', '/admin/station');
  });

  it('liest „keine Station“, auch mit gemerkter Kennung', async () => {
    await expect(
      fetchStation(client({ station_id: null, weather_report_id: null })),
    ).resolves.toEqual({ station_id: null, weather_report_id: null });
    await expect(
      fetchStation(client({ station_id: null, weather_report_id: 'P0042' })),
    ).resolves.toEqual({ station_id: null, weather_report_id: 'P0042' });
  });

  it('liest eine Station, deren Daten noch fehlen', async () => {
    const pending = {
      ...loaded,
      station_name: null,
      pending: true,
      historical_loaded_on: null,
      daily: 0,
      first_daily: null,
      last_daily: null,
      hourly: 0,
    };

    await expect(fetchStation(client(pending))).resolves.toEqual(pending);
  });

  it('speichert ID und Kennung, leer als null', async () => {
    const api = client({ station_id: null, weather_report_id: null });

    await saveStation(api, '42', 'P0042');
    await saveStation(api, '', '');

    expect(api.request).toHaveBeenNthCalledWith(1, 'PUT', '/admin/station', {
      station_id: '42',
      weather_report_id: 'P0042',
    });
    expect(api.request).toHaveBeenNthCalledWith(2, 'PUT', '/admin/station', {
      station_id: null,
      weather_report_id: null,
    });
  });

  it.each([
    null,
    'x',
    {},
    { ...loaded, station_id: 42 },
    { ...loaded, station_name: 3 },
    { ...loaded, weather_report_id: 10488 },
    { station_id: null },
    { ...loaded, pending: 'nein' },
    { ...loaded, historical_loaded_on: 1 },
    { ...loaded, daily: '1' },
    { ...loaded, first_daily: 1 },
    { ...loaded, last_daily: 1 },
    { ...loaded, hourly: null },
  ])('lehnt unerwartete Antworten ab: %j', async (answer) => {
    await expect(fetchStation(client(answer))).rejects.toEqual(
      new ApiError(500, 'unexpected_response'),
    );
  });
});
