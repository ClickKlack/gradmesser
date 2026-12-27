import { ApiError, type ApiClient } from './client';
import { asFields, isInt, isListOf, isNumberOrNull } from './guards';
import { READING_FIELDS } from './history';
import type { PerField, ReferencePeriod } from './statistics';

export interface YearCell {
  year: number;
  mean_tenths: number | null;
  n: number;
  reliable: boolean;
  running: boolean;
  /** Differenz zum zuerst gewählten Jahr, beim ersten null. */
  difference_tenths: number | null;
}

export interface YearComparisonMonth {
  month: number;
  reference_mean_tenths: number | null;
  years: YearCell[];
}

export interface YearComparisonField {
  months: YearComparisonMonth[];
  year: YearCell[];
}

/** Antwort von GET /statistics/compare-years (A4). */
export interface YearComparison extends PerField<YearComparisonField> {
  years: number[];
  reference_period: ReferencePeriod;
}

export interface SpanFigures {
  n: number;
  mean_tenths: number | null;
  median_tenths: number | null;
  standard_deviation_tenths: number | null;
}

export interface SpanPair {
  a: SpanFigures;
  b: SpanFigures;
  /** B − A */
  difference_mean_tenths: number | null;
  difference_median_tenths: number | null;
}

export interface PeriodComparisonField {
  months: (SpanPair & { month: number })[];
  year: SpanPair;
}

/** Antwort von GET /statistics/compare-periods (A5). */
export interface PeriodComparison extends PerField<PeriodComparisonField> {
  a: ReferencePeriod;
  b: ReferencePeriod;
}

function isSpan(value: unknown): boolean {
  const fields = asFields(value);
  return fields !== null && isInt(fields.start_year) && isInt(fields.end_year);
}

function isYearCell(value: unknown): boolean {
  const fields = asFields(value);
  return (
    fields !== null &&
    isInt(fields.year) &&
    isNumberOrNull(fields.mean_tenths) &&
    isInt(fields.n) &&
    typeof fields.reliable === 'boolean' &&
    typeof fields.running === 'boolean' &&
    isNumberOrNull(fields.difference_tenths)
  );
}

function isYearMonth(value: unknown): boolean {
  const fields = asFields(value);
  return (
    fields !== null &&
    isInt(fields.month) &&
    isNumberOrNull(fields.reference_mean_tenths) &&
    isListOf(fields.years, isYearCell)
  );
}

function isYearField(value: unknown): boolean {
  const fields = asFields(value);
  return (
    fields !== null && isListOf(fields.months, isYearMonth) && isListOf(fields.year, isYearCell)
  );
}

export function isYearComparison(value: unknown): value is YearComparison {
  const fields = asFields(value);
  return (
    fields !== null &&
    isListOf(fields.years, isInt) &&
    isSpan(fields.reference_period) &&
    READING_FIELDS.every((field) => isYearField(fields[field]))
  );
}

function isFigures(value: unknown): boolean {
  const fields = asFields(value);
  return (
    fields !== null &&
    isInt(fields.n) &&
    isNumberOrNull(fields.mean_tenths) &&
    isNumberOrNull(fields.median_tenths) &&
    isNumberOrNull(fields.standard_deviation_tenths)
  );
}

function isPair(value: unknown): boolean {
  const fields = asFields(value);
  return (
    fields !== null &&
    isFigures(fields.a) &&
    isFigures(fields.b) &&
    isNumberOrNull(fields.difference_mean_tenths) &&
    isNumberOrNull(fields.difference_median_tenths)
  );
}

function isPeriodField(value: unknown): boolean {
  const fields = asFields(value);
  return (
    fields !== null &&
    isListOf(fields.months, (month) => isPair(month) && isInt(asFields(month)?.month)) &&
    isPair(fields.year)
  );
}

export function isPeriodComparison(value: unknown): value is PeriodComparison {
  const fields = asFields(value);
  return (
    fields !== null &&
    isSpan(fields.a) &&
    isSpan(fields.b) &&
    READING_FIELDS.every((field) => isPeriodField(fields[field]))
  );
}

/** GET /statistics/compare-years: A4, das erste Jahr ist die Basis der Differenzen. */
export async function fetchYearComparison(
  client: ApiClient,
  years: number[],
): Promise<YearComparison> {
  const data = await client.request('GET', `/statistics/compare-years?years=${years.join(',')}`);
  if (!isYearComparison(data)) {
    throw new ApiError(200, 'unexpected_response');
  }
  return data;
}

/** GET /statistics/compare-periods: A5, Differenz ist B − A. */
export async function fetchPeriodComparison(
  client: ApiClient,
  a: ReferencePeriod,
  b: ReferencePeriod,
): Promise<PeriodComparison> {
  const span = (period: ReferencePeriod) => `${period.start_year}-${period.end_year}`;
  const data = await client.request('GET', `/statistics/compare-periods?a=${span(a)}&b=${span(b)}`);
  if (!isPeriodComparison(data)) {
    throw new ApiError(200, 'unexpected_response');
  }
  return data;
}
