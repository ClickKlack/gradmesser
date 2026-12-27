import { describe, expect, it } from 'vitest';
import { boxplotOption, histogramOption } from '../src/charts/distribution-chart';
import { init } from '../src/charts/echarts';
import { heatmapChartOption } from '../src/charts/heatmap-chart';
import { monthMapOption } from '../src/charts/month-map-chart';
import { yearChartOption } from '../src/charts/year-chart';
import { yearsChartOption } from '../src/charts/years-chart';
import { distributionData } from './support/analysis-data';

describe('ECharts mit den geladenen Teilen', () => {
  it('zeichnet den Verlauf als SVG mit Linie und Mittel', () => {
    const element = document.createElement('div');
    const chart = init(element, undefined, { renderer: 'svg', width: 600, height: 300 });

    chart.setOption(
      yearsChartOption({
        years: [
          {
            year: 2024,
            reading_date: '2024-12-20',
            current_tenths: -12,
            min_tenths: null,
            max_tenths: 3,
          },
          {
            year: 2025,
            reading_date: '2025-12-20',
            current_tenths: null,
            min_tenths: -40,
            max_tenths: 20,
          },
          {
            year: 2026,
            reading_date: '2026-12-20',
            current_tenths: 59,
            min_tenths: 0,
            max_tenths: 80,
          },
        ],
        field: 'current',
        year: 2026,
        meanTenths: 11.5,
        meanLabel: 'Mittel 1996–2025',
        seriesName: 'Abgelesen',
        thermometerLabel: 'neues Thermometer',
      }),
    );

    expect(element.querySelector('svg')).not.toBeNull();
    expect(element.textContent).toContain('Mittel 1996–2025');
    expect(element.textContent).toContain('2026');
    chart.dispose();
  });
});

describe('Band im Jahresverlauf mit echtem ECharts', () => {
  it('stapelt die Breite auf ein negatives P10, nicht auf die Nulllinie', () => {
    const element = document.createElement('div');
    const chart = init(element, undefined, { renderer: 'svg', width: 600, height: 300 });
    const band = { p10: -61, median: -17, p90: 6 };
    chart.setOption(
      yearChartOption({
        slots: [
          {
            reading_date: '2017-02-20',
            month: 2,
            slot: 4,
            current_tenths: -17,
            min_tenths: -17,
            max_tenths: 40,
            band_current: band,
            band_min: band,
            band_max: band,
          },
        ],
        field: 'min',
        monthLabels: ['Feb'],
        seriesName: '2017',
        medianName: 'Median',
        bandName: 'Üblicher Bereich',
      }),
    );

    // Interne Sicht von ECharts: Oberkante der gestapelten Breite.
    const model = (chart as unknown as { getModel(): StackModel }).getModel();
    const data = model.getSeriesByIndex(1).getData();
    const top = data.get(data.getCalculationInfo('stackResultDimension'), 0);

    expect(top).toBeCloseTo(0.6);
    chart.dispose();
  });
});

interface StackModel {
  getSeriesByIndex(index: number): {
    getData(): {
      get(dimension: string, index: number): number;
      getCalculationInfo(key: string): string;
    };
  };
}

describe('Heatmap und Verteilung mit echtem ECharts', () => {
  it('zeichnet Zellen, Lücken und die Farbskala', () => {
    const element = document.createElement('div');
    const chart = init(element, undefined, { renderer: 'svg', width: 1200, height: 200 });
    chart.setOption(
      heatmapChartOption({
        rows: [
          { year: 2026, due: 72, cells: Array.from({ length: 72 }, (_, i) => (i % 2 ? i : null)) },
        ],
        mode: 'anomaly',
        monthLabels: Array.from({ length: 12 }, (_, i) => `M${i + 1}`),
        coldLabel: 'kälter',
        warmLabel: 'wärmer',
      }),
    );

    expect(element.querySelector('svg')).not.toBeNull();
    expect(element.textContent).toContain('wärmer');
    expect(element.textContent).toContain('M12');
    chart.dispose();
  });

  it('zeichnet Boxplot und Histogramm', () => {
    const element = document.createElement('div');
    const chart = init(element, undefined, { renderer: 'svg', width: 600, height: 300 });
    chart.setOption(
      boxplotOption({
        months: distributionData().current.months,
        field: 'current',
        monthLabels: Array.from({ length: 12 }, (_, i) => `M${i + 1}`),
      }),
    );
    expect(element.querySelector('svg path')).not.toBeNull();
    chart.setOption(
      histogramOption({
        bins: [{ from_tenths: -10, count: 3 }],
        field: 'min',
        countLabel: 'Anzahl',
      }),
      true,
    );
    expect(element.textContent).toContain('Anzahl');
    chart.dispose();
  });

  it('zeichnet „Alle Monate seit 1979“', () => {
    const element = document.createElement('div');
    const chart = init(element, undefined, { renderer: 'svg', width: 1200, height: 400 });
    chart.setOption(
      monthMapOption({
        years: [1979, 1980],
        rows: [Array.from({ length: 12 }, (_, i) => i * 5), Array.from({ length: 12 }, () => null)],
        monthLabels: Array.from({ length: 12 }, (_, i) => `M${i + 1}`),
        coldLabel: 'kälter',
        warmLabel: 'wärmer',
      }),
    );

    expect(element.textContent).toContain('M12');
    expect(element.textContent).toContain('1980');
    chart.dispose();
  });
});
