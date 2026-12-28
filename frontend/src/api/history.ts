import { ApiError, type ApiClient } from './client';
import { asFields, isDate, isInt, isNumberOrNull, isTenths } from './guards';
import { isReading, type Reading } from './readings';

export type ReadingField = 'current' | 'min' | 'max';
export const READING_FIELDS: ReadingField[] = ['current', 'min', 'max'];

/** Die eingetragene Wetterstation, auf der ein Vergleich beruht (SPEC 7.5). */
export interface StationHeader {
  station_id: string;
  station_name: string | null;
}

/** Stationswert und Unterschied (eigener Wert minus Station) für eine Messgröße. */
export interface StationDifference {
  station_tenths: number | null;
  difference_tenths: number | null;
}

export type DayStation = StationHeader & { [field in ReadingField]: StationDifference };

export function isStationHeader(value: unknown): value is StationHeader {
  const fields = asFields(value);
  return (
    fields !== null &&
    typeof fields.station_id === 'string' &&
    (fields.station_name === null || typeof fields.station_name === 'string')
  );
}

function isDayStation(value: unknown): value is DayStation {
  const fields = asFields(value);
  return (
    fields !== null &&
    isStationHeader(value) &&
    READING_FIELDS.every((field) => {
      const entry = asFields(fields[field]);
      return entry !== null && isTenths(entry.station_tenths) && isTenths(entry.difference_tenths);
    })
  );
}

/** Gespeicherte Ablesung mit Bemerkung, wie sie Liste und Detail liefern. */
export interface StoredReading extends Reading {
  note: string | null;
}

export interface YearRecord {
  tenths: number;
  years: number[];
}

/** Vergleich eines Werts mit demselben Stichtag aller Jahre (SPEC 7.3, A1). */
export interface Figure {
  value: number | null;
  previous_year: number | null;
  reference: {
    start_year: number;
    end_year: number;
    mean_tenths: number | null;
    median_tenths: number | null;
    /** Bereich, in dem 8 von 10 Jahren lagen. */
    p10_tenths: number | null;
    p90_tenths: number | null;
    n: number;
  };
  rank: { warm: number; n: number } | null;
  warmest: YearRecord | null;
  coldest: YearRecord | null;
}

export interface YearRow {
  year: number;
  reading_date: string;
  current_tenths: number | null;
  min_tenths: number | null;
  max_tenths: number | null;
}

export interface ReadingDetail {
  reading_date: string;
  reading: StoredReading | null;
  period: { start: string; end: string; previous_missing: boolean };
  figures: { [field in ReadingField]: Figure };
  years: YearRow[];
  /** null, solange keine Wetterstation eingetragen ist */
  station: DayStation | null;
}

export type DeleteOutcome = { kind: 'deleted' } | { kind: 'conflict' } | { kind: 'notFound' };

export function isStoredReading(value: unknown): value is StoredReading {
  const fields = asFields(value);
  return (
    fields !== null && isReading(value) && (fields.note === null || typeof fields.note === 'string')
  );
}

function isRecord(value: unknown): boolean {
  if (value === null) {
    return true;
  }
  const fields = asFields(value);
  return (
    fields !== null &&
    isInt(fields.tenths) &&
    Array.isArray(fields.years) &&
    fields.years.every(isInt)
  );
}

function isFigure(value: unknown): value is Figure {
  const fields = asFields(value);
  const reference = asFields(fields?.reference);
  const rank = fields?.rank === null ? null : asFields(fields?.rank);
  return (
    fields !== null &&
    reference !== null &&
    isTenths(fields.value) &&
    isTenths(fields.previous_year) &&
    isInt(reference.start_year) &&
    isInt(reference.end_year) &&
    isNumberOrNull(reference.mean_tenths) &&
    isNumberOrNull(reference.median_tenths) &&
    isNumberOrNull(reference.p10_tenths) &&
    isNumberOrNull(reference.p90_tenths) &&
    isInt(reference.n) &&
    (fields.rank === null || (rank !== null && isInt(rank.warm) && isInt(rank.n))) &&
    isRecord(fields.warmest) &&
    isRecord(fields.coldest)
  );
}

function isYearRow(value: unknown): value is YearRow {
  const fields = asFields(value);
  return (
    fields !== null &&
    isInt(fields.year) &&
    isDate(fields.reading_date) &&
    isTenths(fields.current_tenths) &&
    isTenths(fields.min_tenths) &&
    isTenths(fields.max_tenths)
  );
}

export function isReadingDetail(value: unknown): value is ReadingDetail {
  const fields = asFields(value);
  const period = asFields(fields?.period);
  const figures = asFields(fields?.figures);
  return (
    fields !== null &&
    period !== null &&
    figures !== null &&
    isDate(fields.reading_date) &&
    (fields.reading === null || isStoredReading(fields.reading)) &&
    isDate(period.start) &&
    isDate(period.end) &&
    typeof period.previous_missing === 'boolean' &&
    READING_FIELDS.every((field) => isFigure(figures[field])) &&
    Array.isArray(fields.years) &&
    fields.years.every(isYearRow) &&
    (fields.station === null || isDayStation(fields.station))
  );
}

/** GET /readings/{date}: ein Stichtag mit Vergleich über alle Jahre. */
export async function fetchReadingDetail(
  client: ApiClient,
  readingDate: string,
): Promise<ReadingDetail> {
  const data = await client.request('GET', `/readings/${readingDate}`);
  if (!isReadingDetail(data)) {
    throw new ApiError(200, 'unexpected_response');
  }
  return data;
}

/** GET /readings?from=&to=: gespeicherte Ablesungen eines Zeitraums. */
export async function fetchReadings(
  client: ApiClient,
  from: string,
  to: string,
): Promise<StoredReading[]> {
  const data = await client.request('GET', `/readings?from=${from}&to=${to}`);
  const readings = asFields(data)?.readings;
  if (!Array.isArray(readings) || !readings.every(isStoredReading)) {
    throw new ApiError(200, 'unexpected_response');
  }
  return readings;
}

/**
 * DELETE /readings/{date}, nur für den Admin. Mit der Version, damit keine
 * Änderung gelöscht wird, die er noch nicht gesehen hat.
 */
export async function deleteReading(
  client: ApiClient,
  readingDate: string,
  version: number,
): Promise<DeleteOutcome> {
  try {
    await client.request('DELETE', `/readings/${readingDate}`, { version });
  } catch (error) {
    if (error instanceof ApiError && error.status === 409) {
      return { kind: 'conflict' };
    }
    if (error instanceof ApiError && error.status === 404) {
      return { kind: 'notFound' };
    }
    throw error;
  }
  return { kind: 'deleted' };
}
