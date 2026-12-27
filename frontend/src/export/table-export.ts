/**
 * Liest die angezeigten Tabellen einer Ansicht für „Als Excel“ (SPEC 8: nur die
 * aktuelle Ansicht). So landet genau das in der Datei, was auf dem Schirm steht.
 */

/** Zahl als ganze Zahl und Nachkommastellen, wie die Schnittstelle sie erwartet. */
export interface NumberCell {
  scaled: number;
  decimals: number;
}

export type ExportCell = string | NumberCell | null;

export interface ExportTable {
  name: string;
  header_rows: number;
  rows: ExportCell[][];
}

const MAX_DECIMALS = 2;
/** Gedankenstrich für fehlende Werte. */
const EMPTY = new Set(['', '–', '—']);
const NUMBER = /^([+\u2212-])?(\d{1,3}(?:\.\d{3})+|\d+)(?:,(\d+))?(?: ?(?:°C|%))?$/;

/** „−2,5 °C“ wird zur Zahl −2,5; alles, was keine reine Zahl ist, bleibt Text. */
export function parseCell(raw: string): ExportCell {
  const text = raw.replace(/\s+/g, ' ').trim();
  if (EMPTY.has(text)) {
    return null;
  }
  const match = NUMBER.exec(text);
  if (match === null) {
    return text;
  }
  const fraction = match[3] ?? '';
  if (fraction.length > MAX_DECIMALS) {
    return text;
  }
  const digits = Number((match[2] ?? '').replaceAll('.', '') + fraction);
  const negative = match[1] === '-' || match[1] === '\u2212';
  return { scaled: negative && digits !== 0 ? -digits : digits, decimals: fraction.length };
}

/**
 * Text einer Zelle ohne Hinweise für Vorleseprogramme wie „öffnen“ an Links.
 * Eine nur versteckte Spaltenüberschrift bleibt, denn sie benennt die Spalte.
 */
function cellText(cell: HTMLTableCellElement): string {
  const copy = cell.cloneNode(true) as HTMLTableCellElement;
  const hints = cell.tagName === 'TD' ? '.visually-hidden' : 'a .visually-hidden';
  copy.querySelectorAll(hints).forEach((hint) => hint.remove());
  return copy.textContent ?? '';
}

/** Spalten nur zum Antippen, etwa der Pfeil „öffnen“, gehören nicht in die Datei. */
function exported(cell: HTMLTableCellElement): boolean {
  return cell.dataset.export !== 'skip' && !cell.classList.contains('row-chevron');
}

/** Zeilen mit aufgelösten Zellverbünden: Verbundene Zellen bleiben in der Datei leer. */
function tableRows(table: HTMLTableElement): ExportCell[][] {
  const rows: ExportCell[][] = [];
  // Je Spalte: wie viele folgende Zeilen ein Verbund von oben noch belegt.
  const pending: number[] = [];
  for (const row of Array.from(table.rows)) {
    const cells: ExportCell[] = [];
    const skipCovered = () => {
      while ((pending[cells.length] ?? 0) > 0) {
        pending[cells.length] = (pending[cells.length] ?? 1) - 1;
        cells.push(null);
      }
    };
    for (const cell of Array.from(row.cells).filter(exported)) {
      skipCovered();
      for (let index = 0; index < cell.colSpan; index++) {
        if (cell.rowSpan > 1) {
          pending[cells.length] = cell.rowSpan - 1;
        }
        cells.push(index === 0 ? parseCell(cellText(cell)) : null);
      }
    }
    skipCovered();
    rows.push(cells);
  }
  return rows;
}

/** Name der Tabelle: ihre Beschriftung oder die Überschrift ihrer Karte. */
function tableName(table: HTMLTableElement, index: number, fallback: string): string {
  const caption = table.caption?.textContent?.trim();
  if (caption) {
    return caption;
  }
  const heading = table.closest('section, article, .card')?.querySelector('h2, h3');
  const text = heading?.textContent?.replace(/\s+/g, ' ').trim();
  return text ? text : `${fallback} ${index + 1}`;
}

export function readTables(root: ParentNode, fallbackName: string): ExportTable[] {
  return Array.from(root.querySelectorAll('table')).map((table, index) => ({
    name: tableName(table, index, fallbackName),
    header_rows: table.tHead?.rows.length ?? 0,
    rows: tableRows(table),
  }));
}

const UMLAUTS: Record<string, string> = {
  ä: 'ae',
  ö: 'oe',
  ü: 'ue',
  Ä: 'Ae',
  Ö: 'Oe',
  Ü: 'Ue',
  ß: 'ss',
};

/** Dateiname ohne Endung aus einem Titel: „Frost und Hitze“ wird „Frost_und_Hitze“. */
export function fileStem(title: string): string {
  const stem = title
    .replace(/[äöüÄÖÜß]/g, (letter) => UMLAUTS[letter] ?? '')
    .replace(/[^A-Za-z0-9]+/g, '_')
    .slice(0, 80)
    .replace(/^_+|_+$/g, '');
  return stem === '' ? 'Gradmesser' : stem;
}
