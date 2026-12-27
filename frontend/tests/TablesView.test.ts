import { enableAutoUnmount, flushPromises, mount, type VueWrapper } from '@vue/test-utils';
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import { createMemoryHistory, createRouter } from 'vue-router';
import { fetchDayTable, fetchMonthTable, fetchYearTable } from '../src/api/tables';
import { routes } from '../src/router';
import { forgetRememberedCell } from '../src/table-grid';
import TablesView from '../src/views/TablesView.vue';
import { dayTable, monthTable, yearTable } from './support/table-data';

vi.mock('../src/api/tables', async (original) => ({
  ...(await original<typeof import('../src/api/tables')>()),
  fetchMonthTable: vi.fn(),
  fetchDayTable: vi.fn(),
  fetchYearTable: vi.fn(),
}));

let wide = true;
const writeText = vi.fn();

async function render() {
  const router = createRouter({ history: createMemoryHistory(), routes });
  await router.push('/tables');
  const wrapper = mount(TablesView, { global: { plugins: [router] }, attachTo: document.body });
  await flushPromises();
  return { wrapper, router };
}

function cellAt(wrapper: VueWrapper, row: number, col: number) {
  return wrapper.get(`[data-cell="${row}-${col}"]`);
}

function line(wrapper: VueWrapper): string {
  return wrapper.get('[data-test="table-line"]').text();
}

