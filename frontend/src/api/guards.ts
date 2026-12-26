/**
 * Prüfungen für Antworten der Schnittstelle. Was nicht passt, wird verworfen,
 * statt halbe Daten anzuzeigen.
 */

export type Fields = { [key: string]: unknown };

export function asFields(value: unknown): Fields | null {
  return typeof value === 'object' && value !== null && !Array.isArray(value)
    ? (value as Fields)
    : null;
}

export const isInt = (value: unknown): boolean => Number.isInteger(value);
export const isTenths = (value: unknown): boolean => value === null || isInt(value);
export const isNumberOrNull = (value: unknown): boolean =>
  value === null || typeof value === 'number';
export const isDate = (value: unknown): boolean =>
  typeof value === 'string' && /^\d{4}-\d{2}-\d{2}$/.test(value);

export function isListOf(value: unknown, check: (item: unknown) => boolean): boolean {
  return Array.isArray(value) && value.every(check);
}
