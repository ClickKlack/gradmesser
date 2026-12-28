import { enableAutoUnmount, flushPromises } from '@vue/test-utils';
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import {
  cancelPairingCode,
  createPairingCode,
  fetchPairingStatus,
  fetchRecorders,
  fetchTasks,
} from '../src/api/admin';
import { fetchAllDevices, revokeDevice, type AdminDeviceInfo } from '../src/api/devices';
import { logout } from '../src/api/session';
import { PAIRING_POLL_MS } from '../src/pairing-watch';
import { currentSession, resetSession, setSession } from '../src/session';
import AdminView from '../src/views/AdminView.vue';
import { buttonWithText } from './support/buttons';
import { mountWithRouter } from './support/mountWithRouter';

vi.mock('../src/api/admin', () => ({
  fetchRecorders: vi.fn(),
  createPairingCode: vi.fn(),
  fetchPairingStatus: vi.fn(),
  cancelPairingCode: vi.fn(),
  fetchTasks: vi.fn(),
  sendTestMail: vi.fn(),
  fetchReportStatus: vi
    .fn()
    .mockResolvedValue({ recipient: null, deliveries: [], max_attempts: 5 }),
  sendReport: vi.fn(),
}));
vi.mock('../src/api/settings', async () => {
  const { settingsData } = await import('./support/settings-data');
  return { fetchSettings: vi.fn().mockResolvedValue(settingsData()), saveReportRecipient: vi.fn() };
});
vi.mock('../src/api/station', () => ({
  fetchStation: vi.fn().mockResolvedValue({ station_id: null }),
  saveStation: vi.fn(),
}));
vi.mock('../src/api/devices', () => ({ fetchAllDevices: vi.fn(), revokeDevice: vi.fn() }));
vi.mock('../src/api/session', () => ({ logout: vi.fn() }));

const devices: AdminDeviceInfo[] = [
  {
    id: 1,
    label: 'PC',
    created_at: '2027-03-14T15:00:00Z',
    last_used_at: '2027-03-14T15:00:00Z',
    current: true,
    user: { display_name: 'Sohn', role: 'admin' },
  },
  {
    id: 2,
    label: 'Handy',
    created_at: '2027-03-10T15:00:00Z',
    last_used_at: null,
    current: false,
    user: { display_name: 'Vater', role: 'recorder' },
  },
];

async function render() {
  const result = await mountWithRouter(AdminView, '/admin');
  await flushPromises();
  return result;
}

async function renderWithCode() {
  const result = await render();
  await buttonWithText(result.wrapper, 'Code erzeugen').trigger('click');
  await flushPromises();
  return result;
}

