import { describe, expect, it } from 'vitest';
import { COLDER, MUTED, trendChartOption, WARMER } from '../src/charts/trend-chart';
import { patch, trendYears } from './support/trend-data';

type Bar = { value: number | null; itemStyle: { color: string } };
type Mark = { xAxis?: string };

function build(years = trendYears(), line: Parameters<typeof trendChartOption>[0]['line'] = null) {
  return trendChartOption({
    years,
    line,
    barName: 'Abweichung',
    lineName: 'Trend ab 1979',
    thermometerLabel: 'neues Thermometer',
  });
}

describe('Trenddiagramm', () => {
  it('zeigt Abweichungen in Grad, Lücken bleiben leer', () => {
    const option = build();

    expect(option.xAxis.data).toEqual(['1995', '1996', '1997', '1998']);
    const bars = option.series[0]?.data as Bar[];
    expect(bars[0]?.value).toBeCloseTo(-1.24, 10);
    expect(bars[1]?.value).toBeNull();
    expect(bars[2]?.value).toBeCloseTo(0.804, 10);
    expect(bars[3]?.value).toBe(1.5);
  });

  it('färbt vollständige Jahre nach Vorzeichen, andere hellgrau', () => {
    const years = trendYears();
    patch(years[2], { reliable: true });
    const bars = build(years).series[0]?.data as Bar[];

    expect(bars.map((bar) => bar.itemStyle.color)).toEqual([COLDER, MUTED, WARMER, MUTED]);
  });

  it('zieht die Trendlinie zwischen ihren Enden', () => {
    const option = build(trendYears(), {
      from_year: 1995,
      from_tenths: -10,
      to_year: 1997,
      to_tenths: 5,
    });

    expect(option.series[1]?.data).toEqual([-1, null, 0.5, null]);
    expect(option.series[1]?.connectNulls).toBe(true);
    expect(option.legend.data).toEqual(['Abweichung', 'Trend ab 1979']);
  });

  it('ohne Trend bleibt die Linie leer', () => {
    expect(build().series[1]?.data).toEqual([null, null, null, null]);
  });

  it('markiert den Thermometerwechsel nur, wenn 1996 nicht am Rand liegt', () => {
    const marks = (option: ReturnType<typeof build>) =>
      ((option.series[0]?.markLine?.data ?? []) as Mark[]).filter(
        (mark) => mark.xAxis !== undefined,
      );

    expect(marks(build())).toEqual([expect.objectContaining({ xAxis: '1996' })]);
    expect(marks(build(trendYears().slice(1)))).toEqual([]);
    expect(marks(build(trendYears().slice(2)))).toEqual([]);
  });
});
