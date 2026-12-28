import { ApiError, type ApiClient } from './client';
import { asFields, isDate, isInt, isListOf, isNumberOrNull, isTenths } from './guards';
import { isStationHeader, READING_FIELDS, type ReadingField, type StationHeader } from './history';

export type PerField<T> = { [field in ReadingField]: T };

/** Grundkennzahlen mit der Anzahl der Werte, auf denen sie beruhen (SPEC 7.1). */
export interface FieldSummary {
  n: number;
  mean_tenths: number | null;
  median_tenths: number | null;
  min_tenths: number | null;
  max_tenths: number | null;
}

export interface ReferencePeriod {
  start_year: number;
  end_year: number;
}

export interface MonthField extends FieldSummary {
  reliable: boolean;
  anomaly_tenths: number | null;
  previous_year: FieldSummary;
  reference: FieldSummary;
}

export interface MonthSlot {
  slot: number;
  reading_date: string;
  current_tenths: number | null;
  min_tenths: number | null;
  max_tenths: number | null;
  previous_current_tenths: number | null;
  previous_min_tenths: number | null;
  previous_max_tenths: number | null;
  reference_current_tenths: number | null;
  reference_min_tenths: number | null;
  reference_max_tenths: number | null;
  /** Nur vorhanden, wenn eine Wetterstation eingetragen ist */
  station_current_tenths?: number | null;
  station_min_tenths?: number | null;
  station_max_tenths?: number | null;
}

export interface MonthStatistics {
  year: number;
  month: number;
  running: boolean;
  reference_period: ReferencePeriod;
  slots: MonthSlot[];
  summary: PerField<MonthField>;
  station: StationHeader | null;
}

export interface Band {
  p10: number;
  median: number;
  p90: number;
}

export interface YearSlot {
  reading_date: string;
  month: number;
  slot: number;
  current_tenths: number | null;
  min_tenths: number | null;
  max_tenths: number | null;
  band_current: Band | null;
  band_min: Band | null;
  band_max: Band | null;
  station_current_tenths?: number | null;
  station_min_tenths?: number | null;
  station_max_tenths?: number | null;
}

export interface YearMonthField extends FieldSummary {
  reliable: boolean;
  reference_mean_tenths: number | null;
}

export interface YearMonth extends PerField<YearMonthField> {
  month: number;
}

export interface YearField extends FieldSummary {
  reliable: boolean;
  anomaly_tenths: number | null;
  previous_year_mean_tenths: number | null;
  warmest_dates: string[];
  coldest_dates: string[];
}

export interface YearStatistics {
  year: number;
  running: boolean;
  reference_period: ReferencePeriod;
  slots: YearSlot[];
  months: YearMonth[];
  summary: PerField<YearField>;
  station: StationHeader | null;
}

/** Ist eine Station eingetragen, trägt jeder Slot ihre Werte, sonst keiner. */
function hasStationValues(value: unknown, withStation: boolean): boolean {
  const fields = asFields(value);
  return READING_FIELDS.every((field) => {
    const tenths = fields?.[`station_${field}_tenths`];
    return withStation ? tenths !== undefined && isTenths(tenths) : tenths === undefined;
  });
}

function isStationOrNull(value: unknown): boolean {
  return value === null || isStationHeader(value);
}

function isSummary(value: unknown): boolean {
  const fields = asFields(value);
  return (
    fields !== null &&
    isInt(fields.n) &&
    isNumberOrNull(fields.mean_tenths) &&
    isNumberOrNull(fields.median_tenths) &&
    isTenths(fields.min_tenths) &&
    isTenths(fields.max_tenths)
  );
}

function isPeriod(value: unknown): boolean {
  const fields = asFields(value);
  return fields !== null && isInt(fields.start_year) && isInt(fields.end_year);
}

function perField(value: unknown, check: (item: unknown) => boolean): boolean {
  const fields = asFields(value);
  return fields !== null && READING_FIELDS.every((field) => check(fields[field]));
}

