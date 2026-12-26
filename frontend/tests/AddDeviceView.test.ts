import { enableAutoUnmount, flushPromises } from '@vue/test-utils';
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import { ApiError } from '../src/api/client';
import {
  cancelOwnPairingCode,
  createOwnPairingCode,
  fetchOwnPairingStatus,
} from '../src/api/devices';
import { PAIRING_POLL_MS } from '../src/pairing-watch';
import AddDeviceView from '../src/views/AddDeviceView.vue';
import { buttonWithText } from './support/buttons';
import { mountWithRouter } from './support/mountWithRouter';

vi.mock('../src/api/devices', () => ({
  createOwnPairingCode: vi.fn(),
  fetchOwnPairingStatus: vi.fn(),
  cancelOwnPairingCode: vi.fn(),
}));

async function render() {
  const result = await mountWithRouter(AddDeviceView, '/devices/add');
  await flushPromises();
  return result;
}

describe('AddDeviceView', () => {
  enableAutoUnmount(afterEach);

  beforeEach(() => {
    vi.useFakeTimers({ toFake: ['setInterval', 'clearInterval', 'Date'] });
    vi.mocked(createOwnPairingCode)
      .mockReset()
      .mockResolvedValue({ id: 5, code: '48271536', expires_in_seconds: 900 });
    vi.mocked(fetchOwnPairingStatus)
      .mockReset()
      .mockResolvedValue({ state: 'pending', id: 5, device_label: null });
    vi.mocked(cancelOwnPairingCode).mockReset().mockResolvedValue();
  });

  afterEach(() => vi.useRealTimers());

  it('zeigt Adresse, Code, Restzeit und QR-Code', async () => {
    const { wrapper } = await render();

    expect(wrapper.get('[data-test="address"]').text()).toBe(window.location.origin);
    expect(wrapper.get('[data-test="code"]').text()).toBe('4827-1536');
    expect(wrapper.text()).toContain('Noch 15:00 Min. gültig');
    const qr = wrapper.get('svg[role="img"]');
    expect(qr.attributes('aria-label')).toBe('QR-Code mit Adresse und Code');
    expect(qr.get('path').attributes('d')).not.toBe('');
  });

  it('bestätigt das neue Gerät', async () => {
    const { wrapper } = await render();
    vi.mocked(fetchOwnPairingStatus).mockResolvedValue({
      state: 'used',
      id: 5,
      device_label: 'Computer',
    });

    await vi.advanceTimersByTimeAsync(PAIRING_POLL_MS);
    await flushPromises();

    expect(wrapper.get('[role="status"]').text()).toBe('Neues Gerät hinzugefügt: Computer');
    expect(wrapper.get('a[href="/settings"].button--primary').text()).toBe('Fertig');
  });

  it('meldet einen ersetzten Code und erzeugt auf Wunsch einen neuen', async () => {
    const { wrapper } = await render();
    vi.mocked(fetchOwnPairingStatus).mockResolvedValue({
      state: 'pending',
      id: 6,
      device_label: null,
    });

    await vi.advanceTimersByTimeAsync(PAIRING_POLL_MS);
    await flushPromises();
    expect(wrapper.get('[role="alert"]').text()).toBe('Der Code gilt nicht mehr.');

    await buttonWithText(wrapper, 'Neuen Code erzeugen').trigger('click');
    await flushPromises();
    expect(createOwnPairingCode).toHaveBeenCalledTimes(2);
  });

  it('meldet den Ablauf', async () => {
    const { wrapper } = await render();

    await vi.advanceTimersByTimeAsync(900_000);

    expect(wrapper.get('[role="alert"]').text()).toBe('Der Code gilt nicht mehr.');
  });

  it('verwirft den Code mit Abbrechen, auch ohne Netz', async () => {
    vi.mocked(cancelOwnPairingCode).mockRejectedValue(new Error('offline'));
    const { wrapper } = await render();

    await buttonWithText(wrapper, 'Abbrechen').trigger('click');
    await flushPromises();

    expect(cancelOwnPairingCode).toHaveBeenCalledTimes(1);
    expect(wrapper.get('[role="alert"]').text()).toBe('Der Code gilt nicht mehr.');
  });

  it('verwirft den Code beim Verlassen der Seite', async () => {
    const { wrapper } = await render();

    wrapper.unmount();
    await flushPromises();

    expect(cancelOwnPairingCode).toHaveBeenCalledTimes(1);
    expect(vi.getTimerCount()).toBe(0);
  });

  it.each([
    [new ApiError(409, 'device_limit_reached'), 'Es sind schon fünf Geräte angemeldet.'],
    [new TypeError('offline'), 'Zum Erzeugen eines Codes ist Internet nötig.'],
  ])('erklärt, warum es keinen Code gibt', async (error, text) => {
    vi.mocked(createOwnPairingCode).mockRejectedValue(error);

    const { wrapper } = await render();

    expect(wrapper.get('[role="alert"]').text()).toContain(text);
  });
});
