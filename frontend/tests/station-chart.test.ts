import { describe, expect, it } from 'vitest';
import { stationChartOption } from '../src/charts/station-chart';
import { comparisonSlot } from './support/station-comparison-data';

describe('stationChartOption', () => {
  const slots = Array.from({ length: 72 }, (_, index) => comparisonSlot(index));
  const months = [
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
  const option = stationChartOption({
    slots,
    field: 'max',
    monthLabels: months,
    seriesName: '2026',
    stationName: 'Wetterstation Musterstadt-Süd',
  });

  it('zeigt eigene Werte und Station übereinander, Lücken bleiben Lücken', () => {
    expect(option.legend.data).toEqual(['2026', 'Wetterstation Musterstadt-Süd']);
    expect(option.series[0]?.data.slice(0, 3)).toEqual([10, 10, 10]);
    expect(option.series[0]?.color).toBe('#8a3600');
    expect(option.series[1]).toMatchObject({
      data: expect.arrayContaining([8.5, null]),
      lineStyle: { type: 'dashed', width: 3 },
    });
    expect(option.grid.top).toBe(72);
  });

  it('beschriftet die Achse einmal je Monat', () => {
    expect(option.xAxis.axisLabel.interval(0)).toBe(true);
    expect(option.xAxis.axisLabel.interval(5)).toBe(false);
    expect(option.xAxis.axisTick.interval(6)).toBe(true);
    expect(option.xAxis.axisLabel.formatter('2', 6)).toBe('Feb');
    expect(option.xAxis.axisLabel.formatter('13', 99)).toBe('');
  });
});
