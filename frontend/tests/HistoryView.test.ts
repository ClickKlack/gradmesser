import { enableAutoUnmount, flushPromises } from '@vue/test-utils';
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import { fetchReadings, type StoredReading } from '../src/api/history';
import { offlineStore } from '../src/offline';
import { updating } from '../src/updating';
import DayView from '../src/views/DayView.vue';
import HistoryView from '../src/views/HistoryView.vue';
import { buttonWithText } from './support/buttons';
import { mountWithRouter } from './support/mountWithRouter';
import { settle } from './support/settle';

vi.mock('../src/api/history', async (original) => ({
  ...(await original<typeof import('../src/api/history')>()),
  fetchReadings: vi.fn(),
  fetchReadingDetail: vi.fn(() => new Promise(() => undefined)),
}));

const reading: StoredReading = {
  reading_date: '2026-12-10',
  read_on: null,
  reading_time: null,
  current_tenths: 0,
  min_tenths: -37,
  max_tenths: null,
  version: 1,
  note: null,
};

let listeners: (() => void)[] = [];
let matches = false;

async function render(path = '/history') {
  const result = await mountWithRouter(HistoryView, path);
  await flushPromises();
  return result;
}

describe('HistoryView', () => {
  enableAutoUnmount(afterEach);

  beforeEach(() => {
    vi.useFakeTimers({ toFake: ['Date'] });
    // 26. Dezember 2026, 10 Uhr in Berlin.
    vi.setSystemTime(new Date('2026-12-26T09:00:00Z'));
    vi.mocked(fetchReadings).mockReset().mockResolvedValue([reading]);
    // jsdom rechnet mit 1024 px Breite; jeder Test legt die Breite selbst fest.
    listeners = [];
    matches = false;
    vi.stubGlobal('matchMedia', (query: string) => ({
      get matches() {
        return matches && query === '(min-width: 62.5rem)';
      },
      addEventListener: (_type: string, listener: () => void) => listeners.push(listener),
      removeEventListener: vi.fn(),
    }));
  });

  afterEach(() => {
    vi.useRealTimers();
    vi.unstubAllGlobals();
  });

  it('zeigt den laufenden Monat bis heute mit Werten und Lücken', async () => {
    const { wrapper } = await render();
    const rows = wrapper.findAll('[data-test="history-row"]');

    expect(fetchReadings).toHaveBeenCalledWith(expect.anything(), '2026-12-05', '2026-12-31');
    expect(wrapper.get('[data-test="month-title"]').text()).toBe('Dezember 2026');
    expect(rows).toHaveLength(5);
    expect(rows[1]?.text()).toContain('10. Dezember');
    expect(rows[1]?.findAll('td').map((cell) => cell.text())).toEqual([
      '0,0',
      '\u22123,7',
      '–',
      '›',
    ]);
    expect(wrapper.text()).toContain('Alle Werte in °C');
    expect(rows[1]?.classes()).not.toContain('is-selected');
    expect(wrapper.find('[data-test="detail"]').exists()).toBe(false);
    expect(rows[1]?.get('a').attributes('href')).toBe('/day/2026-12-10');
    expect(rows[0]?.text()).toContain('–');
    expect(buttonWithText(wrapper, 'Später ›').attributes('disabled')).toBeDefined();
    expect(wrapper.get('[data-test="open-month"]').attributes('href')).toBe('/month/2026-12');
    expect(wrapper.get('[data-test="open-year"]').text()).toBe('Jahr 2026 auswerten');
  });

  it('blättert über den Jahreswechsel und merkt sich den Monat in der Adresse', async () => {
    const { wrapper, router } = await render();

    await buttonWithText(wrapper, '‹ Früher').trigger('click');
    await flushPromises();
    expect(router.currentRoute.value.query.month).toBe('2026-11');

    await router.replace('/history?month=2027-01');
    await flushPromises();
    expect(wrapper.get('[data-test="month-title"]').text()).toBe('Dezember 2026');

    await router.replace('/history?month=2026-01');
    await buttonWithText(wrapper, '‹ Früher').trigger('click');
    await flushPromises();
    expect(router.currentRoute.value.query.month).toBe('2025-12');
    expect(fetchReadings).toHaveBeenLastCalledWith(expect.anything(), '2025-12-05', '2025-12-31');
    expect(wrapper.findAll('[data-test="history-row"]')).toHaveLength(6);
  });

  it('springt über Monat und Jahr, aber nicht vor 1979 und nicht in die Zukunft', async () => {
    const { wrapper, router } = await render('/history?month=1979-01');
    expect(buttonWithText(wrapper, '‹ Früher').attributes('disabled')).toBeDefined();

    await wrapper.get('[data-test="pick-year"]').setValue('2000');
    await flushPromises();
    expect(router.currentRoute.value.query.month).toBe('2000-01');
    await wrapper.get('[data-test="pick-month"]').setValue('2');
    await flushPromises();
    expect(router.currentRoute.value.query.month).toBe('2000-02');
    expect(wrapper.findAll('[data-test="history-row"]').at(-1)?.text()).toContain('29. Februar');

    await router.replace('/history?month=1978-12');
    await flushPromises();
    expect(wrapper.get('[data-test="month-title"]').text()).toBe('Januar 1979');

    await router.replace('/history?month=2026-06');
    await wrapper.get('[data-test="pick-month"]').setValue('12');
    await flushPromises();
    expect(router.currentRoute.value.query.month).toBe('2026-12');
    const years = wrapper.get('[data-test="pick-year"]').findAll('option');
    expect(years[0]?.text()).toBe('2026');
    expect(years.at(-1)?.text()).toBe('1979');
  });

  it('nimmt bei einer ungültigen Angabe den laufenden Monat', async () => {
    const { wrapper } = await render('/history?month=2026-13');

    expect(wrapper.get('[data-test="month-title"]').text()).toBe('Dezember 2026');
  });

  describe('am Desktop', () => {
    beforeEach(() => {
      matches = true;
    });

    it('zeigt neben der Liste den letzten Stichtag mit Wert', async () => {
      const { wrapper } = await render();
      const rows = wrapper.findAll('[data-test="history-row"]');

      expect(rows[1]?.classes()).toContain('is-selected');
      expect(rows[1]?.get('a').attributes('aria-current')).toBe('true');
      expect(rows[1]?.get('a').attributes('href')).toBe('/history?month=2026-12&day=2026-12-10');
      expect(wrapper.get('[data-test="detail"]').findComponent(DayView).props()).toEqual({
        date: '2026-12-10',
        embedded: true,
      });
    });

    it('wählt den Stichtag aus der Adresse und sonst den letzten des Monats', async () => {
      const { wrapper, router } = await render('/history?month=2026-12&day=2026-12-20');
      expect(wrapper.findComponent(DayView).props('date')).toBe('2026-12-20');

      await router.replace('/history?month=2026-12&day=2026-11-30');
      await flushPromises();
      expect(wrapper.findComponent(DayView).props('date')).toBe('2026-12-10');

      vi.mocked(fetchReadings).mockResolvedValue([]);
      await router.replace('/history?month=2026-11');
      await flushPromises();
      expect(wrapper.findComponent(DayView).props('date')).toBe('2026-11-30');
    });

    it('wechselt zur Handy-Ansicht, wenn das Fenster schmal wird', async () => {
      const { wrapper } = await render();

      matches = false;
      listeners.forEach((listener) => listener());
      await flushPromises();

      expect(wrapper.find('[data-test="detail"]').exists()).toBe(false);
      expect(wrapper.find('[data-test="history-row"] a').attributes('href')).toBe(
        '/day/2026-12-05',
      );
    });
  });

  it('sagt, wenn in einem Monat nichts eingetragen ist', async () => {
    vi.mocked(fetchReadings).mockResolvedValue([]);
    const { wrapper } = await render('/history?month=1985-06');

    expect(wrapper.get('[data-test="empty"]').text()).toBe(
      'In diesem Monat ist nichts eingetragen.',
    );
    expect(wrapper.findAll('[data-test="history-row"]')).toHaveLength(6);
  });

  it('meldet, wenn der Server nicht antwortet', async () => {
    vi.mocked(fetchReadings).mockRejectedValue(new Error('offline'));
    const { wrapper } = await render();
    await settle();

    expect(wrapper.find('[role="alert"]').exists()).toBe(true);
    expect(wrapper.find('table').exists()).toBe(false);
  });

  describe('ohne Netz', () => {
    beforeEach(async () => {
      vi.mocked(fetchReadings).mockRejectedValue(new Error('offline'));
      await offlineStore.writeCache('recent-readings', {
        from: '2025-01-01',
        to: '2026-12-26',
        readings: [reading, { ...reading, reading_date: '2025-01-05', current_tenths: 15 }],
      });
    });

    it('zeigt einen der letzten 24 Monate vom Gerät', async () => {
      const { wrapper } = await render();
      await settle();

      expect(wrapper.get('[data-test="offline"]').text()).toBe(
        'Kein Internet. Angezeigt wird der zuletzt gespeicherte Stand.',
      );
      expect(wrapper.find('[role="alert"]').exists()).toBe(false);
      expect(wrapper.findAll('[data-test="history-row"]').length).toBeGreaterThan(0);
      expect(wrapper.text()).toContain('\u22123,7');
    });

    it('erklärt, warum ältere Monate fehlen', async () => {
      const { wrapper } = await render('/history?month=2024-12');
      await settle();

      expect(wrapper.get('[data-test="offline"]').text()).toBe(
        'Kein Internet. Ohne Internet sind nur die letzten 24 Monate zu sehen.',
      );
      expect(wrapper.find('table').exists()).toBe(false);
      expect(wrapper.find('[role="alert"]').exists()).toBe(false);
    });

    it('sagt während einer Aktualisierung nicht „Kein Internet“', async () => {
      updating.value = true;
      const { wrapper } = await render();
      await settle();
      const outside = await render('/history?month=2024-12');
      await settle();

      expect(wrapper.find('[data-test="offline"]').exists()).toBe(false);
      expect(wrapper.findAll('[data-test="history-row"]').length).toBeGreaterThan(0);
      expect(outside.wrapper.find('[data-test="offline"]').exists()).toBe(false);
      updating.value = false;
    });

    it('meldet einen Fehler, wenn der Speicher des Geräts nicht lesbar ist', async () => {
      const spy = vi.spyOn(offlineStore, 'readCache').mockRejectedValue(new Error('kaputt'));
      const { wrapper } = await render();
      await settle();

      expect(wrapper.find('[role="alert"]').exists()).toBe(true);
      spy.mockRestore();
    });

    it('zeigt nach schnellem Blättern nur den zuletzt gewählten Monat', async () => {
      let finish: (value: StoredReading[]) => void = () => undefined;
      vi.mocked(fetchReadings)
        .mockReturnValueOnce(new Promise((resolve) => (finish = resolve)))
        .mockResolvedValue([
          { ...reading, reading_date: '2026-11-10', current_tenths: 99, min_tenths: -11 },
        ]);
      const { wrapper } = await render();

      await buttonWithText(wrapper, '‹ Früher').trigger('click');
      await settle();
      finish([reading]);
      await settle();

      expect(wrapper.text()).toContain('9,9');
      expect(wrapper.text()).not.toContain('\u22123,7');
    });
  });
});
