import { enableAutoUnmount, flushPromises, mount } from '@vue/test-utils';
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import { createMemoryHistory, createRouter } from 'vue-router';
import { fetchHeatmap } from '../src/api/heatmap';
import { routes } from '../src/router';
import HeatmapView from '../src/views/HeatmapView.vue';
import { heatmapData } from './support/analysis-data';

vi.mock('../src/api/heatmap', async (original) => ({
  ...(await original<typeof import('../src/api/heatmap')>()),
  fetchHeatmap: vi.fn(),
}));
const handlers: Record<string, (event: unknown) => void> = {};
const chart = {
  setOption: vi.fn(),
  resize: vi.fn(),
  dispose: vi.fn(),
  on: (name: string, handler: (event: unknown) => void) => {
    handlers[name] = handler;
  },
};
vi.mock('../src/charts/echarts', () => ({ init: () => chart }));

interface Option {
  yAxis: { data: string[] };
  series: { data: number[][] }[];
  visualMap: { max: number; text?: string[] }[];
}

function lastOption(): Option {
  return chart.setOption.mock.calls.at(-1)?.[0] as Option;
}

async function render() {
  const router = createRouter({ history: createMemoryHistory(), routes });
  await router.push('/heatmap');
  const wrapper = mount(HeatmapView, { global: { plugins: [router] } });
  await flushPromises();
  return wrapper;
}

describe('HeatmapView', () => {
  enableAutoUnmount(afterEach);

  beforeEach(() => {
    vi.mocked(fetchHeatmap).mockReset().mockResolvedValue(heatmapData());
    chart.setOption.mockReset();
  });

  it('zeigt Abweichungen des Stichtagswerts mit dem Referenzzeitraum', async () => {
    const wrapper = await render();

    expect(wrapper.get('h1').text()).toBe('Heatmap');
    expect(lastOption().yAxis.data).toEqual(['2026', '2027']);
    expect(lastOption().visualMap[0]?.max).toBe(6);
    expect(lastOption().series[0]?.data[0]).toEqual([0, 0, -3.05]);
    expect(wrapper.get('[data-test="color-hint"]').text()).toContain('(1996–2025)');
    expect(wrapper.get('[data-test="tables"]').attributes('href')).toBe('/tables');
    expect(wrapper.get('[data-test="tables"] svg').attributes('data-icon')).toBe('tables');
  });

  it('wechselt zu Werten und zu einer anderen Messgröße', async () => {
    const wrapper = await render();

    await wrapper.get('[data-test="mode-value"]').trigger('click');
    expect(lastOption().visualMap[0]?.max).toBe(25);
    expect(lastOption().visualMap[0]?.text).toEqual(['warm', 'kalt']);
    expect(wrapper.get('[data-test="color-hint"]').text()).toContain('Ab 25 °C volle Farbe');

    await wrapper.get('[data-test="field-max"]').trigger('click');
    expect(lastOption().series[0]?.data[0]).toEqual([0, 0, 5]);
  });

  it('nennt Datum, Wert und Abweichung der gezeigten Zelle', async () => {
    const wrapper = await render();
    const point = () => wrapper.get('[data-test="point"]').text();

    expect(point()).toBe('Auf das Diagramm tippen, um einzelne Werte zu sehen.');
    handlers.mouseover?.({ value: [7, 1, -0.8] });
    await flushPromises();
    expect(point()).toBe('10.02.2027: −0,7 °C, −8,6 °C gegenüber üblich');

    handlers.click?.({ value: [5, 0, 0] });
    await flushPromises();
    expect(point()).toBe('31.01.2026: keine Ablesung');

    handlers.click?.({ value: [0, 1, 2] });
    await flushPromises();
    expect(point()).toBe('05.01.2027: 0,0 °C, kein üblicher Wert zum Vergleich');
  });

  it('übergeht unbekannte Zellen', async () => {
    const wrapper = await render();

    handlers.click?.({ value: [3] });
    handlers.click?.({ value: [3, 9] });
    await flushPromises();

    expect(wrapper.get('[data-test="point"]').text()).toBe(
      'Auf das Diagramm tippen, um einzelne Werte zu sehen.',
    );
  });

  it('meldet einen Fehler beim Laden', async () => {
    vi.mocked(fetchHeatmap).mockRejectedValue(new Error('offline'));
    const wrapper = await render();

    expect(wrapper.find('[role="alert"]').exists()).toBe(true);
    expect(wrapper.find('[data-test="point"]').exists()).toBe(false);
  });
});
