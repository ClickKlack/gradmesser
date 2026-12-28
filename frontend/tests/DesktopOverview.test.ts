import { enableAutoUnmount, flushPromises, mount } from '@vue/test-utils';
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import { defineComponent, h } from 'vue';
import { createMemoryHistory, createRouter } from 'vue-router';
import { fetchOverview } from '../src/api/overview';
import { fetchFrostAndHeat, fetchRecords, type FrostYear } from '../src/api/records';
import { fetchMonthStatistics, fetchYearStatistics } from '../src/api/statistics';
import type { CurrentWeather } from '../src/api/current-weather';
import DesktopOverview from '../src/components/DesktopOverview.vue';
import { routes } from '../src/router';
import { overviewData } from './support/analysis-data';
import { frostAndHeat, records } from './support/records-data';
import { month, year } from './support/statistics-data';

vi.mock('../src/api/overview', async (original) => ({
  ...(await original<typeof import('../src/api/overview')>()),
  fetchOverview: vi.fn(),
}));
vi.mock('../src/api/records', async (original) => ({
  ...(await original<typeof import('../src/api/records')>()),
  fetchRecords: vi.fn(),
  fetchFrostAndHeat: vi.fn(),
}));
vi.mock('../src/api/statistics', async (original) => ({
  ...(await original<typeof import('../src/api/statistics')>()),
  fetchMonthStatistics: vi.fn(),
  fetchYearStatistics: vi.fn(),
}));
const handlers: { name: string; handler: (event: unknown) => void }[] = [];
const chart = {
  setOption: vi.fn(),
  resize: vi.fn(),
  dispose: vi.fn(),
  on: (name: string, handler: (event: unknown) => void) => handlers.push({ name, handler }),
};
vi.mock('../src/charts/echarts', () => ({ init: () => chart }));

/** Erstes Diagramm ist der Jahresverlauf, zweites das Monatsfeld. */
function fire(chartIndex: number, name: string, event: unknown): void {
  handlers.filter((entry) => entry.name === name)[chartIndex]?.handler(event);
}

async function render(weather: CurrentWeather | null = null) {
  const router = createRouter({ history: createMemoryHistory(), routes });
  await router.push('/');
  const Host = defineComponent({
    render: () =>
      h(DesktopOverview, { weather }, { default: () => h('p', { class: 'slot' }, 'Status') }),
  });
  const wrapper = mount(Host, { global: { plugins: [router] } });
  await flushPromises();
  return wrapper;
}

function frostYear(year: number): FrostYear {
  return {
    year,
    readings: 72,
    frost: year % 7,
    ice: 0,
    warm: 3,
    hot: year % 3,
    reliable: true,
    running: false,
  };
}

