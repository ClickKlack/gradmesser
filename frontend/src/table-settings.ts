import { READING_FIELDS, type ReadingField } from './api/history';
import { TABLE_STATISTICS, type TableStatistic, type TableView } from './api/tables';

export type YearSpan = 'all' | 'older' | 'newer';

/** Umschalter der Zahlentabellen; sie bleiben je Gerät gespeichert (SPEC 7.6). */
export interface TableSettings {
  view: TableView;
  metric: ReadingField;
  statistic: TableStatistic;
  span: YearSpan;
  colors: boolean;
}

const KEY = 'gradmesser.tables';
const VIEWS: TableView[] = ['months', 'days', 'years'];
const SPANS: YearSpan[] = ['all', 'older', 'newer'];

export const DEFAULT_TABLE_SETTINGS: TableSettings = {
  view: 'months',
  metric: 'current',
  statistic: 'mean',
  span: 'all',
  colors: false,
};

/** Liest die gespeicherten Umschalter; Unbekanntes fällt auf den Standard zurück. */
export function loadTableSettings(storage: Storage = localStorage): TableSettings {
  let stored: Record<string, unknown> = {};
  try {
    const parsed: unknown = JSON.parse(storage.getItem(KEY) ?? '{}');
    if (typeof parsed === 'object' && parsed !== null && !Array.isArray(parsed)) {
      stored = parsed as Record<string, unknown>;
    }
  } catch {
    // Kaputte Angabe: Standard verwenden.
  }
  const pick = <T>(value: unknown, allowed: readonly T[], fallback: T): T =>
    allowed.includes(value as T) ? (value as T) : fallback;
  return {
    view: pick(stored.view, VIEWS, DEFAULT_TABLE_SETTINGS.view),
    metric: pick(stored.metric, READING_FIELDS, DEFAULT_TABLE_SETTINGS.metric),
    statistic: pick(stored.statistic, TABLE_STATISTICS, DEFAULT_TABLE_SETTINGS.statistic),
    span: pick(stored.span, SPANS, DEFAULT_TABLE_SETTINGS.span),
    colors: typeof stored.colors === 'boolean' ? stored.colors : DEFAULT_TABLE_SETTINGS.colors,
  };
}

export function saveTableSettings(settings: TableSettings, storage: Storage = localStorage): void {
  storage.setItem(KEY, JSON.stringify(settings));
}

/**
 * Jahre einer Auswahl: alle, ältere oder neuere Hälfte. Bei ungerader Anzahl
 * bekommt die neuere Hälfte das Jahr mehr.
 */
export function yearsOf(span: YearSpan, first: number, last: number): { from: number; to: number } {
  const middle = first + Math.floor((last - first + 1) / 2);
  if (span === 'older') {
    return { from: first, to: middle - 1 };
  }
  if (span === 'newer') {
    return { from: middle, to: last };
  }
  return { from: first, to: last };
}

/** Tabulatorgetrennt mit Dezimalkomma, damit Excel Zahlen in die richtigen Zellen setzt. */
export function toClipboardText(rows: (string | number | null)[][]): string {
  return rows
    .map((row) =>
      row
        .map((cell) => {
          if (cell === null) {
            return '';
          }
          return typeof cell === 'number' ? String(cell).replace('.', ',') : cell;
        })
        .join('\t'),
    )
    .join('\r\n');
}
