import { enableAutoUnmount, flushPromises, mount } from '@vue/test-utils';
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import { createMemoryHistory, createRouter } from 'vue-router';
import { fetchMonthOverYears } from '../src/api/periods';
import { routes } from '../src/router';
import MonthsView from '../src/views/MonthsView.vue';
import { monthOverYearsData } from './support/period-data';

import { showStation } from '../src/station-view';
vi.mock('../src/api/periods', async (original) => ({
  ...(await original<typeof import('../src/api/periods')>()),
  fetchMonthOverYears: vi.fn(),
}));
const handlers: ((event: unknown) => void)[] = [];
const chart = {
  setOption: vi.fn(),
  resize: vi.fn(),
  dispose: vi.fn(),
  on: (_name: string, handler: (event: unknown) => void) => handlers.push(handler),
};
vi.mock('../src/charts/echarts', () => ({ init: () => chart }));

async function render(month = '7') {
  const router = createRouter({ history: createMemoryHistory(), routes });
  await router.push(`/months/${month}`);
  const wrapper = mount(MonthsView, { props: { month }, global: { plugins: [router] } });
  await flushPromises();
  return { wrapper, router };
}

function rows(wrapper: Awaited<ReturnType<typeof render>>['wrapper'], test: string) {
  return wrapper
    .get(`[data-test="${test}"]`)
    .findAll('tbody tr')
    .map((row) => row.findAll('th, td').map((cell) => cell.text()));
}

async function point(wrapper: Awaited<ReturnType<typeof render>>['wrapper'], year: number) {
  handlers.forEach((handler) => handler({ axesInfo: [{ axisDim: 'x', value: year }] }));
  await flushPromises();
  return wrapper.get('[data-test="point"]').text();
}

describe('MonthsView', () => {
  enableAutoUnmount(afterEach);

  beforeEach(() => {
    vi.useFakeTimers({ toFake: ['Date'] });
    vi.setSystemTime(new Date('2027-07-14T09:00:00Z'));
    vi.mocked(fetchMonthOverYears).mockReset().mockResolvedValue(monthOverYearsData());
    chart.setOption.mockReset();
    handlers.length = 0;
    showStation.value = false;
  });

  afterEach(() => vi.useRealTimers());

  it('zeigt Kennzahlen über alle Einzelwerte und den üblichen Wert', async () => {
    const { wrapper } = await render();

    expect(fetchMonthOverYears).toHaveBeenCalledWith(expect.anything(), 7);
    expect(wrapper.get('h1').text()).toBe('Juli in allen Jahren');
    expect(rows(wrapper, 'summary')).toEqual([
      ['Mittel', '20,9'],
      ['Median', '22,0'],
      ['Tiefster Wert', '18,0'],
      ['Höchster Wert', '30,0'],
      ['Werte', '14'],
      ['Mittel 1996–2025', '20,0'],
    ]);
  });

  it('listet die Rangliste und nennt, wer fehlt', async () => {
    const { wrapper } = await render();

    expect(rows(wrapper, 'ranking')).toEqual([
      ['1.', '2024', '22,0', '6', '›'],
      ['2.', '2026', '18,1', '6', '›'],
    ]);
    expect(wrapper.get('[data-test="ranking"] a').attributes('href')).toBe('/month/2024-07');
    expect(wrapper.get('[data-test="left-out"]').text()).toBe(
      'Nicht in der Rangliste: 2025 (nur 2 Werte), 2027 (läuft noch).',
    );
  });

  it('zeigt ohne Rangliste einen Hinweis', async () => {
    const { wrapper } = await render();
    await wrapper.get('[data-test="field-min"]').trigger('click');
    await flushPromises();

    expect(wrapper.get('[data-test="ranking"]').text()).toBe('Noch kein vollständiger Zeitraum.');
  });

  it('zeichnet die Monatsmittel mit dem üblichen Wert', async () => {
    await render();
    const option = chart.setOption.mock.lastCall?.[0];

    expect(option.series[0].data.map((entry: { value: number[] }) => entry.value)).toEqual([
      [2024, 22],
      [2025, 28],
      [2026, 18.125],
      [2027, 25],
    ]);
    expect(option.series[0].markLine.data[1].yAxis).toBeCloseTo(20.04);
  });

  it('beschreibt den angetippten Punkt', async () => {
    const { wrapper } = await render();

    expect(await point(wrapper, 2026)).toBe('Juli 2026: Mittel 18,1 °C aus 6 Werten');
    expect(await point(wrapper, 1990)).toContain('tippen');
  });

  it('blendet auf Wunsch die Wetterstation über dieselben Stichtage ein', async () => {
    const data = monthOverYearsData();
    data.station = { station_id: '00042', station_name: 'Musterstadt-Süd' };
    data.current.years = data.current.years.map((entry) => ({
      ...entry,
      station_mean_tenths: entry.year === 2026 ? 170.25 : null,
      station_n: entry.year === 2026 ? 6 : 0,
    }));
    vi.mocked(fetchMonthOverYears).mockResolvedValue(data);
    const { wrapper } = await render();

    expect(wrapper.find('[data-test="station-help"]').exists()).toBe(false);
    await wrapper.get('[data-test="show-station"]').setValue(true);
    await flushPromises();

    const option = chart.setOption.mock.lastCall?.[0];
    expect(option.legend.data).toEqual(['Abgelesen', 'Wetterstation Musterstadt-Süd']);
    expect(option.series[1].data).toEqual([
      [2024, null],
      [2025, null],
      [2026, 17.025],
      [2027, null],
    ]);
    expect(await point(wrapper, 2026)).toBe(
      'Juli 2026: Mittel 18,1 °C aus 6 Werten · Station 17,0 °C',
    );
    expect(await point(wrapper, 2025)).toContain('· Station –');
  });

  it('nennt ein Jahr ohne Mittel', async () => {
    const data = monthOverYearsData();
    data.current.years[0] = { ...data.current.years[0], mean_tenths: null } as never;
    vi.mocked(fetchMonthOverYears).mockResolvedValue(data);
    const { wrapper } = await render();

    expect(await point(wrapper, 2024)).toBe('2024: keine Werte');
  });

  it('wechselt den Monat über die Auswahl', async () => {
    const { wrapper, router } = await render();
    await wrapper.get('[data-test="month"]').setValue('12');
    await flushPromises();

    expect(router.currentRoute.value.fullPath).toBe('/months/12');
    await wrapper.setProps({ month: '12' });
    await flushPromises();
    expect(fetchMonthOverYears).toHaveBeenLastCalledWith(expect.anything(), 12);
    expect(wrapper.get('h1').text()).toBe('Dezember in allen Jahren');
  });

  it('meldet fehlende Verbindung', async () => {
    vi.mocked(fetchMonthOverYears).mockRejectedValue(new Error('offline'));
    const { wrapper } = await render();

    expect(wrapper.get('[role="alert"]').text()).toContain('Verbindung');
  });
});