describe('DesktopOverview', () => {
  enableAutoUnmount(afterEach);

  beforeEach(() => {
    vi.useFakeTimers({ toFake: ['Date'] });
    vi.setSystemTime(new Date('2026-12-20T09:00:00Z'));
    vi.mocked(fetchOverview).mockReset().mockResolvedValue(overviewData());
    vi.mocked(fetchRecords).mockReset().mockResolvedValue(records);
    vi.mocked(fetchFrostAndHeat).mockReset().mockResolvedValue(frostAndHeat);
    vi.mocked(fetchMonthStatistics).mockReset().mockResolvedValue(month);
    vi.mocked(fetchYearStatistics).mockReset().mockResolvedValue(year);
    chart.setOption.mockReset();
    handlers.length = 0;
  });

  afterEach(() => vi.useRealTimers());

  it('setzt das aktuelle Wetter oben in den Überblick', async () => {
    const wrapper = await render({
      station_name: 'Musterstadt-Süd',
      temperature: { tenths: 64, measured_at: '2026-12-20T08:50:00Z' },
      period: null,
      weather: null,
    });

    const facts = wrapper.get('.overview-facts');
    expect(facts.element.firstElementChild?.getAttribute('data-test')).toBe('current-weather');
    expect(wrapper.get('.overview-current').find('[data-test="current-weather"]').exists()).toBe(
      false,
    );
  });

  it('zeigt ohne Wetter keinen Wetterblock', async () => {
    const wrapper = await render();

    expect(wrapper.find('[data-test="current-weather"]').exists()).toBe(false);
  });

  it('lädt das laufende Jahr, den laufenden Monat und alle Bausteine', async () => {
    const wrapper = await render();

    expect(fetchYearStatistics).toHaveBeenCalledWith(expect.anything(), 2026);
    expect(fetchMonthStatistics).toHaveBeenCalledWith(expect.anything(), 2026, 12);
    expect(fetchRecords).toHaveBeenCalledWith(expect.anything(), null);
    expect(wrapper.get('.overview-current .slot').text()).toBe('Status');
    expect(wrapper.findAll('.overview-main h2').map((title) => title.text())).toEqual([
      'Jahresverlauf 2026',
      'Alle Monate seit 1979',
    ]);
    expect(wrapper.find('[data-test="overview-failed"]').exists()).toBe(false);
  });

  it('schaltet beide Diagramme gemeinsam auf eine andere Messgröße', async () => {
    const wrapper = await render();
    chart.setOption.mockReset();

    await wrapper.get('[data-test="field-max"]').trigger('click');
    await flushPromises();

    const options = chart.setOption.mock.calls.map((call) => call[0] as Record<string, unknown>);
    expect(options).toHaveLength(2);
    const map = options.find((option) => 'visualMap' in option) as {
      series: { data: number[][] }[];
    };
    expect(map.series[0]?.data[0]).toEqual([0, 0, 1]);
  });

  it('nennt den gezeigten Stichtag im Jahresverlauf', async () => {
    const wrapper = await render();

    fire(0, 'updateAxisPointer', { axesInfo: [{ axisDim: 'x', value: 0 }] });
    await flushPromises();
    expect(wrapper.get('[data-test="year-point"]').text()).toBe('5. Januar: −1,2 °C');

    fire(0, 'updateAxisPointer', { axesInfo: [{ axisDim: 'x', value: 99 }] });
    await flushPromises();
    expect(wrapper.get('[data-test="year-point"]').text()).toBe(
      'Auf das Diagramm tippen, um einzelne Werte zu sehen.',
    );
  });

  it('nennt Monat, Jahr und Abweichung im Monatsfeld', async () => {
    const wrapper = await render();
    const line = () => wrapper.get('[data-test="map-point"]').text();

    fire(1, 'mouseover', { value: [1, 2, -2.5] });
    await flushPromises();
    expect(line()).toBe('März 2026: −2,5 °C gegenüber üblich, aus 6 Werten');

    fire(1, 'click', { value: [1, 1, 0] });
    await flushPromises();
    expect(line()).toBe('Auf das Diagramm tippen, um einzelne Werte zu sehen.');

    fire(1, 'click', { value: [7, 1, 0] });
    await flushPromises();
    expect(line()).toBe('Auf das Diagramm tippen, um einzelne Werte zu sehen.');
  });

  it('zeigt den laufenden Monat mit Abweichung oder nur der Anzahl', async () => {
    const wrapper = await render();
    const rows = wrapper.get('[data-test="month-card"]').findAll('.figures > div');

    expect(wrapper.get('[data-test="month-card"] h2').text()).toBe('Dezember 2026 bisher');
    expect(rows[0]?.text()).toBe('Abgelesen1,2+1,2 °C gegenüber üblich, 5 Werte');
    expect(rows[2]?.text()).toBe('HT1,25 Werte');
    expect(wrapper.get('[data-test="month-link"]').attributes('href')).toBe('/month/2026-12');
  });

  it('vergleicht das Jahresmittel bisher mit dem Vorjahr', async () => {
    const wrapper = await render();
    const card = wrapper.get('[data-test="year-to-date"]');
    const rows = card.findAll('.figures > div');

    expect(card.get('h2').text()).toBe('Jahresmittel 2026 bisher');
    expect(rows[0]?.text()).toBe('Abgelesen10,5+0,5 °C gegenüber 2025');
    expect(rows[1]?.text()).toBe('NT5,2−1,3 °C gegenüber 2025');
    expect(rows[2]?.text()).toBe('HT–70 Werte');
  });

  it('zeigt die drei höchsten HT und die drei tiefsten NT', async () => {
    const wrapper = await render();
    const lists = wrapper.findAll('[data-test="records-card"] ol');

    expect(lists[0]?.findAll('li').map((item) => item.text())).toEqual([
      '20.08.201149,8 °C',
      '10.08.200349,3 °C',
      '25.07.201949,3 °C',
    ]);
    expect(lists[1]?.findAll('li').map((item) => item.text())).toEqual(['10.01.1985−21,1 °C']);
    expect(wrapper.get('[data-test="records-link"]').attributes('href')).toBe('/records');
  });

  it('zeigt Frost und Hitze der letzten zehn Jahre, neueste oben', async () => {
    vi.mocked(fetchFrostAndHeat).mockResolvedValue({
      ...frostAndHeat,
      years: [
        ...Array.from({ length: 12 }, (_, index) => frostYear(2014 + index)),
        { ...frostYear(2026), running: true },
      ],
    });
    const wrapper = await render();
    const rows = wrapper.get('[data-test="frost-card"] tbody').findAll('tr');

    expect(rows).toHaveLength(10);
    expect(rows[0]?.findAll('th, td').map((cell) => cell.text())).toEqual(['2026*', '3', '1']);
    expect(rows[9]?.get('th').text()).toBe('2017');
    expect(wrapper.get('[data-test="frost-link"]').attributes('href')).toBe('/frost');
  });

  it('meldet einen ausgefallenen Baustein und zeigt die übrigen', async () => {
    vi.mocked(fetchOverview).mockRejectedValue(new Error('offline'));
    const wrapper = await render();

    expect(wrapper.find('[data-test="overview-failed"]').exists()).toBe(true);
    expect(wrapper.find('[data-test="year-to-date"]').exists()).toBe(false);
    expect(wrapper.find('[data-test="records-card"]').exists()).toBe(true);
    expect(wrapper.get('[data-test="map-point"]').text()).toBe(
      'Auf das Diagramm tippen, um einzelne Werte zu sehen.',
    );
  });
});
