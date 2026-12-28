import { enableAutoUnmount } from '@vue/test-utils';
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import { defineComponent, h } from 'vue';
import { fetchDueStatus, type DueStatus } from '../src/api/due';
import { fetchReadings } from '../src/api/history';
import { fetchRanges } from '../src/api/ranges';
import { fetchStatus } from '../src/api/status';
import { fetchCurrentWeather } from '../src/api/current-weather';
import HomeView from '../src/views/HomeView.vue';
import { mountWithRouter } from './support/mountWithRouter';
import { settle } from './support/settle';

vi.mock('../src/api/status', () => ({ fetchStatus: vi.fn() }));
vi.mock('../src/api/current-weather', () => ({ fetchCurrentWeather: vi.fn() }));
vi.mock('../src/api/due', async (importOriginal) => ({
  ...(await importOriginal<typeof import('../src/api/due')>()),
  fetchDueStatus: vi.fn(),
}));
vi.mock('../src/api/history', async (importOriginal) => ({
  ...(await importOriginal<typeof import('../src/api/history')>()),
  fetchReadings: vi.fn(),
}));
vi.mock('../src/api/ranges', async (importOriginal) => ({
  ...(await importOriginal<typeof import('../src/api/ranges')>()),
  fetchRanges: vi.fn(),
}));
// Die Übersicht selbst prüft DesktopOverview.test.ts; hier zählt nur, was hineinkommt.
vi.mock('../src/components/DesktopOverview.vue', () => ({
  default: defineComponent({
    props: { weather: { type: Object, default: null } },
    setup:
      (props, { slots }) =>
      () =>
        h(
          'div',
          {
            class: 'desktop-overview',
            'data-weather': props.weather === null ? 'none' : JSON.stringify(props.weather),
          },
          slots.default?.(),
        ),
  }),
}));

const due: DueStatus = {
  today: '2026-12-20',
  target_time: '17:00',
  open: { reading_date: '2026-12-20', state: 'today', window_end: '2026-12-22' },
  missed: [],
  next: '2026-12-25',
  last_reading: null,
  recorded: [],
};

describe('Startseite am Desktop', () => {
  enableAutoUnmount(afterEach);

  beforeEach(() => {
    vi.useFakeTimers({ toFake: ['setInterval', 'clearInterval', 'Date'] });
    vi.setSystemTime(new Date('2026-12-20T14:55:00Z'));
    vi.stubGlobal('matchMedia', () => ({
      matches: true,
      addEventListener: vi.fn(),
      removeEventListener: vi.fn(),
    }));
    vi.mocked(fetchDueStatus).mockReset().mockResolvedValue(due);
    vi.mocked(fetchCurrentWeather).mockReset().mockResolvedValue(null);
    vi.mocked(fetchRanges).mockReset().mockResolvedValue([]);
    vi.mocked(fetchReadings).mockReset().mockResolvedValue([]);
    vi.mocked(fetchStatus).mockReset().mockResolvedValue({
      version: '0.1.0',
      build_date: '2026-12-26',
      commit: 'abc1234',
      repository_url: null,
      updating: false,
    });
  });

  afterEach(() => {
    vi.useRealTimers();
    vi.unstubAllGlobals();
  });

  it('zeigt die Übersicht mit dem Ablesestatus unter „Aktuelles“', async () => {
    const { wrapper } = await mountWithRouter(HomeView);
    await settle();

    expect(wrapper.classes()).toContain('page--wide');
    const overview = wrapper.get('.desktop-overview');
    expect(overview.find('[data-test="due-today"]').exists()).toBe(true);
    expect(overview.get('a.button--primary').attributes('href')).toBe('/capture/2026-12-20');
  });

  it('gibt das Wetter an die Übersicht weiter statt es unter „Aktuelles“ zu zeigen', async () => {
    const weather = {
      station_name: 'Musterstadt-Süd',
      temperature: { tenths: 64, measured_at: '2026-12-20T14:50:00Z' },
      period: null,
      weather: null,
    };
    vi.mocked(fetchCurrentWeather).mockResolvedValue(weather);
    const { wrapper } = await mountWithRouter(HomeView);
    await settle();

    expect(wrapper.get('.desktop-overview').attributes('data-weather')).toBe(
      JSON.stringify(weather),
    );
    expect(wrapper.find('[data-test="current-weather"]').exists()).toBe(false);
  });

  it('lässt weg, was die Navigation links schon bietet', async () => {
    const { wrapper } = await mountWithRouter(HomeView);
    await settle();

    expect(wrapper.find('[data-test="history"]').exists()).toBe(false);
    expect(wrapper.find('[data-test="analysis"]').exists()).toBe(false);
    expect(wrapper.text()).not.toContain('Version 0.1.0');
  });

  it('meldet weiter, wenn der Server nicht erreichbar ist', async () => {
    vi.mocked(fetchStatus).mockRejectedValue(new Error('offline'));
    const { wrapper } = await mountWithRouter(HomeView);
    await settle();

    expect(wrapper.find('.version [role="alert"]').exists()).toBe(true);
  });
});
