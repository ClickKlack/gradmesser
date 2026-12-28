import { ApiError, type ApiClient } from './client';
import { asFields, isInt, isListOf, isNumberOrNull, isTenths } from './guards';
import { isStationHeader, READING_FIELDS, type StationHeader } from './history';
import type { FieldSummary, PerField, ReferencePeriod } from './statistics';

/** Ein Jahr einer Reihe über die Jahre: Monat oder Jahreszeit. */
export interface PeriodYear extends FieldSummary {
  year: number;
  reliable: boolean;
  running: boolean;
}

export interface SeasonYear extends PeriodYear {
  anomaly_tenths: number | null;
}

export interface RankEntry {
  rank: number;
  year: number;
  mean_tenths: number;
}

/** Ein Jahr in A6; mit Station auch ihr Mittel über dieselben Stichtage. */
export interface MonthYear extends PeriodYear {
  station_mean_tenths?: number | null;
  station_n?: number;
}

export interface MonthOverYearsField {
  summary: FieldSummary;
  reference: FieldSummary;
  years: MonthYear[];
  ranking: RankEntry[];
}

/** Antwort von GET /statistics/months (A6). */
export interface MonthOverYears extends PerField<MonthOverYearsField> {
  month: number;
  reference_period: ReferencePeriod;
  station: StationHeader | null;
}

export const SEASONS = ['winter', 'spring', 'summer', 'autumn'] as const;
export type SeasonName = (typeof SEASONS)[number];

export interface SeasonField {
  reference: FieldSummary;
  years: SeasonYear[];
  ranking: RankEntry[];
}

/** Antwort von GET /statistics/seasons (A7). */
export interface SeasonStatistics {
  reference_period: ReferencePeriod;
  season_threshold: number;
  seasons: { [season in SeasonName]: PerField<SeasonField> };
}

export interface DecadeField extends FieldSummary {
  standard_deviation_tenths: number | null;
  anomaly_tenths: number | null;
  reliable_years: number;
}

export interface Decade extends PerField<DecadeField> {
  decade: number;
  from_year: number;
  to_year: number;
  running: boolean;
  expected: number;
}

/** Antwort von GET /statistics/decades (A8). */
export interface DecadeStatistics {
  reference_period: ReferencePeriod;
  year_threshold: number;
  decades: Decade[];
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

function isPeriodYear(value: unknown): boolean {
  const fields = asFields(value);
  return (
    fields !== null &&
    isSummary(value) &&
    isInt(fields.year) &&
    typeof fields.reliable === 'boolean' &&
    typeof fields.running === 'boolean'
  );
}

function isSeasonYear(value: unknown): boolean {
  return isPeriodYear(value) && isNumberOrNull(asFields(value)?.anomaly_tenths);
}

function isRankEntry(value: unknown): boolean {
  const fields = asFields(value);
  return (
    fields !== null &&
    isInt(fields.rank) &&
    isInt(fields.year) &&
    typeof fields.mean_tenths === 'number'
  );
}

function perField(value: unknown, check: (item: unknown) => boolean): boolean {
  const fields = asFields(value);
  return fields !== null && READING_FIELDS.every((field) => check(fields[field]));
}

function isMonthYear(value: unknown, withStation: boolean): boolean {
  const fields = asFields(value);
  if (fields === null || !isPeriodYear(value)) {
    return false;
  }
  return withStation
    ? isNumberOrNull(fields.station_mean_tenths) && isInt(fields.station_n)
    : fields.station_mean_tenths === undefined && fields.station_n === undefined;
}

function isMonthField(value: unknown, withStation: boolean): boolean {
  const fields = asFields(value);
  return (
    fields !== null &&
    isSummary(fields.summary) &&
    isSummary(fields.reference) &&
    isListOf(fields.years, (year) => isMonthYear(year, withStation)) &&
    isListOf(fields.ranking, isRankEntry)
  );
}

export function isMonthOverYears(value: unknown): value is MonthOverYears {
  const fields = asFields(value);
  return (
    fields !== null &&
    isInt(fields.month) &&
    isPeriod(fields.reference_period) &&
    (fields.station === null || isStationHeader(fields.station)) &&
    perField(value, (field) => isMonthField(field, fields.station !== null))
  );
}

function isSeasonField(value: unknown): boolean {
  const fields = asFields(value);
  return (
    fields !== null &&
    isSummary(fields.reference) &&
    isListOf(fields.years, isSeasonYear) &&
    isListOf(fields.ranking, isRankEntry)
  );
}

export function isSeasonStatistics(value: unknown): value is SeasonStatistics {
  const fields = asFields(value);
  const seasons = asFields(fields?.seasons);
  return (
    fields !== null &&
    seasons !== null &&
    isPeriod(fields.reference_period) &&
    isInt(fields.season_threshold) &&
    SEASONS.every((season) => perField(seasons[season], isSeasonField))
  );
}

function isDecadeField(value: unknown): boolean {
  const fields = asFields(value);
  return (
    fields !== null &&
    isSummary(value) &&
    isNumberOrNull(fields.standard_deviation_tenths) &&
    isNumberOrNull(fields.anomaly_tenths) &&
    isInt(fields.reliable_years)
  );
}

function isDecade(value: unknown): boolean {
  const fields = asFields(value);
  return (
    fields !== null &&
    isInt(fields.decade) &&
    isInt(fields.from_year) &&
    isInt(fields.to_year) &&
    typeof fields.running === 'boolean' &&
    isInt(fields.expected) &&
    perField(value, isDecadeField)
  );
}

export function isDecadeStatistics(value: unknown): value is DecadeStatistics {
  const fields = asFields(value);
  return (
    fields !== null &&
    isPeriod(fields.reference_period) &&
    isInt(fields.year_threshold) &&
    isListOf(fields.decades, isDecade)
  );
}

async function fetchChecked<T>(
  client: ApiClient,
  path: string,
  check: (value: unknown) => value is T,
): Promise<T> {
  const data = await client.request('GET', path);
  if (!check(data)) {
    throw new ApiError(200, 'unexpected_response');
  }
  return data;
}

/** GET /statistics/months: A6, ein Monat über alle Jahre. */
export function fetchMonthOverYears(client: ApiClient, month: number): Promise<MonthOverYears> {
  return fetchChecked(client, `/statistics/months?month=${month}`, isMonthOverYears);
}

/** GET /statistics/seasons: A7. */
export function fetchSeasons(client: ApiClient): Promise<SeasonStatistics> {
  return fetchChecked(client, '/statistics/seasons', isSeasonStatistics);
}

/** GET /statistics/decades: A8. */
export function fetchDecades(client: ApiClient): Promise<DecadeStatistics> {
  return fetchChecked(client, '/statistics/decades', isDecadeStatistics);
}
