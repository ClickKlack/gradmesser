import { describe, expect, it } from 'vitest';
import { boxplotOption, histogramOption } from '../src/charts/distribution-chart';
import { distributionData } from './support/analysis-data';

const monthLabels = [
  'Jan',
  'Feb',
  'Mär',
  'Apr',
  'Mai',
  'Jun',
  'Jul',
  'Aug',
  'Sep',
  'Okt',
  'Nov',
  'Dez',
];

describe('Boxplot je Monat', () => {
  it('zeigt tiefsten Wert, Viertel, Median und höchsten Wert in °C', () => {
    const option = boxplotOption({
      months: distributionData().min.months,
      field: 'min',
      monthLabels,
    });
    const series = option.series[0];

    expect(option.xAxis.data).toEqual(monthLabels);
    expect(series?.data[0]).toEqual([-7.5, -5.75, -5, -3.75, -1.9]);
    expect(series?.itemStyle.borderColor).toBe('#184f94');
    expect(series?.markLine.data[0]).toMatchObject({ yAxis: 0 });
  });

  it('lässt einen Monat ohne Werte leer', () => {
    const option = boxplotOption({
      months: distributionData().current.months,
      field: 'current',
      monthLabels,
    });

    expect(option.series[0]?.data[1]).toEqual([]);
  });
});

describe('Histogramm eines Monats', () => {
  it('zeigt die Anzahl je Klasse, beschriftet mit der unteren Grenze', () => {
    const option = histogramOption({
      bins: [
        { from_tenths: -20, count: 2 },
        { from_tenths: -10, count: 0 },
        { from_tenths: 0, count: 5 },
        { from_tenths: 10, count: 1 },
      ],
      field: 'max',
      countLabel: 'Anzahl',
    });

    expect(option.xAxis.data).toEqual(['−2', '−1', '0', '1']);
    expect(option.series[0]?.data).toEqual([2, 0, 5, 1]);
    expect(option.series[0]?.itemStyle.color).toBe('#8a3600');
    expect(option.yAxis.name).toBe('Anzahl');
    expect(option.yAxis.minInterval).toBe(1);
  });
});
