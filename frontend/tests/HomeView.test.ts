import { enableAutoUnmount, flushPromises } from '@vue/test-utils';
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import { fetchDueStatus, type DueStatus, type LastReading } from '../src/api/due';
import { fetchStatus } from '../src/api/status';
import HomeView from '../src/views/HomeView.vue';
import { mountWithRouter } from './support/mountWithRouter';

vi.mock('../src/api/status', () => ({ fetchStatus: vi.fn() }));
vi.mock('../src/api/due', () => ({ fetchDueStatus: vi.fn() }));

const base: DueStatus = {
  today: '2026-12-20',
  target_time: '17:00',
  open: null,
  missed: [],
  next: '2026-12-25',
  last_reading: null,
};
const lastReading: LastReading = {
  reading_date: '2026-12-15',
  read_on: '2026-12-16',
  reading_time: '16:58',
  current_tenths: -37,
  min_tenths: -52,
  max_tenths: null,
};

async function render(due: Partial<DueStatus> = {}) {
  vi.mocked(fetchDueStatus).mockResolvedValue({ ...base, ...due });
  const result = await mountWithRouter(HomeView);
  await flushPromises();
  return result.wrapper;
}

describe('HomeView', () => {
  enableAutoUnmount(afterEach);

  beforeEach(() => {
    vi.useFakeTimers({ toFake: ['setInterval', 'clearInterval', 'Date'] });
    // 15:55 Uhr in Berlin (Winterzeit, UTC+1).
    vi.setSystemTime(new Date('2026-12-20T14:55:00Z'));
    vi.mocked(fetchDueStatus).mockReset();
    vi.mocked(fetchStatus).mockReset().mockResolvedValue({
      version: '0.1.0',
      build_date: '2026-12-26',
      commit: 'abc1234',
      repository_url: null,
    });
  });

  afterEach(() => vi.useRealTimers());

  it('zeigt Name, Datum, Einstellungen und Version', async () => {
    const wrapper = await render();

    expect(wrapper.text()).toContain('Gradmesser');
    expect(wrapper.text()).toContain('Temperaturen seit 1979');
    expect(wrapper.get('[data-test="today"]').text()).toBe('Sonntag, 20. Dezember');
    expect(wrapper.get('a[href="/settings"]').text()).toBe('Einstellungen');
    expect(wrapper.text()).toContain('Version 0.1.0 vom 26. Dezember 2026');
    expect(wrapper.text()).toContain('abc1234');
  });

  it('meldet einen nicht erreichbaren Server', async () => {
    vi.mocked(fetchStatus).mockRejectedValue(new Error('offline'));
    vi.mocked(fetchDueStatus).mockRejectedValue(new Error('offline'));

    const { wrapper } = await mountWithRouter(HomeView);
    await flushPromises();

    const alerts = wrapper.findAll('[role="alert"]').map((alert) => alert.text());
    expect(alerts).toHaveLength(2);
    expect(alerts[1]).toContain('nicht erreichbar');
    expect(wrapper.text()).not.toContain('Version');
  });

  it('zeigt am Ablesetag Uhrzeit und Abstand zum Richtwert', async () => {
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
    await flushPromises();
    expect(fetchDueStatus).toHaveBeenCalledTimes(1);

    Object.defineProperty(document, 'visibilityState', { value: 'visible', configurable: true });
    document.dispatchEvent(new Event('visibilitychange'));
    await flushPromises();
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
});
