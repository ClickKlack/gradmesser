import type { ReadingField } from '../api/history';

/** Farben aus SPEC 6.2; die Diagrammbibliothek kann keine CSS-Variablen lesen. */
export const FIELD_COLORS: { [field in ReadingField]: string } = {
  current: '#0b4a6f',
  min: '#184f94',
  max: '#8a3600',
};
export const TEXT = '#10222e';
export const LINE = '#d5e0e6';
export const COMPARISON = '#6b7f8b';
export const BAND = '#cfe0ea';
export const SURFACE = '#ffffff';

/** Linien nach SPEC 6.2: Hauptlinie 4 px, Vergleich gepunktet 3 px, Wetterstation gestrichelt 3 px. */
export const MAIN_LINE = { width: 4 };
export const COMPARISON_LINE = { color: COMPARISON, type: 'dotted', width: 3 };
export const STATION_LINE = { color: COMPARISON, type: 'dashed', width: 3 };

/**
 * Reihe der Wetterstation. Kleine Punkte zeigen auch einzelne Werte zwischen
 * Lücken, die eine Linie allein nicht sichtbar machte.
 */
function stationSeries(name: string, data: unknown[]) {
  return {
    name,
    type: 'line',
    data,
    connectNulls: false,
    color: COMPARISON,
    lineStyle: STATION_LINE,
    symbol: 'circle',
    symbolSize: 6,
  };
}

export const TEXT_STYLE = {
  fontFamily: "'Source Sans 3', Verdana, sans-serif",
  color: TEXT,
  fontSize: 16,
};

/** Gradzahl mit Komma und echtem Minus für Achsen: „−5“, „2,5“. */
export function axisDegrees(value: number): string {
  return String(value).replace('-', '\u2212').replace('.', ',');
}

/** Zehntel als Gradzahl für das Diagramm, Lücken bleiben Lücken (SPEC 7.4). */
export function toDegrees(tenths: number | null | undefined): number | null {
  return tenths === null || tenths === undefined ? null : tenths / 10;
}

/** Achse in °C mit hervorgehobener Nulllinie (SPEC 7.4). */
export function degreesAxis() {
  return {
    type: 'value',
    scale: true,
    name: '°C',
    nameTextStyle: { color: TEXT, fontSize: 16, align: 'right' },
    axisLabel: { color: TEXT, fontSize: 16, formatter: axisDegrees },
    splitLine: { lineStyle: { color: LINE } },
  };
}

/** Markierung der Nulllinie; gehört in markLine.data einer Reihe. */
export const ZERO_LINE = {
  yAxis: 0,
  lineStyle: { color: TEXT, type: 'solid', width: 1 },
  label: { show: false },
};

/**
 * Hinweis „wo“ statt schwebendem Kasten: Der Punkt erscheint in einer festen
 * Zeile unter dem Diagramm (SPEC 7.4), die Achse zeigt nur die Markierung.
 */
export const AXIS_TOOLTIP = { trigger: 'axis', showContent: false };

export function legend(names: string[]) {
  return {
    data: names,
    top: 0,
    left: 0,
    textStyle: { color: TEXT, fontSize: 16 },
    itemWidth: 28,
  };
}

/** Höhe einer Legendenzeile; auf schmalen Bildschirmen bricht die Legende um. */
export const LEGEND_ROW = 32;

/**
 * Hängt die Reihe der Wetterstation an und nennt sie in der Legende. Weil die
 * Legende damit auf dem Handy in eine weitere Zeile umbricht, rückt das Diagramm
 * um eine Legendenzeile nach unten. Der Typ der Optionen bleibt der ohne Station,
 * damit die eigenen Reihen genau typisiert bleiben.
 */
export function withStation<
  T extends { series: unknown[]; legend: { data: string[] }; grid: { top: number } },
>(option: T, name: string, data: unknown[]): T {
  return {
    ...option,
    grid: { ...option.grid, top: option.grid.top + LEGEND_ROW },
    legend: { ...option.legend, data: [...option.legend.data, name] },
    series: [...option.series, stationSeries(name, data)],
  } as T;
}