describe('AdminView', () => {
  enableAutoUnmount(afterEach);

  beforeEach(() => {
    vi.useFakeTimers({ toFake: ['setInterval', 'clearInterval', 'Date'] });
    vi.setSystemTime(new Date('2027-03-14T15:00:00Z'));
    vi.mocked(fetchRecorders)
      .mockReset()
      .mockResolvedValue([{ id: 4, display_name: 'Vater' }]);
    vi.mocked(createPairingCode)
      .mockReset()
      .mockResolvedValue({ id: 9, code: '48271536', expires_in_seconds: 900 });
    vi.mocked(fetchPairingStatus)
      .mockReset()
      .mockResolvedValue({ state: 'pending', id: 9, device_label: null });
    vi.mocked(cancelPairingCode).mockReset().mockResolvedValue();
    vi.mocked(fetchAllDevices).mockReset().mockResolvedValue(devices);
    vi.mocked(revokeDevice).mockReset().mockResolvedValue();
    vi.mocked(logout).mockReset().mockResolvedValue();
    vi.mocked(fetchTasks)
      .mockReset()
      .mockResolvedValue({
        cron: { last_run_at: '2027-03-14T14:45:00Z', stale: false },
        tasks: [],
      });
  });

  afterEach(() => {
    vi.useRealTimers();
    resetSession();
  });

  it('zeigt den Code groß mit Restzeit', async () => {
    const { wrapper } = await renderWithCode();

    expect(createPairingCode).toHaveBeenCalledWith(expect.anything(), 4);
    expect(wrapper.get('[data-test="code"]').text()).toBe('4827-1536');
    expect(wrapper.text()).toContain('Code für Vater');
    expect(wrapper.text()).toContain('Noch 15:00 Min. gültig');

    await vi.advanceTimersByTimeAsync(61_000);
    expect(wrapper.text()).toContain('Noch 13:59 Min. gültig');
  });

  it('meldet das neue Gerät, sobald der Code eingelöst ist', async () => {
    const { wrapper } = await renderWithCode();
    vi.mocked(fetchPairingStatus).mockResolvedValue({
      state: 'used',
      id: 9,
      device_label: 'Handy',
    });

    await vi.advanceTimersByTimeAsync(PAIRING_POLL_MS);
    await flushPromises();

    expect(fetchPairingStatus).toHaveBeenCalledWith(expect.anything(), 4);
    expect(wrapper.get('[role="status"]').text()).toBe('Neues Gerät hinzugefügt: Handy');
    expect(fetchAllDevices).toHaveBeenCalledTimes(2);

    await buttonWithText(wrapper, 'Fertig').trigger('click');
    expect(wrapper.text()).toContain('Code erzeugen');
  });

  it('meldet den Ablauf und bietet einen neuen Code an', async () => {
    const { wrapper } = await renderWithCode();

    await vi.advanceTimersByTimeAsync(900_000);

    expect(wrapper.find('[data-test="code"]').exists()).toBe(false);
    expect(wrapper.get('[role="alert"]').text()).toBe('Der Code gilt nicht mehr.');
    await buttonWithText(wrapper, 'Neuen Code erzeugen').trigger('click');
    await flushPromises();
    expect(createPairingCode).toHaveBeenCalledTimes(2);
    expect(wrapper.text()).toContain('Noch 15:00 Min. gültig');
  });

  it('verwirft den Code mit Abbrechen', async () => {
    const { wrapper } = await renderWithCode();

    await buttonWithText(wrapper, 'Abbrechen').trigger('click');
    await flushPromises();

    expect(cancelPairingCode).toHaveBeenCalledWith(expect.anything(), 4);
    expect(wrapper.find('[data-test="code"]').exists()).toBe(false);
  });

  it('meldet Fehler beim Abbrechen und Erzeugen', async () => {
    vi.mocked(cancelPairingCode).mockRejectedValue(new Error('offline'));
    const { wrapper } = await renderWithCode();
    await buttonWithText(wrapper, 'Abbrechen').trigger('click');
    await flushPromises();
    expect(wrapper.get('[role="alert"]').text()).toContain('Keine Verbindung');

    vi.mocked(createPairingCode).mockRejectedValue(new Error('offline'));
    await buttonWithText(wrapper, 'Code erzeugen').trigger('click');
    await flushPromises();
    expect(wrapper.get('[role="alert"]').text()).toContain('Keine Verbindung');
  });

  it('kopiert den Code mit Bindestrich', async () => {
    const writeText = vi.fn().mockResolvedValue(undefined);
    Object.defineProperty(navigator, 'clipboard', { value: { writeText }, configurable: true });
    const { wrapper } = await renderWithCode();

    await buttonWithText(wrapper, 'Kopieren').trigger('click');
    await flushPromises();

    expect(writeText).toHaveBeenCalledWith('4827-1536');
    expect(wrapper.get('[role="status"]').text()).toBe('Code kopiert.');
  });

  it('bittet ums Abschreiben, wenn Kopieren nicht geht', async () => {
    Object.defineProperty(navigator, 'clipboard', { value: undefined, configurable: true });
    const { wrapper } = await renderWithCode();

    await buttonWithText(wrapper, 'Kopieren').trigger('click');
    await flushPromises();

    expect(wrapper.get('[role="alert"]').text()).toBe(
      'Kopieren geht hier nicht. Bitte den Code abschreiben.',
    );
  });

  it('listet alle Geräte und sperrt erst nach Rückfrage', async () => {
    const { wrapper } = await render();
    const rows = wrapper.findAll('[data-test="admin-device"]');

    expect(rows).toHaveLength(2);
    expect(rows[0]?.text()).toContain('Sohn: PC (Dieses Gerät)');
    expect(rows[0]?.find('button').exists()).toBe(false);
    expect(rows[1]?.text()).toContain('Noch nicht genutzt');

    await buttonWithText(wrapper, 'Sperren').trigger('click');
    expect(wrapper.text()).toContain('„Handy“ von Vater wirklich sperren?');
    await buttonWithText(wrapper, 'Abbrechen').trigger('click');
    expect(revokeDevice).not.toHaveBeenCalled();

    await buttonWithText(wrapper, 'Sperren').trigger('click');
    await buttonWithText(wrapper, 'Ja, sperren').trigger('click');
    await flushPromises();

    expect(revokeDevice).toHaveBeenCalledWith(expect.anything(), 2);
    expect(wrapper.findAll('[data-test="admin-device"]')).toHaveLength(1);
  });

  it('meldet Fehler beim Sperren', async () => {
    vi.mocked(revokeDevice).mockRejectedValue(new Error('offline'));
    const { wrapper } = await render();

    await buttonWithText(wrapper, 'Sperren').trigger('click');
    await buttonWithText(wrapper, 'Ja, sperren').trigger('click');
    await flushPromises();

    expect(wrapper.get('[role="alert"]').text()).toContain('Keine Verbindung');
  });

  it('erklärt, wenn noch kein Benutzer angelegt ist', async () => {
    vi.mocked(fetchRecorders).mockResolvedValue([]);

    const { wrapper } = await render();

    expect(wrapper.text()).toContain('bin/create-user --role=recorder');
  });

  it('meldet, wenn die Liste nicht lädt', async () => {
    vi.mocked(fetchRecorders).mockRejectedValue(new Error('offline'));

    const { wrapper } = await render();

    expect(wrapper.get('[role="alert"]').text()).toContain('Keine Verbindung');
  });

  it('meldet ab und führt zur Kopplung', async () => {
    setSession({ user: { display_name: 'Sohn', role: 'admin' }, device: { id: 1, label: 'PC' } });
    const { wrapper, router } = await render();

    await buttonWithText(wrapper, 'Abmelden').trigger('click');
    await flushPromises();

    expect(logout).toHaveBeenCalled();
    expect(currentSession.value).toBeNull();
    expect(router.currentRoute.value.name).toBe('pair');
  });

  it('räumt die Zähler beim Verlassen auf', async () => {
    const { wrapper } = await renderWithCode();

    wrapper.unmount();

    expect(vi.getTimerCount()).toBe(0);
  });
});
