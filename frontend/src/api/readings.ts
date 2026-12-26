import { isWarning, type Warning } from '../plausibility';
import { ApiError, type ApiClient } from './client';

/** Gespeicherte Ablesung, wie der Server sie meldet. */
export interface Reading {
  reading_date: string;
  read_on: string | null;
  reading_time: string | null;
  current_tenths: number | null;
  min_tenths: number | null;
  max_tenths: number | null;
  version: number;
}

/** Einordnung nach dem Speichern (SPEC 5.4). */
export interface Comparison {
  previous_year: { year: number; current_tenths: number | null };
  reference_mean: { start_year: number; end_year: number; mean_tenths: number | null; n: number };
  records: { field: string; kind: string; since: number }[];
}

export interface ReadingRequest {
  client_uuid: string;
  version: number | null;
  read_on: string | null;
  reading_time: string | null;
  current_tenths: number | null;
  min_tenths: number | null;
  max_tenths: number | null;
  confirmed: boolean;
}

export type SaveOutcome =
  | { kind: 'saved'; reading: Reading; comparison: Comparison }
  | { kind: 'confirm'; warnings: Warning[] }
  | { kind: 'conflict'; server: Reading | null };

function isTenths(value: unknown): boolean {
  return value === null || Number.isInteger(value);
}

export function isReading(value: unknown): value is Reading {
  if (typeof value !== 'object' || value === null) {
    return false;
  }
  const record = value as Record<string, unknown>;
  return (
    typeof record.reading_date === 'string' &&
    (record.read_on === null || typeof record.read_on === 'string') &&
    (record.reading_time === null || typeof record.reading_time === 'string') &&
    isTenths(record.current_tenths) &&
    isTenths(record.min_tenths) &&
    isTenths(record.max_tenths) &&
    Number.isInteger(record.version)
  );
}

function isComparison(value: unknown): value is Comparison {
  if (typeof value !== 'object' || value === null) {
    return false;
  }
  const {
    previous_year: previous,
    reference_mean: mean,
    records,
  } = value as Record<string, unknown>;
  if (
    typeof previous !== 'object' ||
    previous === null ||
    typeof mean !== 'object' ||
    mean === null
  ) {
    return false;
  }
  const p = previous as Record<string, unknown>;
  const m = mean as Record<string, unknown>;
  return (
    Number.isInteger(p.year) &&
    isTenths(p.current_tenths) &&
    Number.isInteger(m.start_year) &&
    Number.isInteger(m.end_year) &&
    (m.mean_tenths === null || typeof m.mean_tenths === 'number') &&
    Number.isInteger(m.n) &&
    Array.isArray(records) &&
    records.every((record: unknown) => {
      if (typeof record !== 'object' || record === null) {
        return false;
      }
      const r = record as Record<string, unknown>;
      return typeof r.field === 'string' && typeof r.kind === 'string' && Number.isInteger(r.since);
    })
  );
}

function field(data: unknown, name: string): unknown {
  return typeof data === 'object' && data !== null
    ? (data as Record<string, unknown>)[name]
    : undefined;
}

/**
 * PUT /readings/{date}. Rückfrage und Konflikt sind erwartete Antworten und
 * kommen als Ergebnis, alles andere als ApiError.
 */
export async function saveReading(
  client: ApiClient,
  readingDate: string,
  request: ReadingRequest,
): Promise<SaveOutcome> {
  let data: unknown;
  try {
    data = await client.request('PUT', `/readings/${readingDate}`, { ...request });
  } catch (error) {
    if (error instanceof ApiError && error.status === 409) {
      const server = field(error.data, 'reading');
      if (server === null || isReading(server)) {
        return { kind: 'conflict', server };
      }
    }
    if (error instanceof ApiError && error.code === 'confirmation_required') {
      const warnings = field(error.data, 'warnings');
      if (Array.isArray(warnings) && warnings.every(isWarning)) {
        return { kind: 'confirm', warnings };
      }
    }
    throw error;
  }
  const reading = field(data, 'reading');
  const comparison = field(data, 'comparison');
  if (!isReading(reading) || !isComparison(comparison)) {
    throw new ApiError(200, 'unexpected_response');
  }
  return { kind: 'saved', reading, comparison };
}
