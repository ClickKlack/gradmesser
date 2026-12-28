import { enableAutoUnmount, flushPromises, mount } from '@vue/test-utils';
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import { updating } from '../src/updating';
import {
  deleteReading,
  fetchReadingDetail,
  READING_FIELDS,
  type Figure,
  type ReadingDetail,
  type StoredReading,
} from '../src/api/history';
import { loadDraft } from '../src/capture-draft';
import { offlineStore } from '../src/offline';
import { resetSession, setSession } from '../src/session';
import DayView from '../src/views/DayView.vue';
import { buttonWithText } from './support/buttons';
import { createMemoryHistory, createRouter, createWebHistory } from 'vue-router';
import { settle } from './support/settle';
import { routes } from '../src/router';

vi.mock('../src/api/history', async (original) => ({
  ...(await original<typeof import('../src/api/history')>()),
  fetchReadingDetail: vi.fn(),
  deleteReading: vi.fn(),
}));
const pointHandlers: ((event: unknown) => void)[] = [];
const chart = {
  setOption: vi.fn(),
  resize: vi.fn(),
  dispose: vi.fn(),
  on: (_name: string, handler: (event: unknown) => void) => pointHandlers.push(handler),
};
vi.mock('../src/charts/echarts', () => ({ init: () => chart }));

const figure: Figure = {
  value: 59,
  previous_year: 0,
  reference: {
    start_year: 1996,
    end_year: 2025,
    mean_tenths: 11.6667,
    median_tenths: 10,
    p10_tenths: -15.4,
    p90_tenths: 42,
    n: 28,
  },
  rank: { warm: 2, n: 41 },
  warmest: { tenths: 98, years: [2015, 2019] },
  coldest: { tenths: -120, years: [1996] },
};
const stored: StoredReading = {
  reading_date: '2025-12-20',
  read_on: '2025-12-21',
  reading_time: '16:50',
  current_tenths: 59,
  min_tenths: -40,
  max_tenths: null,
  version: 3,
  note: 'Thermometer im Schatten',
};
const detail: ReadingDetail = {
  reading_date: '2025-12-20',
  reading: stored,
  period: { start: '2025-12-16', end: '2025-12-20', previous_missing: false },
  station: null,
  figures: {
    current: figure,
    min: { ...figure, value: -40, rank: null, warmest: null, coldest: null },
    max: { ...figure, value: null, previous_year: null, rank: null },
  },
  years: [
    {
      year: 1996,
      reading_date: '1996-12-20',
      current_tenths: -30,
      min_tenths: -60,
      max_tenths: 10,
    },
    {
      year: 2025,
      reading_date: '2025-12-20',
      current_tenths: 59,
      min_tenths: -40,
      max_tenths: null,
    },
  ],
};

let wideListeners: (() => void)[] = [];
let wideMatches = false;

/** Die Ansicht bekommt das Datum als Eigenschaft, wie der Router es übergibt. */
async function render(date = '2025-12-20') {
  const router = createRouter({ history: createMemoryHistory(), routes });
  await router.push(`/day/${date}`);
  const wrapper = mount(DayView, { props: { date }, global: { plugins: [router] } });
  await flushPromises();
  return { wrapper, router };
}

