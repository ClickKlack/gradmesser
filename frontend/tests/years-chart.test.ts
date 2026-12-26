import { describe, expect, it } from 'vitest';
import type { YearRow } from '../src/api/history';
import { yearsChartOption, type YearsChartInput } from '../src/charts/years-chart';

const years: YearRow[] = [
  { year: 1996, reading_date: '1996-12-20', current_tenths: -30, min_tenths: -60, max_tenths: 10 },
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
};

describe('yearsChartOption', () => {
  it('zeigt eine Messgröße in Grad, Lücken bleiben Lücken', () => {
    const series = yearsChartOption(input).series[0];

    expect(series?.data.map((point) => point.value)).toEqual([
      [1996, -3],
      [2025, null],
      [2026, 5.9],
    ]);
    expect(series?.connectNulls).toBe(false);
    expect(series?.color).toBe('#0b4a6f');
  });

  it('hebt das Jahr des Stichtags hervor', () => {
    const data = yearsChartOption(input).series[0]?.data;

    expect(data?.[2]).toMatchObject({ symbolSize: 14 });
    expect(data?.[0]).not.toHaveProperty('symbolSize');
  });

  it('zeichnet das Mittel als Linie und lässt sie ohne Mittel weg', () => {
    const line = yearsChartOption(input).series[0]?.markLine;

    expect(line?.data).toEqual([{ yAxis: 1.16667 }]);
    expect(line?.label.formatter).toBe('Mittel 1996–2025');
    expect(line?.lineStyle).toMatchObject({ type: 'dotted', width: 3 });
    expect(yearsChartOption(input).series[0]?.lineStyle.width).toBe(4);
    expect(yearsChartOption({ ...input, meanTenths: null }).series[0]?.markLine).toBeUndefined();
  });

  it('nimmt für NT und HT die eigenen Farben und Werte', () => {
    const min = yearsChartOption({ ...input, field: 'min' }).series[0];
    const max = yearsChartOption({ ...input, field: 'max' }).series[0];

    expect(min?.color).toBe('#184f94');
    expect(min?.data[2]?.value).toEqual([2026, null]);
    expect(max?.color).toBe('#8a3600');
    expect(max?.data[0]?.value).toEqual([1996, 1]);
  });

  it('beschriftet Achsen und Hinweise auf Deutsch', () => {
    const option = yearsChartOption(input);

    expect(option.yAxis.axisLabel.formatter(-2.5)).toBe('\u22122,5 °');
    expect(option.xAxis.axisLabel.formatter(2026)).toBe('2026');
    expect(option.xAxis.min).toBe(1996);
    expect(option.xAxis.max).toBe(2026);
    expect(option.tooltip.formatter([{ value: [2026, 5.9] }])).toBe('2026: 5,9 °C');
    expect(option.tooltip.formatter({ value: [2025, null] })).toBe('2025: –');
    expect(option.tooltip.formatter([])).toBe('');
  });

  it('kommt ohne Jahre aus', () => {
    const option = yearsChartOption({ ...input, years: [] });

    expect(option.xAxis.min).toBeUndefined();
    expect(option.series[0]?.data).toEqual([]);
  });
});
