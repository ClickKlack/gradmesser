import { ApiError, type ApiClient } from './client';

/** Tiefster und höchster bisheriger Wert in Zehntelgrad, null = noch kein Wert. */
export type Limits = [number, number] | null;

/** Bisherige Spannen eines Stichtags über alle Jahre (SPEC 5.3). */
export interface SlotRange {
  month: number;
  slot: number;
  current: Limits;
  min: Limits;
  max: Limits;
}

export type RangeTable = SlotRange[];

function isLimits(value: unknown): value is Limits {
  return (
    value === null ||
    (Array.isArray(value) && value.length === 2 && value.every((limit) => Number.isInteger(limit)))
  );
}

function isSlotRange(value: unknown): value is SlotRange {
  if (typeof value !== 'object' || value === null) {
    return false;
  }
  const range = value as Record<string, unknown>;
  return (
    Number.isInteger(range.month) &&
    Number.isInteger(range.slot) &&
    isLimits(range.current) &&
    isLimits(range.min) &&
    isLimits(range.max)
  );
}

export function isRangeTable(value: unknown): value is RangeTable {
  return Array.isArray(value) && value.every(isSlotRange);
}

/** GET /readings/ranges */
export async function fetchRanges(client: ApiClient): Promise<RangeTable> {
  const data = await client.request('GET', '/readings/ranges');
  const ranges =
    typeof data === 'object' && data !== null ? (data as Record<string, unknown>).ranges : null;
  if (!isRangeTable(ranges)) {
    throw new ApiError(200, 'unexpected_response');
  }
  return ranges;
}
