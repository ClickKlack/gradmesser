import { enableAutoUnmount, flushPromises, mount } from '@vue/test-utils';
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import { createMemoryHistory, createRouter } from 'vue-router';
import { fetchDistribution } from '../src/api/distribution';
import { routes } from '../src/router';
import DistributionView from '../src/views/DistributionView.vue';
import { distributionData } from './support/analysis-data';

vi.mock('../src/api/distribution', async (original) => ({
  ...(await original<typeof import('../src/api/distribution')>()),
  fetchDistribution: vi.fn(),
}));
const handlers: ((event: unknown) => void)[] = [];
const chart = {
  setOption: vi.fn(),
  resize: vi.fn(),
  dispose: vi.fn(),
  on: (name: string, handler: (event: unknown) => void) => {
    if (name === 'updateAxisPointer') {
      handlers.push(handler);
    }
  },
};
vi.mock('../src/charts/echarts', () => ({ init: () => chart }));

async function render() {
  const router = createRouter({ history: createMemoryHistory(), routes });
  await router.push('/distribution');
  const wrapper = mount(DistributionView, { global: { plugins: [router] } });
  await flushPromises();
  return wrapper;
}

function pointAt(chartIndex: number, x: number): void {
  handlers[chartIndex]?.({ axesInfo: [{ axisDim: 'x', value: x }] });
}

describe('DistributionView', () => {
  enableAutoUnmount(afterEach);

  beforeEach(() => {
    vi.useFakeTimers({ toFake: ['Date'] });
    vi.setSystemTime(new Date('2026-03-31T22:30:00Z'));
    vi.mocked(fetchDistribution).mockReset().mockResolvedValue(distributionData());
    chart.setOption.mockReset();
    handlers.length = 0;
  });

  afterEach(() => vi.useRealTimers());

  it('zeigt Kennzahlen je Monat und hebt den laufenden Monat hervor', async () => {
    const wrapper = await render();
    const rows = wrapper.get('[data-test="table"]').findAll('tbody tr');

    expect(wrapper.get('h1').text()).toBe('Verteilung');
    expect(rows).toHaveLength(12);
    expect(rows[0]?.findAll('th, td').map((cell) => cell.text())).toEqual([
      'Januar',
      '−2,5',
      '−0,8',
      '0,0',
      '1,3',
      '3,1',
      '4',
    ]);
    expect(rows[1]?.findAll('td').map((cell) => cell.text())).toEqual([
      '–',
      '–',
      '–',
      '–',
      '–',
      '0',
    ]);
    // 31.03. 22:30 UTC ist in Berlin schon der 1. April.
    expect(rows[3]?.classes()).toContain('chosen');
    expect((wrapper.get('[data-test="month"]').element as HTMLSelectElement).value).toBe('4');
  });

  it('beschreibt den gezeigten Monat im Boxplot', async () => {
    const wrapper = await render();
    const line = () => wrapper.get('[data-test="box-point"]').text();

    pointAt(0, 0);
    await flushPromises();
    expect(line()).toBe(
      'Januar: tiefster −2,5 °C, mittlere Hälfte −0,8 bis 1,3 °C, Median 0,0 °C, höchster 3,1 °C, aus 4 Werten',
    );
    pointAt(0, 1);
    await flushPromises();
    expect(line()).toBe('Februar: keine Werte');
    pointAt(0, 20);
    await flushPromises();
    expect(line()).toBe('Auf das Diagramm tippen, um einzelne Werte zu sehen.');
  });

  it('zeigt das Histogramm des gewählten Monats mit Klassen zu 1 °C', async () => {
    const wrapper = await render();

    await wrapper.get('[data-test="month"]').setValue('1');
    await flushPromises();
    pointAt(1, 2);
    await flushPromises();
    expect(wrapper.get('[data-test="bin-point"]').text()).toBe('−1 bis unter 0 °C: 2 Werte');

    pointAt(1, 9);
    await flushPromises();
    expect(wrapper.get('[data-test="bin-point"]').text()).toBe(
      'Auf das Diagramm tippen, um einzelne Werte zu sehen.',
    );
  });

  it('meldet einen Monat ohne Werte statt eines leeren Histogramms', async () => {
    const wrapper = await render();

    await wrapper.get('[data-test="month"]').setValue('2');

    expect(wrapper.get('[data-test="no-values"]').text()).toBe('Keine Werte.');
    expect(wrapper.find('[data-test="bin-point"]').exists()).toBe(false);
  });

  it('wechselt die Messgröße', async () => {
    const wrapper = await render();

    await wrapper.get('[data-test="field-min"]').trigger('click');

    expect(wrapper.get('[data-test="table"] tbody tr td').text()).toBe('−7,5');
  });

  it('meldet einen Fehler beim Laden', async () => {
    vi.mocked(fetchDistribution).mockRejectedValue(new Error('offline'));
    const wrapper = await render();

    expect(wrapper.find('[role="alert"]').exists()).toBe(true);
    expect(wrapper.find('[data-test="table"]').exists()).toBe(false);
  });
});
