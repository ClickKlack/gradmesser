import { enableAutoUnmount, flushPromises, mount } from '@vue/test-utils';
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import { createMemoryHistory, createRouter } from 'vue-router';
import { fetchPeriodComparison } from '../src/api/comparison';
import { routes } from '../src/router';
import ComparePeriodsView from '../src/views/ComparePeriodsView.vue';
import { periodComparisonData } from './support/comparison-data';

vi.mock('../src/api/comparison', async (original) => ({
  ...(await original<typeof import('../src/api/comparison')>()),
  fetchPeriodComparison: vi.fn(),
}));
const handlers: ((event: unknown) => void)[] = [];
const chart = {
  setOption: vi.fn(),
  resize: vi.fn(),
  dispose: vi.fn(),
  on: (_name: string, handler: (event: unknown) => void) => handlers.push(handler),
};
vi.mock('../src/charts/echarts', () => ({ init: () => chart }));

async function render(path = '/compare/periods') {
  const router = createRouter({ history: createMemoryHistory(), routes });
  await router.push(path);
  const wrapper = mount(ComparePeriodsView, { global: { plugins: [router] } });
  await flushPromises();
  return { wrapper, router };
}

const span = (start: number, end: number) => ({ start_year: start, end_year: end });

describe('ComparePeriodsView', () => {
  enableAutoUnmount(afterEach);

  beforeEach(() => {
    vi.useFakeTimers({ toFake: ['Date'] });
    vi.setSystemTime(new Date('2026-12-27T09:00:00Z'));
    vi.mocked(fetchPeriodComparison).mockReset().mockResolvedValue(periodComparisonData());
    chart.setOption.mockReset();
    handlers.length = 0;
  });

  afterEach(() => vi.useRealTimers());

  it('vergleicht ohne Angabe die ersten zehn mit den letzten zehn abgeschlossenen Jahren', async () => {
    const { wrapper } = await render();

    expect(fetchPeriodComparison).toHaveBeenCalledWith(
      expect.anything(),
      span(1979, 1988),
      span(2016, 2025),
    );
    expect(wrapper.get('h1').text()).toBe('Zeiträume vergleichen');
  });

  it('zeigt je Monat Mittel, Differenz, Median, Streuung und Anzahl', async () => {
    const { wrapper } = await render();
    const rows = wrapper
      .get('[data-test="table"]')
      .findAll('tbody tr')
      .map((row) => row.findAll('th, td').map((cell) => cell.text()));

    expect(wrapper.findAll('[data-test="table"] thead th').map((cell) => cell.text())).toEqual([
      'Monat',
      'Mittel A',
      'Mittel B',
      'B − A',
      'Median A',
      'Median B',
      'Streuung A',
      'Streuung B',
      'Werte A / B',
    ]);
    expect(wrapper.get('[data-test="spans"]').text()).toBe('A: 1979–1988, B: 2016–2025');
    expect(rows[1]).toEqual([
      'Februar',
      '1,0',
      '1,8',
      '+0,8',
      '1,1',
      '1,9',
      '2,1',
      '2,1',
      '60 / 60',
    ]);
    expect(rows[6]?.slice(0, 4)).toEqual(['Juli', '–', '6,8', '–']);
    expect(rows[12]?.slice(0, 4)).toEqual(['Jahr', '8,8', '10,2', '+1,3']);
  });

  it('liest beide Spannen aus der Adresse', async () => {
    await render('/compare/periods?a=1980-1985&b=2000-2000');

    expect(fetchPeriodComparison).toHaveBeenCalledWith(
      expect.anything(),
      span(1980, 1985),
      span(2000, 2000),
    );
  });

  it('nimmt für ungültige Spannen den Standard', async () => {
    await render('/compare/periods?a=1990-1980&b=1970-2030');

    expect(fetchPeriodComparison).toHaveBeenCalledWith(
      expect.anything(),
      span(1979, 1988),
      span(2016, 2025),
    );
  });

  it('schiebt das Ende mit, wenn der Beginn später gewählt wird', async () => {
    const { wrapper, router } = await render();
    await wrapper.get('[data-test="a-start"]').setValue('1995');
    await flushPromises();

    expect(router.currentRoute.value.query).toEqual({ a: '1995-1995', b: '2016-2025' });
  });

  it('schiebt den Beginn mit, wenn das Ende früher gewählt wird', async () => {
    const { wrapper, router } = await render();
    await wrapper.get('[data-test="b-end"]').setValue('2010');
    await flushPromises();

    expect(router.currentRoute.value.query).toEqual({ a: '1979-1988', b: '2010-2010' });
    expect(fetchPeriodComparison).toHaveBeenLastCalledWith(
      expect.anything(),
      span(1979, 1988),
      span(2010, 2010),
    );
  });

  it('lässt passende Enden stehen', async () => {
    const { wrapper, router } = await render();
    await wrapper.get('[data-test="a-end"]').setValue('1990');
    await flushPromises();
    await wrapper.get('[data-test="b-start"]').setValue('2000');
    await flushPromises();

    expect(router.currentRoute.value.query).toEqual({ a: '1979-1990', b: '2000-2025' });
  });

  it('zeichnet B in der Farbe der Messgröße und A grau, mit Punktzeile', async () => {
    const { wrapper } = await render();
    const option = chart.setOption.mock.lastCall?.[0];

    expect(option.series.map((series: { name: string }) => series.name)).toEqual([
      '2016–2025',
      '1979–1988',
    ]);
    handlers.forEach((handler) => handler({ axesInfo: [{ axisDim: 'x', value: 1 }] }));
    await flushPromises();
    expect(wrapper.get('[data-test="point"]').text()).toBe(
      'Februar: 1979–1988 1,0 °C, 2016–2025 1,8 °C, Differenz +0,8 °C',
    );
    handlers.forEach((handler) => handler({ axesInfo: [{ axisDim: 'x', value: 40 }] }));
    await flushPromises();
    expect(wrapper.get('[data-test="point"]').text()).toContain('tippen');
  });

  it('meldet fehlende Verbindung', async () => {
    vi.mocked(fetchPeriodComparison).mockRejectedValue(new Error('offline'));
    const { wrapper } = await render();

    expect(wrapper.get('[role="alert"]').text()).toContain('Verbindung');
  });
});
