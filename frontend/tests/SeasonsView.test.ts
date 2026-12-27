import { enableAutoUnmount, flushPromises, mount } from '@vue/test-utils';
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import { createMemoryHistory, createRouter } from 'vue-router';
import { fetchSeasons } from '../src/api/periods';
import { routes } from '../src/router';
import SeasonsView from '../src/views/SeasonsView.vue';
import { seasonData } from './support/period-data';

vi.mock('../src/api/periods', async (original) => ({
  ...(await original<typeof import('../src/api/periods')>()),
  fetchSeasons: vi.fn(),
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
  await router.push('/seasons');
  const wrapper = mount(SeasonsView, { global: { plugins: [router] } });
  await flushPromises();
  return wrapper;
}

describe('SeasonsView', () => {
  enableAutoUnmount(afterEach);

  beforeEach(() => {
    vi.mocked(fetchSeasons).mockReset().mockResolvedValue(seasonData());
    handlers.length = 0;
  });

  it('beginnt mit dem Winter und zeigt Rangliste mit Abweichung', async () => {
    const wrapper = await render();

    expect(wrapper.get('h1').text()).toBe('Jahreszeiten');
    expect(wrapper.get('[data-test="usual"]').text()).toBe(
      'Üblich im Winter 1996–2025: \u22121,1 °C',
    );
    expect(
      wrapper
        .get('[data-test="ranking"]')
        .findAll('tbody tr')
        .map((row) => row.findAll('th, td').map((cell) => cell.text())),
    ).toEqual([['1.', '2024', '22,0', '\u22121,2', '6', '›']]);
    expect(wrapper.get('[data-test="ranking"] a').attributes('href')).toBe('/year/2024');
    expect(wrapper.get('[data-test="rules"]').text()).toContain('ab 15 von 18 Ablesungen');
    expect(wrapper.get('[data-test="left-out"]').text()).toContain('2027 (läuft noch)');
  });

  it('wechselt die Jahreszeit', async () => {
    const wrapper = await render();
    await wrapper.get('[data-test="season-summer"]').trigger('click');
    await flushPromises();

    expect(wrapper.get('[data-test="usual"]').text()).toContain('Üblich im Sommer');
    expect(wrapper.get('[data-test="ranking"] tbody td:nth-of-type(3)').text()).toBe('+1,4');
  });

  it('beschreibt den angetippten Punkt mit der Jahreszeit', async () => {
    const wrapper = await render();
    handlers.forEach((handler) => handler({ axesInfo: [{ axisDim: 'x', value: 2026 }] }));
    await flushPromises();

    expect(wrapper.get('[data-test="point"]').text()).toBe(
      'Winter 2026: Mittel 18,1 °C aus 6 Werten',
    );
  });

  it('nennt ein Jahr ohne Mittel und kennt unbekannte Punkte nicht', async () => {
    const data = seasonData();
    data.seasons.winter.current.years[1] = {
      ...data.seasons.winter.current.years[1],
      mean_tenths: null,
    } as never;
    vi.mocked(fetchSeasons).mockResolvedValue(data);
    const wrapper = await render();
    handlers.forEach((handler) => handler({ axesInfo: [{ axisDim: 'x', value: 2025 }] }));
    await flushPromises();
    expect(wrapper.get('[data-test="point"]').text()).toBe('2025: keine Werte');

    handlers.forEach((handler) => handler({ axesInfo: [{ axisDim: 'x', value: 1900 }] }));
    await flushPromises();
    expect(wrapper.get('[data-test="point"]').text()).toContain('tippen');
  });

  it('meldet fehlende Verbindung', async () => {
    vi.mocked(fetchSeasons).mockRejectedValue(new Error('offline'));
    const wrapper = await render();

    expect(wrapper.get('[role="alert"]').text()).toContain('Verbindung');
  });
});
