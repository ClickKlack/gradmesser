import { enableAutoUnmount, flushPromises, mount } from '@vue/test-utils';
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import { createMemoryHistory, createRouter } from 'vue-router';
import { fetchYearComparison } from '../src/api/comparison';
import { routes } from '../src/router';
import CompareYearsView from '../src/views/CompareYearsView.vue';
import { yearComparisonData } from './support/comparison-data';

vi.mock('../src/api/comparison', async (original) => ({
  ...(await original<typeof import('../src/api/comparison')>()),
  fetchYearComparison: vi.fn(),
}));
const handlers: ((event: unknown) => void)[] = [];
const chart = {
  setOption: vi.fn(),
  resize: vi.fn(),
  dispose: vi.fn(),
  on: (_name: string, handler: (event: unknown) => void) => handlers.push(handler),
};
vi.mock('../src/charts/echarts', () => ({ init: () => chart }));

let wide = true;

async function render(path = '/compare/years?years=2027,2026') {
  const router = createRouter({ history: createMemoryHistory(), routes });
  await router.push(path);
  const wrapper = mount(CompareYearsView, { global: { plugins: [router] } });
  await flushPromises();
  return { wrapper, router };
}

type Wrapper = Awaited<ReturnType<typeof render>>['wrapper'];

function rows(wrapper: Wrapper) {
  return wrapper
    .get('[data-test="table"]')
    .findAll('tbody tr')
    .map((row) => row.findAll('th, td').map((cell) => cell.text()));
}

describe('CompareYearsView', () => {
  enableAutoUnmount(afterEach);

  beforeEach(() => {
    vi.useFakeTimers({ toFake: ['Date'] });
    vi.setSystemTime(new Date('2027-03-14T09:00:00Z'));
    wide = true;
    vi.stubGlobal('matchMedia', (query: string) => ({
      matches: wide && query === '(min-width: 62.5rem)',
      addEventListener: vi.fn(),
      removeEventListener: vi.fn(),
    }));
    vi.mocked(fetchYearComparison).mockReset().mockResolvedValue(yearComparisonData());
    chart.setOption.mockReset();
    handlers.length = 0;
  });

  afterEach(() => {
    vi.useRealTimers();
    vi.unstubAllGlobals();
  });

  it('zeigt Monatsmittel und Differenz zum ersten Jahr', async () => {
    const { wrapper } = await render();
    const table = rows(wrapper);

    expect(fetchYearComparison).toHaveBeenCalledWith(expect.anything(), [2027, 2026]);
    expect(wrapper.get('h1').text()).toBe('Jahre vergleichen');
    expect(wrapper.findAll('[data-test="table"] thead th').map((cell) => cell.text())).toEqual([
      'Monat',
      '2027',
      '2026',
      '2026 − 2027',
    ]);
    expect(table[0]).toEqual(['Januar', '\u22121,5', '2,0', '–']);
    expect(table[2]).toEqual(['März', '5,3', '4,0', '+1,3']);
    expect(table[12]).toEqual(['Jahr', '3,0', '9,6', '\u22126,5']);
  });

  it('setzt unvollständige und laufende Monate schräg', async () => {
    const { wrapper } = await render();
    const march = wrapper.get('[data-test="table"]').findAll('tbody tr')[2];

    expect(march?.findAll('td.unreliable').map((cell) => cell.text())).toEqual(['5,3']);
  });

  it('fällt ohne gültige Jahre auf dieses und das vorige Jahr zurück', async () => {
    await render('/compare/years?years=2026,abc');

    expect(fetchYearComparison).toHaveBeenCalledWith(expect.anything(), [2027, 2026]);
  });

  it('lässt doppelte und unmögliche Jahre weg', async () => {
    await render('/compare/years?years=2020,2020,1950,2030,2010');

    expect(fetchYearComparison).toHaveBeenCalledWith(expect.anything(), [2020, 2010]);
  });

  it('fügt am Desktop bis zu fünf Jahre hinzu und entfernt wieder', async () => {
    const { wrapper, router } = await render();
    await wrapper.get('[data-test="add"]').trigger('click');
    await flushPromises();

    expect(router.currentRoute.value.query.years).toBe('2027,2026,2025');
    await wrapper.get('[data-test="remove-0"]').trigger('click');
    await flushPromises();
    expect(router.currentRoute.value.query.years).toBe('2026,2025');

    await router.replace('/compare/years?years=2027,2026,2025,2024,2023');
    await flushPromises();
    expect(wrapper.find('[data-test="add"]').exists()).toBe(false);
  });

  it('tauscht ein schon gewähltes Jahr statt es doppelt zu nehmen', async () => {
    const { wrapper, router } = await render();
    await wrapper.get('[data-test="year-0"]').setValue('2026');
    await flushPromises();

    expect(router.currentRoute.value.query.years).toBe('2026,2027');
  });

  it('wechselt ein Jahr', async () => {
    const { wrapper, router } = await render();
    await wrapper.get('[data-test="year-1"]').setValue('1979');
    await flushPromises();

    expect(router.currentRoute.value.query.years).toBe('2027,1979');
    expect(fetchYearComparison).toHaveBeenLastCalledWith(expect.anything(), [2027, 1979]);
  });

  it('erlaubt am Handy nur zwei Jahre', async () => {
    wide = false;
    const { wrapper } = await render('/compare/years?years=2027,2026,2025');

    expect(fetchYearComparison).toHaveBeenCalledWith(expect.anything(), [2027, 2026]);
    expect(wrapper.find('[data-test="add"]').exists()).toBe(false);
    expect(wrapper.find('[data-test="remove-0"]').exists()).toBe(false);
  });

  it('zeichnet je Jahr eine Linie und beschreibt den Punkt', async () => {
    const { wrapper } = await render();
    const option = chart.setOption.mock.lastCall?.[0];

    expect(option.series.map((series: { name: string }) => series.name)).toEqual(['2027', '2026']);
    expect(option.series[1].data[2]).toBe(4);
    handlers.forEach((handler) => handler({ axesInfo: [{ axisDim: 'x', value: 2 }] }));
    await flushPromises();
    expect(wrapper.get('[data-test="point"]').text()).toBe('März: 2027 5,3 °C, 2026 4,0 °C');
    handlers.forEach((handler) => handler({ axesInfo: [{ axisDim: 'x', value: 20 }] }));
    await flushPromises();
    expect(wrapper.get('[data-test="point"]').text()).toContain('tippen');
  });

  it('meldet fehlende Verbindung', async () => {
    vi.mocked(fetchYearComparison).mockRejectedValue(new Error('offline'));
    const { wrapper } = await render();

    expect(wrapper.get('[role="alert"]').text()).toContain('Verbindung');
  });
});
