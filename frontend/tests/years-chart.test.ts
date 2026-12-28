import { describe, expect, it } from 'vitest';
import type { YearRow } from '../src/api/history';
import { axisDegrees, toDegrees, ZERO_LINE } from '../src/charts/common';
import { yearsChartOption, type YearsChartInput } from '../src/charts/years-chart';

const years: YearRow[] = [
  { year: 1990, reading_date: '1990-12-20', current_tenths: -30, min_tenths: -60, max_tenths: 10 },
  { year: 2025, reading_date: '2025-12-20', current_tenths: null, min_tenths: 0, max_tenths: 20 },
  { year: 2026, reading_date: '2026-12-20', current_tenths: 59, min_tenths: null, max_tenths: 80 },
];
const input: YearsChartInput = {
  years,
  field: 'current',
  year: 2026,
  meanTenths: 11.6667,
  meanLabel: 'Mittel 1996–2025',
  seriesName: 'Abgelesen',
  thermometerLabel: 'neues Thermometer',
};

function marks(option: ReturnType<typeof yearsChartOption>) {
  return option.series[0]?.markLine.data as Record<string, unknown>[];
}

describe('yearsChartOption', () => {
  it('zeigt eine Messgröße in Grad, Lücken bleiben Lücken', () => {
    const series = yearsChartOption(input).series[0];

    expect(series?.data.map((point) => point.value)).toEqual([
      [1990, -3],
      [2025, null],
      [2026, 5.9],
    ]);
    expect(series?.connectNulls).toBe(false);
    expect(series?.color).toBe('#0b4a6f');
    expect(series?.lineStyle.width).toBe(4);
  });

  it('hebt das Jahr des Stichtags hervor', () => {
    const data = yearsChartOption(input).series[0]?.data;

    expect(data?.[2]).toMatchObject({ symbolSize: 14 });
    expect(data?.[0]).not.toHaveProperty('symbolSize');
  });

  it('markiert Nulllinie, Mittel und den Thermometerwechsel 1996', () => {
    const [zero, mean, thermometer] = marks(yearsChartOption(input));

    expect(zero).toBe(ZERO_LINE);
    expect(mean).toMatchObject({ yAxis: 1.16667, lineStyle: { type: 'dotted', width: 3 } });
    expect(mean?.label).toMatchObject({ formatter: 'Mittel 1996–2025' });
    expect(thermometer).toMatchObject({ xAxis: 1996, label: { formatter: 'neues Thermometer' } });
  });

  it('lässt Mittel und Thermometerwechsel weg, wenn es sie nicht gibt', () => {
    const recent = years.slice(1);

    expect(marks(yearsChartOption({ ...input, meanTenths: null, years: recent }))).toEqual([
      ZERO_LINE,
    ]);
    expect(marks(yearsChartOption({ ...input, years: [] }))).toHaveLength(2);
  });

  it('nimmt für NT und HT die eigenen Farben und Werte', () => {
    const min = yearsChartOption({ ...input, field: 'min' }).series[0];
    const max = yearsChartOption({ ...input, field: 'max' }).series[0];

    expect(min?.color).toBe('#184f94');
    expect(min?.data[2]?.value).toEqual([2026, null]);
    expect(max?.color).toBe('#8a3600');
    expect(max?.data[0]?.value).toEqual([1990, 1]);
  });

  it('beschriftet die Achsen auf Deutsch mit °C', () => {
    const option = yearsChartOption(input);

    expect(option.yAxis.name).toBe('°C');
    expect(option.yAxis.axisLabel.formatter(-2.5)).toBe('\u22122,5');
    expect(option.xAxis.axisLabel.formatter(2026)).toBe('2026');
    expect(option.xAxis.min).toBe(1990);
    expect(option.xAxis.max).toBe(2026);
    expect(option.tooltip).toEqual({ trigger: 'axis', showContent: false });
    expect(yearsChartOption({ ...input, years: [] }).xAxis.min).toBeUndefined();
  });
});

describe('yearsChartOption mit Wetterstation', () => {
  it('zeigt die Station gestrichelt mit Legende', () => {
    const option = yearsChartOption({
      ...input,
      station: { name: 'Wetterstation Musterstadt-Süd', tenths: [-25, null, 61] },
    });

    expect(option.grid.top).toBe(72);
    expect(option).toMatchObject({
      legend: { data: ['Abgelesen', 'Wetterstation Musterstadt-Süd'] },
    });
    expect(option.series[1]).toMatchObject({
      data: [
        [1990, -2.5],
        [2025, null],
        [2026, 6.1],
      ],
      lineStyle: { type: 'dashed', width: 3 },
    });
  });

  it('kommt ohne Station ohne Legende aus', () => {
    const option = yearsChartOption({ ...input, station: null });

    expect(option.grid.top).toBe(40);
    expect(option).not.toHaveProperty('legend');
    expect(option.series).toHaveLength(1);
  });
});

describe('Diagramm-Hilfen', () => {
  it('rechnet Zehntel in Grad und lässt Lücken leer', () => {
    expect(toDegrees(-37)).toBe(-3.7);
    expect(toDegrees(0)).toBe(0);
    expect(toDegrees(null)).toBeNull();
    expect(toDegrees(undefined)).toBeNull();
    expect(axisDegrees(10)).toBe('10');
  });
});
