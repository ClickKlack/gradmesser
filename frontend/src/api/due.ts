import { ApiError, type ApiClient } from './client';

/** Letzte Ablesung, Temperaturen in Zehntelgrad, NULL = Wert fehlt. */
export interface LastReading {
  reading_date: string;
  reading_time: string | null;
  current_tenths: number | null;
  min_tenths: number | null;
  max_tenths: number | null;
}

/** Antwort von GET /due (SPEC 5.1). */
export interface DueStatus {
  today: string;
  target_time: string;
  due_today: string | null;
  overdue: string[];
  next: string;
  last_reading: LastReading | null;
}

const DATE = /^\d{4}-\d{2}-\d{2}$/;

function isDate(value: unknown): value is string {
  return typeof value === 'string' && DATE.test(value);
}

function isTenths(value: unknown): value is number | null {
  return value === null || Number.isInteger(value);
}

function isLastReading(value: unknown): value is LastReading | null {
  if (value === null) {
    return true;
  }
  if (typeof value !== 'object') {
    return false;
  }
  const record = value as Record<string, unknown>;
  return (
    isDate(record.reading_date) &&
    (record.reading_time === null || typeof record.reading_time === 'string') &&
    isTenths(record.current_tenths) &&
    isTenths(record.min_tenths) &&
    isTenths(record.max_tenths)
  );
}

function isDueStatus(value: unknown): value is DueStatus {
  if (typeof value !== 'object' || value === null) {
    return false;
  }
  const record = value as Record<string, unknown>;
  return (
    isDate(record.today) &&
    typeof record.target_time === 'string' &&
    /^\d{2}:\d{2}$/.test(record.target_time) &&
    (record.due_today === null || isDate(record.due_today)) &&
    Array.isArray(record.overdue) &&
    record.overdue.every(isDate) &&
    isDate(record.next) &&
    isLastReading(record.last_reading)
  );
}

export async function fetchDueStatus(client: ApiClient): Promise<DueStatus> {
  const data = await client.request('GET', '/due');
  if (!isDueStatus(data)) {
    throw new ApiError(200, 'unexpected_response');
  }
  return data;
}
