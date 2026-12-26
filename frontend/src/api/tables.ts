import { ApiError, type ApiClient } from './client';
import { asFields, isInt, isListOf, isNumberOrNull } from './guards';
import { READING_FIELDS, type ReadingField } from './history';
import type { FieldSummary, PerField, ReferencePeriod } from './statistics';

export type TableView = 'months' | 'days' | 'years';
export type TableStatistic = 'mean' | 'median' | 'min' | 'max';
export const TABLE_STATISTICS: TableStatistic[] = ['mean', 'median', 'min', 'max'];

export interface TableCell {
  year: number;
  value: number | null;
  n: number;
  reliable: boolean;
  anomaly: number | null;
  warmest: boolean;
  coldest: boolean;
}

export interface TableSummary {
  value: number | null;
  n: number;
}

export interface TableRow {
  cells: TableCell[];
  total: TableSummary;
  usual: TableSummary;
}

export interface MonthRow extends TableRow {
  month: number;
}

export interface DayRow extends TableRow {
  month: number;
  slot: number;
}

interface TableHead {
  from: number;
  to: number;
  running_year: number | null;
  reference_period: ReferencePeriod;
}

export interface MonthTable extends TableHead {
  view: 'months';
  metric: ReadingField;
  statistic: TableStatistic;
  rows: MonthRow[];
  year_row: TableRow;
}

export interface DayTable extends TableHead {
  view: 'days';
  metric: ReadingField;
  rows: DayRow[];
}

export interface YearListField extends FieldSummary {
  reliable: boolean;
}

export interface YearListRow extends PerField<YearListField> {
  year: number;
  readings: number;
  frost: number;
  hot: number;
}

export interface YearTable extends TableHead {
  view: 'years';
  rows: YearListRow[];
}

export interface TableRequest {
  metric: ReadingField;
  statistic: TableStatistic;
  from: number;
  to: number;
}

function isCell(value: unknown): boolean {
  const fields = asFields(value);
  return (
    fields !== null &&
    isInt(fields.year) &&
    isNumberOrNull(fields.value) &&
    isInt(fields.n) &&
    typeof fields.reliable === 'boolean' &&
    isNumberOrNull(fields.anomaly) &&
    typeof fields.warmest === 'boolean' &&
    typeof fields.coldest === 'boolean'
  );
}

function isSummary(value: unknown): boolean {
  const fields = asFields(value);
  return fields !== null && isNumberOrNull(fields.value) && isInt(fields.n);
}

function isRow(value: unknown): boolean {
  const fields = asFields(value);
  return (
    fields !== null &&
    isListOf(fields.cells, isCell) &&
    isSummary(fields.total) &&
    isSummary(fields.usual)
  );
}

function isHead(fields: { [key: string]: unknown }): boolean {
  const period = asFields(fields.reference_period);
  return (
    isInt(fields.from) &&
    isInt(fields.to) &&
    (fields.running_year === null || isInt(fields.running_year)) &&
    period !== null &&
    isInt(period.start_year) &&
    isInt(period.end_year)
  );
}

const isMetric = (value: unknown): boolean => READING_FIELDS.includes(value as ReadingField);

export function isMonthTable(value: unknown): value is MonthTable {
  const fields = asFields(value);
  return (
    fields !== null &&
    fields.view === 'months' &&
    isHead(fields) &&
    isMetric(fields.metric) &&
    TABLE_STATISTICS.includes(fields.statistic as TableStatistic) &&
    isListOf(fields.rows, (row) => isRow(row) && isInt(asFields(row)?.month)) &&
    isRow(fields.year_row)
  );
}

export function isDayTable(value: unknown): value is DayTable {
  const fields = asFields(value);
  return (
    fields !== null &&
    fields.view === 'days' &&
    isHead(fields) &&
    isMetric(fields.metric) &&
    isListOf(
      fields.rows,
      (row) => isRow(row) && isInt(asFields(row)?.month) && isInt(asFields(row)?.slot),
    )
  );
}

function isYearListField(value: unknown): boolean {
  const fields = asFields(value);
  return (
    fields !== null &&
    isInt(fields.n) &&
    isNumberOrNull(fields.mean_tenths) &&
    isNumberOrNull(fields.median_tenths) &&
    isNumberOrNull(fields.min_tenths) &&
    isNumberOrNull(fields.max_tenths) &&
    typeof fields.reliable === 'boolean'
  );
}

function isYearListRow(value: unknown): boolean {
  const fields = asFields(value);
  return (
    fields !== null &&
    isInt(fields.year) &&
    isInt(fields.readings) &&
    isInt(fields.frost) &&
    isInt(fields.hot) &&
    READING_FIELDS.every((field) => isYearListField(fields[field]))
  );
}

export function isYearTable(value: unknown): value is YearTable {
  const fields = asFields(value);
  return (
    fields !== null &&
    fields.view === 'years' &&
    isHead(fields) &&
    isListOf(fields.rows, isYearListRow)
  );
}

function query(request: TableRequest): string {
  return `metric=${request.metric}&statistic=${request.statistic}&from=${request.from}&to=${request.to}`;
}

async function load<T>(
  client: ApiClient,
  view: TableView,
  request: TableRequest,
  check: (value: unknown) => value is T,
): Promise<T> {
  const data = await client.request('GET', `/tables/${view}?${query(request)}`);
  if (!check(data)) {
    throw new ApiError(200, 'unexpected_response');
  }
  return data;
}

/** GET /tables/months: T1. */
export function fetchMonthTable(client: ApiClient, request: TableRequest): Promise<MonthTable> {
  return load(client, 'months', request, isMonthTable);
}

/** GET /tables/days: T2. */
export function fetchDayTable(client: ApiClient, request: TableRequest): Promise<DayTable> {
  return load(client, 'days', request, isDayTable);
}

/** GET /tables/years: T3. */
export function fetchYearTable(client: ApiClient, request: TableRequest): Promise<YearTable> {
  return load(client, 'years', request, isYearTable);
}
