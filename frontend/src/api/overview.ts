import { ApiError, type ApiClient } from './client';
import { asFields, isInt, isListOf, isNumberOrNull } from './guards';
import { READING_FIELDS } from './history';
import type { PerField, ReferencePeriod } from './statistics';

export interface MonthCell {
  /** Mittlere Slot-Abweichung; null, wenn der Monat zu wenige Werte hat */
  anomaly_tenths: number | null;
  n: number;
}

export interface YearToDateField {
  n: number;
  mean_tenths: number | null;
  /** Nur Stichtage, die auch im Vorjahr einen Wert haben */
  paired_n: number;
  paired_mean_tenths: number | null;
  previous_mean_tenths: number | null;
  difference_tenths: number | null;
}

export interface YearToDate extends PerField<YearToDateField> {
  year: number;
  previous_year: number;
}

/** Antwort von GET /statistics/overview (SPEC 6.4). */
export interface Overview {
  reference_period: ReferencePeriod;
  years: number[];
  /** Je Messgröße und Jahr zwölf Monate */
  months: PerField<MonthCell[][]>;
  year_to_date: YearToDate;
}

function isCell(value: unknown): boolean {
  const fields = asFields(value);
  return fields !== null && isNumberOrNull(fields.anomaly_tenths) && isInt(fields.n);
}

function isRow(value: unknown): boolean {
  return isListOf(value, isCell) && (value as unknown[]).length === 12;
}

function isYearToDateField(value: unknown): boolean {
  const fields = asFields(value);
  return (
    fields !== null &&
    isInt(fields.n) &&
    isNumberOrNull(fields.mean_tenths) &&
    isInt(fields.paired_n) &&
    isNumberOrNull(fields.paired_mean_tenths) &&
    isNumberOrNull(fields.previous_mean_tenths) &&
    isNumberOrNull(fields.difference_tenths)
  );
}

export function isOverview(value: unknown): value is Overview {
  const fields = asFields(value);
  const period = asFields(fields?.reference_period);
  const months = asFields(fields?.months);
  const toDate = asFields(fields?.year_to_date);
  if (fields === null || period === null || months === null || toDate === null) {
    return false;
  }
  const years = isListOf(fields.years, isInt) ? (fields.years as unknown[]).length : -1;
  return (
    years >= 0 &&
    isInt(period.start_year) &&
    isInt(period.end_year) &&
    READING_FIELDS.every(
      (field) => isListOf(months[field], isRow) && (months[field] as unknown[]).length === years,
    ) &&
    isInt(toDate.year) &&
    isInt(toDate.previous_year) &&
    READING_FIELDS.every((field) => isYearToDateField(toDate[field]))
  );
}

/** GET /statistics/overview: Monatsabweichungen aller Jahre und Jahresmittel bisher. */
export async function fetchOverview(client: ApiClient): Promise<Overview> {
  const data = await client.request('GET', '/statistics/overview');
  if (!isOverview(data)) {
    throw new ApiError(200, 'unexpected_response');
  }
  return data;
}
