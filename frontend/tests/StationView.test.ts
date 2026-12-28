import { enableAutoUnmount, flushPromises, mount } from '@vue/test-utils';
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import { createMemoryHistory, createRouter } from 'vue-router';
import { fetchStationComparison } from '../src/api/station-comparison';
import { routes } from '../src/router';
import StationView from '../src/views/StationView.vue';
import { buttonWithText } from './support/buttons';
import { comparisonData } from './support/station-comparison-data';

vi.mock('../src/api/station-comparison', async (original) => ({
  ...(await original<typeof import('../src/api/station-comparison')>()),
  fetchStationComparison: vi.fn(),
}));
const handlers: ((event: unknown) => void)[] = [];
const chart = {
  setOption: vi.fn(),
  resize: vi.fn(),
  dispose: vi.fn(),
  on: (_name: string, handler: (event: unknown) => void) => handlers.push(handler),
};
vi.mock('../src/charts/echarts', () => ({ init: () => chart }));

async function render(value = '2026') {
  const router = createRouter({ history: createMemoryHistory(), routes });
  await router.push(`/station/${value}`);
  const wrapper = mount(StationView, { props: { year: value }, global: { plugins: [router] } });
  await flushPromises();
  return { wrapper, router };
}

function rows(wrapper: Awaited<ReturnType<typeof render>>['wrapper'], test: string) {
  return wrapper
    .get(`[data-test="${test}"]`)
    .findAll('tbody tr')
    .map((row) => row.findAll('th, td').map((cell) => cell.text()));
}

describe('StationView', () => {
  enableAutoUnmount(afterEach);

  beforeEach(() => {
    vi.useFakeTimers({ toFake: ['Date'] });
    vi.setSystemTime(new Date('2026-12-26T09:00:00Z'));
    vi.mocked(fetchStationComparison).mockReset().mockResolvedValue(comparisonData());
    chart.setOption.mockReset();
    handlers.length = 0;
  });

  afterEach(() => vi.useRealTimers());

  it('weist ohne Station auf den Admin-Bereich hin', async () => {
    vi.mocked(fetchStationComparison).mockResolvedValue({ station: null, year: 2026 });
    const { wrapper } = await render();

    expect(wrapper.get('[data-test="no-station"]').text()).toContain('Admin-Bereich');
    expect(wrapper.find('[data-test="slots"]').exists()).toBe(false);
  });

  it('zeigt Stichtage mit Unterschied und markiert, was nicht zählt', async () => {
    const { wrapper } = await render();

    expect(fetchStationComparison).toHaveBeenCalledWith(expect.anything(), 2026);
    expect(wrapper.get('h1').text()).toBe('Vergleich mit der Wetterstation 2026');
    const slots = rows(wrapper, 'slots');
    expect(slots).toHaveLength(72);
    expect(slots[0]).toEqual(['5.1.', '5,0', '4,2', '+0,8', '›']);
    expect(slots[1]).toEqual(['10.1.', '–', '–', '–', '›']);
    expect(wrapper.find('[data-test="uncounted"]').exists()).toBe(false);
    expect(wrapper.text()).toContain('Quelle: Deutscher Wetterdienst, eigene Auswertung');
    expect(wrapper.text()).toContain('nur, wenn die Ablesezeit bekannt ist');
  });

  it('zeigt Monate, Jahre und größte Unterschiede mit n', async () => {
    const { wrapper } = await render();

    expect(rows(wrapper, 'months')[0]).toEqual(['Jan', '+1,3', '\u22120,3', '4']);
    expect(rows(wrapper, 'months')[1]).toEqual(['Feb', '–', '–', '0']);
    expect(rows(wrapper, 'years').map((row) => row[0])).toEqual(['2026', '1979']);
    expect(wrapper.findAll('tr.link-row').length).toBe(72 + 2);
    expect(wrapper.get('[data-test="largest-empty"]').text()).toBe(
      'Noch kein Stichtag mit Vergleich.',
    );
  });

  it('wechselt die Messgröße in Tabellen und Diagramm', async () => {
    const { wrapper } = await render();

    await buttonWithText(wrapper, 'HT').trigger('click');
    await flushPromises();

    expect(rows(wrapper, 'largest')).toEqual([['05.01.2026', '10,0', '8,5', '+1,5', '›']]);
    expect(rows(wrapper, 'slots')[1]?.[3]).toBe('+1,5 *');
    expect(chart.setOption.mock.lastCall?.[0].series[1].data[0]).toBe(8.5);
    expect(wrapper.text()).not.toContain('nur, wenn die Ablesezeit bekannt ist');
  });

  it('nennt den angetippten Stichtag', async () => {
    const { wrapper } = await render();

    handlers.forEach((handler) => handler({ axesInfo: [{ axisDim: 'x', value: 0 }] }));
    await flushPromises();
    expect(wrapper.get('[data-test="point"]').text()).toBe(
      '5. Januar: eigener Wert 5,0 °C, Station 4,2 °C',
    );
    handlers.forEach((handler) => handler({ axesInfo: [{ axisDim: 'x', value: 99 }] }));
    await flushPromises();
    expect(wrapper.get('[data-test="point"]').text()).toContain('tippen');
  });

  it('blättert zwischen 1979 und heute', async () => {
    const first = await render('1979');
    expect(first.wrapper.find('[data-test="earlier"]').exists()).toBe(false);
    expect(first.wrapper.get('[data-test="later"]').attributes('href')).toBe('/station/1980');

    const now = await render('2026');
    expect(now.wrapper.get('[data-test="earlier"]').attributes('href')).toBe('/station/2025');
    expect(now.wrapper.find('[data-test="later"]').exists()).toBe(false);
  });

  it('meldet, wenn der Server nicht antwortet', async () => {
    vi.mocked(fetchStationComparison).mockRejectedValue(new TypeError('offline'));
    const { wrapper } = await render();

    expect(wrapper.text()).toContain('Keine Verbindung');
  });
});
