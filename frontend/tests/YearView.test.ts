import { enableAutoUnmount, flushPromises, mount } from '@vue/test-utils';
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import { createMemoryHistory, createRouter } from 'vue-router';
import { fetchYearStatistics } from '../src/api/statistics';
import { routes } from '../src/router';
import YearView from '../src/views/YearView.vue';
import { showStation } from '../src/station-view';
import { year } from './support/statistics-data';

vi.mock('../src/api/statistics', async (original) => ({
  ...(await original<typeof import('../src/api/statistics')>()),
  fetchYearStatistics: vi.fn(),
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
  await router.push(`/year/${value}`);
  const wrapper = mount(YearView, { props: { year: value }, global: { plugins: [router] } });
  await flushPromises();
  return { wrapper, router };
}

function cells(row?: { findAll(selector: string): { text(): string }[] }) {
  return row?.findAll('th, td').map((cell) => cell.text()) ?? [];
}

async function point(wrapper: Awaited<ReturnType<typeof render>>['wrapper'], index: number) {
  handlers.forEach((handler) => handler({ axesInfo: [{ axisDim: 'x', value: index }] }));
  await flushPromises();
  return wrapper.get('[data-test="point"]').text();
}

describe('YearView', () => {
  enableAutoUnmount(afterEach);

  beforeEach(() => {
    vi.useFakeTimers({ toFake: ['Date'] });
    vi.setSystemTime(new Date('2026-12-26T09:00:00Z'));
    vi.mocked(fetchYearStatistics).mockReset().mockResolvedValue(year);
    chart.setOption.mockReset();
    handlers.length = 0;
    showStation.value = false;
  });

  afterEach(() => vi.useRealTimers());

  it('zeigt Kennzahlen mit Extremen samt Datum und Vollständigkeit', async () => {
    const { wrapper } = await render();
    const rows = wrapper.get('[data-test="summary"]').findAll('tbody tr').map(cells);

    expect(fetchYearStatistics).toHaveBeenCalledWith(expect.anything(), 2026);
    expect(wrapper.get('h1').text()).toBe('2026');
    expect(wrapper.get('[data-test="running"]').text()).toBe('Das Jahr läuft noch.');
    expect(rows[2]).toEqual([
      'Tiefster Wert',
      '\u22123,7 10.1.',
      '\u22123,7 10.1.',
      '\u22123,7 10.1.',
    ]);
    expect(rows[3]?.[1]).toBe('9,8 20.7., 5.8.');
    expect(rows[3]?.[3]).toBe('9,8');
    expect(rows[4]).toEqual(['Anzahl Werte', '64 von 72', '40 von 72', '64 von 72']);
    expect(rows[5]?.[1]).toBe('\u22120,3');
    expect(rows[6]).toEqual(['Mittel 2025', '9,1', '9,1', '9,1']);
    expect(wrapper.findAll('[data-test="unreliable"]').map((line) => line.text())).toEqual([
      'NT: nur 40 von 72 Stichtagen, für das Jahr nicht belastbar.',
    ]);
  });

  it('zeigt die Monate und führt zum Monat', async () => {
    const { wrapper } = await render();
    const rows = wrapper.get('[data-test="months"]').findAll('tbody tr');

    expect(rows).toHaveLength(12);
    expect(cells(rows[0])).toEqual(['Jan', '1,2', '\u22123,7', '9,8', '3,0', '›']);
    expect(rows[2]?.findAll('td')[0]?.classes()).toContain('unreliable');
    expect(cells(rows[3])[4]).toBe('–');
    expect(rows[11]?.get('a').attributes('href')).toBe('/month/2026-12');
  });

  it('zeichnet den Verlauf und nennt den angetippten Stichtag mit Band', async () => {
    const { wrapper } = await render();

    expect(chart.setOption.mock.lastCall?.[0].series).toHaveLength(4);
    expect(chart.setOption.mock.lastCall?.[0].legend.data[2]).toBe('Üblicher Bereich 1996–2025');
    expect(wrapper.get('[data-test="band-hint"]').text()).toBe(
      'Grau: Bereich, in dem 8 von 10 Jahren lagen.',
    );
    expect(await point(wrapper, 0)).toBe(
      '5. Januar: \u22121,2 °C, üblich 1,0 °C (meist zwischen \u22123,0 und 5,2 °C)',
    );
    expect(await point(wrapper, 1)).toBe('10. Januar: 2,0 °C');
    expect(await point(wrapper, 99)).toBe('Auf das Diagramm tippen, um einzelne Werte zu sehen.');
  });

  it('blendet auf Wunsch die Wetterstation ein', async () => {
    vi.mocked(fetchYearStatistics).mockResolvedValue({
      ...year,
      station: { station_id: '00042', station_name: null },
      slots: year.slots.map((slot, index) => ({
        ...slot,
        station_current_tenths: index === 0 ? -20 : null,
        station_min_tenths: null,
        station_max_tenths: null,
      })),
    });
    const { wrapper } = await render();
    expect(await point(wrapper, 1)).toBe('10. Januar: 2,0 °C');

    await wrapper.get('[data-test="show-station"]').setValue(true);
    await flushPromises();

    const option = chart.setOption.mock.lastCall?.[0];
    expect(option.series).toHaveLength(5);
    expect(option.legend.data[3]).toBe('Wetterstation');
    expect(option.series[4].data[0]).toBe(-2);
    expect(wrapper.get('[data-test="station-source"]').text()).toContain('Deutscher Wetterdienst');
    expect(await point(wrapper, 0)).toBe(
      '5. Januar: \u22121,2 °C, üblich 1,0 °C (meist zwischen \u22123,0 und 5,2 °C) · Station \u22122,0 °C',
    );
  });

  it('wechselt die Messgröße', async () => {
    const { wrapper } = await render();

    await wrapper.get('[data-test="field-min"]').trigger('click');

    expect(chart.setOption.mock.lastCall?.[0].series[3].color).toBe('#184f94');
  });

  it('blättert zwischen 1979 und heute', async () => {
    const { wrapper } = await render();

    expect(wrapper.get('[data-test="earlier"]').attributes('href')).toBe('/year/2025');
    expect(wrapper.find('[data-test="later"]').exists()).toBe(false);

    await wrapper.setProps({ year: '1979' });
    await flushPromises();
    expect(fetchYearStatistics).toHaveBeenLastCalledWith(expect.anything(), 1979);
    expect(wrapper.find('[data-test="earlier"]').exists()).toBe(false);
    expect(wrapper.get('[data-test="later"]').attributes('href')).toBe('/year/1980');
  });

  it('meldet, wenn der Server nicht antwortet', async () => {
    vi.mocked(fetchYearStatistics).mockRejectedValue(new Error('offline'));
    const { wrapper } = await render();

    expect(wrapper.find('[role="alert"]').exists()).toBe(true);
  });
});
