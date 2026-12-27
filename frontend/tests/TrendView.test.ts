import { enableAutoUnmount, flushPromises, mount } from '@vue/test-utils';
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import { createMemoryHistory, createRouter } from 'vue-router';
import { fetchTrend } from '../src/api/trend';
import { routes } from '../src/router';
import TrendView from '../src/views/TrendView.vue';
import { trendData } from './support/trend-data';

vi.mock('../src/api/trend', async (original) => ({
  ...(await original<typeof import('../src/api/trend')>()),
  fetchTrend: vi.fn(),
}));
const handlers: ((event: unknown) => void)[] = [];
const chart = {
  setOption: vi.fn(),
  resize: vi.fn(),
  dispose: vi.fn(),
  on: (_name: string, handler: (event: unknown) => void) => handlers.push(handler),
};
vi.mock('../src/charts/echarts', () => ({ init: () => chart }));

async function render() {
  const router = createRouter({ history: createMemoryHistory(), routes });
  await router.push('/trend');
  const wrapper = mount(TrendView, { global: { plugins: [router] } });
  await flushPromises();
  return wrapper;
}

async function point(wrapper: Awaited<ReturnType<typeof render>>, index: number) {
  handlers.forEach((handler) => handler({ axesInfo: [{ axisDim: 'x', value: index }] }));
  await flushPromises();
  return wrapper.get('[data-test="point"]').text();
}

describe('TrendView', () => {
  enableAutoUnmount(afterEach);

  beforeEach(() => {
    vi.mocked(fetchTrend).mockReset().mockResolvedValue(trendData());
    chart.setOption.mockReset();
    handlers.length = 0;
  });

  it('nennt die Steigungen und die Grundlage', async () => {
    const wrapper = await render();

    expect(wrapper.get('h1').text()).toBe('Trend');
    expect(wrapper.findAll('[data-test="slope"]').map((line) => line.text())).toEqual([
      'Ab 1996: zu wenige vollständige Jahre für einen Trend',
      'Ab 1979: +0,4 °C je Jahrzehnt, aus 2 vollständigen Jahren',
    ]);
    expect(wrapper.get('[data-test="basis"]').text()).toBe(
      'Üblich ist das Mittel der Jahre 1996 bis 2025. Ein Jahr zählt ab 58 von 72 Ablesungen.',
    );
  });

  it('listet die Jahre neueste zuerst, nicht zählende schräg', async () => {
    const wrapper = await render();
    const rows = wrapper.get('[data-test="years"]').findAll('tbody tr');

    expect(rows.map((row) => row.findAll('th, td').map((cell) => cell.text()))).toEqual([
      ['1998', '+1,5', '12', '›'],
      ['1997', '+0,8', '40', '›'],
      ['1996', '–', '0', '›'],
      ['1995', '\u22121,2', '70', '›'],
    ]);
    expect(rows.map((row) => row.classes('unreliable'))).toEqual([true, true, true, false]);
    expect(rows[0]?.get('a').attributes('href')).toBe('/year/1998');
    expect(rows.every((row) => row.classes('link-row'))).toBe(true);
  });

  it('zeigt im Diagramm die gewählte Trendlinie', async () => {
    const wrapper = await render();
    const option = () => chart.setOption.mock.lastCall?.[0];

    expect(option().series[1].name).toBe('Trend ab 1996');
    expect(option().series[1].data).toEqual([null, null, null, null]);

    await wrapper.get('[data-test="start-1979"]').trigger('click');
    await flushPromises();

    expect(option().series[1].name).toBe('Trend ab 1979');
    expect(option().series[1].data).toEqual([-1, null, 0.5, null]);
  });

  it('wechselt die Messgröße', async () => {
    const wrapper = await render();
    await wrapper.get('[data-test="field-min"]').trigger('click');
    await flushPromises();

    expect(wrapper.get('[role="img"]').attributes('aria-label')).toBe(
      'Abweichung je Jahr vom Üblichen, NT, mit Trendlinie',
    );
  });

  it('beschreibt den angetippten Punkt je nach Jahr', async () => {
    const wrapper = await render();

    expect(wrapper.get('[data-test="point"]').text()).toContain('tippen');
    expect(await point(wrapper, 0)).toBe('1995: \u22121,2 °C gegenüber üblich, aus 70 Ablesungen');
    expect(await point(wrapper, 1)).toBe('1996: keine Werte');
    expect(await point(wrapper, 2)).toBe(
      '1997: +0,8 °C, nur 40 Ablesungen, zählt nicht für den Trend',
    );
    expect(await point(wrapper, 3)).toBe('1998: +1,5 °C bisher, das Jahr läuft noch');
    expect(await point(wrapper, 9)).toContain('tippen');
  });

  it('meldet fehlende Verbindung', async () => {
    vi.mocked(fetchTrend).mockRejectedValue(new Error('offline'));
    const wrapper = await render();

    expect(wrapper.get('[role="alert"]').text()).toContain('Verbindung');
    expect(wrapper.find('[data-test="years"]').exists()).toBe(false);
  });
});