describe('DayView', () => {
  enableAutoUnmount(afterEach);

  beforeEach(() => {
    localStorage.clear();
    resetSession();
    vi.useFakeTimers({ toFake: ['Date'] });
    vi.setSystemTime(new Date('2026-12-26T09:00:00Z'));
    vi.mocked(fetchReadingDetail).mockReset().mockResolvedValue(detail);
    vi.mocked(deleteReading).mockReset();
    chart.setOption.mockReset();
    pointHandlers.length = 0;
    // jsdom rechnet mit 1024 px Breite; hier gilt die Handy-Ansicht.
    wideListeners = [];
    wideMatches = false;
    vi.stubGlobal('matchMedia', () => ({
      get matches() {
        return wideMatches;
      },
      addEventListener: (_type: string, listener: () => void) => wideListeners.push(listener),
      removeEventListener: vi.fn(),
    }));
  });

  afterEach(() => {
    vi.useRealTimers();
    vi.unstubAllGlobals();
  });

  it('führt am Desktop zur Ansicht neben der Monatsliste', async () => {
    const { router } = await render();

    wideMatches = true;
    wideListeners.forEach((listener) => listener());
    await flushPromises();

    expect(router.currentRoute.value.fullPath).toBe('/history?month=2025-12&day=2025-12-20');
  });

  it('geht mit „Zurück“ dorthin, wo man herkam', async () => {
    // Nur der Browserverlauf merkt sich den Vorgänger, der Speicherverlauf nicht.
    const router = createRouter({ history: createWebHistory(), routes });
    await router.push('/');
    await router.push('/day/2025-12-20');
    const wrapper = mount(DayView, {
      props: { date: '2025-12-20' },
      global: { plugins: [router] },
    });
    await flushPromises();

    await wrapper.get('a.button--small').trigger('click');
    await vi.waitFor(() => expect(router.currentRoute.value.fullPath).toBe('/'));
  });

  it('geht ohne Vorgänger mit „Zurück“ zum Monat', async () => {
    const { wrapper, router } = await render();

    await wrapper.get('a.button--small').trigger('click');
    await flushPromises();

    expect(router.currentRoute.value.fullPath).toBe('/history?month=2025-12');
  });

  it('zeigt Werte, Ablesezeit, Zeitraum und Bemerkung', async () => {
    const { wrapper } = await render();
    const reading = wrapper.get('[data-test="reading"]').text();

    expect(wrapper.get('h1').text()).toBe('20. Dezember 2025');
    expect(reading).toContain('5,9 °C');
    expect(reading).toContain('\u22124,0 °C');
    expect(wrapper.get('[data-test="read-at"]').text()).toBe(
      'Abgelesen am 21. Dezember um 16:50 Uhr',
    );
    expect(wrapper.get('[data-test="period"]').text()).toBe(
      'NT und HT gelten vom 16. Dezember bis 20. Dezember.',
    );
    expect(wrapper.get('[data-test="note"]').text()).toBe('Bemerkung: Thermometer im Schatten');
    expect(wrapper.find('[data-test="previous-missing"]').exists()).toBe(false);
    expect(wrapper.get('a[href="/history?month=2025-12"]').text()).toBe('Zurück');
  });

  it('zeigt ohne Station keinen Vergleich', async () => {
    const { wrapper } = await render();

    expect(wrapper.find('[data-test="station"]').exists()).toBe(false);
  });

  it('vergleicht mit der Wetterstation in neutralen Worten', async () => {
    vi.mocked(fetchReadingDetail).mockResolvedValue({
      ...detail,
      station: {
        station_id: '00042',
        station_name: 'Musterstadt-Süd',
        current: { station_tenths: 37, difference_tenths: 22 },
        min: { station_tenths: -35, difference_tenths: -5 },
        max: { station_tenths: null, difference_tenths: null },
      },
    });
    const { wrapper } = await render();
    const station = wrapper.get('[data-test="station"]');

    expect(station.get('h2').text()).toBe('Wetterstation Musterstadt-Süd');
    expect(wrapper.get('[data-test="station-current"]').text()).toBe(
      'Abgelesen: 3,7 °C (eigener Wert 2,2 °C höher)',
    );
    expect(wrapper.get('[data-test="station-min"]').text()).toBe(
      'NT: \u22123,5 °C (eigener Wert 0,5 °C niedriger)',
    );
    expect(wrapper.get('[data-test="station-max"]').text()).toBe('HT: kein Vergleich');
    expect(station.text()).toContain('Unterschiede sind normal.');
    expect(station.text()).toContain('Quelle: Deutscher Wetterdienst, eigene Auswertung');
    expect(station.text()).not.toMatch(/Fehler|falsch|unplausibel/);
  });

  it('nennt den Stationswert auch ohne eigenen Wert', async () => {
    vi.mocked(fetchReadingDetail).mockResolvedValue({
      ...detail,
      reading: null,
      station: {
        station_id: '00042',
        station_name: null,
        current: { station_tenths: null, difference_tenths: null },
        min: { station_tenths: -35, difference_tenths: null },
        max: { station_tenths: 80, difference_tenths: null },
      },
    });
    const { wrapper } = await render();

    expect(wrapper.get('[data-test="station"] h2').text()).toBe('Wetterstation');
    expect(wrapper.get('[data-test="station-max"]').text()).toBe('HT: 8,0 °C');
  });

  it('weist auf einen fehlenden vorigen Wert und unbekannte Ablesezeit hin', async () => {
    vi.mocked(fetchReadingDetail).mockResolvedValue({
      ...detail,
      reading: { ...stored, read_on: null, reading_time: null, note: null },
      period: { ...detail.period, previous_missing: true },
    });
    const { wrapper } = await render();

    expect(wrapper.get('[data-test="read-at"]').text()).toBe(
      'Wann abgelesen wurde, ist nicht bekannt.',
    );
    expect(wrapper.get('[data-test="previous-missing"]').text()).toContain('weiter zurückreichen');
    expect(wrapper.find('[data-test="note"]').exists()).toBe(false);
  });

  it('vergleicht mit Vorjahr, Mittel, Median, Rang und Rekorden', async () => {
    const { wrapper } = await render();
    const rows = wrapper
      .get('[data-test="figures"]')
      .findAll('tbody tr')
      .map((row) =>
        row
          .findAll('th, td')
          .map((cell) => cell.text())
          .join('|'),
      );

    expect(rows[0]).toBe('Dieses Jahr|5,9|\u22124,0|–');
    expect(rows[1]).toBe('Vor einem Jahr|0,0|0,0|–');
    expect(rows[2]).toBe('Mittel 1996–2025|1,2|1,2|1,2');
    expect(rows[3]).toBe('Median 1996–2025|1,0|1,0|1,0');
    expect(rows[4]).toBe('Meist zwischen|\u22121,5 bis 4,2|\u22121,5 bis 4,2|\u22121,5 bis 4,2');
    expect(rows[5]).toBe('Jahre im Mittel|28|28|28');
    expect(rows[6]).toBe('Rang nach Wärme|2 von 41|–|–');
    expect(rows[7]).toBe('Wärmster|9,8 2015, 2019|–|9,8 2015, 2019');
    expect(rows[8]).toBe('Kältester|\u221212,0 1996|–|\u221212,0 1996');
    expect(wrapper.text()).toContain('Alle Werte in °C');
  });

  it('zeigt fehlendes Mittel als Strich', async () => {
    const empty = {
      ...figure.reference,
      mean_tenths: null,
      median_tenths: null,
      p10_tenths: null,
      p90_tenths: null,
      n: 0,
    };
    vi.mocked(fetchReadingDetail).mockResolvedValue({
      ...detail,
      figures: {
        current: { ...figure, reference: empty },
        min: { ...figure, reference: empty },
        max: { ...figure, reference: empty },
      },
    });
    const rows = (await render()).wrapper.findAll('[data-test="figures"] tbody tr');

    expect(rows[2]?.findAll('td').map((cell) => cell.text())).toEqual(['–', '–', '–']);
    expect(rows[4]?.findAll('td').map((cell) => cell.text())).toEqual(['–', '–', '–']);
  });

  it('zeigt den Verlauf als Diagramm und Tabelle, neuestes Jahr zuerst', async () => {
    const { wrapper } = await render();
    const years = wrapper.get('[data-test="years"]').findAll('tbody tr');

    expect(years[0]?.text()).toContain('2025');
    expect(years[0]?.classes()).toContain('is-selected');
    expect(years[0]?.text()).toContain('5,9');
    expect(years[0]?.text()).not.toContain('°C');
    expect(years[1]?.get('a').attributes('href')).toBe('/day/1996-12-20');
    expect(chart.setOption).toHaveBeenCalledTimes(1);
    expect(wrapper.get('[role="img"]').attributes('aria-label')).toBe(
      'Verlauf „Abgelesen“ am 20. Dezember über alle Jahre',
    );
  });

  it('zeigt das angetippte Jahr unter dem Diagramm und führt zu Monat und Jahr', async () => {
    const { wrapper } = await render();

    expect(wrapper.get('[data-test="point"]').text()).toBe(
      'Auf das Diagramm tippen, um einzelne Werte zu sehen.',
    );
    pointHandlers.forEach((handler) => handler({ axesInfo: [{ axisDim: 'x', value: 1996 }] }));
    await flushPromises();
    expect(wrapper.get('[data-test="point"]').text()).toBe('1996: \u22123,0 °C');
    expect(wrapper.get('[data-test="open-month"]').attributes('href')).toBe('/month/2025-12');
    expect(wrapper.get('[data-test="open-year"]').attributes('href')).toBe('/year/2025');
  });

  it('schaltet das Diagramm auf eine andere Messgröße um', async () => {
    const { wrapper } = await render();

    await wrapper.get('[data-test="field-max"]').trigger('click');

    expect(wrapper.get('[data-test="field-max"]').attributes('aria-pressed')).toBe('true');
    expect(wrapper.get('[data-test="field-current"]').attributes('aria-pressed')).toBe('false');
    expect(chart.setOption.mock.lastCall?.[0].series[0].color).toBe('#8a3600');
    expect(READING_FIELDS).toHaveLength(3);
  });

  it('ändert mit derselben Eingabemaske, vorbelegt mit dem Stand des Servers', async () => {
    const { wrapper, router } = await render();

    await buttonWithText(wrapper, 'Ändern').trigger('click');
    await flushPromises();

    expect(router.currentRoute.value.fullPath).toBe('/capture/2025-12-20?from=day');
    expect(loadDraft('2025-12-20')).toMatchObject({
      step: 'review',
      readOn: '2025-12-21',
      readingTime: '16:50',
      current: 59,
      min: -40,
      max: null,
      version: 3,
    });
  });

  it('bietet für einen leeren Stichtag das Nachtragen an', async () => {
    vi.mocked(fetchReadingDetail).mockResolvedValue({ ...detail, reading: null, years: [] });
    const { wrapper, router } = await render();

    expect(wrapper.get('[data-test="empty"]').text()).toBe(
      'Für diesen Stichtag ist nichts eingetragen.',
    );
    expect(wrapper.find('[data-test="course"]').exists()).toBe(false);
    await buttonWithText(wrapper, 'Werte eintragen').trigger('click');
    await flushPromises();

    expect(router.currentRoute.value.fullPath).toBe('/capture/2025-12-20?from=day');
    expect(loadDraft('2025-12-20')).toBeNull();
  });

  it('blättert zu früheren Stichtagen, aber nicht in die Zukunft', async () => {
    vi.mocked(fetchReadingDetail).mockResolvedValue({ ...detail, reading: null });
    const { wrapper } = await render('2026-12-25');

    expect(wrapper.get('[data-test="earlier"]').attributes('href')).toBe('/day/2026-12-20');
    expect(wrapper.find('[data-test="later"]').exists()).toBe(false);
    expect(wrapper.find('button.button--primary').exists()).toBe(true);

    await wrapper.setProps({ date: '2026-12-20' });
    await flushPromises();
    expect(fetchReadingDetail).toHaveBeenLastCalledWith(expect.anything(), '2026-12-20');
    expect(wrapper.get('[data-test="later"]').attributes('href')).toBe('/day/2026-12-25');
  });

  it('bleibt eingebettet in den früheren Werten', async () => {
    const router = createRouter({ history: createMemoryHistory(), routes });
    await router.push('/history');
    const wrapper = mount(DayView, {
      props: { date: '2025-12-20', embedded: true },
      global: { plugins: [router] },
    });
    await flushPromises();

    expect(wrapper.find('h1').exists()).toBe(false);
    expect(wrapper.get('h2').text()).toBe('20. Dezember 2025');
    expect(wrapper.get('[data-test="earlier"]').attributes('href')).toBe(
      '/history?month=2025-12&day=2025-12-15',
    );
    expect(wrapper.get('[data-test="years"] a').attributes('href')).toBe(
      '/history?month=2025-12&day=2025-12-20',
    );
  });

  it('lässt Löschen nur den Admin', async () => {
    const { wrapper } = await render();
    expect(wrapper.find('[data-test="delete"]').exists()).toBe(false);

    setSession({ user: { display_name: 'Admin', role: 'admin' }, device: { id: 1, label: 'PC' } });
    await flushPromises();
    expect(wrapper.find('[data-test="delete"]').exists()).toBe(true);
  });

  it('löscht nach Rückfrage mit der Version und lädt neu', async () => {
    setSession({ user: { display_name: 'Admin', role: 'admin' }, device: { id: 1, label: 'PC' } });
    vi.mocked(deleteReading).mockResolvedValue({ kind: 'deleted' });
    const { wrapper } = await render();

    await wrapper.get('[data-test="delete"]').trigger('click');
    expect(wrapper.get('[data-test="delete-question"]').text()).toContain(
      'Die Werte vom 20. Dezember 2025 wirklich löschen?',
    );
    await buttonWithText(wrapper, 'Abbrechen').trigger('click');
    expect(deleteReading).not.toHaveBeenCalled();

    vi.mocked(fetchReadingDetail).mockResolvedValue({ ...detail, reading: null });
    await wrapper.get('[data-test="delete"]').trigger('click');
    await buttonWithText(wrapper, 'Ja, löschen').trigger('click');
    await flushPromises();

    expect(deleteReading).toHaveBeenCalledWith(expect.anything(), '2025-12-20', 3);
    expect(wrapper.get('[data-test="notice"]').text()).toBe('Die Werte sind gelöscht.');
    expect(wrapper.find('[data-test="empty"]').exists()).toBe(true);
  });

  it('meldet beim Löschen eine inzwischen geänderte Ablesung', async () => {
    setSession({ user: { display_name: 'Admin', role: 'admin' }, device: { id: 1, label: 'PC' } });
    vi.mocked(deleteReading).mockResolvedValue({ kind: 'conflict' });
    const { wrapper } = await render();

    await wrapper.get('[data-test="delete"]').trigger('click');
    await buttonWithText(wrapper, 'Ja, löschen').trigger('click');
    await flushPromises();

    expect(wrapper.get('[data-test="notice"]').text()).toBe(
      'Die Werte wurden inzwischen geändert. Bitte noch einmal ansehen.',
    );
    expect(fetchReadingDetail).toHaveBeenCalledTimes(2);
  });

  it('meldet, wenn Laden oder Löschen am Netz scheitert', async () => {
    setSession({ user: { display_name: 'Admin', role: 'admin' }, device: { id: 1, label: 'PC' } });
    vi.mocked(deleteReading).mockRejectedValue(new Error('offline'));
    const { wrapper } = await render();

    await wrapper.get('[data-test="delete"]').trigger('click');
    await buttonWithText(wrapper, 'Ja, löschen').trigger('click');
    await flushPromises();
    expect(wrapper.find('[role="alert"]').exists()).toBe(true);

    vi.mocked(fetchReadingDetail).mockRejectedValue(new Error('offline'));
    await wrapper.setProps({ date: '2025-12-15' });
    // Erst nach dem Blick in den Speicher des Geräts steht fest, dass nichts da ist.
    await settle();
    expect(wrapper.find('[data-test="reading"]').exists()).toBe(false);
    expect(wrapper.find('[role="alert"]').exists()).toBe(true);
  });

  describe('ohne Netz', () => {
    beforeEach(async () => {
      vi.mocked(fetchReadingDetail).mockRejectedValue(new Error('offline'));
      await offlineStore.writeCache('recent-readings', {
        from: '2025-01-01',
        to: '2026-12-26',
        readings: [
          {
            reading_date: '2025-12-20',
            read_on: '2025-12-21',
            reading_time: '08:10',
            current_tenths: 59,
            min_tenths: -40,
            max_tenths: null,
            version: 1,
            note: 'Nachgetragen',
          },
        ],
      });
    });

    it('zeigt die Werte vom Gerät ohne Vergleich', async () => {
      const { wrapper } = await render();
      await settle();
      const offline = wrapper.get('[data-test="offline"]');

      expect(offline.text()).toContain('Kein Internet. Zu sehen sind nur die Werte');
      expect(offline.findAll('dd').map((value) => value.text())).toEqual([
        '5,9 °C',
        '\u22124,0 °C',
        '–',
      ]);
      expect(offline.text()).toContain('Abgelesen am 21. Dezember um 08:10 Uhr');
      expect(offline.text()).toContain('Nachgetragen');
      expect(wrapper.find('[data-test="figures"]').exists()).toBe(false);
      expect(wrapper.find('[role="alert"]').exists()).toBe(false);
    });

    it('sagt während einer Aktualisierung nicht „Kein Internet“', async () => {
      updating.value = true;
      const { wrapper } = await render();
      await settle();

      const offline = wrapper.get('[data-test="offline"]');
      expect(offline.text()).not.toContain('Kein Internet');
      expect(offline.findAll('dd')).toHaveLength(3);
      updating.value = false;
    });

    it('sagt, wenn an dem Stichtag nichts eingetragen ist', async () => {
      const { wrapper } = await render('2025-12-15');
      await settle();

      expect(wrapper.get('[data-test="offline"]').text()).toContain('nichts eingetragen');
    });

    it('meldet einen Fehler für Stichtage vor den letzten 24 Monaten', async () => {
      const { wrapper } = await render('2024-12-20');
      await settle();

      expect(wrapper.find('[data-test="offline"]').exists()).toBe(false);
      expect(wrapper.find('[role="alert"]').exists()).toBe(true);
    });

    it('verwirft eine verspätete Antwort nach dem Blättern', async () => {
      let finish: (value: typeof detail) => void = () => undefined;
      vi.mocked(fetchReadingDetail)
        .mockReturnValueOnce(new Promise((resolve) => (finish = resolve)))
        .mockResolvedValue({ ...detail, reading_date: '2025-12-15', reading: null });
      const { wrapper } = await render();

      await wrapper.setProps({ date: '2025-12-15' });
      await settle();
      finish(detail);
      await settle();

      expect(wrapper.find('[data-test="empty"]').exists()).toBe(true);
    });
  });
});
