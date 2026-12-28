import { ApiError, type ApiClient } from './client';
import { asFields, isDate, isInt, isListOf, isNumberOrNull, isTenths } from './guards';
import { isStationHeader, READING_FIELDS, type StationHeader } from './history';
import type { PerField } from './statistics';

/** Ein Stichtag mit eigenem Wert, Stationswert und Abweichung je Messgröße. */
export interface ComparisonSlot {
  reading_date: string;
  year: number;
  month: number;
  slot: number;
  /** Fehlt die vorige Ablesung, zählt der Stichtag nicht für Mittel und Median. */
  previous_missing: boolean;
  current_tenths: number | null;
  station_current_tenths: number | null;
  anomaly_current_tenths: number | null;
  min_tenths: number | null;
  station_min_tenths: number | null;
  anomaly_min_tenths: number | null;
  max_tenths: number | null;
  station_max_tenths: number | null;
  anomaly_max_tenths: number | null;
}

/** Mittel und Median der Abweichung mit der Zahl der Stichtage, auf denen sie beruhen. */
export interface AnomalySummary {
  mean_tenths: number | null;
  median_tenths: number | null;
  n: number;
}

export interface LargestAnomaly {
  reading_date: string;
  own_tenths: number;
  station_tenths: number;
  anomaly_tenths: number;
}

export type ComparisonMonth = PerField<AnomalySummary> & { month: number };
export type ComparisonYear = PerField<AnomalySummary> & { year: number };

/** Antwort von GET /statistics/station (A15); ohne Station nur station: null. */
export type StationComparison =
  | { station: null; year: number }
  | {
      station: StationHeader;
      year: number;
      slots: ComparisonSlot[];
      months: ComparisonMonth[];
      years: ComparisonYear[];
      largest: PerField<LargestAnomaly[]>;
    };

function isSlot(value: unknown): boolean {
  const fields = asFields(value);
  return (
    fields !== null &&
    isDate(fields.reading_date) &&
    isInt(fields.year) &&
    isInt(fields.month) &&
    isInt(fields.slot) &&
    typeof fields.previous_missing === 'boolean' &&
    READING_FIELDS.every(
      (field) =>
        isTenths(fields[`${field}_tenths`]) &&
        isTenths(fields[`station_${field}_tenths`]) &&
        isTenths(fields[`anomaly_${field}_tenths`]),
    )
  );
}

function isSummary(value: unknown): boolean {
  const fields = asFields(value);
  return (
    fields !== null &&
    isNumberOrNull(fields.mean_tenths) &&
    isNumberOrNull(fields.median_tenths) &&
    isInt(fields.n)
  );
}

function isGroup(key: 'month' | 'year'): (value: unknown) => boolean {
  return (value) => {
    const fields = asFields(value);
    return (
      fields !== null &&
      isInt(fields[key]) &&
      READING_FIELDS.every((field) => isSummary(fields[field]))
    );
  };
}

function isLargest(value: unknown): boolean {
  const fields = asFields(value);
  return (
    fields !== null &&
    isDate(fields.reading_date) &&
    isInt(fields.own_tenths) &&
    isInt(fields.station_tenths) &&
    isInt(fields.anomaly_tenths)
  );
}

export function isStationComparison(value: unknown): value is StationComparison {
  const fields = asFields(value);
  if (fields === null || !isInt(fields.year)) {
    return false;
  }
  if (fields.station === null) {
    return true;
  }
  const largest = asFields(fields.largest);
  return (
    isStationHeader(fields.station) &&
    isListOf(fields.slots, isSlot) &&
    isListOf(fields.months, isGroup('month')) &&
    isListOf(fields.years, isGroup('year')) &&
    largest !== null &&
    READING_FIELDS.every((field) => isListOf(largest[field], isLargest))
  );
}

/** GET /statistics/station: A15, Vergleich mit der Wetterstation für ein Jahr. */
export async function fetchStationComparison(
  client: ApiClient,
  year: number,
): Promise<StationComparison> {
  const data = await client.request('GET', `/statistics/station?year=${year}`);
  if (!isStationComparison(data)) {
    throw new ApiError(200, 'unexpected_response');
  }
  return data;
}
