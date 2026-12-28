import { describe, expect, it, vi } from 'vitest';
import { ApiError, type ApiClient } from '../src/api/client';
import { fetchCurrentWeather, type CurrentWeather } from '../src/api/current-weather';

const full: CurrentWeather = {
  station_name: 'Musterstadt-Süd',
  temperature: { tenths: -12, measured_at: '2026-12-28T19:50:00Z' },
  period: { from: '2026-12-26', min_tenths: -23, max_tenths: null },
  weather: { code: 4, is_day: false, observed_at: '2026-12-28T19:00:00Z' },
};

function client(result: unknown): ApiClient & { request: ReturnType<typeof vi.fn> } {
  return { request: vi.fn().mockResolvedValue(result) };
}

describe('Schnittstelle des aktuellen Wetters', () => {
  it('liest das aktuelle Wetter', async () => {
    const api = client({ current_weather: full });

    await expect(fetchCurrentWeather(api)).resolves.toEqual(full);
    expect(api.request).toHaveBeenCalledWith('GET', '/current-weather');
  });

  it('liest „keine Station“', async () => {
    await expect(fetchCurrentWeather(client({ current_weather: null }))).resolves.toBeNull();
  });

  it('nimmt fehlende Teile hin', async () => {
    const empty = { station_name: null, temperature: null, period: null, weather: null };

    await expect(fetchCurrentWeather(client({ current_weather: empty }))).resolves.toEqual(empty);
  });

  it.each([
    null,
    {},
    { current_weather: 'x' },
    { current_weather: { ...full, station_name: 3 } },
    {
      current_weather: {
        ...full,
        temperature: { tenths: 1.5, measured_at: '2026-12-28T19:50:00Z' },
      },
    },
    { current_weather: { ...full, temperature: { tenths: 1, measured_at: '2026-12-28 19:50' } } },
    { current_weather: { ...full, temperature: 5 } },
    { current_weather: { ...full, period: { from: '26.12.', min_tenths: 1, max_tenths: 2 } } },
    {
      current_weather: { ...full, period: { from: '2026-12-26', min_tenths: 'x', max_tenths: 2 } },
    },
    {
      current_weather: { ...full, period: { from: '2026-12-26', min_tenths: 1, max_tenths: 0.5 } },
    },
    {
      current_weather: {
        ...full,
        weather: { code: '4', is_day: true, observed_at: full.weather?.observed_at },
      },
    },
    {
      current_weather: {
        ...full,
        weather: { code: 4, is_day: 1, observed_at: full.weather?.observed_at },
      },
    },
    { current_weather: { ...full, weather: { code: 4, is_day: true, observed_at: null } } },
    { current_weather: { ...full, weather: [] } },
  ])('lehnt unerwartete Antworten ab: %j', async (answer) => {
    await expect(fetchCurrentWeather(client(answer))).rejects.toEqual(
      new ApiError(500, 'unexpected_response'),
    );
  });
});
