import { ApiError, type ApiClient } from './client';
import { asFields, isInt, isListOf, isNumberOrNull, isTenths } from './guards';
import { READING_FIELDS } from './history';
import type { PerField, ReferencePeriod } from './statistics';

export interface HeatmapYear {
  year: number;
  /** Stichtage des Jahres bis heute; dahinter ist eine leere Zelle keine Lücke. */
  due: number;
}

export interface HeatmapField {
  /** Je Jahr 72 Werte in Zehntel, in der Reihenfolge von `years` */
  values: (number | null)[][];
  /** Abweichung vom üblichen Wert desselben Stichtags */
  anomalies: (number | null)[][];
}

/** Antwort von GET /statistics/heatmap (A9). */
export interface Heatmap extends PerField<HeatmapField> {
  reference_period: ReferencePeriod;
  years: HeatmapYear[];
}

const SLOTS = 72;

function isRow(check: (value: unknown) => boolean) {
  return (row: unknown) => isListOf(row, check) && (row as unknown[]).length === SLOTS;
}

function isField(value: unknown, years: number): boolean {
  const fields = asFields(value);
  return (
    fields !== null &&
    isListOf(fields.values, isRow(isTenths)) &&
    isListOf(fields.anomalies, isRow(isNumberOrNull)) &&
    (fields.values as unknown[]).length === years &&
    (fields.anomalies as unknown[]).length === years
  );
}

function isYear(value: unknown): boolean {
  const fields = asFields(value);
  return fields !== null && isInt(fields.year) && isInt(fields.due);
}

export function isHeatmap(value: unknown): value is Heatmap {
  const fields = asFields(value);
  const period = asFields(fields?.reference_period);
  if (fields === null || period === null || !isListOf(fields.years, isYear)) {
    return false;
  }
  const years = (fields.years as unknown[]).length;
  return (
    isInt(period.start_year) &&
    isInt(period.end_year) &&
    READING_FIELDS.every((field) => isField(fields[field], years))
  );
}

/** GET /statistics/heatmap: A9, Jahre × 72 Stichtage. */
export async function fetchHeatmap(client: ApiClient): Promise<Heatmap> {
  const data = await client.request('GET', '/statistics/heatmap');
  if (!isHeatmap(data)) {
    throw new ApiError(200, 'unexpected_response');
  }
  return data;
}