function isMonthField(value: unknown): boolean {
  const fields = asFields(value);
  return (
    fields !== null &&
    isSummary(value) &&
    typeof fields.reliable === 'boolean' &&
    isNumberOrNull(fields.anomaly_tenths) &&
    isSummary(fields.previous_year) &&
    isSummary(fields.reference)
  );
}

function isMonthSlot(value: unknown): boolean {
  const fields = asFields(value);
  return (
    fields !== null &&
    isInt(fields.slot) &&
    isDate(fields.reading_date) &&
    READING_FIELDS.every(
      (field) =>
        isTenths(fields[`${field}_tenths`]) &&
        isTenths(fields[`previous_${field}_tenths`]) &&
        isNumberOrNull(fields[`reference_${field}_tenths`]),
    )
  );
}

export function isMonthStatistics(value: unknown): value is MonthStatistics {
  const fields = asFields(value);
  return (
    fields !== null &&
    isInt(fields.year) &&
    isInt(fields.month) &&
    typeof fields.running === 'boolean' &&
    isPeriod(fields.reference_period) &&
    isListOf(fields.slots, isMonthSlot) &&
    perField(fields.summary, isMonthField) &&
    isStationOrNull(fields.station) &&
    isListOf(fields.slots, (slot) => hasStationValues(slot, fields.station !== null))
  );
}

function isBand(value: unknown): boolean {
  if (value === null) {
    return true;
  }
  const fields = asFields(value);
  return (
    fields !== null &&
    typeof fields.p10 === 'number' &&
    typeof fields.median === 'number' &&
    typeof fields.p90 === 'number'
  );
}

function isYearSlot(value: unknown): boolean {
  const fields = asFields(value);
  return (
    fields !== null &&
    isDate(fields.reading_date) &&
    isInt(fields.month) &&
    isInt(fields.slot) &&
    READING_FIELDS.every(
      (field) => isTenths(fields[`${field}_tenths`]) && isBand(fields[`band_${field}`]),
    )
  );
}

function isYearMonthField(value: unknown): boolean {
  const fields = asFields(value);
  return (
    fields !== null &&
    isSummary(value) &&
    typeof fields.reliable === 'boolean' &&
    isNumberOrNull(fields.reference_mean_tenths)
  );
}

function isYearMonth(value: unknown): boolean {
  return isInt(asFields(value)?.month) && perField(value, isYearMonthField);
}

function isYearField(value: unknown): boolean {
  const fields = asFields(value);
  return (
    fields !== null &&
    isSummary(value) &&
    typeof fields.reliable === 'boolean' &&
    isNumberOrNull(fields.anomaly_tenths) &&
    isNumberOrNull(fields.previous_year_mean_tenths) &&
    isListOf(fields.warmest_dates, isDate) &&
    isListOf(fields.coldest_dates, isDate)
  );
}

export function isYearStatistics(value: unknown): value is YearStatistics {
  const fields = asFields(value);
  return (
    fields !== null &&
    isInt(fields.year) &&
    typeof fields.running === 'boolean' &&
    isPeriod(fields.reference_period) &&
    isListOf(fields.slots, isYearSlot) &&
    isListOf(fields.months, isYearMonth) &&
    perField(fields.summary, isYearField) &&
    isStationOrNull(fields.station) &&
    isListOf(fields.slots, (slot) => hasStationValues(slot, fields.station !== null))
  );
}

/** GET /statistics/month: A2, ein Monat. */
export async function fetchMonthStatistics(
  client: ApiClient,
  year: number,
  month: number,
): Promise<MonthStatistics> {
  const data = await client.request('GET', `/statistics/month?year=${year}&month=${month}`);
  if (!isMonthStatistics(data)) {
    throw new ApiError(200, 'unexpected_response');
  }
  return data;
}

/** GET /statistics/year: A3, ein Jahr. */
export async function fetchYearStatistics(
  client: ApiClient,
  year: number,
): Promise<YearStatistics> {
  const data = await client.request('GET', `/statistics/year?year=${year}`);
  if (!isYearStatistics(data)) {
    throw new ApiError(200, 'unexpected_response');
  }
  return data;
}
