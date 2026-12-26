import { ref } from 'vue';
import type { TableCell, TableSummary } from './api/tables';

/** Eine Zeile wie in Excel: Beschriftung, ein Wert je Jahr, dann „Gesamt“ und „Üblich“. */
export interface GridRow {
  key: string;
  label: string;
  cells: TableCell[];
  total: TableSummary;
  usual: TableSummary;
  /** Trennlinie darüber, etwa zum neuen Monat oder vor der Zeile „Jahr“. */
  separator: boolean;
}

/** Zeile und Spalte einer Zelle; Spalten nach den Jahren sind „Gesamt“ und „Üblich“. */
export interface CellPosition {
  row: number;
  col: number;
}

/** Markierte Zelle je Tabelle; bleibt über das Öffnen eines Monats oder Stichtags erhalten. */
export const rememberedCell = ref<{ view: string; position: CellPosition } | null>(null);

export function forgetRememberedCell(): void {
  rememberedCell.value = null;
}
