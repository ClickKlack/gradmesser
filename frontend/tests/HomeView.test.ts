import { enableAutoUnmount } from '@vue/test-utils';
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import { ApiError } from '../src/api/client';
import { fetchDueStatus, type DueStatus, type LastReading } from '../src/api/due';
import { fetchReadings } from '../src/api/history';
import { fetchRanges } from '../src/api/ranges';
import { fetchStatus } from '../src/api/status';
import { fetchCurrentWeather } from '../src/api/current-weather';
import { offlineStore, syncer } from '../src/offline';
import type { QueuedReading, QueueState } from '../src/offline/store';
import { updating } from '../src/updating';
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

const base: DueStatus = {
  today: '2026-12-20',
  target_time: '17:00',
  open: null,
  missed: [],
  next: '2026-12-25',
  last_reading: null,
  recorded: [],
};
const lastReading: LastReading = {
  reading_date: '2026-12-15',
  read_on: '2026-12-16',
  reading_time: '16:58',
  current_tenths: -37,
  min_tenths: -52,
  max_tenths: null,
};

function queued(readingDate: string, state: QueueState = { kind: 'pending' }): QueuedReading {
  return {
    readingDate,
    queuedAt: '2026-12-20T15:45:00.000Z',
    state,
    request: {
      client_uuid: `uuid-${readingDate}`,
      version: null,
      read_on: readingDate,
      reading_time: '16:40',
      current_tenths: 12,
      min_tenths: -3,
      max_tenths: 40,
      confirmed: false,
    },
  };
}

async function render(due: Partial<DueStatus> = {}) {
  vi.mocked(fetchDueStatus).mockResolvedValue({ ...base, ...due });
  const result = await mountWithRouter(HomeView);
  await settle();
  return result.wrapper;
}

