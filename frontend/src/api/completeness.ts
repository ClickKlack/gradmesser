import { ApiError, type ApiClient } from './client';
import { asFields, isDate, isInt, isListOf } from './guards';
import { READING_FIELDS } from './history';
import type { PerField } from './statistics';

export interface FieldCount {
  n: number;
  reliable: boolean;
}

export interface CompletenessYear extends PerField<FieldCount> {
  year: number;
  running: boolean;
  /** Stichtage bis heute, im abgeschlossenen Jahr 72. */
  expected: number;
  readings: number;
  /** Stichtage ohne Ablesung. */
  missing: string[];
}

/** Antwort von GET /statistics/completeness (A14), neueste Jahre zuerst. */
export interface CompletenessStatistics {
  year_threshold: number;
  running_year: number;
  years: CompletenessYear[];
}

function isFieldCount(value: unknown): boolean {
  const fields = asFields(value);
  return fields !== null && isInt(fields.n) && typeof fields.reliable === 'boolean';
}

function isYear(value: unknown): boolean {
  const fields = asFields(value);
  return (
    fields !== null &&
    isInt(fields.year) &&
    typeof fields.running === 'boolean' &&
    isInt(fields.expected) &&
    isInt(fields.readings) &&
    isListOf(fields.missing, isDate) &&
    READING_FIELDS.every((field) => isFieldCount(fields[field]))
  );
}

export function isCompletenessStatistics(value: unknown): value is CompletenessStatistics {
  const fields = asFields(value);
  return (
    fields !== null &&
    isInt(fields.year_threshold) &&
    isInt(fields.running_year) &&
    isListOf(fields.years, isYear)
  );
}

/** GET /statistics/completeness: A14. */
export async function fetchCompleteness(client: ApiClient): Promise<CompletenessStatistics> {
  const data = await client.request('GET', '/statistics/completeness');
  if (!isCompletenessStatistics(data)) {
    throw new ApiError(200, 'unexpected_response');
  }
  return data;
}
