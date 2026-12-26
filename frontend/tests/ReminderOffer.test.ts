import { enableAutoUnmount, flushPromises, mount } from '@vue/test-utils';
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import { fetchSettings } from '../src/api/settings';
import ReminderOffer from '../src/components/ReminderOffer.vue';
import { enablePush, pushSupport } from '../src/push-device';
import { offerReminder, reminderOffered } from '../src/reminder-offer';
import { resetSession, setSession } from '../src/session';
import { buttonWithText } from './support/buttons';
import { settingsData } from './support/settings-data';

vi.mock('../src/api/settings', () => ({ fetchSettings: vi.fn() }));
vi.mock('../src/push-device', () => ({ pushSupport: vi.fn(), enablePush: vi.fn() }));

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
});
