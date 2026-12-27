import { ApiError, type ApiClient } from './client';
import { asFields, isInt, isListOf, isNumberOrNull } from './guards';
import { READING_FIELDS } from './history';
import type { PerField, ReferencePeriod } from './statistics';

export interface TrendYear {
  year: number;
  /** Mittel der Slot-Abweichungen, null ohne Wert. */
  anomaly_tenths: number | null;
  n: number;
  reliable: boolean;
  running: boolean;
}

export interface TrendLine {
  from_year: number;
  from_tenths: number;
  to_year: number;
  to_tenths: number;
}

export interface Trend {
  start_year: number;
  n_years: number;
  slope_tenths_per_decade: number | null;
  line: TrendLine | null;
}

export interface TrendField {
  years: TrendYear[];
  reliable_years: number;
  /** Ab 1996 (Standard) und ab 1979. */
  trends: Trend[];
}

/** Antwort von GET /statistics/trend (A12). */
export interface TrendStatistics extends PerField<TrendField> {
  reference_period: ReferencePeriod;
  year_threshold: number;
  running_year: number;
}

function isTrendYear(value: unknown): boolean {
  const fields = asFields(value);
  return (
    fields !== null &&
    isInt(fields.year) &&
    isNumberOrNull(fields.anomaly_tenths) &&
    isInt(fields.n) &&
    typeof fields.reliable === 'boolean' &&
    typeof fields.running === 'boolean'
  );
}

function isLine(value: unknown): boolean {
  if (value === null) {
    return true;
  }
  const fields = asFields(value);
  return (
    fields !== null &&
    isInt(fields.from_year) &&
    typeof fields.from_tenths === 'number' &&
    isInt(fields.to_year) &&
    typeof fields.to_tenths === 'number'
  );
}

function isTrend(value: unknown): boolean {
  const fields = asFields(value);
  return (
    fields !== null &&
    isInt(fields.start_year) &&
    isInt(fields.n_years) &&
    isNumberOrNull(fields.slope_tenths_per_decade) &&
    isLine(fields.line)
  );
}

function isTrendField(value: unknown): boolean {
  const fields = asFields(value);
  return (
    fields !== null &&
    isListOf(fields.years, isTrendYear) &&
    isInt(fields.reliable_years) &&
    isListOf(fields.trends, isTrend)
  );
}

export function isTrendStatistics(value: unknown): value is TrendStatistics {
  const fields = asFields(value);
  const period = asFields(fields?.reference_period);
  return (
    fields !== null &&
    period !== null &&
    isInt(period.start_year) &&
    isInt(period.end_year) &&
    isInt(fields.year_threshold) &&
    isInt(fields.running_year) &&
    READING_FIELDS.every((field) => isTrendField(fields[field]))
  );
}

/** GET /statistics/trend: A12. */
export async function fetchTrend(client: ApiClient): Promise<TrendStatistics> {
  const data = await client.request('GET', '/statistics/trend');
  if (!isTrendStatistics(data)) {
    throw new ApiError(200, 'unexpected_response');
  }
  return data;
}
