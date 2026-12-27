import { enableAutoUnmount, flushPromises, mount } from '@vue/test-utils';
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import { updating } from '../src/updating';
import { ApiError } from '../src/api/client';
import { fetchSettings, saveReminderPreferences } from '../src/api/settings';
import ReminderCard from '../src/components/ReminderCard.vue';
import { disablePush, enablePush, pushSupport } from '../src/push-device';
import { offerReminder, reminderOffered } from '../src/reminder-offer';
import { resetSession, setSession } from '../src/session';
import { buttonWithText } from './support/buttons';
import { settingsData } from './support/settings-data';

vi.mock('../src/api/settings', () => ({
  fetchSettings: vi.fn(),
  saveReminderPreferences: vi.fn(),
}));
vi.mock('../src/push-device', () => ({
  pushSupport: vi.fn(),
  enablePush: vi.fn(),
  disablePush: vi.fn(),
}));

function asRecorder(): void {
  setSession({
    user: { display_name: 'Vater', role: 'recorder' },
    device: { id: 2, label: 'Handy' },
  });
}

function hasButton(wrapper: ReturnType<typeof mount>, text: string): boolean {
  return wrapper.findAll('button').some((button) => button.text() === text);
}

async function render() {
  const wrapper = mount(ReminderCard);
  await flushPromises();
  return wrapper;
}

