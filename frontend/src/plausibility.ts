import type { SlotRange } from './api/ranges';
import { formatDayMonth } from './format';
import { t } from './i18n';
import type { TextKey } from './locales/de';
import { formatDegrees } from './keypad-value';

/** Werte einer Ablesung in Zehntelgrad, null = Wert fehlt. */
export interface Values {
  current: number | null;
  min: number | null;
  max: number | null;
}

/** Hinweis auf einen möglichen Tippfehler, wie ihn auch das Backend liefert (SPEC 5.3). */
export interface Warning {
  code: string;
  field: string | null;
  limit_tenths: number | null;
}

/**
 * Prüfungen, die ohne frühere Werte auskommen und deshalb auch ohne Netz
 * laufen. Die Spanne früherer Jahre prüft das Backend.
 */
export function localWarnings(values: Values): Warning[] {
  const { current, min, max } = values;
  const warnings: Warning[] = [];
  const add = (code: string) => warnings.push({ code, field: null, limit_tenths: null });
  if (current !== null && max !== null && current > max) {
    add('current_above_max');
  }
  if (current !== null && min !== null && current < min) {
    add('current_below_min');
  }
  if (min !== null && max !== null && min > max) {
    add('min_above_max');
  }
  return warnings;
}

/** Mehr als 5 °C außerhalb der bisherigen Spanne fällt auf, wie im Backend. */
const RANGE_MARGIN_TENTHS = 50;
const FIELDS = ['current', 'min', 'max'] as const;

/**
 * Prüfung gegen die bisherige Spanne des Stichtags. Die Spannen kommen aus dem
 * Zwischenspeicher, damit die Regel auch ohne Netz greift (SPEC 5.6).
 */
export function rangeWarnings(values: Values, range: SlotRange | undefined): Warning[] {
  if (range === undefined) {
    return [];
  }
  const warnings: Warning[] = [];
  for (const field of FIELDS) {
    const value = values[field];
    const limits = range[field];
    if (value === null || limits === null) {
      continue;
    }
    const [low, high] = limits;
    if (value > high + RANGE_MARGIN_TENTHS) {
      warnings.push({ code: 'above_known_range', field, limit_tenths: high });
    } else if (value < low - RANGE_MARGIN_TENTHS) {
      warnings.push({ code: 'below_known_range', field, limit_tenths: low });
    }
  }
  return warnings;
}

export function isWarning(value: unknown): value is Warning {
  if (typeof value !== 'object' || value === null) {
    return false;
  }
  const record = value as Record<string, unknown>;
  return (
    typeof record.code === 'string' &&
    (record.field === null || typeof record.field === 'string') &&
    (record.limit_tenths === null || Number.isInteger(record.limit_tenths))
  );
}

const FIELD_LABELS: Record<(typeof FIELDS)[number], TextKey> = {
  current: 'readingCurrent',
  min: 'readingMin',
  max: 'readingMax',
};

function isField(field: string | null): field is (typeof FIELDS)[number] {
  return (FIELDS as readonly (string | null)[]).includes(field);
}

/**
 * Rückfrage zur Spanne früherer Jahre. Fallen mehrere Messwerte auf, sähen
 * gleiche Sätze doppelt aus; deshalb nennt jede ihren Messwert und die bisherige Grenze.
 */
function rangeText(warning: Warning, values: Values, readingDate: string, above: boolean): string {
  const date = formatDayMonth(readingDate);
  const field = warning.field;
  const value = isField(field) ? values[field] : null;
  if (!isField(field) || value === null || warning.limit_tenths === null) {
    return t(above ? 'warningAboveKnownRange' : 'warningBelowKnownRange', { date });
  }
  return t(above ? 'warningAboveKnownRangeField' : 'warningBelowKnownRangeField', {
    field: t(FIELD_LABELS[field]),
    value: formatDegrees(value),
    date,
    limit: formatDegrees(warning.limit_tenths),
  });
}

/** Deutscher Text zur Rückfrage. Unbekannte Codes fragen allgemein nach. */
export function warningText(warning: Warning, values: Values, readingDate: string): string {
  const { current, min, max } = values;
  switch (warning.code) {
    case 'current_above_max':
      return t('warningCurrentAboveMax', {
        current: formatDegrees(current ?? 0),
        max: formatDegrees(max ?? 0),
      });
    case 'current_below_min':
      return t('warningCurrentBelowMin', {
        current: formatDegrees(current ?? 0),
        min: formatDegrees(min ?? 0),
      });
    case 'min_above_max':
      return t('warningMinAboveMax');
    case 'above_known_range':
      return rangeText(warning, values, readingDate, true);
    case 'below_known_range':
      return rangeText(warning, values, readingDate, false);
    default:
      return t('warningUnknown');
  }
}
