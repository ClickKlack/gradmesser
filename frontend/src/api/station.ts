import { ApiError, type ApiClient } from './client';

/** Die Wetterstation für den Vergleich (SPEC 7.5), wie sie der Admin sieht. */
export type StationStatus =
  | { station_id: null; weather_report_id: string | null }
  | {
      station_id: string;
      station_name: string | null;
      /** Kennung der Wettermeldung für das Wettersymbol, freiwillig. */
      weather_report_id: string | null;
      pending: boolean;
      historical_loaded_on: string | null;
      daily: number;
      first_daily: string | null;
      last_daily: string | null;
      hourly: number;
    };

function isNullableString(value: unknown): value is string | null {
  return value === null || typeof value === 'string';
}

export function parseStation(value: unknown): StationStatus {
  if (typeof value !== 'object' || value === null) {
    throw new ApiError(500, 'unexpected_response');
  }
  const record = value as Record<string, unknown>;
  if (!isNullableString(record.weather_report_id)) {
    throw new ApiError(500, 'unexpected_response');
  }
  if (record.station_id === null) {
    return { station_id: null, weather_report_id: record.weather_report_id };
  }
  if (
    typeof record.station_id !== 'string' ||
    !isNullableString(record.station_name) ||
    typeof record.pending !== 'boolean' ||
    !isNullableString(record.historical_loaded_on) ||
    typeof record.daily !== 'number' ||
    !isNullableString(record.first_daily) ||
    !isNullableString(record.last_daily) ||
    typeof record.hourly !== 'number'
  ) {
    throw new ApiError(500, 'unexpected_response');
  }
  return {
    station_id: record.station_id,
    station_name: record.station_name,
    weather_report_id: record.weather_report_id,
    pending: record.pending,
    historical_loaded_on: record.historical_loaded_on,
    daily: record.daily,
    first_daily: record.first_daily,
    last_daily: record.last_daily,
    hourly: record.hourly,
  };
}

export async function fetchStation(client: ApiClient): Promise<StationStatus> {
  return parseStation(await client.request('GET', '/admin/station'));
}

/** Leer entfernt die Station oder die Kennung der Wettermeldung. */
export async function saveStation(
  client: ApiClient,
  stationId: string,
  weatherReportId: string,
): Promise<StationStatus> {
  return parseStation(
    await client.request('PUT', '/admin/station', {
      station_id: stationId === '' ? null : stationId,
      weather_report_id: weatherReportId === '' ? null : weatherReportId,
    }),
  );
}
