import { enableAutoUnmount, flushPromises } from '@vue/test-utils';
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import { fetchDueStatus, type DueStatus } from '../src/api/due';
import { fetchStatus } from '../src/api/status';
import HomeView from '../src/views/HomeView.vue';
import { mountWithRouter } from './support/mountWithRouter';

vi.mock('../src/api/status', () => ({ fetchStatus: vi.fn() }));
vi.mock('../src/api/due', () => ({ fetchDueStatus: vi.fn() }));

const base: DueStatus = {
  today: '2026-12-20',
  target_time: '17:00',
  due_today: null,
  overdue: [],
  next: '2026-12-25',
  last_reading: null,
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

  it('zeigt Name, Untertitel, Einstellungen und Version', async () => {
    const wrapper = await render();

    expect(wrapper.text()).toContain('Gradmesser');
    expect(wrapper.text()).toContain('Temperaturen seit 1979');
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

  it('zeigt am offenen Ablesetag Datum, Uhrzeit und Abstand zum Richtwert', async () => {
    const wrapper = await render({ due_today: '2026-12-20' });
    const card = wrapper.get('[data-test="due-today"]');

    expect(wrapper.get('[data-test="today"]').text()).toBe('Sonntag, 20. Dezember');
    expect(card.text()).toContain('Heute ist Ablesetag');
    expect(card.text()).toContain('Jetzt 15:55 Uhr');
    expect(card.text()).toContain('Noch 1 Std. 5 Min. bis 17 Uhr');
    expect(wrapper.get('a[href="/capture/2026-12-20"]').text()).toBe('Werte eintragen');
  });

  it('lässt die Uhr mitlaufen', async () => {
    const wrapper = await render({ due_today: '2026-12-20' });

    await vi.advanceTimersByTimeAsync(65 * 60_000);
    expect(wrapper.text()).toContain('Genau 17 Uhr');

    await vi.advanceTimersByTimeAsync(20 * 60_000);
    expect(wrapper.text()).toContain('Jetzt 17:20 Uhr');
    expect(wrapper.text()).toContain('20 Min. nach 17 Uhr');
  });

  it('bietet neben heute den ältesten offenen Tag als zweiten Knopf an', async () => {
    const wrapper = await render({
      due_today: '2026-12-20',
      overdue: ['2026-12-10', '2026-12-15'],
    });

    const links = wrapper.findAll('main a');
    expect(links.map((link) => link.text())).toEqual([
      'Werte eintragen',
      'Werte vom 10. Dezember nachtragen',
    ]);
    expect(links[1]?.attributes('href')).toBe('/capture/2026-12-10');
  });

  it('nennt überfällige Tage, den ältesten zuerst', async () => {
    const wrapper = await render({ today: '2026-12-22', overdue: ['2026-12-15', '2026-12-20'] });
    const card = wrapper.get('[data-test="overdue"]');

    expect(card.text()).toContain('Die Werte vom 15. Dezember fehlen noch');
    expect(card.text()).toContain('Außerdem offen: 20. Dezember');
    expect(wrapper.get('a[href="/capture/2026-12-15"]').text()).toBe('Jetzt nachtragen');
    expect(wrapper.text()).not.toContain('Jetzt 15:55');
  });

  it('nennt bei nur einem offenen Tag keine weiteren', async () => {
    const wrapper = await render({ today: '2026-12-22', overdue: ['2026-12-20'] });

    expect(wrapper.text()).not.toContain('Außerdem offen');
  });

  it('meldet, wenn alles eingetragen ist, mit nächster Ablesung und letzten Werten', async () => {
    const wrapper = await render({
      today: '2026-12-22',
      last_reading: {
        reading_date: '2026-12-20',
        reading_time: '17:04',
        current_tenths: -37,
        min_tenths: -52,
        max_tenths: null,
      },
    });

    expect(wrapper.get('[data-test="all-done"]').text()).toContain(
      'Nächste Ablesung: Freitag, 25. Dezember, gegen 17 Uhr',
    );
    const last = wrapper.get('[data-test="last-reading"]').text();
    expect(last).toContain('Zuletzt eingetragen: 20. Dezember, 17:04 Uhr');
    expect(last).toContain('Abgelesen');
    expect(last).toContain('Tiefster Wert');
    expect(last).toContain('Höchster Wert');
    expect(last).not.toContain('Jetzt');
    expect(last).toContain('−3,7 °C');
    expect(last).toContain('−5,2 °C');
    expect(last).toContain('–');
  });

  it('zeigt die letzte Ablesung auch ohne bekannte Uhrzeit', async () => {
    const wrapper = await render({
      today: '2026-12-22',
      target_time: '16:30',
      last_reading: {
        reading_date: '2026-12-20',
        reading_time: null,
        current_tenths: 0,
        min_tenths: null,
        max_tenths: 41,
      },
    });

    expect(wrapper.text()).toContain('gegen 16:30 Uhr');
    const last = wrapper.get('[data-test="last-reading"]').text();
    expect(last).toContain('Zuletzt eingetragen: 20. Dezember');
    expect(last).not.toContain('Uhr');
    expect(last).toContain('0,0 °C');
    expect(last).toContain('4,1 °C');
  });

  it('lädt nach Mitternacht den neuen Tag', async () => {
    vi.setSystemTime(new Date('2026-12-20T22:59:58Z'));
    await render({ last_reading: null });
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

  it('zeigt Datum und letzte Ablesung in jedem Zustand', async () => {
    const last_reading = {
      reading_date: '2026-12-15',
      reading_time: '16:58',
      current_tenths: 12,
      min_tenths: -8,
      max_tenths: 45,
    };

    for (const due of [
      { due_today: '2026-12-20', last_reading },
      { today: '2026-12-22', overdue: ['2026-12-20'], last_reading },
      { today: '2026-12-22', last_reading },
    ]) {
      const wrapper = await render(due);
      expect(wrapper.find('[data-test="today"]').exists()).toBe(true);
      expect(wrapper.get('[data-test="last-reading"]').text()).toContain(
        'Zuletzt eingetragen: 15. Dezember, 16:58 Uhr',
      );
      wrapper.unmount();
    }
  });

  it('lässt die letzte Ablesung weg, solange es keine gibt', async () => {
    const wrapper = await render({ due_today: '2026-12-20' });

    expect(wrapper.find('[data-test="last-reading"]').exists()).toBe(false);
  });
});