describe('TablesView', () => {
  enableAutoUnmount(afterEach);

  beforeEach(() => {
    vi.useFakeTimers({ toFake: ['Date'] });
    vi.setSystemTime(new Date('2026-12-26T09:00:00Z'));
    localStorage.clear();
    forgetRememberedCell();
    wide = true;
    vi.stubGlobal('matchMedia', (query: string) => ({
      matches: wide && query === '(min-width: 62.5rem)',
      addEventListener: vi.fn(),
      removeEventListener: vi.fn(),
    }));
    writeText.mockReset().mockResolvedValue(undefined);
    Object.defineProperty(navigator, 'clipboard', { value: { writeText }, configurable: true });
    vi.mocked(fetchMonthTable).mockReset().mockResolvedValue(monthTable);
    vi.mocked(fetchDayTable).mockReset().mockResolvedValue(dayTable);
    vi.mocked(fetchYearTable).mockReset().mockResolvedValue(yearTable);
  });

  afterEach(() => {
    vi.useRealTimers();
    vi.unstubAllGlobals();
  });

  it('lädt T1 über alle Jahre und zeigt Monate, Jahr, Gesamt und Üblich', async () => {
    const { wrapper } = await render();
    const header = wrapper.findAll('thead th').map((cell) => cell.text());
    const rows = wrapper.findAll('tbody tr');

    expect(fetchMonthTable).toHaveBeenCalledTimes(1);
    expect(fetchMonthTable).toHaveBeenCalledWith(expect.anything(), {
      metric: 'current',
      statistic: 'mean',
      from: 1979,
      to: 2026,
    });
    expect(header).toEqual(['Monat', '2024', '2025', '2026*', 'Gesamt', 'Üblich']);
    expect(rows).toHaveLength(13);
    expect(rows[0]?.findAll('th, td').map((cell) => cell.text())).toEqual([
      'Jan',
      '22,4',
      '25,2',
      '',
      '23,0',
      '21,9',
    ]);
    expect(rows[12]?.findAll('th, td').map((cell) => cell.text())).toEqual([
      'Jahr',
      '10,1',
      '\u22120,6',
      '',
      '5,0',
      '9,5',
    ]);
    expect(rows[12]?.classes()).toContain('has-separator');
    expect(line(wrapper)).toBe('Auf eine Zelle zeigen oder mit den Pfeiltasten wählen.');
    expect(wrapper.text()).toContain('* 2026 läuft noch.');
  });

  it('hebt wärmstes und kältestes Jahr hervor und setzt Unsicheres schräg', async () => {
    const { wrapper } = await render();

    expect(cellAt(wrapper, 0, 0).classes()).toContain('coldest');
    expect(cellAt(wrapper, 0, 1).classes()).toContain('warmest');
    expect(cellAt(wrapper, 11, 2).classes()).toContain('unreliable');
    expect(cellAt(wrapper, 11, 2).text()).toBe('1,2');
    expect(cellAt(wrapper, 0, 0).attributes('style')).toBeUndefined();
  });

  it('beschreibt die gezeigte Zelle in der festen Zeile', async () => {
    const { wrapper } = await render();

    await cellAt(wrapper, 6, 0).trigger('mouseenter');
    expect(line(wrapper)).toBe('Juli 2024: Durchschnitt 22,4 °C aus 6 Ablesungen, üblich 21,9 °C');
    expect(cellAt(wrapper, 6, 0).classes()).toContain('is-active');
    expect(cellAt(wrapper, 6, 1).classes()).toContain('is-cross');

    await cellAt(wrapper, 0, 2).trigger('mouseenter');
    expect(line(wrapper)).toBe('Januar 2026: kein Wert');

    await cellAt(wrapper, 12, 3).trigger('mouseenter');
    expect(line(wrapper)).toBe('Jahr, Gesamt 2024–2026: 5,0 °C aus 150 Ablesungen');

    await cellAt(wrapper, 0, 4).trigger('focus');
    expect(line(wrapper)).toBe('Januar, üblich 1996–2025: 21,9 °C aus 180 Ablesungen');
  });

  it('wandert mit den Pfeiltasten und bleibt am Rand stehen', async () => {
    const { wrapper } = await render();

    await cellAt(wrapper, 0, 0).trigger('focus');
    await cellAt(wrapper, 0, 0).trigger('keydown', { key: 'ArrowUp' });
    await cellAt(wrapper, 0, 0).trigger('keydown', { key: 'ArrowLeft' });
    expect(cellAt(wrapper, 0, 0).attributes('tabindex')).toBe('0');

    await cellAt(wrapper, 0, 0).trigger('keydown', { key: 'ArrowDown' });
    await cellAt(wrapper, 1, 0).trigger('keydown', { key: 'ArrowRight' });
    await flushPromises();
    expect(cellAt(wrapper, 1, 1).attributes('tabindex')).toBe('0');
    expect(document.activeElement).toBe(cellAt(wrapper, 1, 1).element);
    expect(line(wrapper)).toMatch(/^Februar 2025:/);

    await cellAt(wrapper, 1, 1).trigger('keydown', { key: 'x' });
    expect(line(wrapper)).toMatch(/^Februar 2025:/);
  });

  it('öffnet mit Enter oder Klick den Monat, das Jahr oder nichts', async () => {
    const { wrapper, router } = await render();
    const push = vi.spyOn(router, 'push');

    await cellAt(wrapper, 6, 1).trigger('keydown', { key: 'Enter' });
    expect(push).toHaveBeenLastCalledWith('/month/2025-07');

    await cellAt(wrapper, 12, 0).trigger('click');
    expect(push).toHaveBeenLastCalledWith('/year/2024');

    push.mockClear();
    await cellAt(wrapper, 0, 3).trigger('keydown', { key: 'Enter' });
    expect(push).not.toHaveBeenCalled();

    await wrapper.findAll('.year-button')[1]?.trigger('click');
    expect(push).toHaveBeenLastCalledWith('/year/2025');
  });

  it('kehrt zur zuletzt markierten Zelle zurück', async () => {
    const first = await render();
    await cellAt(first.wrapper, 3, 1).trigger('mouseenter');
    first.wrapper.unmount();

    const { wrapper } = await render();

    expect(line(wrapper)).toMatch(/^April 2025:/);
    expect(cellAt(wrapper, 3, 1).attributes('tabindex')).toBe('0');
  });

  it('lädt neu und merkt sich die Umschalter', async () => {
    const { wrapper } = await render();

    await wrapper.get('[data-test="metric-max"]').trigger('click');
    await wrapper.get('[data-test="statistic-median"]').trigger('click');
    await wrapper.get('[data-test="span-older"]').trigger('click');
    await flushPromises();

    expect(fetchMonthTable).toHaveBeenLastCalledWith(expect.anything(), {
      metric: 'max',
      statistic: 'median',
      from: 1979,
      to: 2002,
    });
    expect(wrapper.get('[data-test="span-older"]').attributes('aria-pressed')).toBe('true');
    expect(wrapper.get('.number-table').classes()).toContain('number-table--large');
    expect(JSON.parse(localStorage.getItem('gradmesser.tables') ?? '{}')).toMatchObject({
      metric: 'max',
      statistic: 'median',
      span: 'older',
    });
  });

  it('färbt Zellen nach Abweichung, wenn Farben an sind', async () => {
    const { wrapper } = await render();

    await wrapper.get('[data-test="colors-on"]').trigger('click');

    // Ab 3 °C Abstand voll, darunter anteilig.
    expect(cellAt(wrapper, 0, 1).attributes('style')).toContain('rgba(138, 54, 0, 0.3)');
    expect(cellAt(wrapper, 12, 1).attributes('style')).toContain('rgba(24, 79, 148, 0.3)');
    expect(cellAt(wrapper, 12, 0).attributes('style')).toContain('rgba(138, 54, 0, 0.01)');
    expect(cellAt(wrapper, 11, 2).attributes('style')).toBeUndefined();
    expect(JSON.parse(localStorage.getItem('gradmesser.tables') ?? '{}').colors).toBe(true);

    await wrapper.get('[data-test="colors-off"]').trigger('click');
    expect(cellAt(wrapper, 0, 1).attributes('style')).toBeUndefined();
  });

  it('zeigt T2 mit allen Stichtagen und öffnet den Stichtag', async () => {
    const { wrapper, router } = await render();
    const push = vi.spyOn(router, 'push');

    await wrapper.get('[data-test="view-days"]').trigger('click');
    await flushPromises();
    const labels = wrapper.findAll('tbody th').map((cell) => cell.text());

    expect(fetchDayTable).toHaveBeenCalledWith(
      expect.anything(),
      expect.objectContaining({ from: 1979 }),
    );
    expect(wrapper.find('[data-test="statistic-mean"]').exists()).toBe(false);
    expect(labels.slice(0, 7)).toEqual(['Jan 5.', '10.', '15.', '20.', '25.', 'Ende', 'Feb 5.']);
    expect(wrapper.findAll('tbody tr')[6]?.classes()).toContain('has-separator');

    await cellAt(wrapper, 11, 0).trigger('mouseenter');
    expect(line(wrapper)).toBe('29. Februar 2024: \u22121,2 °C, üblich 2,0 °C');
    await cellAt(wrapper, 0, 2).trigger('mouseenter');
    expect(line(wrapper)).toBe('Jan 5. 2026: kein Wert');

    await cellAt(wrapper, 11, 0).trigger('click');
    expect(push).toHaveBeenLastCalledWith('/day/2024-02-29');
    await cellAt(wrapper, 11, 1).trigger('click');
    expect(push).toHaveBeenLastCalledWith('/day/2025-02-28');
  });

  it('zeigt T3 als Jahresliste mit allen Messwerten', async () => {
    const { wrapper } = await render();

    await wrapper.get('[data-test="view-years"]').trigger('click');
    await flushPromises();
    const rows = wrapper.get('[data-test="year-list"]').findAll('tbody tr');

    expect(wrapper.find('[data-test="metric-current"]').exists()).toBe(false);
    expect(wrapper.find('[data-test="colors-on"]').exists()).toBe(false);
    expect(rows[0]?.findAll('th, td').map((cell) => cell.text())).toEqual([
      '2026*',
      '11,0',
      '10,0',
      '\u22128,5',
      '31,2',
      '6,0',
      '10,0',
      '\u22128,5',
      '31,2',
      '15,0',
      '10,0',
      '\u22128,5',
      '31,2',
      '70',
      '9',
      '1',
    ]);
    expect(rows[0]?.findAll('td')[0]?.classes()).toContain('unreliable');
    expect(rows[1]?.findAll('td')[0]?.classes()).not.toContain('unreliable');
    expect(rows[1]?.get('a').attributes('href')).toBe('/year/2025');
  });

  it('bietet die gewohnte Excel-Liste zum Herunterladen an', async () => {
    const { wrapper } = await render();

    const link = wrapper.get('[data-test="excel"]');
    expect(link.text()).toBe('Excel-Liste herunterladen');
    expect(link.attributes('href')).toBe('/api/v1/report');
    expect(link.attributes('download')).toBeDefined();
  });

  it('kopiert T1 für Excel', async () => {
    const { wrapper } = await render();

    await wrapper.get('[data-test="copy"]').trigger('click');
    await flushPromises();
    const lines = String(writeText.mock.lastCall?.[0]).split('\r\n');

    expect(lines[0]).toBe('Monat\t2024\t2025\t2026\tGesamt\tÜblich');
    expect(lines[1]).toBe('Jan\t22,4\t25,2\t\t23\t21,9');
    expect(lines[13]).toBe('Jahr\t10,1\t-0,6\t\t5\t9,5');
    expect(wrapper.get('[data-test="copy-state"]').text()).toBe(
      'Tabelle kopiert. In Excel einfügen mit Strg+V.',
    );
  });

  it('kopiert T3 mit allen Spalten', async () => {
    const { wrapper } = await render();
    await wrapper.get('[data-test="view-years"]').trigger('click');
    await flushPromises();

    await wrapper.get('[data-test="copy"]').trigger('click');
    await flushPromises();
    const lines = String(writeText.mock.lastCall?.[0]).split('\r\n');

    expect(lines[0]?.split('\t')).toHaveLength(16);
    expect(lines[0]).toMatch(/^Jahr\tAbgelesen Durchschnitt\tAbgelesen Median/);
    expect(lines[1]).toBe(
      '2026\t11\t10\t-8,5\t31,2\t6\t10\t-8,5\t31,2\t15\t10\t-8,5\t31,2\t70\t9\t1',
    );
  });

  it('meldet, wenn Kopieren nicht geht', async () => {
    writeText.mockRejectedValue(new Error('verweigert'));
    const { wrapper } = await render();

    await wrapper.get('[data-test="copy"]').trigger('click');
    await flushPromises();

    expect(wrapper.get('[data-test="copy-state"]').text()).toBe('Kopieren geht hier nicht.');
  });

  it('meldet einen Ladefehler', async () => {
    vi.mocked(fetchMonthTable).mockRejectedValue(new Error('offline'));
    const { wrapper } = await render();

    expect(wrapper.find('[role="alert"]').exists()).toBe(true);
    expect(wrapper.find('.number-table').exists()).toBe(false);
  });

  it('verwirft eine verspätete Antwort nach dem Umschalten', async () => {
    let finishFirst: (value: typeof monthTable) => void = () => undefined;
    vi.mocked(fetchMonthTable)
      .mockReturnValueOnce(new Promise((resolve) => (finishFirst = resolve)))
      .mockRejectedValueOnce(new Error('alt'))
      .mockResolvedValue({ ...monthTable, metric: 'min', from: 2025 });
    const { wrapper } = await render();

    await wrapper.get('[data-test="metric-min"]').trigger('click');
    await wrapper.get('[data-test="metric-max"]').trigger('click');
    await flushPromises();
    finishFirst(monthTable);
    await flushPromises();

    expect(wrapper.find('[role="alert"]').exists()).toBe(false);
    expect(wrapper.findAll('thead th').map((cell) => cell.text())).toEqual([
      'Monat',
      '2025',
      '2026*',
      'Gesamt',
      'Üblich',
    ]);
  });

  describe('am Handy', () => {
    beforeEach(() => {
      wide = false;
      localStorage.setItem('gradmesser.tables', JSON.stringify({ view: 'years', span: 'older' }));
    });

    it('zeigt immer T1 mit drei Jahren und blättert', async () => {
      const { wrapper } = await render();

      expect(fetchMonthTable).toHaveBeenLastCalledWith(
        expect.anything(),
        expect.objectContaining({ from: 2024, to: 2026 }),
      );
      expect(wrapper.find('[data-test="view-months"]').exists()).toBe(false);
      expect(wrapper.find('[data-test="span-all"]').exists()).toBe(false);
      expect(wrapper.get('.number-table').classes()).not.toContain('number-table--large');
      expect(wrapper.get('[data-test="later"]').attributes('disabled')).toBeDefined();

      await wrapper.get('[data-test="earlier"]').trigger('click');
      await flushPromises();
      expect(fetchMonthTable).toHaveBeenLastCalledWith(
        expect.anything(),
        expect.objectContaining({ from: 2021, to: 2023 }),
      );

      await wrapper.get('[data-test="later"]').trigger('click');
      await flushPromises();
      expect(fetchMonthTable).toHaveBeenLastCalledWith(
        expect.anything(),
        expect.objectContaining({ from: 2024, to: 2026 }),
      );
    });

    it('hält beim ersten Jahr an', async () => {
      const { wrapper } = await render();

      for (let step = 0; step < 20; step += 1) {
        await wrapper.get('[data-test="earlier"]').trigger('click');
      }
      await flushPromises();

      expect(fetchMonthTable).toHaveBeenLastCalledWith(
        expect.anything(),
        expect.objectContaining({ from: 1979, to: 1981 }),
      );
      expect(wrapper.get('[data-test="earlier"]').attributes('disabled')).toBeDefined();
    });
  });
});
