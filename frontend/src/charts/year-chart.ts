import type { ReadingField } from '../api/history';
import type { YearSlot } from '../api/statistics';
import {
  AXIS_TOOLTIP,
  BAND,
  COMPARISON,
  COMPARISON_LINE,
  degreesAxis,
  FIELD_COLORS,
  legend,
  MAIN_LINE,
  TEXT,
  TEXT_STYLE,
  toDegrees,
  withStation,
  ZERO_LINE,
} from './common';

export interface YearChartInput {
  slots: YearSlot[];
  field: ReadingField;
  /** Kurzname je Monat für die Achse, Index 0 = Januar */
  monthLabels: string[];
  seriesName: string;
  medianName: string;
  bandName: string;
  /** Name der Wetterstation, wenn sie eingeblendet ist */
  stationName?: string | null;
}

const BAND_STACK = 'band';

/**
 * Jahresverlauf über 72 Stichtage (A3) vor dem üblichen Bereich (P10 bis P90,
 * also 8 von 10 Jahren) und dem Median des Referenzzeitraums. Das Band entsteht aus zwei gestapelten Flächen: einer
 * unsichtbaren bis P10 und der sichtbaren Breite bis P90. Gestapelt wird
 * unabhängig vom Vorzeichen, sonst setzte ECharts die Breite bei negativem P10
 * auf die Nulllinie.
 */
export function yearChartOption(input: YearChartInput) {
  const bands = input.slots.map((slot) => slot[`band_${input.field}`]);

  const option = {
    animation: false,
    grid: { left: 56, right: 16, top: 72, bottom: 36 },
    textStyle: TEXT_STYLE,
    tooltip: AXIS_TOOLTIP,
    legend: legend([input.seriesName, input.medianName, input.bandName]),
    xAxis: {
      type: 'category',
      data: input.slots.map((slot) => String(slot.month)),
      boundaryGap: false,
      axisLabel: {
        color: TEXT,
        fontSize: 16,
        // Ein Monatsname je sechs Stichtage, am ersten Stichtag des Monats.
        interval: (index: number) => index % 6 === 0,
        formatter: (_value: string, index: number) =>
          input.monthLabels[Math.floor(index / 6)] ?? '',
      },
      axisTick: { interval: (index: number) => index % 6 === 0 },
    },
    yAxis: degreesAxis(),
    series: [
      {
        name: `${input.bandName}-base`,
        type: 'line',
        data: bands.map((band) => (band === null ? null : band.p10 / 10)),
        stack: BAND_STACK,
        stackStrategy: 'all',
        symbol: 'none',
        lineStyle: { opacity: 0 },
        silent: true,
      },
      {
        name: input.bandName,
        type: 'line',
        data: bands.map((band) => (band === null ? null : (band.p90 - band.p10) / 10)),
        stack: BAND_STACK,
        stackStrategy: 'all',
        symbol: 'none',
        color: BAND,
        lineStyle: { opacity: 0 },
        areaStyle: { color: BAND, opacity: 1 },
        silent: true,
      },
      {
        name: input.medianName,
        type: 'line',
        data: bands.map((band) => (band === null ? null : band.median / 10)),
        connectNulls: false,
        color: COMPARISON,
        lineStyle: COMPARISON_LINE,
        symbol: 'none',
      },
      {
        name: input.seriesName,
        type: 'line',
        data: input.slots.map((slot) => toDegrees(slot[`${input.field}_tenths`])),
        connectNulls: false,
        color: FIELD_COLORS[input.field],
        lineStyle: MAIN_LINE,
        symbol: 'circle',
        symbolSize: 8,
        markLine: { silent: true, symbol: 'none', data: [ZERO_LINE] },
      },
    ],
  };
  return input.stationName
    ? withStation(
        option,
        input.stationName,
        input.slots.map((slot) => toDegrees(slot[`station_${input.field}_tenths`])),
      )
    : option;
}
