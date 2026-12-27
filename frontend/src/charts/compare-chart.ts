import type { ReadingField } from '../api/history';
import {
  AXIS_TOOLTIP,
  COMPARISON,
  degreesAxis,
  FIELD_COLORS,
  legend,
  MAIN_LINE,
  TEXT,
  TEXT_STYLE,
  toDegrees,
  ZERO_LINE,
} from './common';

/**
 * Die Farben haben feste Bedeutung (SPEC 6.2). Deshalb trägt nur die erste Reihe
 * die Farbe der Messgröße; die übrigen sind grau und unterscheiden sich durch
 * Linienart und Punktform, die auch die Legende zeigt, nie durch Farbe allein.
 * Beschriftungen am Linienende entfallen, weil sie sich bei nahen Enden überdecken.
 */
const LINE_TYPES: (string | number[])[] = ['dotted', 'dashed', [10, 4, 2, 4], [16, 6]];
const SYMBOLS = ['rect', 'triangle', 'diamond', 'pin'];

export interface CompareSeries {
  name: string;
  /** Zehntel je Monat, Index 0 = Januar */
  values: (number | null)[];
}

export interface CompareChartInput {
  series: CompareSeries[];
  field: ReadingField;
  monthLabels: string[];
}

function style(index: number, field: ReadingField) {
  if (index === 0) {
    return { color: FIELD_COLORS[field], lineStyle: MAIN_LINE, symbol: 'circle', symbolSize: 10 };
  }
  const variant = (index - 1) % LINE_TYPES.length;
  return {
    color: COMPARISON,
    lineStyle: { color: COMPARISON, type: LINE_TYPES[variant], width: 3 },
    symbol: SYMBOLS[variant],
    symbolSize: 10,
  };
}

/** Monatsmittel mehrerer Jahre oder Zeiträume übereinander (A4, A5). */
export function compareChartOption(input: CompareChartInput) {
  return {
    animation: false,
    grid: { left: 56, right: 16, top: 72, bottom: 36 },
    textStyle: TEXT_STYLE,
    tooltip: AXIS_TOOLTIP,
    legend: legend(input.series.map((series) => series.name)),
    xAxis: {
      type: 'category',
      data: input.monthLabels,
      axisLabel: { color: TEXT, fontSize: 16 },
      axisTick: { alignWithLabel: true },
    },
    yAxis: degreesAxis(),
    series: input.series.map((series, index) => ({
      name: series.name,
      type: 'line',
      data: series.values.map(toDegrees),
      connectNulls: false,
      ...style(index, input.field),
      ...(index === 0 ? { markLine: { silent: true, symbol: 'none', data: [ZERO_LINE] } } : {}),
    })),
  };
}
