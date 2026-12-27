import { enableAutoUnmount, flushPromises, mount } from '@vue/test-utils';
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import { ApiError } from '../src/api/client';
import { fetchSettings } from '../src/api/settings';
import ReminderOffer from '../src/components/ReminderOffer.vue';
import { enablePush, pushSupport, pushSynced, syncPush } from '../src/push-device';
import { offerReminder, reminderOffered } from '../src/reminder-offer';
import { resetSession, setSession } from '../src/session';
import { buttonWithText } from './support/buttons';
import { settingsData } from './support/settings-data';

vi.mock('../src/api/settings', () => ({ fetchSettings: vi.fn() }));
vi.mock('../src/push-device', () => ({
  pushSupport: vi.fn(),
  enablePush: vi.fn(),
  syncPush: vi.fn(),
  pushSynced: vi.fn(),
  markPushSynced: vi.fn(),
}));

async function render() {
  const wrapper = mount(ReminderOffer);
  await flushPromises();
  return wrapper;
}

describe('ReminderOffer', () => {
  enableAutoUnmount(afterEach);

  beforeEach(() => {
    localStorage.clear();
    offerReminder();
    setSession({
      user: { display_name: 'Vater', role: 'recorder' },
      device: { id: 2, label: 'Handy' },
    });
    vi.mocked(fetchSettings).mockReset().mockResolvedValue(settingsData());
    vi.mocked(pushSupport).mockReset().mockReturnValue('default');
    vi.mocked(enablePush).mockReset().mockResolvedValue({ kind: 'enabled', test: 'sent' });
    vi.mocked(syncPush).mockReset().mockResolvedValue('refreshed');
    vi.mocked(pushSynced).mockReset().mockReturnValue(false);
  });

  afterEach(() => resetSession());

  it('bietet nach der Kopplung das Einschalten an', async () => {
    const wrapper = await render();

    await buttonWithText(wrapper, 'Erinnerung einschalten').trigger('click');
    await flushPromises();

    expect(enablePush).toHaveBeenCalledWith('BPublicKeyExample');
    expect(wrapper.get('[data-test="reminder-offer-result"]').text()).toContain('Testnachricht');
    expect(reminderOffered()).toBe(false);
  });

  it.each([
    [{ kind: 'enabled', test: 'failed' }, 'ließ sich nicht senden'],
    [{ kind: 'denied' }, 'gesperrt'],
    [{ kind: 'unavailable' }, 'neu laden'],
  ] as const)('meldet %j', async (result, text) => {
    vi.mocked(enablePush).mockResolvedValue(result);
    const wrapper = await render();

    await buttonWithText(wrapper, 'Erinnerung einschalten').trigger('click');
    await flushPromises();

    expect(wrapper.text()).toContain(text);
  });

  it('meldet Verbindungsfehler', async () => {
    vi.mocked(enablePush).mockRejectedValue(new Error('offline'));
    const wrapper = await render();

    await buttonWithText(wrapper, 'Erinnerung einschalten').trigger('click');
    await flushPromises();

    expect(wrapper.get('[data-test="reminder-offer"] [role="alert"]').text()).toContain(
      'Keine Verbindung',
    );
    expect(reminderOffered()).toBe(true);
  });

  it('„Nicht jetzt“ beendet das Angebot', async () => {
    const wrapper = await render();

    await buttonWithText(wrapper, 'Nicht jetzt').trigger('click');

    expect(wrapper.find('[data-test="reminder-offer"]').exists()).toBe(false);
    expect(reminderOffered()).toBe(false);
  });

  it('beendet das Angebot, wenn schon eingeschaltet', async () => {
    vi.mocked(fetchSettings).mockResolvedValue(
      settingsData({ push: { public_key: 'BPublicKeyExample', subscribed: true } }),
    );
    const wrapper = await render();

    expect(wrapper.find('[data-test="reminder-offer"]').exists()).toBe(false);
    expect(reminderOffered()).toBe(false);
  });

  it('zeigt nichts ohne Push auf dem Server', async () => {
    vi.mocked(fetchSettings).mockResolvedValue(
      settingsData({ push: { public_key: null, subscribed: false } }),
    );

    expect((await render()).find('[data-test="reminder-offer"]').exists()).toBe(false);
  });

  it('zeigt nichts ohne Angebot, für den Admin oder ohne Unterstützung', async () => {
    localStorage.clear();
    expect((await render()).html()).not.toContain('reminder-offer');

    offerReminder();
    setSession({ user: { display_name: 'Sohn', role: 'admin' }, device: { id: 1, label: 'PC' } });
    expect((await render()).html()).not.toContain('reminder-offer');

    setSession({
      user: { display_name: 'Vater', role: 'recorder' },
      device: { id: 2, label: 'Handy' },
    });
    vi.mocked(pushSupport).mockReturnValue('denied');
    expect((await render()).html()).not.toContain('reminder-offer');
    expect(fetchSettings).not.toHaveBeenCalled();
  });

  it('wartet ohne Netz auf das nächste Öffnen', async () => {
    vi.mocked(fetchSettings).mockRejectedValue(new Error('offline'));

    expect((await render()).html()).not.toContain('reminder-offer');
    expect(reminderOffered()).toBe(true);
  });

  describe('Abgleich bei erlaubtem Push', () => {
    beforeEach(() => {
      localStorage.clear();
      vi.mocked(pushSupport).mockReturnValue('granted');
      vi.mocked(fetchSettings).mockResolvedValue(
        settingsData({ push: { public_key: 'BPublicKeyExample', subscribed: true } }),
      );
    });

    it('frischt die Anmeldung beim ersten Öffnen auf, ohne etwas anzuzeigen', async () => {
      const wrapper = await render();

      expect(syncPush).toHaveBeenCalledWith(true);
      expect(wrapper.html()).not.toContain('reminder-offer');
      expect(reminderOffered()).toBe(false);
    });

    it('bietet das Einschalten wieder an, wenn die Anmeldung abgelaufen ist', async () => {
      vi.mocked(syncPush).mockResolvedValue('lost');
      const wrapper = await render();

      expect(wrapper.find('[data-test="reminder-offer"]').exists()).toBe(true);
      expect(reminderOffered()).toBe(true);
    });

    it('gleicht je Öffnen nur einmal ab', async () => {
      vi.mocked(pushSynced).mockReturnValue(true);

      await render();

      expect(fetchSettings).not.toHaveBeenCalled();
      expect(syncPush).not.toHaveBeenCalled();
    });

    it('bleibt still, wenn der Abgleich scheitert', async () => {
      vi.mocked(syncPush).mockRejectedValue(new Error('offline'));

      expect((await render()).html()).not.toContain('reminder-offer');
    });
  });

  it('gleicht ohne Erlaubnis nicht ab', async () => {
    await render();

    expect(syncPush).not.toHaveBeenCalled();
  });
  describe('Angebot während einer Aktualisierung', () => {
    it('sagt beim Einschalten, dass gleich ein neuer Versuch klappt', async () => {
      vi.mocked(enablePush).mockRejectedValue(new ApiError(503, 'updating', { code: 'updating' }));
      const wrapper = await render();

      await buttonWithText(wrapper, 'Erinnerung einschalten').trigger('click');
      await flushPromises();

      expect(wrapper.get('[data-test="reminder-offer"] [role="alert"]').text()).toBe(
        'Gradmesser wird gerade aktualisiert. Bitte in einer Minute noch einmal versuchen.',
      );
    });
  });
});
