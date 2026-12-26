import { describe, expect, it, vi } from 'vitest';
import { fetchPairingStatus } from '../src/api/admin';
import type { ApiClient } from '../src/api/client';
import {
  cancelOwnPairingCode,
  createOwnPairingCode,
  fetchAllDevices,
  fetchDevices,
  fetchOwnPairingStatus,
  removeDevice,
  renameDevice,
  revokeDevice,
} from '../src/api/devices';

const device = {
  id: 2,
  label: 'Handy',
  created_at: '2027-03-14T15:00:00Z',
  last_used_at: null,
  current: true,
};

function client(result: unknown): ApiClient & { request: ReturnType<typeof vi.fn> } {
  return { request: vi.fn().mockResolvedValue(result) };
}

describe('Geräte-Schnittstelle', () => {
  it('liest, benennt und entfernt eigene Geräte', async () => {
    const api = client({ devices: [device] });
    await expect(fetchDevices(api)).resolves.toEqual([device]);

    api.request.mockResolvedValue({ ...device, label: 'Neu' });
    await expect(renameDevice(api, 2, 'Neu')).resolves.toMatchObject({ label: 'Neu' });
    await removeDevice(api, 3);

    expect(api.request.mock.calls).toEqual([
      ['GET', '/devices'],
      ['PATCH', '/devices/2', { label: 'Neu' }],
      ['DELETE', '/devices/3'],
    ]);
  });

  it.each([
    null,
    { devices: {} },
    { devices: [{ ...device, current: 'ja' }] },
    { devices: [{ ...device, last_used_at: 5 }] },
    { devices: [null] },
  ])('lehnt unerwartete Geräteliste ab: %j', async (body) => {
    await expect(fetchDevices(client(body))).rejects.toMatchObject({ code: 'unexpected_response' });
  });

  it('lehnt unerwartete Antwort beim Umbenennen ab', async () => {
    await expect(renameDevice(client({}), 2, 'Neu')).rejects.toMatchObject({
      code: 'unexpected_response',
    });
  });

  it('erzeugt, prüft und verwirft den eigenen Code', async () => {
    const api = client({ id: 1, code: '12345678', expires_in_seconds: 900 });
    await expect(createOwnPairingCode(api)).resolves.toEqual({
      id: 1,
      code: '12345678',
      expires_in_seconds: 900,
    });

    api.request.mockResolvedValue({ state: 'used', id: 1, device_label: 'PC' });
    await expect(fetchOwnPairingStatus(api)).resolves.toEqual({
      state: 'used',
      id: 1,
      device_label: 'PC',
    });
    await cancelOwnPairingCode(api);

    expect(api.request.mock.calls).toEqual([
      ['POST', '/pairing/code'],
      ['GET', '/pairing/code'],
      ['DELETE', '/pairing/code'],
    ]);
  });

  it.each([
    null,
    { state: 'anders', id: 1, device_label: null },
    { state: 'pending', id: '1', device_label: null },
    { state: 'used', id: 1, device_label: 3 },
  ])('lehnt unerwarteten Stand ab: %j', async (body) => {
    await expect(fetchOwnPairingStatus(client(body))).rejects.toMatchObject({
      code: 'unexpected_response',
    });
  });

  it('liest und sperrt alle Geräte als Admin', async () => {
    const all = [{ ...device, user: { display_name: 'Vater', role: 'recorder' } }];
    const api = client({ devices: all });

    await expect(fetchAllDevices(api)).resolves.toEqual(all);
    await revokeDevice(api, 2);
    api.request.mockResolvedValue({ state: 'none', id: null, device_label: null });
    await expect(fetchPairingStatus(api, 4)).resolves.toMatchObject({ state: 'none' });

    expect(api.request.mock.calls).toEqual([
      ['GET', '/admin/devices'],
      ['DELETE', '/admin/devices/2'],
      ['GET', '/admin/users/4/pairing-code'],
    ]);
  });

  it.each([
    { devices: [device] },
    { devices: [{ ...device, user: { display_name: 'Vater', role: 'gast' } }] },
  ])('lehnt Admin-Geräteliste ohne gültigen Benutzer ab: %j', async (body) => {
    await expect(fetchAllDevices(client(body))).rejects.toMatchObject({
      code: 'unexpected_response',
    });
  });
});
