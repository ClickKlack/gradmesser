import { describe, expect, it } from 'vitest';
import { compareChartOption } from '../src/charts/compare-chart';
import { COMPARISON, FIELD_COLORS } from '../src/charts/common';

const labels = ['Jan', 'Feb'];

function build(count: number) {
  return compareChartOption({
    field: 'max',
    monthLabels: labels,
    series: Array.from({ length: count }, (_, index) => ({
      name: String(2027 - index),
      values: [index * 10, null],
    })),
  });
}

describe('Vergleichsdiagramm', () => {
  it('gibt nur der ersten Reihe die Farbe der Messgröße', () => {
    const option = build(2);

    expect(option.series[0]).toMatchObject({ color: FIELD_COLORS.max, symbol: 'circle' });
    expect(option.series[1]).toMatchObject({ color: COMPARISON, symbol: 'rect' });
    expect(option.series[0]?.markLine).toBeDefined();
    expect(option.series[1]?.markLine).toBeUndefined();
  });

  it('unterscheidet weitere Reihen durch Linienart und Form, mit Legende', () => {
    const option = build(6);
    const types = option.series
      .slice(1)
      .map((series) => ('type' in series.lineStyle ? series.lineStyle.type : undefined));

    expect(types).toEqual(['dotted', 'dashed', [10, 4, 2, 4], [16, 6], 'dotted']);
    expect(option.series.map((series) => series.symbol)).toEqual([
      'circle',
      'rect',
      'triangle',
      'diamond',
      'pin',
      'rect',
    ]);
    expect(option.series[3]?.name).toBe('2024');
    expect(option.legend.data).toEqual(['2027', '2026', '2025', '2024', '2023', '2022']);
  });

  it('rechnet in Grad und lässt Lücken leer', () => {
    expect(build(2).series[1]?.data).toEqual([1, null]);
    expect(build(2).xAxis.data).toEqual(labels);
  });
});
