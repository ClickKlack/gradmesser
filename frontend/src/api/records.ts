import { ApiError, type ApiClient } from './client';
import { asFields, isDate, isInt, isListOf } from './guards';
import { READING_FIELDS } from './history';
import type { PerField } from './statistics';

/** Ein Platz in einer Rangliste; gleiche Werte teilen sich den Rang (SPEC 7.2). */
export interface RankedValue {
  rank: number;
  reading_date: string;
  value_tenths: number;
}

export interface RangeRecord extends RankedValue {
  min_tenths: number;
  max_tenths: number;
}

export interface JumpRecord extends RankedValue {
  from_date: string;
  from_tenths: number;
  to_tenths: number;
}

export interface FieldRecords {
  n: number;
  warm: RankedValue[];
  cold: RankedValue[];
}

/** A10: Rekorde, gesamt oder für einen Monat aller Jahre. */
export interface Records {
  month: number | null;
  fields: PerField<FieldRecords>;
  range: { n: number; largest: RangeRecord[] };
  jumps: { n: number; rises: JumpRecord[]; drops: JumpRecord[] };
}

export type FrostKind = 'frost' | 'ice' | 'warm' | 'hot';
export const FROST_KINDS: FrostKind[] = ['frost', 'ice', 'warm', 'hot'];

export interface FrostYear {
  year: number;
  readings: number;
  frost: number;
  ice: number;
  warm: number;
  hot: number;
  reliable: boolean;
  running: boolean;
}

/** Winter vom 1. Juli bis 30. Juni, benannt nach dem Startjahr. */
export interface Winter {
  start_year: number;
  readings: number;
  frost: number;
  first_frost: string | null;
  last_frost: string | null;
  running: boolean;
}

export interface Run {
  rank: number;
  start: string;
  end: string;
  length: number;
}

/** A11: Frost und Hitze. */
export interface FrostAndHeat {
  years: FrostYear[];
  winters: Winter[];
  runs: { [kind in FrostKind]: Run[] };
}

function isRanked(value: unknown): boolean {
  const fields = asFields(value);
  return (
    fields !== null &&
    isInt(fields.rank) &&
    isDate(fields.reading_date) &&
    isInt(fields.value_tenths)
  );
}

function isRange(value: unknown): boolean {
  const fields = asFields(value);
  return fields !== null && isRanked(value) && isInt(fields.min_tenths) && isInt(fields.max_tenths);
}

function isJump(value: unknown): boolean {
  const fields = asFields(value);
  return (
    fields !== null &&
    isRanked(value) &&
    isDate(fields.from_date) &&
    isInt(fields.from_tenths) &&
    isInt(fields.to_tenths)
  );
}

function isFieldRecords(value: unknown): boolean {
  const fields = asFields(value);
  return (
    fields !== null &&
    isInt(fields.n) &&
    isListOf(fields.warm, isRanked) &&
    isListOf(fields.cold, isRanked)
  );
}

export function isRecords(value: unknown): value is Records {
  const fields = asFields(value);
  const perField = asFields(fields?.fields);
  const range = asFields(fields?.range);
  const jumps = asFields(fields?.jumps);
  return (
    fields !== null &&
    (fields.month === null || isInt(fields.month)) &&
    perField !== null &&
    READING_FIELDS.every((field) => isFieldRecords(perField[field])) &&
    range !== null &&
    isInt(range.n) &&
    isListOf(range.largest, isRange) &&
    jumps !== null &&
    isInt(jumps.n) &&
    isListOf(jumps.rises, isJump) &&
    isListOf(jumps.drops, isJump)
  );
}

function isFrostYear(value: unknown): boolean {
  const fields = asFields(value);
  return (
    fields !== null &&
    isInt(fields.year) &&
    isInt(fields.readings) &&
    FROST_KINDS.every((kind) => isInt(fields[kind])) &&
    typeof fields.reliable === 'boolean' &&
    typeof fields.running === 'boolean'
  );
}

function isWinter(value: unknown): boolean {
  const fields = asFields(value);
  const dateOrNull = (date: unknown): boolean => date === null || isDate(date);
  return (
    fields !== null &&
    isInt(fields.start_year) &&
    isInt(fields.readings) &&
    isInt(fields.frost) &&
    dateOrNull(fields.first_frost) &&
    dateOrNull(fields.last_frost) &&
    typeof fields.running === 'boolean'
  );
}

function isRun(value: unknown): boolean {
  const fields = asFields(value);
  return (
    fields !== null &&
    isInt(fields.rank) &&
    isDate(fields.start) &&
    isDate(fields.end) &&
    isInt(fields.length)
  );
}

export function isFrostAndHeat(value: unknown): value is FrostAndHeat {
  const fields = asFields(value);
  const runs = asFields(fields?.runs);
  return (
    fields !== null &&
    isListOf(fields.years, isFrostYear) &&
    isListOf(fields.winters, isWinter) &&
    runs !== null &&
    FROST_KINDS.every((kind) => isListOf(runs[kind], isRun))
  );
}

/** GET /statistics/records: A10, ohne Monat über alle Monate. */
export async function fetchRecords(client: ApiClient, month: number | null): Promise<Records> {
  const query = month === null ? '' : `?month=${month}`;
  const data = await client.request('GET', `/statistics/records${query}`);
  if (!isRecords(data)) {
    throw new ApiError(200, 'unexpected_response');
  }
  return data;
}

/** GET /statistics/frost: A11. */
export async function fetchFrostAndHeat(client: ApiClient): Promise<FrostAndHeat> {
  const data = await client.request('GET', '/statistics/frost');
  if (!isFrostAndHeat(data)) {
    throw new ApiError(200, 'unexpected_response');
  }
  return data;
}