describe('ReminderCard', () => {
  enableAutoUnmount(afterEach);

  beforeEach(() => {
    localStorage.clear();
    asRecorder();
    vi.mocked(fetchSettings).mockReset().mockResolvedValue(settingsData());
    vi.mocked(saveReminderPreferences).mockReset();
    vi.mocked(pushSupport).mockReset().mockReturnValue('default');
    vi.mocked(enablePush).mockReset().mockResolvedValue({ kind: 'enabled', test: 'sent' });
    vi.mocked(disablePush).mockReset().mockResolvedValue();
  });

  afterEach(() => resetSession());

  it('schaltet die Erinnerung ein und kündigt die Testnachricht an', async () => {
    offerReminder();
    const wrapper = await render();

    await buttonWithText(wrapper, 'Erinnerung einschalten').trigger('click');
    await flushPromises();

    expect(enablePush).toHaveBeenCalledWith('BPublicKeyExample');
    expect(wrapper.get('[role="status"]').text()).toBe(
      'Eingeschaltet. Gleich kommt eine Testnachricht.',
    );
    expect(wrapper.get('[data-test="reminder-state"]').text()).toContain('eingeschaltet');
    expect(reminderOffered()).toBe(false);
  });

  it.each([
    [{ kind: 'enabled', test: 'failed' }, 'Testnachricht ließ sich nicht senden'],
    [{ kind: 'enabled', test: 'expired' }, 'Bitte noch einmal einschalten'],
    [{ kind: 'denied' }, 'gesperrt'],
    [{ kind: 'unavailable' }, 'neu laden'],
  ] as const)('meldet %j', async (result, text) => {
    vi.mocked(enablePush).mockResolvedValue(result);
    const wrapper = await render();

    await buttonWithText(wrapper, 'Erinnerung einschalten').trigger('click');
    await flushPromises();

    expect(wrapper.get('[role="alert"]').text()).toContain(text);
  });

  it('bleibt nach abgelaufener Testnachricht ausgeschaltet', async () => {
    vi.mocked(enablePush).mockResolvedValue({ kind: 'enabled', test: 'expired' });
    const wrapper = await render();

    await buttonWithText(wrapper, 'Erinnerung einschalten').trigger('click');
    await flushPromises();

    expect(wrapper.find('[data-test="reminder-state"]').exists()).toBe(false);
  });

  it('meldet Verbindungsfehler beim Einschalten', async () => {
    vi.mocked(enablePush).mockRejectedValue(new Error('offline'));
    const wrapper = await render();

    await buttonWithText(wrapper, 'Erinnerung einschalten').trigger('click');
    await flushPromises();

    expect(wrapper.get('[role="alert"]').text()).toContain('Keine Verbindung');
  });

  it('schaltet aus', async () => {
    vi.mocked(fetchSettings).mockResolvedValue(
      settingsData({ push: { public_key: 'BPublicKeyExample', subscribed: true } }),
    );
    const wrapper = await render();

    await buttonWithText(wrapper, 'Erinnerung ausschalten').trigger('click');
    await flushPromises();

    expect(disablePush).toHaveBeenCalled();
    expect(wrapper.get('[role="status"]').text()).toContain('ausgeschaltet');
    expect(hasButton(wrapper, 'Erinnerung einschalten')).toBe(true);
  });

  it('meldet Verbindungsfehler beim Ausschalten', async () => {
    vi.mocked(fetchSettings).mockResolvedValue(
      settingsData({ push: { public_key: 'BPublicKeyExample', subscribed: true } }),
    );
    vi.mocked(disablePush).mockRejectedValue(new Error('offline'));
    const wrapper = await render();

    await buttonWithText(wrapper, 'Erinnerung ausschalten').trigger('click');
    await flushPromises();

    expect(wrapper.get('[role="alert"]').text()).toContain('Keine Verbindung');
  });

  it.each([
    ['unsupported', 'kann keine Erinnerungen empfangen'],
    ['denied', 'gesperrt'],
  ] as const)('erklärt den Zustand %s', async (support, text) => {
    vi.mocked(pushSupport).mockReturnValue(support);
    const wrapper = await render();

    expect(wrapper.text()).toContain(text);
    expect(hasButton(wrapper, 'Erinnerung einschalten')).toBe(false);
  });

  it('erklärt fehlende Einrichtung auf dem Server', async () => {
    vi.mocked(fetchSettings).mockResolvedValue(
      settingsData({ push: { public_key: null, subscribed: false } }),
    );
    const wrapper = await render();

    expect(wrapper.text()).toContain('auf dem Server noch nicht eingerichtet');
  });

  it('zeigt dem Admin nur die Zeiten', async () => {
    setSession({ user: { display_name: 'Sohn', role: 'admin' }, device: { id: 1, label: 'PC' } });
    const wrapper = await render();

    expect(wrapper.text()).toContain('nur an die Geräte des Ablesers');
    expect(wrapper.find('[data-test="reminder-times"]').exists()).toBe(true);
    expect(hasButton(wrapper, 'Erinnerung einschalten')).toBe(false);
  });

  it('speichert Vorlauf und zweite Uhrzeit', async () => {
    const saved = settingsData({
      reminders: {
        before_enabled: true,
        after_enabled: true,
        lead_minutes: 30,
        after_time: '19:30',
      },
    });
    vi.mocked(saveReminderPreferences).mockResolvedValue(saved);
    const wrapper = await render();

    const options = wrapper.findAll('[data-test="lead-minutes"] option').map((o) => o.text());
    expect(options).toEqual(['15 Minuten', '30 Minuten', '45 Minuten', '60 Minuten']);
    await wrapper.get('[data-test="lead-minutes"]').setValue('30');
    await wrapper.get('[data-test="after-time"]').setValue('19:30');
    await wrapper.get('[data-test="reminder-times"]').trigger('submit');
    await flushPromises();

    expect(saveReminderPreferences).toHaveBeenCalledWith(expect.anything(), saved.reminders);
    expect(wrapper.get('[data-test="reminder-times"] [role="status"]').text()).toBe('Gespeichert.');
  });

  it('blendet Vorlauf und Uhrzeit aus, wenn die Erinnerung aus ist', async () => {
    const wrapper = await render();

    await wrapper.get('[data-test="before-enabled"]').setValue(false);
    await wrapper.get('[data-test="after-enabled"]').setValue(false);

    expect(wrapper.find('[data-test="lead-minutes"]').exists()).toBe(false);
    expect(wrapper.find('[data-test="after-time"]').exists()).toBe(false);
  });

  it.each([
    [new ApiError(422, 'reminder_after_time_invalid'), 'zwischen 12:00 und 20:45'],
    [new Error('offline'), 'Keine Verbindung'],
    [new ApiError(503, 'updating', { code: 'updating' }), 'in einer Minute noch einmal'],
  ])('meldet Fehler beim Speichern', async (error, text) => {
    vi.mocked(saveReminderPreferences).mockRejectedValue(error);
    const wrapper = await render();

    await wrapper.get('[data-test="reminder-times"]').trigger('submit');
    await flushPromises();

    expect(wrapper.get('[role="alert"]').text()).toContain(text);
  });

  it('meldet, wenn die Einstellungen nicht laden', async () => {
    vi.mocked(fetchSettings).mockRejectedValue(new Error('offline'));
    const wrapper = await render();

    expect(wrapper.get('[role="alert"]').text()).toContain('Keine Verbindung');
  });
  describe('Erinnerung während einer Aktualisierung', () => {
    afterEach(() => {
      updating.value = false;
    });

    it('meldet einen Ladefehler nicht zusätzlich zum Hinweis der App', async () => {
      vi.mocked(fetchSettings).mockRejectedValue(new Error('offline'));
      updating.value = true;

      const wrapper = await render();

      expect(wrapper.find('[role="alert"]').exists()).toBe(false);
    });

    it('sagt beim Ein- und Ausschalten, dass gleich ein neuer Versuch klappt', async () => {
      vi.mocked(enablePush).mockRejectedValue(new ApiError(503, 'updating', { code: 'updating' }));
      const wrapper = await render();
      await buttonWithText(wrapper, 'Erinnerung einschalten').trigger('click');
      await flushPromises();
      expect(wrapper.get('[role="alert"]').text()).toBe(
        'Gradmesser wird gerade aktualisiert. Bitte in einer Minute noch einmal versuchen.',
      );

      vi.mocked(fetchSettings).mockResolvedValue(
        settingsData({ push: { public_key: 'BPublicKeyExample', subscribed: true } }),
      );
      vi.mocked(disablePush).mockRejectedValue(new ApiError(503, 'updating', { code: 'updating' }));
      const enabled = await render();
      await buttonWithText(enabled, 'Erinnerung ausschalten').trigger('click');
      await flushPromises();
      expect(enabled.get('[role="alert"]').text()).toBe(
        'Gradmesser wird gerade aktualisiert. Bitte in einer Minute noch einmal versuchen.',
      );
    });
  });
});
