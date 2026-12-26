import { describe, expect, it, vi } from 'vitest';
import type { ApiClient } from '../src/api/client';
import { fetchDueStatus, type DueStatus } from '../src/api/due';

const valid: DueStatus = {
  today: '2026-12-20',
  target_time: '17:00',
  open: { reading_date: '2026-12-20', state: 'today', window_end: '2026-12-22' },
  missed: ['2026-12-15'],
  next: '2026-12-20',
  last_reading: {
    reading_date: '2026-12-15',
    read_on: null,
    reading_time: null,
    current_tenths: -37,
    min_tenths: null,
    max_tenths: 12,
  },
  recorded: ['2026-12-10'],
};

function client(result: unknown): ApiClient & { request: ReturnType<typeof vi.fn> } {
  return { request: vi.fn().mockResolvedValue(result) };
}

describe('fetchDueStatus', () => {
  it('liest den Stand für den Startbildschirm', async () => {
    const api = client(valid);

    await expect(fetchDueStatus(api)).resolves.toEqual(valid);
    expect(api.request).toHaveBeenCalledWith('GET', '/due');
  });

  it('akzeptiert eine leere Datenbank', async () => {
    const empty = { ...valid, open: null, missed: [], last_reading: null, recorded: [] };

    await expect(fetchDueStatus(client(empty))).resolves.toEqual(empty);
  });

  it.each([
    null,
    'text',
    { ...valid, today: '20.12.2026' },
    { ...valid, target_time: '17 Uhr' },
    { ...valid, recorded: undefined },
    { ...valid, recorded: ['10.12.2026'] },
    { ...valid, target_time: 17 },
    { ...valid, open: 'heute' },
    { ...valid, open: { ...valid.open, state: 'bald' } },
    { ...valid, open: { ...valid.open, reading_date: 'heute' } },
    { ...valid, open: { ...valid.open, window_end: null } },
    { ...valid, missed: '2026-12-15' },
    { ...valid, missed: ['gestern'] },
    { ...valid, last_reading: { ...valid.last_reading, read_on: '15.12.2026' } },
    { ...valid, next: null },
    { ...valid, last_reading: 'x' },
    { ...valid, last_reading: { ...valid.last_reading, current_tenths: 3.7 } },
    { ...valid, last_reading: { ...valid.last_reading, reading_time: 1704 } },
    { ...valid, last_reading: { ...valid.last_reading, reading_date: null } },
  ])('lehnt unerwartete Antwort ab: %j', async (body) => {
    await expect(fetchDueStatus(client(body))).rejects.toMatchObject({
      code: 'unexpected_response',
    });
  });
});
