import { describe, expect, it } from 'vitest';
import { init } from '../src/charts/echarts';
import { yearsChartOption } from '../src/charts/years-chart';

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
      }),
    );

    expect(element.querySelector('svg')).not.toBeNull();
    expect(element.textContent).toContain('Mittel 1996–2025');
    expect(element.textContent).toContain('2026');
    chart.dispose();
  });
});
