import { formatDayMonth } from './format';
import { t } from './i18n';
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
      return t('warningAboveKnownRange', { date: formatDayMonth(readingDate) });
    case 'below_known_range':
      return t('warningBelowKnownRange', { date: formatDayMonth(readingDate) });
    default:
      return t('warningUnknown');
  }
}
