import { SURFACE, TEXT, TEXT_STYLE, axisDegrees } from './common';
import { DIVERGING, LIMITS } from './heatmap-chart';

/** Höhe einer Monatszeile in Pixeln; oben Platz für die Farbskala, unten für die Jahre. */
const ROW_HEIGHT = 22;
const TOP = 56;
const BOTTOM = 32;

export const MONTH_MAP_HEIGHT = 12 * ROW_HEIGHT + TOP + BOTTOM;

export interface MonthMapInput {
  years: number[];
  /** Je Jahr zwölf Abweichungen in Zehntel; null bleibt weiß */
  rows: (number | null)[][];
  monthLabels: string[];
  coldLabel: string;
  warmLabel: string;
}

/**
 * „Alle Monate seit 1979“ (SPEC 6.4): Jahre als Spalten, Monate als Zeilen, die
 * Farbe ist die Abweichung vom Üblichen, begrenzt bei ±6 °C. Monate mit zu wenigen
 * Werten fehlen und bleiben weiß.
 */
export function monthMapOption(input: MonthMapInput) {
  const cells: [number, number, number][] = [];
  input.rows.forEach((row, x) =>
    row.forEach((tenths, y) => {
      if (tenths !== null) {
        cells.push([x, y, tenths / 10]);
      }
    }),
  );
  return {
    animation: false,
    grid: { left: 56, right: 16, top: TOP, bottom: BOTTOM },
    textStyle: TEXT_STYLE,
    tooltip: { trigger: 'item', showContent: false },
    xAxis: {
      type: 'category',
      data: input.years.map(String),
      axisLabel: {
        color: TEXT,
        fontSize: 16,
        // Nur runde Jahre beschriften, sonst drängen sich 48 Zahlen.
        interval: (index: number) => (input.years[index] ?? 1) % 10 === 0,
      },
      axisTick: { interval: (index: number) => (input.years[index] ?? 1) % 10 === 0 },
    },
    yAxis: {
      type: 'category',
      inverse: true,
      data: input.monthLabels,
      axisLabel: { color: TEXT, fontSize: 16 },
    },
    visualMap: {
      type: 'continuous',
      min: -LIMITS.anomaly,
      max: LIMITS.anomaly,
      calculable: false,
      orient: 'horizontal',
      top: 0,
      left: 'center',
      itemWidth: 14,
      itemHeight: 200,
      text: [input.warmLabel, input.coldLabel],
      textStyle: { color: TEXT, fontSize: 16 },
      formatter: axisDegrees,
      inRange: { color: DIVERGING },
    },
    series: [
      {
        type: 'heatmap',
        data: cells,
        itemStyle: { borderColor: SURFACE, borderWidth: 1 },
        emphasis: { itemStyle: { borderColor: TEXT, borderWidth: 2 } },
      },
    ],
  };
}
