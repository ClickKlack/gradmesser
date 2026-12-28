import type { ReadingField } from '../api/history';
import type { MonthSlot } from '../api/statistics';
import {
  AXIS_TOOLTIP,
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

export interface MonthChartInput {
  slots: MonthSlot[];
  field: ReadingField;
  /** Beschriftung der x-Achse je Stichtag, etwa „20.12.“ */
  labels: string[];
  seriesName: string;
  referenceName: string;
  /** Name der Wetterstation, wenn sie eingeblendet ist */
  stationName?: string | null;
}

/**
 * Sechs Stichtage eines Monats (A2) mit dem üblichen Wert desselben Stichtags
 * im Referenzzeitraum. Eine Messgröße zur Zeit, Lücken bleiben Lücken.
 */
export function monthChartOption(input: MonthChartInput) {
  const option = {
    animation: false,
    grid: { left: 56, right: 16, top: 72, bottom: 36 },
    textStyle: TEXT_STYLE,
    tooltip: AXIS_TOOLTIP,
    legend: legend([input.seriesName, input.referenceName]),
    xAxis: {
      type: 'category',
      data: input.labels,
      axisLabel: { color: TEXT, fontSize: 16 },
      axisTick: { alignWithLabel: true },
    },
    yAxis: degreesAxis(),
    series: [
      {
        name: input.seriesName,
        type: 'line',
        data: input.slots.map((slot) => toDegrees(slot[`${input.field}_tenths`])),
        connectNulls: false,
        color: FIELD_COLORS[input.field],
        lineStyle: MAIN_LINE,
        symbol: 'circle',
        symbolSize: 10,
        markLine: { silent: true, symbol: 'none', data: [ZERO_LINE] },
      },
      {
        name: input.referenceName,
        type: 'line',
        data: input.slots.map((slot) => toDegrees(slot[`reference_${input.field}_tenths`])),
        connectNulls: false,
        color: COMPARISON,
        lineStyle: COMPARISON_LINE,
        symbol: 'circle',
        symbolSize: 8,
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
