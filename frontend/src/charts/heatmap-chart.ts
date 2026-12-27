import { COMPARISON, FIELD_COLORS, LINE, SURFACE, TEXT, TEXT_STYLE, axisDegrees } from './common';

export type HeatmapMode = 'value' | 'anomaly';

/**
 * Von Blau (kälter) über ein neutrales Grau zu Rostbraun (wärmer), wie „Alle
 * Monate seit 1979“ (SPEC 6.4). Die Pole sind die Farben für NT und HT (SPEC 6.2).
 */
export const DIVERGING = [FIELD_COLORS.min, '#eceff1', FIELD_COLORS.max];

/** Grenzen der Farbskala in °C; Werte darüber hinaus tragen die Farbe des Pols. */
export const LIMITS: { [mode in HeatmapMode]: number } = { value: 25, anomaly: 6 };

/** Höhe einer Jahreszeile in Pixeln, Platz oben für die Farbskala und unten für die Monate. */
export const ROW_HEIGHT = 20;
const TOP = 72;
const BOTTOM = 36;

export interface HeatmapRow {
  year: number;
  /** Stichtage bis heute; leere Zellen danach sind keine Lücke. */
  due: number;
  /** 72 Werte in Zehntel */
  cells: (number | null)[];
}

export interface HeatmapChartInput {
  rows: HeatmapRow[];
  mode: HeatmapMode;
  /** Kurze Monatsnamen, Index 0 = Januar */
  monthLabels: string[];
  coldLabel: string;
  warmLabel: string;
}

export function heatmapHeight(years: number): number {
  return years * ROW_HEIGHT + TOP + BOTTOM;
}

/** Zellen als [Stichtag, Zeile, °C]; Lücken getrennt, damit sie schraffiert erscheinen. */
function cells(rows: HeatmapRow[]) {
  const values: [number, number, number][] = [];
  const gaps: [number, number, number][] = [];
  rows.forEach((row, y) =>
    row.cells.forEach((tenths, x) => {
      if (tenths !== null) {
        values.push([x, y, tenths / 10]);
      } else if (x < row.due) {
        gaps.push([x, y, 0]);
      }
    }),
  );
  return { values, gaps };
}

/** Farbskala der Werte, als Legende über dem Diagramm. */
function colorScale(input: HeatmapChartInput) {
  const limit = LIMITS[input.mode];
  return {
    type: 'continuous',
    seriesIndex: 0,
    min: -limit,
    max: limit,
    calculable: false,
    orient: 'horizontal',
    top: 0,
    left: 'center',
    itemWidth: 16,
    itemHeight: 240,
    text: [input.warmLabel, input.coldLabel],
    textStyle: { color: TEXT, fontSize: 16 },
    formatter: axisDegrees,
    inRange: { color: DIVERGING },
  };
}

/** ECharts verlangt für jede Heatmap-Reihe eine Skala; die Lücken bekommen eine feste Farbe. */
const GAP_SCALE = {
  type: 'continuous',
  show: false,
  seriesIndex: 1,
  min: 0,
  max: 1,
  inRange: { color: [LINE, LINE] },
};

/** Heatmap A9: Jahre als Zeilen, die 72 Stichtage als Spalten (SPEC 6.4). */
export function heatmapChartOption(input: HeatmapChartInput) {
  const { values, gaps } = cells(input.rows);
  return {
    animation: false,
    grid: { left: 64, right: 16, top: TOP, bottom: BOTTOM },
    textStyle: TEXT_STYLE,
    tooltip: { trigger: 'item', showContent: false },
    xAxis: {
      type: 'category',
      data: Array.from({ length: 72 }, (_, index) => index),
      axisLabel: {
        color: TEXT,
        fontSize: 16,
        interval: (index: number) => index % 6 === 0,
        formatter: (index: string) => input.monthLabels[Number(index) / 6] ?? '',
      },
      axisTick: { interval: (index: number) => index % 6 === 0 },
      splitArea: { show: false },
    },
    yAxis: {
      type: 'category',
      inverse: true,
      data: input.rows.map((row) => String(row.year)),
      axisLabel: { color: TEXT, fontSize: 16 },
    },
    visualMap: [colorScale(input), GAP_SCALE] as const,
    series: [
      {
        name: 'values',
        type: 'heatmap',
        data: values,
        itemStyle: { borderColor: SURFACE, borderWidth: 1 },
        emphasis: { itemStyle: { borderColor: TEXT, borderWidth: 2 } },
      },
      {
        // Lücke: Schraffur statt Farbe, damit sie nicht mit „wie üblich“ verwechselt wird.
        name: 'gaps',
        type: 'heatmap',
        data: gaps,
        itemStyle: {
          borderColor: SURFACE,
          borderWidth: 1,
          decal: {
            symbol: 'rect',
            dashArrayX: [1, 0],
            dashArrayY: [2, 3],
            rotation: Math.PI / 4,
            color: COMPARISON,
          },
        },
        emphasis: { itemStyle: { borderColor: TEXT, borderWidth: 2 } },
      },
    ],
  };
}
