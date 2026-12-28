import { enableAutoUnmount, flushPromises, mount } from '@vue/test-utils';
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import { createMemoryHistory, createRouter } from 'vue-router';
import { fetchMonthStatistics } from '../src/api/statistics';
import { routes } from '../src/router';
import MonthView from '../src/views/MonthView.vue';
import { showStation } from '../src/station-view';
import { month } from './support/statistics-data';

vi.mock('../src/api/statistics', async (original) => ({
  ...(await original<typeof import('../src/api/statistics')>()),
  fetchMonthStatistics: vi.fn(),
}));
const handlers: ((event: unknown) => void)[] = [];
const chart = {
  setOption: vi.fn(),
  resize: vi.fn(),
  dispose: vi.fn(),
  on: (_name: string, handler: (event: unknown) => void) => handlers.push(handler),
};
vi.mock('../src/charts/echarts', () => ({ init: () => chart }));

async function render(value = '2026-12') {
  const router = createRouter({ history: createMemoryHistory(), routes });
  await router.push(`/month/${value}`);
  const wrapper = mount(MonthView, { props: { month: value }, global: { plugins: [router] } });
  await flushPromises();
  return { wrapper, router };
}

function cells(row?: { findAll(selector: string): { text(): string }[] }) {
  return row?.findAll('th, td').map((cell) => cell.text()) ?? [];
}

