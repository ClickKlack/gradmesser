import { ApiError, type ApiClient } from './client';
import { asFields, isDate, isInt, isTenths } from './guards';

/** Das aktuelle Wetter der Station für die Startseite (SPEC 7.5). Zeitpunkte in UTC. */
export interface CurrentWeather {
  station_name: string | null;
  temperature: { tenths: number; measured_at: string } | null;
  /** Tief und Hoch der Station seit dem Tag nach dem letzten Stichtag. */
  period: { from: string; min_tenths: number | null; max_tenths: number | null } | null;
  /** Wettercode laut DWD-Zuordnung „present_weather“, 1 bis 31. */
  weather: { code: number; is_day: boolean; observed_at: string } | null;
}

const isTimestamp = (value: unknown): boolean =>
  typeof value === 'string' && /^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}:\d{2}Z$/.test(value);

function isTemperature(value: unknown): boolean {
  const fields = asFields(value);
  return (
    value === null || (fields !== null && isInt(fields.tenths) && isTimestamp(fields.measured_at))
  );
}

function isPeriod(value: unknown): boolean {
  const fields = asFields(value);
  return (
    value === null ||
    (fields !== null &&
      isDate(fields.from) &&
      isTenths(fields.min_tenths) &&
      isTenths(fields.max_tenths))
  );
}

function isWeather(value: unknown): boolean {
  const fields = asFields(value);
  return (
    value === null ||
    (fields !== null &&
      isInt(fields.code) &&
      typeof fields.is_day === 'boolean' &&
      isTimestamp(fields.observed_at))
  );
}

export function isCurrentWeather(value: unknown): value is CurrentWeather {
  const fields = asFields(value);
  return (
    fields !== null &&
    (fields.station_name === null || typeof fields.station_name === 'string') &&
    isTemperature(fields.temperature) &&
    isPeriod(fields.period) &&
    isWeather(fields.weather)
  );
}

/** NULL, solange keine Station eingetragen ist. */
export async function fetchCurrentWeather(client: ApiClient): Promise<CurrentWeather | null> {
  const fields = asFields(await client.request('GET', '/current-weather'));
  const current = fields?.current_weather;
  if (current === null) {
    return null;
  }
  if (!isCurrentWeather(current)) {
    throw new ApiError(500, 'unexpected_response');
  }
  return current;
}
