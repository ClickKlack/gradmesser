import { ApiError, type ApiClient } from './client';
import { asFields, isInt, isListOf, isNumberOrNull, isTenths } from './guards';
import { READING_FIELDS } from './history';
import type { PerField } from './statistics';

export interface HistogramBin {
  /** Untere Grenze der Klasse in Zehntel, die Klasse reicht bis unter from + bin_tenths */
  from_tenths: number;
  count: number;
}

export interface DistributionMonth {
  month: number;
  n: number;
  min_tenths: number | null;
  p25_tenths: number | null;
  median_tenths: number | null;
  p75_tenths: number | null;
  max_tenths: number | null;
  histogram: HistogramBin[];
}

/** Antwort von GET /statistics/distribution (A13). */
export interface Distribution extends PerField<{ months: DistributionMonth[] }> {
  bin_tenths: number;
}

function isBin(value: unknown): boolean {
  const fields = asFields(value);
  return fields !== null && isInt(fields.from_tenths) && isInt(fields.count);
}

function isMonth(value: unknown): boolean {
  const fields = asFields(value);
  return (
    fields !== null &&
    isInt(fields.month) &&
    isInt(fields.n) &&
    isTenths(fields.min_tenths) &&
    isNumberOrNull(fields.p25_tenths) &&
    isNumberOrNull(fields.median_tenths) &&
    isNumberOrNull(fields.p75_tenths) &&
    isTenths(fields.max_tenths) &&
    isListOf(fields.histogram, isBin)
  );
}

export function isDistribution(value: unknown): value is Distribution {
  const fields = asFields(value);
  return (
    fields !== null &&
    isInt(fields.bin_tenths) &&
    READING_FIELDS.every((field) => isListOf(asFields(fields[field])?.months, isMonth))
  );
}

/** GET /statistics/distribution: A13, Boxplot und Histogramm je Monat. */
export async function fetchDistribution(client: ApiClient): Promise<Distribution> {
  const data = await client.request('GET', '/statistics/distribution');
  if (!isDistribution(data)) {
    throw new ApiError(200, 'unexpected_response');
  }
  return data;
}
