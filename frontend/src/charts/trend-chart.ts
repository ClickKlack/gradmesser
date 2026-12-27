import type { TrendLine, TrendYear } from '../api/trend';
import {
  AXIS_TOOLTIP,
  BAND,
  degreesAxis,
  FIELD_COLORS,
  legend,
  TEXT,
  TEXT_STYLE,
  toDegrees,
  ZERO_LINE,
} from './common';
import { THERMOMETER_CHANGE_YEAR } from './years-chart';

/** Wärmer und kälter wie in den Zahlentabellen: Rostbraun und Blau (SPEC 6.2). */
export const WARMER = FIELD_COLORS.max;
export const COLDER = FIELD_COLORS.min;
/** Unvollständige und laufende Jahre treten zurück (SPEC 7.1). */
export const MUTED = BAND;
const TREND_COLOR = TEXT;

export interface TrendChartInput {
  years: TrendYear[];
  line: TrendLine | null;
  barName: string;
  lineName: string;
  thermometerLabel: string;
}

function barColor(year: TrendYear): string {
  if (!year.reliable || year.running) {
    return MUTED;
  }
  return (year.anomaly_tenths ?? 0) >= 0 ? WARMER : COLDER;
}

/**
 * Jahresabweichungen als Balken mit der Theil-Sen-Geraden (A12). Die Gerade
 * besteht aus zwei Punkten an ihren Enden; dazwischen verbindet ECharts sie.
 */
export function trendChartOption(input: TrendChartInput) {
  const labels = input.years.map((year) => String(year.year));
  const line = input.years.map((year) => {
    if (input.line === null) {
      return null;
    }
    if (year.year === input.line.from_year) {
      return toDegrees(input.line.from_tenths);
    }
    return year.year === input.line.to_year ? toDegrees(input.line.to_tenths) : null;
  });
  const marks: object[] = [ZERO_LINE];
  if (
    labels.includes(String(THERMOMETER_CHANGE_YEAR)) &&
    labels[0] !== String(THERMOMETER_CHANGE_YEAR)
  ) {
    marks.push({
      xAxis: String(THERMOMETER_CHANGE_YEAR),
      lineStyle: { color: TEXT, type: 'solid', width: 1 },
      label: { formatter: input.thermometerLabel, color: TEXT, fontSize: 14, position: 'end' },
    });
  }

  return {
    animation: false,
    grid: { left: 56, right: 16, top: 72, bottom: 36 },
    textStyle: TEXT_STYLE,
    tooltip: AXIS_TOOLTIP,
    legend: legend([input.barName, input.lineName]),
    xAxis: {
      type: 'category',
      data: labels,
      axisLabel: { color: TEXT, fontSize: 16 },
      axisTick: { alignWithLabel: true },
    },
    yAxis: degreesAxis(),
    series: [
      {
        name: input.barName,
        type: 'bar',
        color: WARMER,
        barCategoryGap: '20%',
        data: input.years.map((year) => ({
          value: toDegrees(year.anomaly_tenths),
          itemStyle: { color: barColor(year), borderRadius: 2 },
        })),
        markLine: { silent: true, symbol: 'none', data: marks },
      },
      {
        name: input.lineName,
        type: 'line',
        data: line,
        connectNulls: true,
        color: TREND_COLOR,
        lineStyle: { width: 3 },
        symbol: 'none',
      },
    ],
  };
}
