import { describe, expect, it, vi } from 'vitest';
import type { ApiClient } from '../src/api/client';
import { fetchRanges, isRangeTable, type SlotRange } from '../src/api/ranges';

const range: SlotRange = { month: 2, slot: 6, current: [-30, 20], min: null, max: [40, 50] };

function client(result: unknown): ApiClient & { request: ReturnType<typeof vi.fn> } {
  return { request: vi.fn().mockResolvedValue(result) };
}

describe('fetchRanges', () => {
  it('liest die Spannen aller Stichtage', async () => {
    const api = client({ ranges: [range] });

    await expect(fetchRanges(api)).resolves.toEqual([range]);
    expect(api.request).toHaveBeenCalledWith('GET', '/readings/ranges');
  });

  it('akzeptiert eine leere Datenbank', async () => {
    await expect(fetchRanges(client({ ranges: [] }))).resolves.toEqual([]);
  });

  it.each([
    null,
    'text',
    {},
    { ranges: 'alle' },
    { ranges: [null] },
    { ranges: [{ ...range, month: '2' }] },
    { ranges: [{ ...range, slot: 1.5 }] },
    { ranges: [{ ...range, current: [1] }] },
    { ranges: [{ ...range, min: [1, 2.5] }] },
    { ranges: [{ ...range, max: 'hoch' }] },
  ])('lehnt eine unerwartete Antwort ab (%j)', async (data) => {
    await expect(fetchRanges(client(data))).rejects.toMatchObject({ code: 'unexpected_response' });
  });

  it('prüft auch zwischengespeicherte Tabellen', () => {
    expect(isRangeTable([range])).toBe(true);
    expect(isRangeTable(undefined)).toBe(false);
  });
});
