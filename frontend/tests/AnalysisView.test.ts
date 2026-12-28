import { enableAutoUnmount, flushPromises, mount } from '@vue/test-utils';
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import { createMemoryHistory, createRouter } from 'vue-router';
import { routes } from '../src/router';
import AnalysisView from '../src/views/AnalysisView.vue';
import MoreAnalysisView from '../src/views/MoreAnalysisView.vue';

let wide = false;

async function render(component = AnalysisView) {
  const router = createRouter({ history: createMemoryHistory(), routes });
  await router.push('/analysis');
  const wrapper = mount(component, { global: { plugins: [router] } });
  await flushPromises();
  return wrapper;
}

describe('AnalysisView', () => {
  enableAutoUnmount(afterEach);

  beforeEach(() => {
    vi.useFakeTimers({ toFake: ['Date'] });
    wide = false;
    vi.stubGlobal('matchMedia', (query: string) => ({
      matches: wide && query === '(min-width: 62.5rem)',
      addEventListener: vi.fn(),
      removeEventListener: vi.fn(),
    }));
  });

  afterEach(() => {
    vi.useRealTimers();
    vi.unstubAllGlobals();
  });

  it('zeigt am Handy fünf große Knöpfe und „Mehr Auswertungen“', async () => {
    vi.setSystemTime(new Date('2026-12-26T09:00:00Z'));
    const wrapper = await render();
    const links = wrapper
      .findAll('.analysis-links a')
      .map((link) => [link.text(), link.attributes('href')]);

    expect(wrapper.get('h1').text()).toBe('Auswertung');
    expect(links).toEqual([
      ['Ein Tag', '/history'],
      ['Dieser Monat', '/month/2026-12'],
      ['Dieses Jahr', '/year/2026'],
      ['Rekorde', '/records'],
      ['Frost und Hitze', '/frost'],
    ]);
    expect(wrapper.get('[data-test="more"]').attributes('href')).toBe('/analysis/more');
    expect(wrapper.get('[data-test="export"]').text()).toBe('Daten exportieren');
    expect(wrapper.get('[data-test="export"]').attributes('href')).toBe('/export');
  });

  it('setzt vor jeden Knopf ein passendes Symbol', async () => {
    wide = true;
    vi.setSystemTime(new Date('2026-12-26T09:00:00Z'));
    const wrapper = await render();
    const icons = wrapper.findAll('a.button svg').map((icon) => icon.attributes('data-icon'));

    expect(icons).toEqual(['day', 'month', 'year', 'records', 'frost', 'tables', 'more', 'export']);
  });

  it('setzt auch unter „Mehr Auswertungen“ vor jeden Knopf ein Symbol', async () => {
    wide = true;
    vi.setSystemTime(new Date('2026-12-26T09:00:00Z'));
    const wrapper = await render(MoreAnalysisView);
    const links = wrapper.findAll('.more-links a');

    expect(links.map((link) => link.get('svg').attributes('data-icon'))).toEqual([
      'tables',
      'months',
      'compare-years',
      'compare-periods',
      'seasons',
      'decades',
      'trend',
      'station',
      'completeness',
      'heatmap',
      'distribution',
      'export',
    ]);
    expect(links.every((link) => link.get('svg').element.childElementCount > 0)).toBe(true);
    expect(wrapper.get('[data-test="station"]').attributes('href')).toBe('/station/2026');
  });

  it('führt am Desktop auch direkt zu den Zahlentabellen', async () => {
    wide = true;
    vi.setSystemTime(new Date('2026-12-26T09:00:00Z'));
    const wrapper = await render();

    expect(wrapper.get('[data-test="tables"]').attributes('href')).toBe('/tables');
  });

  it('nimmt beim Jahreswechsel den Tag in Berlin', async () => {
    vi.setSystemTime(new Date('2026-12-31T23:30:00Z'));
    const wrapper = await render();

    expect(wrapper.get('[data-test="this-month"]').attributes('href')).toBe('/month/2027-01');
    expect(wrapper.get('[data-test="this-year"]').attributes('href')).toBe('/year/2027');
  });

  it('listet unter „Mehr Auswertungen“ Zahlentabellen und Trend, am Handy ohne Vollständigkeit', async () => {
    const wrapper = await render(MoreAnalysisView);

    expect(wrapper.get('h1').text()).toBe('Mehr Auswertungen');
    expect(wrapper.get('[data-test="tables"]').attributes('href')).toBe('/tables');
    expect(wrapper.get('[data-test="trend"]').attributes('href')).toBe('/trend');
    expect(wrapper.get('[data-test="seasons"]').attributes('href')).toBe('/seasons');
    expect(wrapper.get('[data-test="compare-years"]').attributes('href')).toBe('/compare/years');
    expect(wrapper.get('[data-test="compare-periods"]').attributes('href')).toBe(
      '/compare/periods',
    );
    expect(wrapper.get('[data-test="decades"]').attributes('href')).toBe('/decades');
    expect(wrapper.find('[data-test="completeness"]').exists()).toBe(false);
    expect(wrapper.find('[data-test="heatmap"]').exists()).toBe(false);
    expect(wrapper.find('[data-test="distribution"]').exists()).toBe(false);
  });

  it('führt zum laufenden Monat über die Jahre', async () => {
    vi.setSystemTime(new Date('2026-07-31T22:30:00Z'));
    const wrapper = await render(MoreAnalysisView);

    expect(wrapper.get('[data-test="months"]').attributes('href')).toBe('/months/8');
  });

  it('bietet am Desktop auch Vollständigkeit, Heatmap und Verteilung', async () => {
    wide = true;
    const wrapper = await render(MoreAnalysisView);

    expect(wrapper.get('[data-test="completeness"]').attributes('href')).toBe('/completeness');
    expect(wrapper.get('[data-test="heatmap"]').attributes('href')).toBe('/heatmap');
    expect(wrapper.get('[data-test="distribution"]').attributes('href')).toBe('/distribution');
  });
});
