import type { ReadingField, YearRow } from '../api/history';
import {
  AXIS_TOOLTIP,
  COMPARISON_LINE,
  degreesAxis,
  FIELD_COLORS,
  MAIN_LINE,
  SURFACE,
  TEXT,
  TEXT_STYLE,
  legend,
  toDegrees,
  withStation,
  ZERO_LINE,
} from './common';

/** Um 1996 wurde das Thermometer gewechselt (SPEC 7.1). */
export const THERMOMETER_CHANGE_YEAR = 1996;

export interface YearsChartInput {
  years: YearRow[];
  field: ReadingField;
  /** Jahr des angezeigten Stichtags, wird hervorgehoben. */
  year: number;
  meanTenths: number | null;
  meanLabel: string;
  seriesName: string;
  thermometerLabel: string;
  /** Wetterstation, wenn sie eingeblendet ist; Werte in derselben Reihenfolge wie years */
  station?: { name: string; tenths: (number | null)[] } | null;
}

/**
 * Verlauf eines Stichtags über alle Jahre (A1). Immer nur eine Messgröße, weil
 * Stichtagswert und NT farblich zu nah beieinander liegen (Prüfung der Farben).
 * Lücken bleiben Lücken: Ein fehlendes Jahr wird nicht überbrückt.
 */
export function yearsChartOption(input: YearsChartInput) {
  const key = `${input.field}_tenths` as const;
  const data = input.years.map((row) => {
    const point: [number, number | null] = [row.year, toDegrees(row[key])];
    return row.year === input.year
      ? { value: point, symbolSize: 14, itemStyle: { borderColor: SURFACE, borderWidth: 2 } }
      : { value: point };
  });
  const years = input.years.map((row) => row.year);
  const first = years.length > 0 ? Math.min(...years) : undefined;
  const last = years.length > 0 ? Math.max(...years) : undefined;
  const marks: object[] = [ZERO_LINE];
  if (input.meanTenths !== null) {
    marks.push({
      yAxis: input.meanTenths / 10,
      lineStyle: COMPARISON_LINE,
      label: {
        formatter: input.meanLabel,
        color: TEXT,
        fontSize: 16,
        position: 'insideStartTop',
        backgroundColor: SURFACE,
        padding: [2, 4],
      },
    });
  }
  if (
    first !== undefined &&
    last !== undefined &&
    first < THERMOMETER_CHANGE_YEAR &&
    last >= THERMOMETER_CHANGE_YEAR
  ) {
    marks.push({
      xAxis: THERMOMETER_CHANGE_YEAR,
      lineStyle: { color: TEXT, type: 'solid', width: 1 },
      label: { formatter: input.thermometerLabel, color: TEXT, fontSize: 14, position: 'end' },
    });
  }

  const option = {
    animation: false,
    grid: { left: 56, right: 16, top: 40, bottom: 36 },
    textStyle: TEXT_STYLE,
    tooltip: AXIS_TOOLTIP,
    xAxis: {
      type: 'value',
      min: first,
      max: last,
      minInterval: 1,
      axisPointer: { snap: true },
      axisLabel: { color: TEXT, fontSize: 16, formatter: (value: number) => String(value) },
      splitLine: { show: false },
    },
    yAxis: degreesAxis(),
    series: [
      {
        name: input.seriesName,
        type: 'line',
        data,
        connectNulls: false,
        color: FIELD_COLORS[input.field],
        lineStyle: MAIN_LINE,
        symbol: 'circle',
        symbolSize: 8,
        markLine: { silent: true, symbol: 'none', data: marks },
      },
    ],
  };
  const station = input.station;
  if (!station) {
    return option;
  }
  // Mit Station braucht es eine Legende; withStation schafft oben Platz für sie.
  return withStation(
    { ...option, legend: legend([input.seriesName]) },
    station.name,
    input.years.map((row, index) => [row.year, toDegrees(station.tenths[index])]),
  );
}
