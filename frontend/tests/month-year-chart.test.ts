import { describe, expect, it } from 'vitest';
import type { MonthSlot, YearSlot } from '../src/api/statistics';
import { legend, ZERO_LINE } from '../src/charts/common';
import { monthChartOption } from '../src/charts/month-chart';
import { yearChartOption } from '../src/charts/year-chart';

function monthSlot(slot: number, current: number | null, reference: number | null): MonthSlot {
  return {
    slot,
    reading_date: `2026-12-${String(slot * 5).padStart(2, '0')}`,
    current_tenths: current,
    min_tenths: -20,
    max_tenths: 40,
    previous_current_tenths: null,
    previous_min_tenths: null,
    previous_max_tenths: null,
    reference_current_tenths: reference,
    reference_min_tenths: -15.5,
    reference_max_tenths: null,
  };
}

describe('monthChartOption', () => {
  const slots = [monthSlot(1, 59, 12.5), monthSlot(2, null, null), monthSlot(3, -10, 0)];
  const option = monthChartOption({
    slots,
    field: 'current',
    labels: ['5.12.', '10.12.', '15.12.'],
    seriesName: '2026',
    referenceName: 'Üblich 1996–2025',
  });

  it('zeigt die Stichtage gegen den üblichen Wert, Lücken bleiben Lücken', () => {
    const [own, usual] = option.series;

    expect(option.xAxis.data).toEqual(['5.12.', '10.12.', '15.12.']);
    expect(own?.data).toEqual([5.9, null, -1]);
    expect(own?.lineStyle.width).toBe(4);
    expect(own?.markLine?.data).toEqual([ZERO_LINE]);
    expect(usual?.data).toEqual([1.25, null, 0]);
    expect(usual?.lineStyle).toMatchObject({ type: 'dotted', width: 3 });
    expect(option.legend.data).toEqual(['2026', 'Üblich 1996–2025']);
    expect(option.grid.top).toBeGreaterThanOrEqual(72);
  });

  it('wechselt die Messgröße samt Farbe', () => {
    const min = monthChartOption({
      slots,
      field: 'min',
      labels: [],
      seriesName: '2026',
      referenceName: 'Üblich',
    });

    expect(min.series[0]?.color).toBe('#184f94');
    expect(min.series[1]?.data).toEqual([-1.55, -1.55, -1.55]);
  });

  it('blendet die Wetterstation gestrichelt ein, Lücken bleiben Lücken', () => {
    const withStation = monthChartOption({
      slots: [
        { ...monthSlot(1, 59, 12.5), station_max_tenths: 35 },
        { ...monthSlot(2, null, null), station_max_tenths: null },
      ],
      field: 'max',
      labels: ['5.12.', '10.12.'],
      seriesName: '2026',
      referenceName: 'Üblich',
      stationName: 'Wetterstation Musterstadt-Süd',
    });

    expect(withStation.legend.data).toEqual(['2026', 'Üblich', 'Wetterstation Musterstadt-Süd']);
    // Eine Legendenzeile mehr, damit die umgebrochene Legende nicht über der Achse liegt.
    expect(withStation.grid.top).toBe(option.grid.top + 32);
    expect(withStation.series).toHaveLength(3);
    expect(withStation.series[2]).toMatchObject({
      name: 'Wetterstation Musterstadt-Süd',
      data: [3.5, null],
      connectNulls: false,
      color: '#6b7f8b',
      lineStyle: { type: 'dashed', width: 3 },
    });
  });

  it('lässt die Wetterstation ohne Namen weg', () => {
    expect(option.series).toHaveLength(2);
  });
});

function yearSlot(index: number, current: number | null, withBand: boolean): YearSlot {
  const band = withBand ? { p10: -30, median: 10, p90: 50 } : null;
  return {
    reading_date: '2026-01-05',
    month: Math.floor(index / 6) + 1,
    slot: (index % 6) + 1,
    current_tenths: current,
    min_tenths: null,
    max_tenths: 80,
    band_current: band,
    band_min: null,
    band_max: band,
  };
}

describe('yearChartOption', () => {
  const slots = Array.from({ length: 72 }, (_, index) =>
    yearSlot(index, index === 1 ? null : 20, index !== 2),
  );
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
  const option = yearChartOption({
    slots,
    field: 'current',
    monthLabels: months,
    seriesName: '2026',
    medianName: 'Median 1996–2025',
    bandName: 'P10–P90 1996–2025',
  });

  it('baut das Band aus Basis und Breite und zeigt Median und eigenes Jahr', () => {
    const [base, width, median, own] = option.series;

    expect(base?.data[0]).toBe(-3);
    expect(width?.data[0]).toBe(8);
    expect(base?.stack).toBe(width?.stack);
    // Sonst stapelt ECharts eine positive Breite auf 0 statt auf ein negatives P10.
    expect(base?.stackStrategy).toBe('all');
    expect(width?.stackStrategy).toBe('all');
    expect(width?.areaStyle).toBeDefined();
    expect(base?.data[2]).toBeNull();
    expect(width?.data[2]).toBeNull();
    expect(median?.data[0]).toBe(1);
    expect(median?.data[2]).toBeNull();
    expect(own?.data[0]).toBe(2);
    expect(own?.data[1]).toBeNull();
    expect(own?.connectNulls).toBe(false);
    expect(option.legend.data).toEqual(['2026', 'Median 1996–2025', 'P10–P90 1996–2025']);
  });

  it('beschriftet die Achse einmal je Monat', () => {
    const { interval, formatter } = option.xAxis.axisLabel;

    expect(interval(0)).toBe(true);
    expect(interval(5)).toBe(false);
    expect(interval(6)).toBe(true);
    expect(formatter('1', 6)).toBe('Feb');
    expect(formatter('12', 71)).toBe('Dez');
    expect(formatter('13', 72)).toBe('');
    expect(option.xAxis.axisTick.interval(12)).toBe(true);
  });

  it('zeigt für NT ohne Band nur das eigene Jahr', () => {
    const min = yearChartOption({
      slots,
      field: 'min',
      monthLabels: months,
      seriesName: '2026',
      medianName: 'Median',
      bandName: 'Band',
    });

    expect(min.series[0]?.data.every((value) => value === null)).toBe(true);
    expect(min.series[3]?.color).toBe('#184f94');
  });

  it('blendet die Wetterstation gestrichelt ein', () => {
    const withStation = yearChartOption({
      slots: slots.map((slot, index) => ({
        ...slot,
        station_current_tenths: index === 0 ? -12 : null,
      })),
      field: 'current',
      monthLabels: months,
      seriesName: '2026',
      medianName: 'Median',
      bandName: 'Band',
      stationName: 'Wetterstation',
    });

    expect(withStation.legend.data).toEqual(['2026', 'Median', 'Band', 'Wetterstation']);
    expect(withStation.grid.top).toBe(option.grid.top + 32);
    expect(withStation.series[4]).toMatchObject({
      name: 'Wetterstation',
      lineStyle: { type: 'dashed' },
    });
    expect(withStation.series[4]?.data.slice(0, 2)).toEqual([-1.2, null]);
    expect(option.series).toHaveLength(4);
  });

  it('lässt der Achsenbeschriftung Platz unter der Legende', () => {
    expect(option.grid.top).toBeGreaterThanOrEqual(72);
  });

  it('legt die Legende oben links an', () => {
    expect(legend(['a'])).toMatchObject({ data: ['a'], top: 0, left: 0 });
  });
});
