import { describe, expect, it } from 'vitest';
import { fileStem, parseCell, readTables } from '../src/export/table-export';

function root(html: string): HTMLElement {
  const element = document.createElement('div');
  element.innerHTML = html;
  return element;
}

describe('parseCell', () => {
  it('liest deutsche Zahlen mit Einheit als Zahl', () => {
    expect(parseCell('12,3')).toEqual({ scaled: 123, decimals: 1 });
    expect(parseCell('\u22122,5 °C')).toEqual({ scaled: -25, decimals: 1 });
    expect(parseCell('-0,5')).toEqual({ scaled: -5, decimals: 1 });
    expect(parseCell('+1,25')).toEqual({ scaled: 125, decimals: 2 });
    expect(parseCell(' 6 ')).toEqual({ scaled: 6, decimals: 0 });
    expect(parseCell('83 %')).toEqual({ scaled: 83, decimals: 0 });
    expect(parseCell('1.234')).toEqual({ scaled: 1234, decimals: 0 });
    expect(parseCell('2026')).toEqual({ scaled: 2026, decimals: 0 });
  });

  it('macht aus −0,0 eine einfache Null', () => {
    expect(parseCell('\u22120,0')).toEqual({ scaled: 0, decimals: 1 });
  });

  it('lässt Leeres und Gedankenstriche leer', () => {
    expect(parseCell('')).toBeNull();
    expect(parseCell('  ')).toBeNull();
    expect(parseCell('–')).toBeNull();
    expect(parseCell('—')).toBeNull();
  });

  it('lässt alles andere als Text', () => {
    expect(parseCell('05.01.')).toBe('05.01.');
    expect(parseCell('2026*')).toBe('2026*');
    expect(parseCell('Januar')).toBe('Januar');
    expect(parseCell('1,234')).toBe('1,234');
    expect(parseCell('12,3 \u00b0F')).toBe('12,3 °F');
    expect(parseCell('  Juli\n 2010 ')).toBe('Juli 2010');
  });
});

describe('readTables', () => {
  it('liest Kopf, Körper und Namen aus der Überschrift der Karte', () => {
    const tables = readTables(
      root(`
        <section class="card"><h2>Monatswerte</h2>
          <table>
            <thead><tr><th>Monat</th><th>Mittel</th></tr></thead>
            <tbody>
              <tr><th><a href="/x">Januar<span class="visually-hidden">öffnen</span></a></th><td>1,2</td></tr>
              <tr><td>Februar</td><td>–</td></tr>
            </tbody>
          </table>
        </section>`),
      'Tabelle',
    );

    expect(tables).toEqual([
      {
        name: 'Monatswerte',
        header_rows: 1,
        rows: [
          ['Monat', 'Mittel'],
          ['Januar', { scaled: 12, decimals: 1 }],
          ['Februar', null],
        ],
      },
    ]);
  });

  it('lässt versteckte Hinweise in Datenzellen weg, behält versteckte Spaltennamen', () => {
    const [table] = readTables(
      root(`<table>
        <thead><tr><th><span class="visually-hidden">Messgröße</span></th><th>2026</th></tr></thead>
        <tbody><tr><th>NT</th><td>3,0<span class="visually-hidden"> öffnen</span></td></tr></tbody>
      </table>`),
      'Tabelle',
    );

    expect(table?.rows).toEqual([
      ['Messgröße', { scaled: 2026, decimals: 0 }],
      ['NT', { scaled: 30, decimals: 1 }],
    ]);
  });

  it('löst Zellverbünde auf und lässt verbundene Zellen leer', () => {
    const [table] = readTables(
      root(`
        <table>
          <thead>
            <tr><th rowspan="2">Jahr</th><th colspan="2">Abgelesen</th><th rowspan="2">Werte</th></tr>
            <tr><th>Mittel</th><th>Min</th></tr>
          </thead>
          <tbody><tr><td>2026</td><td>9,9</td><td>1,0</td><td>72</td></tr></tbody>
        </table>`),
      'Tabelle',
    );

    expect(table?.header_rows).toBe(2);
    expect(table?.rows).toEqual([
      ['Jahr', 'Abgelesen', null, 'Werte'],
      [null, 'Mittel', 'Min', null],
      [
        { scaled: 2026, decimals: 0 },
        { scaled: 99, decimals: 1 },
        { scaled: 10, decimals: 1 },
        { scaled: 72, decimals: 0 },
      ],
    ]);
  });

  it('lässt Spalten nur zum Antippen weg', () => {
    const [table] = readTables(
      root(`<table>
        <thead><tr><th>Jahr</th><th data-export="skip"><span class="visually-hidden">öffnen</span></th></tr></thead>
        <tbody><tr><th><a href="/year/2026">2026</a></th><td class="row-chevron" aria-hidden="true">›</td></tr></tbody>
      </table>`),
      'Tabelle',
    );

    expect(table?.rows).toEqual([['Jahr'], [{ scaled: 2026, decimals: 0 }]]);
  });

  it('nimmt eine Beschriftung, sonst einen nummerierten Ersatznamen', () => {
    const tables = readTables(
      root(`
        <table><caption> Rekorde </caption><tr><td>a</td></tr></table>
        <div><table><tr><td>b</td></tr></table></div>
        <div class="card"><h3> </h3><table><tr><td>c</td></tr></table></div>`),
      'Tabelle',
    );

    expect(tables.map((table) => [table.name, table.header_rows])).toEqual([
      ['Rekorde', 0],
      ['Tabelle 2', 0],
      ['Tabelle 3', 0],
    ]);
  });

  it('liefert ohne Tabellen eine leere Liste', () => {
    expect(readTables(root('<p>nichts</p>'), 'Tabelle')).toEqual([]);
  });
});

describe('fileStem', () => {
  it('macht aus dem Titel einen sicheren Dateinamen', () => {
    expect(fileStem('Frost und Hitze')).toBe('Frost_und_Hitze');
    expect(fileStem('Größte Spanne: Ölwechsel ÄÖÜ')).toBe('Groesste_Spanne_Oelwechsel_AeOeUe');
    expect(fileStem('  Jahr 2026 – A/B  ')).toBe('Jahr_2026_A_B');
    expect(fileStem('???')).toBe('Gradmesser');
    expect(fileStem('x'.repeat(100))).toHaveLength(80);
  });
});
