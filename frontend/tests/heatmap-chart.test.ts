import { describe, expect, it } from 'vitest';
import {
  DIVERGING,
  heatmapChartOption,
  heatmapHeight,
  LIMITS,
  ROW_HEIGHT,
} from '../src/charts/heatmap-chart';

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

function row(year: number, due: number, cells: Record<number, number>) {
  return {
    year,
    due,
    cells: Array.from({ length: 72 }, (_, index) => cells[index] ?? null),
  };
}

function option(mode: 'value' | 'anomaly' = 'anomaly') {
  return heatmapChartOption({
    rows: [row(2026, 72, { 0: -15, 1: 0, 71: 62.5 }), row(2027, 3, { 0: 20 })],
    mode,
    monthLabels,
    coldLabel: 'kälter',
    warmLabel: 'wärmer',
  });
}

describe('Heatmap', () => {
  it('legt Jahre als Zeilen von oben nach unten und 72 Stichtage als Spalten an', () => {
    const chart = option();

    expect(chart.yAxis.data).toEqual(['2026', '2027']);
    expect(chart.yAxis.inverse).toBe(true);
    expect(chart.xAxis.data).toHaveLength(72);
  });

  it('beschriftet die Spalten nur am ersten Stichtag jedes Monats', () => {
    const { axisLabel, axisTick } = option().xAxis;

    expect(axisLabel.interval(0)).toBe(true);
    expect(axisLabel.interval(6)).toBe(true);
    expect(axisLabel.interval(5)).toBe(false);
    expect(axisTick.interval(66)).toBe(true);
    expect(axisLabel.formatter('0')).toBe('Jan');
    expect(axisLabel.formatter('66')).toBe('Dez');
    expect(axisLabel.formatter('3')).toBe('');
  });

  it('färbt Werte in °C, auch die 0, und lässt Lücken und künftige Stichtage aus', () => {
    const [values, gaps] = option().series;

    expect(values?.data).toEqual([
      [0, 0, -1.5],
      [1, 0, 0],
      [71, 0, 6.25],
      [0, 1, 2],
    ]);
    // 2026: alle leeren Stichtage sind Lücken; 2027: nur der 2. und 3. Stichtag.
    expect(gaps?.data).toHaveLength(69 + 2);
    expect(gaps?.data).toContainEqual([1, 1, 0]);
    expect(gaps?.data).toContainEqual([2, 1, 0]);
    expect(gaps?.data).not.toContainEqual([3, 1, 0]);
  });

  it('schraffiert Lücken in fester Farbe, statt sie nur einzufärben', () => {
    const chart = option();

    expect(chart.series[1]?.itemStyle.decal).toMatchObject({ rotation: Math.PI / 4 });
    expect(chart.visualMap[1]).toMatchObject({ show: false, seriesIndex: 1 });
    expect(chart.visualMap[1]?.inRange.color).toEqual(['#d5e0e6', '#d5e0e6']);
  });

  it('nutzt eine Skala von Blau über Grau zu Rostbraun mit festen Grenzen', () => {
    const [anomaly] = option('anomaly').visualMap;
    const [value] = option('value').visualMap;

    expect(anomaly.inRange.color).toEqual(DIVERGING);
    expect(DIVERGING).toEqual(['#184f94', '#eceff1', '#8a3600']);
    expect([anomaly.min, anomaly.max]).toEqual([-LIMITS.anomaly, LIMITS.anomaly]);
    expect([value.min, value.max]).toEqual([-25, 25]);
    expect(anomaly.seriesIndex).toBe(0);
    expect(anomaly.text).toEqual(['wärmer', 'kälter']);
    expect(anomaly.formatter(-6)).toBe('−6');
  });

  it('wächst mit der Zahl der Jahre', () => {
    expect(heatmapHeight(49) - heatmapHeight(48)).toBe(ROW_HEIGHT);
    expect(heatmapHeight(0)).toBeGreaterThan(0);
  });
});
