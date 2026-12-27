import { describe, expect, it } from 'vitest';
import { DIVERGING } from '../src/charts/heatmap-chart';
import { MONTH_MAP_HEIGHT, monthMapOption } from '../src/charts/month-map-chart';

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

function option() {
  return monthMapOption({
    years: [1979, 1980, 1990],
    rows: [
      [-12.5, null, 0, ...Array.from({ length: 9 }, () => null)],
      Array.from({ length: 12 }, () => null),
      [65, ...Array.from({ length: 11 }, () => null)],
    ],
    monthLabels,
    coldLabel: 'kälter',
    warmLabel: 'wärmer',
  });
}

describe('Alle Monate seit 1979', () => {
  it('legt Jahre als Spalten und Monate als Zeilen von oben nach unten an', () => {
    const chart = option();

    expect(chart.xAxis.data).toEqual(['1979', '1980', '1990']);
    expect(chart.yAxis.data).toEqual(monthLabels);
    expect(chart.yAxis.inverse).toBe(true);
  });

  it('färbt nur Monate mit Abweichung, auch eine Abweichung von 0', () => {
    expect(option().series[0]?.data).toEqual([
      [0, 0, -1.25],
      [0, 2, 0],
      [2, 0, 6.5],
    ]);
  });

  it('beschriftet nur runde Jahre', () => {
    const { axisLabel, axisTick } = option().xAxis;

    expect(axisLabel.interval(0)).toBe(false);
    expect(axisLabel.interval(2)).toBe(true);
    expect(axisTick.interval(2)).toBe(true);
    expect(axisLabel.interval(9)).toBe(false);
  });

  it('nutzt die Farbskala der Heatmap, begrenzt bei ±6 °C', () => {
    const { visualMap } = option();

    expect(visualMap.inRange.color).toEqual(DIVERGING);
    expect([visualMap.min, visualMap.max]).toEqual([-6, 6]);
    expect(visualMap.text).toEqual(['wärmer', 'kälter']);
    expect(MONTH_MAP_HEIGHT).toBeGreaterThan(12 * 20);
  });
});