describe('MonthView', () => {
  enableAutoUnmount(afterEach);

  beforeEach(() => {
    vi.useFakeTimers({ toFake: ['Date'] });
    vi.setSystemTime(new Date('2026-12-26T09:00:00Z'));
    vi.mocked(fetchMonthStatistics).mockReset().mockResolvedValue(month);
    chart.setOption.mockReset();
    handlers.length = 0;
    showStation.value = false;
  });

  afterEach(() => vi.useRealTimers());

  it('zeigt Kennzahlen mit Vorjahr, Üblichem und Abweichung', async () => {
    const { wrapper } = await render();
    const rows = wrapper.get('[data-test="summary"]').findAll('tbody tr').map(cells);

    expect(fetchMonthStatistics).toHaveBeenCalledWith(expect.anything(), 2026, 12);
    expect(wrapper.get('h1').text()).toBe('Dezember 2026');
    expect(rows[0]).toEqual(['Mittel', '1,2', '1,2', '1,2']);
    expect(rows[2]).toEqual(['Tiefster Wert', '\u22123,7', '\u22123,7', '\u22123,7']);
    expect(rows[4]).toEqual(['Anzahl Werte', '5', '2', '5']);
    expect(rows[5]).toEqual(['Abweichung vom Üblichen', '+1,2', '\u00b10,0', '–']);
    expect(rows[6]).toEqual(['Mittel 2025', '2,0', '2,0', '2,0']);
    expect(rows[7]).toEqual(['Üblich 1996–2025', '\u22120,6', '\u22120,6', '\u22120,6']);
    expect(wrapper.findAll('[data-test="unreliable"]').map((line) => line.text())).toEqual([
      'NT: nur 2 Werte, für den Monat nicht belastbar.',
    ]);
    expect(wrapper.find('[data-test="running"]').exists()).toBe(false);
  });

  it('listet die Stichtage mit Vorjahr und Üblichem und führt zum Stichtag', async () => {
    const { wrapper } = await render();
    const rows = wrapper.get('[data-test="slots"]').findAll('tbody tr');

    expect(cells(rows[0])).toEqual(['5.12.', '1,0', '1,5', '1,3', '›']);
    expect(cells(rows[1])).toEqual(['10.12.', '–', '1,5', '1,3', '›']);
    expect(rows[5]?.get('a').attributes('href')).toBe('/day/2026-12-31');
  });

  it('zeichnet den Monat und zeigt den angetippten Stichtag darunter', async () => {
    const { wrapper } = await render();

    expect(chart.setOption.mock.lastCall?.[0].xAxis.data[0]).toBe('5.12.');
    expect(wrapper.get('[data-test="point"]').text()).toBe(
      'Auf das Diagramm tippen, um einzelne Werte zu sehen.',
    );
    handlers.forEach((handler) => handler({ axesInfo: [{ axisDim: 'x', value: 0 }] }));
    await flushPromises();
    expect(wrapper.get('[data-test="point"]').text()).toBe('5. Dezember: 1,0 °C, üblich 1,3 °C');

    handlers.forEach((handler) => handler({ axesInfo: [{ axisDim: 'x', value: 2 }] }));
    await flushPromises();
    expect(wrapper.get('[data-test="point"]').text()).toBe('15. Dezember: 3,0 °C, üblich –');
  });

  it('bietet ohne Station keinen Schalter an', async () => {
    const { wrapper } = await render();

    expect(wrapper.find('[data-test="station-toggle"]').exists()).toBe(false);
  });

  it('blendet auf Wunsch die Wetterstation ein', async () => {
    vi.mocked(fetchMonthStatistics).mockResolvedValue({
      ...month,
      station: { station_id: '00042', station_name: 'Musterstadt-Süd' },
      slots: month.slots.map((slot) => ({
        ...slot,
        station_current_tenths: slot.slot === 1 ? 4 : null,
        station_min_tenths: null,
        station_max_tenths: null,
      })),
    });
    const { wrapper } = await render();

    expect(chart.setOption.mock.lastCall?.[0].series).toHaveLength(2);
    expect(wrapper.find('[data-test="station-column"]').exists()).toBe(false);

    await wrapper.get('[data-test="show-station"]').setValue(true);
    await flushPromises();

    const option = chart.setOption.mock.lastCall?.[0];
    expect(option.legend.data[2]).toBe('Wetterstation Musterstadt-Süd');
    expect(option.series[2].data.slice(0, 2)).toEqual([0.4, null]);
    expect(wrapper.get('[data-test="station-column"]').text()).toBe('Station');
    const first = wrapper.get('[data-test="slots"]').findAll('tbody tr')[0];
    expect(cells(first)).toEqual(['5.12.', '1,0', '1,5', '1,3', '0,4', '›']);
    handlers.forEach((handler) => handler({ axesInfo: [{ axisDim: 'x', value: 1 }] }));
    await flushPromises();
    expect(wrapper.get('[data-test="point"]').text()).toBe(
      '10. Dezember: –, üblich 1,3 °C · Station –',
    );
  });

  it('wechselt die Messgröße in Diagramm und Tabelle', async () => {
    const { wrapper } = await render();

    await wrapper.get('[data-test="field-max"]').trigger('click');

    expect(chart.setOption.mock.lastCall?.[0].series[0].color).toBe('#8a3600');
    expect(cells(wrapper.get('[data-test="slots"] tbody tr')).slice(1, 4)).toEqual([
      '4,0',
      '3,0',
      '3,5',
    ]);
  });

  it('blättert und führt zum Jahr, aber nicht in die Zukunft', async () => {
    vi.mocked(fetchMonthStatistics).mockResolvedValue({ ...month, running: true });
    const { wrapper } = await render();

    expect(wrapper.get('[data-test="running"]').text()).toBe('Der Monat läuft noch.');
    expect(wrapper.get('[data-test="earlier"]').attributes('href')).toBe('/month/2026-11');
    expect(wrapper.find('[data-test="later"]').exists()).toBe(false);
    expect(wrapper.get('[data-test="open-year"]').attributes('href')).toBe('/year/2026');

    await wrapper.setProps({ month: '1979-01' });
    await flushPromises();
    expect(fetchMonthStatistics).toHaveBeenLastCalledWith(expect.anything(), 1979, 1);
    expect(wrapper.find('[data-test="earlier"]').exists()).toBe(false);
    expect(wrapper.get('[data-test="later"]').attributes('href')).toBe('/month/1979-02');
  });

  it('meldet, wenn der Server nicht antwortet', async () => {
    vi.mocked(fetchMonthStatistics).mockRejectedValue(new Error('offline'));
    const { wrapper } = await render();

    expect(wrapper.find('[role="alert"]').exists()).toBe(true);
    expect(wrapper.find('[data-test="summary"]').exists()).toBe(false);
  });
});
