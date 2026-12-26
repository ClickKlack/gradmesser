import { afterEach, describe, expect, it, vi } from 'vitest';
import { detectDeviceLabel } from '../src/device-label';
import {
  formatPairingCode,
  normalizePairingCode,
  pairingCodeFromClipboard,
  pairingCodeFromHash,
  pairingCodeSlots,
} from '../src/pairing-code';
import { currentSession, ensureSessionLoaded, resetSession, setSession } from '../src/session';
import type { ApiClient } from '../src/api/client';

describe('detectDeviceLabel', () => {
  it.each([
    ['Mozilla/5.0 (Linux; Android 14; Pixel 8) Mobile Safari', 'Handy'],
    ['Mozilla/5.0 (iPhone; CPU iPhone OS 17_0)', 'Handy'],
    ['Mozilla/5.0 (Windows NT 10.0; Win64; x64) Chrome/130', 'Computer'],
    ['', 'Computer'],
  ])('%s → %s', (userAgent, label) => {
    expect(detectDeviceLabel(userAgent)).toBe(label);
  });
});

describe('Kopplungscode', () => {
  it.each([
    ['4827 1536', '48271536'],
    ['4827-1536-99', '48271536'],
    ['abc', ''],
    ['12', '12'],
  ])('normalisiert %s zu %s', (input, expected) => {
    expect(normalizePairingCode(input)).toBe(expected);
  });

  it.each([
    ['48271536', '4827-1536'],
    ['48271', '4827-1'],
    ['4827', '4827'],
    ['', ''],
  ])('zeigt %s als %s', (code, expected) => {
    expect(formatPairingCode(code)).toBe(expected);
  });

  it.each([
    ['48271536', '48271536'],
    ['4827-1536', '48271536'],
    ['4827 1536', '48271536'],
    ['  4827-1536\n', '48271536'],
    ['4827--1536', null],
    ['4827153', null],
    ['482715361', null],
    ['Code: 48271536', null],
    ['', null],
  ])('übernimmt %j aus der Zwischenablage als %s', (text, expected) => {
    expect(pairingCodeFromClipboard(text)).toBe(expected);
  });

  it('liefert immer acht Stellen', () => {
    expect(pairingCodeSlots('482')).toEqual(['4', '8', '2', '', '', '', '', '']);
    expect(pairingCodeSlots('')).toHaveLength(8);
  });

  it.each([
    ['#code=48271536', '48271536'],
    ['#code=4827153', ''],
    ['#48271536', ''],
    ['', ''],
  ])('liest %s aus dem Fragment', (hash, expected) => {
    expect(pairingCodeFromHash(hash)).toBe(expected);
  });
});

describe('Sitzungsstand', () => {
  const session = {
    user: { display_name: 'Vater', role: 'recorder' as const },
    device: { id: 1, label: 'Handy' },
  };

  afterEach(() => resetSession());

  it('lädt nur einmal', async () => {
    const api: ApiClient = { request: vi.fn().mockResolvedValue(session) };

    await ensureSessionLoaded(api);
    await ensureSessionLoaded(api);

    expect(api.request).toHaveBeenCalledTimes(1);
    expect(currentSession.value).toEqual(session);
  });

  it('übernimmt gesetzte Sitzung ohne Anfrage', async () => {
    const api: ApiClient = { request: vi.fn() };

    setSession(session);

    await expect(ensureSessionLoaded(api)).resolves.toEqual(session);
    expect(api.request).not.toHaveBeenCalled();
  });
});
