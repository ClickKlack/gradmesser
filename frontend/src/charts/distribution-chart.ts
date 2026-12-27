import type { DistributionMonth, HistogramBin } from '../api/distribution';
import type { ReadingField } from '../api/history';
import {
  AXIS_TOOLTIP,
  BAND,
  degreesAxis,
  FIELD_COLORS,
  LINE,
  TEXT,
  TEXT_STYLE,
  ZERO_LINE,
  axisDegrees,
  toDegrees,
} from './common';

export interface BoxplotInput {
  months: DistributionMonth[];
  field: ReadingField;
  monthLabels: string[];
}

/** Fünf Kennzahlen in °C; ein Monat ohne Werte bleibt leer. */
function box(month: DistributionMonth): (number | null)[] {
  const figures = [
    month.min_tenths,
    month.p25_tenths,
    month.median_tenths,
    month.p75_tenths,
    month.max_tenths,
  ];
  return figures.some((value) => value === null) ? [] : figures.map(toDegrees);
}

/**
 * Boxplot je Monat (A13): Kasten von P25 bis P75 mit dem Median, Antennen bis
 * zum tiefsten und höchsten Wert. Keine Ausreißer, damit die Antennen schlicht
 * „tiefster bis höchster Wert“ bedeuten.
 */
export function boxplotOption(input: BoxplotInput) {
  return {
    animation: false,
    grid: { left: 56, right: 16, top: 32, bottom: 36 },
    textStyle: TEXT_STYLE,
    tooltip: AXIS_TOOLTIP,
    xAxis: {
      type: 'category',
      data: input.monthLabels,
      axisLabel: { color: TEXT, fontSize: 16 },
      axisTick: { alignWithLabel: true },
    },
    yAxis: degreesAxis(),
    series: [
      {
        type: 'boxplot',
        data: input.months.map(box),
        boxWidth: ['30%', '60%'],
        itemStyle: { color: BAND, borderColor: FIELD_COLORS[input.field], borderWidth: 2 },
        markLine: { silent: true, symbol: 'none', data: [ZERO_LINE] },
      },
    ],
  };
}

export interface HistogramInput {
  bins: HistogramBin[];
  field: ReadingField;
  countLabel: string;
}

/** Histogramm eines Monats in Klassen zu 1 °C; die Achse nennt die untere Grenze. */
export function histogramOption(input: HistogramInput) {
  return {
    animation: false,
    grid: { left: 56, right: 16, top: 40, bottom: 36 },
    textStyle: TEXT_STYLE,
    tooltip: AXIS_TOOLTIP,
    xAxis: {
      type: 'category',
      name: '°C',
      nameTextStyle: { color: TEXT, fontSize: 16 },
      data: input.bins.map((bin) => axisDegrees(bin.from_tenths / 10)),
      axisLabel: { color: TEXT, fontSize: 16 },
    },
    yAxis: {
      type: 'value',
      name: input.countLabel,
      minInterval: 1,
      nameTextStyle: { color: TEXT, fontSize: 16, align: 'left' },
      axisLabel: { color: TEXT, fontSize: 16 },
      splitLine: { lineStyle: { color: LINE } },
    },
    series: [
      {
        type: 'bar',
        data: input.bins.map((bin) => bin.count),
        barCategoryGap: 2,
        itemStyle: { color: FIELD_COLORS[input.field], borderRadius: [4, 4, 0, 0] },
      },
    ],
  };
}
