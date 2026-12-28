import type { ReadingField } from '../api/history';
import type { ComparisonSlot } from '../api/station-comparison';
import {
  AXIS_TOOLTIP,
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

export interface StationChartInput {
  slots: ComparisonSlot[];
  field: ReadingField;
  /** Kurzname je Monat für die Achse, Index 0 = Januar */
  monthLabels: string[];
  seriesName: string;
  stationName: string;
}

/**
 * Eigene Werte und Wetterstation über die 72 Stichtage eines Jahres (A15). Die
 * Station ist wie überall grau gestrichelt (SPEC 6.2), Lücken bleiben Lücken.
 */
export function stationChartOption(input: StationChartInput) {
  const option = {
    animation: false,
    grid: { left: 56, right: 16, top: 40, bottom: 36 },
    textStyle: TEXT_STYLE,
    tooltip: AXIS_TOOLTIP,
    legend: legend([input.seriesName]),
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
  return withStation(
    option,
    input.stationName,
    input.slots.map((slot) => toDegrees(slot[`station_${input.field}_tenths`])),
  );
}
