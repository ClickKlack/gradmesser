import { describe, expect, it, vi } from 'vitest';
import { ApiError, type ApiClient } from '../src/api/client';
import { saveReading, type ReadingRequest } from '../src/api/readings';

const request: ReadingRequest = {
  client_uuid: 'u',
  version: null,
  read_on: '2026-12-20',
  reading_time: '16:42',
  current_tenths: -37,
  min_tenths: null,
  max_tenths: 12,
  confirmed: false,
};
const reading = {
  reading_date: '2026-12-20',
  read_on: '2026-12-20',
  reading_time: '16:42',
  current_tenths: -37,
  min_tenths: null,
  max_tenths: 12,
  version: 1,
};
const comparison = {
  previous_year: { year: 2025, current_tenths: null },
  reference_mean: { start_year: 1996, end_year: 2025, mean_tenths: 11.5, n: 30 },
  records: [{ field: 'max', kind: 'warm', since: 1979 }],
};

function client(result: unknown, fails = false): ApiClient & { request: ReturnType<typeof vi.fn> } {
  return {
    request: fails ? vi.fn().mockRejectedValue(result) : vi.fn().mockResolvedValue(result),
  };
}

describe('saveReading', () => {
  it('speichert und liefert die Einordnung', async () => {
    const api = client({ reading, warnings: [], comparison });

    await expect(saveReading(api, '2026-12-20', request)).resolves.toEqual({
      kind: 'saved',
      reading,
      comparison,
    });
    expect(api.request).toHaveBeenCalledWith('PUT', '/readings/2026-12-20', request);
  });

  it('meldet eine Rückfrage des Servers', async () => {
    const warnings = [{ code: 'above_known_range', field: 'max', limit_tenths: 40 }];
    const error = new ApiError(422, 'confirmation_required', {
      code: 'confirmation_required',
      warnings,
    });

    await expect(saveReading(client(error, true), '2026-12-20', request)).resolves.toEqual({
      kind: 'confirm',
      warnings,
    });
  });

  it.each([reading, null])('meldet einen Konflikt mit dem Serverstand %j', async (server) => {
    const error = new ApiError(409, 'version_conflict', {
      code: 'version_conflict',
      reading: server,
    });

    await expect(saveReading(client(error, true), '2026-12-20', request)).resolves.toEqual({
      kind: 'conflict',
      server,
    });
  });

  it.each([
    new ApiError(409, 'version_conflict', { reading: 'kaputt' }),
    new ApiError(409, 'version_conflict', null),
    new ApiError(422, 'confirmation_required', { warnings: 'x' }),
    new ApiError(422, 'confirmation_required', { warnings: [{ code: 1 }] }),
    new ApiError(422, 'future_date', { code: 'future_date' }),
    new TypeError('offline'),
  ])('reicht andere Fehler weiter', async (error) => {
    await expect(saveReading(client(error, true), '2026-12-20', request)).rejects.toBe(error);
  });

  it.each([
    null,
    { reading, comparison: null },
    { reading: { ...reading, version: '1' }, comparison },
    { reading: { ...reading, current_tenths: 3.7 }, comparison },
    { reading: { ...reading, reading_time: 1642 }, comparison },
    { reading: { ...reading, read_on: 20261220 }, comparison },
    { reading: { ...reading, reading_date: null }, comparison },
    { reading, comparison: { ...comparison, previous_year: null } },
    {
      reading,
      comparison: { ...comparison, reference_mean: { ...comparison.reference_mean, n: 'x' } },
    },
    {
      reading,
      comparison: {
        ...comparison,
        reference_mean: { ...comparison.reference_mean, mean_tenths: 'x' },
      },
    },
    { reading, comparison: { ...comparison, records: 'x' } },
    { reading, comparison: { ...comparison, records: [null] } },
    {
      reading,
      comparison: { ...comparison, records: [{ field: 'max', kind: 'warm', since: '1979' }] },
    },
  ])('lehnt unerwartete Antworten ab: %j', async (body) => {
    await expect(saveReading(client(body), '2026-12-20', request)).rejects.toMatchObject({
      code: 'unexpected_response',
    });
  });
});
