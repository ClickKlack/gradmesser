import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import type { PairingStatus } from '../src/api/devices';
import { PAIRING_POLL_MS, pairingOutcome, watchPairing } from '../src/pairing-watch';
import { formatTimestamp, formatTimestampDate } from '../src/format';
import { qrPath } from '../src/qr';

const pending: PairingStatus = { state: 'pending', id: 5, device_label: null };

describe('pairingOutcome', () => {
  it.each([
    [pending, null],
    [
      { state: 'used', id: 5, device_label: 'PC' },
      { kind: 'used', label: 'PC' },
    ],
    [
      { state: 'used', id: 5, device_label: null },
      { kind: 'used', label: '' },
    ],
    [{ state: 'expired', id: 5, device_label: null }, { kind: 'gone' }],
    [{ state: 'cancelled', id: 5, device_label: null }, { kind: 'gone' }],
    [{ state: 'pending', id: 6, device_label: null }, { kind: 'gone' }],
    [{ state: 'none', id: null, device_label: null }, { kind: 'gone' }],
  ] as const)('deutet %j', (status, expected) => {
    expect(pairingOutcome(status, 5)).toEqual(expected);
  });
});

describe('watchPairing', () => {
  beforeEach(() => vi.useFakeTimers());
  afterEach(() => vi.useRealTimers());

  it('fragt nach, bis ein Ergebnis da ist, und hört dann auf', async () => {
    const fetchStatus = vi
      .fn<() => Promise<PairingStatus>>()
      .mockRejectedValueOnce(new Error('offline'))
      .mockResolvedValueOnce(pending)
      .mockResolvedValue({ state: 'used', id: 5, device_label: 'PC' });
    const onOutcome = vi.fn();

    watchPairing(fetchStatus, 5, onOutcome);
    await vi.advanceTimersByTimeAsync(PAIRING_POLL_MS * 5);

    expect(fetchStatus).toHaveBeenCalledTimes(3);
    expect(onOutcome).toHaveBeenCalledOnce();
    expect(onOutcome).toHaveBeenCalledWith({ kind: 'used', label: 'PC' });
  });

  it('meldet nach dem Anhalten nichts mehr', async () => {
    let resolve: (status: PairingStatus) => void = () => undefined;
    const fetchStatus = vi.fn(() => new Promise<PairingStatus>((done) => (resolve = done)));
    const onOutcome = vi.fn();

    const stop = watchPairing(fetchStatus, 5, onOutcome);
    await vi.advanceTimersByTimeAsync(PAIRING_POLL_MS);
    stop();
    resolve({ state: 'used', id: 5, device_label: 'PC' });
    await vi.advanceTimersByTimeAsync(PAIRING_POLL_MS);

    expect(onOutcome).not.toHaveBeenCalled();
  });
});

describe('formatTimestampDate', () => {
  it.each([
    ['2027-03-14T15:00:00Z', '14.03.2027'],
    ['2027-03-14T23:30:00Z', '15.03.2027'],
    ['2027-07-14T22:30:00Z', '15.07.2027'],
    ['2027-12-31T23:00:00Z', '01.01.2028'],
  ])('%s → %s in deutscher Ortszeit', (timestamp, expected) => {
    expect(formatTimestampDate(timestamp)).toBe(expected);
  });

  it.each(['2027-03-14', '2027-13-01T00:00:00Z', 'gestern'])('lehnt %s ab', (value) => {
    expect(() => formatTimestampDate(value)).toThrow('Ungültiger Zeitpunkt');
  });
});

describe('formatTimestamp', () => {
  it.each([
    ['2027-03-14T15:05:00Z', '14.03.2027, 16:05 Uhr'],
    ['2027-07-14T22:30:00Z', '15.07.2027, 00:30 Uhr'],
    ['2027-10-31T00:30:00Z', '31.10.2027, 02:30 Uhr'],
    ['2027-10-31T01:30:00Z', '31.10.2027, 02:30 Uhr'],
  ])('%s → %s mit Sommer- und Winterzeit', (timestamp, expected) => {
    expect(formatTimestamp(timestamp)).toBe(expected);
  });

  it('lehnt ungültige Zeitpunkte ab', () => {
    expect(() => formatTimestamp('heute')).toThrow('Ungültiger Zeitpunkt');
  });
});

describe('qrPath', () => {
  it('erzeugt ein quadratisches Muster mit Suchmarken', () => {
    const { size, path } = qrPath('https://example.org/pair#code=12345678');

    expect(size).toBeGreaterThanOrEqual(21);
    expect((size - 17) % 4).toBe(0);
    // Die Suchmarke oben links beginnt immer mit einem dunklen Modul.
    expect(path.startsWith('M0 0h1v1h-1z')).toBe(true);
  });

  it('ändert das Muster mit dem Inhalt', () => {
    expect(qrPath('a').path).not.toBe(qrPath('b').path);
  });
});