describe('HomeView', () => {
  enableAutoUnmount(afterEach);

  beforeEach(() => {
    vi.useFakeTimers({ toFake: ['setInterval', 'clearInterval', 'Date'] });
    // Handy-Ansicht; die Übersicht am Desktop prüft HomeDesktop.test.ts.
    vi.stubGlobal('matchMedia', () => ({
      matches: false,
      addEventListener: vi.fn(),
      removeEventListener: vi.fn(),
    }));
    // 15:55 Uhr in Berlin (Winterzeit, UTC+1).
    vi.setSystemTime(new Date('2026-12-20T14:55:00Z'));
    vi.mocked(fetchDueStatus).mockReset();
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

  it('zeigt das aktuelle Wetter der Station, sobald es eins gibt', async () => {
    vi.mocked(fetchCurrentWeather).mockResolvedValue({
      station_name: 'Musterstadt-Süd',
      temperature: { tenths: 64, measured_at: '2026-12-20T14:50:00Z' },
      period: null,
      weather: null,
    });
    const wrapper = await render();

    expect(wrapper.get('[data-test="current-weather"]').text()).toContain('Jetzt6,4 °C');
  });

  it('zeigt ohne Station oder Verbindung keinen Wetterblock', async () => {
    const without = await render();
    expect(without.find('[data-test="current-weather"]').exists()).toBe(false);

    vi.mocked(fetchCurrentWeather).mockRejectedValue(new TypeError('offline'));
    const failed = await render();
    expect(failed.find('[data-test="current-weather"]').exists()).toBe(false);
    expect(failed.find('[data-test="today"]').exists()).toBe(true);
  });

  it('zeigt Symbole vor „Frühere Werte“ und „Auswertung“', async () => {
    const wrapper = await render();

    expect(wrapper.get('[data-test="history"] svg').attributes('data-icon')).toBe('history');
    expect(wrapper.get('[data-test="analysis"] svg').attributes('data-icon')).toBe('analysis');
    expect(wrapper.get('[data-test="history"]').text()).toBe('Frühere Werte');
  });

  it('legt die letzten 24 Monate für unterwegs ab', async () => {
    vi.mocked(fetchReadings).mockResolvedValue([
      {
        reading_date: '2026-12-15',
        read_on: null,
        reading_time: null,
        current_tenths: 12,
        min_tenths: null,
        max_tenths: null,
        version: 1,
        note: null,
      },
    ]);
    await render();
    await settle();

    expect(fetchReadings).toHaveBeenCalledWith(expect.anything(), '2025-01-01', '2026-12-20');
    expect(await offlineStore.readCache('recent-readings')).toMatchObject({
      from: '2025-01-01',
      readings: [{ reading_date: '2026-12-15' }],
    });
  });

  it('lädt die letzten 24 Monate neu, sobald das Netz zurück ist', async () => {
    vi.mocked(fetchReadings).mockRejectedValueOnce(new Error('offline'));
    await render();
    await settle();
    expect(await offlineStore.readCache('recent-readings')).toBeUndefined();

    window.dispatchEvent(new Event('online'));
    await settle();

    expect(await offlineStore.readCache('recent-readings')).toMatchObject({ readings: [] });
  });

  // Name und „Einstellungen“ stehen im App-Kopf, siehe AppShell.test.ts.
  it('zeigt Datum und Version', async () => {
    const wrapper = await render();

    expect(wrapper.get('[data-test="today"]').text()).toBe('Sonntag, 20. Dezember');
    expect(wrapper.text()).toContain('Version 0.1.0 vom 26. Dezember 2026');
    // Das Commit-Kürzel steht nur auf der Über-Seite (SPEC 6.5).
    expect(wrapper.text()).not.toContain('abc1234');
  });

  it('meldet einen nicht erreichbaren Server nur einmal', async () => {
    vi.mocked(fetchStatus).mockRejectedValue(new Error('offline'));
    vi.mocked(fetchDueStatus).mockRejectedValue(new Error('offline'));

    const { wrapper } = await mountWithRouter(HomeView);
    await settle();

    const alerts = wrapper.findAll('[role="alert"]').map((alert) => alert.text());
    expect(alerts).toEqual([expect.stringContaining('Keine Verbindung')]);
    expect(wrapper.text()).not.toContain('nicht erreichbar');
    expect(wrapper.text()).not.toContain('Version');
  });

  it('meldet ohne Netz nur oben, dass der letzte Stand angezeigt wird', async () => {
    await offlineStore.writeCache('due', base);
    vi.mocked(fetchStatus).mockRejectedValue(new TypeError('offline'));
    vi.mocked(fetchDueStatus).mockRejectedValue(new TypeError('offline'));

    const { wrapper } = await mountWithRouter(HomeView);
    await settle();

    expect(wrapper.find('[data-test="offline"]').exists()).toBe(true);
    expect(wrapper.text()).not.toContain('nicht erreichbar');
  });

  it('überlässt während einer Aktualisierung die Meldung dem Hinweis der App', async () => {
    await offlineStore.writeCache('due', base);
    const updatingError = new ApiError(503, 'updating', { code: 'updating' });
    vi.mocked(fetchStatus).mockRejectedValue(updatingError);
    vi.mocked(fetchDueStatus).mockRejectedValue(updatingError);
    updating.value = true;

    const { wrapper } = await mountWithRouter(HomeView);
    await settle();

    expect(wrapper.find('[data-test="today"]').exists()).toBe(true);
    expect(wrapper.find('[data-test="offline"]').exists()).toBe(false);
    expect(wrapper.findAll('[role="alert"]')).toHaveLength(0);
    updating.value = false;
  });

  it('meldet während einer Aktualisierung auch ohne gespeicherten Stand keinen Fehler', async () => {
    vi.mocked(fetchStatus).mockRejectedValue(new Error('offline'));
    vi.mocked(fetchDueStatus).mockRejectedValue(new ApiError(503, 'updating'));
    updating.value = true;

    const { wrapper } = await mountWithRouter(HomeView);
    await settle();

    expect(wrapper.findAll('[role="alert"]')).toHaveLength(0);
    updating.value = false;
  });

  it('zeigt am Ablesetag Uhrzeit und Abstand zur Ablesezeit', async () => {
    const wrapper = await render({
      open: { reading_date: '2026-12-20', state: 'today', window_end: '2026-12-22' },
    });
    const card = wrapper.get('[data-test="due-today"]');

    expect(card.text()).toContain('Heute ist Ablesetag');
    expect(card.text()).toContain('Jetzt 15:55 Uhr');
    expect(card.text()).toContain('Noch 1 Std. 5 Min. bis 17 Uhr');
    expect(wrapper.get('a[href="/capture/2026-12-20"]').text()).toBe('Werte eintragen');
  });

  it('lässt die Uhr mitlaufen', async () => {
    const wrapper = await render({
      open: { reading_date: '2026-12-20', state: 'today', window_end: '2026-12-22' },
    });

    await vi.advanceTimersByTimeAsync(65 * 60_000);
    expect(wrapper.text()).toContain('Genau 17 Uhr');

    await vi.advanceTimersByTimeAsync(20 * 60_000);
    expect(wrapper.text()).toContain('Jetzt 17:20 Uhr');
    expect(wrapper.text()).toContain('20 Min. nach 17 Uhr');
  });

  it('nennt nach dem Stichtag die fehlenden Werte und bis wann es geht', async () => {
    const wrapper = await render({
      today: '2026-12-27',
      open: { reading_date: '2026-12-25', state: 'late', window_end: '2026-12-28' },
    });
    const card = wrapper.get('[data-test="late"]');

    expect(card.text()).toContain('Die Werte vom 25. Dezember fehlen noch');
    expect(card.text()).toContain('Möglich bis Montag, 28. Dezember.');
    expect(wrapper.get('a[href="/capture/2026-12-25"]').text()).toBe('Jetzt nachtragen');
    expect(wrapper.text()).not.toContain('Jetzt 15:55');
  });

  it('bietet ab der Mitte vor dem Stichtag die Eingabe schon an', async () => {
    const wrapper = await render({
      today: '2026-12-23',
      open: { reading_date: '2026-12-25', state: 'early', window_end: '2026-12-28' },
    });

    expect(wrapper.get('[data-test="early"]').text()).toContain(
      'Nächste Ablesung: Freitag, 25. Dezember, gegen 17 Uhr',
    );
    expect(wrapper.get('a[href="/capture/2026-12-25"]').text()).toBe(
      'Werte für den 25. Dezember eintragen',
    );
  });

  it('meldet, wenn alles eingetragen ist, mit nächster Ablesung', async () => {
    const wrapper = await render({ today: '2026-12-26', next: '2026-12-31', target_time: '16:30' });

    expect(wrapper.get('[data-test="all-done"]').text()).toContain(
      'Nächste Ablesung: Donnerstag, 31. Dezember, gegen 16:30 Uhr',
    );
    expect(wrapper.find('[data-test="missed"]').exists()).toBe(false);
  });

  it('nennt verpasste Stichtage zum Nachtragen vom Zettel', async () => {
    const wrapper = await render({ missed: ['2026-12-10', '2026-12-15'] });
    const missed = wrapper.get('[data-test="missed"]');

    expect(missed.text()).toContain('Ohne Wert');
    expect(missed.text()).toContain('10. Dezember');
    expect(missed.get('a[href="/capture/2026-12-15"]').text()).toBe('Vom Zettel nachtragen');
    expect(missed.findAll('a')).toHaveLength(2);
  });

  it('zeigt die letzte Ablesung mit echtem Tag und Uhrzeit', async () => {
    const wrapper = await render({ last_reading: lastReading });
    const last = wrapper.get('[data-test="last-reading"]').text();

    expect(last).toContain(
      'Zuletzt eingetragen: 15. Dezember, abgelesen am 16. Dezember um 16:58 Uhr',
    );
    expect(last).toContain('Abgelesen');
    expect(last).toContain('Tiefster Wert');
    expect(last).toContain('Höchster Wert');
    expect(last).toContain('\u22123,7 °C');
    expect(last).toContain('\u22125,2 °C');
    expect(last).toContain('–');
  });

  it('zeigt die letzte Ablesung auch ohne bekannten Zeitpunkt', async () => {
    const wrapper = await render({
      last_reading: { ...lastReading, read_on: null, reading_time: null, current_tenths: 0 },
    });
    const last = wrapper.get('[data-test="last-reading"]').text();

    expect(last).toContain('Zuletzt eingetragen: 15. Dezember');
    expect(last).not.toContain('Uhr');
    expect(last).toContain('0,0 °C');
  });

  it('führt zu den früheren Werten', async () => {
    const wrapper = await render();

    expect(wrapper.get('a[href="/history"]').text()).toBe('Frühere Werte');
    expect(wrapper.get('a[href="/analysis"]').text()).toBe('Auswertung');
  });

  it('bietet die letzten Werte an, wenn alles eingetragen ist', async () => {
    const wrapper = await render({ last_reading: lastReading });

    expect(wrapper.get('[data-test="last-values"]').attributes('href')).toBe('/day/2026-12-15');
    expect(wrapper.get('[data-test="last-values"]').text()).toBe('Letzte Werte ansehen');
  });

  it('bietet keine letzten Werte an, solange es keine gibt', async () => {
    const wrapper = await render();

    expect(wrapper.find('[data-test="last-values"]').exists()).toBe(false);
  });

  it('lässt die letzte Ablesung weg, solange es keine gibt', async () => {
    const wrapper = await render();

    expect(wrapper.find('[data-test="last-reading"]').exists()).toBe(false);
  });

  it('lädt nach Mitternacht den neuen Tag', async () => {
    vi.setSystemTime(new Date('2026-12-20T22:59:58Z'));
    await render();
    expect(fetchDueStatus).toHaveBeenCalledTimes(1);

    vi.mocked(fetchDueStatus).mockResolvedValue({ ...base, today: '2026-12-21' });
    await vi.advanceTimersByTimeAsync(3000);

    expect(fetchDueStatus).toHaveBeenCalledTimes(2);
  });

  it('lädt neu, wenn die App wieder in den Vordergrund kommt', async () => {
    await render();
    Object.defineProperty(document, 'visibilityState', { value: 'hidden', configurable: true });
    document.dispatchEvent(new Event('visibilitychange'));
    await settle();
    expect(fetchDueStatus).toHaveBeenCalledTimes(1);

    Object.defineProperty(document, 'visibilityState', { value: 'visible', configurable: true });
    document.dispatchEvent(new Event('visibilitychange'));
    await settle();
    expect(fetchDueStatus).toHaveBeenCalledTimes(2);
  });

  it('fragt nicht doppelt, solange eine Anfrage läuft', async () => {
    vi.mocked(fetchDueStatus).mockReturnValue(new Promise(() => undefined));
    await mountWithRouter(HomeView);

    document.dispatchEvent(new Event('visibilitychange'));

    expect(fetchDueStatus).toHaveBeenCalledTimes(1);
  });

  it('räumt die Uhr beim Verlassen auf', async () => {
    const wrapper = await render();

    wrapper.unmount();

    expect(vi.getTimerCount()).toBe(0);
  });
  describe('ohne Netz und mit Warteschlange', () => {
    it('speichert Stand und Spannen für später', async () => {
      const ranges = [{ month: 12, slot: 4, current: [-80, 90], min: null, max: null }];
      vi.mocked(fetchRanges).mockResolvedValue(ranges as never);
      await render({ recorded: ['2026-12-15'] });

      expect(await offlineStore.readCache('due')).toMatchObject({ recorded: ['2026-12-15'] });
      expect(await offlineStore.readCache('ranges')).toEqual(ranges);
    });

    it('zeigt ohne Netz den letzten Stand, gerechnet mit der Uhr des Geräts', async () => {
      await offlineStore.writeCache('due', {
        ...base,
        today: '2026-12-15',
        recorded: [
          '2026-11-20',
          '2026-11-25',
          '2026-11-30',
          '2026-12-05',
          '2026-12-10',
          '2026-12-15',
        ],
        last_reading: lastReading,
      });
      vi.mocked(fetchDueStatus).mockRejectedValue(new TypeError('offline'));
      vi.mocked(fetchRanges).mockRejectedValue(new TypeError('offline'));

      const { wrapper } = await mountWithRouter(HomeView);
      await settle();

      expect(wrapper.get('[data-test="offline"]').text()).toContain('Kein Internet');
      expect(wrapper.get('[data-test="today"]').text()).toBe('Sonntag, 20. Dezember');
      expect(wrapper.find('[data-test="due-today"]').exists()).toBe(true);
      expect(wrapper.get('[data-test="last-reading"]').text()).toContain('15. Dezember');
    });

    it('meldet fehlende Verbindung, wenn es keinen gespeicherten Stand gibt', async () => {
      vi.mocked(fetchDueStatus).mockRejectedValue(new TypeError('offline'));

      const { wrapper } = await mountWithRouter(HomeView);
      await settle();

      expect(wrapper.text()).toContain('Keine Verbindung');
      expect(wrapper.find('[data-test="today"]').exists()).toBe(false);
    });

    it('zeigt einem abgemeldeten Gerät keinen alten Stand', async () => {
      await offlineStore.writeCache('due', base);
      vi.mocked(fetchDueStatus).mockRejectedValue(new ApiError(401, 'unauthenticated'));

      const { wrapper } = await mountWithRouter(HomeView);
      await settle();

      expect(wrapper.find('[data-test="today"]').exists()).toBe(false);
      expect(wrapper.find('[data-test="offline"]').exists()).toBe(false);
    });

    it('zählt einen wartenden Eintrag als erfasst und nennt ihn', async () => {
      await offlineStore.put(queued('2026-12-20'));
      const wrapper = await render({
        open: { reading_date: '2026-12-20', state: 'today', window_end: '2026-12-22' },
        next: '2026-12-20',
        recorded: [
          '2026-11-20',
          '2026-11-25',
          '2026-11-30',
          '2026-12-05',
          '2026-12-10',
          '2026-12-15',
        ],
        last_reading: lastReading,
      });

      expect(wrapper.get('[data-test="pending"]').text()).toBe(
        '1 Ablesung wartet auf Übertragung.',
      );
      expect(wrapper.find('[data-test="all-done"]').exists()).toBe(true);
      const last = wrapper.get('[data-test="last-reading"]').text();
      expect(last).toContain('20. Dezember');
      expect(last).toContain('Noch nicht übertragen.');
      expect(wrapper.find('[data-test="offline"]').exists()).toBe(false);
    });

    it('nennt mehrere wartende Einträge und Einträge zum Ansehen', async () => {
      await offlineStore.put(queued('2026-12-15'));
      await offlineStore.put(queued('2026-12-20'));
      await offlineStore.put(queued('2026-12-10', { kind: 'conflict', server: null }));
      const wrapper = await render();

      expect(wrapper.get('[data-test="pending"]').text()).toBe(
        '2 Ablesungen warten auf Übertragung.',
      );
      const check = wrapper.get('[data-test="to-check"]');
      expect(check.text()).toContain('Ablesung vom 10. Dezember');
      expect(check.get('a[href="/capture/2026-12-10"]').text()).toBe('Ansehen');
      expect(wrapper.find('[data-test="last-pending"]').exists()).toBe(true);
    });

    it('überträgt beim Zurückkehren in den Vordergrund und lädt nach einer Übertragung neu', async () => {
      const run = vi.spyOn(syncer, 'run');
      await render();
      Object.defineProperty(document, 'visibilityState', { value: 'visible', configurable: true });
      document.dispatchEvent(new Event('visibilitychange'));
      await settle();
      expect(run).toHaveBeenCalled();
      const calls = vi.mocked(fetchDueStatus).mock.calls.length;

      await syncer.submit('2026-12-20', queued('2026-12-20').request, new Date());
      await settle();

      expect(vi.mocked(fetchDueStatus).mock.calls.length).toBeGreaterThan(calls);
      run.mockRestore();
    });

    it('nimmt die Meldung „nicht erreichbar“ zurück, sobald der Server wieder antwortet', async () => {
      vi.mocked(fetchStatus).mockRejectedValueOnce(new TypeError('offline'));
      const wrapper = await render();
      expect(wrapper.text()).toContain('nicht erreichbar');

      window.dispatchEvent(new Event('online'));
      await settle();

      expect(wrapper.text()).not.toContain('nicht erreichbar');
      expect(wrapper.text()).toContain('Version 0.1.0');
    });

    it('meldet einen Server, der beim Zurückkehren nicht mehr antwortet', async () => {
      const wrapper = await render();
      vi.mocked(fetchStatus).mockRejectedValueOnce(new TypeError('offline'));

      Object.defineProperty(document, 'visibilityState', { value: 'visible', configurable: true });
      document.dispatchEvent(new Event('visibilitychange'));
      await settle();

      expect(wrapper.text()).toContain('nicht erreichbar');
    });

    it('übersteht eine nicht nutzbare IndexedDB', async () => {
      Object.defineProperty(globalThis, 'indexedDB', {
        value: undefined,
        configurable: true,
        writable: true,
      });
      vi.mocked(fetchDueStatus).mockRejectedValueOnce(new TypeError('offline'));

      const { wrapper } = await mountWithRouter(HomeView);
      await settle();
      expect(wrapper.text()).toContain('Keine Verbindung');

      vi.mocked(fetchDueStatus).mockResolvedValue(base);
      document.dispatchEvent(new Event('visibilitychange'));
      await settle();
      expect(wrapper.find('[data-test="all-done"]').exists()).toBe(true);
    });
  });
});
