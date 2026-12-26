import { ApiError, type ApiClient } from './client';

/** Letzte Ablesung, Temperaturen in Zehntelgrad, NULL = Wert fehlt. */
export interface LastReading {
  reading_date: string;
  read_on: string | null;
  reading_time: string | null;
  current_tenths: number | null;
  min_tenths: number | null;
  max_tenths: number | null;
}

/** Offener Stichtag, zu dessen Zeitfenster heute gehört. */
export interface OpenReadingDate {
  reading_date: string;
  /** today: Stichtag ist heute, late: danach, early: ab der Mitte davor. */
  state: 'today' | 'late' | 'early';
  window_end: string;
}

/** Antwort von GET /due (SPEC 5.1). */
export interface DueStatus {
  today: string;
  target_time: string;
  open: OpenReadingDate | null;
  missed: string[];
  next: string;
  last_reading: LastReading | null;
  /** Stichtage mit Ablesung aus den letzten 30 Tagen, für die Rechnung ohne Netz. */
  recorded: string[];
}

const DATE = /^\d{4}-\d{2}-\d{2}$/;
const STATES = ['today', 'late', 'early'];

function isDate(value: unknown): value is string {
  return typeof value === 'string' && DATE.test(value);
}

function isTenths(value: unknown): value is number | null {
  return value === null || Number.isInteger(value);
}

function isRecord(value: unknown): value is Record<string, unknown> {
  return typeof value === 'object' && value !== null;
}

function isLastReading(value: unknown): value is LastReading | null {
  if (value === null) {
    return true;
  }
  return (
    isRecord(value) &&
    isDate(value.reading_date) &&
    (value.read_on === null || isDate(value.read_on)) &&
    (value.reading_time === null || typeof value.reading_time === 'string') &&
    isTenths(value.current_tenths) &&
    isTenths(value.min_tenths) &&
    isTenths(value.max_tenths)
  );
}

function isOpen(value: unknown): value is OpenReadingDate | null {
  if (value === null) {
    return true;
  }
  return (
    isRecord(value) &&
    isDate(value.reading_date) &&
    STATES.includes(value.state as string) &&
    isDate(value.window_end)
  );
}

export function isDueStatus(value: unknown): value is DueStatus {
  return (
    isRecord(value) &&
    isDate(value.today) &&
    typeof value.target_time === 'string' &&
    /^\d{2}:\d{2}$/.test(value.target_time) &&
    isOpen(value.open) &&
    Array.isArray(value.missed) &&
    value.missed.every(isDate) &&
    isDate(value.next) &&
    isLastReading(value.last_reading) &&
    Array.isArray(value.recorded) &&
    value.recorded.every(isDate)
  );
}

export async function fetchDueStatus(client: ApiClient): Promise<DueStatus> {
  const data = await client.request('GET', '/due');
  if (!isDueStatus(data)) {
    throw new ApiError(200, 'unexpected_response');
  }
  return data;
}
